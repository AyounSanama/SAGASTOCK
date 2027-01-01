/// « Médicament » et « medicament » deviennent le même mot.
String plainText(String text) {
  const accents = 'àâäáãçéèêëîïíìôöóòõùûüúÿñ';
  const letters = 'aaaaaceeeeiiiiooooouuuuyn';
  final buffer = StringBuffer();
  for (final letter in text.toLowerCase().trim().split('')) {
    final position = accents.indexOf(letter);
    buffer.write(position < 0 ? letter : letters[position]);
  }
  return buffer.toString();
}

/// Les informations où l'on cherche : un nom, un code… jamais un identifiant technique.
const _searchable = {
  'name',
  'code',
  'generic_name',
  'strength',
  'value',
  'batch_number',
  'login',
  'email',
};

/// Dit si tous les mots cherchés sont là, dans n'importe quel ordre :
/// « amoxi 500 » trouve « Amoxicilline 500 mg ».
bool containsWords(String text, String term) {
  final plain = plainText(text);
  return plainText(term).split(RegExp(r'\s+')).every(plain.contains);
}

/// Garde ce qui contient les mots cherchés, et le range comme sur le site :
/// d'abord les noms qui commencent par ces lettres, puis ceux dont un mot
/// commence ainsi, puis les autres.
List<T> bestMatches<T>(
  Iterable<T> items,
  String term,
  String Function(T) nameOf,
) {
  final start = plainText(term);
  final groups = <List<T>>[[], [], []];
  for (final item in items) {
    final name = plainText(nameOf(item));
    if (!containsWords(name, term)) continue;
    final group = name.startsWith(start)
        ? 0
        : name.contains(' $start')
        ? 1
        : 2;
    groups[group].add(item);
  }
  return groups.expand((group) => group).toList();
}

/// Dit si une fiche gardée sur le téléphone contient tous les mots cherchés.
bool recordContains(Object? record, String term) =>
    containsWords(_searchableText(record).join(' '), term);

/// Les textes d'une fiche, et ceux des fiches rangées à l'intérieur.
Iterable<String> _searchableText(Object? record) sync* {
  if (record is List) {
    for (final item in record) {
      yield* _searchableText(item);
    }
  } else if (record is Map) {
    for (final entry in record.entries) {
      if (entry.value is! String) {
        yield* _searchableText(entry.value);
      } else if (_searchable.contains(entry.key)) {
        yield entry.value as String;
      }
    }
  }
}
