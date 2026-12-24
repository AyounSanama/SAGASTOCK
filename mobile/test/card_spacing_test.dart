import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/theme/app_theme.dart';
import 'package:sagastock_mobile/src/features/stocks/presentation/quarantines.dart';

/// Lot V2 : deux cartes qui se suivent ne se touchent jamais.
void main() {
  testWidgets('deux quarantaines sont séparées', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light,
        home: Scaffold(
          body: ListView(
            children: const [
              QuarantineCard(hold: {'id': 'a', 'hold_type': 'quarantine'}),
              QuarantineCard(hold: {'id': 'b', 'hold_type': 'quarantine'}),
            ],
          ),
        ),
      ),
    );
    final cards = find.descendant(
      of: find.byType(Card),
      matching: find.byType(Material),
    );
    final first = tester.getRect(cards.first);
    final last = tester.getRect(cards.last);
    expect(last.top - first.bottom, greaterThanOrEqualTo(8));
  });
}
