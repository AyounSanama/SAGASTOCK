// Le rapport en classeur Excel (.xlsx), écrit à la main comme sur le site.
// Un .xlsx est une boîte ZIP de petits fichiers XML. Une seule feuille :
// logo, titre et petite liste, panneaux de chiffres clés, tableaux sobres,
// pied gris « Page X / N » à l'impression (modèle du porteur).
import 'dart:typed_data';

import 'report_text.dart';
import 'zip_writer.dart';

/// La première ligne de chaque fichier XML.
const _xmlHead = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

/// Les formats de nombres d'Excel. Excel les montre à la française
/// (« 12 500 ») sur un ordinateur réglé en français.
abstract final class _Format {
  static const integer = 164;
  static const decimal = 165;
  static const money = 166;
  static const date = 167;
  static const codes = {
    integer: '#,##0',
    decimal: '#,##0.00',
    money: '#,##0" FCFA"',
    date: 'dd/mm/yyyy',
  };
}

/// La liste des styles de la feuille (police, fond, bord, format).
/// Chaque style différent reçoit un numéro, une seule fois.
class _Styles {
  final List<String> _fonts = [
    '<font><sz val="10"/><color rgb="FF${ReportColors.ink}"/><name val="Inter"/></font>',
  ];
  final List<String> _fills = [
    '<fill><patternFill patternType="none"/></fill>',
    '<fill><patternFill patternType="gray125"/></fill>',
  ];
  final List<String> _borders = [
    '<border><left/><right/><top/><bottom/><diagonal/></border>',
  ];
  final List<String> _xfs = [
    '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>',
  ];
  final Map<String, int> _known = {};

  /// Donne le numéro du style voulu (le crée s'il n'existe pas encore).
  int of({
    num size = 10,
    bool bold = false,
    bool italic = false,
    String color = ReportColors.ink,
    String font = 'Inter',
    String? fill,
    String? border,
    int format = 0,
    bool right = false,
    bool center = false,
    int indent = 0,
    bool wrap = false,
  }) {
    final key =
        '$size|$bold|$italic|$color|$font|$fill|$border|$format|$right|$center|$indent|$wrap';
    final found = _known[key];
    if (found != null) return found;
    final fontId = _index(
      _fonts,
      '<font>${bold ? '<b/>' : ''}${italic ? '<i/>' : ''}<sz val="$size"/>'
      '<color rgb="FF$color"/><name val="$font"/></font>',
    );
    final horizontal = right
        ? ' horizontal="right"'
        : center
        ? ' horizontal="center"'
        : indent > 0
        ? ' horizontal="left"'
        : '';
    final alignment =
        '<alignment$horizontal vertical="center"'
        '${indent > 0 ? ' indent="$indent"' : ''}'
        '${wrap ? ' wrapText="1"' : ''}/>';
    final fillId = fill == null
        ? 0
        : _index(
            _fills,
            '<fill><patternFill patternType="solid"><fgColor rgb="FF$fill"/>'
            '<bgColor indexed="64"/></patternFill></fill>',
          );
    final borderId = border == null
        ? 0
        : _index(_borders, '<border>$border<diagonal/></border>');
    final xf =
        '<xf numFmtId="$format" fontId="$fontId" fillId="$fillId" '
        'borderId="$borderId" xfId="0" applyFont="1"'
        '${fill == null ? '' : ' applyFill="1"'}'
        '${border == null ? '' : ' applyBorder="1"'}'
        '${format == 0 ? '' : ' applyNumberFormat="1"'}'
        ' applyAlignment="1">$alignment</xf>';
    _xfs.add(xf);
    return _known[key] = _xfs.length - 1;
  }

  /// Trouve une ligne dans la liste, ou l'ajoute.
  int _index(List<String> list, String value) {
    final index = list.indexOf(value);
    if (index >= 0) return index;
    list.add(value);
    return list.length - 1;
  }

  /// Le fichier « styles.xml » complet.
  String toXml() {
    final formats = _Format.codes.entries
        .map(
          (entry) =>
              '<numFmt numFmtId="${entry.key}" formatCode="${xmlEscape(entry.value)}"/>',
        )
        .join();
    return '$_xmlHead<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        '<numFmts count="${_Format.codes.length}">$formats</numFmts>'
        '<fonts count="${_fonts.length}">${_fonts.join()}</fonts>'
        '<fills count="${_fills.length}">${_fills.join()}</fills>'
        '<borders count="${_borders.length}">${_borders.join()}</borders>'
        '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        '<cellXfs count="${_xfs.length}">${_xfs.join()}</cellXfs>'
        '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        '</styleSheet>';
  }
}

/// La feuille en train d'être remplie : des cases rangées par ligne.
class _Sheet {
  final Map<int, Map<int, String>> _cells = {};
  final Map<int, double> heights = {};

  /// Range une case déjà écrite en XML.
  void _put(int row, int column, String xml) =>
      (_cells[row] ??= {})[column] = xml;

  /// Écrit un texte dans une case.
  void text(int row, int column, String value, int style) => _put(
    row,
    column,
    '<c r="${cellName(column, row)}" s="$style" t="inlineStr"><is>'
    '<t xml:space="preserve">${xmlEscape(value)}</t></is></c>',
  );

  /// Écrit un texte en plusieurs couleurs dans une seule case
  /// (gras, police Inter, taille [size]).
  void richText(
    int row,
    int column,
    List<(String, String)> parts,
    int style, {
    num size = 10,
  }) => _put(
    row,
    column,
    '<c r="${cellName(column, row)}" s="$style" t="inlineStr"><is>'
    '${parts.map((part) => '<r><rPr><rFont val="Inter"/><b/><color rgb="FF${part.$2}"/>'
        '<sz val="$size"/></rPr><t xml:space="preserve">${xmlEscape(part.$1)}</t></r>').join()}'
    '</is></c>',
  );

  /// Écrit un nombre dans une case.
  void number(int row, int column, num value, int style) => _put(
    row,
    column,
    '<c r="${cellName(column, row)}" s="$style"><v>${_raw(value)}</v></c>',
  );

  /// Écrit une formule (avec sa valeur déjà calculée).
  void formula(int row, int column, String formula, num? value, int style) =>
      _put(
        row,
        column,
        '<c r="${cellName(column, row)}" s="$style"><f>$formula</f>'
        '${value == null ? '' : '<v>${_raw(value)}</v>'}</c>',
      );

  /// Une case vide qui garde son style (fond, bord).
  void blank(int row, int column, int style) =>
      _put(row, column, '<c r="${cellName(column, row)}" s="$style"/>');

  /// Toutes les lignes, dans l'ordre, en XML.
  String toXml() {
    final rows = _cells.keys.toSet()..addAll(heights.keys);
    final out = StringBuffer();
    for (final row in rows.toList()..sort()) {
      final height = heights[row];
      out.write(
        '<row r="$row"${height == null ? '' : ' ht="$height" customHeight="1"'}>',
      );
      final cells = _cells[row] ?? const <int, String>{};
      for (final column in cells.keys.toList()..sort()) {
        out.write(cells[column]);
      }
      out.write('</row>');
    }
    return out.toString();
  }

  /// Un nombre écrit pour Excel : « 12500 », « 2.5 ».
  static String _raw(num value) =>
      value is double && value % 1 == 0 && value.isFinite
      ? value.toInt().toString()
      : '$value';
}

/// La lettre d'une colonne : 1 → A, 27 → AA.
String columnLetter(int index) {
  var value = index;
  var letters = '';
  while (value > 0) {
    final rest = (value - 1) % 26;
    letters = String.fromCharCode(65 + rest) + letters;
    value = (value - 1) ~/ 26;
  }
  return letters;
}

/// Le nom d'une case : colonne 2, ligne 5 → « B5 ».
String cellName(int column, int row) => '${columnLetter(column)}$row';

/// Le nombre de jours d'Excel pour une date « 2026-12-22 ».
int? excelDate(Object? value) {
  final match = RegExp(r'^(\d{4})-(\d{2})-(\d{2})').firstMatch('$value');
  if (match == null) return null;
  final day = DateTime.utc(
    int.parse(match[1]!),
    int.parse(match[2]!),
    int.parse(match[3]!),
  );
  return day.difference(DateTime.utc(1899, 12, 30)).inDays;
}

/// Fabrique les octets du classeur Excel d'un rapport.
/// [logo] : l'image PNG du logo (peut manquer).
/// [dataStamp] : « Données du … » quand le rapport vient du téléphone.
Uint8List buildReportXlsx(
  Map<String, dynamic> report, {
  Uint8List? logo,
  String? dataStamp,
}) {
  final styles = _Styles();
  final sheet = _Sheet();
  final merges = <String>[];
  final title = '${report['title'] ?? ''}';
  final period = reportMap(report['period']);
  final sections = reportMaps(report['sections']);
  final groups = reportSummaryGroups(report);
  final hasLogo = logo != null && logo.isNotEmpty;
  // Assez de colonnes pour le plus large tableau, et pour les panneaux
  // (une colonne par chiffre, une colonne vide entre deux panneaux).
  var width = 6;
  for (final section in sections) {
    final count = reportMaps(section['columns']).length;
    if (count > width) width = count;
  }
  final panelColumns = groups.fold<int>(
    groups.isEmpty ? 0 : groups.length - 1,
    (sum, group) => sum + group.items.length,
  );
  if (panelColumns > width) width = panelColumns;
  final last = columnLetter(width);

  // L'en-tête : le logo, puis « PharmaCare » juste à droite (le retrait
  // laisse la place à l'image). Plus de trait sous l'en-tête.
  sheet.heights[1] = 34;
  // Le nom comme sur la page de connexion : « Pharma » orange, « Care »
  // vert, dans la même case (texte riche).
  sheet.richText(
    1,
    1,
    [('Pharma', ReportColors.orange), ('Care', ReportColors.care)],
    styles.of(size: 15, bold: true, indent: hasLogo ? 4 : 0),
    size: 15,
  );

  // Le bloc du titre à gauche, la petite liste à droite.
  final meta = reportMeta(report);
  final metaLabel = styles.of(size: 9.5, color: ReportColors.grey);
  final metaValue = styles.of(size: 9.5, bold: true);
  for (var i = 0; i < meta.length; i++) {
    sheet.text(3 + i, width - 1, meta[i].$1, metaLabel);
    sheet.text(3 + i, width, meta[i].$2, metaValue);
    // Des lignes de même hauteur : la fiche garde des écarts réguliers.
    sheet.heights[3 + i] = 16;
  }
  // Le titre, grand, prend deux lignes fusionnées ; la période vient dessous.
  sheet.text(3, 1, title, styles.of(size: 18, bold: true, font: 'Poppins'));
  if (width > 3) merges.add('${cellName(1, 3)}:${cellName(width - 2, 4)}');
  sheet.text(
    5,
    1,
    '${period['label'] ?? ''}',
    styles.of(
      size: 12,
      bold: true,
      font: 'Poppins',
      color: ReportColors.orange,
    ),
  );
  var row = 3 + meta.length;
  if (dataStamp != null) {
    sheet.text(
      row++,
      width - 1,
      dataStamp,
      styles.of(size: 9.5, italic: true, color: ReportColors.grey),
    );
  }
  row += 1;

  // Les chiffres clés en panneaux : fond bleuté clair, sans bord, titre
  // bleu centré, la valeur en gros et son nom dessous.
  if (groups.isNotEmpty) {
    final panelTitle = styles.of(
      size: 12,
      bold: true,
      color: ReportColors.blue,
      fill: ReportColors.panel,
      center: true,
    );
    final panelValue = styles.of(
      size: 16,
      bold: true,
      fill: ReportColors.panel,
      center: true,
    );
    // Le nom passe à la ligne s'il est long (« Stock en fin de période »).
    final panelLabel = styles.of(
      size: 9,
      color: ReportColors.grey,
      fill: ReportColors.panel,
      center: true,
      wrap: true,
    );
    var column = 1;
    for (final group in groups) {
      final first = column;
      final end = column + group.items.length - 1;
      sheet.text(row, first, group.title, panelTitle);
      for (var c = first + 1; c <= end; c++) {
        sheet.blank(row, c, panelTitle);
      }
      if (end > first) {
        merges.add('${cellName(first, row)}:${cellName(end, row)}');
      }
      for (final item in group.items) {
        final value = reportNum(item['value']);
        if (value == null) {
          sheet.text(row + 1, column, '${item['value'] ?? ''}', panelValue);
        } else {
          sheet.number(
            row + 1,
            column,
            value,
            styles.of(
              size: 16,
              bold: true,
              fill: ReportColors.panel,
              center: true,
              format: value % 1 == 0 ? _Format.integer : _Format.decimal,
            ),
          );
        }
        sheet.text(row + 2, column, '${item['label'] ?? ''}', panelLabel);
        column++;
      }
      column++; // Une colonne blanche entre deux panneaux.
    }
    sheet.heights[row] = 24;
    sheet.heights[row + 1] = 26;
    sheet.heights[row + 2] = 26;
    row += 4;
  }

  // Les tableaux.
  final header = styles.of(
    bold: true,
    color: 'FFFFFF',
    fill: ReportColors.blue,
    indent: 1,
  );
  final headerRight = styles.of(
    bold: true,
    color: 'FFFFFF',
    fill: ReportColors.blue,
    right: true,
    indent: 1,
  );
  const line =
      '<left/><right/><top/><bottom style="thin"><color rgb="FF${ReportColors.border}"/></bottom>';
  for (final section in sections) {
    final columns = reportMaps(section['columns']);
    final rows = reportMaps(section['rows']);
    sheet.text(
      row,
      1,
      '${section['title'] ?? ''}',
      styles.of(size: 14, bold: true, color: ReportColors.forest),
    );
    sheet.heights[row] = 24;
    row++;
    if (rows.isEmpty) {
      // Le bandeau « Aucun … » : fond bleuté clair, texte gris.
      final band = styles.of(
        size: 10.5,
        color: ReportColors.grey,
        fill: ReportColors.panel,
        indent: 1,
      );
      sheet.text(row, 1, '${section['empty'] ?? ''}', band);
      for (var c = 2; c <= width; c++) {
        sheet.blank(row, c, band);
      }
      merges.add('A$row:$last$row');
      sheet.heights[row] = 24;
      row += 3;
      continue;
    }
    for (var i = 0; i < columns.length; i++) {
      final numeric = isNumberType('${columns[i]['type']}');
      sheet.text(
        row,
        i + 1,
        '${columns[i]['label'] ?? ''}',
        numeric ? headerRight : header,
      );
    }
    sheet.heights[row] = 22;
    final first = ++row;
    for (final values in rows) {
      for (var i = 0; i < columns.length; i++) {
        final type = '${columns[i]['type']}';
        final raw = values[columns[i]['key']];
        final number = reportNum(raw);
        if (type == 'date' && excelDate(raw) != null) {
          sheet.number(
            row,
            i + 1,
            excelDate(raw)!,
            styles.of(border: line, format: _Format.date, indent: 1),
          );
        } else if (isNumberType(type) && number != null) {
          sheet.number(
            row,
            i + 1,
            number,
            styles.of(
              border: line,
              format: _numberFormat(type, number),
              right: true,
              indent: 1,
            ),
          );
        } else if (raw == null || '$raw'.isEmpty) {
          sheet.blank(row, i + 1, styles.of(border: line));
        } else {
          sheet.text(row, i + 1, '$raw', styles.of(border: line, indent: 1));
        }
      }
      sheet.heights[row] = 20;
      row++;
    }
    final totals = reportTotals(section);
    if (totals != null) {
      for (var i = 0; i < columns.length; i++) {
        final type = '${columns[i]['type']}';
        final key = columns[i]['key'];
        final value = totals[key];
        final number = reportNum(value);
        final letter = columnLetter(i + 1);
        if ((type == 'quantity' || type == 'money') &&
            totals.containsKey(key)) {
          // Une vraie formule : le total reste juste si on change une ligne.
          sheet.formula(
            row,
            i + 1,
            'SUM($letter$first:$letter${row - 1})',
            number,
            styles.of(
              bold: true,
              fill: ReportColors.panel,
              format: _numberFormat(type, number ?? 0),
              right: true,
              indent: 1,
            ),
          );
        } else if (value is num) {
          sheet.number(
            row,
            i + 1,
            value,
            styles.of(
              bold: true,
              fill: ReportColors.panel,
              format: _Format.integer,
              right: true,
              indent: 1,
            ),
          );
        } else if (value != null) {
          sheet.text(
            row,
            i + 1,
            '$value',
            styles.of(bold: true, fill: ReportColors.panel, indent: 1),
          );
        } else {
          sheet.blank(
            row,
            i + 1,
            styles.of(bold: true, fill: ReportColors.panel),
          );
        }
      }
      sheet.heights[row] = 22;
      row++;
    }
    row += 2;
  }
  row--;

  // Chaque colonne prend la largeur de son texte le plus long (entre 12
  // et 45), comme sur le serveur : plus de « Paracétamol 500 mg ( » coupé.
  final widths = List<int>.filled(width + 1, 12);
  for (final section in sections) {
    final columns = reportMaps(section['columns']);
    for (var i = 0; i < columns.length; i++) {
      final type = '${columns[i]['type'] ?? 'text'}';
      var longest = '${columns[i]['label'] ?? ''}'.length;
      for (final line in reportMaps(section['rows'])) {
        final text = reportCellText(line['${columns[i]['key']}'], type);
        if (text.length > longest) longest = text.length;
      }
      final size = (longest + 5).clamp(12, 45);
      if (size > widths[i + 1]) widths[i + 1] = size;
    }
  }
  // Les panneaux aussi : un grand nombre (16 pt) prend presque deux fois
  // plus de place qu'un petit, sinon Excel écrit « ###### » ; et le titre
  // du panneau doit tenir au-dessus de ses chiffres.
  var at = 1;
  for (final group in groups) {
    final count = group.items.length;
    final share = ((group.title.length * 1.4 + 3) / count).ceil();
    for (final item in group.items) {
      final text = reportCellText(item['value'], 'number');
      final size = (text.length * 1.9 + 3).ceil();
      final need = size > share ? size : share;
      if (need > widths[at]) widths[at] = need;
      at++;
    }
    at++; // La colonne blanche entre deux panneaux.
  }
  final cols = StringBuffer('<cols>');
  for (var i = 1; i <= width; i++) {
    cols.write('<col min="$i" max="$i" width="${widths[i]}" customWidth="1"/>');
  }
  cols.write('</cols>');
  // Le pied de chaque page imprimée : texte gris 9 pt.
  const footerFont = '&"Inter,Regular"&9&K${ReportColors.grey}';
  final footerCode = xmlEscape(
    '&L$footerFont${reportFooterText(report).replaceAll('&', '&&')}'
    '&R${footerFont}Page &P / &N',
  );
  final worksheet =
      '$_xmlHead<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
      'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
      '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
      '<dimension ref="A1:$last$row"/>'
      '<sheetViews><sheetView workbookViewId="0" showGridLines="0"/></sheetViews>'
      '<sheetFormatPr defaultRowHeight="15"/>$cols'
      '<sheetData>${sheet.toXml()}</sheetData>'
      '${merges.isEmpty ? '' : '<mergeCells count="${merges.length}">${merges.map((ref) => '<mergeCell ref="$ref"/>').join()}</mergeCells>'}'
      '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
      '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
      '<headerFooter><oddFooter>$footerCode</oddFooter></headerFooter>'
      '${hasLogo ? '<drawing r:id="rId1"/>' : ''}'
      '</worksheet>';

  var sheetName = title.replaceAll(RegExp(r'[\[\]:*?/\\]'), ' ').trim();
  if (sheetName.isEmpty) sheetName = 'Rapport';
  if (sheetName.length > 31) sheetName = sheetName.substring(0, 31);

  const rels =
      'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
  const package =
      'http://schemas.openxmlformats.org/package/2006/relationships';
  const types = 'application/vnd.openxmlformats-officedocument';
  final zip = ZipWriter()
    ..addText(
      '[Content_Types].xml',
      '$_xmlHead<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
          '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
          '<Default Extension="xml" ContentType="application/xml"/>'
          '<Default Extension="png" ContentType="image/png"/>'
          '<Override PartName="/xl/workbook.xml" ContentType="$types.spreadsheetml.sheet.main+xml"/>'
          '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="$types.spreadsheetml.worksheet+xml"/>'
          '<Override PartName="/xl/styles.xml" ContentType="$types.spreadsheetml.styles+xml"/>'
          '${hasLogo ? '<Override PartName="/xl/drawings/drawing1.xml" ContentType="$types.drawing+xml"/>' : ''}'
          '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
          '</Types>',
    )
    ..addText(
      '_rels/.rels',
      '$_xmlHead<Relationships xmlns="$package">'
          '<Relationship Id="rId1" Type="$rels/officeDocument" Target="xl/workbook.xml"/>'
          '<Relationship Id="rId2" Type="$package/metadata/core-properties" Target="docProps/core.xml"/>'
          '</Relationships>',
    )
    ..addText(
      'docProps/core.xml',
      '$_xmlHead<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
          'xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>${xmlEscape(title)}</dc:title>'
          '<dc:subject>${xmlEscape('${period['label'] ?? ''}')}</dc:subject>'
          '<dc:creator>PharmaCare</dc:creator></cp:coreProperties>',
    )
    ..addText(
      'xl/workbook.xml',
      '$_xmlHead<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
          'xmlns:r="$rels"><sheets><sheet name="${xmlEscape(sheetName)}" sheetId="1" r:id="rId1"/>'
          '</sheets></workbook>',
    )
    ..addText(
      'xl/_rels/workbook.xml.rels',
      '$_xmlHead<Relationships xmlns="$package">'
          '<Relationship Id="rId1" Type="$rels/worksheet" Target="worksheets/sheet1.xml"/>'
          '<Relationship Id="rId2" Type="$rels/styles" Target="styles.xml"/>'
          '</Relationships>',
    )
    ..addText('xl/styles.xml', styles.toXml())
    ..addText('xl/worksheets/sheet1.xml', worksheet);
  if (hasLogo) {
    // 30 points de haut (1 point = 12 700 unités d'Excel).
    const size = 30 * 12700;
    zip
      ..addText(
        'xl/worksheets/_rels/sheet1.xml.rels',
        '$_xmlHead<Relationships xmlns="$package">'
            '<Relationship Id="rId1" Type="$rels/drawing" Target="../drawings/drawing1.xml"/>'
            '</Relationships>',
      )
      ..addText(
        'xl/drawings/drawing1.xml',
        '$_xmlHead<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" '
            'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="$rels">'
            '<xdr:oneCellAnchor><xdr:from><xdr:col>0</xdr:col><xdr:colOff>38100</xdr:colOff>'
            '<xdr:row>0</xdr:row><xdr:rowOff>38100</xdr:rowOff></xdr:from>'
            '<xdr:ext cx="$size" cy="$size"/><xdr:pic><xdr:nvPicPr>'
            '<xdr:cNvPr id="2" name="Logo PharmaCare"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr>'
            '</xdr:nvPicPr><xdr:blipFill><a:blip r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch>'
            '</xdr:blipFill><xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="$size" cy="$size"/></a:xfrm>'
            '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/>'
            '</xdr:oneCellAnchor></xdr:wsDr>',
      )
      ..addText(
        'xl/drawings/_rels/drawing1.xml.rels',
        '$_xmlHead<Relationships xmlns="$package">'
            '<Relationship Id="rId1" Type="$rels/image" Target="../media/logo.png"/>'
            '</Relationships>',
      )
      ..addBytes('xl/media/logo.png', logo, compress: false);
  }
  return zip.toBytes();
}

/// Le format d'un chiffre : argent en FCFA, sinon entier ou à virgule.
int _numberFormat(String type, num value) {
  if (type == 'money') return _Format.money;
  if (type == 'quantity' && value % 1 != 0) return _Format.decimal;
  return _Format.integer;
}
