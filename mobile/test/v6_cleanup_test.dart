import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/widgets/dashboard_parts.dart';
import 'package:sagastock_mobile/src/features/auth/presentation/profile_page.dart';
import 'package:sagastock_mobile/src/features/catalog/presentation/catalog_page.dart';
import 'package:sagastock_mobile/src/features/catalog/presentation/standard_list_entry_page.dart';
import 'package:sagastock_mobile/src/core/widgets/app_badge.dart';
import 'package:sagastock_mobile/src/features/structures/presentation/facilities_page.dart';
import 'package:sagastock_mobile/src/features/dispensations/presentation/clinical_supply_page.dart';

/// Lot V6 : l'épuration du téléphone.
void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  for (final role in ['project_admin', 'site_admin', 'site_user']) {
    testWidgets('$role : la liste du projet, pas le catalogue', (tester) async {
      await tester.pumpWidget(
        MaterialApp(
          home: StandardListEntryPage(loadUser: () async => {'role': role}),
        ),
      );
      await tester.pump();
      await tester.pump();
      expect(find.byType(ProjectStandardListPage), findsOneWidget);
      expect(find.byType(CatalogPage), findsNothing);
    });
  }

  test('une FOSA jamais synchronisée ne le dit pas deux fois', () {
    expect(dashboardContact(null, null), '');
    expect(dashboardContact('Niveau 1', null), 'Niveau 1');
    expect(dashboardContact(null, 0), 'aujourd’hui');
    expect(dashboardContact('Niveau 1', 1), 'Niveau 1 · il y a 1 j');
  });

  test('chaque état d’une remise a son nom et sa couleur', () {
    expect(dispensationState('validated').$1, 'Délivrée');
    expect(dispensationState('partial').$1, 'Partielle');
    expect(dispensationState('stockout').$1, 'Rupture');
    expect(dispensationState('returned').$1, 'Retournée');
    expect(
      dispensationState('validated').$2,
      isNot(dispensationState('stockout').$2),
    );
  });

  test('les rôles de la FOSA ont un nom simple', () {
    expect(roleDisplayName('site_admin'), 'Admin FOSA');
    expect(roleDisplayName('site_user'), 'Agent FOSA');
  });

  testWidgets('les compteurs d’une FOSA s’affichent, sans les zéros', (
    tester,
  ) async {
    Future<void> show(Map<String, dynamic> facility) => tester.pumpWidget(
      MaterialApp(
        home: Scaffold(body: FacilityCounts(facility: facility)),
      ),
    );
    await show({
      'sites': [1],
      'pharmacies': <Object>[],
    });
    // Un mauvais assemblage montrait un grand bloc gris à la place.
    expect(tester.takeException(), isNull);
    expect(find.text('1 site'), findsOneWidget);
    expect(find.textContaining('pharmacie'), findsNothing);
    expect(tester.getSize(find.byType(FacilityCounts)).height, lessThan(60));

    await show({
      'sites': [1, 2],
      'pharmacies': [1],
      'departments': [1, 2, 3],
    });
    expect(tester.takeException(), isNull);
    expect(find.text('2 sites'), findsOneWidget);
    expect(find.text('1 pharmacie'), findsOneWidget);
    expect(find.text('3 services'), findsOneWidget);
  });

  testWidgets('une étiquette est lue une seule fois', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(body: AppBadge(label: 'À jour')),
      ),
    );
    expect(find.bySemanticsLabel('À jour'), findsOneWidget);
  });
}
