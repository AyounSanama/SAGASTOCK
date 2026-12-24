import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/features/stocks/presentation/stocks_page.dart';

/// Choix du porteur (22/12/2026) : une espace tous les trois chiffres,
/// « 12 500 », pareil que sur le site. L'espace est insécable (\u00A0).
void main() {
  test('les milliers prennent une espace insécable', () {
    expect(frenchQuantity(12500), '12\u00A0500');
    expect(frenchQuantity(1234567.5), '1\u00A0234\u00A0567,5');
    expect(frenchQuantity(-2500), '-2\u00A0500');
    expect(frenchQuantity(999), '999');
    expect(frenchQuantity(-0.0), '0');
  });

  test('un nombre lu dans une réponse', () {
    expect(frenchNumberText('12500.0000'), '12\u00A0500');
    expect(frenchNumberText(42), '42');
    expect(frenchNumberText('—'), '—');
  });
}
