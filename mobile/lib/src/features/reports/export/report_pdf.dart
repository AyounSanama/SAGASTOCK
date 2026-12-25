// Le rapport en PDF, écrit à la main (PDF 1.4), sans rien télécharger.
// On utilise les polices déjà connues de tous les lecteurs PDF
// (Helvetica). A4 paysage, selon le modèle du porteur : logo, titre et
// petite liste, panneaux de chiffres clés, tableaux sobres (l'en-tête bleu
// revient sur chaque page) et pied gris « Page X / N ».
import 'dart:convert';
import 'dart:io' show ZLibCodec;
import 'dart:math' as math;
import 'dart:typed_data';

import 'png_image.dart';
import 'report_text.dart';

/// La largeur d'une page A4 couchée, en points.
const _pageWidth = 842.0;

/// La hauteur d'une page A4 couchée, en points.
const _pageHeight = 595.0;

/// La marge à gauche et à droite.
const _margin = 40.0;

/// Le bas de la zone où l'on écrit (au-dessus du pied).
const _bottom = 44.0;

/// Le haut de la zone où l'on écrit (sous l'en-tête).
const _top = 512.0;

/// L'espace entre deux lignes d'un même texte (en nombre de fois sa taille).
const _leading = 1.25;

/// La largeur utile d'une page.
const _usable = _pageWidth - 2 * _margin;

/// Fabrique les octets du PDF d'un rapport.
/// [logo] : l'image PNG du logo (peut manquer : on écrit alors le nom seul).
/// [dataStamp] : « Données du … » quand le rapport vient du téléphone.
Uint8List buildReportPdf(
  Map<String, dynamic> report, {
  Uint8List? logo,
  String? dataStamp,
}) {
  final image = logo == null || logo.isEmpty ? null : decodePng(logo);
  final layout = _Layout(report, hasLogo: image != null);
  layout.build(dataStamp);
  return _assemble(report, layout.pages, image);
}

/// Une couleur « 4872C9 » écrite pour le PDF (« 0.282 0.447 0.788 »).
String _rgb(String hex) {
  final value = int.parse(hex, radix: 16);
  // Le rouge, le vert ou le bleu, entre 0 et 1.
  String part(int shift) =>
      (((value >> shift) & 0xFF) / 255).toStringAsFixed(3);
  return '${part(16)} ${part(8)} ${part(0)}';
}

/// Un nombre court pour le PDF (« 12.5 »).
String _n(double value) {
  final text = value.toStringAsFixed(2);
  return text.replaceAll(RegExp(r'\.?0+$'), '');
}

/// La taille du texte dans les tableaux, et l'espace à gauche et à droite.
const _cellSize = 10.0;
const _cellPad = 10.0;

/// Les trois polices : normale, grasse, penchée.
enum _Font { regular, bold, italic }

/// Range les morceaux du rapport sur les pages, l'un sous l'autre.
class _Layout {
  _Layout(this.report, {required this.hasLogo});

  final Map<String, dynamic> report;
  final bool hasLogo;

  /// Les dessins de chaque page.
  final List<StringBuffer> pages = [];

  /// Où l'on écrit maintenant (en partant du bas de la page).
  double y = _top;

  /// La page en cours.
  StringBuffer get _page => pages.last;

  /// Fait tout le rapport.
  void build(String? dataStamp) {
    _newPage();
    // À gauche : le titre et la période.
    final top = y;
    final title = wrapText(
      '${report['title'] ?? ''}',
      _usable - 290,
      18,
      bold: true,
    );
    _lines(title, _margin, top - 18, 18, _Font.bold, ReportColors.ink);
    final under = (title.length - 1) * 18 * _leading;
    _text(
      '${reportMap(report['period'])['label'] ?? ''}',
      _margin,
      top - 36 - under,
      12,
      _Font.bold,
      ReportColors.orange,
    );
    // À droite : Organisation, Structure, Type, Édité par, Édité le.
    const metaX = _pageWidth - _margin - 270;
    var metaY = top - 9;
    for (final (label, value) in reportMeta(report)) {
      _text(label, metaX, metaY, 9.5, _Font.regular, ReportColors.grey);
      // Un nom long passe à la ligne : il n'est jamais coupé.
      final lines = wrapText(value, 190, 9.5, bold: true);
      _lines(lines, metaX + 80, metaY, 9.5, _Font.bold, ReportColors.ink);
      metaY -= 14 + (lines.length - 1) * 9.5 * _leading;
    }
    if (dataStamp != null) {
      _text(dataStamp, metaX, metaY - 2, 9.5, _Font.italic, ReportColors.grey);
      metaY -= 16;
    }
    y = math.min(metaY, top - 36 - under) - 10;
    _panels(reportSummaryGroups(report));
    for (final section in reportMaps(report['sections'])) {
      _section(section);
    }
  }

  /// Commence une nouvelle page, avec le logo et « PharmaCare » en haut.
  void _newPage() {
    pages.add(StringBuffer());
    const top = _pageHeight - _margin;
    var x = _margin;
    if (hasLogo) {
      // 30 points de haut, comme dans tous les fichiers.
      _page.write('q 30 0 0 30 ${_n(_margin)} ${_n(top - 28)} cm /Logo Do Q\n');
      x += 36;
    }
    // Le nom comme sur la page de connexion : « Pharma » orange, « Care » vert.
    _text('Pharma', x, top - 18, 15, _Font.bold, ReportColors.orange);
    _text(
      'Care',
      x + textWidth('Pharma', 15, bold: true),
      top - 18,
      15,
      _Font.bold,
      ReportColors.care,
    );
    y = top - 50;
  }

  /// Passe à la page suivante s'il ne reste pas [height] points de place.
  bool _ensure(double height) {
    if (y - height >= _bottom) return false;
    _newPage();
    return true;
  }

  /// Les chiffres clés en panneaux côte à côte : fond bleuté clair, sans
  /// bord, titre bleu centré, puis la valeur en gros et son nom dessous.
  void _panels(List<ReportSummaryGroup> groups) {
    if (groups.isEmpty) return;
    const gap = 14.0;
    final count = groups.fold<int>(0, (sum, group) => sum + group.items.length);
    final free = _usable - gap * (groups.length - 1);
    // Un nom long prend deux lignes : le panneau devient un peu plus haut.
    final names = [
      for (final group in groups)
        for (final item in group.items)
          wrapText('${item['label'] ?? ''}', free / count - 8, 9),
    ];
    final most = names.fold<int>(
      1,
      (most, name) => math.max(most, name.length),
    );
    final height = 66.0 + (most - 1) * 9 * _leading;
    _ensure(height + 10);
    var next = 0;
    var x = _margin;
    for (final group in groups) {
      final width = free * group.items.length / count;
      _rect(x, y - height, width, height, ReportColors.panel);
      _textCenter(
        group.title,
        x + width / 2,
        y - 17,
        12,
        _Font.bold,
        ReportColors.blue,
      );
      final cell = width / group.items.length;
      for (var i = 0; i < group.items.length; i++) {
        final center = x + cell * i + cell / 2;
        _textCenter(
          _fit(reportValueText(group.items[i]), cell - 8, 16, _Font.bold),
          center,
          y - 40,
          16,
          _Font.bold,
          ReportColors.ink,
        );
        final name = names[next++];
        for (var line = 0; line < name.length; line++) {
          _textCenter(
            name[line],
            center,
            y - 56 - line * 9 * _leading,
            9,
            _Font.regular,
            ReportColors.grey,
          );
        }
      }
      x += width + gap;
    }
    y -= height + 8;
  }

  /// Un tableau du rapport, avec son titre Vert Forêt.
  void _section(Map<String, dynamic> section) {
    final columns = reportMaps(section['columns']);
    final rows = reportMaps(section['rows']);
    _ensure(26 + 20 + 20);
    y -= 12;
    _text(
      '${section['title'] ?? ''}',
      _margin,
      y - 14,
      14,
      _Font.bold,
      ReportColors.forest,
    );
    y -= 24;
    if (rows.isEmpty || columns.isEmpty) {
      // Le bandeau « Aucun … » : fond bleuté clair, texte gris.
      final lines = wrapText('${section['empty'] ?? ''}', _usable - 24, 10.5);
      final height = 26 + (lines.length - 1) * 10.5 * _leading;
      _rect(_margin, y - height, _usable, height, ReportColors.panel);
      _lines(
        lines,
        _margin + 12,
        y - 17,
        10.5,
        _Font.regular,
        ReportColors.grey,
      );
      y -= height + 4;
      return;
    }
    final widths = _widths(columns, rows, reportTotals(section));
    _headerRow(columns, widths);
    final totals = reportTotals(section);
    final totalCells = totals == null
        ? null
        : _wrapCells(
            [
              for (final column in columns)
                reportTotalText(totals[column['key']], '${column['type']}'),
            ],
            widths,
            _Font.bold,
          );
    for (var index = 0; index < rows.length; index++) {
      final cells = _wrapCells(
        [
          for (final column in columns)
            reportCellText(rows[index][column['key']], '${column['type']}'),
        ],
        widths,
        _Font.regular,
      );
      final rowHeight = _rowHeight(cells);
      // La dernière ligne reste avec la ligne Total (jamais seule en haut).
      final need = index == rows.length - 1 && totalCells != null
          ? rowHeight + _rowHeight(totalCells)
          : rowHeight;
      if (_ensure(need)) _headerRow(columns, widths);
      _cells(columns, widths, cells, _Font.regular, rowHeight);
      // Une fine ligne grise sous chaque rangée.
      _page.write(
        '${_rgb(ReportColors.border)} RG 0.6 w ${_n(_margin)} ${_n(y - rowHeight)} m '
        '${_n(_pageWidth - _margin)} ${_n(y - rowHeight)} l S\n',
      );
      y -= rowHeight;
    }
    if (totalCells != null) {
      final rowHeight = _rowHeight(totalCells);
      if (_ensure(rowHeight)) _headerRow(columns, widths);
      _rect(_margin, y - rowHeight, _usable, rowHeight, ReportColors.panel);
      _cells(columns, widths, totalCells, _Font.bold, rowHeight);
      y -= rowHeight;
    }
    y -= 6;
  }

  /// La ligne bleue des noms de colonnes.
  void _headerRow(List<Map<String, dynamic>> columns, List<double> widths) {
    final cells = _wrapCells(
      [for (final column in columns) '${column['label'] ?? ''}'],
      widths,
      _Font.bold,
    );
    final height = _rowHeight(cells);
    _rect(_margin, y - height, _usable, height, ReportColors.blue);
    _cells(columns, widths, cells, _Font.bold, height, color: 'FFFFFF');
    y -= height;
  }

  /// Coupe chaque case en lignes qui tiennent dans sa colonne.
  List<List<String>> _wrapCells(
    List<String> texts,
    List<double> widths,
    _Font font,
  ) => [
    for (var i = 0; i < texts.length; i++)
      wrapText(
        texts[i],
        widths[i] - 2 * _cellPad,
        _cellSize,
        bold: font == _Font.bold,
      ),
  ];

  /// La hauteur d'une rangée : celle de sa case qui a le plus de lignes.
  double _rowHeight(List<List<String>> cells) {
    final most = cells.fold<int>(
      1,
      (most, cell) => math.max(most, cell.length),
    );
    return 22 + (most - 1) * _cellSize * _leading;
  }

  /// Écrit une rangée de cases. Les chiffres sont alignés à droite.
  void _cells(
    List<Map<String, dynamic>> columns,
    List<double> widths,
    List<List<String>> cells,
    _Font font,
    double height, {
    String color = ReportColors.ink,
  }) {
    const size = _cellSize;
    const pad = _cellPad;
    var x = _margin;
    for (var i = 0; i < columns.length; i++) {
      final lines = cells[i];
      // Le bloc de lignes est centré en hauteur dans la rangée.
      final first =
          y - height / 2 - size / 3 + (lines.length - 1) * size * _leading / 2;
      if (isNumberType('${columns[i]['type']}')) {
        for (var line = 0; line < lines.length; line++) {
          _textRight(
            lines[line],
            x + widths[i] - pad,
            first - line * size * _leading,
            size,
            font,
            color,
          );
        }
      } else {
        _lines(lines, x + pad, first, size, font, color);
      }
      x += widths[i];
    }
  }

  /// La largeur de chaque colonne, mesurée sur son texte le plus long :
  /// un montant ou une date n'est jamais coupé. La place qui reste est
  /// partagée ; s'il en manque, seules les colonnes de texte rétrécissent.
  List<double> _widths(
    List<Map<String, dynamic>> columns,
    List<Map<String, dynamic>> rows,
    Map<String, dynamic>? totals,
  ) {
    const size = 10.0;
    const pads = 21.0;
    final widths = <double>[];
    for (final column in columns) {
      final type = '${column['type']}';
      var need = textWidth('${column['label'] ?? ''}', size, bold: true);
      for (final row in rows) {
        final text = reportCellText(row[column['key']], type);
        need = math.max(need, textWidth(text, size, bold: false));
      }
      final total = reportTotalText(totals?[column['key']], type);
      need = math.max(need, textWidth(total, size, bold: true));
      widths.add(need + pads);
    }
    final sum = widths.fold<double>(0, (total, value) => total + value);
    if (sum <= _usable) {
      return [for (final width in widths) width * _usable / sum];
    }
    // Trop large : les chiffres et les dates gardent leur place.
    bool shrinks(int i) => '${columns[i]['type']}' == 'text';
    var fixed = 0.0;
    for (var i = 0; i < widths.length; i++) {
      if (!shrinks(i)) fixed += widths[i];
    }
    final text = sum - fixed;
    if (text <= 0 || fixed >= _usable * .85) {
      return [for (final width in widths) width * _usable / sum];
    }
    // Un texte court (une référence) garde sa largeur ; ce sont les plus
    // longs (un motif) qui passent à la ligne.
    final order = [
      for (var i = 0; i < widths.length; i++)
        if (shrinks(i)) i,
    ]..sort((a, b) => widths[a].compareTo(widths[b]));
    var room = _usable - fixed;
    for (var k = 0; k < order.length; k++) {
      widths[order[k]] = math.min(widths[order[k]], room / (order.length - k));
      room -= widths[order[k]];
    }
    return widths;
  }

  /// Écrit un texte centré sur [center].
  void _textCenter(
    String text,
    double center,
    double y,
    double size,
    _Font font,
    String color,
  ) => _text(
    text,
    center - textWidth(text, size, bold: font == _Font.bold) / 2,
    y,
    size,
    font,
    color,
  );

  /// Écrit plusieurs lignes l'une sous l'autre, à partir de la gauche.
  void _lines(
    List<String> lines,
    double x,
    double y,
    double size,
    _Font font,
    String color,
  ) {
    for (var i = 0; i < lines.length; i++) {
      _text(lines[i], x, y - i * size * _leading, size, font, color);
    }
  }

  /// Un rectangle plein de couleur.
  void _rect(double x, double y, double width, double height, String color) =>
      _page.write(
        '${_rgb(color)} rg ${_n(x)} ${_n(y)} ${_n(width)} ${_n(height)} re f\n',
      );

  /// Écrit un texte à partir de la gauche.
  void _text(
    String text,
    double x,
    double y,
    double size,
    _Font font,
    String color,
  ) {
    if (text.isEmpty) return;
    _page.write(
      'BT /F${font.index + 1} ${_n(size)} Tf ${_rgb(color)} rg '
      '${_n(x)} ${_n(y)} Td ${pdfString(text)} Tj ET\n',
    );
  }

  /// Écrit un texte qui finit à [right] (aligné à droite).
  void _textRight(
    String text,
    double right,
    double y,
    double size,
    _Font font,
    String color,
  ) => _text(
    text,
    right - textWidth(text, size, bold: font == _Font.bold),
    y,
    size,
    font,
    color,
  );

  /// Coupe un nombre trop long et met « … » au bout (seulement les chiffres clés).
  String _fit(String text, double width, double size, _Font font) {
    final bold = font == _Font.bold;
    if (textWidth(text, size, bold: bold) <= width) return text;
    var cut = text;
    while (cut.isNotEmpty && textWidth('$cut…', size, bold: bold) > width) {
      cut = cut.substring(0, cut.length - 1);
    }
    return cut.isEmpty ? '' : '${cut.trimRight()}…';
  }
}

/// Range un texte en lignes qui tiennent dans [width], sans perdre un mot.
/// Un mot plus large que la place (une longue référence) est coupé en morceaux.
List<String> wrapText(
  String text,
  double width,
  double size, {
  bool bold = false,
}) {
  bool fits(String part) => textWidth(part, size, bold: bold) <= width;
  final lines = <String>[];
  var line = '';
  for (var word in text.split(RegExp(r'[ \n\r\t]+'))) {
    if (word.isEmpty) continue;
    final longer = line.isEmpty ? word : '$line $word';
    if (fits(longer)) {
      line = longer;
      continue;
    }
    if (line.isNotEmpty) lines.add(line);
    while (!fits(word) && word.length > 1) {
      var end = word.length - 1;
      while (end > 1 && !fits(word.substring(0, end))) {
        end--;
      }
      lines.add(word.substring(0, end));
      word = word.substring(end);
    }
    line = word;
  }
  if (line.isNotEmpty || lines.isEmpty) lines.add(line);
  return lines;
}

/// Assemble le fichier PDF : les objets, la table des places (« xref »), la fin.
Uint8List _assemble(
  Map<String, dynamic> report,
  List<StringBuffer> pages,
  DecodedPng? image,
) {
  final objects = <List<int>>[];
  // Ajoute un objet et donne son numéro.
  int add(List<int> body) {
    objects.add(body);
    return objects.length;
  }

  // Un objet fait seulement de texte.
  int addText(String body) => add(latin1.encode(body));
  // Un objet « flux » : des octets serrés.
  int addStream(String dictionary, List<int> data) {
    final packed = ZLibCodec().encode(data);
    return add([
      ...latin1.encode(
        '<< $dictionary /Filter /FlateDecode /Length ${packed.length} >>\nstream\n',
      ),
      ...packed,
      ...latin1.encode('\nendstream'),
    ]);
  }

  addText('<< /Type /Catalog /Pages 2 0 R >>');
  addText(''); // La liste des pages : écrite plus bas, quand on la connaît.
  for (final name in ['Helvetica', 'Helvetica-Bold', 'Helvetica-Oblique']) {
    addText(
      '<< /Type /Font /Subtype /Type1 /BaseFont /$name /Encoding /WinAnsiEncoding >>',
    );
  }
  var logo = 0;
  if (image != null) {
    var mask = 0;
    if (image.alpha != null) {
      mask = addStream(
        '/Type /XObject /Subtype /Image /Width ${image.width} /Height ${image.height} '
        '/ColorSpace /DeviceGray /BitsPerComponent 8',
        image.alpha!,
      );
    }
    logo = addStream(
      '/Type /XObject /Subtype /Image /Width ${image.width} /Height ${image.height} '
      '/ColorSpace /DeviceRGB /BitsPerComponent 8${mask == 0 ? '' : ' /SMask $mask 0 R'}',
      image.rgb,
    );
  }
  final title = '${report['title'] ?? ''}';
  final period = reportMap(report['period']);
  final pageIds = <int>[];
  for (var index = 0; index < pages.length; index++) {
    // Le pied : un simple texte gris 9 pt, « Page 1 / 3 » à droite.
    final grey = _rgb(ReportColors.grey);
    final footer = StringBuffer()
      ..write(
        'BT /F1 9 Tf $grey rg ${_n(_margin)} 22 Td ${pdfString(reportFooterText)} Tj ET\n',
      );
    final pageText = 'Page ${index + 1} / ${pages.length}';
    final right = _pageWidth - _margin - textWidth(pageText, 9);
    footer.write(
      'BT /F1 9 Tf $grey rg ${_n(right)} 22 Td ${pdfString(pageText)} Tj ET\n',
    );
    final content = addStream('', latin1.encode('${pages[index]}$footer'));
    final resources =
        '/Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >>'
        '${logo == 0 ? '' : ' /XObject << /Logo $logo 0 R >>'}';
    pageIds.add(
      addText(
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${_n(_pageWidth)} ${_n(_pageHeight)}] '
        '/Resources << $resources >> /Contents $content 0 R >>',
      ),
    );
  }
  objects[1] = latin1.encode(
    '<< /Type /Pages /Kids [${pageIds.map((id) => '$id 0 R').join(' ')}] /Count ${pageIds.length} >>',
  );
  final info = addText(
    '<< /Title ${pdfString(title)} /Subject ${pdfString('${period['label'] ?? ''}')} '
    '/Creator (PharmaCare) /Producer (PharmaCare) >>',
  );

  final out = BytesBuilder(copy: false)
    ..add(latin1.encode('%PDF-1.4\n'))
    ..add([0x25, 0xE2, 0xE3, 0xCF, 0xD3, 0x0A]);
  final offsets = <int>[];
  for (var i = 0; i < objects.length; i++) {
    offsets.add(out.length);
    out
      ..add(latin1.encode('${i + 1} 0 obj\n'))
      ..add(objects[i])
      ..add(latin1.encode('\nendobj\n'));
  }
  final xref = out.length;
  final table = StringBuffer(
    'xref\n0 ${objects.length + 1}\n0000000000 65535 f \n',
  );
  for (final offset in offsets) {
    table.write('${offset.toString().padLeft(10, '0')} 00000 n \n');
  }
  table.write(
    'trailer\n<< /Size ${objects.length + 1} /Root 1 0 R /Info $info 0 R >>\n'
    'startxref\n$xref\n%%EOF\n',
  );
  out.add(latin1.encode(table.toString()));
  return out.takeBytes();
}

/// Les signes de Windows-1252 entre 0x80 et 0x9F (le reste suit Unicode).
const _winAnsi = {
  0x20AC: 0x80,
  0x201A: 0x82,
  0x0192: 0x83,
  0x201E: 0x84,
  0x2026: 0x85,
  0x2020: 0x86,
  0x2021: 0x87,
  0x02C6: 0x88,
  0x2030: 0x89,
  0x0160: 0x8A,
  0x2039: 0x8B,
  0x0152: 0x8C,
  0x017D: 0x8E,
  0x2018: 0x91,
  0x2019: 0x92,
  0x201C: 0x93,
  0x201D: 0x94,
  0x2022: 0x95,
  0x2013: 0x96,
  0x2014: 0x97,
  0x02DC: 0x98,
  0x2122: 0x99,
  0x0161: 0x9A,
  0x203A: 0x9B,
  0x0153: 0x9C,
  0x017E: 0x9E,
  0x0178: 0x9F,
};

/// Change un texte en octets Windows-1252. Un signe absent de la table
/// devient « ? » (les espaces spéciales deviennent des espaces).
List<int> winAnsiBytes(String text) {
  final bytes = <int>[];
  for (final rune in text.runes) {
    if (rune < 0x80 || (rune >= 0xA0 && rune <= 0xFF)) {
      bytes.add(rune);
    } else if (_winAnsi.containsKey(rune)) {
      bytes.add(_winAnsi[rune]!);
    } else if (rune == 0x202F) {
      bytes.add(0xA0);
    } else if (rune >= 0x2000 && rune <= 0x200A) {
      bytes.add(0x20);
    } else {
      bytes.add(0x3F);
    }
  }
  return bytes;
}

/// Un texte entre parenthèses pour le PDF, avec ses signes protégés.
String pdfString(String text) {
  final out = StringBuffer('(');
  for (final byte in winAnsiBytes(text)) {
    if (byte == 0x28 || byte == 0x29 || byte == 0x5C) {
      out.write('\\${String.fromCharCode(byte)}');
    } else if (byte < 0x20 || byte > 0x7E) {
      out.write('\\${byte.toRadixString(8).padLeft(3, '0')}');
    } else {
      out.writeCharCode(byte);
    }
  }
  out.write(')');
  return out.toString();
}

/// La largeur d'un texte en points, avec les mesures d'Helvetica.
double textWidth(String text, double size, {bool bold = false}) {
  final table = bold ? _boldWidths : _regularWidths;
  var total = 0;
  for (final byte in winAnsiBytes(text)) {
    if (byte >= 32 && byte <= 126) {
      total += table[byte - 32];
    } else {
      total += _extraWidth(byte, table);
    }
  }
  return total * size / 1000;
}

/// La largeur d'un signe hors de l'ASCII : une lettre accentuée a la même
/// largeur que sa lettre sans accent.
int _extraWidth(int byte, List<int> table) {
  int letter(String char) => table[char.codeUnitAt(0) - 32];
  return switch (byte) {
    0xA0 => 278,
    0xB7 => 278,
    0x85 || 0x97 => 1000,
    0x96 => 556,
    0x91 || 0x92 => 222,
    0xAB || 0xBB => 556,
    0xB0 => 400,
    >= 0xC0 && <= 0xC5 => letter('A'),
    0xC7 => letter('C'),
    >= 0xC8 && <= 0xCB => letter('E'),
    >= 0xCC && <= 0xCF => letter('I'),
    >= 0xD2 && <= 0xD6 => letter('O'),
    >= 0xD9 && <= 0xDC => letter('U'),
    >= 0xE0 && <= 0xE5 => letter('a'),
    0xE7 => letter('c'),
    >= 0xE8 && <= 0xEB => letter('e'),
    >= 0xEC && <= 0xEF => letter('i'),
    0xF1 => letter('n'),
    >= 0xF2 && <= 0xF6 => letter('o'),
    >= 0xF9 && <= 0xFC => letter('u'),
    0x9C || 0x8C => 944,
    _ => 556,
  };
}

/// Les largeurs d'Helvetica (signes 32 à 126), en millièmes.
const _regularWidths = [
  278,
  278,
  355,
  556,
  556,
  889,
  667,
  191,
  333,
  333,
  389,
  584,
  278,
  333,
  278,
  278, //
  556,
  556,
  556,
  556,
  556,
  556,
  556,
  556,
  556,
  556,
  278,
  278,
  584,
  584,
  584,
  556, //
  1015,
  667,
  667,
  722,
  722,
  667,
  611,
  778,
  722,
  278,
  500,
  667,
  556,
  833,
  722,
  778, //
  667,
  778,
  722,
  667,
  611,
  722,
  667,
  944,
  667,
  667,
  611,
  278,
  278,
  278,
  469,
  556, //
  333,
  556,
  556,
  500,
  556,
  556,
  278,
  556,
  556,
  222,
  222,
  500,
  222,
  833,
  556,
  556, //
  556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
];

/// Les largeurs d'Helvetica-Bold (signes 32 à 126), en millièmes.
const _boldWidths = [
  278,
  333,
  474,
  556,
  556,
  889,
  722,
  238,
  333,
  333,
  389,
  584,
  278,
  333,
  278,
  278, //
  556,
  556,
  556,
  556,
  556,
  556,
  556,
  556,
  556,
  556,
  333,
  333,
  584,
  584,
  584,
  611, //
  975,
  722,
  722,
  722,
  722,
  667,
  611,
  778,
  722,
  278,
  556,
  722,
  611,
  833,
  722,
  778, //
  667,
  778,
  722,
  667,
  611,
  722,
  667,
  944,
  667,
  667,
  611,
  333,
  278,
  333,
  584,
  556, //
  333,
  556,
  611,
  556,
  611,
  556,
  333,
  611,
  611,
  278,
  278,
  556,
  278,
  889,
  611,
  611, //
  611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584,
];
