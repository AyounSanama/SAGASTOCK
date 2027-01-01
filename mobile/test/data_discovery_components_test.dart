// Vérifie la recherche, les filtres et les tableaux.
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/widgets/app_data_table.dart';
import 'package:sagastock_mobile/src/core/widgets/app_empty_state.dart';
import 'package:sagastock_mobile/src/core/widgets/app_filter_bar.dart';
import 'package:sagastock_mobile/src/core/widgets/app_pagination.dart';
import 'package:sagastock_mobile/src/core/widgets/app_search_field.dart';

void main() {
  testWidgets(
    'la recherche, les filtres et le tableau partagent le système global',
    (tester) async {
      await tester.pumpWidget(
        const MaterialApp(
          home: Scaffold(
            body: SingleChildScrollView(
              child: Column(
                children: [
                  AppFilterBar(
                    children: [SizedBox(width: 280, child: AppSearchField())],
                  ),
                  AppDataTable(
                    columns: [DataColumn(label: Text('Nom'))],
                    rows: [
                      DataRow(cells: [DataCell(Text('PharmaCare'))]),
                    ],
                  ),
                ],
              ),
            ),
          ),
        ),
      );

      expect(find.text('Rechercher...'), findsOneWidget);
      expect(find.text('PharmaCare'), findsOneWidget);
    },
  );

  testWidgets('pagination et état vide restent accessibles', (tester) async {
    var selected = 2;
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: Column(
            children: [
              const AppEmptyState(
                title: 'Aucun résultat',
                description: 'Modifiez votre recherche.',
              ),
              AppPagination(
                currentPage: 1,
                totalPages: 2,
                onPageChanged: (value) => selected = value,
              ),
            ],
          ),
        ),
      ),
    );

    expect(find.text('Aucun résultat'), findsOneWidget);
    expect(find.byTooltip('Page précédente'), findsOneWidget);
    await tester.tap(find.byTooltip('Page suivante'));
    expect(selected, 2);
  });

  testWidgets('une longue liste se lit page par page', (tester) async {
    Future<void> show(int count, {String name = 'liste'}) => tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: ListView(
            children: [
              AppPagedList(
                name: name,
                items: [for (var i = 1; i <= count; i++) i],
                builder: (item) => Text('Ligne $item'),
              ),
            ],
          ),
        ),
      ),
    );

    // Jusqu'à 25 lignes, tout se voit, sans boutons.
    await show(25);
    expect(find.text('Ligne 25'), findsOneWidget);
    expect(find.byType(AppPagination), findsNothing);

    await show(45);
    expect(find.text('Ligne 20'), findsOneWidget);
    expect(find.text('Ligne 21'), findsNothing);
    await tester.ensureVisible(find.byTooltip('Page suivante'));
    await tester.tap(find.byTooltip('Page suivante'));
    await tester.pumpAndSettle();
    expect(find.text('Ligne 1'), findsNothing);
    expect(find.text('Ligne 21'), findsOneWidget);

    // La liste se recharge : on reste à la même page.
    await show(44);
    expect(find.text('Ligne 21'), findsOneWidget);

    // Une autre recherche repart à la première page.
    await show(45, name: 'autre');
    expect(find.text('Ligne 1'), findsOneWidget);

    // Il reste moins de lignes : on ne tombe jamais sur une page vide.
    await tester.ensureVisible(find.byTooltip('Page suivante'));
    await tester.tap(find.byTooltip('Page suivante'));
    await tester.pumpAndSettle();
    await show(3, name: 'autre');
    expect(find.text('Ligne 3'), findsOneWidget);
  });
}
