import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/foundation.dart';

import '../config/app_config.dart';

/// VERSION D'ESSAI SEULEMENT : cherche l'ordinateur PharmaCare sur le Wi-Fi.
/// Son adresse change à chaque partage de connexion : on la retrouve donc
/// toute seule. Éteint si aucune porte n'est donnée, et toujours en production.
class LocalServerFinder {
  LocalServerFinder({int? port}) : port = port ?? AppConfig.localServerPort;

  /// La porte de l'ordinateur réservée au téléphone. 0 = ne pas chercher.
  final int port;

  /// Les réseaux où l'ordinateur peut être : Wi-Fi, partage de connexion,
  /// câble réseau. Jamais le réseau de l'opérateur (4G).
  static final _nearby = RegExp(r'^(wlan|swlan|ap|softap|eth|rndis)');

  /// Donne l'adresse trouvée, ou rien.
  Future<String?> find() async {
    if (port == 0 || kIsWeb) return null;
    try {
      final networks = await NetworkInterface.list(
        type: InternetAddressType.IPv4,
      );
      for (final network in networks) {
        if (!_nearby.hasMatch(network.name)) continue;
        for (final mine in network.addresses) {
          final found = await _search(mine.address);
          if (found != null) return found;
        }
      }
    } catch (_) {
      // Réseau illisible : on dira « injoignable ».
    }
    return null;
  }

  /// Les adresses voisines de [mine], sur le même petit réseau.
  @visibleForTesting
  static List<String> neighbours(String mine) {
    final parts = mine.split('.');
    if (parts.length != 4) return const [];
    final start = parts.take(3).join('.');
    return [
      for (var last = 1; last < 255; last++)
        if ('$last' != parts[3]) '$start.$last',
    ];
  }

  /// Frappe aux portes voisines, 64 à la fois.
  Future<String?> _search(String mine) async {
    final all = neighbours(mine);
    for (var i = 0; i < all.length; i += 64) {
      final answers = await Future.wait(all.skip(i).take(64).map(knock));
      for (final answer in answers) {
        if (answer != null) return answer;
      }
    }
    return null;
  }

  /// Une porte s'ouvre : est-ce bien PharmaCare ?
  @visibleForTesting
  Future<String?> knock(String host) async {
    try {
      final door = await Socket.connect(
        host,
        port,
        timeout: const Duration(milliseconds: 700),
      );
      door.destroy();
    } catch (_) {
      return null;
    }
    final client = HttpClient()..connectionTimeout = const Duration(seconds: 2);
    try {
      final address = 'http://$host:$port/api/v1';
      final request = await client.getUrl(Uri.parse('$address/health'));
      final answer = await request.close().timeout(const Duration(seconds: 8));
      final text = await answer.transform(utf8.decoder).join();
      final data = jsonDecode(text);
      return data is Map && data['service'] == 'sagastock-api' ? address : null;
    } catch (_) {
      return null;
    } finally {
      client.close(force: true);
    }
  }
}
