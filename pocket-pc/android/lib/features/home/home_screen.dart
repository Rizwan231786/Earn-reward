import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/api_client.dart';
import '../../core/models.dart';
import '../auth/auth_controller.dart';

/// Phase 1 home: shows the signed-in account and the live plan catalogue from the backend.
/// The START PC dashboard is delivered in Phase 2/3, once real provisioning exists;
/// until then no PC controls are shown (no fake buttons, no fake machine status).
class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});
  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  late Future<List<Plan>> _plans;

  @override
  void initState() {
    super.initState();
    _plans = _load();
  }

  Future<List<Plan>> _load() async {
    final api = context.read<AuthController>().api;
    final data = await api.get('/api/v1/plans') as List;
    return data.map((e) => Plan.fromJson(e as Map<String, dynamic>)).toList();
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthController>();
    final theme = Theme.of(context);
    return Scaffold(
      appBar: AppBar(
        title: const Text('Pocket PC'),
        actions: [
          IconButton(
            tooltip: 'Sign out',
            icon: const Icon(Icons.logout),
            onPressed: () => auth.logout(),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () async {
          setState(() => _plans = _load());
          await _plans;
        },
        child: ListView(padding: const EdgeInsets.all(20), children: [
          Text('Hi, ${auth.user?.displayName ?? ''}', style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 4),
          Text(auth.user?.email ?? '', style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
          const SizedBox(height: 20),
          Card(
            color: theme.colorScheme.secondaryContainer,
            child: const ListTile(
              leading: Icon(Icons.info_outline),
              title: Text('Cloud PC controls are coming in the next release'),
              subtitle: Text('Your account is ready. START PC appears here once cloud provisioning is enabled for your region.'),
            ),
          ),
          const SizedBox(height: 20),
          Text('Plans', style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 8),
          FutureBuilder<List<Plan>>(
            future: _plans,
            builder: (context, snap) {
              if (snap.connectionState != ConnectionState.done) {
                return const Padding(padding: EdgeInsets.all(24), child: Center(child: CircularProgressIndicator()));
              }
              if (snap.hasError) {
                final msg = snap.error is ApiException ? (snap.error as ApiException).userMessage : 'Could not load plans';
                return Text(msg, style: TextStyle(color: theme.colorScheme.error));
              }
              return Column(children: [for (final p in snap.data!) _PlanCard(plan: p)]);
            },
          ),
        ]),
      ),
    );
  }
}

class _PlanCard extends StatelessWidget {
  final Plan plan;
  const _PlanCard({required this.plan});
  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(child: Text(plan.name, style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700))),
            if (plan.isFree) const Chip(label: Text('FREE')),
          ]),
          const SizedBox(height: 6),
          Text(plan.description),
          const SizedBox(height: 10),
          Wrap(spacing: 8, runSpacing: 4, children: [
            Chip(avatar: const Icon(Icons.memory, size: 18), label: Text('${plan.vcpus} vCPU')),
            Chip(avatar: const Icon(Icons.developer_board, size: 18), label: Text(plan.ramLabel)),
            Chip(avatar: const Icon(Icons.storage, size: 18), label: Text('${plan.storageGb} GB')),
            if (plan.dailyMinutes != null)
              Chip(avatar: const Icon(Icons.timer_outlined, size: 18), label: Text('${plan.dailyMinutes} min/day')),
          ]),
        ]),
      ),
    );
  }
}
