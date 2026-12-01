import 'dart:io';

import 'package:flutter/foundation.dart';

import '../../core/api_client.dart';

class FileEntry {
  final String name, path;
  final bool isDir;
  final int size;
  final DateTime modified;
  final String? contentType;
  FileEntry.fromJson(Map<String, dynamic> j)
      : name = j['name'] as String,
        path = j['path'] as String,
        isDir = j['is_dir'] as bool,
        size = j['size'] as int,
        modified = DateTime.parse(j['modified'] as String).toLocal(),
        contentType = j['content_type'] as String?;
}

class PickedFile {
  final String name;
  final int size;
  final Stream<List<int>> Function() open;
  PickedFile(this.name, this.size, this.open);
}

class Transfer {
  final String name;
  final bool upload;
  double progress = 0;
  String? error;
  bool done = false;
  Transfer(this.name, {required this.upload});
}

/// File manager state for the user's "Pocket PC Files" (also the "Pocket PC" drive inside Windows).
class FilesController extends ChangeNotifier {
  final ApiClient api;
  final Future<Directory> Function() downloadsDir;
  String path = '/';
  List<FileEntry> entries = [];
  int usedBytes = 0, quotaBytes = 0;
  bool loading = false;
  String? error;
  final transfers = <Transfer>[];

  FilesController(this.api, {required this.downloadsDir});

  static String join(String dir, String name) => dir == '/' ? '/$name' : '$dir/$name';
  static String parentOf(String p) => p == '/' || !p.contains('/') ? '/' : (p.substring(0, p.lastIndexOf('/')).isEmpty ? '/' : p.substring(0, p.lastIndexOf('/')));

  Future<void> open(String dir) async {
    loading = true;
    error = null;
    notifyListeners();
    try {
      final r = await api.get('/api/v1/files?path=${Uri.encodeQueryComponent(dir)}') as Map<String, dynamic>;
      path = r['path'] as String;
      entries = (r['entries'] as List).map((e) => FileEntry.fromJson(e as Map<String, dynamic>)).toList();
      usedBytes = r['usage']['used_bytes'] as int;
      quotaBytes = r['usage']['quota_bytes'] as int;
    } on ApiException catch (e) {
      error = e.userMessage;
    } finally {
      loading = false;
      notifyListeners();
    }
  }

  Future<void> refresh() => open(path);
  bool get atRoot => path == '/';
  Future<void> up() => open(parentOf(path));

  Future<void> upload(List<PickedFile> files) async {
    for (final f in files) {
      final t = Transfer(f.name, upload: true);
      transfers.insert(0, t);
      notifyListeners();
      if (quotaBytes > 0 && usedBytes + f.size > quotaBytes) {
        t.error = 'Not enough storage left on your plan';
        notifyListeners();
        continue;
      }
      try {
        await api.get('/api/v1/me'); // make sure the access token is fresh before streaming
        await api.uploadStream('/api/v1/files/content?path=${Uri.encodeQueryComponent(join(path, f.name))}', f.open(), f.size,
            onProgress: (sent, total) {
          t.progress = total == 0 ? 1 : sent / total;
          notifyListeners();
        });
        t.done = true;
        t.progress = 1;
      } on ApiException catch (e) {
        t.error = e.code == 'exists' ? 'A file named "${f.name}" already exists here' : e.userMessage;
      }
      notifyListeners();
    }
    await refresh();
  }

  /// Downloads to the app's Downloads folder and returns the local file.
  Future<File?> download(FileEntry e) async {
    final t = Transfer(e.name, upload: false);
    transfers.insert(0, t);
    notifyListeners();
    try {
      final dir = await downloadsDir();
      final f = await api.downloadToFile('/api/v1/files/content?path=${Uri.encodeQueryComponent(e.path)}', File('${dir.path}/${e.name}'),
          onProgress: (got, total) {
        t.progress = (total == null || total == 0) ? 0 : got / total;
        notifyListeners();
      });
      t.done = true;
      t.progress = 1;
      notifyListeners();
      return f;
    } on ApiException catch (err) {
      t.error = err.userMessage;
      notifyListeners();
      return null;
    }
  }

  Future<String?> _act(Future<void> Function() fn) async {
    try {
      await fn();
      await refresh();
      return null;
    } on ApiException catch (e) {
      return e.code == 'exists' ? 'Something with that name already exists' : e.userMessage;
    }
  }

  Future<String?> newFolder(String name) => _act(() async => api.post('/api/v1/files/folder', {'path': join(path, name.trim())}));

  Future<String?> rename(FileEntry e, String newName) =>
      _act(() async => api.post('/api/v1/files/move', {'from_path': e.path, 'to_path': join(path, newName.trim())}));

  Future<String?> remove(FileEntry e) => _act(() async => api.delete('/api/v1/files?path=${Uri.encodeQueryComponent(e.path)}'));

  void clearFinished() {
    transfers.removeWhere((t) => t.done || t.error != null);
    notifyListeners();
  }
}
