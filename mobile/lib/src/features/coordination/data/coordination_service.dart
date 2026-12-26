import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/data/local_first_repository.dart';
import '../../../core/database/app_database.dart';
import '../../../core/network/api_client.dart';
import '../../../core/sync/offline_operation_service.dart';

/// Action de la Coordination refusée ou impossible (message affichable).
class CoordinationActionException implements Exception {
  const CoordinationActionException(this.message);
  final String message;

  @override
  String toString() => message;
}

/// AM-172 — « Ma Coordination » (mobile). La lecture reste disponible hors
/// ligne (dernière synchronisation). Valider, refuser, suspendre, réactiver,
/// débloquer : sans Internet, la décision est gardée dans la file d'attente
/// et part toute seule au retour du réseau (demande du porteur : tout ce qui
/// marche en ligne marche hors connexion). La fiche change tout de suite sur
/// le téléphone, marquée « en attente ».
class CoordinationService {
  CoordinationService({
    ApiClient? client,
    FlutterSecureStorage? storage,
    AppDatabase? database,
  }) : _client = client ?? ApiClient(),
       _storage = storage ?? const FlutterSecureStorage() {
    _repository = LocalFirstRepository(
      client: _client,
      storage: _storage,
      database: database,
    );
    _operations = OfflineOperationService(
      client: _client,
      database: database,
      storage: _storage,
    );
  }

  final ApiClient _client;
  final FlutterSecureStorage _storage;
  late final LocalFirstRepository _repository;
  late final OfflineOperationService _operations;

  /// Rappel montré dans l'onglet « À valider ».
  static const offlineMessage =
      'Sans Internet, vos décisions sont gardées sur le téléphone et envoyées au retour du réseau.';

  /// La phrase montrée quand une décision attend le réseau.
  static const queuedMessage =
      'Décision enregistrée, en attente de synchronisation.';

  /// Tout ce qu'il faut pour « Ma Coordination ».
  Future<Map<String, dynamic>> overview() => _repository.document(
    collection: 'coordination_overview',
    endpoint: '/coordination/overview',
  );

  /// Combien de changements attendent le réseau.
  Stream<int> waiting() => _repository.pendingCount();

  /// Tableau de bord (maquette 08), gardé sur le téléphone pour le hors ligne.
  Future<Map<String, dynamic>> dashboard() => _repository.document(
    collection: 'coordination_dashboard',
    endpoint: '/coordination/dashboard',
  );

  /// Dit oui à une FOSA. Rend faux si la décision attend le réseau.
  Future<bool> validateFacility(String id) => _post(
    '/coordination/facilities/$id/validate',
    change: _facility(id, {'validation_status': 'validated'}),
  );

  /// Dit non à une FOSA, avec un motif.
  Future<bool> refuseFacility(String id, String reason) => _post(
    '/coordination/facilities/$id/refuse',
    data: {'reason': reason},
    change: _facility(id, {
      'validation_status': 'refused',
      'refusal_reason': reason,
    }),
  );

  /// Met une FOSA en pause, avec un motif.
  Future<bool> suspendFacility(String id, String reason) => _post(
    '/coordination/facilities/$id/suspend',
    data: {'reason': reason},
    change: _facility(id, {
      'validation_status': 'suspended',
      'suspension_reason': reason,
    }),
  );

  /// Remet une FOSA en service.
  Future<bool> reactivateFacility(String id) => _post(
    '/coordination/facilities/$id/reactivate',
    change: _facility(id, {'validation_status': 'validated'}),
  );

  /// Allume ou éteint un compte.
  Future<bool> setAccountActive(String userId, {required bool active}) => _post(
    '/coordination/accounts/$userId/${active ? 'reactivate' : 'suspend'}',
    change: _account(userId, {'status': active ? 'Actif' : 'Suspendu'}),
  );

  /// Rouvrir la porte à une personne bloquée après 5 erreurs de connexion.
  Future<bool> unlockAccount(String userId) => _post(
    '/coordination/accounts/$userId/unlock',
    // Deux endroits à changer : « Ma Coordination » et la carte des Paramètres.
    change: (overview) => _changeRow(
      _changeRow(overview, 'accounts', userId, {
        'status': 'Actif',
        'is_locked': false,
      }),
      'blocked',
      userId,
      const {},
    ),
  );

  /// Prépare le changement d'une FOSA dans la copie du téléphone.
  Map<String, dynamic> Function(Map<String, dynamic>) _facility(
    String id,
    Map<String, dynamic> values,
  ) =>
      (overview) => _changeRow(overview, 'facilities', id, values);

  /// Prépare le changement d'un compte dans la copie du téléphone.
  Map<String, dynamic> Function(Map<String, dynamic>) _account(
    String id,
    Map<String, dynamic> values,
  ) =>
      (overview) => _changeRow(overview, 'accounts', id, values);

  /// Change une ligne d'une liste de la copie, et la marque « en attente ».
  static Map<String, dynamic> _changeRow(
    Map<String, dynamic> overview,
    String key,
    String id,
    Map<String, dynamic> values,
  ) {
    overview[key] = [
      for (final row in overview[key] as List? ?? const [])
        if (row is Map && '${row['id']}' == id)
          {...row, ...values, '_sync_status': 'pending'}
        else
          row,
    ];
    return overview;
  }

  /// Envoie la demande, ou la garde dans la file d'attente sans Internet.
  /// Un refus du serveur devient un message clair.
  Future<bool> _post(
    String path, {
    Map<String, dynamic> data = const {},
    required Map<String, dynamic> Function(Map<String, dynamic>) change,
  }) async {
    final bool online;
    try {
      online = await _operations.execute(
        method: 'POST',
        endpoint: path,
        payload: data,
        entityType: 'coordination',
      );
    } on DioException catch (error) {
      final response = error.response;
      final body = response?.data;
      final errors = body is Map ? body['errors'] : null;
      final first = errors is Map && errors.isNotEmpty
          ? (errors.values.first as List?)?.first
          : null;
      throw CoordinationActionException(
        '${first ?? (body is Map ? body['message'] : null) ?? 'Action impossible (${response?.statusCode}).'}',
      );
    }
    if (!online) {
      await _repository.updateLocalDocument(
        collection: 'coordination_overview',
        change: change,
      );
    }
    return online;
  }
}
