import 'dart:convert';

import 'known_passwords.dart';
import '../localization/app_texts.dart';

/// La règle d'un bon mot de passe, la même que sur le serveur.
class PasswordPolicy {
  const PasswordPolicy._();

  /// 8 caractères minimum partout (décision du porteur, 22/12/2026).
  static const int minimumLength = 8;

  /// Au-delà, le serveur ignorerait la fin du mot de passe.
  static const int maximumBytes = 72;
  static const String helperText =
      '8 caractères minimum avec majuscule, minuscule, chiffre et symbole.';

  /// Dit oui.
  static String? validate(String? value) {
    final password = value ?? '';
    if (password.length < minimumLength) {
      return tr('$minimumLength caractères minimum');
    }
    if (!RegExp(r'[A-Z]').hasMatch(password)) {
      return tr('Ajoutez au moins une lettre majuscule');
    }
    if (!RegExp(r'[a-z]').hasMatch(password)) {
      return tr('Ajoutez au moins une lettre minuscule');
    }
    if (!RegExp(r'[0-9]').hasMatch(password)) {
      return tr('Ajoutez au moins un chiffre');
    }
    if (!RegExp(r'[^A-Za-z0-9]').hasMatch(password)) {
      return tr('Ajoutez au moins un symbole');
    }
    if (utf8.encode(password).length > maximumBytes) {
      return tr('$maximumBytes caractères au maximum');
    }
    if (isKnownPassword(password)) {
      return tr('Mot de passe trop connu, choisissez-en un autre');
    }
    return null;
  }
}
