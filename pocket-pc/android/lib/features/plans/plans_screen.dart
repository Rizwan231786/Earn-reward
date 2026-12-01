import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/async_view.dart';
import '../../core/format.dart';
import '../../core/models.dart';
import '../auth/auth_controller.dart';
import 'billing_controller.dart';

class PlansScreen extends StatefulWidget {
  const PlansScreen({super.key});
  @override
  State<PlansScreen> createState() => _PlansScreenState();
}

class _PlansScreenState extends State<PlansScreen> {
  int _version = 0;

  Future<(List<Plan>, Subscription?)> _load(AuthController auth, BillingController billing) async {
    final res = await Future.wait([auth.api.get('/api/v1/plans'), auth.api.get('/api/v1/me/subscription')]);
    final plans = (res[0] as List).map((e) => Plan.fromJson(e as Map<String, dynamic>)).toList();
    await billing.start();
    await billing.loadProducts(plans);
    return (plans, res[1] == null ? null : Subscription.fromJson(res[1] as Map<String, dynamic>));
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.read<AuthController>();
    final billing = context.watch<BillingController>();
    billing.onSubscriptionChanged = () {
      if (mounted) setState(() => _version++);
    };
    return Scaffold(
      appBar: AppBar(title: const Text('Plans'), actions: [
        if (billing.storeAvailable)
          TextButton(key: const Key('restore'), onPressed: billing.restore, child: const Text('Restore')),
      ]),
      body: AsyncView<(List<Plan>, Subscription?)>(
        key: ValueKey(_version),
        load: () => _load(auth, billing),
        builder: (context, data, reload) {
          final (plans, sub) = data;
          final theme = Theme.of(context);
          final onPlay = sub?.source == 'google_play';
          return RefreshIndicator(
            onRefresh: reload,
            child: ListView(padding: const EdgeInsets.all(16), children: [
              if (sub != null)
                Card(
                  color: theme.colorScheme.primaryContainer,
                  child: ListTile(
                    leading: const Icon(Icons.verified),
                    title: Text('Current plan: ${sub.plan.name}${sub.status == 'past_due' ? ' (payment issue)' : ''}', key: const Key('current_plan')),
                    subtitle: Text(sub.periodEnd == null
                        ? 'Active since ${formatDate(sub.periodStart)}'
                        : '${sub.cancelAtPeriodEnd ? 'Ends' : 'Renews'} ${formatDate(sub.periodEnd!)}'
                            '${onPlay ? ' · manage in Google Play' : ''}'),
                  ),
                ),
              if (billing.message != null)
                Card(
                  color: billing.messageIsError ? theme.colorScheme.errorContainer : theme.colorScheme.secondaryContainer,
                  child: ListTile(key: const Key('billing_message'), title: Text(billing.message!)),
                ),
              const SizedBox(height: 8),
              for (final p in plans)
                _PlanCard(plan: p, current: sub?.plan.code == p.code, billing: billing, hasPaidPlan: onPlay),
              const SizedBox(height: 8),
              Text(
                billing.storeAvailable
                    ? 'Subscriptions are billed by Google Play and renew automatically until cancelled in Google Play. '
                        'Free minutes reset daily at midnight UTC. Pocket PC never offers unlimited free computing.'
                    : 'Google Play purchases are not available on this device. Free minutes reset daily at midnight UTC.',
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
  final bool current, hasPaidPlan;
  final BillingController billing;
  const _PlanCard({required this.plan, required this.current, required this.billing, required this.hasPaidPlan});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final product = billing.products[plan.googlePlayProductId];
    // Localised Play price when the store knows the product; otherwise the catalogue price.
    final price = plan.isFree ? 'Free' : '${product?.price ?? '${plan.priceAmount} ${plan.currency}'}/${plan.billingPeriod}';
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
          // A buy button only exists when Google Play actually offers this product on this device.
          if (!plan.isFree && !current && product != null) ...[
            const SizedBox(height: 12),
            FilledButton(
              key: Key('buy_${plan.code}'),
              onPressed: billing.busyProduct != null ? null : () => billing.buy(plan),
              child: billing.busyProduct == product.id
                  ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5))
                  : Text(hasPaidPlan ? 'Switch to ${plan.name}' : 'Upgrade for ${product.price}'),
            ),
          ],
        ]),
      ),
    );
  }
}
