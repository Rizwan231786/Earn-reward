import 'dart:async';

import 'package:flutter/foundation.dart';

import '../../core/api_client.dart';
import '../../core/device_service.dart';
import '../../core/models.dart';

/// Loads the real PC status from the backend and keeps it fresh.
/// Polls quickly while a session is active, slowly otherwise. Measures real API latency.
class DashboardController extends ChangeNotifier {
  final ApiClient api;
  final DeviceService device;
  PcStatus? status;
  Object? error;
  bool loading = false;
  int? latencyMs;
  Timer? _poll;
  Timer? _latencyTimer;
  bool _disposed = false;

  DashboardController(this.api, this.device);

  bool get hasActiveSession => status?.activeSession != null;
  bool acting = false;
  String? actionError;

  Future<void> _act(Future<void> Function() fn) async {
    if (acting) return;
    acting = true;
    actionError = null;
    _notify();
    try {
      await fn();
    } on ApiException catch (e) {
      actionError = _friendly(e);
    } finally {
      acting = false;
      await refresh();
    }
  }

  String _friendly(ApiException e) {
    switch (e.code) {
      case 'quota_exhausted':
        return "You've used your minutes for now.";
      case 'session_active':
        return 'Your PC is already starting.';
      case 'no_active_session':
        return 'Your PC is not running.';
      case 'not_running':
        return 'Wait until your PC is ready before restarting.';
      default:
        return e.userMessage;
    }
  }

  /// START PC: the backend validates plan, allowance and capacity, then provisions for real.
  Future<void> startPc() => _act(() async {
        String? installationId;
        try {
          installationId = await device.getInstallationId();
        } catch (_) {}
        await api.post('/api/v1/pc/start', {'installation_id': installationId});
      });

  Future<void> stopPc() => _act(() async => api.post('/api/v1/pc/stop'));

  Future<void> restartPc() => _act(() async => api.post('/api/v1/pc/restart'));

  Future<void> start() async {
    await refresh();
    unawaited(_measure());
    _latencyTimer = Timer.periodic(const Duration(seconds: 30), (_) => _measure());
  }

  Future<void> refresh() async {
    loading = true;
    _notify();
    try {
      status = PcStatus.fromJson(await api.get('/api/v1/pc/status') as Map<String, dynamic>);
      error = null;
    } catch (e) {
      error = e;
    } finally {
      loading = false;
      _schedule();
      _notify();
    }
  }

  void _schedule() {
    _poll?.cancel();
    if (_disposed) return;
    _poll = Timer(hasActiveSession ? const Duration(seconds: 4) : const Duration(seconds: 60), refresh);
  }

  Future<void> _measure() async {
    latencyMs = await device.measureLatencyMs();
    _notify();
  }

  void _notify() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    _poll?.cancel();
    _latencyTimer?.cancel();
    super.dispose();
  }
}
