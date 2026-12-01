import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/async_view.dart';
import '../../core/format.dart';
import '../../core/models.dart';
import '../auth/auth_controller.dart';

class _UsageData {
  final UsageSummary summary;
  final List<(DateTime, int)> daily;
  final List<PcSession> sessions;
  final int total;
  _UsageData(this.summary, this.daily, this.sessions, this.total);
}

class UsageScreen extends StatelessWidget {
  const UsageScreen({super.key});

  Future<_UsageData> _load(AuthController auth) async {
    final res = await Future.wait([
      auth.api.get('/api/v1/me/usage'),
      auth.api.get('/api/v1/me/usage/daily?days=14'),
      auth.api.get('/api/v1/me/sessions?limit=50'),
    ]);
    final sessions = res[2] as Map<String, dynamic>;
    return _UsageData(
      UsageSummary.fromJson(res[0] as Map<String, dynamic>),
      (res[1] as List).map((e) => (DateTime.parse(e['date'] as String), e['seconds'] as int)).toList(),
      (sessions['items'] as List).map((e) => PcSession.fromJson(e as Map<String, dynamic>)).toList(),
      sessions['total'] as int,
    );
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.read<AuthController>();
    return Scaffold(
      appBar: AppBar(title: const Text('Usage history')),
      body: AsyncView<_UsageData>(
        load: () => _load(auth),
        builder: (context, d, reload) {
          final theme = Theme.of(context);
          final maxSec = d.daily.fold<int>(1, (m, e) => e.$2 > m ? e.$2 : m);
          return RefreshIndicator(
            onRefresh: reload,
            child: ListView(padding: const EdgeInsets.all(16), children: [
              Row(children: [
                Expanded(child: _Stat(label: 'Today', value: formatMinutes(d.summary.todaySeconds))),
                const SizedBox(width: 12),
                Expanded(child: _Stat(label: 'This month', value: formatMinutes(d.summary.monthSeconds))),
                const SizedBox(width: 12),
                Expanded(child: _Stat(label: 'Left today',
                    value: d.summary.remainingMinutes == null ? 'No limit' : '${d.summary.remainingMinutes} min')),
              ]),
              const SizedBox(height: 16),
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text('Last 14 days', style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                    const SizedBox(height: 12),
                    SizedBox(
                      height: 110,
                      child: Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
                        for (final (day, sec) in d.daily)
                          Expanded(
                            child: Tooltip(
                              message: '${day.month}/${day.day}: ${formatMinutes(sec)}',
                              child: Container(
                                margin: const EdgeInsets.symmetric(horizontal: 2),
                                height: 4 + 100 * sec / maxSec,
                                decoration: BoxDecoration(
                                  color: sec == 0 ? theme.colorScheme.outlineVariant : theme.colorScheme.primary,
                                  borderRadius: BorderRadius.circular(3),
                                ),
                              ),
                            ),
                          ),
                      ]),
                    ),
                  ]),
                ),
              ),
              const SizedBox(height: 16),
              Text('Sessions (${d.total})', style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
              const SizedBox(height: 8),
              if (d.sessions.isEmpty)
                const Card(child: ListTile(title: Text('No sessions yet'), subtitle: Text('Your PC sessions will appear here.')))
              else
                for (final s in d.sessions)
                  Card(
                    child: ListTile(
                      leading: Icon(s.state == 'failed' ? Icons.error_outline : Icons.history),
                      title: Text(formatDate(s.requestedAt)),
                      subtitle: Text([
                        sessionStateLabels[s.state] ?? s.state,
                        if (s.stopReason != null) 'stopped: ${s.stopReason}',
                        if (s.failureReason != null) s.failureReason!,
                      ].join(' · ')),
                      trailing: Text(formatMinutes(s.billableSeconds)),
                    ),
                  ),
            ]),
          );
        },
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  final String label;
  final String value;
  const _Stat({required this.label, required this.value});
  @override
  Widget build(BuildContext context) => Card(
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(label, style: Theme.of(context).textTheme.labelMedium),
            const SizedBox(height: 4),
            Text(value, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
          ]),
        ),
      );
}
