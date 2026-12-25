import 'dart:typed_data';

/// Dans un navigateur, il n'y a pas de fichiers à ranger.
Future<Uint8List?> readPhotoFile(String path) async => null;

/// Rien à effacer.
Future<void> deletePhotoFile(String path) async {}

/// Aucune ancienne photo.
Future<List<String>> oldPrescriptionFiles() async => const [];

/// Aucune copie de l'appareil photo.
Future<List<String>> cameraLeftovers({
  Duration olderThan = Duration.zero,
}) async => const [];
