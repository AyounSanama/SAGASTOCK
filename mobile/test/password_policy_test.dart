// Vérifie la règle du mot de passe.
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/security/password_policy.dart';

void main() {
  test('la politique commune refuse 7 et accepte 8 caractères sécurisés', () {
    expect(PasswordPolicy.validate('Aa1!aaa'), isNotNull);
    expect(PasswordPolicy.validate('Aa1!aaaa'), isNull);
  });
}
