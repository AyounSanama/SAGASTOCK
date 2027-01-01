// Vérifie que ce qui marche en ligne marche aussi sans Internet : chaque
// action qui enregistre part dans la file d'attente et se voit tout de suite.
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/data/local_first_repository.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/core/sync/legacy_outbox_migrator.dart';
import 'package:sagastock_mobile/src/core/sync/offline_request_data.dart';
import 'package:sagastock_mobile/src/features/auth/data/auth_service.dart';
import 'package:sagastock_mobile/src/features/catalog/data/catalog_service.dart';
import 'package:sagastock_mobile/src/features/configuration/data/configuration_service.dart';
import 'package:sagastock_mobile/src/features/coordination/data/coordination_service.dart';
import 'package:sagastock_mobile/src/features/organizations/data/organization_service.dart';
import 'package:sagastock_mobile/src/features/receipts/data/receipt_service.dart';
import 'package:sagastock_mobile/src/features/stocks/data/stock_service.dart';
import 'package:sagastock_mobile/src/features/users/data/user_service.dart';
import 'package:sagastock_mobile/src/features/synchronization/presentation/pending_changes_page.dart';

/// Un faux serveur qui ne répond jamais : comme un téléphone sans réseau.
ApiClient _offline() => ApiClient(
  dio: Dio(BaseOptions(baseUrl: 'https://example.test'))
    ..interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) => handler.reject(
          DioException(
            requestOptions: options,
            type: DioExceptionType.connectionError,
            error: 'pas de réseau',
          ),
        ),
      ),
    ),
);

/// Un faux serveur qui répond toujours [data] avec le code [status].
ApiClient _server(Map<String, dynamic> data, {int status = 200}) => ApiClient(
  dio: Dio(BaseOptions(baseUrl: 'https://example.test'))
    ..interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) {
          final response = Response<Map<String, dynamic>>(
            requestOptions: options,
            data: data,
            statusCode: status,
          );
          if (status >= 400) {
            handler.reject(
              DioException(
                requestOptions: options,
                response: response,
                type: DioExceptionType.badResponse,
              ),
            );
          } else {
            handler.resolve(response);
          }
        },
      ),
    ),
);

void main() {
  late AppDatabase database;

  /// Ce qui attend dans la file, dans l'ordre.
  Future<List<OfflineOperation>> queued() =>
      database.watchOperations('u1').first;

  /// Une copie gardée sur le téléphone, lue sans réseau.
  LocalFirstRepository local() => LocalFirstRepository(
    database: database,
    client: _offline(),
    storage: const FlutterSecureStorage(),
  );

  setUp(() {
    database = AppDatabase.forTesting(NativeDatabase.memory());
    FlutterSecureStorage.setMockInitialValues({
      'auth_token': 'jeton',
      'cached_user': jsonEncode({'id': 'u1'}),
    });
  });
  tearDown(() => database.close());

  test('un Admin Projet créé sans Internet se voit sur son projet', () async {
    final service = UserService(client: _offline(), database: database);
    expect(await service.waitingProjectAdmins(), isEmpty);
    final account = await service.createWithHandedPassword({
      'name': 'Rose Essai',
      'email': 'rose.essai@pharmacare.test',
      'scope_type': 'project',
      'scope_id': 'p1',
    });
    expect(account.synced, isFalse);
    expect(await service.waitingProjectAdmins(), {'p1': 'Rose Essai'});
    // Le mot de passe lisible n'est écrit nulle part.
    expect('${await queued()}', isNot(contains(account.password)));
  });

  group('Réceptions', () {
    test(
      'créer puis valider sans Internet : tout attend dans la file',
      () async {
        final service = ReceiptService(client: _offline(), database: database);
        final online = await service.create(
          'o1',
          data: {'reference': 'REC-1', 'site_id': 's1', 'items': []},
        );
        expect(online, isFalse);
        final list = await service.list('o1');
        expect(list.single['reference'], 'REC-1');
        expect(ReceiptService.hasPendingAction(list.single), isTrue);

        // Une réception déjà connue du téléphone se valide aussi sans réseau.
        await local().cacheList(
          collection: 'offline_receipts_o1',
          organizationId: 'o1',
          values: [
            {'id': 'r9', 'reference': 'REC-9', 'status': 'draft'},
          ],
        );
        expect(await service.validate('o1', 'r9'), isFalse);
        final after = await service.list('o1');
        expect(
          ReceiptService.hasPendingAction(
            after.firstWhere((row) => row['id'] == 'r9'),
          ),
          isTrue,
        );

        final operations = await queued();
        expect(operations.map((op) => op.endpoint), [
          '/organizations/o1/receipts',
          '/organizations/o1/receipts/r9/validate',
        ]);
        expect(operations.every((op) => op.entityType == 'receipts'), isTrue);
        expect(await service.pendingCount(), 2);
      },
    );

    test(
      'refuser sans Internet : le motif attend aussi dans la file',
      () async {
        final service = ReceiptService(client: _offline(), database: database);
        await local().cacheList(
          collection: 'offline_receipts_o1',
          organizationId: 'o1',
          values: [
            {'id': 'r9', 'reference': 'REC-9', 'status': 'draft'},
            {'id': 'r8', 'reference': 'REC-8', 'status': 'draft'},
          ],
        );
        expect(await service.refuse('o1', 'r9', 'Cartons mouillés'), isFalse);
        final operation = (await queued()).single;
        expect(operation.endpoint, '/organizations/o1/receipts/r9/refuse');
        expect(jsonDecode(operation.payloadJson)['reason'], 'Cartons mouillés');
        // Seule cette réception attend, et son motif se lit déjà.
        final list = await service.list('o1');
        final refused = list.firstWhere((row) => row['id'] == 'r9');
        expect(ReceiptService.hasPendingAction(refused), isTrue);
        expect(refused['refusal_reason'], 'Cartons mouillés');
        final other = list.firstWhere((row) => row['id'] == 'r8');
        expect(ReceiptService.hasPendingAction(other), isFalse);
      },
    );

    test('les réceptions de l’ancienne version passent dans la file', () async {
      final store = <String, String>{
        'cached_user': jsonEncode({'id': 'u1'}),
        'offline_receipt_outbox': jsonEncode([
          {
            'path': '/organizations/o1/receipts',
            'data': {'reference': 'REC-OLD'},
            'queued_at': '2026-12-20T08:00:00Z',
          },
        ]),
      };
      final moved = await LegacyOutboxMigrator(
        database: database,
        readSecureValue: (key) async => store[key],
        deleteSecureValue: (key) async => store.remove(key),
      ).migrate();
      expect(moved, 1);
      expect((await queued()).single.entityType, 'receipts');
      expect(store.containsKey('offline_receipt_outbox'), isFalse);
    });
  });

  group('Lots', () {
    test('ajouter puis archiver un lot sans Internet', () async {
      final service = StockService(client: _offline(), database: database);
      final created = await service.saveBatch(
        'o1',
        productId: 'p1',
        batchNumber: 'LOT-1',
        expiresOn: DateTime(2027, 6, 30),
        originId: 'or1',
        originLabel: 'ONG / NGOSSO',
        status: 'available',
        product: {'id': 'p1', 'name': 'Paracétamol'},
      );
      expect(created, isFalse);
      final batches = await service.batches('o1');
      expect(batches.single['batch_number'], 'LOT-1');
      expect(batches.single['_sync_status'], 'pending');
      expect(batches.single['product']['name'], 'Paracétamol');
      // La fiche qui attend montre déjà son origine.
      expect(batches.single['stock_origin']['label'], 'ONG / NGOSSO');
      expect(
        jsonDecode((await queued()).single.payloadJson)['origin_id'],
        'or1',
      );

      await local().cacheList(
        collection: StockService.batchListKey('o1'),
        organizationId: 'o1',
        values: [
          {'id': 'b7', 'batch_number': 'LOT-7'},
        ],
      );
      expect(await service.archiveBatch('o1', 'b7'), isFalse);
      final visible = await service.batches('o1');
      expect(visible.where((row) => row['id'] == 'b7'), isEmpty);

      final methods = (await queued()).map((op) => op.method).toList();
      expect(methods, ['POST', 'DELETE']);
    });
  });

  group('Catalogue', () {
    test(
      'enregistrer et valider une liste sans Internet : l’écran le dit',
      () async {
        final service = CatalogService(
          client: _offline(),
          database: database,
          storage: const FlutterSecureStorage(),
        );
        expect(
          await service.saveProjectStandardList(
            projectId: 'pr1',
            code: 'LS-1',
            name: 'Liste',
            context: const {},
            productIds: const ['p1'],
          ),
          isFalse,
        );
        expect(
          await service.publishProjectStandardList(
            projectId: 'pr1',
            listId: 'l2',
          ),
          isFalse,
        );
        final operations = await queued();
        expect(operations.length, 2);
        expect(operationTitle(operations.last), 'Mise en service — Catalogue');

        // Seul ce projet est montré « en attente », et les noms sont rangés.
        await local().cacheList(
          collection: 'catalog.standard-lists',
          organizationId: 'o1',
          values: [
            {'id': 'pr2', 'name': 'Zinc', 'state': 'none'},
            {'id': 'pr1', 'name': 'Amibes', 'state': 'draft'},
          ],
        );
        final rows = await service.projectListStates('o1');
        expect(
          [for (final row in rows) (row['name'], row['waiting'])],
          [('Amibes', true), ('Zinc', false)],
        );
      },
    );
  });

  group('Bailleurs et programmes', () {
    late OrganizationService service;
    setUp(() async {
      service = OrganizationService(
        client: _offline(),
        database: database,
        storage: const FlutterSecureStorage(),
      );
      await local().updateLocalDocument(
        collection: 'projects.setup',
        organizationId: 'o1',
        change: (_) => {
          'donors': [
            {'id': 'd1', 'code': 'GF', 'name': 'Fonds mondial'},
          ],
          'programs': <Map<String, dynamic>>[],
          'archived_donors': <Map<String, dynamic>>[],
        },
      );
    });

    test('créer un bailleur sans Internet : visible tout de suite', () async {
      expect(
        await service.createDonor(
          organizationId: 'o1',
          code: 'USAID',
          name: 'USAID',
        ),
        isFalse,
      );
      final setup = await service.projectSetup('o1');
      final donors = setup['donors'] as List;
      expect(donors.map((row) => row['code']), ['GF', 'USAID']);
      expect('${donors.last['id']}', startsWith('local-'));

      // Un projet qui choisit ce bailleur attend sa création.
      await service.createConfiguredProject(
        organizationId: 'o1',
        missionId: 'm1',
        code: 'P1',
        name: 'Projet',
        donorIds: ['${donors.last['id']}'],
        programIds: const [],
      );
      final operations = await queued();
      expect(operations.length, 2);
      expect(
        operations.last.dependencyOperationId,
        operations.first.operationId,
      );
    });

    test('archiver un bailleur sans Internet le range aux archives', () async {
      expect(
        await service.archiveFundingReference(
          organizationId: 'o1',
          referenceId: 'd1',
          donor: true,
        ),
        isFalse,
      );
      final setup = await service.projectSetup('o1');
      expect(setup['donors'], isEmpty);
      expect((setup['archived_donors'] as List).single['id'], 'd1');
    });

    test('créer et relier au projet : la liaison attend la création', () async {
      expect(
        await service.createAndAttachDonor(
          organizationId: 'o1',
          projectId: 'pr1',
          code: 'UE',
          name: 'Union européenne',
        ),
        isFalse,
      );
      final operations = await queued();
      expect(operations.map((op) => op.endpoint), [
        '/organizations/o1/donors',
        '/organizations/o1/projects/pr1/donors',
      ]);
      expect(
        operations.last.dependencyOperationId,
        operations.first.operationId,
      );
      final funding = await service.funding(
        organizationId: 'o1',
        projectId: 'pr1',
      );
      expect((funding['project_donors'] as List).single['code'], 'UE');
    });
  });

  group('Organisations', () {
    late OrganizationService service;
    setUp(
      () => service = OrganizationService(
        client: _offline(),
        database: database,
        storage: const FlutterSecureStorage(),
      ),
    );

    test('créée sans Internet : l’organisation attend', () async {
      final result = await service.create({
        'name': 'ONG Santé',
        'code': 'ONGS',
        'email': null,
        'country_ids': ['c1'],
      });
      expect(result['offline'], isTrue);
      final operation = (await queued()).single;
      expect(operation.endpoint, '/organizations');
      expect(jsonDecode(operation.payloadJson), isNot(contains('email')));
    });

    test(
      'projet et Admin Projet : e-mail en ligne, empreinte hors ligne',
      () async {
        Future<({bool synced, String? handedPassword, String? message})> create(
          ApiClient client,
        ) => OrganizationService(client: client, database: database)
            .createConfiguredProject(
              organizationId: 'o1',
              missionId: 'm1',
              code: 'P1',
              name: 'Projet',
              donorIds: const [],
              programIds: const [],
              adminEmail: 'admin@example.test',
            );

        // En ligne : le serveur envoie l'e-mail, rien n'attend sur le téléphone.
        final online = await create(_server({'message': 'E-mail parti.'}));
        expect(online.message, 'E-mail parti.');
        expect(online.handedPassword, isNull);
        expect(await queued(), isEmpty);

        // Sans réseau : le mot de passe est rendu une fois, jamais gardé.
        final offline = await create(_offline());
        expect(offline.synced, isFalse);
        final waiting = (await queued()).single.payloadJson;
        expect(waiting, contains('password_hash'));
        expect(waiting, isNot(contains(offline.handedPassword!)));
      },
    );

    test('restaurer et configuration médicale sans Internet', () async {
      // La liste des archives a été lue une fois avec Internet.
      await LocalFirstRepository(
        database: database,
        client: _server({
          'data': [
            {'id': 'org9', 'name': 'Ancienne'},
          ],
        }),
        storage: const FlutterSecureStorage(),
      ).list(
        collection: 'organizations.archived',
        endpoint: '/organizations/archived',
      );
      expect(await service.restoreOrganization('org9'), isFalse);
      expect(await service.archivedOrganizations(), isEmpty);
      expect(
        await service.saveMedicalConfiguration(
          projectId: 'pr1',
          levels: const [],
        ),
        isFalse,
      );
      expect(
        await service.addMedicalReference(
          type: 'pathology',
          code: 'PALU',
          name: 'Paludisme',
        ),
        isFalse,
      );
      expect((await queued()).length, 3);
    });
  });

  group('Coordination', () {
    test('valider une FOSA sans Internet : gardé et visible', () async {
      await local().updateLocalDocument(
        collection: 'coordination_overview',
        change: (_) => {
          'facilities': [
            {'id': 'f1', 'validation_status': 'pending'},
          ],
          'accounts': [
            {'id': 'a1', 'status': 'Bloqué'},
          ],
          'blocked': [
            {'id': 'a1', 'name': 'Essai'},
          ],
        },
      );
      final service = CoordinationService(
        client: _offline(),
        database: database,
        storage: const FlutterSecureStorage(),
      );
      expect(await service.validateFacility('f1'), isFalse);
      expect(await service.unlockAccount('a1'), isFalse);
      final overview = await service.overview();
      final facility = (overview['facilities'] as List).single as Map;
      expect(facility['validation_status'], 'validated');
      expect(facility['_sync_status'], 'pending');
      expect(((overview['accounts'] as List).single as Map)['status'], 'Actif');
      final blocked = (overview['blocked'] as List).single as Map;
      expect(blocked['_sync_status'], 'pending');
      final operations = await queued();
      expect(operationTitle(operations.first), 'Validation — FOSA');
      expect(operationTitle(operations.last), 'Déblocage — Compte');
    });

    test('un refus du serveur devient un message clair', () async {
      final service = CoordinationService(
        client: _server({
          'message': 'Erreur',
          'errors': {
            'reason': ['Le motif est obligatoire.'],
          },
        }, status: 422),
        database: database,
        storage: const FlutterSecureStorage(),
      );
      await expectLater(
        service.refuseFacility('f1', ''),
        throwsA(
          isA<CoordinationActionException>().having(
            (error) => error.message,
            'message',
            'Le motif est obligatoire.',
          ),
        ),
      );
      expect(await queued(), isEmpty);
    });
  });

  group('Autres écrans', () {
    test('nouveau parcours de configuration sans Internet', () async {
      final service = ConfigurationService(
        client: _offline(),
        database: database,
        storage: const FlutterSecureStorage(),
      );
      expect(await service.start('organization'), isFalse);
      expect(await service.load(), isEmpty);
      expect((await queued()).single.entityType, 'configuration');
    });

    test('Admin Sago : débloquer un compte sans Internet', () async {
      final auth = AuthService(
        client: _offline(),
        storage: const FlutterSecureStorage(),
        database: database,
      );
      expect(await auth.accountAction('u9', 'unlock'), isFalse);
      // Le journal déjà lu reste visible sans réseau (vide s'il n'a jamais
      // été ouvert), sans planter.
      expect(await auth.securityAlerts(), isEmpty);
      final operation = (await queued()).single;
      expect(operation.endpoint, '/security/accounts/u9/unlock');
    });

    test('langue et apparence partent au retour du réseau', () async {
      final auth = AuthService(
        client: _offline(),
        storage: const FlutterSecureStorage(),
        database: database,
      );
      await auth.updatePreferredLocale('en');
      await auth.updateTheme('dark');
      expect((await queued()).map((op) => op.endpoint), [
        '/auth/locale',
        '/auth/theme',
      ]);
      expect((await auth.cachedUser())?['preferred_locale'], 'en');
    });
  });

  group('Outils communs', () {
    test(
      'une liste de numéros « local-… » crée aussi une dépendance',
      () async {
        final repository = local();
        await repository.mutate(
          collection: 'donors',
          organizationId: 'o1',
          endpoint: '/organizations/o1/donors',
          method: 'POST',
          payload: const {'code': 'A'},
          localReference: 'local-donor',
        );
        await repository.mutate(
          collection: 'projects',
          organizationId: 'o1',
          endpoint: '/organizations/o1/projects',
          method: 'POST',
          payload: const {
            'donor_ids': ['local-donor'],
          },
        );
        final operations = await queued();
        expect(
          operations.last.dependencyOperationId,
          operations.first.operationId,
        );
      },
    );

    test('le logo d’une organisation part dans la bonne case', () async {
      final data = await prepareOfflineRequestData({
        'name': 'ONG',
        '_attachment_path': 'test/offline_writes_test.dart',
        '_attachment_name': 'logo.png',
        '_attachment_field': 'logo',
      });
      expect(data, isA<FormData>());
      final form = data as FormData;
      expect(form.files.single.key, 'logo');
      expect(form.fields.map((field) => field.key), ['name']);
    });

    test('chaque nouvelle action porte un nom en français', () {
      OfflineOperation operation(String type, String endpoint) =>
          OfflineOperation(
            operationId: 'op',
            idempotencyKey: 'key',
            ownerUserId: 'u1',
            entityType: type,
            method: 'POST',
            endpoint: endpoint,
            payloadJson: '{}',
            status: 'pending',
            attemptCount: 0,
            maxAttempts: 5,
            createdAt: DateTime(2026, 12, 22),
            updatedAt: DateTime(2026, 12, 22),
          );
      expect(
        operationTitle(
          operation('receipts', '/organizations/o1/receipts/r1/validate'),
        ),
        'Validation — Réception',
      );
      expect(
        operationTitle(
          operation(
            'offline_batches_o1__',
            '/organizations/o1/catalog/batches',
          ),
        ),
        'Création — Lot',
      );
      expect(
        operationTitle(operation('organizations', '/organizations')),
        'Création — Organisation',
      );
    });
  });

  // Rappel : un état « en attente » ne doit pas être effacé par la copie
  // reçue du serveur avant l'envoi.
  test('une fiche en attente survit au rafraîchissement', () async {
    await database.putEntity(
      localId: 'x',
      entityType: 'demo',
      ownerUserId: 'u1',
      payload: const {'id': 'local-1'},
      syncState: 'pending',
    );
    await database.replaceEntities(
      entityType: 'demo',
      ownerUserId: 'u1',
      payloads: const [],
      localIdFor: (_) => 'y',
    );
    final rows = await database.entitiesFor(
      entityType: 'demo',
      ownerUserId: 'u1',
    );
    expect(rows.single.syncState, 'pending');
  });
}
