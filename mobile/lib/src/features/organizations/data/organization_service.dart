import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:image_picker/image_picker.dart';
import 'package:uuid/uuid.dart';

import '../../../core/data/local_first_repository.dart';
import '../../../core/database/app_database.dart';
import '../../../core/network/api_client.dart';
import '../../../core/security/offline_password.dart';
import '../../../core/sync/offline_operation_service.dart';

/// Encode les listes multipart selon la convention comprise par PHP/Laravel.
FormData buildOrganizationCreationFormData(
  Map<String, dynamic> payload, {
  MultipartFile? logo,
}) {
  final data = FormData();
  for (final entry in payload.entries) {
    final value = entry.value;
    if (value == null) continue;
    if (value is Iterable) {
      for (final item in value) {
        data.fields.add(MapEntry('${entry.key}[]', '$item'));
      }
    } else {
      data.fields.add(MapEntry(entry.key, '$value'));
    }
  }
  if (logo != null) data.files.add(MapEntry('logo', logo));
  return data;
}

/// Les organisations, coordinations, projets, bailleurs et programmes.
class OrganizationService {
  OrganizationService({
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
  late final FlutterSecureStorage _storage;
  late final LocalFirstRepository _repository;
  late final OfflineOperationService _operations;

  /// Le message quand une organisation est créée avec un mot de passe tapé,
  /// sans Internet : ce mot de passe ne doit jamais rester dans le téléphone.
  /// Même règle pour l'Admin Projet créé avec le projet.
  static const typedProjectPasswordNeedsNetwork =
      'Sans Internet, laissez le mot de passe vide : l’application en fabrique un, à remettre en main propre.';

  static const typedPasswordNeedsNetwork =
      'Sans Internet, choisissez le mode « Invitation » : un mot de passe temporaire ne peut pas être gardé sur le téléphone.';

  /// Joint la clé de la personne à la demande.
  Future<Options> _authorized() async {
    final token = await _storage.read(key: 'auth_token');
    return Options(headers: {'Authorization': 'Bearer $token'});
  }

  /// Les organisations archivées (copie du téléphone sans réseau).
  Future<List<Map<String, dynamic>>> archivedOrganizations() =>
      _repository.list(
        collection: 'organizations.archived',
        endpoint: '/organizations/archived',
        responseItems: (body) =>
            (body['data'] ?? body['organizations']) as List<dynamic>? ??
            const [],
      );

  /// Ressort une organisation des archives. Rend faux si cela attend le
  /// réseau (elle quitte tout de suite la liste des archives du téléphone).
  Future<bool> restoreOrganization(String id) => _repository.mutateEntityState(
    collection: 'organizations.archived',
    organizationId: null,
    remoteId: id,
    endpoint: '/organizations/archived/$id/restore',
    deleted: true,
  );

  /// Lit une liste.
  Future<List<Map<String, dynamic>>> list({String search = ''}) async {
    return _repository.list(
      collection: 'organizations',
      endpoint: '/organizations',
      query: {if (search.isNotEmpty) 'search': search},
    );
  }

  /// Crée.
  Future<Map<String, dynamic>> create(
    Map<String, dynamic> payload, {
    XFile? logo,
  }) async {
    final data = buildOrganizationCreationFormData(
      payload,
      logo: logo == null
          ? null
          : MultipartFile.fromBytes(
              await logo.readAsBytes(),
              filename: logo.name,
            ),
    );
    try {
      final response = await _client.dio.post<Map<String, dynamic>>(
        '/organizations',
        data: data,
        options: await _authorized(),
      );
      return response.data ?? const {};
    } on DioException catch (error) {
      if (error.response != null) rethrow;
      // Sans Internet : un mot de passe tapé ne part jamais dans la file.
      if ('${payload['admin_password'] ?? ''}'.isNotEmpty) {
        throw const OfflineActionException(typedPasswordNeedsNetwork);
      }
      final queued = <String, dynamic>{
        for (final entry in payload.entries)
          if (entry.value != null) entry.key: entry.value,
        if (logo != null && logo.path.isNotEmpty) ...{
          '_attachment_path': logo.path,
          '_attachment_name': logo.name,
          '_attachment_field': 'logo',
        },
      };
      final online = await _operations.execute(
        method: 'POST',
        endpoint: '/organizations',
        payload: queued,
        entityType: 'organizations',
      );
      return online ? const {} : const {'offline': true};
    }
  }

  /// Les pays.
  Future<List<Map<String, dynamic>>> countries() async {
    return _repository.list(
      collection: 'countries',
      endpoint: '/countries',
      responseKey: 'countries',
    );
  }

  /// Un projet.
  Future<Map<String, dynamic>> project({
    required String projectId,
    required String organizationId,
  }) => _repository.document(
    collection: 'project.current',
    endpoint: '/projects/$projectId',
    organizationId: organizationId,
    query: {'project_id': projectId},
  );

  /// Tableau de bord du projet (Admin Projet), gardé pour le hors ligne.
  Future<Map<String, dynamic>> projectDashboard({
    required String projectId,
    required String organizationId,
  }) => _repository.document(
    collection: 'project.dashboard',
    endpoint: '/projects/$projectId/dashboard',
    organizationId: organizationId,
    query: {'project_id': projectId},
  );

  /// AM-112 — Configuration médicale du projet (lecture disponible hors ligne).
  Future<Map<String, dynamic>> medicalConfiguration({
    required String projectId,
    required String organizationId,
  }) => _repository.document(
    collection: 'project.medical-configuration',
    endpoint: '/projects/$projectId/medical-configuration',
    organizationId: organizationId,
    query: {'project_id': projectId},
  );

  /// Écriture réservée à la Coordination (même adresse et mêmes règles que
  /// le portail Web). Sans Internet, elle attend dans la file et part au
  /// retour du réseau. Rend faux dans ce cas.
  Future<bool> saveMedicalConfiguration({
    required String projectId,
    required List<Map<String, dynamic>> levels,
    String? organizationId,
  }) => _operations.execute(
    method: 'PUT',
    endpoint: '/projects/$projectId/medical-configuration',
    payload: {'levels': levels},
    entityType: 'medical_configuration',
    organizationId: organizationId,
  );

  /// [type] : `care_level`, `target_population` ou `pathology`.
  /// Rend faux si l'ajout attend le réseau.
  Future<bool> addMedicalReference({
    required String type,
    required String code,
    required String name,
  }) => _operations.execute(
    method: 'POST',
    endpoint: type == 'care_level'
        ? '/projects/medical-references/care-levels'
        : '/projects/medical-references/$type',
    payload: {'code': code, 'name': name},
    entityType: 'medical_configuration',
  );

  /// Les pays d'une organisation.
  Future<List<Map<String, dynamic>>> organizationCountries(
    String organizationId,
  ) async {
    try {
      final response = await _client.dio.get<Map<String, dynamic>>(
        '/organizations/$organizationId',
        options: await _authorized(),
      );
      final organization = response.data?['organization'] as Map?;
      return (organization?['countries'] as List? ?? const [])
          .whereType<Map>()
          .map((country) => Map<String, dynamic>.from(country))
          .toList(growable: false);
    } on DioException catch (error) {
      if (error.response != null) rethrow;
      final cached = await _repository.list(
        collection: 'countries',
        endpoint: '/countries',
        responseKey: 'countries',
      );
      final userJson = await _storage.read(key: 'cached_user');
      if (userJson == null) return const [];
      // Sans réseau, la fiche gardée à la connexion fixe ce que la personne peut voir.
      final user = jsonDecode(userJson) as Map<String, dynamic>;
      final allowed =
          ((user['organization'] as Map?)?['countries'] as List? ?? const [])
              .whereType<Map>()
              .map((country) => '${country['id']}')
              .toSet();
      return cached
          .where((country) => allowed.contains('${country['id']}'))
          .toList();
    }
  }

  /// Les coordinations.
  Future<List<Map<String, dynamic>>> missions(
    String organizationId, {
    String search = '',
    String status = '',
    String countryId = '',
    bool archived = false,
  }) async {
    final values = await _repository.list(
      collection: archived ? 'missions_archived' : 'missions',
      organizationId: organizationId,
      endpoint: archived
          ? '/organizations/$organizationId/missions-archived'
          : '/organizations/$organizationId/missions',
    );
    final normalized = search.trim().toLowerCase();
    return values
        .where((mission) {
          final matchesSearch =
              normalized.isEmpty ||
              '${mission['name'] ?? ''}'.toLowerCase().contains(normalized) ||
              '${mission['code'] ?? ''}'.toLowerCase().contains(normalized);
          final matchesStatus =
              archived ||
              status.isEmpty ||
              (status == 'active' && mission['is_active'] == true) ||
              (status == 'inactive' && mission['is_active'] != true);
          final matchesCountry =
              archived ||
              countryId.isEmpty ||
              '${mission['country_id'] ?? (mission['country'] as Map?)?['id'] ?? ''}' ==
                  countryId;
          return matchesSearch && matchesStatus && matchesCountry;
        })
        .toList(growable: false);
  }

  /// Crée une coordination.
  Future<bool> createMission({
    required String organizationId,
    required String countryId,
    required String code,
    required String name,
    DateTime? startsOn,
    DateTime? endsOn,
    String? address,
    String? managerName,
    String? phone,
    String? email,
    String? description,
    bool isActive = true,
  }) async {
    return _repository.mutate(
      collection: 'missions',
      organizationId: organizationId,
      endpoint: '/organizations/$organizationId/missions',
      method: 'POST',
      payload: {
        'country_id': countryId,
        'code': code,
        'name': name,
        'starts_on': _date(startsOn),
        'ends_on': _date(endsOn),
        'address': address,
        'manager_name': managerName,
        'phone': phone,
        'email': email,
        'description': description,
        'is_active': isActive,
      },
    );
  }

  /// Modifie une coordination.
  Future<bool> updateMission({
    required String organizationId,
    required String missionId,
    required String countryId,
    required String code,
    required String name,
    DateTime? startsOn,
    DateTime? endsOn,
    String? address,
    String? managerName,
    String? phone,
    String? email,
    String? description,
    required bool isActive,
  }) async {
    return _repository.mutate(
      collection: 'missions',
      organizationId: organizationId,
      endpoint: '/organizations/$organizationId/missions/$missionId',
      method: 'PUT',
      remoteId: missionId,
      payload: {
        'country_id': countryId,
        'code': code,
        'name': name,
        'starts_on': _date(startsOn),
        'ends_on': _date(endsOn),
        'address': address,
        'manager_name': managerName,
        'phone': phone,
        'email': email,
        'description': description,
        'is_active': isActive,
      },
    );
  }

  /// Range une coordination aux archives.
  Future<bool> archiveMission({
    required String organizationId,
    required String missionId,
  }) => _repository.mutateEntityState(
    collection: 'missions',
    organizationId: organizationId,
    remoteId: missionId,
    endpoint: '/organizations/$organizationId/missions/$missionId',
    deleted: true,
    method: 'DELETE',
  );

  /// Ressort une coordination des archives.
  Future<bool> restoreMission({
    required String organizationId,
    required String missionId,
  }) => _repository.mutateEntityState(
    collection: 'missions',
    organizationId: organizationId,
    remoteId: missionId,
    endpoint:
        '/organizations/$organizationId/missions/archived/$missionId/restore',
    deleted: false,
  );

  /// Prépare une date pour le serveur.
  String? _date(DateTime? value) => value?.toIso8601String().split('T').first;

  /// Les projets.
  Future<List<Map<String, dynamic>>> projects({
    required String organizationId,
    String? missionId,
    String search = '',
    String status = '',
    bool archived = false,
  }) async {
    return _repository.list(
      collection: archived ? 'projects.archived' : 'projects',
      organizationId: organizationId,
      endpoint:
          '/organizations/$organizationId/projects${archived ? '/archived' : ''}',
      query: {
        'mission_id': ?missionId,
        if (search.isNotEmpty) 'search': search,
        if (!archived && status.isNotEmpty) 'status': status,
      },
    );
  }

  /// Les choix pour créer un projet.
  Future<Map<String, dynamic>> projectSetup(String organizationId) =>
      _repository.document(
        collection: 'projects.setup',
        organizationId: organizationId,
        endpoint: '/organizations/$organizationId/projects-setup',
      );

  /// Crée un bailleur. Rend faux s'il attend le réseau : il apparaît tout
  /// de suite dans les choix du projet, avec un numéro « local-… » que la
  /// synchronisation remplace par le vrai.
  Future<bool> createDonor({
    required String organizationId,
    required String code,
    required String name,
  }) => _createFundingReference(
    organizationId: organizationId,
    donor: true,
    code: code,
    name: name,
  );

  /// Crée un programme. Rend faux s'il attend le réseau.
  Future<bool> createProgram({
    required String organizationId,
    required String code,
    required String name,
  }) => _createFundingReference(
    organizationId: organizationId,
    donor: false,
    code: code,
    name: name,
  );

  /// Crée un bailleur ou un programme, avec ou sans Internet.
  Future<bool> _createFundingReference({
    required String organizationId,
    required bool donor,
    required String code,
    required String name,
    String? localReference,
  }) async {
    final kind = donor ? 'donors' : 'programs';
    final reference = localReference ?? 'local-${const Uuid().v4()}';
    final payload = {'code': code, 'name': name, 'is_active': true};
    final online = await _repository.mutate(
      collection: kind,
      organizationId: organizationId,
      endpoint: '/organizations/$organizationId/$kind',
      method: 'POST',
      payload: payload,
      localReference: reference,
    );
    if (!online) {
      await _changeSetup(organizationId, (setup) {
        setup[kind] = [
          ..._rows(setup[kind]),
          {'id': reference, ...payload, '_sync_status': 'pending'},
        ];
        return setup;
      });
    }
    return online;
  }

  /// Modifie un bailleur. Rend faux si cela attend le réseau.
  Future<bool> updateDonor({
    required String organizationId,
    required String donorId,
    required String code,
    required String name,
  }) => _updateFundingReference(
    organizationId: organizationId,
    referenceId: donorId,
    donor: true,
    code: code,
    name: name,
  );

  /// Modifie un programme. Rend faux si cela attend le réseau.
  Future<bool> updateProgram({
    required String organizationId,
    required String programId,
    required String code,
    required String name,
  }) => _updateFundingReference(
    organizationId: organizationId,
    referenceId: programId,
    donor: false,
    code: code,
    name: name,
  );

  /// Modifie un bailleur ou un programme, avec ou sans Internet.
  Future<bool> _updateFundingReference({
    required String organizationId,
    required String referenceId,
    required bool donor,
    required String code,
    required String name,
  }) async {
    final kind = donor ? 'donors' : 'programs';
    final payload = {'code': code, 'name': name, 'is_active': true};
    final online = await _operations.execute(
      method: 'PUT',
      endpoint: '/organizations/$organizationId/$kind/$referenceId',
      payload: payload,
      entityType: kind,
      organizationId: organizationId,
    );
    if (!online) {
      await _changeSetup(organizationId, (setup) {
        setup[kind] = [
          for (final row in _rows(setup[kind]))
            '${row['id']}' == referenceId
                ? {...row, ...payload, '_sync_status': 'pending'}
                : row,
        ];
        return setup;
      });
    }
    return online;
  }

  /// Range aux archives un bailleur ou un programme. Rend faux si cela
  /// attend le réseau.
  Future<bool> archiveFundingReference({
    required String organizationId,
    required String referenceId,
    required bool donor,
  }) => _moveFundingReference(
    organizationId: organizationId,
    referenceId: referenceId,
    donor: donor,
    archive: true,
  );

  /// Ressort des archives un bailleur ou un programme. Rend faux si cela
  /// attend le réseau.
  Future<bool> restoreFundingReference({
    required String organizationId,
    required String referenceId,
    required bool donor,
  }) => _moveFundingReference(
    organizationId: organizationId,
    referenceId: referenceId,
    donor: donor,
    archive: false,
  );

  /// Archive ou ressort ; sans Internet, la fiche change tout de suite de
  /// liste sur le téléphone.
  Future<bool> _moveFundingReference({
    required String organizationId,
    required String referenceId,
    required bool donor,
    required bool archive,
  }) async {
    final kind = donor ? 'donors' : 'programs';
    final online = await _operations.execute(
      method: archive ? 'DELETE' : 'POST',
      endpoint: archive
          ? '/organizations/$organizationId/$kind/$referenceId'
          : '/organizations/$organizationId/$kind/archived/$referenceId/restore',
      payload: const {},
      entityType: kind,
      organizationId: organizationId,
    );
    if (!online) {
      final from = archive ? kind : 'archived_$kind';
      final to = archive ? 'archived_$kind' : kind;
      await _changeSetup(organizationId, (setup) {
        final moved = _rows(
          setup[from],
        ).where((row) => '${row['id']}' == referenceId);
        setup[to] = [
          ..._rows(setup[to]),
          for (final row in moved) {...row, '_sync_status': 'pending'},
        ];
        setup[from] = _rows(
          setup[from],
        ).where((row) => '${row['id']}' != referenceId).toList();
        return setup;
      });
    }
    return online;
  }

  /// Change la copie des choix du projet gardée sur le téléphone.
  Future<void> _changeSetup(
    String organizationId,
    Map<String, dynamic> Function(Map<String, dynamic> setup) change,
  ) => _repository.updateLocalDocument(
    collection: 'projects.setup',
    organizationId: organizationId,
    change: change,
  );

  /// Une liste de fiches, même si la case est vide.
  static List<Map<String, dynamic>> _rows(Object? value) => [
    for (final row in value as List? ?? const [])
      if (row is Map) Map<String, dynamic>.from(row),
  ];

  /// Crée un projet avec tous ses choix.
  /// Crée un projet avec ses bailleurs, programmes et, si on le donne, son
  /// premier Admin Projet.
  ///
  /// Avec un mot de passe tapé (en ligne), l'envoi part tout de suite et le
  /// mot de passe n'est jamais gardé. Sans mot de passe, règle H-2 :
  /// l'application en fabrique un, ne garde que son empreinte et le rend pour
  /// l'afficher une seule fois. Le projet part alors dans la file d'attente
  /// s'il n'y a pas internet.
  Future<({bool synced, String? handedPassword})> createConfiguredProject({
    required String organizationId,
    required String missionId,
    required String code,
    required String name,
    String? description,
    DateTime? startsOn,
    DateTime? endsOn,
    required List<String> donorIds,
    required List<String> programIds,
    String adminFirstName = '',
    String adminLastName = '',
    String adminEmail = '',
    String? adminPhone,
    String? adminUsername,
    String adminPassword = '',
    int? orderPeriodMonths,
    int? deliveryLeadTimeMonths,
    double? safetyStockMonths,
    Map<String, dynamic> identity = const {},
  }) async {
    final withAdmin = adminEmail.isNotEmpty;
    final typedPassword = withAdmin && adminPassword.isNotEmpty;
    // Règle H-2 : mot de passe fabriqué ici quand personne ne l'a tapé.
    final handed = withAdmin && !typedPassword
        ? OfflinePassword.generate()
        : null;
    final project = <String, dynamic>{
      'mission_id': missionId,
      'code': code,
      'name': name,
      if (description?.isNotEmpty == true) 'description': description,
      if (startsOn != null) 'starts_on': _date(startsOn),
      if (endsOn != null) 'ends_on': _date(endsOn),
      'status': 'active',
      ...identity,
      'donor_ids': donorIds,
      'program_ids': programIds,
      'order_period_months': ?orderPeriodMonths,
      'delivery_lead_time_months': ?deliveryLeadTimeMonths,
      'safety_stock_months': ?safetyStockMonths,
    };
    final admin = <String, dynamic>{
      'first_name': adminFirstName,
      'last_name': adminLastName,
      'email': adminEmail,
      if (adminPhone?.isNotEmpty == true) 'phone': adminPhone,
      if (adminUsername?.isNotEmpty == true) 'username': adminUsername,
    };
    if (typedPassword) {
      // Mot de passe en clair : jamais dans la file d'attente, envoi direct.
      try {
        await _client.dio.post<void>(
          '/organizations/$organizationId/projects',
          options: await _authorized(),
          data: {
            ...project,
            'admin': {
              ...admin,
              'password': adminPassword,
              'password_confirmation': adminPassword,
            },
          },
        );
      } on DioException catch (error) {
        if (error.response != null) rethrow;
        throw const OfflineActionException(typedProjectPasswordNeedsNetwork);
      }
      return (synced: true, handedPassword: null);
    }
    final synced = await _repository.mutate(
      collection: 'projects',
      organizationId: organizationId,
      endpoint: '/organizations/$organizationId/projects',
      method: 'POST',
      payload: {
        ...project,
        if (handed != null)
          'admin': {
            ...admin,
            'password_hash': await OfflinePassword.fingerprint(handed),
          },
      },
      // La fiche de la liste ne garde ni le compte ni l'empreinte.
      optimisticPayload: {...project, 'is_active': true},
    );
    return (synced: synced, handedPassword: handed);
  }

  /// Crée un projet.
  Future<bool> createProject({
    required String organizationId,
    required String missionId,
    required String code,
    required String name,
    String? description,
    DateTime? startsOn,
    DateTime? endsOn,
    int? orderPeriodMonths,
    int? deliveryLeadTimeMonths,
    double? safetyStockMonths,
    bool isActive = true,
    Map<String, dynamic> identity = const {},
  }) async {
    return _repository.mutate(
      collection: 'projects',
      organizationId: organizationId,
      endpoint: '/organizations/$organizationId/projects',
      method: 'POST',
      payload: {
        'mission_id': missionId,
        'code': code,
        'name': name,
        if (description?.isNotEmpty == true) 'description': description,
        if (startsOn != null) 'starts_on': _date(startsOn),
        if (endsOn != null) 'ends_on': _date(endsOn),
        'order_period_months': orderPeriodMonths,
        'delivery_lead_time_months': deliveryLeadTimeMonths,
        'safety_stock_months': safetyStockMonths,
        'is_active': isActive,
        ...identity,
      },
    );
  }

  /// Modifie un projet.
  Future<bool> updateProject({
    required String organizationId,
    required String projectId,
    required String missionId,
    required String code,
    required String name,
    String? description,
    DateTime? startsOn,
    DateTime? endsOn,
    int? orderPeriodMonths,
    int? deliveryLeadTimeMonths,
    double? safetyStockMonths,
    List<String> donorIds = const [],
    List<String> programIds = const [],
    List<Map<String, dynamic>> donorRecords = const [],
    List<Map<String, dynamic>> programRecords = const [],
    bool isActive = true,
    Map<String, dynamic> identity = const {},
  }) {
    final payload = <String, dynamic>{
      'mission_id': missionId,
      'code': code,
      'name': name,
      'description': description ?? '',
      'starts_on': _date(startsOn),
      'ends_on': _date(endsOn),
      'order_period_months': orderPeriodMonths,
      'delivery_lead_time_months': deliveryLeadTimeMonths,
      'safety_stock_months': safetyStockMonths,
      'donor_ids': donorIds,
      'program_ids': programIds,
      'is_active': isActive,
      ...identity,
    };
    return _repository.mutate(
      collection: 'projects',
      organizationId: organizationId,
      endpoint: '/organizations/$organizationId/projects/$projectId',
      method: 'PUT',
      remoteId: projectId,
      payload: payload,
      optimisticPayload: {
        ...payload,
        'donors': donorRecords,
        'programs': programRecords,
      },
    );
  }

  /// Range un projet aux archives.
  Future<bool> archiveProject({
    required String organizationId,
    required String projectId,
  }) => _repository.mutateEntityState(
    collection: 'projects',
    organizationId: organizationId,
    remoteId: projectId,
    endpoint: '/organizations/$organizationId/projects/$projectId',
    deleted: true,
    method: 'DELETE',
  );

  /// Ressort un projet des archives.
  Future<bool> restoreProject({
    required String organizationId,
    required String projectId,
  }) => _repository.mutateEntityState(
    collection: 'projects',
    organizationId: organizationId,
    remoteId: projectId,
    endpoint:
        '/organizations/$organizationId/projects/archived/$projectId/restore',
    deleted: false,
  );

  /// Les bailleurs et programmes d'un projet (copie du téléphone sans
  /// réseau).
  Future<Map<String, dynamic>> funding({
    required String organizationId,
    required String projectId,
  }) => _repository.document(
    collection: 'project.funding',
    organizationId: organizationId,
    endpoint: '/organizations/$organizationId/projects/$projectId/funding',
    query: {'project_id': projectId},
  );

  /// Crée un bailleur et le relie au projet. Rend faux si cela attend le
  /// réseau : les deux demandes partent dans l'ordre au retour d'Internet.
  Future<bool> createAndAttachDonor({
    required String organizationId,
    required String projectId,
    required String code,
    required String name,
  }) => _createAndAttach(
    organizationId: organizationId,
    projectId: projectId,
    donor: true,
    code: code,
    name: name,
  );

  /// Crée un programme et le relie au projet. Rend faux si cela attend le
  /// réseau.
  Future<bool> createAndAttachProgram({
    required String organizationId,
    required String projectId,
    required String code,
    required String name,
  }) => _createAndAttach(
    organizationId: organizationId,
    projectId: projectId,
    donor: false,
    code: code,
    name: name,
  );

  /// Crée puis relie. En ligne, on garde l'ancienne façon (deux envois
  /// directs) ; sans Internet, la liaison attend la création (dépendance).
  Future<bool> _createAndAttach({
    required String organizationId,
    required String projectId,
    required bool donor,
    required String code,
    required String name,
  }) async {
    final kind = donor ? 'donors' : 'programs';
    final key = donor ? 'donor' : 'program';
    Map<String, dynamic>? record;
    try {
      final created = await _client.dio.post<Map<String, dynamic>>(
        '/organizations/$organizationId/$kind',
        data: {'code': code, 'name': name, 'is_active': true},
        options: await _authorized(),
      );
      record = created.data?[key] as Map<String, dynamic>;
    } on DioException catch (error) {
      if (error.response != null) rethrow;
    }
    // Créé sur le serveur : seule la liaison peut encore attendre le réseau.
    if (record != null) {
      return _attach(organizationId, projectId, kind, key, '${record['id']}');
    }
    final reference = 'local-${const Uuid().v4()}';
    await _createFundingReference(
      organizationId: organizationId,
      donor: donor,
      code: code,
      name: name,
      localReference: reference,
    );
    await _attach(organizationId, projectId, kind, key, reference);
    await _repository.updateLocalDocument(
      collection: 'project.funding',
      organizationId: organizationId,
      query: {'project_id': projectId},
      change: (funding) {
        // Le nouveau bailleur (ou programme) est dans la liste de
        // l'organisation et dans celle du projet, marqué « en attente ».
        final row = {
          'id': reference,
          'code': code,
          'name': name,
          '_sync_status': 'pending',
        };
        funding[kind] = [..._rows(funding[kind]), row];
        funding['project_$kind'] = [..._rows(funding['project_$kind']), row];
        return funding;
      },
    );
    return false;
  }

  /// Relie un bailleur (ou un programme) au projet, ou le met en attente.
  Future<bool> _attach(
    String organizationId,
    String projectId,
    String kind,
    String key,
    String id,
  ) => _repository.mutate(
    collection: 'project.funding.links',
    organizationId: organizationId,
    endpoint: '/organizations/$organizationId/projects/$projectId/$kind',
    method: 'POST',
    payload: {'${key}_id': id},
  );
}

/// Une action qui ne peut pas attendre sans Internet, avec la phrase à
/// montrer (en français).
class OfflineActionException implements Exception {
  const OfflineActionException(this.message);
  final String message;

  @override
  String toString() => message;
}
