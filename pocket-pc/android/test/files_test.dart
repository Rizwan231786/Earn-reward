import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pocket_pc/core/api_client.dart';
import 'package:pocket_pc/core/token_store.dart';
import 'package:pocket_pc/features/auth/auth_controller.dart';
import 'package:pocket_pc/features/files/files_controller.dart';
import 'package:pocket_pc/features/files/files_screen.dart';
import 'package:provider/provider.dart';

import 'fake_backend.dart';

Future<void> settle(WidgetTester t) async {
  for (var i = 0; i < 4; i++) {
    await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 20)));
    await t.pump(const Duration(milliseconds: 100));
  }
}

void main() {
  test('file name validation mirrors server rules', () {
    expect(validateFileName('Report 2026.pdf'), isNull);
    expect(validateFileName('a/b'), isNotNull);
    expect(validateFileName('what?'), isNotNull);
    expect(validateFileName('CON.txt'), isNotNull);
    expect(validateFileName('trailing.'), isNotNull);
    expect(validateFileName('  '), isNotNull);
  });

  test('path helpers', () {
    expect(FilesController.join('/', 'a.txt'), '/a.txt');
    expect(FilesController.join('/Docs', 'a.txt'), '/Docs/a.txt');
    expect(FilesController.parentOf('/Docs/Sub'), '/Docs');
    expect(FilesController.parentOf('/Docs'), '/');
  });

  testWidgets('upload, browse folders, rename, download+share, delete', (tester) async {
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 2.75;
    addTearDown(tester.view.reset);
    final fb = FakeBackend();
    final store = MemoryTokenStore();
    await store.write(const Tokens('a', 'r'));
    final auth = AuthController(ApiClient(baseUrl: 'http://x', tokens: store, client: fb.client));
    final tmp = (await tester.runAsync(() => Directory.systemTemp.createTemp('ppc_files_test')))!;
    addTearDown(() => tmp.delete(recursive: true));
    final shared = <String>[];
    final content = utf8.encode('quarterly numbers\n' * 100);

    await tester.pumpWidget(ChangeNotifierProvider.value(
      value: auth,
      child: MaterialApp(
        home: FilesScreen(
          picker: () async => [PickedFile('report.txt', content.length, () => Stream.fromIterable([content.sublist(0, 500), content.sublist(500)]))],
          share: (f) async => shared.add(f.readAsStringSync()),
          downloadsDir: () async => tmp,
        ),
      ),
    ));
    await settle(tester);
    expect(find.byKey(const Key('files_empty')), findsOneWidget);
    expect(find.textContaining('5.00 GB'), findsOneWidget);

    // Upload streams the picked file to PUT /files/content.
    await tester.tap(find.byKey(const Key('upload')));
    await settle(tester);
    expect(fb.files['/report.txt'], content);
    expect(find.byKey(const Key('entry_report.txt')), findsOneWidget);
    expect(find.byIcon(Icons.check_circle), findsOneWidget);

    // New folder, open it, go back.
    await tester.tap(find.byKey(const Key('new_folder')));
    await settle(tester);
    await tester.enterText(find.byKey(const Key('name_field')), 'bad|name');
    await tester.tap(find.byKey(const Key('name_ok')));
    await settle(tester);
    expect(find.textContaining('Names cannot contain'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('name_field')), 'Docs');
    await tester.tap(find.byKey(const Key('name_ok')));
    await settle(tester);
    expect(fb.files.containsKey('/Docs') && fb.files['/Docs'] == null, isTrue);
    await tester.tap(find.byKey(const Key('entry_Docs')));
    await settle(tester);
    expect(find.text('Docs'), findsOneWidget); // title
    await tester.tap(find.byKey(const Key('folder_up')));
    await settle(tester);

    // Rename.
    await tester.tap(find.byKey(const Key('entry_report.txt')));
    await settle(tester);
    await tester.tap(find.byKey(const Key('act_rename')));
    await settle(tester);
    await tester.enterText(find.byKey(const Key('name_field')), 'q4.txt');
    await tester.tap(find.byKey(const Key('name_ok')));
    await settle(tester);
    expect(fb.files.containsKey('/q4.txt'), isTrue);

    // Download -> written to the phone, then handed to the share sheet.
    await tester.tap(find.byKey(const Key('entry_q4.txt')));
    await settle(tester);
    await tester.tap(find.byKey(const Key('act_download')));
    for (var i = 0; i < 50 && shared.isEmpty; i++) {
      await settle(tester); // real file I/O needs real time between fake-async pumps
    }
    expect(shared.single, utf8.decode(content));
    expect(File('${tmp.path}/q4.txt').existsSync(), isTrue);

    // Delete with confirmation.
    await tester.tap(find.byKey(const Key('entry_q4.txt')));
    await settle(tester);
    await tester.tap(find.byKey(const Key('act_delete')));
    await settle(tester);
    await tester.tap(find.byKey(const Key('confirm_delete')));
    await settle(tester);
    expect(fb.files.containsKey('/q4.txt'), isFalse);
    expect(find.byKey(const Key('entry_q4.txt')), findsNothing);
  });

  testWidgets('client refuses uploads that exceed the plan quota', (tester) async {
    final fb = FakeBackend()..quotaBytes = 1000;
    final store = MemoryTokenStore();
    await store.write(const Tokens('a', 'r'));
    final auth = AuthController(ApiClient(baseUrl: 'http://x', tokens: store, client: fb.client));
    await tester.pumpWidget(ChangeNotifierProvider.value(
      value: auth,
      child: MaterialApp(home: FilesScreen(picker: () async => [PickedFile('big.iso', 5000, () => Stream.value(List.filled(5000, 0)))])),
    ));
    await settle(tester);
    await tester.tap(find.byKey(const Key('upload')));
    await settle(tester);
    expect(find.byKey(const Key('transfer_error')), findsOneWidget);
    expect(fb.files, isEmpty);
  });
}
