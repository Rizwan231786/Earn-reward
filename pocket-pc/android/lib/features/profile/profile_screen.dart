import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/api_client.dart';
import '../../core/async_view.dart';
import '../auth/auth_controller.dart';
import '../auth/validators.dart';

class ProfileScreen extends StatelessWidget {
  const ProfileScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthController>();
    final u = auth.user;
    final theme = Theme.of(context);
    return Scaffold(
      appBar: AppBar(title: const Text('Profile')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        Center(
          child: CircleAvatar(
            radius: 40,
            child: Text((u?.displayName.isNotEmpty ?? false) ? u!.displayName[0].toUpperCase() : '?',
                style: const TextStyle(fontSize: 32)),
          ),
        ),
        const SizedBox(height: 12),
        Center(child: Text(u?.displayName ?? '', style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700))),
        Center(child: Text(u?.email ?? '', style: theme.textTheme.bodyMedium)),
        const SizedBox(height: 20),
        Card(
          child: Column(children: [
            ListTile(leading: const Icon(Icons.edit_outlined), title: const Text('Edit profile'), onTap: () => _editProfile(context)),
            ListTile(leading: const Icon(Icons.lock_outline), title: const Text('Change password'), onTap: () => _changePassword(context)),
            ListTile(leading: const Icon(Icons.workspace_premium_outlined), title: const Text('Plans'), onTap: () => context.push('/plans')),
            ListTile(leading: const Icon(Icons.notifications_none), title: const Text('Notifications'), onTap: () => context.push('/notifications')),
            ListTile(leading: const Icon(Icons.settings_outlined), title: const Text('Settings'), onTap: () => context.push('/settings')),
            ListTile(leading: const Icon(Icons.support_agent), title: const Text('Help & support'), onTap: () => context.push('/support')),
          ]),
        ),
        const SizedBox(height: 12),
        Card(
          child: Column(children: [
            ListTile(leading: const Icon(Icons.logout), title: const Text('Sign out'), onTap: auth.logout),
            ListTile(
              leading: const Icon(Icons.devices),
              title: const Text('Sign out of all devices'),
              onTap: () async {
                final ok = await showDialog<bool>(
                  context: context,
                  builder: (c) => AlertDialog(
                    title: const Text('Sign out everywhere?'),
                    content: const Text('You will be signed out on every phone where you use Pocket PC.'),
                    actions: [
                      TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Cancel')),
                      FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Sign out')),
                    ],
                  ),
                );
                if (ok == true) await auth.logoutAll();
              },
            ),
          ]),
        ),
        const SizedBox(height: 12),
        Card(
          child: ListTile(
            key: const Key('delete_account'),
            leading: const Icon(Icons.delete_forever, color: Colors.red),
            title: const Text('Delete account', style: TextStyle(color: Colors.red)),
            subtitle: const Text('Permanently erase your account, cloud PC and files'),
            onTap: () => _deleteAccount(context),
          ),
        ),
      ]),
    );
  }

  Future<void> _deleteAccount(BuildContext context) async {
    final auth = context.read<AuthController>();
    final pw = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (d) => AlertDialog(
        title: const Text('Delete your account?'),
        content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Text('This permanently deletes your account, your cloud PC with everything installed on it, and your '
              'Pocket PC Files. It cannot be undone.\n\nGoogle Play subscriptions must be cancelled in Google Play.'),
          const SizedBox(height: 12),
          TextField(key: const Key('delete_password'), controller: pw, obscureText: true,
              decoration: const InputDecoration(labelText: 'Your password')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(d, false), child: const Text('Cancel')),
          FilledButton(
            key: const Key('confirm_delete_account'),
            style: FilledButton.styleFrom(backgroundColor: Colors.red),
            onPressed: () => Navigator.pop(d, true),
            child: const Text('Delete forever'),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await auth.deleteAccount(pw.text);
    } on ApiException catch (e) {
      if (context.mounted) showMessage(context, e.userMessage);
    }
  }

  Future<void> _editProfile(BuildContext context) async {
    final auth = context.read<AuthController>();
    final name = TextEditingController(text: auth.user?.displayName);
    final country = TextEditingController(text: auth.user?.profile?.country ?? '');
    final form = GlobalKey<FormState>();
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (c) => Padding(
        padding: EdgeInsets.fromLTRB(20, 20, 20, MediaQuery.of(c).viewInsets.bottom + 20),
        child: Form(
          key: form,
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Text('Edit profile', style: Theme.of(c).textTheme.titleLarge),
            const SizedBox(height: 16),
            TextFormField(controller: name, decoration: const InputDecoration(labelText: 'Display name'),
                validator: (v) => (v == null || v.trim().isEmpty) ? 'Required' : null),
            const SizedBox(height: 12),
            TextFormField(controller: country, maxLength: 2, textCapitalization: TextCapitalization.characters,
                decoration: const InputDecoration(labelText: 'Country code (e.g. PK, US)'),
                validator: (v) => (v == null || v.isEmpty || RegExp(r'^[A-Za-z]{2}$').hasMatch(v)) ? null : 'Two letters'),
            const SizedBox(height: 12),
            FilledButton(
              onPressed: () async {
                if (!form.currentState!.validate()) return;
                try {
                  await auth.updateProfile({
                    'display_name': name.text.trim(),
                    if (country.text.isNotEmpty) 'country': country.text.toUpperCase(),
                  });
                  if (c.mounted) Navigator.pop(c);
                } on ApiException catch (e) {
                  if (c.mounted) showMessage(c, e.userMessage);
                }
              },
              child: const Text('Save'),
            ),
          ]),
        ),
      ),
    );
  }

  Future<void> _changePassword(BuildContext context) async {
    final auth = context.read<AuthController>();
    final current = TextEditingController();
    final next = TextEditingController();
    final form = GlobalKey<FormState>();
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (c) => Padding(
        padding: EdgeInsets.fromLTRB(20, 20, 20, MediaQuery.of(c).viewInsets.bottom + 20),
        child: Form(
          key: form,
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Text('Change password', style: Theme.of(c).textTheme.titleLarge),
            const SizedBox(height: 8),
            const Text('You will be signed out on all devices afterwards.'),
            const SizedBox(height: 16),
            TextFormField(controller: current, obscureText: true, decoration: const InputDecoration(labelText: 'Current password'),
                validator: (v) => (v == null || v.isEmpty) ? 'Required' : null),
            const SizedBox(height: 12),
            TextFormField(controller: next, obscureText: true, decoration: const InputDecoration(labelText: 'New password'),
                validator: validateNewPassword),
            const SizedBox(height: 12),
            FilledButton(
              onPressed: () async {
                if (!form.currentState!.validate()) return;
                try {
                  if (c.mounted) Navigator.pop(c);
                  await auth.changePassword(current.text, next.text);
                } on ApiException catch (e) {
                  if (context.mounted) showMessage(context, e.userMessage);
                }
              },
              child: const Text('Change password'),
            ),
          ]),
        ),
      ),
    );
  }
}
