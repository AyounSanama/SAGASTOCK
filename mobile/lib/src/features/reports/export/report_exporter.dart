// La porte d'entrée pour fabriquer un fichier de rapport sur le téléphone.
// On donne le rapport (le JSON du serveur) et le format voulu ;
// on reçoit le nom du fichier, son type et ses octets.
import 'dart:typed_data';

import 'report_csv.dart';
import 'report_docx.dart';
import 'report_pdf.dart';
import 'report_text.dart';
import 'report_xlsx.dart';

/// Les formats qu'on sait fabriquer.
enum ReportFileFormat {
  xlsx(
    'Excel',
    'xlsx',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  ),
  docx(
    'Word',
    'docx',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
  ),
  csv('CSV', 'csv', 'text/csv'),
  pdf('PDF', 'pdf', 'application/pdf');

  const ReportFileFormat(this.label, this.extension, this.mime);

  /// Le nom montré à l'écran (« Excel »).
  final String label;

  /// La fin du nom du fichier (« xlsx »).
  final String extension;

  /// Le type du fichier pour Android (« application/pdf »).
  final String mime;
}

/// Un fichier prêt à enregistrer.
class ReportFile {
  const ReportFile(this.name, this.mime, this.bytes);

  /// Le nom du fichier (« PharmaCare-stock-annuel-2026-01-01.pdf »).
  final String name;

  /// Le type du fichier.
  final String mime;

  /// Le contenu du fichier.
  final Uint8List bytes;
}

/// Fabrique le fichier d'un rapport dans le format choisi.
/// [logo] : l'image PNG du logo. [dataStamp] : « Données du … » si le
/// rapport vient de la copie gardée sur le téléphone.
ReportFile buildReportFile(
  Map<String, dynamic> report,
  ReportFileFormat format, {
  Uint8List? logo,
  String? dataStamp,
}) {
  // La copie gardée : la fiche « Édité le » porte l'heure des chiffres, et
  // on n'ajoute plus de ligne « Données du … » à part (pas de date en double).
  if (dataStamp != null) {
    report = {...report, 'offline_copy': true};
    dataStamp = null;
  }
  final bytes = switch (format) {
    ReportFileFormat.xlsx => buildReportXlsx(
      report,
      logo: logo,
      dataStamp: dataStamp,
    ),
    ReportFileFormat.docx => buildReportDocx(
      report,
      logo: logo,
      dataStamp: dataStamp,
    ),
    ReportFileFormat.csv => buildReportCsv(report, dataStamp: dataStamp),
    ReportFileFormat.pdf => buildReportPdf(
      report,
      logo: logo,
      dataStamp: dataStamp,
    ),
  };
  return ReportFile(
    reportFilename(report, format.extension),
    format.mime,
    bytes,
  );
}
