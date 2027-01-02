// Vérifie l'assistant de création d'une FOSA (Admin Projet, règles « V1 »).
import 'package:drift/native.dart';
import 'package:sagastock_mobile/src/core/widgets/app_select_field.dart';
import 'package:sagastock_mobile/src/core/localization/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/features/structures/data/structure_service.dart';
import 'package:sagastock_mobile/src/features/structures/presentation/facilities_page.dart';

/// Des choix factices, comme ceux envoyés par /facilities/options.
const _options = <String, dynamic>{
  'care_levels': [
    {'id': 'lvl-1', 'name': 'Soins primaires'},
  ],
  'facility_categories': [
    {'id': 'cat-1', 'name': 'Hôpital de district'},
  ],
  'target_populations': [
    {'id': 'pop-1', 'name': 'Enfants de moins de 5 ans'},
  ],
  'pathologies': [
    {'id': 'pat-1', 'name': 'Paludisme'},
  ],
  'levels': [
    {
      'id': 'lvl-1',
      'target_population_ids': ['pop-1'],
      'pathologies': [
        {
          'pathology_id': 'pat-1',
          'target_population_ids': ['pop-1'],
        },
      ],
    },
  ],
  'supply_defaults': {
    'order_period_months': 3,
    'delivery_lead_time_months': 1,
    'safety_stock_months': 1,
  },
};

/// Affiche un bouton qui ouvre le formulaire V1.
Future<void> _openForm(WidgetTester tester) async {
  tester.view.physicalSize = const Size(1080, 2400);
  tester.view.devicePixelRatio = 2.5;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final database = AppDatabase.forTesting(NativeDatabase.memory());
  addTearDown(database.close);
  final service = StructureService(client: ApiClient(), database: database);
  await tester.pumpWidget(
    MaterialApp(
      home: Builder(
        builder: (context) => Scaffold(
          body: TextButton(
            onPressed: () => showFacilityFormSheetForTesting(
              context: context,
              organizationId: 'org-1',
              service: service,
              projects: const [
                {'id': 'prj-1', 'name': 'Projet Paludisme'},
              ],
              v1Options: _options,
              scopedProjectId: 'prj-1',
            ),
            child: const Text('Ouvrir'),
          ),
        ),
      ),
    ),
  );
  await tester.tap(find.text('Ouvrir'));
  await tester.pumpAndSettle();
}

/// Appuie sur « Suivant ».
Future<void> _next(WidgetTester tester) async {
  await tester.tap(find.text('Suivant'));
  await tester.pumpAndSettle();
}

final _blocked = find.byKey(const ValueKey('facility-blocked-message'));

void main() {
  testWidgets('« Suivant » explique ce qui manque, puis le Résumé montre les '
      'vrais choix', (tester) async {
    await _openForm(tester);

    // Étape 1 vide : le message s'affiche dans la fenêtre.
    await _next(tester);
    expect(_blocked, findsOneWidget);
    expect(
      find.text('Remplissez le code et le nom de la FOSA.'),
      findsOneWidget,
    );

    // Le message disparaît dès que l'étape est bien remplie.
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Code établissement *'),
      'FOSA_001',
    );
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Nom officiel *'),
      'CS Nkoldongo',
    );
    await tester.pump();
    expect(_blocked, findsNothing);

    // Étape 2 sans choix : le message dit ce qui manque.
    await _next(tester);
    expect(find.text('Niveaux de soins *'), findsOneWidget);
    await _next(tester);
    expect(_blocked, findsOneWidget);
    expect(
      tester.widget<Text>(_blocked).data,
      'Il manque : un niveau de soins, une catégorie, une population cible, '
      'une pathologie.',
    );

    // Chaque choix met le message à jour, puis il disparaît.
    await tester.tap(find.widgetWithText(FilterChip, 'Soins primaires'));
    await tester.pumpAndSettle();
    expect(
      tester.widget<Text>(_blocked).data,
      'Il manque : une catégorie, une population cible, une pathologie.',
    );
    await tester.tap(
      find.byWidgetPredicate((w) => w is AppSelectField<String>),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Hôpital de district').last);
    await tester.pumpAndSettle();
    await tester.tap(
      find.widgetWithText(FilterChip, 'Enfants de moins de 5 ans'),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilterChip, 'Paludisme'));
    await tester.pumpAndSettle();
    expect(_blocked, findsNothing);

    // « Précédent » porte une flèche retour, pas la croix d'Annuler.
    expect(
      find.descendant(
        of: find.byType(Dialog),
        matching: find.byIcon(Icons.arrow_back_rounded),
      ),
      findsOneWidget,
    );

    // Localisation, puis Résumé avec les vrais noms.
    await _next(tester);
    await _next(tester);
    expect(find.text('Créer'), findsOneWidget);
    expect(find.text('Soins primaires'), findsOneWidget);
    expect(find.text('Hôpital de district'), findsOneWidget);
    expect(find.text('Enfants de moins de 5 ans'), findsOneWidget);
    expect(find.text('Paludisme'), findsOneWidget);
    expect(find.text('Centre de santé'), findsNothing);
  });

  testWidgets('un choix V1 seul suffit pour demander avant d’abandonner', (
    tester,
  ) async {
    await _openForm(tester);
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Code établissement *'),
      'FOSA_002',
    );
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Nom officiel *'),
      'CS Mvog-Ada',
    );
    await _next(tester);
    // On efface le texte : seul le niveau de soins coché reste modifié.
    await tester.tap(find.widgetWithText(FilterChip, 'Soins primaires'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Précédent'));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Code établissement *'),
      '',
    );
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Nom officiel *'),
      '',
    );
    await tester.pump();

    await tester.tap(find.byTooltip('Fermer'));
    await tester.pumpAndSettle();
    expect(find.text('Abandonner les modifications ?'), findsOneWidget);
    await tester.tap(find.text('Abandonner'));
    await tester.pumpAndSettle();
    expect(find.text('Nouvelle formation sanitaire'), findsNothing);
  });
}
