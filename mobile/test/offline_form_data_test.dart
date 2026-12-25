// Vérifie que les formulaires ont leurs listes sans Internet, même si on ne
// les a jamais ouverts avant.
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/core/sync/offline_form_data.dart';
import 'package:sagastock_mobile/src/features/dispensations/data/clinical_supply_service.dart';
import 'package:sagastock_mobile/src/features/inventories/data/inventory_service.dart';
import 'package:sagastock_mobile/src/features/orders/data/order_service.dart';
import 'package:sagastock_mobile/src/features/organizations/data/organization_service.dart';
import 'package:sagastock_mobile/src/features/receipts/data/receipt_service.dart';
import 'package:sagastock_mobile/src/features/stocks/data/stock_service.dart';
import 'package:sagastock_mobile/src/features/structures/data/structure_service.dart';
import 'package:sagastock_mobile/src/features/users/data/user_service.dart';

/// Un faux serveur : il répond, il refuse une adresse, ou Internet est coupé.
class _Server extends Interceptor {
  bool online = true;
  String? refused;
  final asked = <String>[];

  @override
  void onRequest(RequestOptions options, RequestInterceptorHandler handler) {
    asked.add(options.path);
    if (!online) {
      return handler.reject(
        DioException(
          requestOptions: options,
          type: DioExceptionType.connectionError,
        ),
        true,
      );
    }
    if (refused != null && options.path.endsWith(refused!)) {
      return handler.reject(
        DioException(
          requestOptions: options,
          response: Response(requestOptions: options, statusCode: 403),
        ),
        true,
      );
    }
    const row = [
      {'id': 'x1', 'name': 'Un choix'},
    ];
    const choice = {
      'origins': [
        {'id': 'or1', 'label': 'ONG / NGOSSO'},
      ],
      'default': 'or1',
      'problem': null,
    };
    handler.resolve(
      Response<Map<String, dynamic>>(
        requestOptions: options,
        statusCode: 200,
        data: {
          // Les origines : une seule liste pour les lots, une par site ailleurs.
          if (options.path.endsWith('/batch-origins'))
            ...choice
          else
            'origins': {'s1': choice},
          'data': row,
          'sites': row,
          'products': row,
          'batches': row,
          'suppliers': row,
          'patients': row,
          'roles': row,
          'care_levels': row,
          'missions': row,
          'facilities': {'data': row, 'last_page': 1},
        },
      ),
    );
  }
}

void main() {
  late AppDatabase database;
  late _Server server;
  late ApiClient client;
  var number = 0;

  setUp(() {
    database = AppDatabase.forTesting(NativeDatabase.memory());
    server = _Server();
    client = ApiClient(dio: Dio()..interceptors.add(server));
  });
  tearDown(() => database.close());

  /// Connecte une personne neuve avec ce rôle et ces droits.
  Map<String, dynamic> signIn(
    String role,
    List<String> permissions, {
    bool readOnly = false,
  }) {
    final user = {
      'id': 'u${++number}',
      'role': role,
      'read_only': readOnly,
      'organization_id': 'o1',
      'project_id': 'p1',
      'permissions': permissions,
    };
    FlutterSecureStorage.setMockInitialValues({
      'auth_token': 'jeton',
      'cached_user': jsonEncode(user),
    });
    return user;
  }

  Future<void> prefetch(Map<String, dynamic> user, {DateTime? now}) =>
      OfflineFormData.prefetch(
        user,
        client: client,
        database: database,
        now: now,
      );

  const siteRights = [
    'stocks.view',
    'stocks.manage',
    'batches.manage',
    'dispensations.manage',
    'patients.view',
    'receipts.manage',
    'inventories.manage',
    'orders.manage',
  ];

  test('FOSA : tous les formulaires ont leurs listes sans Internet', () async {
    await prefetch(signIn('site_admin', siteRights));
    server.online = false;

    final stock = StockService(client: client, database: database);
    final movement = await stock.movementOptions('o1');
    expect(movement.lists['sites'], hasLength(1));
    expect(movement.lists['batches'], hasLength(1));
    expect(movement.lists['products'], hasLength(1));
    expect(await stock.keepBalances('o1'), hasLength(1));
    expect((await stock.batchOptions('o1'))['products'], hasLength(1));
    // Les origines (ONG/Bailleur) sont gardées pour les trois formulaires.
    expect(movement.origins['s1']!.defaultId, 'or1');
    expect((await stock.batchOrigins('o1')).label('or1'), 'ONG / NGOSSO');
    final clinical = ClinicalSupplyService(client: client, database: database);
    expect((await clinical.options('o1'))['products'], hasLength(1));
    expect(await clinical.patients('o1'), hasLength(1));
    final receipts = ReceiptService(client: client, database: database);
    expect((await receipts.options('o1')).sites, hasLength(1));
    expect(
      (await receipts.options('o1')).origins['s1']!.label('or1'),
      'ONG / NGOSSO',
    );
    final inventories = InventoryService(client: client, database: database);
    expect(await inventories.sites('o1'), hasLength(1));
    final orders = OrderService(client: client, database: database);
    expect((await orders.options('o1'))['sites'], hasLength(1));
  });

  test('lots : sans Internet, on cherche dans la liste gardée', () async {
    signIn('site_admin', siteRights);
    final stock = StockService(client: client, database: database);
    await stock.batches('o1');
    server.online = false;
    expect(await stock.batches('o1', search: 'choix'), hasLength(1));
    expect(await stock.batches('o1', search: 'absent'), isEmpty);
  });

  test('Admin Projet : nouvelle FOSA et nouveau compte', () async {
    await prefetch(
      signIn('project_admin', [
        'health_facilities.view',
        'health_facilities.manage',
        'users.create_site_admin',
      ]),
    );
    server.online = false;
    final structures = StructureService(client: client, database: database);
    final options = await structures.facilityOptions('o1', projectId: 'p1');
    expect(options['care_levels'], hasLength(1));
    final list = await structures.list('o1');
    expect((list['facilities'] as Map)['data'], hasLength(1));
    final users = UserService(client: client, database: database);
    expect(await users.assignableRoles(), hasLength(1));
  });

  test('Coordination : nouveau projet', () async {
    await prefetch(
      signIn('coordination_admin', ['missions.view', 'projects.manage']),
    );
    server.online = false;
    final service = OrganizationService(client: client, database: database);
    expect((await service.projectSetup('o1'))['missions'], hasLength(1));
  });

  test('on ne demande que ce que la personne a le droit de faire', () async {
    await prefetch(signIn('site_user', ['stocks.view', 'patients.view']));
    expect(server.asked, [
      '/organizations/o1/stocks/balances',
      '/organizations/o1/patients',
    ]);
    server.asked.clear();
    // Lecture seule : aucun formulaire à préparer.
    await prefetch(
      signIn('coordination_admin', ['projects.manage'], readOnly: true),
    );
    expect(server.asked, isEmpty);
    // Sago n'a pas de formulaire de terrain : seulement les droits à régler.
    await prefetch(signIn('sago_admin', siteRights));
    expect(server.asked, ['/profile/rights']);
  });

  test('une liste refusée ne bloque pas les autres', () async {
    server.refused = '/stocks/options';
    await prefetch(signIn('site_admin', siteRights));
    expect(server.asked, contains('/organizations/o1/orders/options'));
    // Le chef garde aussi ses boutons de droits.
    expect(server.asked.last, '/profile/rights');
  });

  test('une fois par quart d’heure, sauf si Internet est parti', () async {
    final user = signIn('site_admin', ['stocks.manage', 'orders.manage']);
    final start = DateTime(2026, 12, 24, 13);
    server.online = false;
    await prefetch(user, now: start);
    // Coupé dès la première liste : on n'insiste pas.
    expect(server.asked, hasLength(1));

    server.online = true;
    await prefetch(user, now: start.add(const Duration(minutes: 2)));
    expect(server.asked, hasLength(4));
    await prefetch(user, now: start.add(const Duration(minutes: 10)));
    expect(server.asked, hasLength(4));
    await prefetch(user, now: start.add(const Duration(minutes: 18)));
    expect(server.asked, hasLength(7));
  });
}
