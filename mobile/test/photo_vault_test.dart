import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:drift/drift.dart' show Value;
import 'package:drift/native.dart';
import 'package:flutter/services.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:image_picker/image_picker.dart';
import 'package:path/path.dart' as p;
import 'package:sagastock_mobile/src/core/connectivity/connectivity_service.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/database/database_vault.dart';
import 'package:sagastock_mobile/src/core/files/photo_vault.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/core/sync/offline_operation_service.dart';
import 'package:sagastock_mobile/src/core/sync/offline_request_data.dart';
import 'package:sagastock_mobile/src/core/sync/sync_service.dart';
import 'package:sqlite3/sqlite3.dart' as raw;

/// Un faux réseau, toujours là.
class _Network implements ConnectivityService {
  @override
  Future<bool> get hasNetwork async => true;
  @override
  Stream<bool> get networkChanges => const Stream.empty();
}

/// Une fausse photo, avec un mot facile à retrouver s'il était en clair.
Uint8List photo(String word) =>
    Uint8List.fromList([0xFF, 0xD8, ...utf8.encode(word * 50), 0xFF, 0xD9]);

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late AppDatabase database;
  late Directory home;
  late PhotoVault vault;

  String documents(String name) =>
      p.join(home.path, 'docs', 'private', 'prescriptions', name);
  String cache(String name) => p.join(home.path, 'cache', name);
  File write(String path, Uint8List bytes) => File(path)
    ..createSync(recursive: true)
    ..writeAsBytesSync(bytes);

  setUp(() {
    home = Directory.systemTemp.createTempSync('c2-');
    database = AppDatabase.forTesting(NativeDatabase.memory());
    vault = PhotoVault(database: database);
    FlutterSecureStorage.setMockInitialValues({
      'auth_token': 'jeton',
      'cached_user': jsonEncode({'id': 'agent'}),
    });
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(
          const MethodChannel('plugins.flutter.io/path_provider'),
          (call) async => p.join(
            home.path,
            call.method == 'getTemporaryDirectory' ? 'cache' : 'docs',
          ),
        );
  });
  tearDown(() async {
    await database.close();
    home.deleteSync(recursive: true);
  });

  Future<void> queue(
    String id,
    Map<String, dynamic> payload, {
    String status = 'pending',
  }) => database.enqueueOperation(
    OfflineOperationsCompanion.insert(
      operationId: id,
      idempotencyKey: id,
      ownerUserId: 'agent',
      entityType: 'clinical',
      method: 'POST',
      endpoint: '/organizations/o1/dispensations',
      payloadJson: jsonEncode(payload),
      status: Value(status),
      createdAt: DateTime.now().toUtc(),
      updatedAt: DateTime.now().toUtc(),
    ),
  );

  Future<int> photos() async =>
      (await database.select(database.privateAttachments).get()).length;

  test('prise : dans la base, et plus aucune copie en clair', () async {
    final small = write(cache('scaled_rx.jpg'), photo('PALU'));
    final big = write(cache('rx.jpg'), photo('PALU'));
    // L'ancienne « Galerie » laissait une copie dans un sous-dossier.
    final hidden = write(cache(p.join('abc', '100.jpg')), photo('PALU'));
    // Une photo importée peut avoir un autre format.
    final imported = [
      for (final end in ['webp', 'heic', 'heif'])
        write(cache(p.join('def', 'photo.$end')), photo('PALU')),
    ];
    // Un logo choisi sans Internet attend encore son envoi : on n'y touche pas.
    final logo = write(cache('logo.png'), photo('LOGO'));
    await queue('ong', {'_attachment_path': logo.path});

    final id = await vault.keep(XFile(small.path));
    expect(await database.attachmentBytes(id), photo('PALU'));
    expect(small.existsSync(), isFalse);
    expect(big.existsSync(), isFalse, reason: 'la grande photo aussi');
    expect(hidden.existsSync(), isFalse);
    for (final copy in imported) {
      expect(copy.existsSync(), isFalse, reason: copy.path);
    }
    expect(logo.existsSync(), isTrue);
  });

  test('sans Internet : gardée, puis envoyée une fois et effacée', () async {
    final id = await vault.keep(
      XFile(write(cache('scaled_rx.jpg'), photo('PALU')).path),
    );
    await queue('remise', {'_attachment_id': id, 'allow_partial': false});
    var answer = 503;
    final sent = <List<int>>[];
    final service = SyncService(
      database: database,
      ownerUserId: 'agent',
      connectivity: _Network(),
      sender: (operation) async {
        final form =
            await prepareOfflineRequestData(
                  operation.payload,
                  database: database,
                )
                as FormData;
        final file = form.files.single.value;
        sent.add(await file.finalize().expand((part) => part).toList());
        if (answer != 200) {
          final request = RequestOptions(path: operation.endpoint);
          throw DioException(
            requestOptions: request,
            response: Response(requestOptions: request, statusCode: answer),
          );
        }
        return null;
      },
    );
    // Panne du serveur, puis refus : la photo reste.
    await service.syncNow(force: true);
    expect(await photos(), 1);
    answer = 422;
    await service.syncNow(force: true);
    expect(await photos(), 1);
    // Corrigée, puis reçue : la photo part.
    await database.retryOperation('remise');
    answer = 200;
    sent.clear();
    await service.syncNow(force: true);
    await service.syncNow(force: true);
    expect(sent, hasLength(1));
    expect(sent.single, photo('PALU'));
    expect(await photos(), 0);
  });

  test('avec Internet : effacée seulement si le serveur dit oui', () async {
    final id = await vault.keep(
      XFile(write(cache('scaled_rx.jpg'), photo('PALU')).path),
    );
    var status = 422;
    final dio = Dio(BaseOptions(baseUrl: 'https://example.test'))
      ..interceptors.add(
        InterceptorsWrapper(
          onRequest: (options, handler) {
            final answer = Response<void>(
              requestOptions: options,
              statusCode: status,
            );
            status == 200
                ? handler.resolve(answer)
                : handler.reject(
                    DioException(requestOptions: options, response: answer),
                  );
          },
        ),
      );
    final service = OfflineOperationService(
      client: ApiClient(dio: dio),
      database: database,
    );
    Future<bool> send() => service.execute(
      method: 'POST',
      endpoint: '/organizations/o1/dispensations',
      payload: {'_attachment_id': id},
      entityType: 'clinical',
    );
    await expectLater(send(), throwsA(isA<DioException>()));
    expect(await photos(), 1);
    status = 200;
    expect(await send(), isTrue);
    expect(await photos(), 0);
  });

  test('anciennes photos : celle qui attend est mise à l’abri, celle déjà '
      'envoyée est effacée', () async {
    final waiting = write(documents('attend.jpg'), photo('ATTEND'));
    final refused = write(documents('refusee.jpg'), photo('REFUS'));
    final sent = write(documents('envoyee.jpg'), photo('PARTIE'));
    await queue('a', {'_attachment_path': waiting.path, 'patient_id': 'p1'});
    await queue('b', {'_attachment_path': refused.path}, status: 'failed');

    await vault.tidy();
    await vault.tidy();
    expect(waiting.existsSync(), isFalse);
    expect(refused.existsSync(), isFalse);
    expect(sent.existsSync(), isFalse);
    expect(await photos(), 2);
    final operation = (await database.operationById('a'))!;
    expect(operation.payload['patient_id'], 'p1');
    expect(operation.payload.containsKey('_attachment_path'), isFalse);
    expect(
      await database.attachmentBytes('${operation.payload['_attachment_id']}'),
      photo('ATTEND'),
    );
    expect((await database.operationById('b'))!.status, 'failed');
  });

  test('remise abandonnée ou oubliée : la photo ne traîne pas', () async {
    await database.putAttachment('fraiche', photo('A'));
    await database.putAttachment('vieille', photo('B'));
    await database.putAttachment('utile', photo('C'));
    await queue('remise', {'_attachment_id': 'utile'});
    final old = DateTime.now().toUtc().subtract(const Duration(days: 2));
    for (final id in ['vieille', 'utile']) {
      await (database.update(database.privateAttachments)
            ..where((row) => row.attachmentId.equals(id)))
          .write(PrivateAttachmentsCompanion(createdAt: Value(old)));
    }
    await vault.tidy();
    expect(await database.attachmentBytes('vieille'), isNull);
    expect(await database.attachmentBytes('fraiche'), isNotNull);
    expect(await database.attachmentBytes('utile'), isNotNull);
    await database.discardOperation('remise');
    expect(await database.attachmentBytes('utile'), isNull);
  });

  test('une base de la version d’avant reçoit le tiroir des photos, sans '
      'rien perdre, et la photo est illisible dans le fichier', () async {
    final path = p.join(home.path, 'pharmacare.sqlite');
    final key = 'ab' * 32;
    AppDatabase open() => AppDatabase.forTesting(
      NativeDatabase(File(path), setup: (db) => unlockDatabase(db, key)),
    );
    var file = open();
    await file.putEntity(
      localId: 'f1',
      entityType: 'patients',
      ownerUserId: 'agent',
      payload: const {'name': 'Awa'},
    );
    await file.close();
    // On revient à la version 1 : sans tiroir des photos.
    final old = raw.sqlite3.open(path);
    unlockDatabase(old, key);
    old.execute('DROP TABLE private_attachments; PRAGMA user_version = 1;');
    old.close();

    file = open();
    expect(
      await file.entitiesFor(entityType: 'patients', ownerUserId: 'agent'),
      hasLength(1),
    );
    await file.putAttachment('rx', photo('PALUDISME'));
    await file.close();
    final content = latin1.decode(File(path).readAsBytesSync());
    expect(content.contains('PALUDISME'), isFalse);
    expect(content.contains('Awa'), isFalse);
  });
}
