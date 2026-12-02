import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/config.dart';

/// Lets the user point the app at a different Pocket PC server (no rebuild needed). The address is checked by
/// calling the server's /health endpoint before it is saved.
Future<void> showServerDialog(BuildContext context, ApiClient api) async {
  final ctl = TextEditingController(text: api.baseUrl);
  String? error;
  var busy = false;
  await showDialog<void>(
    context: context,
    builder: (d) => StatefulBuilder(
      builder: (d, setState) => AlertDialog(
        title: const Text('Pocket PC server'),
        content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Text('Only change this if your Pocket PC provider gave you a new server address.'),
          const SizedBox(height: 12),
          TextField(
            key: const Key('server_url'),
            controller: ctl,
            keyboardType: TextInputType.url,
            autocorrect: false,
            decoration: InputDecoration(labelText: 'Server address', hintText: 'https://api.example.com', errorText: error),
          ),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(d), child: const Text('Cancel')),
          FilledButton(
            key: const Key('server_save'),
            onPressed: busy
                ? null
                : () async {
                    final problem = AppConfig.validate(ctl.text);
                    if (problem != null) {
                      setState(() => error = problem);
                      return;
                    }
                    final url = AppConfig.normalise(ctl.text);
                    setState(() {
                      busy = true;
                      error = null;
                    });
                    final previous = api.baseUrl;
                    api.baseUrl = url;
                    try {
                      final r = await api.get('/health') as Map<String, dynamic>?;
                      if (r?['status'] != 'ok') throw ApiException(0, 'not_pocketpc', 'Not a Pocket PC server');
                      await AppConfig.save(url);
                      if (d.mounted) Navigator.pop(d);
                    } on ApiException catch (e) {
                      api.baseUrl = previous;
                      setState(() {
                        busy = false;
                        error = e.isNetwork ? 'Could not reach that server' : 'That is not a Pocket PC server';
                      });
                    }
                  },
            child: const Text('Check & save'),
          ),
        ],
      ),
    ),
  );
}
