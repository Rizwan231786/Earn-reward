import 'dart:io';

import 'package:file_picker/file_picker.dart';
import 'package:material_ui/material_ui.dart';
import 'package:path_provider/path_provider.dart';
import 'package:provider/provider.dart';
import 'package:share_plus/share_plus.dart';

import '../../core/async_view.dart';
import '../../core/format.dart';
import '../auth/auth_controller.dart';
import 'files_controller.dart';

/// Same rules the server enforces (names must be valid on Windows).
String? validateFileName(String? v) {
  final s = (v ?? '').trim();
  if (s.isEmpty) return 'Enter a name';
  if (s.length > 255) return 'Name is too long';
  if (RegExp(r'[<>:"/\\|?*\x00-\x1f]').hasMatch(s)) return r'Names cannot contain < > : " / \ | ? *';
  if (s == '.' || s == '..' || s.endsWith('.')) return 'Names cannot end with a dot';
  const reserved = {'CON', 'PRN', 'AUX', 'NUL', 'COM1', 'COM2', 'COM3', 'COM4', 'LPT1', 'LPT2', 'LPT3'};
  if (reserved.contains(s.split('.').first.toUpperCase())) return 'That name is reserved by Windows';
  return null;
}

String formatBytes(int b) {
  if (b < 1024) return '$b B';
  if (b < 1024 * 1024) return '${(b / 1024).toStringAsFixed(1)} KB';
  if (b < 1024 * 1024 * 1024) return '${(b / (1024 * 1024)).toStringAsFixed(1)} MB';
  return '${(b / (1024 * 1024 * 1024)).toStringAsFixed(2)} GB';
}

IconData iconFor(FileEntry e) {
  if (e.isDir) return Icons.folder;
  final t = e.contentType ?? '';
  if (t.startsWith('image/')) return Icons.image_outlined;
  if (t.startsWith('video/')) return Icons.movie_outlined;
  if (t.startsWith('audio/')) return Icons.audiotrack;
  if (t == 'application/pdf') return Icons.picture_as_pdf_outlined;
  if (t.contains('zip') || t.contains('compressed')) return Icons.folder_zip_outlined;
  if (e.name.toLowerCase().endsWith('.exe') || e.name.toLowerCase().endsWith('.msi')) return Icons.install_desktop;
  return Icons.insert_drive_file_outlined;
}

typedef FilePickerFn = Future<List<PickedFile>> Function();
typedef ShareFn = Future<void> Function(File file);

Future<List<PickedFile>> pickWithSystemPicker() async {
  final picked = await FilePicker.pickFiles(); // Android system document picker; multiple selection allowed
  final out = <PickedFile>[];
  for (final f in picked) {
    final size = f.lengthSync() ?? await f.length();
    if (size == null) continue;
    out.add(PickedFile(f.name, size, f.readAsByteStream)); // streamed, never fully loaded in memory
  }
  return out;
}

Future<void> shareFile(File f) async {
  await SharePlus.instance.share(ShareParams(files: [XFile(f.path)]));
}

Future<Directory> appDownloadsDir() async => Directory('${(await getApplicationDocumentsDirectory()).path}/Downloads');

class FilesScreen extends StatelessWidget {
  final FilePickerFn picker;
  final ShareFn share;
  final Future<Directory> Function() downloadsDir;
  const FilesScreen({super.key, this.picker = pickWithSystemPicker, this.share = shareFile, this.downloadsDir = appDownloadsDir});

  @override
  Widget build(BuildContext context) {
    final api = context.read<AuthController>().api;
    return ChangeNotifierProvider(
      create: (_) => FilesController(api, downloadsDir: downloadsDir)..open('/'),
      child: _FilesView(picker: picker, share: share),
    );
  }
}

class _FilesView extends StatelessWidget {
  final FilePickerFn picker;
  final ShareFn share;
  const _FilesView({required this.picker, required this.share});

  Future<String?> _askName(BuildContext context, String title, {String initial = ''}) {
    final ctl = TextEditingController(text: initial);
    final form = GlobalKey<FormState>();
    return showDialog<String>(
      context: context,
      builder: (d) => AlertDialog(
        title: Text(title),
        content: Form(
          key: form,
          child: TextFormField(key: const Key('name_field'), controller: ctl, autofocus: true, validator: validateFileName),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(d), child: const Text('Cancel')),
          FilledButton(
            key: const Key('name_ok'),
            onPressed: () {
              if (form.currentState!.validate()) Navigator.pop(d, ctl.text.trim());
            },
            child: const Text('OK'),
          ),
        ],
      ),
    );
  }

  Future<void> _actions(BuildContext context, FilesController c, FileEntry e) async {
    final action = await showModalBottomSheet<String>(
      context: context,
      builder: (s) => SafeArea(
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          ListTile(title: Text(e.name, style: const TextStyle(fontWeight: FontWeight.w700)), subtitle: Text('${formatBytes(e.size)} · ${formatDate(e.modified)}')),
          ListTile(key: const Key('act_download'), leading: const Icon(Icons.download), title: const Text('Download to phone & open'),
              onTap: () => Navigator.pop(s, 'download')),
          ListTile(key: const Key('act_rename'), leading: const Icon(Icons.drive_file_rename_outline), title: const Text('Rename'),
              onTap: () => Navigator.pop(s, 'rename')),
          ListTile(key: const Key('act_delete'), leading: const Icon(Icons.delete_outline, color: Colors.red), title: const Text('Delete'),
              onTap: () => Navigator.pop(s, 'delete')),
        ]),
      ),
    );
    if (!context.mounted || action == null) return;
    String? err;
    switch (action) {
      case 'download':
        final f = await c.download(e);
        if (f != null) await share(f);
      case 'rename':
        final name = await _askName(context, 'Rename', initial: e.name);
        if (name != null && name != e.name) err = await c.rename(e, name);
      case 'delete':
        final ok = await showDialog<bool>(
          context: context,
          builder: (d) => AlertDialog(
            title: Text('Delete ${e.isDir ? 'folder' : 'file'}?'),
            content: Text('"${e.name}" will be removed from your Pocket PC storage and from the Pocket PC drive in Windows.'),
            actions: [
              TextButton(onPressed: () => Navigator.pop(d, false), child: const Text('Cancel')),
              FilledButton(key: const Key('confirm_delete'), onPressed: () => Navigator.pop(d, true), child: const Text('Delete')),
            ],
          ),
        );
        if (ok == true) err = await c.remove(e);
    }
    if (err != null && context.mounted) showMessage(context, err);
  }

  @override
  Widget build(BuildContext context) {
    final c = context.watch<FilesController>();
    final theme = Theme.of(context);
    final pct = c.quotaBytes == 0 ? 0.0 : (c.usedBytes / c.quotaBytes).clamp(0, 1).toDouble();
    return PopScope(
      canPop: c.atRoot,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) c.up();
      },
      child: Scaffold(
        appBar: AppBar(
          leading: c.atRoot ? null : IconButton(key: const Key('folder_up'), icon: const Icon(Icons.arrow_back), onPressed: c.up),
          title: Text(c.atRoot ? 'Files' : c.path.split('/').last),
          actions: [
            IconButton(
              key: const Key('new_folder'),
              tooltip: 'New folder',
              icon: const Icon(Icons.create_new_folder_outlined),
              onPressed: () async {
                final name = await _askName(context, 'New folder');
                if (name == null) return;
                final err = await c.newFolder(name);
                if (err != null && context.mounted) showMessage(context, err);
              },
            ),
          ],
        ),
        floatingActionButton: FloatingActionButton.extended(
          key: const Key('upload'),
          onPressed: () async {
            final picked = await picker();
            if (picked.isNotEmpty) await c.upload(picked);
          },
          icon: const Icon(Icons.upload),
          label: const Text('Upload'),
        ),
        body: RefreshIndicator(
          onRefresh: c.refresh,
          child: ListView(padding: const EdgeInsets.fromLTRB(12, 8, 12, 96), children: [
            Card(
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Row(children: [
                    const Icon(Icons.cloud_outlined),
                    const SizedBox(width: 8),
                    Expanded(child: Text('${formatBytes(c.usedBytes)} of ${formatBytes(c.quotaBytes)} used', key: const Key('usage_text'))),
                  ]),
                  const SizedBox(height: 8),
                  LinearProgressIndicator(value: pct, minHeight: 6, borderRadius: BorderRadius.circular(3)),
                  const SizedBox(height: 8),
                  Text('Inside Windows these files are on the "Pocket PC" drive in File Explorer while you are connected.',
                      style: theme.textTheme.bodySmall),
                ]),
              ),
            ),
            for (final t in c.transfers.take(5))
              Card(
                child: ListTile(
                  dense: true,
                  leading: Icon(t.error != null ? Icons.error_outline : (t.upload ? Icons.upload : Icons.download),
                      color: t.error != null ? Colors.red : null),
                  title: Text(t.name, maxLines: 1, overflow: TextOverflow.ellipsis),
                  subtitle: t.error != null
                      ? Text(t.error!, key: const Key('transfer_error'))
                      : LinearProgressIndicator(value: t.done ? 1 : (t.progress == 0 ? null : t.progress)),
                  trailing: t.done ? const Icon(Icons.check_circle, color: Colors.green) : null,
                ),
              ),
            if (c.transfers.any((t) => t.done || t.error != null))
              Align(alignment: Alignment.centerRight, child: TextButton(onPressed: c.clearFinished, child: const Text('Clear finished'))),
            if (c.error != null) Padding(padding: const EdgeInsets.all(16), child: Text(c.error!, style: TextStyle(color: theme.colorScheme.error))),
            if (c.loading && c.entries.isEmpty) const Padding(padding: EdgeInsets.all(32), child: Center(child: CircularProgressIndicator())),
            if (!c.loading && c.entries.isEmpty && c.error == null)
              const Padding(
                padding: EdgeInsets.all(32),
                child: Column(children: [
                  Icon(Icons.folder_open, size: 56),
                  SizedBox(height: 8),
                  Text('No files here yet', key: Key('files_empty')),
                  SizedBox(height: 4),
                  Text('Upload documents, photos or installers from your phone, then open them on your PC.', textAlign: TextAlign.center),
                ]),
              ),
            for (final e in c.entries)
              ListTile(
                key: Key('entry_${e.name}'),
                leading: Icon(iconFor(e), color: e.isDir ? theme.colorScheme.primary : null),
                title: Text(e.name, maxLines: 1, overflow: TextOverflow.ellipsis),
                subtitle: Text(e.isDir ? 'Folder' : '${formatBytes(e.size)} · ${formatDate(e.modified)}'),
                trailing: IconButton(icon: const Icon(Icons.more_vert), onPressed: () => _actions(context, c, e)),
                onTap: () => e.isDir ? c.open(e.path) : _actions(context, c, e),
              ),
          ]),
        ),
      ),
    );
  }
}
