import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/async_view.dart';
import '../../core/format.dart';
import '../../core/models.dart';
import '../auth/auth_controller.dart';

class PlansScreen extends StatelessWidget {
  const PlansScreen({super.key});

  Future<(List<Plan>, Subscription?)> _load(AuthController auth) async {
    final res = await Future.wait([auth.api.get('/api/v1/plans'), auth.api.get('/api/v1/me/subscription')]);
    return (
      (res[0] as List).map((e) => Plan.fromJson(e as Map<String, dynamic>)).toList(),
      res[1] == null ? null : Subscription.fromJson(res[1] as Map<String, dynamic>),
    );
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.read<AuthController>();
    return Scaffold(
      appBar: AppBar(title: const Text('Plans')),
      body: AsyncView<(List<Plan>, Subscription?)>(
        load: () => _load(auth),
        builder: (context, data, reload) {
          final (plans, sub) = data;
          final theme = Theme.of(context);
          return RefreshIndicator(
            onRefresh: reload,
            child: ListView(padding: const EdgeInsets.all(16), children: [
              if (sub != null)
                Card(
                  color: theme.colorScheme.primaryContainer,
                  child: ListTile(
                    leading: const Icon(Icons.verified),
                    title: Text('Current plan: ${sub.plan.name}'),
                    subtitle: Text(sub.periodEnd == null
                        ? 'Active since ${formatDate(sub.periodStart)}'
                        : 'Active until ${formatDate(sub.periodEnd!)}'),
                  ),
                ),
              const SizedBox(height: 8),
              for (final p in plans) _PlanCard(plan: p, current: sub?.plan.code == p.code),
              const SizedBox(height: 8),
              Text(
                'In-app upgrades through Google Play are coming soon. Free minutes reset daily at midnight UTC. '
                'Pocket PC never offers unlimited free computing.',
                style: theme.textTheme.bodySmall,
              ),
            ]),
          );
        },
      ),
    );
  }
}

class _PlanCard extends StatelessWidget {
  final Plan plan;
  final bool current;
  const _PlanCard({required this.plan, required this.current});
  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final price = plan.isFree ? 'Free' : '${plan.priceAmount} ${plan.currency}/${plan.billingPeriod}';
    return Card(
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(18),
        side: current ? BorderSide(color: theme.colorScheme.primary, width: 2) : BorderSide.none,
      ),
      margin: const EdgeInsets.only(bottom: 12),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(child: Text(plan.name, style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800))),
            if (current) const Chip(label: Text('CURRENT')),
          ]),
          Text(price, style: theme.textTheme.titleMedium?.copyWith(color: theme.colorScheme.primary)),
          const SizedBox(height: 6),
          Text(plan.description),
          const SizedBox(height: 10),
          Wrap(spacing: 8, runSpacing: 4, children: [
            Chip(label: Text('${plan.vcpus} vCPU')),
            Chip(label: Text('${formatRam(plan.ramMb)} RAM')),
            Chip(label: Text('${plan.storageGb} GB storage')),
            Chip(label: Text(plan.dailyMinutes == null ? 'No daily cap' : '${plan.dailyMinutes} min/day')),
            Chip(label: Text('Sessions up to ${plan.maxSessionMinutes} min')),
          ]),
          for (final f in plan.features)
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Row(children: [const Icon(Icons.check, size: 18), const SizedBox(width: 6), Expanded(child: Text(f))]),
            ),
        ]),
      ),
    );
  }
}
