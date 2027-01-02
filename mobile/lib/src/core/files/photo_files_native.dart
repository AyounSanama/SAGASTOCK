import 'dart:io';
import 'dart:typed_data';

import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';

/// Lit une photo rangée dans un fichier, ou rien si elle n'existe plus.
Future<Uint8List?> readPhotoFile(String path) async {
  final file = File(path);
  return await file.exists() ? file.readAsBytes() : null;
}

/// Efface un fichier. S'il a déjà disparu, tout va bien.
Future<void> deletePhotoFile(String path) async {
  try {
    await File(path).delete();
  } on FileSystemException {
    // Déjà effacé, ou occupé : on réessaiera au prochain démarrage.
  }
}

/// Les photos d'ordonnances laissées en clair par les anciennes versions.
Future<List<String>> oldPrescriptionFiles() async {
  final root = await getApplicationDocumentsDirectory();
  return _files(Directory(p.join(root.path, 'private', 'prescriptions')));
}

/// Les copies en clair que l'appareil photo ou l'import laisse dans le dossier temporaire
/// de PharmaCare (jamais la galerie du téléphone).
Future<List<String>> cameraLeftovers({
  Duration olderThan = Duration.zero,
}) async {
  final limit = DateTime.now().subtract(olderThan);
  return [
    for (final path in await _files(
      await getTemporaryDirectory(),
      inside: true,
    ))
      if (const {
            '.jpg',
            '.jpeg',
            '.png',
            '.webp',
            '.heic',
            '.heif',
          }.contains(p.extension(path).toLowerCase()) &&
          (olderThan == Duration.zero ||
              File(path).lastModifiedSync().isBefore(limit)))
        path,
  ];
}

/// Les fichiers d'un dossier, et de ses sous-dossiers avec [inside] (une image
/// importée est copiée dans un sous-dossier).
Future<List<String>> _files(Directory directory, {bool inside = false}) async {
  if (!await directory.exists()) return const [];
  return [
    await for (final item in directory.list(
      recursive: inside,
      followLinks: false,
    ))
      if (item is File) item.path,
  ];
}
