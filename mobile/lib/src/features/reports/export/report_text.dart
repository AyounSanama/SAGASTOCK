// Les petites règles pour écrire un rapport à la française.
// Ce fichier sert à tous les formats : Excel, Word, CSV et PDF,
// pour qu'ils écrivent les chiffres et les dates de la même façon que le site.

/// L'espace qui ne se coupe jamais (entre « 12 » et « 500 »).
const nbsp = '\u00A0';

/// Les couleurs de la charte, sans le « # » (pour les fichiers seulement).
abstract final class ReportColors {
  /// Bleu Soin : en-tête des tableaux, filet sous l'en-tête.
  static const blue = '4872C9';

  /// Vert Forêt : titres de section.
  static const forest = '3F6A40';

  /// Vert du nom « Care » dans le logo (comme sur la page de connexion).
  static const care = '2E7D32';

  /// Orange Pharma : la période, et « Pharma » dans le logo.
  static const orange = 'A46224';

  /// Encre : le texte normal.
  static const ink = '1F2937';

  /// Gris : les petites lignes d'information.
  static const grey = '6B7280';

  /// Gris très clair : les bords des tableaux.
  static const border = 'E5E7EB';

  /// Fond très clair : ancienne couleur des chiffres clés.
  static const soft = 'F7F8F5';

  /// Fond bleuté très clair : panneaux des chiffres clés, ligne Total,
  /// bandeau « aucun … ».
  static const panel = 'F2F5FA';
}

/// Écrit un nombre à la française : « 12 500 » ou « 2,5 ».
/// [decimals] dit combien de chiffres on garde après la virgule.
String reportNumber(num value, {int decimals = 0}) {
  var text = value.toStringAsFixed(decimals);
  if (text.startsWith('-') && double.parse(text) == 0) text = text.substring(1);
  final negative = text.startsWith('-');
  if (negative) text = text.substring(1);
  final parts = text.split('.');
  final whole = parts.first.replaceAllMapped(
    RegExp(r'(\d)(?=(\d{3})+$)'),
    (match) => '${match[1]}$nbsp',
  );
  final result = parts.length > 1 ? '$whole,${parts[1]}' : whole;
  return negative ? '-$result' : result;
}

/// Lit un nombre, qu'il arrive en nombre ou en texte (« 12.5 »).
num? reportNum(Object? value) =>
    value is num ? value : num.tryParse('${value ?? ''}');

/// Dit si ce type de colonne contient des chiffres (alignés à droite).
bool isNumberType(String type) =>
    type == 'quantity' || type == 'number' || type == 'money';

/// Écrit une valeur d'une case, selon le type de sa colonne
/// (« text », « date », « quantity », « number » ou « money »).
/// Comme le site : une case vide de chiffres affiche « — ».
String reportCellText(Object? value, String type) {
  if (value == null || value == '') return type == 'text' ? '' : '—';
  switch (type) {
    case 'date':
      return reportDate('$value');
    case 'quantity':
    case 'number':
      final number = reportNum(value);
      if (number == null) return '$value';
      return reportNumber(number, decimals: number % 1 == 0 ? 0 : 2);
    case 'money':
      final number = reportNum(value);
      if (number == null) return '$value';
      return '${reportNumber(number)} FCFA';
    default:
      return '$value';
  }
}

/// Une valeur de la ligne « Total » : un mot reste un mot, un chiffre est mis en forme.
String reportTotalText(Object? value, String type) {
  if (value == null) return '';
  if (value is String && reportNum(value) == null) return value;
  return reportCellText(value, type);
}

/// Change « 2026-12-22 » en « 22/12/2026 ». Laisse le reste tel quel.
String reportDate(String value) {
  final match = RegExp(r'^(\d{4})-(\d{2})-(\d{2})').firstMatch(value);
  return match == null ? value : '${match[3]}/${match[2]}/${match[1]}';
}

/// Le texte d'un chiffre clé, avec son unité (« 340 unités », « 12 500 FCFA »).
String reportSummaryText(Map<String, dynamic> item) {
  final unit = item['unit'];
  if (unit == 'money') return reportCellText(item['value'], 'money');
  final text = reportCellText(item['value'], 'number');
  return unit == null || '$unit'.isEmpty ? text : '$text $unit';
}

/// La date et l'heure où le serveur a fait le rapport, à l'heure du téléphone.
DateTime? reportGeneratedAt(Map<String, dynamic> report) =>
    DateTime.tryParse('${report['generated_at'] ?? ''}')?.toLocal();

/// Deux chiffres : 5 devient « 05 ».
String _two(int value) => value.toString().padLeft(2, '0');

/// « 22/12/2026 » : le jour où le rapport a été fait.
String reportGeneratedOn(Map<String, dynamic> report) {
  final date = reportGeneratedAt(report) ?? DateTime.now();
  return '${_two(date.day)}/${_two(date.month)}/${date.year}';
}

/// « Données du 22/12/2026 à 16:30 » : dit de quand datent les chiffres
/// quand on regarde un rapport gardé, sans Internet.
String reportDataStamp(Map<String, dynamic> report) {
  final date = reportGeneratedAt(report);
  if (date == null) return 'Données gardées sur le téléphone';
  return 'Données du ${_two(date.day)}/${_two(date.month)}/${date.year} '
      'à ${_two(date.hour)}:${_two(date.minute)}';
}

/// Lit une partie du rapport comme une fiche (vide si elle manque).
Map<String, dynamic> reportMap(Object? value) =>
    value is Map ? value.cast<String, dynamic>() : <String, dynamic>{};

/// Lit une partie du rapport comme une liste de fiches (vide si elle manque).
List<Map<String, dynamic>> reportMaps(Object? value) => value is List
    ? value
          .whereType<Map>()
          .map((item) => item.cast<String, dynamic>())
          .toList()
    : const [];

/// Les totaux d'un tableau, ou rien s'il n'y en a pas.
Map<String, dynamic>? reportTotals(Map<String, dynamic> section) {
  final totals = section['totals'];
  if (totals is Map && totals.isNotEmpty) return totals.cast<String, dynamic>();
  return null;
}

/// « Mensuel · Décembre 2026 » : le type de période et la période.
String reportPeriodLine(Map<String, dynamic> report) {
  final period = reportMap(report['period']);
  return '${period['kind_label'] ?? ''} · ${period['label'] ?? ''}';
}

/// « ONG Essai · CS Ndogbong · édité par Awa » : qui et où.
String reportScopeLine(Map<String, dynamic> report) {
  final scope = reportMap(report['scope']);
  return '${scope['organization'] ?? ''} · ${scope['label'] ?? ''} · '
      'édité par ${report['generated_by'] ?? ''}';
}

/// Le nom du fichier, comme sur le site :
/// « PharmaCare-dispensations-mensuel-2026-12-01.xlsx ».
String reportFilename(Map<String, dynamic> report, String extension) {
  final period = reportMap(report['period']);
  const kinds = {
    'day': 'journalier',
    'week': 'hebdomadaire',
    'month': 'mensuel',
    'year': 'annuel',
  };
  const types = {
    'activity': 'activite',
    'stock': 'stock',
    'dispensations': 'dispensations',
    'receipts': 'receptions',
    'inventories': 'inventaires',
    'orders': 'commandes',
    'expiries': 'peremptions',
  };
  final kind = kinds[period['kind']] ?? 'rapport';
  final type = types[report['type']] ?? 'rapport';
  return 'PharmaCare-$type-$kind-${period['start'] ?? ''}.$extension';
}

/// Protège un texte pour le mettre dans un fichier XML (Word, Excel).
String xmlEscape(String text) => text
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&apos;')
    .replaceAll(RegExp(r'[\u0000-\u0008\u000B\u000C\u000E-\u001F]'), '');

/// Un panneau de chiffres clés : son titre (« Activité ») et ses chiffres.
class ReportSummaryGroup {
  const ReportSummaryGroup(this.title, this.items);

  /// Le titre du panneau (« Stock (en unités) »).
  final String title;

  /// Les chiffres du panneau.
  final List<Map<String, dynamic>> items;
}

/// Range les chiffres clés en panneaux : les chiffres qui se suivent avec le
/// même « group » vont ensemble. Sans « group » (vieille copie gardée), un
/// seul panneau « Synthèse ».
List<ReportSummaryGroup> reportSummaryGroups(Map<String, dynamic> report) {
  final groups = <ReportSummaryGroup>[];
  for (final item in reportMaps(report['summary'])) {
    final name = '${item['group'] ?? ''}'.trim();
    final title = name.isEmpty ? 'Synthèse' : name;
    if (groups.isNotEmpty && groups.last.title == title) {
      groups.last.items.add(item);
    } else {
      groups.add(ReportSummaryGroup(title, [item]));
    }
  }
  return groups;
}

/// La valeur seule d'un chiffre clé (« 12 500 ») : l'unité est déjà dans
/// le titre du panneau.
String reportValueText(Map<String, dynamic> item) {
  final number = reportNum(item['value']);
  if (number == null) return '${item['value'] ?? '—'}';
  return reportNumber(number, decimals: number % 1 == 0 ? 0 : 2);
}

/// Les FOSA de la personne, envoyées par le serveur avec chaque rapport.
List<({String id, String name})> reportSites(Map<String, dynamic> report) => [
  for (final site
      in (reportMap(report['scope'])['available_sites'] as List? ?? const [])
          .whereType<Map>())
    (id: '${site['id']}', name: '${site['name']}'),
];

/// La petite liste en haut à droite : Organisation, Structure, Période,
/// Édité par, Édité le.
List<(String, String)> reportMeta(Map<String, dynamic> report) {
  final scope = reportMap(report['scope']);
  final period = reportMap(report['period']);
  return [
    ('Organisation', '${scope['organization'] ?? ''}'),
    ('Structure', '${scope['label'] ?? ''}'),
    ('Période', '${period['kind_label'] ?? ''}'),
    ('Édité par', '${report['generated_by'] ?? ''}'),
    // Sans Internet, la date dit aussi l'heure des chiffres gardés : une
    // seule date dans la fiche, pas une deuxième ligne « Données du … ».
    (
      'Édité le',
      report['offline_copy'] == true
          ? '${reportDataStamp(report).replaceFirst('Données du ', '')} '
                '(sans Internet)'
          : reportGeneratedOn(report),
    ),
  ];
}

/// Le texte du bas de chaque page : « PharmaCare · titre · période ».
String reportFooterText(Map<String, dynamic> report) =>
    'PharmaCare · ${report['title'] ?? ''} · '
    '${reportMap(report['period'])['label'] ?? ''}';
