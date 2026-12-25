import 'package:sagastock_mobile/src/features/stocks/presentation/stocks_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/features/stocks/data/stock_origin.dart';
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
  Future<void> open(
    WidgetTester tester,
    Map<String, Object?> sent, {
    Map<String, OriginChoice> origins = const {},
    List<Map<String, dynamic>>? lots,
  }) async {
    await tester.binding.setSurfaceSize(const Size(420, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: StockMovementForm(
            sites: sites,
            batches: lots ?? batches,
            origins: origins,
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
                  originId,
                }) async {
                  sent.addAll({
                    'site': siteId,
                    'batch': batchId,
                    'type': movementType,
                    'quantity': quantity,
                    'product': productId,
                    'number': newBatchNumber,
                    'expires': newBatchExpiresOn,
                    'origin': originId,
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

  /// Remplit une entrée avec un nouveau lot, sans l'origine.
  Future<void> newLot(WidgetTester tester) async {
    await choose(
      tester,
      'Site de stockage / dispensation',
      'Pharmacie · CSI Dogba',
    );
    await choose(tester, 'Nature du mouvement', 'Stock initial');
    await choose(tester, 'Médicament / produit médical', 'Paracétamol · PARA');
    await choose(tester, 'Lot', '＋ Nouveau lot');
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Numéro du nouveau lot'),
      'L-1',
    );
    await tester.tap(find.text('Choisir une date'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();
    await tester.enterText(find.widgetWithText(TextFormField, 'Quantité'), '9');
  }

  const two = [
    {'id': 'or1', 'label': 'ONG / NGOSSO'},
    {'id': 'or2', 'label': 'ONG / UNICEF'},
  ];

  testWidgets('deux origines possibles : il faut choisir', (tester) async {
    final sent = <String, Object?>{};
    await open(tester, sent, origins: {'s1': const OriginChoice(origins: two)});
    await newLot(tester);
    await tester.tap(find.text('Valider'));
    await tester.pumpAndSettle();
    expect(sent, isEmpty);
    expect(
      find.text('Choisissez l’origine (ONG/Bailleur) de ces boîtes.'),
      findsOneWidget,
    );
    await choose(tester, 'Origine (ONG/Bailleur) *', 'ONG / UNICEF');
    await tester.tap(find.text('Valider'));
    await tester.pumpAndSettle();
    expect(sent['origin'], 'or2');
  });

  testWidgets('une seule origine : elle est déjà mise', (tester) async {
    final sent = <String, Object?>{};
    await open(
      tester,
      sent,
      origins: {
        's1': OriginChoice(origins: two.take(1).toList(), defaultId: 'or1'),
      },
    );
    await newLot(tester);
    expect(find.text('ONG / NGOSSO'), findsOneWidget);
    await tester.tap(find.text('Valider'));
    await tester.pumpAndSettle();
    expect(sent['origin'], 'or1');
  });

  testWidgets('sans bailleur, rien ne part', (tester) async {
    const problem =
        'Le bailleur du projet manque : demandez à la Coordination de le renseigner.';
    final sent = <String, Object?>{};
    await open(
      tester,
      sent,
      origins: {'s1': const OriginChoice(problem: problem)},
    );
    await newLot(tester);
    expect(find.text(problem), findsOneWidget);
    await tester.tap(find.text('Valider'));
    await tester.pumpAndSettle();
    expect(sent, isEmpty);
  });

  testWidgets('un lot connu montre son origine et ne la redemande pas', (
    tester,
  ) async {
    final sent = <String, Object?>{};
    await open(
      tester,
      sent,
      origins: {'s1': const OriginChoice(origins: two)},
      lots: [
        {
          ...batches.first,
          'origin_id': 'or2',
          'stock_origin': {'id': 'or2', 'label': 'ONG / UNICEF'},
        },
      ],
    );
    await choose(
      tester,
      'Site de stockage / dispensation',
      'Pharmacie · CSI Dogba',
    );
    await choose(tester, 'Nature du mouvement', 'Autre entrée');
    await choose(tester, 'Médicament / produit médical', 'Amoxicilline · AMOX');
    await choose(tester, 'Lot', 'A-1 (ONG / UNICEF) · expire le 31/01/2027');
    expect(find.text('Origine (ONG/Bailleur) *'), findsNothing);
    await tester.enterText(find.widgetWithText(TextFormField, 'Quantité'), '2');
    await tester.tap(find.text('Valider'));
    await tester.pumpAndSettle();
    expect(sent['batch'], 'b2');
    expect(sent['origin'], isNull);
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
                  originId,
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
