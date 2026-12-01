import 'dart:math';

import 'package:flutter/services.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api_client.dart';

/// Real device capabilities, read natively (see DeviceCapabilities.kt).
class DeviceCapabilities {
  final Map<String, dynamic> raw;
  const DeviceCapabilities(this.raw);
  int? get totalRamMb => raw['total_ram_mb'] as int?;
  int? get cpuCores => raw['cpu_cores'] as int?;
  String? get cpuAbi => raw['cpu_abi'] as String?;
  int? get androidSdk => raw['android_sdk'] as int?;
  int? get screenWidth => raw['screen_width'] as int?;
  int? get screenHeight => raw['screen_height'] as int?;
  List<String> get videoCodecs => ((raw['video_codecs'] as List?) ?? const []).cast<String>();
  String get networkTransport => (raw['network_transport'] ?? 'unknown') as String;
  int? get downlinkKbps => raw['downlink_kbps'] as int?;
  String get model => '${raw['manufacturer'] ?? ''} ${raw['model'] ?? ''}'.trim();
}

class DeviceService {
  static const _channel = MethodChannel('pocketpc/device');
  final ApiClient api;
  DeviceCapabilities? capabilities;
  String? recommendedMode;
  String? installationId;

  DeviceService(this.api);

  /// Stable random per-install id (not a hardware identifier).
  Future<String> getInstallationId() async {
    if (installationId != null) return installationId!;
    final prefs = await SharedPreferences.getInstance();
    var id = prefs.getString('installation_id');
    if (id == null) {
      final r = Random.secure();
      id = List.generate(16, (_) => r.nextInt(256).toRadixString(16).padLeft(2, '0')).join();
      await prefs.setString('installation_id', id);
    }
    return installationId = id;
  }

  Future<DeviceCapabilities?> detect() async {
    try {
      final m = await _channel.invokeMapMethod<String, dynamic>('getCapabilities');
      if (m != null) capabilities = DeviceCapabilities(m);
    } on MissingPluginException {
      capabilities = null; // not running on Android (e.g. tests)
    } on PlatformException {
      capabilities = null;
    }
    return capabilities;
  }

  /// Report capabilities to the backend; returns the server's recommended stream mode.
  Future<String?> register() async {
    final caps = capabilities ?? await detect();
    final body = <String, dynamic>{'installation_id': await getInstallationId()};
    if (caps != null) {
      body.addAll({
        'model': caps.raw['model'],
        'manufacturer': caps.raw['manufacturer'],
        'android_sdk': caps.androidSdk,
        'cpu_abi': caps.cpuAbi,
        'cpu_cores': caps.cpuCores,
        'total_ram_mb': caps.totalRamMb,
        'screen_width': caps.screenWidth,
        'screen_height': caps.screenHeight,
        'screen_density': caps.raw['screen_density'],
        'video_codecs': caps.videoCodecs.take(50).toList(),
      });
    }
    final res = await api.put('/api/v1/me/devices', body) as Map<String, dynamic>;
    return recommendedMode = res['recommended_mode'] as String?;
  }

  /// Measures real round-trip time to the API (median of [samples]).
  Future<int?> measureLatencyMs({int samples = 3}) async {
    final times = <int>[];
    for (var i = 0; i < samples; i++) {
      final sw = Stopwatch()..start();
      try {
        await api.get('/health');
        times.add(sw.elapsedMilliseconds);
      } on ApiException {
        // ignore failed sample
      }
    }
    if (times.isEmpty) return null;
    times.sort();
    return times[times.length ~/ 2];
  }
}

enum ConnectionQuality { excellent, good, fair, poor, offline }

ConnectionQuality qualityFromLatency(int? ms) {
  if (ms == null) return ConnectionQuality.offline;
  if (ms < 60) return ConnectionQuality.excellent;
  if (ms < 120) return ConnectionQuality.good;
  if (ms < 250) return ConnectionQuality.fair;
  return ConnectionQuality.poor;
}

/// Picks the stream mode for a connection: the user's explicit choice wins; in "auto" use the phone's
/// recommended mode, then step down for slow links (mirrors backend `adapt_for_network`).
String chooseStreamMode({required String profileMode, String? recommended, int? latencyMs}) {
  if (profileMode != 'auto') return profileMode;
  const order = ['basic', 'balanced', 'high'];
  var idx = order.indexOf(recommended ?? 'balanced');
  if (idx < 0) idx = 1;
  if (latencyMs == null || latencyMs > 300) {
    idx = 0;
  } else if (latencyMs > 150) {
    idx = idx > 1 ? 1 : idx;
  }
  return order[idx];
}
