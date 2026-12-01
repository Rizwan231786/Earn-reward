import 'dart:async';

import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/api_client.dart';
import '../../core/device_service.dart';
import '../../core/format.dart';
import '../../core/models.dart';
import '../../core/theme.dart';
import '../auth/auth_controller.dart';
import 'dashboard_controller.dart';

class DashboardScreen extends StatelessWidget {
  const DashboardScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final auth = context.read<AuthController>();
    return ChangeNotifierProvider(
      create: (_) => DashboardController(auth.api, auth.device)..start(),
      child: const _DashboardView(),
    );
  }
}

class _DashboardView extends StatelessWidget {
  const _DashboardView();

  @override
  Widget build(BuildContext context) {
    final c = context.watch<DashboardController>();
    final user = context.watch<AuthController>().user;
    final theme = Theme.of(context);
    final st = c.status;

    Widget body;
    if (st == null && c.error != null) {
      body = _ErrorState(error: c.error!, onRetry: c.refresh);
    } else if (st == null) {
      body = const Center(child: CircularProgressIndicator());
    } else {
      body = RefreshIndicator(
        onRefresh: c.refresh,
        child: ListView(padding: const EdgeInsets.fromLTRB(20, 8, 20, 24), children: [
          Text('Hi, ${user?.displayName ?? ''}',
              style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 16),
          if (st.instance?.isSimulated == true) const _DevBanner(),
          _StartCard(status: st, controller: c),
          const SizedBox(height: 16),
          Row(children: [
            Expanded(child: _MinutesCard(usage: st.usage)),
            const SizedBox(width: 12),
            Expanded(child: _QualityCard(latencyMs: c.latencyMs)),
          ]),
          const SizedBox(height: 16),
          if (st.plan != null) _SpecsCard(plan: st.plan!),
          const SizedBox(height: 16),
          _SubscriptionTile(plan: st.plan),
        ]),
      );
    }

    return Scaffold(
      appBar: AppBar(title: const Text('Pocket PC'), actions: [
        IconButton(tooltip: 'Notifications', icon: const Icon(Icons.notifications_none), onPressed: () => context.push('/notifications')),
      ]),
      body: body,
    );
  }
}

class _ErrorState extends StatelessWidget {
  final Object error;
  final Future<void> Function() onRetry;
  const _ErrorState({required this.error, required this.onRetry});
  @override
  Widget build(BuildContext context) {
    final msg = error is ApiException ? (error as ApiException).userMessage : 'Something went wrong.';
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(32),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          const Icon(Icons.cloud_off, size: 56),
          const SizedBox(height: 12),
          Text(msg, textAlign: TextAlign.center),
          const SizedBox(height: 16),
          OutlinedButton(onPressed: onRetry, child: const Text('Try again')),
        ]),
      ),
    );
  }
}

class _DevBanner extends StatelessWidget {
  const _DevBanner();
  @override
  Widget build(BuildContext context) => Container(
        margin: const EdgeInsets.only(bottom: 12),
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(color: PocketColors.danger, borderRadius: BorderRadius.circular(12)),
        child: const Text('DEVELOPMENT PROVIDER — this is not a real Windows PC.',
            style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700)),
      );
}

class _StartCard extends StatelessWidget {
  final PcStatus status;
  final DashboardController controller;
  const _StartCard({required this.status, required this.controller});

  Future<void> _confirmStop(BuildContext context) => _confirmStopImpl(context, controller);

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final session = status.activeSession;
    final instance = status.instance;
    final stateText = session != null
        ? (sessionStateLabels[session.state] ?? session.state)
        : instance != null
            ? (instanceStateLabels[instance.state] ?? instance.state)
            : 'Not created yet';

    return Container(
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(22),
        gradient: const LinearGradient(colors: [PocketColors.brandDeep, PocketColors.brand]),
      ),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(children: [
          const Icon(Icons.computer_rounded, color: Colors.white, size: 28),
          const SizedBox(width: 10),
          Expanded(
            child: Text('My Windows PC',
                style: theme.textTheme.titleMedium?.copyWith(color: Colors.white, fontWeight: FontWeight.w700)),
          ),
          Container(
            key: const Key('pc_state_chip'),
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
            decoration: BoxDecoration(color: Colors.white24, borderRadius: BorderRadius.circular(20)),
            child: Text(stateText, style: const TextStyle(color: Colors.white, fontSize: 12)),
          ),
        ]),
        if (session != null) ...[
          const SizedBox(height: 16),
          if (session.state != 'connected' && session.state != 'ready') ...[
            LinearProgressIndicator(
              value: session.progress > 0 ? session.progress / 100 : null,
              backgroundColor: Colors.white24,
              color: Colors.white,
              minHeight: 6,
              borderRadius: BorderRadius.circular(3),
            ),
            const SizedBox(height: 8),
            Text(session.statusMessage ?? stateText, style: const TextStyle(color: Colors.white70)),
          ],
          if (session.connectedAt != null) _SessionTimer(since: session.connectedAt!, serverTime: status.serverTime),
        ],
        const SizedBox(height: 20),
        if (session == null)
          FilledButton.icon(
            key: const Key('start_pc'),
            style: FilledButton.styleFrom(
              backgroundColor: Colors.white,
              foregroundColor: PocketColors.brandDeep,
              disabledBackgroundColor: Colors.white24,
              disabledForegroundColor: Colors.white70,
              minimumSize: const Size.fromHeight(64),
              textStyle: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800, letterSpacing: 1.5),
            ),
            // Enabled only when the backend confirms START can really provision a machine.
            onPressed: status.provisioningAvailable && !controller.acting ? controller.startPc : null,
            icon: controller.acting
                ? const SizedBox(width: 24, height: 24, child: CircularProgressIndicator(strokeWidth: 3))
                : const Icon(Icons.power_settings_new_rounded, size: 28),
            label: const Text('START PC'),
          ),
        if (session == null && !status.provisioningAvailable) ...[
          const SizedBox(height: 10),
          Text(status.unavailableText, key: const Key('unavailable_text'), style: const TextStyle(color: Colors.white)),
        ],
        if (session != null && (session.state == 'ready' || session.state == 'connected')) ...[
          FilledButton.icon(
            key: const Key('open_desktop'),
            style: FilledButton.styleFrom(
              backgroundColor: Colors.white,
              foregroundColor: PocketColors.brandDeep,
              minimumSize: const Size.fromHeight(60),
              textStyle: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800),
            ),
            onPressed: () async {
              await context.push('/desktop');
              await controller.refresh();
            },
            icon: const Icon(Icons.desktop_windows_rounded, size: 26),
            label: Text(session.state == 'connected' ? 'RETURN TO DESKTOP' : 'OPEN DESKTOP'),
          ),
          const SizedBox(height: 12),
        ],
        if (session != null && session.state != 'stopping')
          Row(children: [
            Expanded(
              child: OutlinedButton.icon(
                key: const Key('stop_pc'),
                style: OutlinedButton.styleFrom(foregroundColor: Colors.white, side: const BorderSide(color: Colors.white70)),
                onPressed: controller.acting ? null : () => _confirmStop(context),
                icon: const Icon(Icons.stop_circle_outlined),
                label: Text(session.state == 'queued' ? 'Cancel' : 'Stop PC'),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: OutlinedButton.icon(
                key: const Key('restart_pc'),
                style: OutlinedButton.styleFrom(foregroundColor: Colors.white, side: const BorderSide(color: Colors.white70)),
                // Restart is only possible once Windows is running.
                onPressed: !controller.acting && (session.state == 'ready' || session.state == 'connected')
                    ? controller.restartPc
                    : null,
                icon: const Icon(Icons.restart_alt),
                label: const Text('Restart'),
              ),
            ),
          ]),
        if (controller.actionError != null) ...[
          const SizedBox(height: 10),
          Text(controller.actionError!, key: const Key('action_error'),
              style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w600)),
        ],
      ]),
    );
  }
}

Future<void> _confirmStopImpl(BuildContext context, DashboardController c) async {
  final ok = await showDialog<bool>(
    context: context,
    builder: (d) => AlertDialog(
      title: const Text('Stop your PC?'),
      content: const Text('Windows will shut down. Your files and installed apps are kept for next time.'),
      actions: [
        TextButton(onPressed: () => Navigator.pop(d, false), child: const Text('Keep running')),
        FilledButton(key: const Key('confirm_stop'), onPressed: () => Navigator.pop(d, true), child: const Text('Stop PC')),
      ],
    ),
  );
  if (ok == true) await c.stopPc();
}

class _SessionTimer extends StatefulWidget {
  final DateTime since;
  final DateTime serverTime;
  const _SessionTimer({required this.since, required this.serverTime});
  @override
  State<_SessionTimer> createState() => _SessionTimerState();
}

class _SessionTimerState extends State<_SessionTimer> {
  late Timer _t;
  late Duration _skew;
  @override
  void initState() {
    super.initState();
    _skew = widget.serverTime.difference(DateTime.now()); // correct for device clock drift
    _t = Timer.periodic(const Duration(seconds: 1), (_) => setState(() {}));
  }

  @override
  void dispose() {
    _t.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final elapsed = DateTime.now().add(_skew).difference(widget.since);
    return Padding(
      padding: const EdgeInsets.only(top: 8),
      child: Text('Session time ${formatDuration(elapsed.isNegative ? Duration.zero : elapsed)}',
          style: const TextStyle(color: Colors.white, fontSize: 16, fontFeatures: [FontFeature.tabularFigures()])),
    );
  }
}

class _MinutesCard extends StatelessWidget {
  final UsageSummary usage;
  const _MinutesCard({required this.usage});
  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final rem = usage.remainingMinutes;
    final limit = usage.dailyLimitMinutes;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Minutes left today', style: theme.textTheme.labelMedium),
          const SizedBox(height: 6),
          Text(rem == null ? 'No limit' : '$rem', key: const Key('remaining_minutes'),
              style: theme.textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.w800)),
          if (limit != null && limit > 0) ...[
            const SizedBox(height: 8),
            LinearProgressIndicator(value: ((rem ?? limit) / limit).clamp(0, 1).toDouble(), minHeight: 6,
                borderRadius: BorderRadius.circular(3)),
            const SizedBox(height: 4),
            Text('of $limit min/day', style: theme.textTheme.bodySmall),
          ],
        ]),
      ),
    );
  }
}

class _QualityCard extends StatelessWidget {
  final int? latencyMs;
  const _QualityCard({required this.latencyMs});
  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final q = qualityFromLatency(latencyMs);
    final (label, color, bars) = switch (q) {
      ConnectionQuality.excellent => ('Excellent', Colors.green, 4),
      ConnectionQuality.good => ('Good', Colors.lightGreen, 3),
      ConnectionQuality.fair => ('Fair', Colors.orange, 2),
      ConnectionQuality.poor => ('Poor', Colors.red, 1),
      ConnectionQuality.offline => (latencyMs == null ? 'Measuring…' : 'Offline', Colors.grey, 0),
    };
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Connection', style: theme.textTheme.labelMedium),
          const SizedBox(height: 6),
          Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
            for (var i = 1; i <= 4; i++)
              Container(
                width: 7,
                height: 8.0 + i * 6,
                margin: const EdgeInsets.only(right: 3),
                decoration: BoxDecoration(
                  color: i <= bars ? color : theme.colorScheme.outlineVariant,
                  borderRadius: BorderRadius.circular(2),
                ),
              ),
            const SizedBox(width: 8),
            Flexible(child: Text(label, style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700))),
          ]),
          const SizedBox(height: 6),
          Text(latencyMs == null ? 'to Pocket PC servers' : '$latencyMs ms to servers', style: theme.textTheme.bodySmall),
        ]),
      ),
    );
  }
}

class _SpecsCard extends StatelessWidget {
  final Plan plan;
  const _SpecsCard({required this.plan});
  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    Widget spec(IconData icon, String value, String label) => Expanded(
          child: Column(children: [
            Icon(icon, color: theme.colorScheme.primary),
            const SizedBox(height: 6),
            Text(value, style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
            Text(label, style: theme.textTheme.bodySmall),
          ]),
        );
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Your cloud PC', style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 14),
          Row(children: [
            spec(Icons.memory, '${plan.vcpus}', 'vCPU'),
            spec(Icons.developer_board, formatRam(plan.ramMb), 'RAM'),
            spec(Icons.storage, '${plan.storageGb} GB', 'Storage'),
            spec(Icons.timer_outlined, '${plan.maxSessionMinutes}m', 'Max session'),
          ]),
        ]),
      ),
    );
  }
}

class _SubscriptionTile extends StatelessWidget {
  final Plan? plan;
  const _SubscriptionTile({required this.plan});
  @override
  Widget build(BuildContext context) {
    return Card(
      child: ListTile(
        leading: const Icon(Icons.workspace_premium_outlined),
        title: Text(plan == null ? 'No active plan' : '${plan!.name} plan'),
        subtitle: Text(plan == null ? 'Choose a plan to get started' : (plan!.isFree ? 'Free forever' : 'Premium')),
        trailing: const Icon(Icons.chevron_right),
        onTap: () => context.push('/plans'),
      ),
    );
  }
}
