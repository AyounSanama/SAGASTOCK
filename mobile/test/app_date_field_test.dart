import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/widgets/app_date_field.dart';

/// Vérifie la case « date » commune : affichage à la française, date
/// obligatoire refusée si vide, et choix au calendrier.
void main() {
  test('frenchDateText écrit JJ/MM/AAAA et « — » si vide', () {
    expect(frenchDateText('1996-01-15'), '15/01/1996');
    expect(frenchDateText(DateTime(2026, 12, 22)), '22/12/2026');
    expect(frenchDateText(null), '—');
    expect(frenchDateText('pas une date'), '—');
    expect(isoDateText(DateTime(2026, 3, 5)), '2026-03-05');
  });

  testWidgets('date obligatoire vide → message, puis choix au calendrier', (
    tester,
  ) async {
    final key = GlobalKey<FormState>();
    String? saved;
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: Form(
            key: key,
            child: AppDateField(
              label: 'Date du comptage',
              value: '',
              required: true,
              firstDate: DateTime(2026),
              lastDate: DateTime(2026, 12, 31),
              initialPickerDate: DateTime(2026, 12, 1),
              onChanged: (v) => saved = v,
            ),
          ),
        ),
      ),
    );
    expect(key.currentState!.validate(), isFalse);
    await tester.pump();
    expect(find.text('Date obligatoire.'), findsOne);

    await tester.tap(find.text('Date du comptage'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('15'));
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();
    expect(saved, '2026-12-15');
    expect(find.text('15/12/2026'), findsOne);
    expect(key.currentState!.validate(), isTrue);
  });
}
