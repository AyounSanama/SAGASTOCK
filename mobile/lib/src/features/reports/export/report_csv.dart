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
  final scope = reportMap(report['scope']);
  put(['PharmaCare', report['title']]);
  put(['Période', period['label']]);
  put([
    'Périmètre',
    '${scope['organization'] ?? ''} · ${scope['label'] ?? ''}',
  ]);
  // La même date que la fiche : avec l'heure et « (sans Internet) » pour une
  // copie gardée sur le téléphone.
  put(['Édité le', reportMeta(report).last.$2, 'par', report['generated_by']]);
  if (dataStamp != null) put([dataStamp]);
  put([]);
  put(['Chiffres clés']);
  for (final item in reportMaps(report['summary'])) {
    final unit = '${item['unit'] ?? ''}';
    put([item['label'], item['value'], unit == 'money' ? 'FCFA' : unit]);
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

/// Écrit une case. Les nombres restent bruts (« 12500 », « 2.5 ») pour
/// qu'on puisse encore calculer. Comme PHP, on met des guillemets si la case
/// contient « ; », un guillemet, une espace ou un retour à la ligne.
String _cell(Object? value) {
  final text = switch (value) {
    null => '',
    double number when number % 1 == 0 && number.isFinite =>
      number.toInt().toString(),
    _ => '$value',
  };
  if (RegExp(r'[;"\s]').hasMatch(text)) {
    return '"${text.replaceAll('"', '""')}"';
  }
  return text;
}
