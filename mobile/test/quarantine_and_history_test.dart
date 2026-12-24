// La quarantaine sur le téléphone (avec et sans Internet), et « Voir plus »
// dans l'Historique de l'Admin Sago.
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/data/local_first_repository.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/features/configuration/data/platform_configuration_service.dart';
import 'package:sagastock_mobile/src/features/stocks/data/stock_service.dart';
import 'package:sagastock_mobile/src/features/stocks/presentation/quarantines.dart';

void main() {
  late AppDatabase database;
  late LocalFirstRepository repository;
  late ApiClient client;
  var online = true;
  var total = 45;
  final sent = <RequestOptions>[];

  final balance = <String, dynamic>{
    'site_id': 's1',
    'batch_id': 'b1',
    'available_quantity': '10.0000',
    'site': {'id': 's1', 'name': 'Pharmacie'},
    'product': {'id': 'p1', 'name': 'Paracétamol'},
    'batch': {'id': 'b1', 'batch_number': 'LOT-1'},
  };
  final serverHold = <String, dynamic>{
    'id': 'h1',
    'site_id': 's1',
    'batch_id': 'b1',
    'hold_type': 'quarantine',
    'status': 'active',
    'quantity': '4.0000',
    'reason': 'Boîtes abîmées',
    'created_at': '2026-12-24T08:00:00Z',
    'site': balance['site'],
    'batch': {'batch_number': 'LOT-1', 'product': balance['product']},
  };

  setUp(() {
    FlutterSecureStorage.setMockInitialValues({});
    online = true;
    total = 45;
    sent.clear();
    database = AppDatabase.forTesting(NativeDatabase.memory());
    client = ApiClient(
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
              sent.add(options);
              final page = options.queryParameters['page'] as int? ?? 1;
              handler.resolve(
                Response<Map<String, dynamic>>(
                  requestOptions: options,
                  statusCode: 200,
                  data: options.path.contains('history')
                      ? {
                          'data': {
                            'last_page': (total / 20).ceil(),
                            'data': [
                              for (
                                var i = (page - 1) * 20;
                                i < page * 20 && i < total;
                                i++
                              )
                                {
                                  'id': 'c$i',
                                  'created_at': DateTime.utc(
                                    2026,
                                    12,
                                    24,
                                  ).subtract(Duration(hours: i)).toString(),
                                },
                            ],
                          },
                        }
                      : options.method == 'GET'
                      ? {
                          'data': [serverHold],
                          'last_page': 1,
                        }
                      : {'hold': serverHold},
                ),
              );
            },
          ),
        ),
    );
    repository = LocalFirstRepository(
      database: database,
      client: client,
      readSecureValue: (key) async => {
        'auth_token': 'token',
        'cached_user': jsonEncode({'id': 'u1'}),
      }[key],
    );
  });
  tearDown(() => database.close());

  test('une quarantaine sans Internet est montrée et compte déjà', () async {
    final service = StockService(client: client, repository: repository);
    await service.holds('o1');
    online = false;
    expect(
      await service.quarantine(
        'o1',
        balance: balance,
        quantity: 3,
        reason: 'À contrôler',
      ),
      isFalse,
    );
    final rows = sortedHolds(await service.holds('o1'));
    expect(rows, hasLength(2));
    expect(isPendingHold(rows.first), isTrue);
    expect((rows.first['batch'] as Map)['product']['name'], 'Paracétamol');
    // Celle du serveur est déjà retirée du stock ; seule la nouvelle compte.
    expect(freeQuantity(balance, rows), 7);
    final waiting = await database.watchOperations('u1').first;
    expect(waiting.single.endpoint, '/organizations/o1/stocks/holds');
    expect(jsonDecode(waiting.single.payloadJson), {
      'site_id': 's1',
      'batch_id': 'b1',
      'hold_type': 'quarantine',
      'quantity': 3,
      'reason': 'À contrôler',
    });
  });

  test('le lot choisi dans « Nouveau mouvement » retrouve sa ligne', () {
    expect(stockLine([balance], 's1', 'b1'), balance);
    expect(stockLine([balance], 's1', 'autre'), isNull);
    expect(stockLine([balance], 'autre', 'b1'), isNull);
  });

  test('une libération sans Internet ne revient pas « active »', () async {
    final service = StockService(client: client, repository: repository);
    final hold = (await service.holds('o1')).single;
    online = false;
    expect(await service.releaseHold('o1', hold, 'Conforme'), isFalse);
    final after = (await service.holds('o1')).single;
    expect(isActiveHold(after), isFalse);
    expect(isPendingHold(after), isTrue);
    final waiting = await database.watchOperations('u1').first;
    expect(
      waiting.single.endpoint,
      '/organizations/o1/stocks/holds/h1/release',
    );
  });

  testWidgets('le formulaire refuse trop de boîtes et un motif vide', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(420, 1000));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final done = <Object>[];
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: QuarantineForm(
            balances: [balance],
            holds: const [],
            onSubmit: (row, quantity, reason) async =>
                done.addAll([row['batch_id'], quantity, reason]),
          ),
        ),
      ),
    );
    await tester.tap(find.text('Isoler'));
    await tester.pumpAndSettle();
    expect(find.text('Sélectionnez un lot.'), findsOne);
    await tester.tap(find.text('Médicament et lot *'));
    await tester.pumpAndSettle();
    await tester.tap(find.textContaining('LOT-1').last);
    await tester.pumpAndSettle();
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Quantité *'),
      '11',
    );
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Justification *'),
      'Boîtes abîmées',
    );
    await tester.tap(find.text('Isoler'));
    await tester.pumpAndSettle();
    expect(find.text('Il reste 10 en stock sur ce lot.'), findsOne);
    expect(done, isEmpty);
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Quantité *'),
      '2,5',
    );
    await tester.tap(find.text('Isoler'));
    await tester.pumpAndSettle();
    expect(done, ['b1', 2.5, 'Boîtes abîmées']);
  });

  testWidgets(
    '« Libérer » : seulement avec le droit, et si elle est en cours',
    (tester) async {
      Future<void> show(Map<String, dynamic> hold, VoidCallback? release) =>
          tester.pumpWidget(
            MaterialApp(
              home: Scaffold(
                body: QuarantineCard(hold: hold, onRelease: release),
              ),
            ),
          );
      await show(serverHold, () {});
      expect(find.text('Libérer'), findsOne);
      await show(serverHold, null);
      expect(find.text('Libérer'), findsNothing);
      await show({...serverHold, 'status': 'released'}, () {});
      expect(find.text('Libérer'), findsNothing);
      await show({...serverHold, '_sync_status': 'pending'}, () {});
      expect(find.text('Libérer'), findsNothing);
      expect(find.text('En attente de synchronisation'), findsOne);
    },
  );

  test('« Voir plus » : 20, 40, puis 45, et tout reste hors ligne', () async {
    final service = PlatformConfigurationService(
      client: client,
      repository: repository,
    );
    var history = await service.history();
    expect((history.items.length, history.hasMore), (20, true));
    history = await service.moreHistory(history);
    expect((history.items.length, history.hasMore), (40, true));
    history = await service.moreHistory(history);
    expect((history.items.length, history.hasMore), (45, false));
    expect(history.items.last['id'], 'c44');
    expect(sent, hasLength(3));
    online = false;
    history = await service.history();
    expect((history.items.length, history.hasMore), (45, false));
    expect(history.items.first['id'], 'c0');
  });

  test('vingt changements ou moins : pas de « Voir plus »', () async {
    total = 20;
    final history = await PlatformConfigurationService(
      client: client,
      repository: repository,
    ).history();
    expect((history.items.length, history.hasMore), (20, false));
  });
}
