// Un message envoyé depuis une fenêtre se voit devant elle, au-dessus des boutons.
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/widgets/app_form_sheet.dart';
import 'package:sagastock_mobile/src/core/widgets/refusal_message.dart';

void main() {
  testWidgets('un refus reste assez longtemps pour être lu, puis se ferme', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: Builder(
            builder: (page) => TextButton(
              onPressed: () => showRefusal(page, 'Stock bloqué'),
              child: const Text('Valider'),
            ),
          ),
        ),
      ),
    );
    await tester.tap(find.text('Valider'));
    await tester.pumpAndSettle();
    await tester.pump(const Duration(seconds: 10));
    expect(find.text('Stock bloqué'), findsOneWidget);
    await tester.tap(find.byIcon(Icons.close));
    await tester.pumpAndSettle();
    expect(find.text('Stock bloqué'), findsNothing);
  });

  testWidgets('le refus du serveur se voit et la fenêtre reste utilisable', (
    tester,
  ) async {
    var taps = 0;
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: Builder(
            builder: (page) => TextButton(
              onPressed: () => showAppFormSheet<void>(
                context: page,
                title: 'Créer',
                builder: (sheet) => TextButton(
                  onPressed: () {
                    taps++;
                    ScaffoldMessenger.of(sheet).showSnackBar(
                      const SnackBar(content: Text('E-mail déjà pris')),
                    );
                  },
                  child: const Text('Enregistrer'),
                ),
              ),
              child: const Text('Ouvrir'),
            ),
          ),
        ),
      ),
    );
    await tester.tap(find.text('Ouvrir'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Enregistrer'));
    await tester.pump(const Duration(milliseconds: 600));

    // Le message est dans la même couche que la fenêtre, donc devant elle.
    final message = tester.element(find.text('E-mail déjà pris'));
    expect(
      ModalRoute.of(message),
      ModalRoute.of(tester.element(find.text('Enregistrer'))),
    );
    // Les touches traversent la couche des messages.
    await tester.tap(find.text('Enregistrer'));
    expect(taps, 2);
    // Toucher à côté ferme toujours la fenêtre.
    await tester.tapAt(const Offset(5, 5));
    await tester.pumpAndSettle();
    expect(find.text('Enregistrer'), findsNothing);
  });
}
