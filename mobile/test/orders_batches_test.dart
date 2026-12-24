import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/features/orders/presentation/orders_page.dart';

/// Commandes : la quantité accepte la virgule, une erreur garde la saisie,
/// et le bouton Annuler ferme sans rien envoyer.
void main() {
  final sites = [
    {'id': 's1', 'name': 'Pharmacie'},
  ];
  final products = [
    {'id': 'p1', 'name': 'Paracétamol'},
  ];

  /// Ouvre la fenêtre de commande ; [result] reçoit ce qu'elle rend.
  Future<void> open(
    WidgetTester tester,
    OrderSubmit onSubmit,
    List<Object?> result,
  ) async {
    await tester.binding.setSurfaceSize(const Size(420, 1200));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      MaterialApp(
        home: Builder(
          builder: (context) => Scaffold(
            body: Center(
              child: TextButton(
                onPressed: () async {
                  result.add(
                    await showDialog<bool>(
                      context: context,
                      builder: (_) => Dialog(
                        child: OrderForm(
                          sites: sites,
                          products: products,
                          onSubmit: onSubmit,
                        ),
                      ),
                    ),
                  );
                },
                child: const Text('Ouvrir'),
              ),
            ),
          ),
        ),
      ),
    );
    await tester.tap(find.text('Ouvrir'));
    await tester.pumpAndSettle();
  }

  test('la quantité accepte la virgule et refuse le vide', () {
    expect(orderQuantity('2,5'), 2.5);
    expect(orderQuantity(' 12 '), 12);
    expect(orderQuantity(''), isNull);
    expect(orderQuantity('abc'), isNull);
  });

  testWidgets('une quantité vide est refusée, rien ne part', (tester) async {
    var calls = 0;
    final result = <Object?>[];
    await open(tester, (_) async {
      calls++;
      return true;
    }, result);
    await tester.tap(find.text('Enregistrer'));
    await tester.pumpAndSettle();
    expect(find.text('Saisissez une quantité supérieure à zéro.'), findsOne);
    expect(calls, 0);
  });

  testWidgets('« 2,5 » part comme 2.5 et la fenêtre se ferme', (tester) async {
    Map<String, dynamic>? sent;
    final result = <Object?>[];
    await open(tester, (data) async {
      sent = data;
      return true;
    }, result);
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Quantité demandée'),
      '2,5',
    );
    await tester.tap(find.text('Enregistrer'));
    await tester.pumpAndSettle();
    final lines = sent!['lines'] as List;
    expect((lines.first as Map)['requested_quantity'], 2.5);
    expect(result, [true]);
  });

  testWidgets('un refus du serveur garde la saisie et affiche le motif', (
    tester,
  ) async {
    final result = <Object?>[];
    await open(tester, (_) async {
      final request = RequestOptions(path: '/orders');
      throw DioException(
        requestOptions: request,
        response: Response(
          requestOptions: request,
          statusCode: 422,
          data: {
            'errors': {
              'lines': ['Produit hors liste.'],
            },
          },
        ),
      );
    }, result);
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Quantité demandée'),
      '4',
    );
    await tester.tap(find.text('Enregistrer'));
    await tester.pumpAndSettle();
    expect(find.text('Produit hors liste.'), findsOne);
    expect(find.text('4'), findsOne);
    expect(result, isEmpty);
  });

  testWidgets('Annuler ferme sans rien envoyer', (tester) async {
    var calls = 0;
    final result = <Object?>[];
    await open(tester, (_) async {
      calls++;
      return true;
    }, result);
    await tester.tap(find.text('Annuler'));
    await tester.pumpAndSettle();
    expect(result, [null]);
    expect(calls, 0);
  });
}
