import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/async_view.dart';
import '../../core/format.dart';
import '../../core/models.dart';
import '../auth/auth_controller.dart';

class MyPcScreen extends StatelessWidget {
  const MyPcScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final auth = context.read<AuthController>();
    return Scaffold(
      appBar: AppBar(title: const Text('My PC')),
      body: AsyncView<(PcStatus, Map<String, dynamic>?)>(
        load: () async {
          final r = await Future.wait([auth.api.get('/api/v1/pc/status'), auth.api.get('/api/v1/pc/metrics')]);
          return (PcStatus.fromJson(r[0] as Map<String, dynamic>), (r[1] as Map<String, dynamic>)['latest'] as Map<String, dynamic>?);
        },
        builder: (context, data, reload) {
          final (st, metrics) = data;
          final i = st.instance;
          final theme = Theme.of(context);
          Widget row(String k, String v) => ListTile(dense: true, title: Text(k), trailing: Text(v, style: theme.textTheme.bodyLarge));
          return RefreshIndicator(
            onRefresh: reload,
            child: ListView(padding: const EdgeInsets.all(16), children: [
              Card(
                child: Column(children: [
                  ListTile(
                    leading: const Icon(Icons.computer_rounded, size: 36),
                    title: Text(i == null ? 'No cloud PC yet' : 'Windows cloud PC',
                        style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                    subtitle: Text(i == null
                        ? 'Your personal machine is created the first time you press START PC.'
                        : (instanceStateLabels[i.state] ?? i.state)),
                  ),
                  if (i != null) ...[
                    if (i.isSimulated)
                      const ListTile(
                        leading: Icon(Icons.warning_amber, color: Colors.red),
                        title: Text('Development provider — not a real Windows PC'),
                      ),
                    row('Operating system', i.osImage),
                    row('Region', i.region),
                    row('Machine size', i.instanceSize),
                    row('CPU', '${i.vcpus} vCPU'),
                    row('Memory', formatRam(i.ramMb)),
                    row('Storage', '${i.storageGb} GB'),
                    if (i.lastStateChangeAt != null) row('Last change', formatDate(i.lastStateChangeAt!)),
                    if (i.stateReason != null) row('Details', i.stateReason!),
                    if (metrics != null) ...[
                      row('CPU now', '${(metrics['cpu_percent'] as num? ?? 0).toStringAsFixed(0)} %'),
                      row('Memory in use', '${formatRam((metrics['ram_used_mb'] as int?) ?? 0)} of ${formatRam(i.ramMb)}'),
                      if (metrics['disk_used_gb'] != null)
                        row('Files drive used', '${(metrics['disk_used_gb'] as num).toStringAsFixed(1)} GB of ${i.storageGb} GB'),
                    ],
                  ],
                ]),
              ),
              const SizedBox(height: 12),
              if (st.plan != null)
                Card(
                  child: Column(children: [
                    ListTile(title: Text('Included with ${st.plan!.name}', style: const TextStyle(fontWeight: FontWeight.w700))),
                    row('CPU', '${st.plan!.vcpus} vCPU'),
                    row('Memory', formatRam(st.plan!.ramMb)),
                    row('Persistent storage', '${st.plan!.storageGb} GB'),
                    row('Longest session', '${st.plan!.maxSessionMinutes} min'),
                  ]),
                ),
              const SizedBox(height: 12),
              const _DeviceCard(),
              const SizedBox(height: 12),
              Text(
                'Your phone streams the Windows desktop; it does not lend its own CPU or RAM. '
                'The cloud PC\'s resources come from your plan.',
                style: theme.textTheme.bodySmall,
              ),
            ]),
          );
        },
      ),
    );
  }
}

class _DeviceCard extends StatelessWidget {
  const _DeviceCard();
  @override
  Widget build(BuildContext context) {
    final device = context.read<AuthController>().device;
    return FutureBuilder(
      future: device.capabilities != null ? Future.value(device.capabilities) : device.detect(),
      builder: (context, snap) {
        final c = snap.data;
        return Card(
          child: Column(children: [
            const ListTile(title: Text('This phone', style: TextStyle(fontWeight: FontWeight.w700))),
            if (c == null)
              const ListTile(dense: true, title: Text('Device details unavailable on this platform'))
            else ...[
              ListTile(dense: true, title: const Text('Model'), trailing: Text(c.model)),
              ListTile(dense: true, title: const Text('Android API'), trailing: Text('${c.androidSdk ?? '—'}')),
              ListTile(dense: true, title: const Text('CPU'), trailing: Text('${c.cpuCores ?? '—'} cores · ${c.cpuAbi ?? '—'}')),
              ListTile(dense: true, title: const Text('RAM'), trailing: Text(c.totalRamMb == null ? '—' : formatRam(c.totalRamMb!))),
              ListTile(dense: true, title: const Text('Screen'), trailing: Text('${c.screenWidth}×${c.screenHeight}')),
              ListTile(dense: true, title: const Text('Network'), trailing: Text(c.networkTransport)),
              ListTile(dense: true, title: const Text('Recommended stream'), trailing: Text(device.recommendedMode ?? '—')),
            ],
          ]),
        );
      },
    );
  }
}
