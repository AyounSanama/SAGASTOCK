// Vérifie les fichiers de rapport fabriqués sur le téléphone :
// Excel, Word, CSV et PDF, à partir d'un vrai rapport du serveur.
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/data/local_first_repository.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/features/reports/data/periodic_report_service.dart';
import 'package:sagastock_mobile/src/features/reports/data/report_catalog.dart';
import 'package:sagastock_mobile/src/features/reports/export/png_image.dart';
import 'package:sagastock_mobile/src/features/reports/export/report_exporter.dart';
import 'package:sagastock_mobile/src/features/reports/export/report_pdf.dart';
import 'package:sagastock_mobile/src/features/reports/export/report_text.dart';
import 'package:sagastock_mobile/src/features/reports/export/zip_writer.dart';

/// Le rapport d'essai (copie d'une vraie réponse du serveur), avec des
/// lignes ajoutées pour voir les chiffres « 12 500 ».
Map<String, dynamic> _report({int rows = 2}) {
  final report =
      jsonDecode(
            File('test/fixtures/report_stock_year.json').readAsStringSync(),
          )
          as Map<String, dynamic>;
  final sections = report['sections'] as List;
  final stock = sections.first as Map<String, dynamic>;
  stock['rows'] = [
    for (var i = 0; i < rows; i++)
      {
        'code': 'P-${i + 1}',
        'product': i == 0 ? 'Paracétamol 500 mg (boîte)' : 'Amoxicilline $i',
        'opening': i == 0 ? 12500 : 10,
        'entries': 2.5,
        'exits': 3,
        'adjustments': -1,
        'closing': 12498.5,
      },
  ];
  // Le total, comme le serveur le calcule (la somme de chaque colonne).
  stock['totals'] = {
    'code': 'Total',
    for (final key in ['opening', 'entries', 'exits', 'adjustments', 'closing'])
      key: (stock['rows'] as List).fold<num>(
        0,
        (sum, row) => sum + ((row as Map)[key] as num),
      ),
  };
  final lots = sections[1] as Map<String, dynamic>;
  lots['totals'] = {'product': 'Total', 'quantity': 12500};
  lots['rows'] = [
    {
      'product': 'Paracétamol 500 mg',
      'batch': 'LOT-1',
      'expires_on': '2027-03-31',
      'site': 'Pharmacie Essai Cameroun',
      'quantity': 12500,
    },
  ];
  // Les chiffres clés rangés en panneaux, comme le serveur les envoie.
  report['summary'] = [
    {'group': 'Activité', 'label': 'Dispensations', 'value': 12},
    {'group': 'Activité', 'label': 'Commandes', 'value': 3},
    {'group': 'Stock (en unités)', 'label': 'Entrées', 'value': 2.5},
    {
      'group': 'Stock (en unités)',
      'label': 'Sorties de la période',
      'value': 12500,
      'unit': 'unités',
    },
  ];
  return report;
}

/// Une fausse réserve : note chaque rapport demandé, sans Internet réel.
class _CountingRepository extends LocalFirstRepository {
  _CountingRepository(
    AppDatabase database, {
    this.sites = const [],
    this.refused,
    this.offlineAfter,
  }) : super(database: database);

  /// Les FOSA rendues par le faux serveur.
  final List<String> sites;

  /// Une FOSA que le serveur refuse (404).
  final String? refused;

  /// Internet part après ce nombre de demandes.
  final int? offlineAfter;

  final asked = <String>[];

  @override
  Future<Map<String, dynamic>> document({
    required String collection,
    required String endpoint,
    String? organizationId,
    Map<String, dynamic> query = const {},
    void Function()? onOffline,
    String? pagedKey,
  }) async {
    final site = query['site_id'];
    asked.add(
      '${query['type']}/${query['period']}/${query['date']}'
      '${site == null ? '' : '/$site'}',
    );
    if (offlineAfter != null && asked.length > offlineAfter!) {
      onOffline?.call();
      return {};
    }
    if (site != null && site == refused) {
      final request = RequestOptions(path: endpoint);
      throw DioException(
        requestOptions: request,
        response: Response(requestOptions: request, statusCode: 404),
      );
    }
    return {
      'data': <String, dynamic>{
        if (sites.isNotEmpty)
          'scope': {
            'available_sites': [
              for (final id in sites) {'id': id, 'name': 'CSI $id'},
            ],
          },
      },
    };
  }
}

/// Le logo des rapports, lu sur le disque.
Uint8List _logo() =>
    File('assets/images/pharmacare-logo-rapport.png').readAsBytesSync();

/// Petit lecteur ZIP pour l'essai : rend chaque fichier, et vérifie
/// signatures « PK » et empreintes CRC32.
Map<String, Uint8List> _unzip(Uint8List bytes) {
  final data = ByteData.sublistView(bytes);
  var end = bytes.length - 22;
  while (end >= 0 && data.getUint32(end, Endian.little) != 0x06054b50) {
    end--;
  }
  expect(end, greaterThanOrEqualTo(0), reason: 'fin de ZIP introuvable');
  final count = data.getUint16(end + 10, Endian.little);
  var at = data.getUint32(end + 16, Endian.little);
  final files = <String, Uint8List>{};
  for (var i = 0; i < count; i++) {
    expect(data.getUint32(at, Endian.little), 0x02014b50);
    final method = data.getUint16(at + 10, Endian.little);
    final crc = data.getUint32(at + 16, Endian.little);
    final packedSize = data.getUint32(at + 20, Endian.little);
    final size = data.getUint32(at + 24, Endian.little);
    final nameLength = data.getUint16(at + 28, Endian.little);
    final extra = data.getUint16(at + 30, Endian.little);
    final comment = data.getUint16(at + 32, Endian.little);
    final local = data.getUint32(at + 42, Endian.little);
    final name = utf8.decode(bytes.sublist(at + 46, at + 46 + nameLength));
    expect(data.getUint32(local, Endian.little), 0x04034b50);
    final localName = data.getUint16(local + 26, Endian.little);
    final localExtra = data.getUint16(local + 28, Endian.little);
    final start = local + 30 + localName + localExtra;
    final packed = bytes.sublist(start, start + packedSize);
    final content = method == 8
        ? Uint8List.fromList(ZLibCodec(raw: true).decode(packed))
        : packed;
    expect(content.length, size, reason: name);
    expect(crc32(content), crc, reason: 'CRC de $name');
    files[name] = content;
    at += 46 + nameLength + extra + comment;
  }
  return files;
}

/// Le contenu des pages d'un PDF est serré : on le desserre pour lire le texte.
String _pdfText(Uint8List bytes) {
  final text = latin1.decode(bytes);
  final content = StringBuffer();
  for (final match in RegExp(r'stream\n').allMatches(text)) {
    final finish = text.indexOf('\nendstream', match.end);
    try {
      content.write(
        latin1.decode(ZLibCodec().decode(bytes.sublist(match.end, finish))),
      );
    } catch (_) {}
  }
  return content.toString();
}

/// Écrit les fichiers d'exemple pour les ouvrir à la main, seulement si
/// on donne un dossier : REPORT_SAMPLES=C:\dossier flutter test ...
void _keepSample(ReportFile file) {
  final folder = Platform.environment['REPORT_SAMPLES'];
  if (folder == null || !Directory(folder).existsSync()) return;
  File(
    '$folder${Platform.pathSeparator}${file.name}',
  ).writeAsBytesSync(file.bytes);
}

void main() {
  test('CRC32 : la valeur connue de « 123456789 »', () {
    expect(crc32(ascii.encode('123456789')), 0xCBF43926);
  });

  test('les nombres et dates à la française', () {
    expect(reportNumber(12500), '12\u00A0500');
    expect(reportCellText(2.5, 'quantity'), '2,50');
    expect(reportCellText(12500, 'money'), '12\u00A0500 FCFA');
    expect(reportCellText('2026-12-22', 'date'), '22/12/2026');
    expect(reportCellText(null, 'quantity'), '—');
    expect(
      reportFilename(_report(), 'xlsx'),
      'PharmaCare-stock-annuel-2026-01-01.xlsx',
    );
  });

  test('les périodes ont le même nom que sur le serveur', () {
    final day = DateTime(2026, 12, 22);
    final week = ReportPeriod.containing(ReportPeriodKind.week, day);
    expect(week.label, 'Semaine 52 · du 21/12/2026 au 27/12/2026');
    expect(week.startKey, '2026-12-21');
    expect(week.next.label, 'Semaine 53 · du 28/12/2026 au 03/01/2027');
    expect(
      ReportPeriod.containing(ReportPeriodKind.month, day).label,
      'Décembre 2026',
    );
    expect(
      ReportPeriod.containing(ReportPeriodKind.month, day).previous.label,
      'Novembre 2026',
    );
    expect(
      ReportPeriod.containing(ReportPeriodKind.year, day).label,
      'Année 2026',
    );
  });

  test('le rapport journalier : nom du jour, flèches d’un jour, fichier', () {
    final day = ReportPeriod.containing(
      ReportPeriodKind.day,
      DateTime(2026, 12, 10),
    );
    expect(day.label, 'Jeudi 10/12/2026');
    expect(day.startKey, '2026-12-10');
    expect(day.end, day.start);
    expect(day.previous.label, 'Mercredi 09/12/2026');
    expect(day.next.label, 'Vendredi 11/12/2026');
    expect(ReportPeriodKind.values.map((kind) => kind.label), [
      'Journalier',
      'Hebdomadaire',
      'Mensuel',
      'Annuel',
    ]);
    final report = _report()
      ..['type'] = 'dispensations'
      ..['period'] = {
        'kind': 'day',
        'kind_label': 'Journalier',
        'label': 'Jeudi 10/12/2026',
        'start': '2026-12-10',
        'end': '2026-12-10',
      };
    expect(
      reportFilename(report, 'xlsx'),
      'PharmaCare-dispensations-journalier-2026-12-10.xlsx',
    );
    final csv = utf8.decode(
      buildReportFile(report, ReportFileFormat.csv).bytes.sublist(3),
    );
    expect(csv, contains('Période;"Jeudi 10/12/2026"'));
  });

  test('après la synchro : 7 rapports × 4 périodes = 28 demandes', () async {
    final database = AppDatabase.forTesting(NativeDatabase.memory());
    addTearDown(database.close);
    final repository = _CountingRepository(database);
    final user = {
      'id': 'u-prefetch',
      'organization': {'id': 'o1'},
      'permissions': ['reports.view'],
    };
    await PeriodicReportService.prefetchCurrent(
      user,
      repository,
      now: DateTime(2026, 12, 10),
      force: true,
    );
    expect(repository.asked, hasLength(28));
    expect(repository.asked, contains('activity/day/2026-12-10'));
    expect(repository.asked, contains('orders/week/2026-12-07'));
    expect(repository.asked, contains('stock/month/2026-12-01'));
    expect(repository.asked, contains('expiries/year/2026-01-01'));
    // Sans le droit de voir les rapports : aucune demande.
    final none = _CountingRepository(database);
    await PeriodicReportService.prefetchCurrent(
      {...user, 'permissions': <String>[]},
      none,
      force: true,
    );
    expect(none.asked, isEmpty);
  });

  test('plusieurs FOSA : le mois de chacune est gardé aussi', () async {
    final database = AppDatabase.forTesting(NativeDatabase.memory());
    addTearDown(database.close);
    Future<List<String>> run(
      String id,
      _CountingRepository repository,
      DateTime now,
    ) async {
      repository.asked.clear();
      await PeriodicReportService.prefetchCurrent(
        {
          'id': id,
          'organization': {'id': 'o1'},
          'permissions': ['reports.view'],
        },
        repository,
        now: now,
      );
      return repository.asked;
    }

    final start = DateTime(2026, 12, 10, 8);
    final two = _CountingRepository(database, sites: ['s1', 's2']);
    // 28 rapports pour toutes les FOSA, puis 7 par FOSA.
    expect(await run('u-two', two, start), hasLength(28 + 14));
    expect(two.asked, contains('activity/month/2026-12-01/s1'));
    expect(two.asked.last, 'expiries/month/2026-12-01/s2');
    // Vingt minutes après : pas de nouveau FOSA par FOSA ; après trois heures, si.
    final soon = start.add(const Duration(minutes: 20));
    expect(await run('u-two', two, soon), hasLength(28));
    final later = start.add(const Duration(hours: 4));
    expect(await run('u-two', two, later), hasLength(42));

    // Une seule FOSA : rien de plus à garder.
    final one = _CountingRepository(database, sites: ['s1']);
    expect(await run('u-one', one, start), hasLength(28));

    // Une FOSA refusée n'empêche pas de garder la suivante.
    final refused = _CountingRepository(
      database,
      sites: ['s1', 's2'],
      refused: 's1',
    );
    expect(await run('u-refused', refused, start), hasLength(28 + 1 + 7));

    // Internet part en route : on arrête, et on reprend dès la synchro suivante.
    final cut = _CountingRepository(
      database,
      sites: ['s1', 's2'],
      offlineAfter: 30,
    );
    expect(await run('u-cut', cut, start), hasLength(31));
    final back = _CountingRepository(database, sites: ['s1', 's2']);
    final next = start.add(const Duration(minutes: 2));
    expect(await run('u-cut', back, next), hasLength(42));
  });

  test('chiffres clés : un panneau par groupe, « Synthèse » sans groupe', () {
    final groups = reportSummaryGroups(_report());
    expect(groups.map((group) => group.title), [
      'Activité',
      'Stock (en unités)',
    ]);
    expect(groups.last.items, hasLength(2));
    expect(reportValueText(groups.last.items.last), '12\u00A0500');
    final old = reportSummaryGroups({
      'summary': [
        {'label': 'Dispensations', 'value': 1},
      ],
    });
    expect(old.single.title, 'Synthèse');
  });

  test('le logo PNG s’ouvre pour le PDF', () {
    final image = decodePng(_logo());
    expect(image, isNotNull);
    expect(image!.width, 240);
    expect(image.rgb.length, 240 * 240 * 3);
  });

  test('Excel : la boîte ZIP s’ouvre et la feuille a le rapport', () {
    final file = buildReportFile(
      _report(),
      ReportFileFormat.xlsx,
      logo: _logo(),
    );
    _keepSample(file);
    final files = _unzip(file.bytes);
    expect(
      files.keys,
      containsAll([
        '[Content_Types].xml',
        'xl/workbook.xml',
        'xl/styles.xml',
        'xl/worksheets/sheet1.xml',
        'xl/media/logo.png',
      ]),
    );
    final sheet = utf8.decode(files['xl/worksheets/sheet1.xml']!);
    expect(sheet, contains('Stock et consommation'));
    expect(sheet, contains('>Année 2026<'));
    expect(sheet, contains('Stock (en unités)'));
    expect(sheet, contains('>Organisation<'));
    expect(sheet, contains('<color rgb="FF2E7D32"/>'));
    expect(sheet, contains('Page &amp;P / &amp;N'));
    // Dans Excel, les chiffres restent des nombres (« 12 500 » à l'affichage).
    expect(sheet, contains('<v>12500</v>'));
    expect(sheet, contains('SUM(C'));
    expect(sheet, contains('orientation="landscape"'));
    final styles = utf8.decode(files['xl/styles.xml']!);
    expect(styles, contains('#,##0'));
    expect(styles, contains('FF4872C9'));
    expect(styles, contains('FF3F6A40'));
    expect(styles, contains('FFF2F5FA'));
  });

  test('Word : la boîte ZIP s’ouvre et le document a le rapport', () {
    final file = buildReportFile(
      _report(),
      ReportFileFormat.docx,
      logo: _logo(),
      dataStamp: 'Données du 22/12/2026 à 16:31',
    );
    _keepSample(file);
    final files = _unzip(file.bytes);
    final document = utf8.decode(files['word/document.xml']!);
    expect(document, contains('Stock et consommation'));
    expect(document, contains('12\u00A0500'));
    expect(document, contains('>Année 2026<'));
    expect(document, contains('>Activité<'));
    expect(document, contains('>Édité par<'));
    expect(document, contains('F2F5FA'));
    // Copie gardée : une seule date, dans la fiche, avec l'heure.
    expect(document, contains('(sans Internet)'));
    expect(document, isNot(contains('Données du')));
    expect(document, contains('w:orient="landscape"'));
    final footer = utf8.decode(files['word/footer1.xml']!);
    expect(footer, contains('NUMPAGES'));
    expect(footer, isNot(contains('3F6A40')));
    // Le titre et la période sont en haut : le pied ne les répète pas.
    expect(footer, contains('>PharmaCare<'));
    expect(footer, isNot(contains('Stock et consommation')));
    expect(footer, isNot(contains('2026')));
    // « Mensuel », « Annuel » : c'est le type, pas une deuxième « Période ».
    expect(document, contains('>Type<'));
    expect(document, isNot(contains('>Période<')));
    expect(files['word/fontTable.xml'], isNotNull);
    // Le nom comme sur la page de connexion : « Pharma » orange, « Care » vert.
    final header = utf8.decode(files['word/header1.xml']!);
    expect(header, contains('A46224'));
    expect(header, contains('2E7D32'));
    expect(header, contains('>Care<'));
    expect(files['word/media/logo.png'], isNotNull);
  });

  test('CSV : BOM, point-virgule, virgule des nombres, fiche complète', () {
    final file = buildReportFile(_report(), ReportFileFormat.csv);
    _keepSample(file);
    expect(file.bytes.sublist(0, 3), [0xEF, 0xBB, 0xBF]);
    final text = utf8.decode(file.bytes.sublist(3));
    expect(text, startsWith('PharmaCare;"Stock et consommation"\n'));
    expect(text, contains('Période;"Année 2026"'));
    expect(
      text,
      contains('P-1;"Paracétamol 500 mg (boîte)";12500;2,5;3;-1;12498,5'),
    );
    // La même fiche que dans les autres fichiers, et le groupe de chaque chiffre.
    expect(text, contains('Type;Annuel'));
    expect(text, contains('Structure;'));
    expect(text, contains('"Stock (en unités)";Entrées;2,5'));
    expect(text, contains('31/03/2027'));
  });

  test('PDF : en-tête, fin, et table des places (xref) juste', () {
    final file = buildReportFile(
      _report(rows: 120),
      ReportFileFormat.pdf,
      logo: _logo(),
    );
    _keepSample(file);
    final bytes = file.bytes;
    final text = latin1.decode(bytes);
    expect(text, startsWith('%PDF-1.4'));
    expect(text, endsWith('%%EOF\n'));
    final start = int.parse(
      RegExp(r'startxref\n(\d+)\n%%EOF\n$').firstMatch(text)!.group(1)!,
    );
    expect(text.substring(start, start + 4), 'xref');
    final header = RegExp(r'xref\n0 (\d+)\n').matchAsPrefix(text, start)!;
    final count = int.parse(header.group(1)!);
    var at = header.end + 20; // On saute la ligne de l'objet 0.
    for (var id = 1; id < count; id++) {
      final offset = int.parse(text.substring(at, at + 10));
      expect(
        text.substring(offset),
        startsWith('$id 0 obj'),
        reason: 'objet $id',
      );
      at += 20;
    }
    // 120 lignes ne tiennent pas sur une page : plusieurs pages.
    final pages = RegExp(r'/Type /Page /').allMatches(text).length;
    expect(pages, greaterThan(1));
    expect(text, contains('/Count $pages'));
    expect(
      text,
      contains('/BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding'),
    );
    expect(text, contains('/Subtype /Image'));
  });

  test('PDF : un texte long passe à la ligne, aucun mot perdu', () {
    const long =
        'Deux cartons abîmés pendant le transport, quinze boîtes ouvertes et '
        'mouillées, refusées par le pharmacien puis rendues au fournisseur.';
    final lines = wrapText(long, 120, 10);
    expect(lines.length, greaterThan(3));
    expect(lines.join(' '), long);
    for (final line in lines) {
      expect(textWidth(line, 10), lessThanOrEqualTo(120));
    }
    // Un mot plus large que la colonne est coupé, mais entier au total.
    expect(
      wrapText('REF-2026-ABCDEFGHIJKLMNOP', 40, 10).join(),
      'REF-2026-ABCDEFGHIJKLMNOP',
    );

    final report = _report();
    final section = (report['sections'] as List).first as Map<String, dynamic>;
    ((section['rows'] as List).first as Map)['product'] = long;
    report['scope'] = {
      'organization':
          'Organisation humanitaire pour la santé des familles du littoral',
      'label': 'Centre de santé intégré de la Nouvelle Route du Bois',
    };
    final file = buildReportFile(report, ReportFileFormat.pdf, logo: _logo());
    if (Platform.environment['REPORT_SAMPLES'] != null) {
      File(
        '${Platform.environment['REPORT_SAMPLES']}/long.pdf',
      ).writeAsBytesSync(file.bytes);
    }
    final content = _pdfText(file.bytes);
    expect(content, contains('fournisseur.'));
    expect(content, contains('littoral'));
    // \\205 est le signe « … » : plus rien n'est coupé.
    expect(content, isNot(contains(r'\205')));
  });

  test('PDF : le texte est écrit en Windows-1252', () {
    final file = buildReportFile(_report(), ReportFileFormat.pdf);
    final text = latin1.decode(file.bytes);
    expect(text, contains('/Title (Stock et consommation)'));
    final content = _pdfText(file.bytes);
    // « Année » : le « é » devient l'octet 0xE9, écrit \351.
    expect(content.toString(), contains(r'Ann\351e 2026'));
    // « 12 500 » : l'espace insécable devient l'octet 0xA0, écrit \240.
    expect(content.toString(), contains(r'12\240500'));
    expect(content.toString(), contains('Page 1 / 1'));
  });

  test('Grand montant : colonne Excel assez large, copie signalée en CSV', () {
    final report = _report();
    report['summary'] = [
      {
        'group': 'Valeur (en FCFA)',
        'label': 'Valeur acceptée',
        'value': 1245000,
        'unit': 'money',
      },
    ];
    final sheet = utf8.decode(
      _unzip(
        buildReportFile(report, ReportFileFormat.xlsx).bytes,
      )['xl/worksheets/sheet1.xml']!,
    );
    // « 1 245 000 » en 16 points : trop étroit, Excel écrirait « ###### ».
    final width = RegExp(r'<col min="1" max="1" width="(\d+)"');
    expect(int.parse(width.firstMatch(sheet)![1]!), greaterThanOrEqualTo(20));
    final csv = utf8.decode(
      buildReportFile(
        report,
        ReportFileFormat.csv,
        dataStamp: 'Données du 22/12/2026 à 16:31',
      ).bytes,
    );
    expect(csv, contains('(sans Internet)'));
  });
}
