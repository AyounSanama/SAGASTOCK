import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/features/organizations/presentation/project_medical_configuration.dart';
import 'package:sagastock_mobile/src/features/structures/presentation/facilities_page.dart';

/// Chaque niveau de soins a ses populations, et chaque population ses pathologies.
void main() {
  const adults = {'id': 'adultes', 'name': 'Adultes'};
  const children = {'id': 'enfants', 'name': 'Enfants < 5 ans'};
  const malaria = {'id': 'palu', 'name': 'Paludisme'};
  const levels = [
    {
      'id': 'primaire',
      'name': 'Soins de santé primaire',
      'target_population_ids': ['adultes', 'enfants'],
      'pathologies': [
        {
          'pathology_id': 'palu',
          'target_population_ids': ['enfants'],
        },
      ],
    },
    {
      'id': 'labo',
      'name': 'Programme Laboratoire',
      'target_population_ids': ['adultes'],
      'pathologies': <Map<String, dynamic>>[],
    },
  ];

  test('lire puis renvoyer les choix ne change rien', () {
    final payload = medicalLevelsPayload(readMedicalLevels({'levels': levels}));
    expect(payload, [
      {
        'care_level_id': 'primaire',
        'target_population_ids': ['adultes', 'enfants'],
        'pathologies': levels.first['pathologies'],
      },
      {
        'care_level_id': 'labo',
        'target_population_ids': ['adultes'],
        'pathologies': isEmpty,
      },
    ]);
  });

  test('décocher une population enlève ses pathologies', () {
    final choice = readMedicalLevels({'levels': levels})['primaire']!
      ..setPopulation('enfants', false);
    expect(
      medicalLevelsPayload({'primaire': choice}).single['pathologies'],
      isEmpty,
    );
  });

  test('une FOSA ne voit que les choix de ses niveaux', () {
    FacilityChoices choices(Set<String> ids, Set<String> populations) =>
        FacilityChoices.from(
          levels,
          levels: ids,
          selectedPopulations: populations,
        );
    expect(choices({'labo'}, {'adultes'}).populations, {'adultes'});
    expect(choices({'labo'}, {'adultes'}).pathologies, isEmpty);
    expect(choices({'primaire'}, {'adultes'}).pathologies, isEmpty);
    expect(choices({'primaire', 'labo'}, {'enfants'}).pathologies, {'palu'});
    expect(choices({}, {}).populations, isEmpty);
  });

  testWidgets('cocher un niveau ouvre ses populations puis ses pathologies', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(360, 700));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    MedicalLevelChoice? choice;
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: StatefulBuilder(
            builder: (context, setState) => SingleChildScrollView(
              child: MedicalLevelEditor(
                name: 'Soins de santé primaire',
                choice: choice,
                populations: const [adults, children],
                pathologies: const [malaria],
                onToggle: (checked) => setState(
                  () => choice = checked ? MedicalLevelChoice() : null,
                ),
                onChanged: () => setState(() {}),
              ),
            ),
          ),
        ),
      ),
    );
    expect(find.text('Adultes'), findsNothing);
    await tester.tap(find.text('Soins de santé primaire'));
    await tester.pumpAndSettle();
    expect(find.text('Paludisme'), findsNothing);
    await tester.tap(find.text('Adultes'));
    await tester.pumpAndSettle();
    expect(find.text('Paludisme'), findsOneWidget);
    // La case « Adultes » sous « Paludisme ».
    await tester.tap(find.text('Adultes').last);
    await tester.pumpAndSettle();
    expect(choice!.pathologies, {
      'palu': {'adultes'},
    });
    expect(tester.takeException(), isNull);
  });

  testWidgets('la lecture montre chaque niveau avec ses choix', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: SingleChildScrollView(
            child: MedicalConfigurationSection(
              configuration: {
                'is_configured': true,
                'levels': levels,
                'target_populations': [adults, children],
                'pathologies': [malaria],
              },
            ),
          ),
        ),
      ),
    );
    expect(find.text('Programme Laboratoire'), findsOneWidget);
    expect(find.text('Enfants < 5 ans : Paludisme'), findsOneWidget);
    expect(find.text('Adultes : aucune pathologie'), findsNWidgets(2));
  });
}
