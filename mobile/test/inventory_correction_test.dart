// Vérifie la correction d'un inventaire refusé : le bouton, les quantités qui
// reviennent, les lots à recompter, et le travail sans Internet.
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/features/inventories/data/inventory_service.dart';
import 'package:sagastock_mobile/src/features/inventories/presentation/inventories_page.dart';

/// Un inventaire avec deux lots déjà comptés.
Map<String, dynamic> _inventory(String status, {bool moved = false}) => {
  'id': 'i1',
  'reference': 'INV-1',
  'status': status,
  'can_correct': status == 'rejected',
  'rejection_reason': 'Recomptez le lot A',
  'period_date': '2026-12-22',
  'site': {'name': 'Pharmacie Essai'},
  'lines': [
    {
      'id': 'l1',
      'theoretical_quantity': '10.0000',
      'physical_quantity': '8.0000',
      'justification': 'Deux boîtes abîmées',
      'product': {'name': 'Paracétamol'},
      'batch': {'batch_number': 'LOT-A'},
    },
    {
      'id': 'l2',
      'theoretical_quantity': moved ? '7.0000' : '10.0000',
      'physical_quantity': moved ? null : '10.0000',
      'needs_recount': moved,
      'product': {'name': 'Paracétamol'},
      'batch': {'batch_number': 'LOT-B'},
    },
  ],
  'refusals': [
    if (status == 'counting')
      {
        'reason': 'Recomptez le lot A',
        'refused_at': '2026-12-23T10:00:00Z',
        'refuser': {'name': 'Chef Projet'},
        'lines': [
          {
            'product': 'Paracétamol',
            'batch': 'LOT-A',
            'theoretical': '10.0000',
            'physical': '8.0000',
            'justification': 'Deux boîtes abîmées',
          },
        ],
      },
  ],
};

/// Un faux service : il rouvre l'inventaire et note ce qu'on envoie.
class _Service extends InventoryService {
  _Service(this.current);

  Map<String, dynamic> current;
  final sent = <List<Map<String, dynamic>>>[];
  var submitted = 0;

  @override
  Stream<int> waiting() => const Stream.empty();
  @override
  Future<List<Map<String, dynamic>>> organizations() async => [
    {'id': 'o1', 'name': 'ONG Essai'},
  ];
  @override
  Future<List<Map<String, dynamic>>> inventories(String id) async => [current];
  @override
  Future<List<Map<String, dynamic>>> sites(String id) async => const [];
  @override
  Future<int> pendingCount() async => 0;
  @override
  Future<bool> reopen(String id, String inventory) async {
    current = _inventory('counting');
    return true;
  }

  @override
  Future<bool> count(
    String id,
    String inventory,
    List<Map<String, dynamic>> lines,
  ) async {
    sent.add(lines);
    return true;
  }

  @override
  Future<bool> submit(String id, String inventory) async {
    submitted++;
    return true;
  }
}

void _signIn(String role, List<String> permissions) =>
    FlutterSecureStorage.setMockInitialValues({
      'auth_token': 'essai',
      'cached_user': jsonEncode({
        'id': 'u1',
        'role': role,
        'organization': {'id': 'o1', 'name': 'ONG Essai'},
        'permissions': permissions,
      }),
    });

Future<void> _pump(WidgetTester tester, InventoryService service) async {
  tester.view.physicalSize = const Size(1200, 2600);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(MaterialApp(home: InventoriesPage(service: service)));
  await tester.pumpAndSettle();
}

Future<void> _tap(WidgetTester tester, String text) async {
  await tester.tap(find.text(text).last);
  await tester.pumpAndSettle();
}

void main() {
  const rights = ['inventories.view', 'inventories.manage'];

  testWidgets('corriger : les quantités reviennent, une seule change', (
    tester,
  ) async {
    _signIn('site_admin', rights);
    final service = _Service(_inventory('rejected'));
    await _pump(tester, service);
    expect(find.text('Motif du refus : Recomptez le lot A'), findsOneWidget);

    await _tap(tester, 'Corriger');
    expect(find.text('Corriger l’inventaire ?'), findsOneWidget);
    await _tap(tester, 'Annuler');
    expect(find.text('Continuer l’inventaire'), findsNothing);
    await _tap(tester, 'Corriger');
    await _tap(tester, 'Corriger');
    // Rouvert : le motif et l'ancien comptage restent lisibles.
    expect(find.text('Motif du refus : Recomptez le lot A'), findsOneWidget);
    await _tap(tester, 'Comptages refusés (1)');
    expect(find.textContaining('Chef Projet'), findsOneWidget);
    expect(
      find.textContaining('attendu 10, compté 8 (écart -2)'),
      findsOneWidget,
    );

    await _tap(tester, 'Continuer l’inventaire');
    await _tap(tester, 'Suivant');
    final boxes = find.byType(TextFormField);
    expect(tester.widget<TextFormField>(boxes.at(0)).controller!.text, '8');
    await tester.enterText(boxes.at(0), '9');
    await _tap(tester, 'Suivant');
    await _tap(tester, 'Suivant');
    await _tap(tester, 'Soumettre');
    expect(service.submitted, 1);
    expect(service.sent.single.map((line) => line['physical_quantity']), [
      9,
      10,
    ]);
    // Le serveur saura si le stock a bougé pendant ce temps.
    expect(service.sent.single.first['theoretical_seen'], '10.0000');
  });

  testWidgets('un lot qui a bougé est à recompter, sinon on n’avance pas', (
    tester,
  ) async {
    _signIn('site_admin', rights);
    await _pump(tester, _Service(_inventory('counting', moved: true)));
    expect(find.byKey(const ValueKey('inventory-to-recount')), findsOneWidget);
    await _tap(tester, 'Continuer l’inventaire');
    await _tap(tester, 'Suivant');
    expect(find.text('À recompter'), findsOneWidget);
    // Le lot à recompter est en haut, et sa case est vide. L'autre montre « 8 ».
    final boxes = find.byType(TextFormField);
    String text(int i) =>
        tester.widget<TextFormField>(boxes.at(i)).controller!.text;
    expect([text(0), text(1)], ['', '8']);
    await _tap(tester, 'Suivant');
    expect(find.textContaining('Lot LOT-B, quantité comptée.'), findsOneWidget);
  });

  testWidgets('l’Agent et l’Admin Projet ne peuvent pas corriger', (
    tester,
  ) async {
    for (final (role, allowed) in [
      ('site_user', ['inventories.view']),
      ('project_admin', [...rights, 'inventories.validate']),
    ]) {
      _signIn(role, allowed);
      await tester.pumpWidget(const SizedBox());
      await _pump(tester, _Service(_inventory('rejected')));
      expect(find.text('INV-1'), findsOneWidget);
      expect(find.text('Corriger'), findsNothing, reason: role);
    }
  });

  testWidgets('un vieil inventaire refusé ne se corrige plus', (tester) async {
    _signIn('site_admin', rights);
    await _pump(
      tester,
      _Service({..._inventory('rejected'), 'can_correct': false}),
    );
    expect(find.text('Motif du refus : Recomptez le lot A'), findsOneWidget);
    expect(find.text('Corriger'), findsNothing);
  });

  test('renvoyer l’inventaire efface l’ancien refus « à corriger »', () async {
    _signIn('site_admin', rights);
    final database = AppDatabase.forTesting(NativeDatabase.memory());
    addTearDown(database.close);
    var online = false;
    final asked = <String>[];
    final client = ApiClient(
      dio: Dio(BaseOptions(baseUrl: 'https://example.test'))
        ..interceptors.add(
          InterceptorsWrapper(
            onRequest: (options, handler) {
              if (!online) {
                return handler.reject(
                  DioException(
                    requestOptions: options,
                    type: DioExceptionType.connectionError,
                  ),
                );
              }
              asked.add('${options.method} ${options.path}');
              handler.resolve(
                Response<Map<String, dynamic>>(
                  requestOptions: options,
                  statusCode: 200,
                  data: const {},
                ),
              );
            },
          ),
        ),
    );
    final service = InventoryService(client: client, database: database);
    // Deux envois sans Internet, tous deux refusés ensuite par le serveur.
    await service.submit('o1', 'i1');
    await service.submit('o1', 'i2');
    for (final operation in await database.watchOperations('u1').first) {
      await database.failOperation(
        operationId: operation.operationId,
        error: 'Toutes les lignes doivent être comptées.',
        status: 'failed',
        attemptCount: 1,
      );
    }
    final keys = {
      for (final operation in await database.watchOperations('u1').first)
        operation.endpoint: operation.idempotencyKey,
    };
    expect(keys, hasLength(2));

    online = true;
    expect(await service.submit('o1', 'i1'), isTrue);
    // Le refus de l'autre inventaire reste : il n'est pas réglé.
    final left = await database.watchOperations('u1').first;
    expect(left.single.endpoint, '/organizations/o1/inventories/i2/submit');
    expect(
      asked,
      contains(
        'DELETE /auth/refused/${keys['/organizations/o1/inventories/i1/submit']}',
      ),
    );
  });

  test('sans Internet, la correction s’ouvre et attend le réseau', () async {
    _signIn('site_admin', rights);
    final database = AppDatabase.forTesting(NativeDatabase.memory());
    addTearDown(database.close);
    var online = true;
    final client = ApiClient(
      dio: Dio(BaseOptions(baseUrl: 'https://example.test'))
        ..interceptors.add(
          InterceptorsWrapper(
            onRequest: (options, handler) => online
                ? handler.resolve(
                    Response<Map<String, dynamic>>(
                      requestOptions: options,
                      statusCode: 200,
                      data: {
                        'data': [_inventory('rejected')],
                      },
                    ),
                  )
                : handler.reject(
                    DioException(
                      requestOptions: options,
                      type: DioExceptionType.connectionError,
                    ),
                  ),
          ),
        ),
    );
    final service = InventoryService(client: client, database: database);
    await service.inventories('o1');
    online = false;
    expect(await service.reopen('o1', 'i1'), isFalse);
    final kept = (await service.inventories('o1')).single;
    expect(kept['status'], 'counting');
    expect((kept['lines'] as List).first['physical_quantity'], '8.0000');
    // On peut compter tout de suite : seul l'envoi attend.
    expect(InventoryService.hasPendingAction(kept), isFalse);
    expect(await service.submit('o1', 'i1'), isFalse);
    expect(
      InventoryService.hasPendingAction(
        (await service.inventories('o1')).single,
      ),
      isTrue,
    );
  });
}
