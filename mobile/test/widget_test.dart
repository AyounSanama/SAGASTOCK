import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/widgets/app_password_field.dart';
import 'package:sagastock_mobile/src/features/auth/presentation/login_page.dart';

void main() {
  testWidgets('la page de connexion affiche les champs essentiels', (
    tester,
  ) async {
    await tester.pumpWidget(const MaterialApp(home: LoginPage()));
    expect(find.text('PharmaCare'), findsOneWidget);
    expect(find.text('Adresse e-mail ou identifiant'), findsOneWidget);
    expect(find.text('Mot de passe'), findsOneWidget);
    expect(find.text('Se connecter'), findsOneWidget);
  });

  // Décision du porteur (22/12/2026) : à la connexion, le mot de passe commence
  // caché, et l'œil permet de voir ce qu'on écrit.
  testWidgets('la connexion cache le mot de passe, l’œil le montre', (
    tester,
  ) async {
    // On ouvre la page de connexion.
    await tester.pumpWidget(const MaterialApp(home: LoginPage()));
    // On cherche la case du mot de passe.
    final field = find.widgetWithText(TextFormField, 'Mot de passe');
    // On écrit un faux mot de passe dedans.
    await tester.enterText(field, 'Secret-123!');
    // On attend que l'écran se redessine.
    await tester.pump();
    // On regarde la case de près.
    final input = tester.widget<EditableText>(
      find.descendant(of: field, matching: find.byType(EditableText)),
    );
    // Les lettres doivent être cachées.
    expect(input.obscureText, isTrue);
    // L'œil les montre, puis les cache de nouveau.
    await tester.tap(find.byTooltip('Afficher le mot de passe'));
    await tester.pump();
    expect(
      tester
          .widget<EditableText>(
            find.descendant(of: field, matching: find.byType(EditableText)),
          )
          .obscureText,
      isFalse,
    );
    await tester.tap(find.byTooltip('Masquer le mot de passe'));
    await tester.pump();
    expect(
      tester
          .widget<EditableText>(
            find.descendant(of: field, matching: find.byType(EditableText)),
          )
          .obscureText,
      isTrue,
    );
  });

  // Les autres pages (changer son mot de passe) gardent le bouton « œil ».
  testWidgets('le bouton « œil » marche encore sur les autres pages', (
    tester,
  ) async {
    // On affiche une case de mot de passe normale.
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(body: AppPasswordField(label: 'Nouveau mot de passe')),
      ),
    );
    // On appuie sur l'œil.
    await tester.tap(find.byTooltip('Afficher le mot de passe'));
    // On attend que l'écran se redessine.
    await tester.pump();
    // Le bouton propose maintenant de cacher à nouveau.
    expect(find.byTooltip('Masquer le mot de passe'), findsOneWidget);
  });

  for (final viewport in <({String name, Size size})>[
    (name: 'téléphone Android', size: Size(360, 800)),
    (name: 'tablette', size: Size(800, 1280)),
  ]) {
    testWidgets(
      'le Login ${viewport.name} masque le message offline sans espace résiduel',
      (tester) async {
        await tester.binding.setSurfaceSize(viewport.size);
        addTearDown(() => tester.binding.setSurfaceSize(null));

        await tester.pumpWidget(const MaterialApp(home: LoginPage()));
        await tester.pumpAndSettle();

        expect(
          find.text(
            'Mode hors connexion disponible après une première connexion réussie',
          ),
          findsNothing,
        );
        expect(find.text('Adresse e-mail ou identifiant'), findsOneWidget);
        expect(find.text('Mot de passe'), findsOneWidget);
        expect(find.text('Mot de passe oublié ?'), findsOneWidget);
        expect(find.text('Se connecter'), findsOneWidget);
        expect(tester.takeException(), isNull);
      },
    );
  }
}
