// Vérifie l'âge et le sexe obligatoires, la date d'une ordonnance passée, et
// les anciennes fiches à compléter.
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/widgets/app_date_field.dart';
import 'package:sagastock_mobile/src/features/dispensations/data/patient_identity.dart';
import 'package:sagastock_mobile/src/features/dispensations/presentation/clinical_supply_page.dart';

/// Ouvre un formulaire et rend ce qu'il a envoyé.
Future<Map<String, dynamic>? Function()> _open(
  WidgetTester tester,
  Widget form,
) async {
  tester.view.physicalSize = const Size(1200, 2600);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  Map<String, dynamic>? sent;
  await tester.pumpWidget(
    MaterialApp(
      home: Builder(
        builder: (context) => TextButton(
          onPressed: () async => sent = await Navigator.push(
            context,
            MaterialPageRoute(builder: (_) => Scaffold(body: form)),
          ),
          child: const Text('Ouvrir'),
        ),
      ),
    ),
  );
  await tester.tap(find.text('Ouvrir'));
  await tester.pumpAndSettle();
  return () => sent;
}

/// Choisit une réponse dans une liste.
Future<void> _choose(WidgetTester tester, String list, String answer) async {
  await tester.tap(find.text(list).first);
  await tester.pumpAndSettle();
  await tester.tap(find.text(answer).last);
  await tester.pumpAndSettle();
}

Future<void> _save(WidgetTester tester) async {
  await tester.ensureVisible(find.text('Enregistrer'));
  await tester.tap(find.text('Enregistrer'));
  await tester.pumpAndSettle();
}

void main() {
  final now = DateTime(2026, 12, 26);

  test('un âge devient une date, et la date redonne le même âge', () {
    String date(int age, bool months, [DateTime? day]) =>
        PatientIdentity.dateFromAge(age, months: months, now: day ?? now);
    expect(date(32, false), '1994-12-26');
    expect(date(8, true), '2026-04-26');
    expect(date(14, true), '2025-10-26');
    // Le 29 février et le 31 n'existent pas partout.
    expect(date(1, false, DateTime(2028, 2, 29)), '2027-02-28');
    expect(date(1, true, DateTime(2027, 3, 31)), '2027-02-28');
    String text(String birth, [DateTime? day]) =>
        PatientIdentity.ageText(birth, now: day ?? now);
    expect(text('1994-12-26'), '32 ans');
    expect(text('1994-12-27'), '31 ans');
    expect(text('2026-04-26T00:00:00.000000Z'), '8 mois');
    expect(text('2027-02-28', DateTime(2027, 3, 31)), '1 mois');
    for (var age = 0; age < 60; age++) {
      for (final day in [now, DateTime(2027, 3, 31), DateTime(2027, 2, 28)]) {
        expect(text(date(age, true, day), day), '$age mois');
      }
    }
  });

  test('une ordonnance est vieille après 3 mois, pas avant', () {
    bool old(String day) => PatientIdentity.isOldPrescription(day, now: now);
    expect(old('2026-12-26'), isFalse);
    expect(old('2026-09-26'), isFalse);
    expect(old('2026-09-25'), isTrue);
  });

  testWidgets('le sexe et l’âge sont obligatoires', (tester) async {
    final sent = await _open(tester, const PatientForm());
    await tester.enterText(find.widgetWithText(TextFormField, 'Nom'), 'Essai');
    await tester.enterText(find.widgetWithText(TextFormField, 'Prénom'), 'Awa');
    await _save(tester);
    expect(find.text('Sélection obligatoire.'), findsOneWidget);
    expect(find.text('Date obligatoire.'), findsOneWidget);
    expect(find.text('Autre'), findsNothing);
    expect(sent(), isNull);

    await _choose(tester, 'Sexe', 'Féminin');
    await _choose(
      tester,
      'La date de naissance',
      'L’âge en mois (moins de 5 ans)',
    );
    final age = find.byKey(const ValueKey('patient-age'));
    for (final (wrong, message) in [
      ('', 'Écrivez l’âge en chiffres.'),
      ('deux', 'Écrivez l’âge en chiffres.'),
      ('72', 'À partir de 5 ans, choisissez les années.'),
    ]) {
      await tester.enterText(age, wrong);
      await _save(tester);
      expect(find.text(message), findsOneWidget);
      expect(sent(), isNull);
    }
    await tester.enterText(age, '8');
    await _save(tester);
    expect(sent()?['sex'], 'female');
    expect(sent()?['date_of_birth_estimated'], isTrue);
    expect(
      sent()?['date_of_birth'],
      PatientIdentity.dateFromAge(8, months: true),
    );
  });

  testWidgets('après un refus du serveur, l’âge écrit revient', (tester) async {
    await _open(
      tester,
      const PatientForm(
        initial: {
          'sex': 'male',
          'age': 40,
          'age_unit': 'years',
          'date_of_birth': '1986-12-26',
        },
        serverError: 'Ce code patient est déjà utilisé.',
      ),
    );
    expect(find.text('Masculin'), findsOneWidget);
    expect(find.text('40'), findsOneWidget);
  });

  testWidgets('compléter une ancienne fiche', (tester) async {
    const patient = {'id': 'p1', 'sex': 'unknown', 'date_of_birth': null};
    expect(PatientIdentity.isIncomplete(patient), isTrue);
    final sent = await _open(
      tester,
      const CompletePatientForm(patient: patient),
    );
    await _choose(tester, 'Sexe', 'Masculin');
    await _choose(tester, 'La date de naissance', 'L’âge en années');
    await tester.enterText(find.byKey(const ValueKey('patient-age')), '40');
    await _save(tester);
    expect(sent()?['sex'], 'male');
    expect(PatientIdentity.isIncomplete({...patient, ...sent()!}), isFalse);
  });

  testWidgets('la date de l’ordonnance se choisit, avec un avertissement', (
    tester,
  ) async {
    const options = <String, List<Map<String, dynamic>>>{
      'patients': [],
      'sites': [],
      'products': [],
    };
    await _open(tester, const PrescriptionForm(options: options));
    expect(find.text('Date de l’ordonnance'), findsOneWidget);
    expect(find.text(frenchDateText(DateTime.now())), findsOneWidget);
    expect(find.byKey(const ValueKey('old-prescription')), findsNothing);

    // On repart d'un écran vide.
    await tester.pumpWidget(const SizedBox());

    await _open(
      tester,
      const PrescriptionForm(
        key: ValueKey('vieille'),
        options: options,
        initial: {'prescribed_on': '2025-01-15'},
      ),
    );
    expect(find.text('15/01/2025'), findsOneWidget);
    expect(find.byKey(const ValueKey('old-prescription')), findsOneWidget);
  });
}
