// Vérifie le menu d'une ligne de stock : modifier le lot, corriger la quantité,
// archiver un lot vide, avec et sans Internet. L'Agent n'a pas ce menu.
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/features/stocks/data/stock_service.dart';
import 'package:sagastock_mobile/src/features/stocks/presentation/stock_line_actions.dart';

void main() {
  late AppDatabase database;
  late StockService service;
  var online = true;
  final sent = <RequestOptions>[];

  /// Une ligne de stock du serveur : 10 boîtes, dont 2 réservées.
  Map<String, dynamic> line(String id, String quantity) => {
    'id': id,
    'site_id': 's1',
    'batch_id': 'b-$id',
    'theoretical_quantity': quantity,
    'reserved_quantity': '2.0000',
    'available_quantity': '8.0000',
    'product': {'id': 'p1', 'name': 'Paracétamol'},
    'batch': {'id': 'b-$id', 'batch_number': 'LOT-$id'},
  };

  setUp(() {
    FlutterSecureStorage.setMockInitialValues({
      'auth_token': 'essai',
      'cached_user': jsonEncode({'id': 7, 'role': 'site_admin'}),
    });
    online = true;
    sent.clear();
    database = AppDatabase.forTesting(NativeDatabase.memory());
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
              sent.add(options);
              handler.resolve(
                Response<Map<String, dynamic>>(
                  requestOptions: options,
                  statusCode: 200,
                  data: options.method == 'GET'
                      ? {
                          'data': [line('1', '10.0000'), line('2', '0.0000')],
                        }
                      : {'ok': true},
                ),
              );
            },
          ),
        ),
    );
    service = StockService(client: client, database: database);
  });
  tearDown(() => database.close());

  test('corriger en ligne envoie seulement la différence', () async {
    final lines = await service.keepBalances('o1');
    final first = lines.firstWhere((row) => row['id'] == '1');
    for (final (quantity, type, gap) in [
      (7.5, 'adjustment_out', 2.5),
      (12.0, 'adjustment_in', 2.0),
    ]) {
      final done = await service.correctQuantity(
        'o1',
        balance: first,
        quantity: quantity,
        reason: 'Boîtes recomptées',
      );
      expect(done, isTrue);
      final data = sent.last.data as Map;
      expect(data['movement_type'], type);
      expect(data['quantity'], gap);
      expect(data['reason'], 'Boîtes recomptées');
    }
  });

  test('sans Internet, la ligne montre tout de suite le changement', () async {
    final lines = await service.keepBalances('o1');
    online = false;
    final done = await service.correctQuantity(
      'o1',
      balance: lines.firstWhere((row) => row['id'] == '1'),
      quantity: 6,
      reason: 'Boîtes recomptées',
    );
    expect(done, isFalse);
    var kept = await service.keepBalances('o1');
    final changed = kept.firstWhere((row) => row['id'] == '1');
    expect(changed['theoretical_quantity'], '6.0000');
    expect(changed['available_quantity'], '4.0000');
    expect(changed['waiting'], isTrue);
    // L'autre ligne n'a pas bougé.
    expect(
      kept.firstWhere((row) => row['id'] == '2')['theoretical_quantity'],
      '0.0000',
    );

    await service.hideArchivedBatch('o1', 'b-2');
    kept = await service.keepBalances('o1');
    expect(kept.map((row) => row['id']), ['1']);
  });

  /// Montre le menu ou le formulaire.
  Future<void> pump(WidgetTester tester, Widget child) => tester.pumpWidget(
    MaterialApp(
      home: Scaffold(body: SingleChildScrollView(child: child)),
    ),
  );

  testWidgets('le menu suit les droits de la personne', (tester) async {
    final chosen = <StockLineAction>[];
    Widget menu({required bool edit, required bool correct}) => StockLineMenu(
      canEdit: edit,
      canCorrect: correct,
      onSelected: chosen.add,
    );
    // L'Agent : rien.
    await pump(tester, menu(edit: false, correct: false));
    expect(find.byIcon(Icons.more_vert_rounded), findsNothing);
    // Le Responsable : les trois actions.
    await pump(tester, menu(edit: true, correct: true));
    await tester.tap(find.byIcon(Icons.more_vert_rounded));
    await tester.pumpAndSettle();
    for (final action in StockLineAction.values) {
      expect(find.text(action.label), findsOneWidget);
    }
    await tester.tap(find.text('Archiver'));
    await tester.pumpAndSettle();
    expect(chosen, [StockLineAction.archive]);
    // Le droit sur les quantités a été coupé.
    await pump(tester, menu(edit: true, correct: false));
    await tester.tap(find.byIcon(Icons.more_vert_rounded));
    await tester.pumpAndSettle();
    expect(find.text('Corriger la quantité'), findsNothing);
  });

  testWidgets('la correction refuse ce qui n’a pas de sens', (tester) async {
    final corrections = <(double, String)>[];
    String? refuse = 'Stock bloqué : inventaire en cours.';
    await pump(
      tester,
      StockCorrectionForm(
        balance: line('1', '10.0000'),
        refusal: (_) => refuse!,
        onSubmit: (quantity, reason) async {
          if (refuse != null) throw Exception();
          corrections.add((quantity, reason));
        },
      ),
    );
    final quantity = find.byKey(const ValueKey('stock-correct-quantity'));
    final reason = find.byKey(const ValueKey('stock-correct-reason'));
    await tester.enterText(reason, 'Boîtes recomptées');
    for (final (wrong, message) in [
      ('', 'Champ obligatoire.'),
      ('10', 'C’est déjà la quantité en stock.'),
      (
        '1',
        'Des boîtes de ce lot sont réservées : la quantité ne peut pas descendre en dessous.',
      ),
    ]) {
      await tester.enterText(quantity, wrong);
      await tester.tap(find.text('Corriger'));
      await tester.pump();
      expect(find.text(message), findsOneWidget);
    }
    // Le serveur refuse : le message est dans la fenêtre, la saisie reste.
    await tester.enterText(quantity, '6,5');
    await tester.tap(find.text('Corriger'));
    await tester.pumpAndSettle();
    expect(find.text('Stock bloqué : inventaire en cours.'), findsOneWidget);
    expect(find.text('6,5'), findsOneWidget);
    expect(corrections, isEmpty);

    refuse = null;
    await tester.tap(find.text('Corriger'));
    await tester.pumpAndSettle();
    expect(corrections, [(6.5, 'Boîtes recomptées')]);
  });
}
