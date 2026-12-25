// Vérifie l'assistant « Nouvelle réception », sans serveur :
// un faux envoi remplace le vrai service.
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/theme/app_theme.dart';
import 'package:sagastock_mobile/src/core/widgets/app_form_sheet.dart';
import 'package:sagastock_mobile/src/core/widgets/refusal_form.dart';
import 'package:sagastock_mobile/src/features/receipts/presentation/receipts_page.dart';
import 'package:sagastock_mobile/src/features/stocks/data/stock_origin.dart';

void main() {
  test('« Valider » refusé : la phrase du serveur est répétée', () {
    DioException refusal(int status, Object? data) {
      final request = RequestOptions();
      return DioException(
        requestOptions: request,
        response: Response(
          requestOptions: request,
          statusCode: status,
          data: data,
        ),
      );
    }

    const blocked = 'Stock bloqué : l’inventaire INV-7 attend une réponse.';
    expect(receiptRefusal(refusal(423, {'message': blocked})), blocked);
    expect(receiptRefusal(refusal(403, null)), contains('permission'));
    expect(receiptRefusal(refusal(500, null)), contains('brouillon'));
    // « Refuser » qui échoue parle bien de refus.
    expect(receiptRefuseFailure(refusal(403, null)), contains('refuser'));
    const done = 'Cette réception a déjà été validée.';
    expect(receiptRefuseFailure(refusal(422, {'message': done})), done);
  });

  /// Montre un morceau d'écran tout seul.
  Future<void> show(WidgetTester tester, Widget child) => tester.pumpWidget(
    MaterialApp(
      theme: AppTheme.light,
      home: Scaffold(body: child),
    ),
  );

  testWidgets('brouillon : les deux boutons, « Refuser » répond', (
    tester,
  ) async {
    var refused = 0;
    const draft = {'reference': 'REC-1', 'status': 'draft', 'items': []};
    await show(
      tester,
      ReceiptCard(receipt: draft, onValidate: () {}, onRefuse: () => refused++),
    );
    expect(find.text('Valider et créditer le stock'), findsOneWidget);
    await tester.tap(find.text('Refuser'));
    expect(refused, 1);
    // Sans le droit : aucun bouton.
    await show(tester, const ReceiptCard(receipt: draft));
    expect(find.text('Refuser'), findsNothing);
  });

  testWidgets('refusée : qui, quand et pourquoi se lisent', (tester) async {
    await show(
      tester,
      const ReceiptCard(
        receipt: {
          'reference': 'REC-1',
          'status': 'refused',
          'refusal_reason': 'Cartons mouillés',
          'refused_at': '2026-12-25T10:00:00Z',
          'refuser': {'name': 'Awa Essai'},
          'items': [],
        },
      ),
    );
    expect(find.text('Refusée'), findsOneWidget);
    expect(find.text('Refusée par Awa Essai, le 25/12/2026'), findsOneWidget);
    expect(find.text('Motif du refus : Cartons mouillés'), findsOneWidget);
  });

  testWidgets('le motif est obligatoire', (tester) async {
    String? reason;
    await show(
      tester,
      Builder(
        builder: (context) => TextButton(
          onPressed: () async => reason = await showAppFormSheet<String>(
            context: context,
            title: 'Refuser la réception',
            builder: (_) => const RefusalForm(),
          ),
          child: const Text('Ouvrir'),
        ),
      ),
    );
    await tester.tap(find.text('Ouvrir'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Refuser'));
    await tester.pumpAndSettle();
    // Rien d'écrit : la fenêtre reste ouverte.
    expect(find.byType(RefusalForm), findsOneWidget);
    await tester.enterText(find.byType(TextFormField), 'Cartons mouillés');
    await tester.tap(find.text('Refuser'));
    await tester.pumpAndSettle();
    expect(reason, 'Cartons mouillés');
  });

  /// Ouvre l'assistant dans sa fenêtre, comme dans l'application.
  Future<void> openWizard(
    WidgetTester tester,
    ReceiptSubmit onSubmit, {
    Map<String, OriginChoice> origins = const {},
  }) async {
    tester.view.physicalSize = const Size(900, 1800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light,
        home: Scaffold(
          body: Builder(
            builder: (context) => Center(
              child: TextButton(
                onPressed: () => showAppFormSheet<void>(
                  context: context,
                  title: 'Nouvelle réception',
                  builder: (_) => ReceiptWizard(
                    sites: const [
                      {'id': 1, 'name': 'Pharmacie centrale'},
                    ],
                    suppliers: const [
                      {'id': 2, 'name': 'CENAME'},
                    ],
                    products: const [
                      {'id': 3, 'code': 'P001', 'name': 'Paracétamol'},
                    ],
                    onSubmit: onSubmit,
                    origins: origins,
                  ),
                ),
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

  /// Choisit une valeur dans une liste déroulante.
  Future<void> choose(WidgetTester tester, String label, String value) async {
    await tester.tap(find.text(label));
    await tester.pumpAndSettle();
    await tester.tap(find.text(value).last);
    await tester.pumpAndSettle();
  }

  /// Appuie sur un bouton par son texte.
  Future<void> press(WidgetTester tester, String label) async {
    await tester.tap(find.text(label));
    await tester.pumpAndSettle();
  }

  /// Remplit les trois étapes jusqu'au résumé.
  Future<void> fillAll(WidgetTester tester, {bool site = true}) async {
    if (site) {
      await choose(
        tester,
        'Point de dispensation destinataire *',
        'Pharmacie centrale',
      );
    }
    await press(tester, 'Suivant');
    await choose(tester, 'Produit *', 'P001 · Paracétamol');
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Commandée'),
      '10',
    );
    await tester.enterText(find.widgetWithText(TextFormField, 'Livrée'), '10');
    await tester.pump();
    await press(tester, 'Suivant');
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Numéro de lot *'),
      'L-123',
    );
    await tester.tap(find.byKey(const ValueKey('receipt-expiry-0')));
    await tester.pumpAndSettle();
    await press(tester, 'OK');
    await press(tester, 'Suivant');
  }

  testWidgets('« Suivant » refusé : la raison est écrite dans la fenêtre', (
    tester,
  ) async {
    await openWizard(tester, (_) async => true);
    await press(tester, 'Suivant');
    expect(
      find.byKey(const ValueKey('receipt-blocked-message')),
      findsOneWidget,
    );
    expect(find.text('Choisissez le point de dispensation.'), findsOneWidget);
  });

  testWidgets('« Enregistrer la réception » envoie bien la réception', (
    tester,
  ) async {
    Map<String, dynamic>? sent;
    await openWizard(tester, (data) async {
      sent = data;
      return true;
    });
    await fillAll(tester);
    expect(find.text('Enregistrer la réception'), findsOneWidget);
    await press(tester, 'Enregistrer la réception');

    expect(sent, isNotNull);
    expect(sent!['site_id'], '1');
    final item = (sent!['items'] as List).single as Map<String, dynamic>;
    expect(item['product_id'], '3');
    expect(item['batch_number'], 'L-123');
    expect(item['quantity_accepted'], 10);
    // La date part au serveur en AAAA-MM-JJ.
    expect(item['expires_on'], matches(RegExp(r'^\d{4}-\d{2}-\d{2}$')));
    // La fenêtre s'est fermée.
    expect(find.text('Enregistrer la réception'), findsNothing);
  });

  testWidgets('sauter au résumé par l’onglet s’arrête sur l’étape incomplète', (
    tester,
  ) async {
    var called = false;
    await openWizard(tester, (_) async {
      called = true;
      return true;
    });
    await choose(
      tester,
      'Point de dispensation destinataire *',
      'Pharmacie centrale',
    );
    // On essaie d'aller directement au résumé par l'onglet « 4. Résumé ».
    await tester.ensureVisible(find.text('4. Résumé'));
    await tester.pumpAndSettle();
    await press(tester, '4. Résumé');

    expect(called, isFalse);
    expect(find.text('Enregistrer la réception'), findsNothing);
    expect(find.text('Produit 1 : choisissez le produit.'), findsOneWidget);
  });

  testWidgets('une erreur du serveur ne bloque pas les boutons', (
    tester,
  ) async {
    var calls = 0;
    await openWizard(tester, (_) async {
      calls++;
      if (calls == 1) {
        // « errors » n'est pas une liste : avant, cela plantait.
        throw DioException(
          requestOptions: RequestOptions(path: '/receipts'),
          response: Response(
            requestOptions: RequestOptions(path: '/receipts'),
            statusCode: 422,
            data: {
              'errors': {'reference': 'Cette référence existe déjà.'},
            },
          ),
        );
      }
      // Une panne qui n'est pas réseau : avant, le bouton tournait sans fin.
      throw StateError('panne');
    });
    await fillAll(tester);

    await press(tester, 'Enregistrer la réception');
    expect(find.text('Cette référence existe déjà.'), findsOneWidget);

    await press(tester, 'Enregistrer la réception');
    expect(calls, 2);
    expect(
      find.text('La réception n’a pas pu être enregistrée.'),
      findsOneWidget,
    );
    // « Précédent » marche de nouveau.
    await press(tester, 'Précédent');
    expect(find.text('Suivant'), findsOneWidget);
  });

  testWidgets('l’origine est demandée, puis part avec la réception', (
    tester,
  ) async {
    Map<String, dynamic>? sent;
    await openWizard(
      tester,
      (data) async {
        sent = data;
        return true;
      },
      origins: {
        '1': const OriginChoice(
          origins: [
            {'id': 'or1', 'label': 'ONG / NGOSSO'},
            {'id': 'or2', 'label': 'ONG / UNICEF'},
          ],
        ),
      },
    );
    await choose(
      tester,
      'Point de dispensation destinataire *',
      'Pharmacie centrale',
    );
    await press(tester, 'Suivant');
    // Écrit sous la case, et au-dessus des boutons.
    expect(
      find.text('Choisissez l’origine (ONG/Bailleur) de ces boîtes.'),
      findsWidgets,
    );
    await choose(tester, 'Origine (ONG/Bailleur) *', 'ONG / UNICEF');
    await fillAll(tester, site: false);
    expect(find.text('ONG / UNICEF'), findsOneWidget);
    await press(tester, 'Enregistrer la réception');
    expect(sent!['origin_id'], 'or2');
  });

  testWidgets('sans bailleur, la réception ne commence pas', (tester) async {
    const problem =
        'Le bailleur du projet manque : demandez à la Coordination de le renseigner.';
    await openWizard(
      tester,
      (_) async => true,
      origins: {'1': const OriginChoice(problem: problem)},
    );
    await choose(
      tester,
      'Point de dispensation destinataire *',
      'Pharmacie centrale',
    );
    await press(tester, 'Suivant');
    expect(find.text(problem), findsWidgets);
    expect(find.text('Produits reçus'), findsNothing);
  });
}
