import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/features/organizations/presentation/project_funding.dart';

/// Lot E2 : le code et les cases du formulaire projet marchent ensemble.
void main() {
  const items = [
    {'id': '1', 'code': 'A', 'name': 'Un'},
    {'id': '2', 'code': 'B', 'name': 'Deux'},
  ];

  /// Un lien neuf, avec ce qui est déjà choisi.
  FundingLink link({
    bool single = true,
    String code = '',
    Set<String>? selected,
  }) => FundingLink(
    choices: items,
    selected: {...?selected},
    code: TextEditingController(text: code),
    single: single,
  );

  test('bailleur : le code coche la case, la case choisit le code', () {
    final donor = link();
    donor.chooseCode('A');
    expect(donor.selected, {'1'});
    donor.chooseCode('B');
    expect(donor.selected, {'2'});
    donor.tick(items.first, true);
    expect(donor.selected, {'1'});
    expect(donor.code.text, 'A');
    donor.chooseCode('');
    expect(donor.selected, isEmpty);
  });

  test('programmes : plusieurs cases, un seul code', () {
    final program = link(single: false);
    program.tick(items.first, true);
    program.tick(items.last, true);
    expect(program.selected, {'1', '2'});
    expect(program.code.text, 'A');
    // On retire celui du code : le code passe à celui qui reste.
    program.tick(items.first, false);
    expect(program.code.text, 'B');
    program.tick(items.last, false);
    expect(program.code.text, '');
  });

  test('une ancienne valeur ne décoche rien', () {
    final donor = link(code: 'CH4', selected: {'1'});
    donor.chooseCode('CH4');
    expect(donor.selected, {'1'});
    donor.tick(items.last, true);
    expect(donor.code.text, 'B');
  });

  testWidgets('à l’écran : la liste et les cases se suivent', (tester) async {
    final donor = link(code: 'CH4');
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: StatefulBuilder(
            builder: (_, setState) => Column(
              children: [
                FundingCodeField(
                  label: 'Code bailleur',
                  link: donor,
                  onChanged: () => setState(() {}),
                ),
                FundingChoices(link: donor, onChanged: () => setState(() {})),
              ],
            ),
          ),
        ),
      ),
    );
    expect(find.text('CH4 (ancienne valeur)'), findsOne);
    await tester.tap(find.byType(CheckboxListTile).last);
    await tester.pumpAndSettle();
    expect(find.text('B · Deux'), findsOne);
    await tester.tap(find.text('B · Deux'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('A · Un').last);
    await tester.pumpAndSettle();
    expect(donor.selected, {'1'});
    expect(
      tester
          .widget<CheckboxListTile>(find.byType(CheckboxListTile).first)
          .value,
      isTrue,
    );
  });
}
