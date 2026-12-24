// Ouvre une image PNG pour la mettre dans un PDF.
// Un PDF ne lit pas le PNG tel quel quand l'image a de la transparence :
// on sépare donc les couleurs (rouge, vert, bleu) et la transparence.
import 'dart:io' show ZLibCodec;
import 'dart:typed_data';

/// Une image ouverte : sa taille, ses couleurs et sa transparence.
class DecodedPng {
  const DecodedPng(this.width, this.height, this.rgb, this.alpha);

  /// La largeur, en points de l'image.
  final int width;

  /// La hauteur, en points de l'image.
  final int height;

  /// Les couleurs : trois octets par point (rouge, vert, bleu).
  final Uint8List rgb;

  /// La transparence : un octet par point (vide si l'image n'en a pas).
  final Uint8List? alpha;
}

/// Ouvre un PNG simple (8 bits, couleurs avec ou sans transparence,
/// non entrelacé). Rend `null` si l'image est d'une autre sorte.
DecodedPng? decodePng(Uint8List bytes) {
  const signature = [137, 80, 78, 71, 13, 10, 26, 10];
  if (bytes.length < 33) return null;
  for (var i = 0; i < 8; i++) {
    if (bytes[i] != signature[i]) return null;
  }
  final data = ByteData.sublistView(bytes);
  var width = 0;
  var height = 0;
  var colorType = -1;
  final packed = BytesBuilder(copy: false);
  var offset = 8;
  while (offset + 8 <= bytes.length) {
    final length = data.getUint32(offset);
    final type = String.fromCharCodes(bytes.sublist(offset + 4, offset + 8));
    final start = offset + 8;
    if (start + length > bytes.length) return null;
    if (type == 'IHDR') {
      width = data.getUint32(start);
      height = data.getUint32(start + 4);
      final depth = bytes[start + 8];
      colorType = bytes[start + 9];
      final interlace = bytes[start + 12];
      if (depth != 8 || interlace != 0) return null;
      if (colorType != 2 && colorType != 6) return null;
    } else if (type == 'IDAT') {
      packed.add(bytes.sublist(start, start + length));
    } else if (type == 'IEND') {
      break;
    }
    offset = start + length + 4;
  }
  if (width == 0 || height == 0 || colorType < 0) return null;
  final List<int> raw;
  try {
    raw = ZLibCodec().decode(packed.takeBytes());
  } catch (_) {
    return null;
  }
  final channels = colorType == 6 ? 4 : 3;
  final stride = width * channels;
  if (raw.length < (stride + 1) * height) return null;
  final pixels = Uint8List(stride * height);
  // Chaque ligne d'un PNG commence par un « filtre » qu'il faut défaire.
  for (var y = 0; y < height; y++) {
    final filter = raw[y * (stride + 1)];
    final source = y * (stride + 1) + 1;
    final target = y * stride;
    for (var x = 0; x < stride; x++) {
      final left = x >= channels ? pixels[target + x - channels] : 0;
      final up = y > 0 ? pixels[target - stride + x] : 0;
      final upLeft = y > 0 && x >= channels
          ? pixels[target - stride + x - channels]
          : 0;
      final value = raw[source + x];
      pixels[target + x] =
          (switch (filter) {
            1 => value + left,
            2 => value + up,
            3 => value + ((left + up) >> 1),
            4 => value + _paeth(left, up, upLeft),
            _ => value,
          }) &
          0xFF;
    }
  }
  if (channels == 3) return DecodedPng(width, height, pixels, null);
  final rgb = Uint8List(width * height * 3);
  final alpha = Uint8List(width * height);
  for (var i = 0; i < width * height; i++) {
    rgb[i * 3] = pixels[i * 4];
    rgb[i * 3 + 1] = pixels[i * 4 + 1];
    rgb[i * 3 + 2] = pixels[i * 4 + 2];
    alpha[i] = pixels[i * 4 + 3];
  }
  return DecodedPng(width, height, rgb, alpha);
}

/// Le filtre « Paeth » du PNG : devine un point avec ses voisins.
int _paeth(int a, int b, int c) {
  final p = a + b - c;
  final pa = (p - a).abs();
  final pb = (p - b).abs();
  final pc = (p - c).abs();
  if (pa <= pb && pa <= pc) return a;
  if (pb <= pc) return b;
  return c;
}
