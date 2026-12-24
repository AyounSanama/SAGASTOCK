import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/widgets/app_form_sheet.dart';

/// Une fenêtre remplie ne se ferme plus sans demander (réception, patient,
/// ordonnance, inventaire, mouvement, commande) ; vide, elle se ferme tout de suite.
void main() {
  Future<void> openSheet(WidgetTester tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: Builder(
          builder: (context) => TextButton(
            onPressed: () => showAppFormSheet<void>(
              context: context,
              title: 'Nouvelle réception',
              // Comme les vrais formulaires : le contexte est à l'intérieur de la fenêtre.
              builder: (_) => Builder(
                builder: (inner) => Form(
                  onChanged: AppChangesScope.onChanged(inner),
                  child: TextFormField(key: const ValueKey('lot')),
                ),
              ),
            ),
            child: const Text('Ouvrir'),
          ),
        ),
      ),
    );
    await tester.tap(find.text('Ouvrir'));
    await tester.pumpAndSettle();
  }

  testWidgets('vide : la croix ferme tout de suite', (tester) async {
    await openSheet(tester);
    await tester.tap(find.byTooltip('Fermer'));
    await tester.pumpAndSettle();
    expect(find.text('Nouvelle réception'), findsNothing);
  });

  testWidgets('remplie : la croix demande avant de tout perdre', (
    tester,
  ) async {
    await openSheet(tester);
    await tester.enterText(find.byKey(const ValueKey('lot')), 'LOT-1');
    await tester.tap(find.byTooltip('Fermer'));
    await tester.pumpAndSettle();
    expect(find.text('Abandonner les modifications ?'), findsOneWidget);
    expect(find.text('Nouvelle réception'), findsOneWidget);
  });
}
