import 'dart:typed_data';

import 'package:image_picker/image_picker.dart';
import 'package:uuid/uuid.dart';

import '../database/app_database.dart';
import 'photo_files.dart' as files;

/// Range les photos d'ordonnances dans la base chiffrée (lot C2).
/// Aucune photo ne reste en clair sur le téléphone.
class PhotoVault {
  PhotoVault({AppDatabase? database})
    : _database = database ?? AppDatabase.shared;

  final AppDatabase _database;

  /// Une photo jamais rattachée à une remise est gardée un jour, le temps de
  /// reprendre une remise coupée.
  static const _forgottenAfter = Duration(days: 1);

  /// Met la photo dans la base, puis efface les copies en clair.
  /// Rend son numéro.
  Future<String> keep(XFile photo) async {
    final id = await _store(await photo.readAsBytes());
    await discard(photo);
    return id;
  }

  /// Efface les copies en clair de PharmaCare. La galerie n'est pas touchée.
  Future<void> discard(XFile photo) async {
    await files.deletePhotoFile(photo.path);
    await _deleteUnused(await files.cameraLeftovers());
  }

  /// Oublie une photo qui ne servira pas (photo reprise, remise abandonnée).
  Future<void> forget(String id) => _database.deleteAttachment(id);

  /// Au démarrage : met à l'abri les photos des anciennes versions.
  /// - une photo qui attend d'être envoyée passe dans la base chiffrée ;
  /// - une photo déjà envoyée est effacée du téléphone.
  Future<void> tidy() async {
    for (final operation in await _database.operationsWithPhotoFile()) {
      final path = '${operation.payload['_attachment_path']}';
      final bytes = await files.readPhotoFile(path);
      if (bytes == null) continue;
      // La photo et la remise changent ensemble, ou pas du tout.
      await _database.transaction(() async {
        final id = await _store(bytes);
        await _database.replaceOperationPayload(
          operation.operationId,
          {...operation.payload, '_attachment_id': id}
            ..remove('_attachment_path'),
        );
      });
      await files.deletePhotoFile(path);
    }
    await _deleteUnused(await files.oldPrescriptionFiles());
    await _deleteUnused(
      await files.cameraLeftovers(olderThan: _forgottenAfter),
    );
    await _database.deleteForgottenAttachments(
      DateTime.now().toUtc().subtract(_forgottenAfter),
    );
  }

  /// Écrit la photo, puis la relit pour être sûr.
  Future<String> _store(Uint8List bytes) async {
    final id = const Uuid().v4();
    await _database.putAttachment(id, bytes);
    final kept = await _database.attachmentBytes(id);
    if (bytes.isEmpty || kept == null || kept.length != bytes.length) {
      throw StateError('La photo n’a pas pu être rangée.');
    }
    return id;
  }

  /// Efface ces fichiers, sauf ceux qu'une action en attente utilise encore.
  Future<void> _deleteUnused(List<String> paths) async {
    if (paths.isEmpty) return;
    final used = {
      for (final operation in await _database.operationsWithPhotoFile())
        '${operation.payload['_attachment_path']}',
    };
    for (final path in paths) {
      if (!used.contains(path)) await files.deletePhotoFile(path);
    }
  }
}
