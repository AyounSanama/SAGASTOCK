import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:uuid/uuid.dart';

import '../../../core/data/local_first_repository.dart';
import '../../../core/data/session_organizations.dart';
import '../../../core/database/app_database.dart';
import '../../../core/network/api_client.dart';
import '../../../core/sync/offline_operation_service.dart';

/// Les réceptions de produits, même sans Internet.
///
/// Créer et valider une réception passent par la file d'attente commune
/// (OfflineOperationService) : sans réseau, l'action est gardée sur le
/// téléphone et part toute seule au retour d'Internet.
class ReceiptService {
  ReceiptService({
    ApiClient? client,
    AppDatabase? database,
    FlutterSecureStorage? storage,
  }) {
    _client = client ?? ApiClient();
    _storage = storage ?? const FlutterSecureStorage();
    _operations = OfflineOperationService(
      client: _client,
      database: database,
      storage: _storage,
    );
    _repository = LocalFirstRepository(
      client: _client,
      storage: _storage,
      database: database,
    );
  }

  late final ApiClient _client;
  late final FlutterSecureStorage _storage;
  late final OfflineOperationService _operations;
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
      collection: 'offline_organizations',
      endpoint: '/organizations',
    ),
  );

  /// Les réceptions (copie du téléphone quand il n'y a pas de réseau).
  Future<List<Map<String, dynamic>>> list(String organizationId) async {
    await syncOutbox();
    return _repository.list(
      collection: _listKey(organizationId),
      organizationId: organizationId,
      endpoint: '/organizations/$organizationId/receipts',
    );
  }

  /// Les choix à proposer.
  Future<Map<String, List<Map<String, dynamic>>>> options(
    String organizationId,
  ) async {
    final cacheKey = 'offline_receipt_options_$organizationId';
    try {
      final response = await _client.dio.get<Map<String, dynamic>>(
        '/organizations/$organizationId/receipts/options',
        options: await _authorized(),
      );
      final data = response.data ?? <String, dynamic>{};
      await _storage.write(key: cacheKey, value: jsonEncode(data));
      return _optionsFrom(data);
    } on DioException catch (error) {
      if (error.response != null) rethrow;
      final cached = await _storage.read(key: cacheKey);
      if (cached == null) rethrow;
      return _optionsFrom(jsonDecode(cached) as Map<String, dynamic>);
    }
  }

  /// Crée une réception. Rend vrai si le serveur l'a reçue, faux si elle
  /// attend sur le téléphone. Sans réseau, une fiche « en attente » est
  /// ajoutée tout de suite à la liste gardée.
  Future<bool> create(
    String organizationId, {
    required Map<String, dynamic> data,
  }) async {
    data['offline_uuid'] ??= const Uuid().v4();
    final online = await _operations.execute(
      method: 'POST',
      endpoint: '/organizations/$organizationId/receipts',
      payload: data,
      entityType: 'receipts',
      organizationId: organizationId,
    );
    if (!online) {
      final cached = await _repository.localList(
        collection: _listKey(organizationId),
        organizationId: organizationId,
      );
      await _repository.cacheList(
        collection: _listKey(organizationId),
        organizationId: organizationId,
        values: [
          {
            ...data,
            'id': 'local-${data['offline_uuid']}',
            'status': 'draft',
            '_sync_status': 'pending',
            '_pending_action': 'create',
          },
          ...cached,
        ],
      );
    }
    return online;
  }

  /// Dit oui à la réception : le stock monte. Rend faux si la validation
  /// attend le réseau (elle partira toute seule ensuite).
  Future<bool> validate(String organizationId, String receiptId) async {
    final online = await _operations.execute(
      method: 'POST',
      endpoint: '/organizations/$organizationId/receipts/$receiptId/validate',
      payload: const {},
      entityType: 'receipts',
      organizationId: organizationId,
    );
    if (!online) {
      final cached = await _repository.localList(
        collection: _listKey(organizationId),
        organizationId: organizationId,
      );
      for (final item in cached.where((item) => '${item['id']}' == receiptId)) {
        item['_sync_status'] = 'pending';
        item['_pending_action'] = 'validate';
      }
      await _repository.cacheList(
        collection: _listKey(organizationId),
        organizationId: organizationId,
        values: cached,
      );
    }
    return online;
  }

  /// Dit si une action attend déjà pour cette réception (pour ne pas la
  /// mettre deux fois dans la file).
  static bool hasPendingAction(Map<String, dynamic> receipt) =>
      receipt['_pending_action'] != null;

  /// Combien d'actions attendent d'être envoyées.
  Future<int> pendingCount() =>
      _operations.pendingCount(entityType: 'receipts');

  /// Envoie ce qui attend.
  Future<void> syncOutbox() => _operations.synchronize();

  /// Le nom de la liste gardée pour une organisation.
  String _listKey(String organizationId) => 'offline_receipts_$organizationId';

  /// Range les choix.
  Map<String, List<Map<String, dynamic>>> _optionsFrom(
    Map<String, dynamic> data,
  ) => {
    'sites': (data['sites'] as List<dynamic>? ?? [])
        .cast<Map<String, dynamic>>(),
    'suppliers': (data['suppliers'] as List<dynamic>? ?? [])
        .cast<Map<String, dynamic>>(),
    'products': (data['products'] as List<dynamic>? ?? [])
        .cast<Map<String, dynamic>>(),
  };
}
