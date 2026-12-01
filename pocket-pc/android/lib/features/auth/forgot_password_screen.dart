import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/api_client.dart';
import 'auth_controller.dart';
import 'auth_scaffold.dart';
import 'validators.dart';

class ForgotPasswordScreen extends StatefulWidget {
  const ForgotPasswordScreen({super.key});
  @override
  State<ForgotPasswordScreen> createState() => _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends State<ForgotPasswordScreen> {
  final _form = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _code = TextEditingController();
  final _password = TextEditingController();
  bool _codeSent = false, _busy = false;
  String? _error, _info;

  Future<void> _run(Future<void> Function() fn) async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await fn();
    } on ApiException catch (e) {
      setState(() => _error = e.userMessage);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _send() => _run(() async {
        final api = context.read<AuthController>().api;
        final r = await api.post('/api/v1/auth/password-reset/request', {'email': _email.text.trim()}, false) as Map<String, dynamic>;
        setState(() {
          _codeSent = true;
          _info = r['message'] as String?;
        });
      });

  Future<void> _confirm() => _run(() async {
        final api = context.read<AuthController>().api;
        await api.post('/api/v1/auth/password-reset/confirm',
            {'email': _email.text.trim(), 'code': _code.text.trim(), 'new_password': _password.text}, false);
        if (!mounted) return;
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Password changed. Sign in with your new password.')));
        context.go('/login');
      });

  @override
  Widget build(BuildContext context) {
    return AuthScaffold(
      title: 'Reset password',
      subtitle: _codeSent ? 'Enter the 6-digit code we emailed you' : "We'll email you a code",
      child: Form(
        key: _form,
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          if (_error != null) ErrorBanner(_error!),
          if (_info != null && _codeSent) Padding(padding: const EdgeInsets.only(bottom: 12), child: Text(_info!, key: const Key('reset_info'))),
          TextFormField(
            key: const Key('reset_email'),
            controller: _email,
            enabled: !_codeSent,
            keyboardType: TextInputType.emailAddress,
            decoration: const InputDecoration(labelText: 'Email', prefixIcon: Icon(Icons.mail_outline)),
            validator: validateEmail,
          ),
          if (_codeSent) ...[
            const SizedBox(height: 14),
            TextFormField(
              key: const Key('reset_code'),
              controller: _code,
              keyboardType: TextInputType.number,
              maxLength: 6,
              decoration: const InputDecoration(labelText: '6-digit code', prefixIcon: Icon(Icons.pin_outlined)),
              validator: (v) => RegExp(r'^\d{6}$').hasMatch((v ?? '').trim()) ? null : 'Enter the 6 digits from the email',
            ),
            const SizedBox(height: 6),
            TextFormField(
              key: const Key('reset_password'),
              controller: _password,
              obscureText: true,
              decoration: const InputDecoration(labelText: 'New password', prefixIcon: Icon(Icons.lock_outline)),
              validator: validateNewPassword,
            ),
          ],
          const SizedBox(height: 20),
          FilledButton(
            key: const Key('reset_submit'),
            onPressed: _busy ? null : (_codeSent ? _confirm : _send),
            child: Text(_codeSent ? 'Set new password' : 'Send code'),
          ),
          TextButton(onPressed: () => context.go('/login'), child: const Text('Back to sign in')),
        ]),
      ),
    );
  }
}
