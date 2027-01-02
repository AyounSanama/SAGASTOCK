import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/theme/app_theme.dart';
import 'package:sagastock_mobile/src/core/widgets/app_banner_bar.dart';
import 'package:sagastock_mobile/src/core/widgets/app_button.dart';
import 'package:sagastock_mobile/src/core/widgets/app_centered.dart';
import 'package:sagastock_mobile/src/core/widgets/dashboard_parts.dart';

/// Les largeurs et les grands textes : rien ne déborde, rien ne s'étire.
void main() {
  Future<void> show(
    WidgetTester tester,
    Widget page, {
    Size size = const Size(360, 740),
    double text = 1,
  }) async {
    tester.view.physicalSize = size;
    tester.view.devicePixelRatio = 1;
    tester.platformDispatcher.textScaleFactorTestValue = text;
    addTearDown(tester.view.reset);
    addTearDown(tester.platformDispatcher.clearAllTestValues);
    await tester.pumpWidget(MaterialApp(theme: AppTheme.light, home: page));
    await tester.pumpAndSettle();
  }

  testWidgets('sur tablette, une page centrée ne dépasse pas 720', (
    tester,
  ) async {
    const page = AppCentered(child: SizedBox.expand(key: Key('page')));
    await show(tester, page, size: const Size(1280, 800));
    expect(tester.getSize(find.byKey(const Key('page'))).width, 720);
    await show(tester, page);
    expect(tester.getSize(find.byKey(const Key('page'))).width, 360);
  });

  testWidgets('la bande bleue garde tout son texte en grands textes', (
    tester,
  ) async {
    await show(
      tester,
      DefaultTabController(
        length: 2,
        child: Scaffold(
          appBar: AppBannerBar(
            overline: 'Admin Projet',
            title: 'Projet Essai',
            subtitle: '2 produits · version 1',
            tabs: TabBar(
              isScrollable: true,
              tabs: const [
                Tab(text: 'Projet'),
                Tab(text: 'FOSA'),
              ],
            ),
          ),
        ),
      ),
      text: 2,
    );
    expect(tester.takeException(), isNull);
  });

  testWidgets('l’onglet choisi est blanc sur la bande bleue', (tester) async {
    await show(
      tester,
      DefaultTabController(
        length: 2,
        child: Scaffold(
          appBar: AppBannerBar(
            title: 'Projet Essai',
            tabs: TabBar(
              isScrollable: true,
              tabs: const [
                Tab(text: 'Projet'),
                Tab(text: 'FOSA'),
              ],
            ),
          ),
        ),
      ),
    );
    final text = tester.widget<RichText>(
      find.descendant(of: find.text('Projet'), matching: find.byType(RichText)),
    );
    expect(text.text.style?.color, Colors.white);
  });

  testWidgets('les cartes de chiffres tiennent en grands textes', (
    tester,
  ) async {
    for (final text in [1.0, 1.3, 2.0]) {
      await show(
        tester,
        Scaffold(
          body: ListView(
            children: const [
              DashboardKpiGrid(
                children: [
                  DashboardKpi(
                    label: 'Lots à risque de péremption',
                    value: '3',
                    note: 'Périment dans les 90 jours : 1',
                  ),
                ],
              ),
            ],
          ),
        ),
        size: const Size(320, 640),
        text: text,
      );
      expect(tester.takeException(), isNull, reason: 'texte x$text');
    }
  });

  testWidgets('un mot seul sur un bouton reste sur une ligne', (tester) async {
    await show(
      tester,
      Scaffold(
        body: SizedBox(width: 110, child: AppButton.save(onPressed: () {})),
      ),
      text: 1.3,
    );
    final line = tester.renderObject<RenderBox>(find.text('Enregistrer'));
    expect(line.size.height, lessThan(30));
    expect(tester.takeException(), isNull);
  });
}
