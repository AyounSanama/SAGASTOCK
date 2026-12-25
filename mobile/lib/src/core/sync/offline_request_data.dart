import 'package:dio/dio.dart';

import '../database/app_database.dart';

/// Prépare une opération gardée hors ligne pour l'envoyer au serveur.
/// La photo sort de la base chiffrée au moment du vrai envoi, en mémoire
/// seulement : elle n'est jamais écrite dans un fichier.
Future<Object> prepareOfflineRequestData(
  Map<String, dynamic> source, {
  AppDatabase? database,
}) async {
  final payload = Map<String, dynamic>.from(source);
  final attachmentId = payload.remove('_attachment_id')?.toString() ?? '';
  final attachmentPath = payload.remove('_attachment_path')?.toString();
  final attachmentName = payload.remove('_attachment_name')?.toString();
  // Le nom de la case du fichier (« attachment » par défaut, « logo » pour
  // le logo d'une organisation créée sans Internet).
  final attachmentField =
      payload.remove('_attachment_field')?.toString() ?? 'attachment';
  if (attachmentId.isNotEmpty) {
    final bytes = await (database ?? AppDatabase.shared).attachmentBytes(
      attachmentId,
    );
    if (bytes == null) {
      throw StateError('La photo de l’ordonnance est introuvable.');
    }
    return FormData.fromMap({
      ...formSafe(payload) as Map<String, dynamic>,
      attachmentField: MultipartFile.fromBytes(
        bytes,
        filename: attachmentName ?? 'ordonnance.jpg',
      ),
    });
  }
  if (attachmentPath == null || attachmentPath.isEmpty) return payload;

  return FormData.fromMap({
    ...formSafe(payload) as Map<String, dynamic>,
    attachmentField: await MultipartFile.fromFile(
      attachmentPath,
      filename: attachmentName ?? 'ordonnance.jpg',
    ),
  });
}

/// Dans un envoi avec fichier, tout devient du texte : « false » serait lu
/// comme un mot, et le serveur le refuse (« doit être vrai ou faux »).
/// On envoie donc vrai = « 1 » et faux = « 0 », partout dans la demande.
/// (Défaut trouvé sur le téléphone le 22/12/2026 : toute dispensation avec
/// photo d'ordonnance était refusée.)
Object? formSafe(Object? value) => switch (value) {
  bool flag => flag ? '1' : '0',
  Map map => {for (final e in map.entries) '${e.key}': formSafe(e.value)},
  List list => [for (final item in list) formSafe(item)],
  _ => value,
};
