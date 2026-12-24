// Un tout petit fabricant de fichiers ZIP.
// Un fichier Excel (.xlsx) ou Word (.docx) est en fait une boîte ZIP
// remplie de petits fichiers XML. On fabrique cette boîte nous-mêmes,
// sans rien télécharger.
import 'dart:convert';
import 'dart:io' show ZLibCodec;
import 'dart:typed_data';

/// Calcule l'empreinte CRC32 d'un fichier : un nombre qui permet de
/// vérifier que le fichier n'est pas abîmé.
int crc32(List<int> bytes) {
  var crc = 0xFFFFFFFF;
  for (final byte in bytes) {
    crc = _crcTable[(crc ^ byte) & 0xFF] ^ (crc >> 8);
  }
  return (crc ^ 0xFFFFFFFF) & 0xFFFFFFFF;
}

/// La table qui rend le calcul du CRC32 rapide (faite une seule fois).
final List<int> _crcTable = List<int>.generate(256, (index) {
  var value = index;
  for (var bit = 0; bit < 8; bit++) {
    value = (value & 1) != 0 ? 0xEDB88320 ^ (value >> 1) : value >> 1;
  }
  return value;
}, growable: false);

/// Un fichier rangé dans la boîte.
class _ZipEntry {
  _ZipEntry(this.name, this.data, this.packed, this.crc, this.deflated);

  /// Le nom du fichier dans la boîte (« word/document.xml »).
  final List<int> name;

  /// Le contenu d'origine.
  final List<int> data;

  /// Le contenu tel qu'il est rangé (serré ou non).
  final List<int> packed;

  /// L'empreinte du contenu d'origine.
  final int crc;

  /// Vrai si le contenu est serré (« deflate »).
  final bool deflated;

  /// Où commence ce fichier dans la boîte.
  int offset = 0;
}

/// Fabrique une boîte ZIP : on ajoute des fichiers, puis on demande les octets.
class ZipWriter {
  final List<_ZipEntry> _entries = [];

  /// Ajoute un fichier texte (écrit en UTF-8).
  void addText(String name, String text) => addBytes(name, utf8.encode(text));

  /// Ajoute un fichier. Les images PNG, déjà serrées, sont rangées telles quelles.
  void addBytes(String name, List<int> data, {bool compress = true}) {
    var packed = data;
    var deflated = false;
    if (compress && data.length > 64) {
      // « raw » : le ZIP veut le contenu serré sans en-tête zlib.
      final squeezed = ZLibCodec(raw: true, level: 6).encode(data);
      if (squeezed.length < data.length) {
        packed = squeezed;
        deflated = true;
      }
    }
    _entries.add(
      _ZipEntry(utf8.encode(name), data, packed, crc32(data), deflated),
    );
  }

  /// Donne les octets de la boîte ZIP terminée.
  Uint8List toBytes() {
    final out = BytesBuilder(copy: false);
    final local = _Bytes();
    for (final entry in _entries) {
      entry.offset = out.length;
      local
        ..clear()
        ..u32(0x04034b50) // « PK\3\4 » : début d'un fichier.
        ..u16(20) // Version nécessaire : 2.0.
        ..u16(0x0800) // Les noms sont en UTF-8.
        ..u16(entry.deflated ? 8 : 0)
        ..u16(0) // Heure (00:00).
        ..u16(_dosDate)
        ..u32(entry.crc)
        ..u32(entry.packed.length)
        ..u32(entry.data.length)
        ..u16(entry.name.length)
        ..u16(0)
        ..add(entry.name);
      out.add(local.take());
      out.add(entry.packed);
    }
    final directoryStart = out.length;
    final central = _Bytes();
    for (final entry in _entries) {
      central
        ..u32(0x02014b50) // « PK\1\2 » : la table des matières.
        ..u16(20)
        ..u16(20)
        ..u16(0x0800)
        ..u16(entry.deflated ? 8 : 0)
        ..u16(0)
        ..u16(_dosDate)
        ..u32(entry.crc)
        ..u32(entry.packed.length)
        ..u32(entry.data.length)
        ..u16(entry.name.length)
        ..u16(0)
        ..u16(0)
        ..u16(0)
        ..u16(0)
        ..u32(0)
        ..u32(entry.offset)
        ..add(entry.name);
    }
    final directory = central.take();
    out.add(directory);
    final end = _Bytes()
      ..u32(0x06054b50) // « PK\5\6 » : fin de la boîte.
      ..u16(0)
      ..u16(0)
      ..u16(_entries.length)
      ..u16(_entries.length)
      ..u32(directory.length)
      ..u32(directoryStart)
      ..u16(0);
    out.add(end.take());
    return out.takeBytes();
  }

  /// La date du jour au format des vieux ordinateurs (MS-DOS).
  static int get _dosDate {
    final now = DateTime.now();
    return ((now.year - 1980) << 9) | (now.month << 5) | now.day;
  }
}

/// Une petite aide pour écrire des nombres « à l'envers » (petit-boutiste).
class _Bytes {
  final BytesBuilder _builder = BytesBuilder();

  /// Écrit un nombre sur 2 octets.
  void u16(int value) => _builder.add([value & 0xFF, (value >> 8) & 0xFF]);

  /// Écrit un nombre sur 4 octets.
  void u32(int value) => _builder.add([
    value & 0xFF,
    (value >> 8) & 0xFF,
    (value >> 16) & 0xFF,
    (value >> 24) & 0xFF,
  ]);

  /// Ajoute des octets tels quels.
  void add(List<int> bytes) => _builder.add(bytes);

  /// Rend ce qui est écrit et vide l'aide.
  Uint8List take() => _builder.takeBytes();

  /// Vide l'aide.
  void clear() => _builder.clear();
}
