import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/async_view.dart';
import '../../core/format.dart';
import '../../core/models.dart';
import '../auth/auth_controller.dart';

class NotificationsScreen extends StatelessWidget {
  const NotificationsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final api = context.read<AuthController>().api;
    return Scaffold(
      appBar: AppBar(title: const Text('Notifications')),
      body: AsyncView<List<AppNotification>>(
        load: () async => ((await api.get('/api/v1/me/notifications')) as List)
            .map((e) => AppNotification.fromJson(e as Map<String, dynamic>))
            .toList(),
        builder: (context, items, reload) {
          if (items.isEmpty) return const Center(child: Text('No notifications yet'));
          final unread = items.where((n) => n.readAt == null).length;
          return RefreshIndicator(
            onRefresh: reload,
            child: ListView(children: [
              if (unread > 0)
                Align(
                  alignment: Alignment.centerRight,
                  child: TextButton(
                    onPressed: () async {
                      await api.post('/api/v1/me/notifications/read-all');
                      await reload();
                    },
                    child: Text('Mark $unread as read'),
                  ),
                ),
              for (final n in items)
                ListTile(
                  leading: Icon(n.readAt == null ? Icons.circle : Icons.circle_outlined, size: 12,
                      color: Theme.of(context).colorScheme.primary),
                  title: Text(n.title, style: TextStyle(fontWeight: n.readAt == null ? FontWeight.w700 : FontWeight.normal)),
                  subtitle: Text('${n.body}\n${formatDate(n.createdAt)}'),
                  isThreeLine: true,
                  onTap: n.readAt != null
                      ? null
                      : () async {
                          await api.post('/api/v1/me/notifications/${n.id}/read');
                          await reload();
                        },
                ),
            ]),
          );
        },
      ),
    );
  }
}
