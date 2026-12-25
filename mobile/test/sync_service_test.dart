// Vérifie l'envoi de ce qui attendait.
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/drift.dart' show Value;
import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/connectivity/connectivity_service.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/form_error.dart';
import 'package:sagastock_mobile/src/core/sync/sync_service.dart';

class _OnlineConnectivity extends ConnectivityService {
  @override
  Future<bool> get hasNetwork async => true;

  @override
  Stream<bool> get networkChanges => const Stream.empty();
}

void main() {
  late AppDatabase database;

  setUp(() => database = AppDatabase.forTesting(NativeDatabase.memory()));
  tearDown(() => database.close());

  Future<void> enqueue(String id) => database.enqueueOperation(
    OfflineOperationsCompanion.insert(
      operationId: id,
      idempotencyKey: 'idem-$id',
      ownerUserId: 'user-a',
      entityType: 'orders',
      method: 'POST',
      endpoint: '/orders',
      payloadJson: jsonEncode({'reference': id}),
      createdAt: DateTime.now().toUtc(),
      updatedAt: DateTime.now().toUtc(),
    ),
  );

  test('répète la phrase du serveur quand le chef a coupé le droit', () {
    DioException refus(String message) {
      final options = RequestOptions(path: '/');
      return DioException(
        requestOptions: options,
        response: Response(
          requestOptions: options,
          statusCode: 403,
          data: {'message': message},
        ),
      );
    }

    const words =
        'Votre responsable a désactivé ce droit. Demandez-lui de le réactiver.';
    expect(formErrorMessage(refus(words), fallback: 'Raté'), words);
    expect(
      formErrorMessage(refus('Action non autorisée.'), fallback: 'Raté'),
      'Action réservée à la Coordination.',
    );
  });

  test("dit au serveur depuis combien de temps l'action attend", () async {
    await enqueue('operation-age');
    final operation = (await database.operationById('operation-age'))!;
    final headers = SyncService.operationHeaders(
      operation,
      'jeton',
      now: operation.createdAt.add(const Duration(hours: 2)),
    );
    expect(headers['X-Offline-Age'], '7200');
    expect(headers['Idempotency-Key'], 'idem-operation-age');
    // L'horloge a reculé : on ne dit rien, plutôt qu'un âge faux.
    expect(
      SyncService.operationHeaders(
        operation,
        'jeton',
        now: operation.createdAt.subtract(const Duration(hours: 1)),
      ).containsKey('X-Offline-Age'),
      isFalse,
    );
  });

  test('supprime de la file une opération synchronisée', () async {
    await enqueue('operation-1');
    final service = SyncService(
      database: database,
      ownerUserId: 'user-a',
      connectivity: _OnlineConnectivity(),
      sender: (_) async => null,
    );

    final report = await service.syncNow();

    expect(report.succeeded, 1);
    expect(await database.operationById('operation-1'), isNull);
  });

  test(
    'S-03 : jeton expiré (401) — opérations conservées en attente, sans tentative comptée, puis envoyées après reconnexion',
    () async {
      SyncService.authenticationRequired.value = false;
      await enqueue('operation-auth-1');
      await enqueue('operation-auth-2');
      var tokenValid = false;
      final sent = <String>[];
      final service = SyncService(
        database: database,
        ownerUserId: 'user-a',
        connectivity: _OnlineConnectivity(),
        sender: (operation) async {
          if (!tokenValid) {
            throw DioException(
              requestOptions: RequestOptions(path: operation.endpoint),
              response: Response(
                requestOptions: RequestOptions(path: operation.endpoint),
                statusCode: 401,
                data: {'message': 'Unauthenticated.'},
              ),
              type: DioExceptionType.badResponse,
            );
          }
          sent.add(operation.operationId);
          return null;
        },
      );

      final expired = await service.syncNow();
      final kept = await database.operationById('operation-auth-1');
      expect(expired.authenticationRequired, isTrue);
      expect(SyncService.authenticationRequired.value, isTrue);
      expect(kept?.status, 'pending');
      expect(kept?.attemptCount, 0);
      expect(await database.operationById('operation-auth-2'), isNotNull);

      tokenValid = true;
      final resumed = await service.syncNow();
      expect(resumed.succeeded, 2);
      expect(sent, ['operation-auth-1', 'operation-auth-2']);
      SyncService.authenticationRequired.value = false;
    },
  );

  test('conserve et marque un conflit serveur', () async {
    await enqueue('operation-2');
    final service = SyncService(
      database: database,
      ownerUserId: 'user-a',
      connectivity: _OnlineConnectivity(),
      sender: (operation) async {
        throw DioException(
          requestOptions: RequestOptions(path: operation.endpoint),
          response: Response(
            requestOptions: RequestOptions(path: operation.endpoint),
            statusCode: 409,
            data: {'message': 'Conflit'},
          ),
          type: DioExceptionType.badResponse,
        );
      },
    );

    final report = await service.syncNow();
    final operation = await database.operationById('operation-2');

    expect(report.conflicts, 1);
    expect(operation?.status, 'conflict');
  });

  test(
    'remplace un identifiant local par UUID serveur après création',
    () async {
      const localId = 'local-operation-site';
      const databaseId = 'db-site';
      const serverId = '01991e3e-1480-7f94-8f91-9e944f72fd5b';
      await database.putEntity(
        localId: databaseId,
        entityType: 'structures.sites',
        ownerUserId: 'user-a',
        payload: const {'id': localId, 'name': 'Pharmacie principale'},
        syncState: 'pending',
      );
      await database.enqueueOperation(
        OfflineOperationsCompanion.insert(
          operationId: 'operation-site',
          idempotencyKey: 'idem-site',
          ownerUserId: 'user-a',
          entityType: 'structures.sites',
          localEntityId: const Value(databaseId),
          method: 'POST',
          endpoint: '/sites',
          payloadJson: jsonEncode({'name': 'Pharmacie principale'}),
          createdAt: DateTime.now().toUtc(),
          updatedAt: DateTime.now().toUtc(),
        ),
      );
      final service = SyncService(
        database: database,
        ownerUserId: 'user-a',
        connectivity: _OnlineConnectivity(),
        sender: (_) async => const {
          'site': {'id': serverId, 'name': 'Pharmacie principale'},
        },
      );

      expect((await service.syncNow()).succeeded, 1);
      final site = (await database.entitiesFor(
        entityType: 'structures.sites',
        ownerUserId: 'user-a',
      )).single;
      expect(site.remoteId, serverId);
      expect(site.payload['id'], serverId);
      expect(site.payload['_local_id'], localId);
      expect(site.syncState, 'synced');
    },
  );

  test(
    'le bouton envoie tout de suite, sans attendre l’heure prévue',
    () async {
      final now = DateTime.now().toUtc();
      await database.enqueueOperation(
        OfflineOperationsCompanion.insert(
          operationId: 'perte',
          idempotencyKey: 'perte',
          ownerUserId: 'user-a',
          entityType: 'stock',
          method: 'POST',
          endpoint: '/stocks',
          payloadJson: '{}',
          createdAt: now,
          updatedAt: now,
        ),
      );
      var serverAnswers = false;
      var sent = 0;
      final service = SyncService(
        database: database,
        ownerUserId: 'user-a',
        connectivity: _OnlineConnectivity(),
        sender: (operation) async {
          sent++;
          await Future<void>.delayed(const Duration(milliseconds: 5));
          if (serverAnswers) return null;
          throw DioException(
            requestOptions: RequestOptions(path: operation.endpoint),
            type: DioExceptionType.connectionError,
          );
        },
      );
      // Le serveur ne répond pas : l'essai suivant est remis à plus tard.
      expect((await service.syncNow()).postponed, 1);
      expect((await service.syncNow()).processed, 0);

      // On touche quinze fois le bouton : rien ne passe en « À corriger ».
      for (var i = 0; i < 15; i++) {
        expect((await service.syncNow(force: true)).postponed, 1);
      }
      final waiting = (await database.watchOperations('user-a').first).single;
      expect(waiting.status, 'retry');
      expect(waiting.attemptCount, 0, reason: 'serveur introuvable');

      // Quinze essais automatiques ratés : toujours en attente (lot R1).
      for (var i = 0; i < 15; i++) {
        await (database.update(
          database.offlineOperations,
        )).write(OfflineOperationsCompanion(nextAttemptAt: Value(now)));
        expect((await service.syncNow()).postponed, 1);
      }
      final still = (await database.watchOperations('user-a').first).single;
      expect(still.status, 'retry');

      // Le serveur revient. Deux touches en même temps : un seul envoi.
      serverAnswers = true;
      sent = 0;
      final reports = await Future.wait([
        service.syncNow(force: true),
        service.syncNow(force: true),
      ]);
      expect(reports.map((report) => report.succeeded), [1, 0]);
      expect(sent, 1);
      expect(await database.pendingOperationCount('user-a'), 0);
    },
  );

  test('attend la FOSA parente avant de synchroniser son site', () async {
    final now = DateTime.now().toUtc();
    await database.enqueueOperation(
      OfflineOperationsCompanion.insert(
        operationId: 'facility-operation',
        idempotencyKey: 'facility-idem',
        ownerUserId: 'user-a',
        entityType: 'structures.facilities',
        method: 'POST',
        endpoint: '/facilities',
        payloadJson: '{}',
        createdAt: now,
        updatedAt: now,
      ),
    );
    await database.enqueueOperation(
      OfflineOperationsCompanion.insert(
        operationId: 'site-operation',
        idempotencyKey: 'site-idem',
        ownerUserId: 'user-a',
        entityType: 'structures.sites',
        method: 'POST',
        endpoint: '/facilities/local-facility/sites',
        payloadJson: '{}',
        dependencyOperationId: const Value('facility-operation'),
        createdAt: now.add(const Duration(milliseconds: 1)),
        updatedAt: now,
      ),
    );
    final sent = <String>[];
    final service = SyncService(
      database: database,
      ownerUserId: 'user-a',
      connectivity: _OnlineConnectivity(),
      sender: (operation) async {
        sent.add(operation.operationId);
        return null;
      },
    );

    final report = await service.syncNow();
    expect(report.succeeded, 2);
    expect(sent, ['facility-operation', 'site-operation']);
  });
}
