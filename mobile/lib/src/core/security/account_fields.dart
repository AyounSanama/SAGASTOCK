import '../localization/app_texts.dart';

/// Les règles des cases d'un compte, les mêmes que sur le serveur
/// (AccountFields.php, lot F2 du 23/12/2026). Elles marchent sans Internet.
class AccountFields {
  const AccountFields._();

  static const phoneHelper = 'Sans indicatif, celui du pays est ajouté.';

  /// Enlève les signes invisibles et les espaces en trop.
  static String tidy(String text) => text
      .replaceAll(RegExp(r'\s', unicode: true), ' ')
      .replaceAll(RegExp(r'\p{C}+', unicode: true), '')
      .replaceAll(RegExp(r'[\p{Z}\s]+', unicode: true), ' ')
      .trim();

  /// L'e-mail et l'identifiant sont toujours gardés en minuscules.
  static String tidyLower(String text) => tidy(text).toLowerCase();

  /// Un texte facultatif : null si la case est vide.
  static String? tidyOrNull(String text) {
    final clean = tidy(text);
    return clean.isEmpty ? null : clean;
  }

  /// Un nom de personne ou de lieu.
  static String? name(String? value, {int max = 80}) {
    final text = tidy(value ?? '');
    if (text.isEmpty) return tr('Champ obligatoire');
    if (!RegExp(r'\p{L}', unicode: true).hasMatch(text) ||
        RegExp('[<>]').hasMatch(text)) {
      return tr('Écrivez un vrai nom, sans < ni >');
    }
    return text.length > max ? tr('$max lettres au maximum') : null;
  }

  /// Une adresse e-mail complète : « jean@hopital » ne suffit pas.
  static String? email(String? value) {
    final text = tidyLower(value ?? '');
    if (text.isEmpty) return tr('Champ obligatoire');
    final complete = RegExp(
      r'^[^@\s]+@[^@\s]+\.\p{L}{2,}$',
      unicode: true,
    ).hasMatch(text);
    return complete
        ? null
        : tr('Adresse incomplète. Exemple : nom@exemple.org');
  }

  /// Un identifiant ; il peut manquer si [required] est faux.
  static String? username(String? value, {bool required = true}) {
    final text = tidyLower(value ?? '');
    if (text.isEmpty) return required ? tr('Champ obligatoire') : null;
    return RegExp(r'^[\p{L}\p{M}\p{N}._-]+$', unicode: true).hasMatch(text)
        ? null
        : tr('Lettres, chiffres, points et tirets seulement');
  }

  /// Un téléphone, facultatif. [initial] est l'ancien numéro : s'il n'a pas
  /// changé, il ne bloque pas les autres corrections.
  static String? phone(String? value, {String? initial}) {
    final text = tidy(value ?? '');
    if (text.isEmpty || text == tidy(initial ?? '')) return null;
    final international = RegExp(r'^(\+|00)').hasMatch(text);
    final digits = text
        .replaceAll(RegExp(r'\D'), '')
        .replaceFirst(RegExp(international ? '^0+' : '^(?!)'), '');
    final possible =
        RegExp(r'^(\+|00)?[0-9 ().\/-]+$').hasMatch(text) &&
        digits.length >= (international ? 8 : 6) &&
        digits.length <= 15;
    return possible
        ? null
        : tr('Numéro incorrect. Exemple : +237 699 11 22 33');
  }

  /// Une adresse, facultative.
  static String? address(String? value) {
    final text = tidy(value ?? '');
    if (RegExp('[<>]').hasMatch(text)) return tr('Sans les signes < et >');
    return text.length > 255 ? tr('255 lettres au maximum') : null;
  }
}
