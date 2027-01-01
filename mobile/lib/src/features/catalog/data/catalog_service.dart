import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/data/local_first_repository.dart';
import '../../../core/data/session_organizations.dart';
import '../../../core/database/app_database.dart';
import '../../../core/network/api_client.dart';
import '../../../core/sync/offline_operation_service.dart';
import '../../../core/text/plain_text.dart';
import 'facility_list.dart';

/// Demande et enregistre les produits, les références et les listes.
class CatalogService {
  CatalogService({
    ApiClient? client,
    FlutterSecureStorage? storage,
    AppDatabase? database,
  }) {
    _client = client ?? ApiClient();
    _storage = storage ?? const FlutterSecureStorage();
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

  late final ApiClient _client;
  late final OfflineOperationService _operations;
  late final FlutterSecureStorage _storage;
  late final LocalFirstRepository _repository;

  /// Joint la clé de la personne à la demande.
  Future<Options> _authorized() async => Options(
    headers: {
      'Authorization': 'Bearer ${await _storage.read(key: 'auth_token')}',
    },
  );

  /// Les organisations de la personne.
  Future<List<Map<String, dynamic>>> organizations() => sessionOrganizations(
    _storage,
    () => _repository.list(
      collection: 'catalog.organizations',
      endpoint: '/organizations',
    ),
  );

  /// Les produits.
  Future<List<Map<String, dynamic>>> products(
    String organizationId, {
    String search = '',
    String type = '',
    String status = 'active',
  }) => _list(
    organizationId,
    'products',
    query: {'search': search, 'type': type, 'status': status},
  );

  /// Les références.
  Future<List<Map<String, dynamic>>> references(
    String organizationId, {
    String search = '',
    String type = '',
    String status = 'active',
  }) => _list(
    organizationId,
    'references',
    query: {'search': search, 'type': type, 'status': status},
  );

  /// Les listes de produits.
  Future<List<Map<String, dynamic>>> lists(
    String organizationId, {
    String search = '',
    String status = 'active',
  }) => _list(
    organizationId,
    'lists',
    query: {'search': search, 'status': status},
  );

  /// Les projets.
  Future<List<Map<String, dynamic>>> projects(String organizationId) =>
      _repository.list(
        collection: 'catalog.projects',
        endpoint: '/organizations/$organizationId/projects',
        organizationId: organizationId,
      );

  /// L'état de la Liste standard de chaque projet, calculé par le serveur.
  /// `waiting` est vrai quand un envoi de cette liste attend encore le réseau.
  Future<List<Map<String, dynamic>>> projectListStates(
    String organizationId,
  ) async {
    final rows = await _repository.list(
      collection: 'catalog.standard-lists',
      endpoint: '/standard-lists',
      organizationId: organizationId,
    );
    return [
      for (final row in rows) {...row, 'waiting': await _listWaits(row)},
    ]..sort(
      (a, b) => plainText('${a['name']}').compareTo(plainText('${b['name']}')),
    );
  }

  /// Dit si une version ou une validation de cette liste attend le réseau.
  Future<bool> _listWaits(Map<String, dynamic> row) async {
    final path = '/projects/${row['id']}/standard-list';
    final listId = (row['list'] as Map?)?['id'];
    for (final endpoint in [path, '$path/$listId/publish']) {
      final waiting = await _operations.pendingPayloads(endpoint: endpoint);
      if (waiting.isNotEmpty) return true;
    }
    return false;
  }

  /// La Liste Standard d'un projet, avec les articles retirés par FOSA.
  /// Un changement qui attend Internet est déjà montré.
  Future<Map<String, dynamic>> projectStandardList(
    String projectId, {
    String? organizationId,
  }) async {
    var data = await _repository.document(
      collection: 'project.standard-list',
      endpoint: '/projects/$projectId/standard-list',
      organizationId: organizationId,
      query: {'project_id': projectId},
    );
    for (final facility in listFacilities(data)) {
      final id = '${facility['id']}';
      for (final change in await _operations.pendingPayloads(
        endpoint: _facilityPath(projectId, id),
      )) {
        data = withFacilityChange(data, id, change, pending: true);
      }
    }
    return data;
  }

  /// L'adresse de la liste d'une FOSA.
  static String _facilityPath(String projectId, String facilityId) =>
      '/projects/$projectId/standard-list/facilities/$facilityId';

  /// Retire ou remet des articles pour une seule FOSA. Rend faux si l'envoi
  /// attend le réseau.
  Future<bool> adjustFacility({
    required String projectId,
    required Map<String, dynamic> facility,
    required List<String> remove,
    required List<String> restore,
    required String reason,
    String? organizationId,
  }) async {
    final id = '${facility['id']}';
    final path = _facilityPath(projectId, id);
    final change = {
      'remove': remove,
      'restore': restore,
      'reason': reason,
      // Pour reconnaître ce changement sur la page Synchronisation.
      'name': 'Liste standard · ${facility['name']}',
    };
    final sent = await _send(
      'PUT',
      path,
      change,
      organizationId: organizationId,
    );
    if (sent) {
      await _operations.forgetRefused(path);
      // La copie suit tout de suite : elle reste juste si Internet repart après.
      await _repository.updateLocalDocument(
        collection: 'project.standard-list',
        organizationId: organizationId,
        query: {'project_id': projectId},
        change: (kept) => withFacilityChange(kept, id, change),
      );
    }
    return sent;
  }

  /// Prévient l'écran quand un envoi part ou arrive.
  Stream<int> waiting() => _repository.pendingCount();

  /// Garde les listes des projets, pour les ouvrir sans Internet.
  Future<void> keepProjectLists(String organizationId) async {
    await projectListStates(organizationId);
    await products(organizationId);
    for (final project in await projects(organizationId)) {
      await projectStandardList(
        '${project['id']}',
        organizationId: organizationId,
      );
    }
  }

  /// Fabrique la Liste Standard.
  Future<List<Map<String, dynamic>>> generateProjectStandardList(
    String projectId,
    Map<String, dynamic> context,
  ) async {
    final response = await _client.dio.post<Map<String, dynamic>>(
      '/projects/$projectId/standard-list/generate',
      data: context,
      options: await _authorized(),
    );
    return ((response.data?['products'] as List?) ?? const [])
        .cast<Map<String, dynamic>>();
  }

  /// Enregistre les corrections de la liste. Rend faux si l'envoi attend
  /// le réseau (gardé sur le téléphone, parti au retour d'Internet).
  Future<bool> saveProjectStandardList({
    required String projectId,
    required String code,
    required String name,
    required Map<String, dynamic> context,
    required List<String> productIds,
    String? organizationId,
  }) => _send('POST', '/projects/$projectId/standard-list', {
    ...context,
    'code': code,
    'name': name,
    'product_ids': productIds,
  }, organizationId: organizationId);

  /// Envoie, ou met dans la file d'attente s'il n'y a pas Internet.
  Future<bool> _send(
    String method,
    String endpoint,
    Map<String, dynamic> payload, {
    String? organizationId,
  }) => _operations.execute(
    method: method,
    endpoint: endpoint,
    payload: payload,
    entityType: 'catalog',
    organizationId: organizationId,
  );

  /// Lit une liste.
  Future<List<Map<String, dynamic>>> _list(
    String organizationId,
    String resource, {
    required Map<String, String> query,
  }) async {
    final filtered = Map<String, String>.from(query)
      ..removeWhere((_, value) => value.isEmpty);
    return _repository.list(
      collection: 'catalog.$resource',
      endpoint: '/organizations/$organizationId/catalog/$resource',
      organizationId: organizationId,
      query: filtered,
    );
  }

  /// Enregistre une référence. Rend faux si elle attend le réseau.
  Future<bool> saveReference({
    required String organizationId,
    String? id,
    required String type,
    required String code,
    required String name,
    String? description,
    bool active = true,
  }) async {
    final data = {
      'reference_type': type,
      'code': code,
      'name': name,
      'description': description,
      'is_active': active,
    };
    final path = '/organizations/$organizationId/catalog/references';
    return _repository.mutate(
      collection: 'catalog.references',
      organizationId: organizationId,
      endpoint: id == null ? path : '$path/$id',
      method: id == null ? 'POST' : 'PUT',
      payload: data,
      remoteId: id,
      collectionQuery: const {'status': 'active'},
    );
  }

  /// Enregistre un produit. Rend faux s'il attend le réseau.
  Future<bool> saveProduct({
    required String organizationId,
    String? id,
    required Map<String, dynamic> data,
  }) async {
    final path = '/organizations/$organizationId/catalog/products';
    return _repository.mutate(
      collection: 'catalog.products',
      organizationId: organizationId,
      endpoint: id == null ? path : '$path/$id',
      method: id == null ? 'POST' : 'PUT',
      payload: data,
      remoteId: id,
      collectionQuery: const {'status': 'active'},
    );
  }

  /// Met en service le brouillon de la Liste standard d'un projet.
  /// C'est le chemin de la Coordination (droit « standard_lists.manage »).
  /// Rend faux si cela attend le réseau.
  Future<bool> publishProjectStandardList({
    required String projectId,
    required String listId,
    String? organizationId,
  }) => _send(
    'POST',
    '/projects/$projectId/standard-list/$listId/publish',
    const {},
    organizationId: organizationId,
  );

  /// Range un élément aux archives. Rend faux si cela attend le réseau.
  Future<bool> archive(String organizationId, String resource, String id) {
    return _repository.mutateEntityState(
      collection: 'catalog.$resource',
      organizationId: organizationId,
      remoteId: id,
      endpoint: '/organizations/$organizationId/catalog/$resource/$id',
      deleted: true,
      method: 'DELETE',
    );
  }

  /// Ressort un élément des archives. Rend faux si cela attend le réseau.
  Future<bool> restore(String organizationId, String resource, String id) {
    return _repository.mutateEntityState(
      collection: 'catalog.$resource',
      organizationId: organizationId,
      remoteId: id,
      endpoint:
          '/organizations/$organizationId/catalog/$resource/archived/$id/restore',
      deleted: false,
    );
  }
}
