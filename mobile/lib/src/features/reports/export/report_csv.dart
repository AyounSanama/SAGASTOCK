// Le rapport en fichier CSV, comme sur le site.
// Point-virgule entre les cases (Excel en français l'ouvre tout de suite),
// UTF-8 avec la marque BOM au début (pour garder les accents).
import 'dart:convert';
import 'dart:typed_data';

import 'report_text.dart';

/// Fabrique les octets du fichier CSV d'un rapport.
/// [dataStamp] : « Données du … » quand le rapport vient du téléphone.
Uint8List buildReportCsv(Map<String, dynamic> report, {String? dataStamp}) {
  final out = StringBuffer('\uFEFF');
  // Écrit une ligne du fichier.
  void put(List<Object?> cells) => out.write('${cells.map(_cell).join(';')}\n');

  final period = reportMap(report['period']);
  put(['PharmaCare', report['title']]);
  put(['Période', period['label']]);
  // La même fiche que dans les autres fichiers, une ligne par information.
  for (final (label, value) in reportMeta(report)) {
    put([label, value]);
  }
  if (dataStamp != null) put([dataStamp]);
  final groups = reportSummaryGroups(report);
  if (groups.isNotEmpty) {
    put([]);
    put(['Chiffres clés']);
  }
  for (final group in groups) {
    for (final item in group.items) {
      // Le nom du groupe dit déjà l'unité : « Stock (en unités) ».
      put([group.title, item['label'], item['value']]);
    }
  }
  for (final section in reportMaps(report['sections'])) {
    final columns = reportMaps(section['columns']);
    put([]);
    put([section['title']]);
    put(columns.map((column) => column['label']).toList());
    for (final row in reportMaps(section['rows'])) {
      put([
        for (final column in columns)
          column['type'] == 'date'
              ? reportCellText(row[column['key']], 'date')
              : row[column['key']],
      ]);
    }
    final totals = reportTotals(section);
    if (totals != null) {
      put([for (final column in columns) totals[column['key']]]);
    }
  }
  return Uint8List.fromList(utf8.encode(out.toString()));
}

/// Écrit une case. Les nombres n'ont ni espace ni unité, avec une virgule
/// (« 12500 », « 2,5 ») : Excel en français sait calculer avec, alors que
/// « 2.5 » devenait le 2 mai. Comme PHP, on met des guillemets si la case
/// contient « ; », un guillemet, une espace ou un retour à la ligne.
String _cell(Object? value) {
  final text = switch (value) {
    null => '',
    double number when number % 1 == 0 && number.isFinite =>
      number.toInt().toString(),
    double number => '$number'.replaceAll('.', ','),
    _ => '$value',
  };
  if (RegExp(r'[;"\s]').hasMatch(text)) {
    return '"${text.replaceAll('"', '""')}"';
  }
  return text;
}
