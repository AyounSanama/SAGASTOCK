import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/security/account_fields.dart';
import 'package:sagastock_mobile/src/core/security/form_fields.dart';
import 'package:sagastock_mobile/src/features/dispensations/presentation/clinical_supply_page.dart';

/// Lot F3 : le téléphone refuse les mêmes valeurs que le serveur.
void main() {
  test('une quantité est un nombre simple', () {
    for (final good in ['1', '1,5', '2.5', ' 12 ', '0,0001', '999999999']) {
      expect(FormFields.number(good), isNull, reason: good);
    }
    for (final bad in [
      '',
      '0',
      '-5',
      '1e5',
      'NaN',
      'Infinity',
      '0,00001',
      '1000000000',
      'abc', //
    ]) {
      expect(FormFields.number(bad), isNotNull, reason: bad);
    }
    expect(FormFields.number('0', zero: true), isNull);
    expect(FormFields.number('', optional: true), isNull);
    expect(FormFields.parse('1e300'), isNull);
    expect(FormFields.parse('2,5'), 2.5);
  });

  test('codes, références, motifs, adresses et positions', () {
    expect(FormFields.code('PAT-12_é'), isNull);
    expect(FormFields.code('a b'), isNotNull);
    expect(FormFields.label('LOT/26-1'), isNull);
    expect(FormFields.label('<b>L</b>'), isNotNull);
    expect(FormFields.label('si < 38°', tags: true), isNull);
    expect(FormFields.label('x' * 101), isNotNull);
    expect(FormFields.reason('Boîte tombée'), isNull);
    expect(FormFields.reason('.....'), isNotNull);
    expect(FormFields.reason('12345'), isNotNull);
    expect(FormFields.email(''), isNull);
    expect(FormFields.email('a@b'), isNotNull);
    expect(FormFields.email('a@b', initial: 'a@b'), isNull);
    expect(FormFields.coordinate('-3,86', 90), isNull);
    expect(FormFields.coordinate('999', 90), isNotNull);
    expect(AccountFields.name('CSI ${'x' * 90}', max: 180), isNull);
  });

  testWidgets('la fiche patient refuse les faux noms, puis envoie au propre', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(1200, 2600);
    addTearDown(tester.view.reset);
    Map<String, dynamic>? sent;
    await tester.pumpWidget(
      MaterialApp(
        home: Builder(
          builder: (context) => TextButton(
            onPressed: () async => sent = await Navigator.push(
              context,
              MaterialPageRoute(
                builder: (_) => const Scaffold(
                  body: PatientForm(
                    initial: {'sex': 'female', 'date_of_birth': '1990-01-01'},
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
    Finder box(String label) => find.widgetWithText(TextFormField, label);
    await tester.enterText(box('Nom'), '123');
    await tester.enterText(box('Prénom'), '<b>x</b>');
    await tester.enterText(box('Téléphone'), 'abc');
    await tester.tap(find.text('Enregistrer'));
    await tester.pumpAndSettle();
    expect(find.text('Écrivez un vrai nom, sans < ni >'), findsNWidgets(2));
    expect(find.textContaining('Numéro incorrect'), findsOne);
    expect(sent, isNull);

    await tester.enterText(box('Nom'), " N'Diaye ");
    await tester.enterText(box('Prénom'), 'Awa   Marie');
    await tester.enterText(box('Téléphone'), '699 11 22 33');
    await tester.tap(find.text('Enregistrer'));
    await tester.pumpAndSettle();
    expect(sent?['last_name'], "N'Diaye");
    expect(sent?['first_name'], 'Awa Marie');
    expect(sent?['phone'], '699 11 22 33');
    expect(sent!.containsKey('allergies'), isFalse);
  });
}
