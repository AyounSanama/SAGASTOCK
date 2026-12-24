import '../localization/app_texts.dart';

/// Retient les listes que ce téléphone n'a encore jamais reçues.
///
/// Sans Internet, une liste vide peut vouloir dire deux choses : il n'y a
/// vraiment rien, ou on ne l'a jamais chargée. L'écran ne doit pas dire
/// « Aucun inventaire » dans le second cas (24/12/2026).
abstract final class NeverLoaded {
  static const title = 'Liste pas encore chargée';
  static const message =
      'Cette liste n’est pas encore sur ce téléphone. Connectez-vous à Internet une première fois.';

  static final Set<String> _collections = {};

  /// Note, à chaque lecture, si la liste manque sur le téléphone.
  static void note(String collection, {required bool missing}) =>
      missing ? _collections.add(collection) : _collections.remove(collection);

  /// Dit si la liste n'a jamais été reçue.
  static bool has(String? collection) => _collections.contains(collection);

  /// La phrase à montrer pour une liste vide.
  static String text(String collection, String empty) =>
      has(collection) ? tr(message) : empty;
}
