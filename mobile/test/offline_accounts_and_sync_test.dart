import 'dart:convert';
import 'dart:math';

import 'package:bcrypt/bcrypt.dart';
import 'package:drift/drift.dart' show Value;
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/security/offline_password.dart';
import 'package:sagastock_mobile/src/core/security/password_policy.dart';
import 'package:sagastock_mobile/src/core/widgets/pending_changes_bar.dart';
import 'package:sagastock_mobile/src/features/synchronization/presentation/pending_changes_page.dart';

/// Règles H-2, H-3 et H-6 (validées le 22/12/2026) : comptes créés sans
/// internet, fiches « À corriger », liste de ce qui attend l'envoi.
/// Laisse le temps à la base du téléphone de répondre.
Future<void> _wait(WidgetTester tester) async {
  for (var i = 0; i < 8; i++) {
    await tester.runAsync(
      () => Future<void>.delayed(const Duration(milliseconds: 25)),
    );
    await tester.pump(const Duration(milliseconds: 100));
  }
}

/// Ferme l'écran puis la base, sans laisser de minuterie en route.
Future<void> _close(WidgetTester tester, AppDatabase database) async {
  await tester.pumpWidget(const SizedBox());
  await tester.pump(const Duration(seconds: 1));
  await tester.runAsync(database.close);
}

void main() {
  group('H-2 : mot de passe remis en main propre', () {
    test('le mot de passe fabriqué respecte la règle et se lit facilement', () {
      for (var i = 0; i < 200; i++) {
        final password = OfflinePassword.generate();
        expect(PasswordPolicy.validate(password), isNull);
        // Décision du porteur (22/12/2026) : 8 signes, sans aucun tiret.
        expect(password.length, 8);
        expect(password, isNot(contains('-')));
        expect(password, matches(RegExp(r'^[A-Za-z2-9#@]{8}$')));
        // Exactement un symbole, facile à dicter.
        expect(RegExp(r'[#@]').allMatches(password).length, 1);
        // Jamais de signes qui se confondent à la lecture.
        expect(password, isNot(matches(RegExp(r'[01OIl]'))));
      }
    });

    test('8 signes sans tiret, même avec un hasard fixé', () {
      // Le même hasard de départ donne toujours un mot de passe valable.
      for (var seed = 0; seed < 500; seed++) {
        final password = OfflinePassword.generate(Random(seed));
        expect(password.length, OfflinePassword.length);
        expect(password.contains('-'), isFalse);
        expect(PasswordPolicy.validate(password), isNull, reason: password);
      }
    });

    test(
      'seule une empreinte part, et elle retrouve le bon mot de passe',
      () async {
        final password = OfflinePassword.generate();
        final fingerprint = await OfflinePassword.fingerprint(password);
        expect(fingerprint, isNot(contains(password)));
        // Même forme que celle acceptée par le serveur (OfflinePasswordHash).
        expect(
          fingerprint,
          matches(RegExp(r'^\$2[aby]\$1[0-2]\$[./A-Za-z0-9]{53}$')),
        );
        expect(BCrypt.checkpw(password, fingerprint), isTrue);
        expect(BCrypt.checkpw('Autre-Mot-2026', fingerprint), isFalse);
      },
    );
  });

  group('H-3 et H-6 : la file d’attente', () {
    late AppDatabase database;
    setUp(() => database = AppDatabase.forTesting(NativeDatabase.memory()));

    /// Range une action dans la file, comme le ferait l'application.
    Future<void> queue(
      String id, {
      String status = 'pending',
      String? error,
      String? dependsOn,
      String? localEntityId,
      Map<String, dynamic> payload = const {
        'code': 'VIH',
        'name': 'Projet VIH',
      },
    }) => database.enqueueOperation(
      OfflineOperationsCompanion.insert(
        operationId: id,
        idempotencyKey: id,
        ownerUserId: 'moi',
        entityType: 'projects',
        localEntityId: Value(localEntityId),
        method: 'POST',
        endpoint: '/organizations/o1/projects',
        payloadJson: jsonEncode(payload),
        status: Value(status),
        lastError: Value(error),
        dependencyOperationId: Value(dependsOn),
        createdAt: DateTime.utc(2026, 12, 22, 9),
        updatedAt: DateTime.utc(2026, 12, 22, 9),
      ),
    );

    final refusedCode = jsonEncode({
      'message': 'Le code est déjà pris.',
      'errors': {
        'code': ['Le code est déjà pris.'],
      },
    });

    testWidgets('le bandeau compte ce qui attend et ce qui est à corriger', (
      tester,
    ) async {
      await tester.runAsync(() async {
        await queue('a');
        await queue('b');
        await queue('c', status: 'failed', error: refusedCode);
      });
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            bottomNavigationBar: PendingChangesBar(
              database: database,
              ownerUserId: 'moi',
            ),
          ),
        ),
      );
      await _wait(tester);
      expect(
        find.text('2 changements attendent l’envoi · 1 à corriger'),
        findsOneWidget,
      );
      await _close(tester, database);
    });

    testWidgets('une fiche refusée se corrige et repart, sans rien perdre', (
      tester,
    ) async {
      await tester.runAsync(
        () => queue('c', status: 'failed', error: refusedCode),
      );
      await tester.pumpWidget(
        MaterialApp(
          home: PendingChangesPage(database: database, ownerUserId: 'moi'),
        ),
      );
      await _wait(tester);

      expect(find.text('Création — Projet'), findsOneWidget);
      expect(find.text('Projet VIH · VIH'), findsOneWidget);
      expect(find.text('À corriger'), findsWidgets);
      expect(find.text('Le code est déjà pris.'), findsOneWidget);

      await tester.tap(find.text('Corriger'));
      await _wait(tester);
      await tester.enterText(find.widgetWithText(TextField, 'Code'), 'VIH-2');
      await tester.tap(find.text('Renvoyer').last);
      await _wait(tester);

      final operation = (await tester.runAsync(
        () => database.operationById('c'),
      ))!;
      expect(operation.status, 'pending');
      expect(operation.lastError, isNull);
      expect(jsonDecode(operation.payloadJson)['code'], 'VIH-2');
      // Le nom n'a pas bougé.
      expect(jsonDecode(operation.payloadJson)['name'], 'Projet VIH');
      await _close(tester, database);
    });

    testWidgets('abandonner un envoi refusé prévient le serveur', (
      tester,
    ) async {
      await tester.runAsync(
        () => queue('c', status: 'failed', error: refusedCode),
      );
      final told = <String>[];
      await tester.pumpWidget(
        MaterialApp(
          home: PendingChangesPage(
            database: database,
            ownerUserId: 'moi',
            tellServer: (operation) async => told.add(operation.idempotencyKey),
          ),
        ),
      );
      await _wait(tester);

      // « Garder » : rien ne change, le serveur n'est pas prévenu.
      await tester.tap(find.text('Abandonner'));
      await _wait(tester);
      await tester.tap(find.text('Garder'));
      await _wait(tester);
      expect(told, isEmpty);

      await tester.tap(find.text('Abandonner'));
      await _wait(tester);
      await tester.tap(find.text('Abandonner').last);
      await _wait(tester);
      expect(told, hasLength(1));
      expect(await tester.runAsync(() => database.operationById('c')), isNull);
      await _close(tester, database);
    });

    test('jamais de case « mot de passe » à corriger', () async {
      await queue(
        'd',
        status: 'failed',
        payload: {
          'admin': {'email': 'awa@example.test', 'password_hash': r'$2b$10$x'},
        },
        error: jsonEncode({
          'errors': {
            'admin.email': ['Adresse déjà prise.'],
            'admin.password_hash': ['Invalide.'],
          },
        }),
      );
      final operation = (await database.operationById('d'))!;
      expect(fixableFields(operation), ['admin.email']);
      await database.close();
    });

    test('abandonner retire aussi ce qui en dépendait', () async {
      await database.putEntity(
        localId: 'fiche-locale',
        entityType: 'projects',
        ownerUserId: 'moi',
        organizationId: 'o1',
        payload: const {'id': 'local-a', 'code': 'VIH'},
        syncState: 'pending',
      );
      await queue(
        'a',
        status: 'failed',
        error: refusedCode,
        localEntityId: 'fiche-locale',
      );
      await queue('b', dependsOn: 'a');
      await queue('autre');

      expect(await database.discardOperation('a'), 2);
      expect(await database.operationById('a'), isNull);
      expect(await database.operationById('b'), isNull);
      expect(await database.operationById('autre'), isNotNull);
      // La fiche créée sur le téléphone, jamais envoyée, a disparu.
      final rows = await database.select(database.localEntities).get();
      expect(rows.where((row) => row.localId == 'fiche-locale'), isEmpty);
      await database.close();
    });
  });
}
