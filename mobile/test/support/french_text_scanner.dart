/// Lit un fichier de code et rend les textes français qu'il montre.
/// Un trou (`$nom` ou `${...}`) devient « {} », et deux morceaux collés n'en font qu'un.
List<String> frenchTexts(String source) {
  final found = <String>[];
  final scanner = _Scanner(source, found)..run();
  scanner.close();
  return found.where(_isFrench).toList();
}

class _Scanner {
  _Scanner(this.source, this.found);

  final String source;
  final List<String> found;
  int at = 0;

  /// Le texte en cours, tant que rien d'autre qu'un espace ne le suit.
  String? pending;

  void run() {
    while (at < source.length) {
      final char = source[at];
      if (source.startsWith('//', at)) {
        final end = source.indexOf('\n', at);
        at = end < 0 ? source.length : end;
      } else if (source.startsWith('/*', at)) {
        at = source.indexOf('*/', at) + 2;
      } else if (char == "'" || char == '"') {
        pending = '${pending ?? ''}${_text()}';
      } else {
        if (char.trim().isNotEmpty) close();
        at++;
      }
    }
  }

  void close() {
    if (pending != null) {
      // Un texte à trous sur plusieurs lignes est traduit ligne par ligne.
      final parts = pending!.contains('{}') ? pending!.split('\n') : [pending!];
      for (final part in parts) {
        found.add(part.replaceAll(RegExp(r'\s+'), ' ').trim());
      }
    }
    pending = null;
  }

  String _text() {
    final raw = at > 0 && source[at - 1] == 'r';
    final three = source.startsWith("'''", at) || source.startsWith('"""', at);
    final quote = source.substring(at, at + (three ? 3 : 1));
    at += quote.length;
    final text = StringBuffer();
    while (!source.startsWith(quote, at)) {
      if (!raw && source[at] == r'\') {
        text.write(_escaped());
      } else if (!raw && source[at] == r'$') {
        _hole();
        text.write('{}');
      } else {
        text.write(source[at++]);
      }
    }
    at += quote.length;
    return text.toString();
  }

  /// Une lettre écrite avec une barre : `\'`, `\n` ou `\u00e9`.
  String _escaped() {
    final next = source[at + 1];
    if (next == 'u' && source[at + 2] != '{') {
      final code = source.substring(at + 2, at + 6);
      at += 6;
      return String.fromCharCode(int.parse(code, radix: 16));
    }
    at += 2;
    return next == 'n' ? '\n' : next;
  }

  /// Saute un trou, et lit aussi les textes écrits dedans.
  void _hole() {
    if (source[at + 1] != '{') {
      at = RegExp(r'\$\w+').matchAsPrefix(source, at)!.end;
      return;
    }
    final start = at + 2;
    var depth = 1;
    at = start;
    while (depth > 0) {
      final char = source[at];
      if (char == "'" || char == '"') {
        _text();
      } else {
        if (char == '{') depth++;
        if (char == '}') depth--;
        at++;
      }
    }
    found.addAll(frenchTexts(source.substring(start, at - 1)));
  }
}

/// Un vrai texte : un accent, une majuscule suivie de petites lettres, ou deux mots.
bool _isFrench(String text) {
  if (!RegExp(r'\p{L}{2}', unicode: true).hasMatch(text.replaceAll('{}', ''))) {
    return false;
  }
  // Une demande à la base, ou un morceau de fichier PDF ou Excel : pas un texte.
  if (RegExp(r'^(PRAGMA|SELECT|BT|q) |^(\{\})?<').hasMatch(text)) return false;
  if (RegExp(
    r'^[\w.\-:/*{}|,=?&]*[_/|=:?][\w.\-:/*{}|,=?&]*$',
  ).hasMatch(text)) {
    return false;
  }
  return RegExp(r'[À-ÖØ-öø-ÿœŒ’«]').hasMatch(text) ||
      RegExp(r'^[A-ZÀ-Ý][a-zà-ÿ]').hasMatch(text) ||
      RegExp(r'^(\{\} )?[a-zà-ÿ]+ ([a-zà-ÿ]+|\{\})').hasMatch(text) ||
      // Un trou, un signe, puis des mots : « {} : choisissez le produit. ».
      RegExp(r'\{\}\W{1,4}[a-zà-ÿ]{2,} [a-zà-ÿ]').hasMatch(text) ||
      // Un sigle puis un mot (« FOSA en attente »), un nombre puis un mot (« 3 mois »).
      RegExp(r'(^|[\s{}])[A-Z]{2,}s? [a-zà-ÿ]|\{\} [a-zà-ÿ]{2}').hasMatch(text);
}
