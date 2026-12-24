import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../network/api_client.dart';

/// Demande au serveur si le stock a bougé (une entrée, une sortie…).
///
/// Le serveur donne un numéro. S'il est différent de la dernière fois, les
/// écrans qui montrent du stock se rechargent. Sinon, on ne télécharge rien :
/// cela ménage le forfait.
abstract final class StockWatch {
  /// Change quand le stock a bougé : les écrans ouverts écoutent ce nombre.
  static final ValueNotifier<int> changes = ValueNotifier(0);

  /// Le dernier numéro connu, et la personne à qui il appartient.
  static String? _version;
  static String? _owner;

  /// Rend vrai si le stock a bougé depuis la dernière demande.
  static Future<bool> moved(
    String ownerUserId, {
    ApiClient? client,
    FlutterSecureStorage storage = const FlutterSecureStorage(),
  }) async {
    final String version;
    try {
      final token = await storage.read(key: 'auth_token');
      final response = await (client ?? ApiClient()).dio
          .get<Map<String, dynamic>>(
            '/notifications/news',
            options: Options(headers: {'Authorization': 'Bearer $token'}),
          );
      version = '${response.data?['stock_version'] ?? ''}';
    } catch (_) {
      // Pas d'Internet : on redemandera à la prochaine synchronisation.
      return false;
    }
    // Une autre personne s'est connectée : on repart de zéro.
    final known = _owner == ownerUserId ? _version : null;
    _owner = ownerUserId;
    _version = version;
    return known != null && known != version;
  }

  /// Prévient les écrans ouverts.
  static void tell() => changes.value++;
}
