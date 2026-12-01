import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/api_client.dart';
import '../../core/async_view.dart';
import '../../core/format.dart';
import '../../core/models.dart';
import '../auth/auth_controller.dart';

const _faq = [
  ('Is this a real Windows computer?',
      'Yes. Pocket PC starts a genuine, licensed Windows machine in a cloud data centre and streams its screen to your phone. '
          'Programs really run on that machine.'),
  ('Does my phone become faster?',
      'No. Your phone only displays the desktop. The cloud PC\'s CPU, memory and storage come from your plan.'),
  ('Are my files kept when I stop the PC?',
      'Yes. Stopping shuts the machine down but keeps its disk, so your files and installed apps are there next time.'),
  ('How do free minutes work?',
      'The Free plan includes a daily allowance that resets at midnight UTC. The PC stops automatically when it runs out.'),
  ('The desktop is slow or blurry',
      'Open Settings and choose Basic mode, move closer to your Wi-Fi router, or switch to 5G/Wi-Fi.'),
];

class SupportScreen extends StatefulWidget {
  const SupportScreen({super.key});
  @override
  State<SupportScreen> createState() => _SupportScreenState();
}

class _SupportScreenState extends State<SupportScreen> {
  int _version = 0;

  @override
  Widget build(BuildContext context) {
    final auth = context.read<AuthController>();
    final theme = Theme.of(context);
    return Scaffold(
      appBar: AppBar(title: const Text('Help & support')),
      floatingActionButton: FloatingActionButton.extended(
        key: const Key('new_ticket'),
        onPressed: () async {
          final sent = await showModalBottomSheet<bool>(context: context, isScrollControlled: true, builder: (_) => const _TicketForm());
          if (sent == true && context.mounted) {
            setState(() => _version++);
            showMessage(context, 'Message sent. We will reply in the app.');
          }
        },
        icon: const Icon(Icons.chat_outlined),
        label: const Text('Contact us'),
      ),
      body: ListView(padding: const EdgeInsets.fromLTRB(16, 16, 16, 96), children: [
        Text('Frequently asked', style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
        const SizedBox(height: 8),
        Card(
          child: Column(children: [
            for (final (q, a) in _faq)
              ExpansionTile(title: Text(q), childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 16), children: [Text(a)]),
          ]),
        ),
        const SizedBox(height: 16),
        Text('Your messages', style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
        const SizedBox(height: 8),
        SizedBox(
          height: 400,
          child: AsyncView<List<SupportTicket>>(
            key: ValueKey(_version),
            load: () async => ((await auth.api.get('/api/v1/me/support')) as List)
                .map((e) => SupportTicket.fromJson(e as Map<String, dynamic>))
                .toList(),
            builder: (context, tickets, _) => tickets.isEmpty
                ? const Card(child: ListTile(title: Text('No messages yet')))
                : ListView(children: [
                    for (final t in tickets)
                      Card(
                        child: ExpansionTile(
                          title: Text(t.subject),
                          subtitle: Text('${formatDate(t.createdAt)} · ${t.status}'),
                          childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                          expandedCrossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(t.message),
                            if (t.adminReply != null) ...[
                              const Divider(),
                              Text('Pocket PC support', style: theme.textTheme.labelLarge),
                              Text(t.adminReply!),
                            ],
                          ],
                        ),
                      ),
                  ]),
          ),
        ),
      ]),
    );
  }
}

class _TicketForm extends StatefulWidget {
  const _TicketForm();
  @override
  State<_TicketForm> createState() => _TicketFormState();
}

class _TicketFormState extends State<_TicketForm> {
  final _form = GlobalKey<FormState>();
  final _subject = TextEditingController();
  final _message = TextEditingController();
  String _category = 'connection';
  bool _includeDevice = true;
  bool _busy = false;
  String? _error;

  Future<void> _send() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    final auth = context.read<AuthController>();
    try {
      final caps = _includeDevice ? (auth.device.capabilities ?? await auth.device.detect()) : null;
      await auth.api.post('/api/v1/me/support', {
        'category': _category,
        'subject': _subject.text.trim(),
        'message': _message.text.trim(),
        if (caps != null) 'device_info': caps.raw,
      });
      if (mounted) Navigator.pop(context, true);
    } on ApiException catch (e) {
      setState(() => _error = e.userMessage);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.fromLTRB(20, 20, 20, MediaQuery.of(context).viewInsets.bottom + 20),
      child: Form(
        key: _form,
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Text('Contact support', style: Theme.of(context).textTheme.titleLarge),
          const SizedBox(height: 12),
          if (_error != null) Text(_error!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
          DropdownButtonFormField<String>(
            initialValue: _category,
            isExpanded: true,
            decoration: const InputDecoration(labelText: 'Topic'),
            items: const [
              DropdownMenuItem(value: 'connection', child: Text('Connecting to my PC')),
              DropdownMenuItem(value: 'performance', child: Text('Speed / quality')),
              DropdownMenuItem(value: 'files', child: Text('Files & storage')),
              DropdownMenuItem(value: 'billing', child: Text('Plans & billing')),
              DropdownMenuItem(value: 'account', child: Text('My account')),
              DropdownMenuItem(value: 'other', child: Text('Something else')),
            ],
            onChanged: (v) => setState(() => _category = v ?? 'other'),
          ),
          const SizedBox(height: 12),
          TextFormField(
            key: const Key('ticket_subject'),
            controller: _subject,
            decoration: const InputDecoration(labelText: 'Subject'),
            validator: (v) => (v == null || v.trim().length < 3) ? 'At least 3 characters' : null,
          ),
          const SizedBox(height: 12),
          TextFormField(
            key: const Key('ticket_message'),
            controller: _message,
            minLines: 4,
            maxLines: 8,
            decoration: const InputDecoration(labelText: 'What happened?'),
            validator: (v) => (v == null || v.trim().length < 10) ? 'Please describe the problem (10+ characters)' : null,
          ),
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            value: _includeDevice,
            onChanged: (v) => setState(() => _includeDevice = v),
            title: const Text('Include phone model & network details'),
          ),
          FilledButton(key: const Key('ticket_send'), onPressed: _busy ? null : _send, child: const Text('Send')),
        ]),
      ),
    );
  }
}
