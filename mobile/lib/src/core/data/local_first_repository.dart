import 'dart:convert';

import 'package:crypto/crypto.dart';
import 'package:dio/dio.dart';
import 'package:drift/drift.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:uuid/uuid.dart';

import '../database/app_database.dart';
import '../network/api_client.dart';
import '../text/plain_text.dart';
import 'never_loaded.dart';

/// Lit d'abord sur Internet, garde une copie sur le téléphone, et s'en sert quand le réseau est coupé.
class LocalFirstRepository {
  LocalFirstRepository({
    AppDatabase? database,
    ApiClient? client,
    FlutterSecureStorage? storage,
    Future<String?> Function(String key)? readSecureValue,
  }) : database = database ?? AppDatabase.shared,
       _client = client ?? ApiClient(),
       _storage = storage ?? const FlutterSecureStorage(),
       _readSecureValue = readSecureValue;

  final AppDatabase database;
  final ApiClient _client;
  final FlutterSecureStorage _storage;
  final Future<String?> Function(String key)? _readSecureValue;

  /// Lit une liste.
  /// [onOffline] est appelé quand Internet manque et qu'on prend la copie.
  Future<List<Map<String, dynamic>>> list({
    required String collection,
    required String endpoint,
    String? organizationId,
    Map<String, dynamic> query = const {},
    String responseKey = 'data',
    List<dynamic> Function(Map<String, dynamic>)? responseItems,
    // Où le serveur écrit le nombre de pages, s'il est rangé plus loin.
    Map<String, dynamic> Function(Map<String, dynamic>)? responsePages,
    void Function()? onOffline,
  }) async {
    final identity = await _identity();
    final entityType = _collectionKey(collection, query);
    try {
      final response = await _client.dio.get<Map<String, dynamic>>(
        endpoint,
        queryParameters: query,
        options: await _authorized(),
      );
      final values = <Map<String, dynamic>>[];
      var body = response.data ?? <String, dynamic>{};
      // Le serveur envoie les longues listes par pages. On les prend toutes :
      // sinon, sans Internet, il manquerait des produits ou des FOSA.
      for (var page = 1; ; page++) {
        values.addAll(
          ((responseItems?.call(body) ?? body[responseKey] as List<dynamic>?) ??
                  const [])
              .map((item) => (item as Map).cast<String, dynamic>()),
        );
        final last = _lastPage(responsePages?.call(body) ?? body);
        if (page >= last || page >= _maxPages) break;
        final next = await _client.dio.get<Map<String, dynamic>>(
          endpoint,
          queryParameters: {...query, 'page': page + 1},
          options: await _authorized(),
        );
        body = next.data ?? <String, dynamic>{};
      }
      await database.replaceEntities(
        entityType: entityType,
        ownerUserId: identity.userId,
        organizationId: organizationId,
        payloads: values,
        localIdFor: (payload) => _localId(
          ownerUserId: identity.userId,
          organizationId: organizationId,
          entityType: entityType,
          remoteId: '${payload['id'] ?? jsonEncode(payload)}',
        ),
      );
      await _noteLoaded(identity, collection, organizationId, entityType);
    } on DioException catch (error) {
      if (error.response != null) rethrow;
      onOffline?.call();
      // Sans Internet, on cherche soi-même dans la liste gardée.
      final found = await _searchOffline(collection, organizationId, query);
      if (found != null) {
        NeverLoaded.note(collection, missing: false);
        return found;
      }
      final kept = await localList(
        collection: collection,
        organizationId: organizationId,
        query: query,
      );
      NeverLoaded.note(
        collection,
        missing:
            kept.isEmpty &&
            !await _wasLoaded(identity, collection, organizationId, query),
      );
      return kept;
    }
    return localList(
      collection: collection,
      organizationId: organizationId,
      query: query,
    );
  }

  /// Retient que cette liste est arrivée, même si elle est vide.
  Future<void> _noteLoaded(
    _LocalIdentity identity,
    String collection,
    String? organizationId,
    String entityType,
  ) async {
    NeverLoaded.note(collection, missing: false);
    final mark = '$entityType#recue';
    await database.putEntity(
      localId: _localId(
        ownerUserId: identity.userId,
        organizationId: organizationId,
        entityType: mark,
        remoteId: 'recue',
      ),
      entityType: mark,
      ownerUserId: identity.userId,
      organizationId: organizationId,
      payload: const {},
    );
  }

  /// Dit si cette liste, ou la liste entière quand on cherche un mot, est
  /// déjà arrivée une fois sur ce téléphone.
  Future<bool> _wasLoaded(
    _LocalIdentity identity,
    String collection,
    String? organizationId,
    Map<String, dynamic> query,
  ) async {
    for (final asked in [
      query,
      if (query.containsKey('search')) ...[
        {...query}..remove('search'),
        {...query, 'search': ''},
      ],
    ]) {
      final marks = await database.entitiesFor(
        entityType: '${_collectionKey(collection, asked)}#recue',
        ownerUserId: identity.userId,
        organizationId: organizationId,
      );
      if (marks.isNotEmpty) return true;
    }
    return false;
  }

  /// Cherche un mot dans la liste entière gardée sur le téléphone.
  /// Rend `null` si on ne cherche rien, ou si la liste n'a jamais été gardée.
  Future<List<Map<String, dynamic>>?> _searchOffline(
    String collection,
    String? organizationId,
    Map<String, dynamic> query,
  ) async {
    final term = plainText('${query['search'] ?? ''}');
    if (term.isEmpty) return null;
    // Certains écrans gardent la liste avec « search » vide, d'autres sans.
    for (final whole in [
      {...query}..remove('search'),
      {...query, 'search': ''},
    ]) {
      final rows = await localList(
        collection: collection,
        organizationId: organizationId,
        query: whole,
      );
      if (rows.isNotEmpty) {
        return rows.where((row) => recordContains(row, term)).toList();
      }
    }
    return null;
  }

  /// Lit la copie gardée sur le téléphone, sans Internet.
  Future<List<Map<String, dynamic>>> localList({
    required String collection,
    String? organizationId,
    Map<String, dynamic> query = const {},
    bool includeDeleted = false,
  }) async {
    final identity = await _identity();
    final rows = await database.entitiesFor(
      includeDeleted: includeDeleted,
      entityType: _collectionKey(collection, query),
      ownerUserId: identity.userId,
      organizationId: organizationId,
    );
    return rows.map((row) => row.payload).toList(growable: false);
  }

  /// Suit le nombre d'actions qui attendent l'envoi, pour la personne connectée.
  Stream<int> pendingCount() async* {
    final identity = await _identity();
    yield* database.watchPendingOperationCount(identity.userId);
  }

  /// Garde une copie de cette liste.
  Future<void> cacheList({
    required String collection,
    required String? organizationId,
    required List<Map<String, dynamic>> values,
    Map<String, dynamic> query = const {},
  }) async {
    final identity = await _identity();
    final entityType = _collectionKey(collection, query);
    await database.replaceEntities(
      entityType: entityType,
      ownerUserId: identity.userId,
      organizationId: organizationId,
      payloads: values,
      localIdFor: (payload) => _localId(
        ownerUserId: identity.userId,
        organizationId: organizationId,
        entityType: entityType,
        remoteId: '${payload['id']}',
      ),
    );
  }

  /// Lit une fiche sur Internet, sinon sa copie.
  /// [onOffline] est appelé quand Internet manque et qu'on prend la copie.
  /// [pagedKey] : le nom d'une liste de la fiche que le serveur envoie par
  /// pages (ex. : « facilities »). On prend toutes les pages, sinon il
  /// manquerait des FOSA après la vingtième.
  Future<Map<String, dynamic>> document({
    required String collection,
    required String endpoint,
    String? organizationId,
    Map<String, dynamic> query = const {},
    void Function()? onOffline,
    String? pagedKey,
  }) async {
    final identity = await _identity();
    final entityType = _collectionKey(collection, query);
    try {
      final response = await _client.dio.get<Map<String, dynamic>>(
        endpoint,
        queryParameters: query,
        options: await _authorized(),
      );
      final payload = response.data ?? <String, dynamic>{};
      final paged = payload[pagedKey];
      if (paged is Map) {
        final items = [...?paged['data'] as List<dynamic>?];
        final last = _lastPage(paged.cast<String, dynamic>());
        for (var page = 2; page <= last && page <= _maxPages; page++) {
          final next = await _client.dio.get<Map<String, dynamic>>(
            endpoint,
            queryParameters: {...query, 'page': page},
            options: await _authorized(),
          );
          final more = next.data?[pagedKey];
          items.addAll(
            (more is Map ? more['data'] as List? : null) ?? const [],
          );
        }
        payload[pagedKey!] = {...paged.cast<String, dynamic>(), 'data': items};
      }
      await database.replaceEntities(
        entityType: entityType,
        ownerUserId: identity.userId,
        organizationId: organizationId,
        payloads: [payload],
        localIdFor: (_) => _localId(
          ownerUserId: identity.userId,
          organizationId: organizationId,
          entityType: entityType,
          remoteId: 'document',
        ),
      );
    } on DioException catch (error) {
      if (error.response != null) rethrow;
      onOffline?.call();
    }
    final local = await database.entitiesFor(
      entityType: entityType,
      ownerUserId: identity.userId,
      organizationId: organizationId,
    );
    // Plusieurs copies peuvent exister (avec ou sans organisation) : on prend
    // la plus récente, déjà en tête de liste. « single » plantait (22/12/2026).
    NeverLoaded.note(collection, missing: local.isEmpty);
    if (local.isEmpty) return <String, dynamic>{};
    final exact = local.where(
      (row) => organizationId == null
          ? row.organizationId == null
          : row.organizationId == organizationId,
    );
    return (exact.isNotEmpty ? exact.first : local.first).payload;
  }

  /// Envoie un changement. Sans Internet, il attend son tour.
  Future<bool> mutate({
    required String collection,
    String? organizationId,
    required String endpoint,
    required String method,
    required Map<String, dynamic> payload,
    Map<String, dynamic>? optimisticPayload,
    String? remoteId,
    Map<String, dynamic> collectionQuery = const {},
    // Le numéro « local-… » choisi d'avance, quand une autre action doit
    // pouvoir s'en servir tout de suite (ex. : relier un bailleur créé sans
    // Internet à un projet).
    String? localReference,
  }) async {
    final identity = await _identity();
    final operationId = const Uuid().v4();
    try {
      final authorized = await _authorized();
      await _client.dio.request<void>(
        endpoint,
        data: payload,
        options: authorized.copyWith(
          method: method.toUpperCase(),
          headers: {...?authorized.headers, 'Idempotency-Key': operationId},
        ),
      );
      return true;
    } on DioException catch (error) {
      if (error.response != null) rethrow;
    }

    final localId = remoteId ?? localReference ?? 'local-$operationId';
    final databaseLocalId = _localId(
      ownerUserId: identity.userId,
      organizationId: organizationId,
      entityType: _collectionKey(collection, collectionQuery),
      remoteId: localId,
    );
    final localPayload = <String, dynamic>{
      ...?optimisticPayload,
      if (optimisticPayload == null) ...payload,
      'id': localId,
      '_sync_status': 'pending',
      '_operation_id': operationId,
    };
    String? dependencyOperationId;
    // On regarde aussi dans les listes (ex. : « donor_ids ») : une fiche créée
    // sans Internet doit partir avant celle qui l'utilise.
    for (final value in _localReferences(<Object?>[endpoint, payload])) {
      dependencyOperationId ??= await database.dependencyForLocalReference(
        identity.userId,
        value,
      );
    }
    await database.transaction(() async {
      await database.putEntity(
        localId: databaseLocalId,
        entityType: _collectionKey(collection, collectionQuery),
        ownerUserId: identity.userId,
        organizationId: organizationId,
        remoteId: remoteId,
        payload: localPayload,
        syncState: 'pending',
      );
      await database.enqueueOperation(
        OfflineOperationsCompanion.insert(
          operationId: operationId,
          idempotencyKey: operationId,
          ownerUserId: identity.userId,
          organizationId: Value(organizationId),
          entityType: collection,
          localEntityId: Value(databaseLocalId),
          method: method.toUpperCase(),
          endpoint: endpoint,
          payloadJson: jsonEncode(payload),
          dependencyOperationId: Value(dependencyOperationId),
          createdAt: DateTime.now().toUtc(),
          updatedAt: DateTime.now().toUtc(),
        ),
      );
    });
    return false;
  }

  /// Archive ou ressort une fiche. Sans Internet, cela attend.
  Future<bool> mutateEntityState({
    required String collection,
    required String? organizationId,
    required String remoteId,
    required String endpoint,
    required bool deleted,
    String method = 'POST',
  }) async {
    final identity = await _identity();
    final operationId = const Uuid().v4();
    try {
      final authorized = await _authorized();
      await _client.dio.request<void>(
        endpoint,
        options: authorized.copyWith(
          method: method.toUpperCase(),
          headers: {...?authorized.headers, 'Idempotency-Key': operationId},
        ),
      );
      return true;
    } on DioException catch (error) {
      if (error.response != null) rethrow;
    }
    await database.transaction(() async {
      await database.markRemoteEntity(
        ownerUserId: identity.userId,
        organizationId: organizationId,
        remoteId: remoteId,
        deleted: deleted,
        syncState: 'pending',
      );
      await database.enqueueOperation(
        OfflineOperationsCompanion.insert(
          operationId: operationId,
          idempotencyKey: operationId,
          ownerUserId: identity.userId,
          organizationId: Value(organizationId),
          entityType: collection,
          localEntityId: Value(remoteId),
          method: method.toUpperCase(),
          endpoint: endpoint,
          payloadJson: '{}',
          createdAt: DateTime.now().toUtc(),
          updatedAt: DateTime.now().toUtc(),
        ),
      );
    });
    return false;
  }

  /// Change la copie d'une fiche gardée sur le téléphone (ex. : ajouter un
  /// bailleur créé sans Internet dans les choix du projet), sans réseau.
  Future<void> updateLocalDocument({
    required String collection,
    String? organizationId,
    Map<String, dynamic> query = const {},
    required Map<String, dynamic> Function(Map<String, dynamic> current) change,
  }) async {
    final identity = await _identity();
    final entityType = _collectionKey(collection, query);
    final rows = await database.entitiesFor(
      entityType: entityType,
      ownerUserId: identity.userId,
      organizationId: organizationId,
    );
    final current = rows.isEmpty
        ? <String, dynamic>{}
        : Map<String, dynamic>.from(rows.first.payload);
    await database.replaceEntities(
      entityType: entityType,
      ownerUserId: identity.userId,
      organizationId: organizationId,
      payloads: [change(current)],
      localIdFor: (_) => _localId(
        ownerUserId: identity.userId,
        organizationId: organizationId,
        entityType: entityType,
        remoteId: 'document',
      ),
    );
  }

  /// Trouve tous les numéros « local-… » cachés dans une demande, même
  /// rangés dans une liste ou une fiche.
  static Iterable<String> _localReferences(Object? value) sync* {
    if (value is String && value.startsWith('local-')) yield value;
    if (value is Iterable) {
      for (final item in value) {
        yield* _localReferences(item);
      }
    }
    if (value is Map) {
      for (final item in value.values) {
        yield* _localReferences(item);
      }
    }
  }

  /// Suit une liste : l'écran change tout seul quand elle change.
  Stream<List<Map<String, dynamic>>> watch({
    required String collection,
    required String ownerUserId,
    String? organizationId,
    Map<String, dynamic> query = const {},
  }) {
    final entityType = _collectionKey(collection, query);
    final selection = database.select(database.localEntities)
      ..where(
        (row) =>
            row.entityType.equals(entityType) &
            row.ownerUserId.equals(ownerUserId) &
            row.isDeleted.equals(false),
      );
    if (organizationId == null) {
      selection.where((row) => row.organizationId.isNull());
    } else {
      selection.where((row) => row.organizationId.equals(organizationId));
    }
    selection.orderBy([(row) => OrderingTerm.desc(row.updatedAt)]);
    return selection.watch().map(
      (rows) => rows.map((row) => row.payload).toList(growable: false),
    );
  }

  /// Une sécurité : jamais plus de cent pages pour une seule liste.
  static const _maxPages = 100;

  /// Le nombre de pages annoncé par le serveur (1 si la liste est entière).
  int _lastPage(Map<String, dynamic> body) {
    final meta = body['meta'];
    final value = body['last_page'] ?? (meta is Map ? meta['last_page'] : null);
    return value is num ? value.toInt() : 1;
  }

  /// Joint la clé de la personne à la demande.
  Future<Options> _authorized() async => Options(
    headers: {'Authorization': 'Bearer ${await _read('auth_token')}'},
  );

  /// Retrouve la personne connectée.
  Future<_LocalIdentity> _identity() async {
    final value = await _read('cached_user');
    if (value == null) {
      throw StateError('Aucune identité locale disponible.');
    }
    final user = (jsonDecode(value) as Map).cast<String, dynamic>();
    final id = '${user['id'] ?? ''}';
    if (id.isEmpty) throw StateError('Identité locale invalide.');
    return _LocalIdentity(id);
  }

  /// Lit dans le coffre du téléphone.
  Future<String?> _read(String key) =>
      _readSecureValue?.call(key) ?? _storage.read(key: key);

  /// Donne un nom à chaque liste gardée, selon ses filtres.
  String _collectionKey(String collection, Map<String, dynamic> query) {
    final sorted = Map.fromEntries(
      query.entries.toList()..sort((a, b) => a.key.compareTo(b.key)),
    );
    final signature = sha256
        .convert(utf8.encode(jsonEncode(sorted)))
        .toString();
    return '$collection:$signature';
  }

  /// Fabrique un identifiant unique pour la copie.
  String _localId({
    required String ownerUserId,
    required String? organizationId,
    required String entityType,
    required String remoteId,
  }) => sha256
      .convert(
        utf8.encode(
          '$ownerUserId:${organizationId ?? 'global'}:$entityType:$remoteId',
        ),
      )
      .toString();
}

/// La personne dont on garde les données sur ce téléphone.
class _LocalIdentity {
  const _LocalIdentity(this.userId);

  final String userId;
}
