import 'account_fields.dart';
import '../localization/app_texts.dart';

/// Les règles communes aux patients, ordonnances, FOSA et stock, les mêmes que
/// sur le serveur (FormFields.php, lot F3 du 23/12/2026). Elles marchent sans
/// Internet : l'erreur se voit tout de suite, pas au moment de l'envoi.
class FormFields {
  const FormFields._();

  /// La plus grande quantité acceptée : au-delà, c'est une faute de frappe.
  static const maxNumber = 999999999;

  /// Lit un nombre simple : « 12 », « 2,5 » ou « 2.5 ». Rend null sinon
  /// (« 1e9 », « NaN » et « 0,00001 » ne sont pas des quantités).
  static double? parse(String? text) {
    final clean = (text ?? '').trim();
    if (!RegExp(r'^\d+([.,]\d{1,4})?$').hasMatch(clean)) return null;
    return double.tryParse(clean.replaceAll(',', '.'));
  }

  /// Une quantité ou un prix. [zero] : 0 est permis. [optional] : la case
  /// peut rester vide.
  static String? number(
    String? value, {
    bool zero = false,
    bool optional = false,
  }) {
    final text = (value ?? '').trim();
    if (text.isEmpty) return optional ? null : tr('Champ obligatoire.');
    if (RegExp(r'^\d+[.,]\d{5,}$').hasMatch(text)) {
      return tr('4 chiffres au maximum après la virgule.');
    }
    if (text.startsWith('-')) return tr('Pas de nombre négatif.');
    final number = parse(text);
    if (number == null) return tr('Écrivez un nombre, par exemple 2 ou 1,5.');
    if (!zero && number == 0) return tr('Écrivez un nombre plus grand que 0.');
    return number > maxNumber ? tr('Ce nombre est trop grand.') : null;
  }

  /// Un code : lettres, chiffres et tirets.
  static String? code(String? value) {
    final text = AccountFields.tidy(value ?? '');
    if (text.isEmpty) return tr('Champ obligatoire.');
    return RegExp(r'^[\p{L}\p{M}\p{N}_-]+$', unicode: true).hasMatch(text)
        ? null
        : tr('Lettres, chiffres et tirets, sans espace.');
  }

  /// Une référence, un numéro de lot, une posologie : un texte court.
  /// [tags] : les signes < et > sont permis.
  static String? label(
    String? value, {
    int max = 100,
    bool optional = false,
    bool tags = false,
  }) {
    final text = AccountFields.tidy(value ?? '');
    if (text.isEmpty) return optional ? null : tr('Champ obligatoire.');
    if (!tags && RegExp('[<>]').hasMatch(text)) {
      return tr('Sans les signes < et >.');
    }
    return text.length > max ? tr('$max caractères au maximum.') : null;
  }

  /// Une explication : au moins 5 signes, avec de vraies lettres.
  static String? reason(String? value, {bool optional = false}) {
    final text = AccountFields.tidy(value ?? '');
    if (text.isEmpty && optional) return null;
    final words = RegExp(r'\p{L}{2,}', unicode: true).hasMatch(text);
    if (text.length < 5 || !words) {
      return tr('Expliquez avec des mots (5 lettres au moins).');
    }
    return text.length > 2000 ? tr('2000 caractères au maximum.') : null;
  }

  /// Une adresse e-mail facultative. [initial] est l'ancienne : si elle n'a
  /// pas changé, elle ne bloque pas les autres corrections.
  static String? email(String? value, {String? initial}) {
    final text = AccountFields.tidy(value ?? '');
    if (text.isEmpty || text == AccountFields.tidy(initial ?? '')) return null;
    return AccountFields.email(text);
  }

  /// Une latitude (90) ou une longitude (180), facultative.
  static String? coordinate(String? value, int limit) {
    final text = (value ?? '').trim();
    if (text.isEmpty) return null;
    final number = RegExp(r'^-?\d+([.,]\d+)?$').hasMatch(text)
        ? double.tryParse(text.replaceAll(',', '.'))
        : null;
    return number == null || number.abs() > limit
        ? tr('Un nombre entre -$limit et $limit.')
        : null;
  }
}
