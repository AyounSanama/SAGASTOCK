import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/localization/material.dart';
import 'package:sagastock_mobile/src/core/widgets/app_select_field.dart';

/// Une case « Motif » toute seule, posée où l'on veut sur l'écran.
Future<List<String?>> _open(
  WidgetTester tester,
  Alignment place, {
  Size screen = const Size(390, 800),
}) async {
  tester.view.physicalSize = screen;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final chosen = <String?>[];
  await tester.pumpWidget(
    MaterialApp(
      home: Scaffold(
        resizeToAvoidBottomInset: true,
        body: Align(
          alignment: place,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const TextField(),
              AppSelectField<String>(
                initialValue: 'a',
                items: const [
                  DropdownMenuItem(value: 'a', child: Text('Périmé')),
                  DropdownMenuItem(value: 'b', child: Text('Cassé')),
                ],
                onChanged: chosen.add,
              ),
            ],
          ),
        ),
      ),
    ),
  );
  return chosen;
}

Rect _menu(WidgetTester tester) {
  final first = tester.getRect(
    find.byType(PopupMenuItem<DropdownMenuItem<String>>).first,
  );
  final last = tester.getRect(
    find.byType(PopupMenuItem<DropdownMenuItem<String>>).last,
  );
  return first.expandToInclude(last);
}

/// Les petits menus : petits, à côté de la case, sur téléphone et sur tablette.
void main() {
  for (final screen in const [
    Size(320, 640),
    Size(390, 800),
    Size(1280, 800),
  ]) {
    testWidgets('petit menu sous la case, écran ${screen.width}', (
      tester,
    ) async {
      final chosen = await _open(tester, Alignment.topCenter, screen: screen);
      await tester.tap(find.text('Périmé'));
      await tester.pumpAndSettle();

      final field = tester.getRect(find.byType(AppSelectField<String>));
      expect(_menu(tester).width, lessThanOrEqualTo(300));
      expect(_menu(tester).top, greaterThanOrEqualTo(field.bottom));
      expect(find.byIcon(Icons.check_rounded), findsNWidgets(2));

      await tester.tap(find.text('Cassé'));
      await tester.pumpAndSettle();
      expect(chosen, ['b']);
    });
  }

  testWidgets('en bas de l’écran, le menu s’ouvre au-dessus', (tester) async {
    await _open(tester, Alignment.bottomCenter);
    await tester.tap(find.text('Périmé'));
    await tester.pumpAndSettle();
    final field = tester.getRect(find.byType(AppSelectField<String>));
    expect(_menu(tester).bottom, lessThanOrEqualTo(field.top));
  });

  testWidgets('clavier ouvert : le menu attend qu’il soit fermé', (
    tester,
  ) async {
    await _open(tester, Alignment.bottomCenter);
    await tester.showKeyboard(find.byType(TextField));
    tester.view.viewInsets = const FakeViewPadding(bottom: 300);
    await tester.pump();

    await tester.tap(find.text('Périmé'));
    await tester.pump(const Duration(milliseconds: 50));
    expect(find.text('Cassé'), findsNothing);

    tester.view.viewInsets = FakeViewPadding.zero;
    await tester.pump(const Duration(milliseconds: 50));
    await tester.pump(const Duration(milliseconds: 200));
    await tester.pumpAndSettle();
    // La case est redescendue, et le menu la suit.
    final field = tester.getRect(find.byType(AppSelectField<String>));
    expect(field.bottom, 800);
    expect(_menu(tester).bottom, closeTo(field.top, 16));
  });
}
