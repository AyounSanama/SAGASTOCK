// Vérifie l'assistant « Nouvelle réception », sans serveur :
// un faux envoi remplace le vrai service.
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/theme/app_theme.dart';
import 'package:sagastock_mobile/src/core/widgets/app_form_sheet.dart';
import 'package:sagastock_mobile/src/features/receipts/presentation/receipts_page.dart';

void main() {
  /// Ouvre l'assistant dans sa fenêtre, comme dans l'application.
  Future<void> openWizard(WidgetTester tester, ReceiptSubmit onSubmit) async {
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
  Future<void> fillAll(WidgetTester tester) async {
    await choose(
      tester,
      'Point de dispensation destinataire *',
      'Pharmacie centrale',
    );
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
}
