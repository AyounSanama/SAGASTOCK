// Vérifie le chiffrement de la base du téléphone (lot C1).
import 'dart:convert';
import 'dart:io';

import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/database/database_connection_native.dart';
import 'package:sagastock_mobile/src/core/database/database_vault.dart';
import 'package:sagastock_mobile/src/core/database/local_database_gate.dart';
import 'package:sagastock_mobile/src/core/database/local_database_key.dart';
import 'package:sagastock_mobile/src/core/database/local_database_status.dart';
import 'package:sqlite3/sqlite3.dart';

/// Un coffre en panne.
class _BrokenKeys extends LocalDatabaseKey {
  const _BrokenKeys();
  @override
  Future<String?> read() async => null;
  @override
  Future<String> create() async => throw StateError('coffre en panne');
}

void main() {
  late Directory folder;
  late File file;
  const secret = 'PATIENTE-INVENTEE-ABENA';

  setUp(() {
    FlutterSecureStorage.setMockInitialValues({});
    folder = Directory.systemTemp.createTempSync('pharmacare_c1');
    file = File('${folder.path}/pharmacare.sqlite');
  });
  tearDown(() => folder.deleteSync(recursive: true));

  /// Écrit des fiches et du travail en attente.
  Future<void> fill(AppDatabase database, {int entities = 300}) async {
    final now = DateTime.now().toUtc();
    for (var i = 0; i < entities; i++) {
      await database.putEntity(
        localId: 'patient-$i',
        entityType: 'patients',
        ownerUserId: '6',
        payload: {'name': '$secret $i « é »', 'note': 'x' * 200},
      );
    }
    for (var i = 0; i < 3; i++) {
      await database.enqueueOperation(
        OfflineOperationsCompanion.insert(
          operationId: 'op-$i',
          idempotencyKey: 'idem-$i',
          ownerUserId: '6',
          entityType: 'dispensations',
          method: 'POST',
          endpoint: '/dispensations',
          payloadJson: '{"patient":"$secret"}',
          createdAt: now,
          updatedAt: now,
        ),
      );
    }
  }

  /// Une ancienne base en clair, comme sur les téléphones d'aujourd'hui.
  Future<void> oldDatabase({int entities = 300}) async {
    final database = AppDatabase.forTesting(NativeDatabase(file));
    await fill(database, entities: entities);
    await database.close();
  }

  Future<String?> prepare(File target) =>
      prepareDatabase(target, settle: Duration.zero);

  /// Tout est encore là, dans une base chiffrée.
  Future<void> expectComplete(File target, {int entities = 300}) async {
    expect(databaseFileState(target), DatabaseFileState.encrypted);
    final database = AppDatabase.forTesting(
      await openEncryptedDatabase(target),
    );
    final patients = await database.entitiesFor(
      entityType: 'patients',
      ownerUserId: '6',
    );
    final waiting = await database.pendingOperations(ownerUserId: '6');
    await database.close();
    expect(patients, hasLength(entities));
    expect(
      patients.map((row) => row.payload['name']),
      contains('$secret 0 « é »'),
    );
    expect(waiting.map((row) => row.idempotencyKey).toSet(), {
      'idem-0',
      'idem-1',
      'idem-2',
    });
  }

  /// Aucun fichier du dossier ne montre le nom de la patiente.
  void expectUnreadable(Directory place) {
    for (final entry in place.listSync().whereType<File>()) {
      final text = latin1.decode(entry.readAsBytesSync());
      expect(text.contains('PATIENTE'), isFalse, reason: entry.path);
      expect(text.contains('SQLite format 3'), isFalse, reason: entry.path);
    }
  }

  test('une base neuve naît chiffrée', () async {
    final database = AppDatabase.forTesting(await openEncryptedDatabase(file));
    await fill(database, entities: 5);
    expectUnreadable(folder);
    await database.close();
    expectUnreadable(folder);
    await expectComplete(file, entities: 5);
  });

  test('sans la clé, ou avec une autre clé, la base reste fermée', () async {
    await oldDatabase(entities: 5);
    await prepare(file);
    for (final key in [null, 'cd' * 32]) {
      final database = sqlite3.open(file.path);
      expect(() {
        unlockDatabase(database, key);
        database.select('SELECT count(*) FROM local_entities');
      }, throwsA(isA<SqliteException>()));
      database.close();
    }
  });

  test('une ancienne base est chiffrée sans rien perdre', () async {
    await oldDatabase();
    expect(databaseFileState(file), DatabaseFileState.plain);
    expect(latin1.decode(file.readAsBytesSync()), contains(secret));
    expect(await prepare(file), isNotNull);
    expectUnreadable(folder);
    expect(folder.listSync(), hasLength(1), reason: 'aucun reste');
    await expectComplete(file);
    // La fois suivante, rien n'est refait.
    final bytes = file.readAsBytesSync();
    await prepare(file);
    expect(file.readAsBytesSync(), bytes);
  });

  test('un téléphone éteint à chaque étape ne perd rien', () async {
    await oldDatabase();
    final photos = <String, Directory>{};
    await prepareDatabase(
      file,
      settle: Duration.zero,
      // Une photo des fichiers à cet instant, comme une coupure de courant.
      onStep: (step) {
        final photo = Directory('${folder.path}/$step')..createSync();
        for (final entry in folder.listSync().whereType<File>()) {
          entry.copySync('${photo.path}/${entry.uri.pathSegments.last}');
        }
        photos[step] = photo;
      },
    );
    expect(photos.keys, ['lue', 'copiee', 'chiffree', 'verifiee', 'remplacee']);
    for (final photo in photos.values) {
      final target = File('${photo.path}/pharmacare.sqlite');
      await prepare(target);
      await expectComplete(target);
      expectUnreadable(photo);
      expect(photo.listSync(), hasLength(1), reason: photo.path);
    }
  });

  test('une préparation à moitié écrite est recommencée', () async {
    await oldDatabase();
    File('${file.path}.nouveau').writeAsBytesSync(List.filled(5000, 7));
    File('${file.path}.nouveau-journal').writeAsBytesSync([1, 2, 3]);
    await prepare(file);
    await expectComplete(file);
    expect(folder.listSync(), hasLength(1));
  });

  test('si le chiffrement échoue, l’ancienne base reste utilisable', () async {
    await oldDatabase(entities: 5);
    final before = file.readAsBytesSync();
    final key = await prepareDatabase(
      file,
      settle: Duration.zero,
      onStep: (step) {
        if (step == 'chiffree') throw const FileSystemException('plein');
      },
    );
    expect(key, isNull);
    expect(file.readAsBytesSync(), before);
    expect(folder.listSync(), hasLength(1));
    // Au démarrage suivant, cela réussit.
    await prepare(file);
    await expectComplete(file, entities: 5);
  });

  test('un coffre en panne ne chiffre pas avec une clé perdue', () async {
    await oldDatabase(entities: 5);
    final before = file.readAsBytesSync();
    expect(await prepareDatabase(file, keys: const _BrokenKeys()), isNull);
    expect(file.readAsBytesSync(), before);
  });

  test('clé perdue : on attend, on n’efface rien, puis on reprend', () async {
    await oldDatabase(entities: 5);
    final key = await prepare(file);
    final before = file.readAsBytesSync();
    for (final wrong in <String, String>{
      'absente': '',
      'mauvaise': 'cd' * 32,
      'abîmée': 'abc',
    }.values) {
      FlutterSecureStorage.setMockInitialValues({
        if (wrong.isNotEmpty) LocalDatabaseKey.name: wrong,
      });
      final opening = openEncryptedDatabase(file);
      for (var i = 0; i < 100 && !LocalDatabaseStatus.blocked.value; i++) {
        await Future<void>.delayed(const Duration(milliseconds: 20));
      }
      expect(LocalDatabaseStatus.blocked.value, isTrue);
      expect(file.readAsBytesSync(), before);
      FlutterSecureStorage.setMockInitialValues({LocalDatabaseKey.name: key!});
      LocalDatabaseStatus.retry();
      final database = AppDatabase.forTesting(await opening);
      expect(await database.pendingOperations(ownerUserId: '6'), hasLength(3));
      await database.close();
      expect(LocalDatabaseStatus.blocked.value, isFalse);
    }
  });

  test('la clé est longue, différente à chaque fois, et relue', () async {
    final first = await const LocalDatabaseKey().create();
    final second = await const LocalDatabaseKey().create();
    expect(LocalDatabaseKey.isValid(first), isTrue);
    expect(first, isNot(second));
    expect(await const LocalDatabaseKey().read(), second);
  });

  testWidgets('l’écran de blocage explique et propose « Réessayer »', (
    tester,
  ) async {
    await tester.pumpWidget(
      const MaterialApp(home: LocalDatabaseGate(child: Text('Accueil'))),
    );
    expect(find.text('Réessayer'), findsNothing);
    final waiting = LocalDatabaseStatus.waitForRetry();
    await tester.pump();
    expect(find.textContaining('Rien n’a été effacé'), findsOneWidget);
    await tester.tap(find.text('Réessayer'));
    await tester.pump();
    await waiting;
    expect(find.text('Réessayer'), findsNothing);
    expect(find.text('Accueil'), findsOneWidget);
  });
}
