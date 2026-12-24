import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/data/local_first_repository.dart';
import '../../../core/database/app_database.dart';
import '../../../core/network/api_client.dart';

/// Les boutons de droits : le chef règle le niveau juste en dessous du sien.
/// Le serveur décide de tout ; ici, on lit, on garde une copie et on envoie.
class RightsService {
  RightsService({
    ApiClient? client,
    FlutterSecureStorage? storage,
    AppDatabase? database,
  }) : _repository = LocalFirstRepository(
         client: client,
         storage: storage,
         database: database,
       );

  /// Le nom de la copie gardée sur le téléphone.
  static const collection = 'rights';

  /// Les boutons touchés sans Internet, qui attendent l'envoi.
  static const _changes = 'rights.changes';

  /// Les seuls rôles qui ont quelqu'un à régler (l'Agent n'a personne).
  static const chiefs = {
    'sago_admin',
    'coordination_admin',
    'project_admin',
    'site_admin',
  };

  final LocalFirstRepository _repository;

  /// Dit si cette personne a des boutons à régler.
  static bool concerns(Map<String, dynamic>? user) =>
      user?['read_only'] != true &&
      chiefs.contains('${user?['role'] ?? ''}'.toLowerCase());

  /// Les endroits et leurs boutons. Sans Internet, la dernière copie.
  /// Un bouton touché et pas encore envoyé garde l'état choisi.
  Future<Map<String, dynamic>> panel() async {
    final panel = await _repository.document(
      collection: collection,
      endpoint: '/profile/rights',
    );
    final waiting = {
      for (final change in await _repository.localList(collection: _changes))
        if (change['_sync_status'] == 'pending') '${change['id']}': change,
    };
    if (waiting.isEmpty) return panel;
    Map<String, dynamic> mark(
      Map<String, dynamic> from,
      Map<String, dynamic> more,
    ) => _change(from, (place, button) {
      final change = waiting['${from['type']}/${place['id']}/${button['key']}'];
      return change == null
          ? button
          : {...button, 'on': change['enabled'] == true, ...more};
    });
    // La copie garde aussi le choix : le serveur vient peut-être de rendre
    // l'ancien état, et Internet peut repartir juste après l'envoi.
    await _repository.updateLocalDocument(
      collection: collection,
      change: (kept) => mark(kept, const {}),
    );
    return mark(panel, const {'pending': true});
  }

  /// Touche un bouton. Rend vrai si le serveur l'a reçu, faux s'il attend.
  Future<bool> press({
    required String type,
    required Map<String, dynamic> place,
    required Map<String, dynamic> button,
    required bool enabled,
  }) async {
    final path = '$type/${place['id']}/${button['key']}';
    final sent = await _repository.mutate(
      collection: _changes,
      endpoint: '/profile/rights/$path',
      method: 'PUT',
      remoteId: path,
      payload: {
        'enabled': enabled,
        // Pour reconnaître ce changement sur la page Synchronisation.
        'name':
            '${button['label']} · ${place['name']} · ${enabled ? 'Activé' : 'Désactivé'}',
      },
    );
    // La copie suit tout de suite : elle reste juste si Internet repart après.
    await _repository.updateLocalDocument(
      collection: collection,
      change: (panel) => _change(
        panel,
        (other, item) =>
            other['id'] == place['id'] && item['key'] == button['key']
            ? {...item, 'on': enabled}
            : item,
      ),
    );
    return sent;
  }

  /// Prévient l'écran quand un envoi part ou arrive.
  Stream<int> waiting() => _repository.pendingCount();

  /// Refait la fiche en passant chaque bouton dans [change].
  static Map<String, dynamic> _change(
    Map<String, dynamic> panel,
    Map<String, dynamic> Function(
      Map<String, dynamic> place,
      Map<String, dynamic> button,
    )
    change,
  ) => {
    ...panel,
    'places': [
      for (final place in maps(panel['places']))
        {
          ...place,
          'buttons': [
            for (final button in maps(place['buttons'])) change(place, button),
          ],
        },
    ],
  };

  /// Une liste de fiches, même si le serveur n'a rien envoyé.
  static List<Map<String, dynamic>> maps(Object? value) => [
    if (value is List)
      for (final item in value)
        if (item is Map) item.cast<String, dynamic>(),
  ];

  /// La phrase du serveur (elle dit qui a coupé quoi), sinon une phrase simple.
  static String errorMessage(DioException error) {
    final data = error.response?.data;
    final message = data is Map ? '${data['message'] ?? ''}' : '';
    return message.isEmpty ? 'Action refusée par le serveur.' : message;
  }
}
