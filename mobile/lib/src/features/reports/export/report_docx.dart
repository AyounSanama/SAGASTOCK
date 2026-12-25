// Le rapport en document Word (.docx), écrit à la main comme sur le site.
// Un .docx est une boîte ZIP de petits fichiers XML. A4 paysage, selon le
// modèle du porteur : logo, titre et période à gauche, petite liste à droite,
// panneaux de chiffres clés, tableaux sobres, pied gris « Page X / N ».
import 'dart:typed_data';

import 'report_text.dart';
import 'zip_writer.dart';

/// Les noms d'espaces XML dont Word a besoin.
const _ns =
    'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
    'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
    'xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" '
    'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
    'xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"';

/// La première ligne de chaque fichier XML.
const _xmlHead = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

/// Fabrique les octets du document Word d'un rapport.
/// [logo] : l'image PNG du logo (peut manquer).
/// [dataStamp] : « Données du … » quand le rapport vient du téléphone.
Uint8List buildReportDocx(
  Map<String, dynamic> report, {
  Uint8List? logo,
  String? dataStamp,
}) {
  final hasLogo = logo != null && logo.isNotEmpty;
  final title = '${report['title'] ?? ''}';
  final body = StringBuffer();

  // Le bloc du titre : à gauche le titre et la période, à droite la petite
  // liste Organisation / Structure / Type / Édité par / Édité le.
  final meta = StringBuffer(
    '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/>$_noBorders'
    '<w:tblLayout w:type="fixed"/><w:tblCellMar><w:top w:w="10" w:type="dxa"/>'
    '<w:left w:w="0" w:type="dxa"/><w:bottom w:w="10" w:type="dxa"/>'
    '<w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr>'
    '<w:tblGrid><w:gridCol w:w="1500"/><w:gridCol w:w="3398"/></w:tblGrid>',
  );
  for (final (label, value) in reportMeta(report)) {
    meta.write(
      '<w:tr><w:tc><w:tcPr><w:tcW w:w="1500" w:type="dxa"/></w:tcPr>'
      '${_p(label, size: 19, color: ReportColors.grey, after: 0)}</w:tc>'
      '<w:tc><w:tcPr><w:tcW w:w="3398" w:type="dxa"/></w:tcPr>'
      '${_p(value, size: 19, bold: true, after: 0)}</w:tc></w:tr>',
    );
  }
  meta.write('</w:tbl>');
  final stamp = dataStamp == null
      ? _p('', size: 18, after: 0)
      : _p(
          dataStamp,
          size: 19,
          italic: true,
          color: ReportColors.grey,
          before: 60,
          after: 0,
        );
  body.write(
    '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/>$_noBorders'
    '<w:tblLayout w:type="fixed"/><w:tblCellMar><w:left w:w="0" w:type="dxa"/>'
    '<w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr>'
    '<w:tblGrid><w:gridCol w:w="10500"/><w:gridCol w:w="4898"/></w:tblGrid><w:tr>'
    '<w:tc><w:tcPr><w:tcW w:w="10500" w:type="dxa"/></w:tcPr>'
    '${_p(title, size: 36, bold: true, font: 'Poppins', after: 0)}'
    '${_p('${reportMap(report['period'])['label'] ?? ''}', size: 24, bold: true, font: 'Poppins', color: ReportColors.orange, after: 0)}'
    '</w:tc><w:tc><w:tcPr><w:tcW w:w="4898" w:type="dxa"/></w:tcPr>'
    '$meta$stamp</w:tc></w:tr></w:tbl>',
  );

  // Les chiffres clés, en panneaux.
  final groups = reportSummaryGroups(report);
  if (groups.isNotEmpty) body.write(_panels(groups));

  for (final section in reportMaps(report['sections'])) {
    body.write(
      _p(
        '${section['title'] ?? ''}',
        size: 28,
        bold: true,
        color: ReportColors.forest,
        before: 300,
        after: 100,
      ),
    );
    if (reportMaps(section['rows']).isEmpty) {
      body.write(_emptyBand('${section['empty'] ?? ''}'));
      continue;
    }
    body.write(_table(section));
  }

  // L'en-tête : le logo et « PharmaCare », sans trait.
  final header =
      '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/>$_noBorders'
      '<w:tblLayout w:type="fixed"/><w:tblCellMar><w:left w:w="0" w:type="dxa"/>'
      '<w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr>'
      '<w:tblGrid><w:gridCol w:w="700"/><w:gridCol w:w="14698"/></w:tblGrid><w:tr>'
      '<w:tc><w:tcPr><w:tcW w:w="700" w:type="dxa"/><w:vAlign w:val="center"/>'
      '</w:tcPr><w:p><w:pPr><w:spacing w:after="0"/></w:pPr>'
      '${hasLogo ? _image() : ''}</w:p></w:tc>'
      '<w:tc><w:tcPr><w:tcW w:w="14698" w:type="dxa"/><w:vAlign w:val="center"/></w:tcPr>'
      // Le nom comme sur la page de connexion : « Pharma » orange, « Care » vert.
      '<w:p><w:pPr><w:spacing w:before="0" w:after="0"/></w:pPr>'
      '${_run('Pharma', size: 30, bold: true, font: 'Inter', color: ReportColors.orange)}'
      '${_run('Care', size: 30, bold: true, font: 'Inter', color: ReportColors.care)}</w:p></w:tc>'
      '</w:tr></w:tbl>${_p('', size: 18, after: 0)}';

  // Le pied : un simple texte gris 9 pt, « Page X / N » à droite.
  const grey =
      '<w:rPr><w:color w:val="${ReportColors.grey}"/><w:sz w:val="18"/></w:rPr>';
  // Une case que Word remplit seul : le numéro de la page.
  String field(String code) =>
      '<w:r>$grey<w:fldChar w:fldCharType="begin"/></w:r>'
      '<w:r>$grey<w:instrText xml:space="preserve"> $code </w:instrText></w:r>'
      '<w:r>$grey<w:fldChar w:fldCharType="separate"/></w:r>'
      '<w:r>$grey<w:t>1</w:t></w:r>'
      '<w:r>$grey<w:fldChar w:fldCharType="end"/></w:r>';
  final footer =
      '<w:p><w:pPr><w:tabs><w:tab w:val="right" w:pos="15398"/></w:tabs>'
      '<w:spacing w:before="0" w:after="0"/></w:pPr>'
      '${_run(reportFooterText, size: 18, color: ReportColors.grey)}'
      '<w:r>$grey<w:tab/><w:t xml:space="preserve">Page </w:t></w:r>'
      '${field('PAGE')}'
      '<w:r>$grey<w:t xml:space="preserve"> / </w:t></w:r>'
      '${field('NUMPAGES')}</w:p>';

  final document =
      '$_xmlHead<w:document $_ns><w:body>$body'
      '<w:sectPr><w:headerReference w:type="default" r:id="rIdHeader"/>'
      '<w:footerReference w:type="default" r:id="rIdFooter"/>'
      '<w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/>'
      '<w:pgMar w:top="1300" w:right="720" w:bottom="1000" w:left="720" '
      'w:header="400" w:footer="300" w:gutter="0"/></w:sectPr>'
      '</w:body></w:document>';

  const rels =
      'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
  const types =
      'application/vnd.openxmlformats-officedocument.wordprocessingml';
  final zip = ZipWriter()
    ..addText(
      '[Content_Types].xml',
      '$_xmlHead<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
          '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
          '<Default Extension="xml" ContentType="application/xml"/>'
          '<Default Extension="png" ContentType="image/png"/>'
          '<Override PartName="/word/document.xml" ContentType="$types.document.main+xml"/>'
          '<Override PartName="/word/fontTable.xml" ContentType="$types.fontTable+xml"/>'
          '<Override PartName="/word/styles.xml" ContentType="$types.styles+xml"/>'
          '<Override PartName="/word/header1.xml" ContentType="$types.header+xml"/>'
          '<Override PartName="/word/footer1.xml" ContentType="$types.footer+xml"/>'
          '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
          '</Types>',
    )
    ..addText(
      '_rels/.rels',
      '$_xmlHead<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
          '<Relationship Id="rId1" Type="$rels/officeDocument" Target="word/document.xml"/>'
          '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
          '</Relationships>',
    )
    ..addText(
      'docProps/core.xml',
      '$_xmlHead<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
          'xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>${xmlEscape(title)}</dc:title>'
          '<dc:creator>PharmaCare</dc:creator></cp:coreProperties>',
    )
    ..addText(
      'word/_rels/document.xml.rels',
      '$_xmlHead<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
          '<Relationship Id="rIdStyles" Type="$rels/styles" Target="styles.xml"/>'
          '<Relationship Id="rIdFonts" Type="$rels/fontTable" Target="fontTable.xml"/>'
          '<Relationship Id="rIdHeader" Type="$rels/header" Target="header1.xml"/>'
          '<Relationship Id="rIdFooter" Type="$rels/footer" Target="footer1.xml"/>'
          '</Relationships>',
    )
    ..addText(
      'word/_rels/header1.xml.rels',
      '$_xmlHead<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
          '${hasLogo ? '<Relationship Id="rIdLogo" Type="$rels/image" Target="media/logo.png"/>' : ''}'
          '</Relationships>',
    )
    ..addText(
      'word/styles.xml',
      '$_xmlHead<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
          '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Inter" w:hAnsi="Inter" w:cs="Arial"/>'
          '<w:color w:val="${ReportColors.ink}"/><w:sz w:val="21"/><w:lang w:val="fr-FR"/></w:rPr>'
          '</w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="80" w:line="259" w:lineRule="auto"/>'
          '</w:pPr></w:pPrDefault></w:docDefaults></w:styles>',
    )
    // Si Inter ou Poppins manquent, Word prend une police simple (Arial).
    ..addText(
      'word/fontTable.xml',
      '$_xmlHead<w:fonts xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
          '<w:font w:name="Inter"><w:altName w:val="Arial"/><w:panose1 w:val="020B0502030000000004"/>'
          '<w:charset w:val="00"/><w:family w:val="swiss"/><w:pitch w:val="variable"/></w:font>'
          '<w:font w:name="Poppins"><w:altName w:val="Arial"/><w:panose1 w:val="00000800000000000000"/>'
          '<w:charset w:val="00"/><w:family w:val="swiss"/><w:pitch w:val="variable"/></w:font>'
          '</w:fonts>',
    )
    ..addText('word/document.xml', document)
    ..addText('word/header1.xml', '$_xmlHead<w:hdr $_ns>$header</w:hdr>')
    ..addText('word/footer1.xml', '$_xmlHead<w:ftr $_ns>$footer</w:ftr>');
  if (hasLogo) zip.addBytes('word/media/logo.png', logo, compress: false);
  return zip.toBytes();
}

/// Un tableau sans aucun trait.
const _noBorders =
    '<w:tblBorders><w:top w:val="nil"/><w:left w:val="nil"/>'
    '<w:bottom w:val="nil"/><w:right w:val="nil"/><w:insideH w:val="nil"/>'
    '<w:insideV w:val="nil"/></w:tblBorders>';

/// Une fine ligne grise de tableau.
const _thin = 'w:val="single" w:sz="4" w:color="${ReportColors.border}"';

/// La largeur utile d'une page (A4 couchée moins les marges), en vingtièmes de point.
const _pageWidth = 15398;

/// L'espace blanc entre deux panneaux.
const _panelGap = 280;

/// Les chiffres clés en panneaux côte à côte : fond bleuté clair, sans bord,
/// titre bleu centré, puis chaque valeur en gros avec son nom dessous.
String _panels(List<ReportSummaryGroup> groups) {
  final count = groups.fold<int>(0, (sum, group) => sum + group.items.length);
  final free = _pageWidth - _panelGap * (groups.length - 1);
  final widths = [
    for (final group in groups) free * group.items.length ~/ count,
  ];
  final grid = StringBuffer();
  final cells = StringBuffer();
  for (var g = 0; g < groups.length; g++) {
    if (g > 0) {
      grid.write('<w:gridCol w:w="$_panelGap"/>');
      cells.write(
        '<w:tc><w:tcPr><w:tcW w:w="$_panelGap" w:type="dxa"/></w:tcPr>'
        '${_p('', size: 18, after: 0)}</w:tc>',
      );
    }
    grid.write('<w:gridCol w:w="${widths[g]}"/>');
    final items = groups[g].items;
    final itemWidth = widths[g] ~/ items.length;
    final inner = StringBuffer(
      '<w:tbl><w:tblPr><w:tblW w:w="${widths[g]}" w:type="dxa"/>$_noBorders'
      '<w:tblLayout w:type="fixed"/><w:tblCellMar><w:left w:w="40" w:type="dxa"/>'
      '<w:right w:w="40" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>'
      '${'<w:gridCol w:w="$itemWidth"/>' * items.length}</w:tblGrid><w:tr>',
    );
    for (final item in items) {
      inner.write(
        '<w:tc><w:tcPr><w:tcW w:w="$itemWidth" w:type="dxa"/>'
        '<w:shd w:val="clear" w:color="auto" w:fill="${ReportColors.panel}"/></w:tcPr>'
        '${_p(reportValueText(item), size: 32, bold: true, align: 'center', after: 0)}'
        '${_p('${item['label'] ?? ''}', size: 18, color: ReportColors.grey, align: 'center', after: 120)}'
        '</w:tc>',
      );
    }
    inner.write('</w:tr></w:tbl>');
    cells.write(
      '<w:tc><w:tcPr><w:tcW w:w="${widths[g]}" w:type="dxa"/>'
      '<w:shd w:val="clear" w:color="auto" w:fill="${ReportColors.panel}"/></w:tcPr>'
      '${_p(groups[g].title, size: 24, bold: true, color: ReportColors.blue, align: 'center', before: 60, after: 40)}'
      '$inner${_p('', size: 18, after: 0)}</w:tc>',
    );
  }
  return '<w:p><w:pPr><w:spacing w:before="0" w:after="200"/></w:pPr></w:p>'
      '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/>$_noBorders'
      '<w:tblLayout w:type="fixed"/><w:tblCellMar><w:left w:w="0" w:type="dxa"/>'
      '<w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr>'
      '<w:tblGrid>$grid</w:tblGrid><w:tr>$cells</w:tr></w:tbl>';
}

/// Le bandeau « Aucun … » : fond bleuté clair, texte gris 10,5 pt.
String _emptyBand(String text) =>
    '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/>$_noBorders'
    '<w:tblCellMar><w:top w:w="110" w:type="dxa"/><w:left w:w="200" w:type="dxa"/>'
    '<w:bottom w:w="110" w:type="dxa"/><w:right w:w="200" w:type="dxa"/>'
    '</w:tblCellMar></w:tblPr><w:tr><w:tc><w:tcPr>'
    '<w:shd w:val="clear" w:color="auto" w:fill="${ReportColors.panel}"/></w:tcPr>'
    '${_p(text, size: 21, color: ReportColors.grey, after: 0)}</w:tc></w:tr></w:tbl>';

/// Un tableau de données : en-tête Bleu Soin, une fine ligne grise sous
/// chaque rangée (aucun trait vertical), ligne « Total » sur fond clair.
String _table(Map<String, dynamic> section) {
  final columns = reportMaps(section['columns']);
  final xml = StringBuffer(
    '<w:tbl><w:tblPr><w:tblW w:w="$_pageWidth" w:type="dxa"/><w:tblBorders>'
    '<w:top w:val="nil"/><w:left w:val="nil"/><w:bottom $_thin/>'
    '<w:right w:val="nil"/><w:insideH $_thin/><w:insideV w:val="nil"/>'
    '</w:tblBorders><w:tblCellMar><w:top w:w="100" w:type="dxa"/>'
    '<w:left w:w="200" w:type="dxa"/><w:bottom w:w="100" w:type="dxa"/>'
    '<w:right w:w="200" w:type="dxa"/></w:tblCellMar></w:tblPr>'
    '<w:tr><w:trPr><w:tblHeader/></w:trPr>',
  );
  for (final column in columns) {
    xml.write(
      '<w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" '
      'w:fill="${ReportColors.blue}"/><w:vAlign w:val="center"/></w:tcPr>'
      '${_p('${column['label'] ?? ''}', size: 20, bold: true, color: 'FFFFFF', after: 0, align: _align(column))}</w:tc>',
    );
  }
  xml.write('</w:tr>');
  for (final row in reportMaps(section['rows'])) {
    xml.write('<w:tr><w:trPr><w:cantSplit/></w:trPr>');
    for (final column in columns) {
      final text = reportCellText(row[column['key']], '${column['type']}');
      xml.write(
        '<w:tc><w:tcPr><w:vAlign w:val="center"/></w:tcPr>'
        '${_p(text, size: 20, after: 0, align: _align(column))}</w:tc>',
      );
    }
    xml.write('</w:tr>');
  }
  final totals = reportTotals(section);
  if (totals != null) {
    xml.write('<w:tr><w:trPr><w:cantSplit/></w:trPr>');
    for (final column in columns) {
      final text = reportTotalText(totals[column['key']], '${column['type']}');
      xml.write(
        '<w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" '
        'w:fill="${ReportColors.panel}"/><w:vAlign w:val="center"/></w:tcPr>'
        '${_p(text, size: 20, bold: true, after: 0, align: _align(column))}</w:tc>',
      );
    }
    xml.write('</w:tr>');
  }
  xml.write('</w:tbl>');
  return xml.toString();
}

/// Les chiffres à droite, le texte à gauche.
String _align(Map<String, dynamic> column) =>
    isNumberType('${column['type']}') ? 'right' : 'left';

/// Un paragraphe Word.
String _p(
  String text, {
  int? size,
  String? font,
  bool bold = false,
  bool italic = false,
  String? color,
  int before = 0,
  int after = 80,
  String? align,
}) {
  final pPr =
      '<w:pPr><w:spacing w:before="$before" w:after="$after"/>'
      '${align == null ? '' : '<w:jc w:val="$align"/>'}</w:pPr>';
  final run = text.isEmpty
      ? ''
      : _run(
          text,
          size: size,
          font: font,
          bold: bold,
          italic: italic,
          color: color,
        );
  return '<w:p>$pPr$run</w:p>';
}

/// Un morceau de texte Word avec son style.
String _run(
  String text, {
  int? size,
  String? font,
  bool bold = false,
  bool italic = false,
  String? color,
}) {
  final rPr =
      '${font == null ? '' : '<w:rFonts w:ascii="$font" w:hAnsi="$font"/>'}'
      '${bold ? '<w:b/>' : ''}${italic ? '<w:i/>' : ''}'
      '${color == null ? '' : '<w:color w:val="$color"/>'}'
      '${size == null ? '' : '<w:sz w:val="$size"/>'}';
  return '<w:r><w:rPr>$rPr</w:rPr><w:t xml:space="preserve">'
      '${xmlEscape(text)}</w:t></w:r>';
}

/// Le logo dans l'en-tête Word : 30 points de haut, comme dans tous les fichiers.
String _image() {
  const size = 381000;
  return '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0">'
      '<wp:extent cx="$size" cy="$size"/><wp:docPr id="1" name="Logo PharmaCare"/>'
      '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
      '<pic:pic><pic:nvPicPr><pic:cNvPr id="1" name="logo.png"/><pic:cNvPicPr/></pic:nvPicPr>'
      '<pic:blipFill><a:blip r:embed="rIdLogo"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
      '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="$size" cy="$size"/></a:xfrm>'
      '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic>'
      '</a:graphicData></a:graphic></wp:inline></w:drawing></w:r>';
}
