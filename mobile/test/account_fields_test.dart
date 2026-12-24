// Lot F2 : les mêmes règles que le serveur, même sans internet.
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/security/account_fields.dart';
import 'package:sagastock_mobile/src/core/security/password_policy.dart';

void main() {
  test('la saisie est mise au propre', () {
    expect(AccountFields.tidy('  Awa \u200B  Test\n'), 'Awa Test');
    expect(AccountFields.tidyLower(' Awa@Exemple.ORG '), 'awa@exemple.org');
    expect(AccountFields.tidyOrNull('  '), isNull);
  });

  test('un nom, un e-mail et un identifiant faux sont refusés', () {
    expect(AccountFields.name('Zoé N’Diaye'), isNull);
    expect(AccountFields.name(' '), isNotNull);
    expect(AccountFields.name('<b>Awa</b>'), isNotNull);
    expect(AccountFields.name('123'), isNotNull);
    expect(AccountFields.email('awa@exemple.org'), isNull);
    expect(AccountFields.email('a@b'), isNotNull);
    expect(AccountFields.username('coord.lecture'), isNull);
    expect(AccountFields.username('awa test'), isNotNull);
    expect(AccountFields.username('', required: false), isNull);
  });

  test('le téléphone est facultatif, mais jamais impossible', () {
    expect(AccountFields.phone(''), isNull);
    expect(AccountFields.phone('699 11 22 33'), isNull);
    expect(AccountFields.phone('+237 699 11 22 33'), isNull);
    expect(AccountFields.phone('appelez-moi'), isNotNull);
    expect(AccountFields.phone('12'), isNotNull);
    // Un ancien numéro resté tel quel ne bloque rien.
    expect(AccountFields.phone('poste 12', initial: 'poste 12'), isNull);
  });

  test('un mot de passe trop connu ou trop long est refusé', () {
    for (final known in [
      'Password1!',
      'P@ssw0rd2026#',
      'Azerty123!',
      'PharmaCare2026!',
    ]) {
      expect(PasswordPolicy.validate(known), isNotNull, reason: known);
    }
    expect(PasswordPolicy.validate('Tabouret#48'), isNull);
    expect(PasswordPolicy.validate('Aa1!${'x' * 68}'), isNull);
    expect(PasswordPolicy.validate('Aa1!${'x' * 69}'), isNotNull);
  });
}
