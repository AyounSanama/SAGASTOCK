import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Les organisations où la personne travaille.
///
/// Le téléphone connaît déjà la sienne depuis la connexion : on ne la demande
/// pas au serveur, qui réserve la liste entière à l'Admin Sago.
Future<List<Map<String, dynamic>>> sessionOrganizations(
  FlutterSecureStorage storage,
  Future<List<Map<String, dynamic>>> Function() askServer,
) async {
  final saved = await storage.read(key: 'cached_user');
  final user = saved == null ? null : jsonDecode(saved) as Map;
  final organization = user?['organization'];
  return organization is Map
      ? [organization.cast<String, dynamic>()]
      : askServer();
}
