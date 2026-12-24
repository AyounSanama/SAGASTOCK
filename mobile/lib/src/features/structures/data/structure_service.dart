import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/data/local_first_repository.dart';
import '../../../core/database/app_database.dart';
import '../../../core/network/api_client.dart';
import '../../../core/text/plain_text.dart';

/// Les FOSA et ce qu'il y a dedans.
class StructureService {
  StructureService({
    ApiClient? client,
    FlutterSecureStorage? storage,
    AppDatabase? database,
    LocalFirstRepository? repository,
  }) : _repository =
           repository ??
           LocalFirstRepository(
             client: client ?? ApiClient(),
             storage: storage ?? const FlutterSecureStorage(),
             database: database,
           );

  final LocalFirstRepository _repository;

  /// Les trois listes rangées dans une FOSA.
  static const _childLists = ['departments', 'pharmacies', 'sites'];

  /// Prévient à chaque changement du nombre d'actions qui attendent l'envoi.
  Stream<int> pendingCount() => _repository.pendingCount();

  /// Lit les FOSA avec leurs départements, pharmacies et sites.
  ///
  /// Ce qui a été fait sans Internet se voit tout de suite : sans réseau, on
  /// lit la copie du téléphone sans l'écraser avec l'ancienne réponse.
  Future<Map<String, dynamic>> list(
    String organizationId, {
    String search = '',
  }) async {
    final term = search.trim();
    var offline = false;
    final data = await _repository.document(
      collection: 'structures',
      organizationId: organizationId,
      endpoint: '/organizations/$organizationId/structures',
      query: {if (term.isNotEmpty) 'search': term},
      onOffline: () => offline = true,
      pagedKey: 'facilities',
    );
    if (term.isNotEmpty) {
      // Une recherche ne remplace jamais la liste entière gardée.
      return offline ? _searchOffline(organizationId, term) : data;
    }
    if (data.isEmpty) {
      return {
        'facilities': {'data': <dynamic>[]},
        'archived_facilities': <dynamic>[],
        'offline': true,
      };
    }
    final pagination = data['facilities'] as Map<String, dynamic>? ?? const {};
    final remote = _maps(pagination['data']);
    await _keep('facilities', organizationId, remote, offline);
    await _keep(
      'facilities.archived',
      organizationId,
      _maps(data['archived_facilities']),
      offline,
    );
    for (final kind in _childLists) {
      await _keep(kind, organizationId, _children(remote, kind), offline);
      await _keep(
        '$kind.archived',
        organizationId,
        _children(remote, 'archived_$kind'),
        offline,
      );
    }
    final children = <String, List<Map<String, dynamic>>>{
      for (final kind in _childLists) ...{
        kind: await _local(kind, organizationId),
        'archived_$kind': await _local('$kind.archived', organizationId),
      },
    };
    final facilities = [
      for (final facility in await _local('facilities', organizationId))
        {
          ...facility,
          for (final entry in children.entries)
            entry.key: entry.value
                .where((item) => item['health_facility_id'] == facility['id'])
                .toList(growable: false),
        },
    ];
    data['facilities'] = {...pagination, 'data': facilities};
    data['archived_facilities'] = await _local(
      'facilities.archived',
      organizationId,
    );
    data['sites'] = children['sites'];
    data['archived_sites'] = children['archived_sites'];
    return data;
  }

  /// Cherche une FOSA par son nom ou son code dans la copie du téléphone.
  Future<Map<String, dynamic>> _searchOffline(
    String organizationId,
    String term,
  ) async {
    final whole = await list(organizationId);
    final pagination = whole['facilities'] as Map<String, dynamic>;
    return {
      ...whole,
      'facilities': {
        ...pagination,
        'data': _maps(pagination['data'])
            .where(
              (item) => containsWords('${item['name']} ${item['code']}', term),
            )
            .toList(growable: false),
      },
    };
  }

  /// Garde une liste venue du serveur. Sans réseau, on n'y touche pas, sauf
  /// si elle n'a encore jamais été gardée (juste après une mise à jour).
  Future<void> _keep(
    String name,
    String organizationId,
    List<Map<String, dynamic>> values,
    bool offline,
  ) async {
    if (offline) {
      final known = await _repository.localList(
        collection: 'structures.$name',
        organizationId: organizationId,
        includeDeleted: true,
      );
      if (known.isNotEmpty) return;
    }
    await _repository.cacheList(
      collection: 'structures.$name',
      organizationId: organizationId,
      values: values,
    );
  }

  /// Lit une liste gardée, rangée par nom.
  Future<List<Map<String, dynamic>>> _local(
    String name,
    String organizationId,
  ) async {
    final values = await _repository.localList(
      collection: 'structures.$name',
      organizationId: organizationId,
    );
    return [...values]..sort(
      (a, b) => plainText('${a['name']}').compareTo(plainText('${b['name']}')),
    );
  }

  /// Les départements, pharmacies ou sites de toutes les FOSA, chacun avec le
  /// nom de sa FOSA.
  List<Map<String, dynamic>> _children(
    List<Map<String, dynamic>> facilities,
    String key,
  ) => [
    for (final facility in facilities)
      for (final child in _maps(facility[key]))
        {
          ...child,
          'health_facility_id': facility['id'],
          'health_facility': {
            'id': facility['id'],
            'name': facility['name'],
            'code': facility['code'],
          },
        },
  ];

  /// Une liste de fiches, même si le serveur n'a rien mis.
  List<Map<String, dynamic>> _maps(Object? values) =>
      (values as List<dynamic>? ?? const [])
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList(growable: false);

  /// AM-162 — Choix d'une FOSA limités à la configuration validée du
  /// projet (niveaux, catégories, populations, pathologies, paramètres par
  /// défaut). Mis en cache : la déclaration d'une FOSA reste possible hors ligne.
  /// [projectId] dit au serveur de quel projet il s'agit (utile quand le
  /// compte en voit plusieurs).
  Future<Map<String, dynamic>> facilityOptions(
    String organizationId, {
    String? projectId,
  }) => _repository.document(
    collection: 'structures.facility_options',
    organizationId: organizationId,
    endpoint: '/organizations/$organizationId/facilities/options',
    query: {
      if (projectId != null && projectId.isNotEmpty) 'project_id': projectId,
    },
  );

  /// Enregistre une FOSA.
  Future<bool> saveFacility({
    required String organizationId,
    String? facilityId,
    required Map<String, dynamic> data,
  }) async {
    final path = facilityId == null
        ? '/organizations/$organizationId/facilities'
        : '/organizations/$organizationId/facilities/$facilityId';
    return _repository.mutate(
      collection: 'structures.facilities',
      organizationId: organizationId,
      endpoint: path,
      method: facilityId == null ? 'POST' : 'PUT',
      remoteId: facilityId,
      payload: data,
    );
  }

  /// Range une FOSA aux archives.
  Future<bool> archiveFacility(String organizationId, String facilityId) {
    return _repository.mutateEntityState(
      collection: 'structures.facilities',
      organizationId: organizationId,
      remoteId: facilityId,
      endpoint: '/organizations/$organizationId/facilities/$facilityId',
      deleted: true,
      method: 'DELETE',
    );
  }

  /// Ressort une FOSA des archives.
  Future<bool> restoreFacility(String organizationId, String facilityId) {
    return _repository.mutateEntityState(
      collection: 'structures.facilities',
      organizationId: organizationId,
      remoteId: facilityId,
      endpoint:
          '/organizations/$organizationId/facilities/archived/$facilityId/restore',
      deleted: false,
    );
  }

  /// Enregistre un service, une pharmacie ou un site.
  /// [current] : la fiche déjà affichée (sans Internet, rien n'y est perdu).
  Future<bool> saveChild({
    required String organizationId,
    required String facilityId,
    required String kind,
    String? childId,
    required Map<String, dynamic> data,
    Map<String, dynamic>? current,
  }) async {
    final collection = _collection(kind);
    final path =
        '/organizations/$organizationId/facilities/$facilityId/$collection'
        '${childId == null ? '' : '/$childId'}';
    return _repository.mutate(
      collection: 'structures.$collection',
      organizationId: organizationId,
      endpoint: path,
      method: childId == null ? 'POST' : 'PUT',
      remoteId: childId,
      payload: {...data, if (kind == 'site') 'health_facility_id': facilityId},
      // La copie du téléphone retient sa FOSA : sinon la fiche dirait « (0) ».
      optimisticPayload: {
        ...?current,
        ...data,
        'health_facility_id': facilityId,
      },
    );
  }

  /// Range aux archives un service, une pharmacie ou un site.
  Future<bool> archiveChild({
    required String organizationId,
    required String facilityId,
    required String kind,
    required String childId,
  }) async {
    return _repository.mutateEntityState(
      collection: 'structures.${_collection(kind)}',
      organizationId: organizationId,
      remoteId: childId,
      endpoint:
          '/organizations/$organizationId/facilities/$facilityId/${_collection(kind)}/$childId',
      deleted: true,
      method: 'DELETE',
    );
  }

  /// Ressort des archives un service, une pharmacie ou un site.
  Future<bool> restoreChild({
    required String organizationId,
    required String facilityId,
    required String kind,
    required String childId,
  }) async {
    final collection = _collection(kind);
    return _repository.mutateEntityState(
      collection: 'structures.$collection',
      organizationId: organizationId,
      remoteId: childId,
      endpoint:
          '/organizations/$organizationId/facilities/$facilityId/$collection/archived/$childId/restore',
      deleted: false,
    );
  }

  /// Le nom de la liste gardée.
  String _collection(String kind) => switch (kind) {
    'department' => 'departments',
    'pharmacy' => 'pharmacies',
    'site' => 'sites',
    _ => throw ArgumentError.value(kind),
  };
}
