import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/theme/app_theme.dart';
import 'package:sagastock_mobile/src/core/widgets/app_banner_bar.dart';

/// Vérifie qu'on voit la flèche « Retour » dans le bandeau bleu, et qu'elle marche.
void main() {
  testWidgets('la flèche Retour est blanche, jamais sur un fond clair', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light,
        home: Builder(
          builder: (context) => TextButton(
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute<void>(
                builder: (_) => const Scaffold(
                  appBar: AppBannerBar(
                    title: 'Synchronisation',
                    subtitle: 'Ce qui attend d’être envoyé au serveur',
                  ),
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

    final arrow = find.byType(BackButton);
    final background = tester
        .widget<Material>(
          find.descendant(of: arrow, matching: find.byType(Material)).first,
        )
        .color!;
    final icon = IconTheme.of(
      tester.element(find.descendant(of: arrow, matching: find.byType(Icon))),
    ).color;
    expect(icon, Colors.white);
    expect(background.a, lessThan(.3));

    await tester.tap(arrow);
    await tester.pumpAndSettle();
    expect(find.text('Ouvrir'), findsOneWidget);
  });
}
