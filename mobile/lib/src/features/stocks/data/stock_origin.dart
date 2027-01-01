// L'origine « ONG / Bailleur » des boîtes (lot A6) : les mêmes règles que le site.

/// Les origines qu'on peut choisir à un endroit.
class OriginChoice {
  const OriginChoice({
    this.origins = const [],
    this.defaultId,
    this.problem,
    this.known = true,
  });

  /// Lit la réponse du serveur. Rien reçu : une ancienne copie du téléphone.
  factory OriginChoice.from(Object? data) => data is! Map
      ? const OriginChoice(known: false)
      : OriginChoice(
          origins: (data['origins'] as List? ?? const [])
              .whereType<Map>()
              .map((item) => item.cast<String, dynamic>())
              .toList(),
          defaultId: data['default'] as String?,
          problem: data['problem'] as String?,
        );

  final List<Map<String, dynamic>> origins;

  /// La seule origine possible, déjà choisie.
  final String? defaultId;

  /// Pourquoi rien ne peut entrer (le bailleur du projet manque).
  final String? problem;

  /// Faux si le téléphone n'a jamais reçu les origines : le serveur décidera.
  final bool known;

  /// Le nom d'une origine de la liste.
  String? label(String? id) => origins
      .where((item) => item['id'] == id)
      .map((item) => '${item['label']}')
      .firstOrNull;
}

/// Les origines de chaque site, dans la réponse des formulaires.
Map<String, OriginChoice> originsBySite(Object? data) => {
  if (data is Map)
    for (final entry in data.entries)
      '${entry.key}': OriginChoice.from(entry.value),
};

/// Le nom de l'origine d'un lot : « ONG Essai / NGOSSO », ou rien.
String? originLabel(Object? batch) {
  final origin = batch is Map ? batch['stock_origin'] : null;
  return origin is Map ? '${origin['label']}' : null;
}

/// Le numéro du lot, avec son origine : deux bailleurs peuvent donner le même.
String batchName(Object? batch, {bool origin = true}) {
  final number = batch is Map ? '${batch['batch_number'] ?? '—'}' : '—';
  final label = origin ? originLabel(batch) : null;
  return label == null ? number : '$number ($label)';
}
