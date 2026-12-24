import 'package:sagastock_mobile/src/features/stocks/presentation/stocks_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/features/stocks/presentation/stock_movement_form.dart';

/// Signalé le 22/12/2026 : impossible de choisir le médicament et le lot
/// d'un mouvement quand aucun lot n'existe encore. Désormais : le médicament,
/// puis un de ses lots, ou « Nouveau lot » pour une entrée de stock.
void main() {
  final sites = [
    {
      'id': 's1',
      'name': 'Pharmacie',
      'health_facility': {'name': 'CSI Dogba'},
    },
  ];
  final products = [
    {'id': 'p1', 'code': 'PARA', 'name': 'Paracétamol'},
    {'id': 'p2', 'code': 'AMOX', 'name': 'Amoxicilline'},
  ];
  final batches = [
    {
      'id': 'b2',
      'product_id': 'p2',
      'batch_number': 'A-1',
      'expires_on': '2027-01-31',
      'product': {'id': 'p2', 'code': 'AMOX', 'name': 'Amoxicilline'},
    },
  ];

  /// Ouvre le formulaire ; [sent] reçoit ce qui part au serveur.
  Future<void> open(WidgetTester tester, Map<String, Object?> sent) async {
    await tester.binding.setSurfaceSize(const Size(420, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: StockMovementForm(
            sites: sites,
            batches: batches,
            products: products,
            onSubmit:
                ({
                  required siteId,
                  required batchId,
                  required movementType,
                  required quantity,
                  reason,
                  productId,
                  newBatchNumber,
                  newBatchExpiresOn,
                }) async {
                  sent.addAll({
                    'site': siteId,
                    'batch': batchId,
                    'type': movementType,
                    'quantity': quantity,
                    'product': productId,
                    'number': newBatchNumber,
                    'expires': newBatchExpiresOn,
                  });
                },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
  }

  /// Choisit une valeur dans une liste déroulante.
  Future<void> choose(WidgetTester tester, String field, String value) async {
    await tester.tap(find.text(field));
    await tester.pumpAndSettle();
    await tester.tap(find.text(value).last);
    await tester.pumpAndSettle();
  }

  testWidgets('un premier stock crée un nouveau lot', (tester) async {
    final sent = <String, Object?>{};
    await open(tester, sent);

    await choose(
      tester,
      'Site de stockage / dispensation',
      'Pharmacie · CSI Dogba',
    );
    await choose(tester, 'Nature du mouvement', 'Stock initial');
    await choose(tester, 'Médicament / produit médical', 'Paracétamol · PARA');
    // Paracétamol n'a encore aucun lot : seul « Nouveau lot » est proposé.
    await tester.tap(find.text('Lot'));
    await tester.pumpAndSettle();
    expect(find.text('A-1 · expire le 31/01/2027'), findsNothing);
    await tester.tap(find.text('＋ Nouveau lot').last);
    await tester.pumpAndSettle();

    await tester.enterText(
      find.widgetWithText(TextFormField, 'Numéro du nouveau lot'),
      'LOT-1',
    );
    await tester.tap(find.text('Choisir une date'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Quantité'),
      '50',
    );
    await tester.tap(find.text('Valider'));
    await tester.pumpAndSettle();

    expect(sent['batch'], 'new');
    expect(sent['product'], 'p1');
    expect(sent['number'], 'LOT-1');
    expect(sent['expires'], isNotNull);
    expect(sent['quantity'], 50);
  });

  testWidgets('une sortie ne propose que les lots existants du médicament', (
    tester,
  ) async {
    await open(tester, {});
    await choose(tester, 'Nature du mouvement', 'Sortie de stock');
    await choose(tester, 'Médicament / produit médical', 'Amoxicilline · AMOX');
    await tester.tap(find.text('Lot'));
    await tester.pumpAndSettle();
    expect(find.text('A-1 · expire le 31/01/2027'), findsWidgets);
    expect(find.text('＋ Nouveau lot'), findsNothing);
  });

  testWidgets(
    'passer d’une entrée à une sortie efface « Nouveau lot » et ses cases',
    (tester) async {
      await open(tester, {});
      await choose(tester, 'Nature du mouvement', 'Stock initial');
      await choose(
        tester,
        'Médicament / produit médical',
        'Paracétamol · PARA',
      );
      await choose(tester, 'Lot', '＋ Nouveau lot');
      expect(find.text('Numéro du nouveau lot'), findsOneWidget);

      await choose(tester, 'Stock initial', 'Sortie de stock');
      // Le champ Lot est vide et les cases du nouveau lot ont disparu.
      expect(find.text('＋ Nouveau lot'), findsNothing);
      expect(find.text('Numéro du nouveau lot'), findsNothing);
    },
  );

  testWidgets('passer entre deux entrées garde « Nouveau lot » affiché', (
    tester,
  ) async {
    await open(tester, {});
    await choose(tester, 'Nature du mouvement', 'Stock initial');
    await choose(tester, 'Médicament / produit médical', 'Paracétamol · PARA');
    await choose(tester, 'Lot', '＋ Nouveau lot');

    await choose(tester, 'Stock initial', 'Autre entrée');
    // Le lot retenu reste visible, avec ses cases.
    expect(find.text('＋ Nouveau lot'), findsOneWidget);
    expect(find.text('Numéro du nouveau lot'), findsOneWidget);
  });

  testWidgets('une erreur inattendue rend le bouton Valider utilisable', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(420, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    var calls = 0;
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: StockMovementForm(
            sites: sites,
            batches: batches,
            products: products,
            onSubmit:
                ({
                  required siteId,
                  required batchId,
                  required movementType,
                  required quantity,
                  reason,
                  productId,
                  newBatchNumber,
                  newBatchExpiresOn,
                }) async {
                  calls++;
                  throw StateError('panne');
                },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await choose(
      tester,
      'Site de stockage / dispensation',
      'Pharmacie · CSI Dogba',
    );
    await choose(tester, 'Nature du mouvement', 'Sortie de stock');
    await choose(tester, 'Médicament / produit médical', 'Amoxicilline · AMOX');
    await choose(tester, 'Lot', 'A-1 · expire le 31/01/2027');
    await tester.enterText(find.widgetWithText(TextFormField, 'Quantité'), '2');
    await tester.tap(find.text('Valider'));
    await tester.pumpAndSettle();
    expect(find.text('Le mouvement n’a pas pu être enregistré.'), findsOne);
    // On peut réessayer : le bouton répond encore.
    await tester.tap(find.text('Valider'));
    await tester.pumpAndSettle();
    expect(calls, 2);
  });

  test('la lecture des erreurs du serveur ne plante jamais', () {
    expect(stockServerError(null), isNull);
    expect(stockServerError('texte'), isNull);
    expect(
      stockServerError({
        'errors': {
          'quantity': ['Stock insuffisant.'],
        },
      }),
      'Stock insuffisant.',
    );
    expect(
      stockServerError({
        'errors': {'quantity': 'Stock insuffisant.'},
      }),
      'Stock insuffisant.',
    );
    expect(
      stockServerError({
        'errors': {'quantity': <String>[]},
        'message': 'Refusé.',
      }),
      'Refusé.',
    );
    expect(stockServerError({'errors': 'mauvais'}), isNull);
  });

  // Vu au téléphone le 22/12/2026 : « 100.00 » au lieu de « 100 ».
  test('les quantités sont écrites à la française', () {
    expect(frenchQuantity(100), '100');
    expect(frenchQuantity(0), '0');
    expect(frenchQuantity(12.5), '12,5');
    expect(frenchQuantity(0.25), '0,25');
  });
}
