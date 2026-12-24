import 'dart:math';

import 'package:bcrypt/bcrypt.dart';
import 'package:flutter/foundation.dart';

import 'password_policy.dart';

/// Règle H-2 (validée le 22/12/2026) : un compte créé sans internet.
///
/// L'application fabrique un mot de passe solide, le montre une seule fois au
/// responsable qui le remet en main propre, puis l'oublie. Seule son
/// empreinte brouillée part dans la file d'attente : elle ne permet pas de
/// retrouver le mot de passe.
class OfflinePassword {
  const OfflinePassword._();

  /// Lettres et chiffres faciles à lire et à dicter : pas de 0/O, 1/l/I.
  static const _upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
  static const _lower = 'abcdefghijkmnopqrstuvwxyz';
  static const _digits = '23456789';

  /// Symboles faciles à dicter (« dièse », « arobase »), jamais le tiret.
  static const _symbols = '#@';

  /// Longueur du mot de passe (décision du porteur, 22/12/2026).
  static const length = 8;

  /// Fabrique un mot de passe de 8 signes sans tiret, comme « Kp7m#Rx4 ».
  /// Il a toujours une majuscule, une minuscule, un chiffre et un symbole.
  static String generate([Random? random]) {
    final dice = random ?? Random.secure();
    String pick(String letters) => letters[dice.nextInt(letters.length)];
    // Un signe de chaque sorte demandée par la règle, puis des lettres ou
    // des chiffres au hasard jusqu'à 8 ; l'ordre est ensuite mélangé.
    final signs = [
      pick(_upper),
      pick(_lower),
      pick(_digits),
      pick(_symbols),
      for (var i = 4; i < length; i++) pick(_upper + _lower + _digits),
    ]..shuffle(dice);

    final password = signs.join();
    // Garde-fou : si le hasard écrit un mot trop connu, on recommence.
    return PasswordPolicy.validate(password) == null
        ? password
        : generate(dice);
  }

  /// Calcule l'empreinte (bcrypt, coût 10), à part pour ne pas figer l'écran.
  static Future<String> fingerprint(String password) =>
      compute(_hash, password);

  /// Le calcul lui-même.
  static String _hash(String password) =>
      BCrypt.hashpw(password, BCrypt.gensalt(prefix: r'$2b', logRounds: 10));
}
