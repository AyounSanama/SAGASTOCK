import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/drift.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:uuid/uuid.dart';

import '../database/app_database.dart';
import '../network/api_client.dart';
import 'sync_bootstrap.dart';
import 'offline_request_data.dart';

/// Envoie une action, ou la met en attente s'il n'y a pas Internet.
class OfflineOperationService {
  OfflineOperationService({
    ApiClient? client,
    AppDatabase? database,
    FlutterSecureStorage? storage,
  }) : _client = client ?? ApiClient(),
       _database = database ?? AppDatabase.shared,
       _storage = storage ?? const FlutterSecureStorage();

  final ApiClient _client;
  final AppDatabase _database;
  final FlutterSecureStorage _storage;

  /// Fait l'action, ou la met en attente.
  Future<bool> execute({
    required String method,
    required String endpoint,
    required Map<String, dynamic> payload,
    required String entityType,
    String? organizationId,
  }) async {
    final operationId = const Uuid().v4();
    final token = await _storage.read(key: 'auth_token');
    try {
      await _client.dio.request<void>(
        endpoint,
        data: await prepareOfflineRequestData(payload, database: _database),
        options: Options(
          method: method.toUpperCase(),
          headers: {
            'Authorization': 'Bearer $token',
            'Idempotency-Key': operationId,
          },
        ),
      );
      // Le serveur a la photo : elle quitte le téléphone.
      final photo = '${payload['_attachment_id'] ?? ''}';
      if (photo.isNotEmpty) await _database.deleteAttachment(photo);
      return true;
    } on DioException catch (error) {
      if (error.response != null) rethrow;
    }

    final user = await _cachedUser();
    await _database.enqueueOperation(
      OfflineOperationsCompanion.insert(
        operationId: operationId,
        idempotencyKey: operationId,
        ownerUserId: '${user['id']}',
        organizationId: Value(organizationId),
        entityType: entityType,
        method: method.toUpperCase(),
        endpoint: endpoint,
        payloadJson: jsonEncode(payload),
        createdAt: DateTime.now().toUtc(),
        updatedAt: DateTime.now().toUtc(),
      ),
    );
    return false;
  }

  /// Oublie les envois refusés vers cette adresse : la même action vient d'être
  /// refaite et acceptée. Sans cela, « à corriger » resterait affiché.
  Future<void> forgetRefused(String endpoint) async {
    final user = await _cachedUser();
    final all = await _database.watchOperations('${user['id']}').first;
    for (final operation in all) {
      if (operation.endpoint != endpoint ||
          !const {'failed', 'conflict'}.contains(operation.status)) {
        continue;
      }
      await _database.discardOperation(operation.operationId);
      // Le serveur avait gardé ce refus : on lui dit de l'oublier aussi.
      await execute(
        method: 'DELETE',
        endpoint: '/auth/refused/${operation.idempotencyKey}',
        payload: const {},
        entityType: 'refused',
      );
    }
  }

  /// Combien d'actions attendent d'être envoyées.
  Future<int> pendingCount({String? entityType}) async {
    final user = await _cachedUser();
    return _database.pendingOperationCount(
      '${user['id']}',
      entityType: entityType,
    );
  }

  /// Ce qui attend d'être envoyé vers cette adresse (ex. : les patients créés
  /// sans Internet), pour les montrer tout de suite dans la liste.
  Future<List<Map<String, dynamic>>> pendingPayloads({
    required String endpoint,
    String? entityType,
  }) async {
    final user = await _cachedUser();
    // Toutes les actions de la personne, même celles qui attendent leur
    // prochain essai (une action ratée sans Internet est remise à plus tard).
    final waiting = await _database.watchOperations('${user['id']}').first;
    return [
      for (final operation in waiting)
        if (const {'pending', 'retry', 'syncing'}.contains(operation.status) &&
            operation.endpoint == endpoint &&
            (entityType == null || operation.entityType == entityType))
          (jsonDecode(operation.payloadJson) as Map).cast<String, dynamic>(),
    ];
  }

  /// Envoie ce qui attend.
  Future<void> synchronize() async {
    await SyncBootstrap.syncNow();
  }

  /// La personne gardée sur le téléphone.
  Future<Map<String, dynamic>> _cachedUser() async {
    final encoded = await _storage.read(key: 'cached_user');
    if (encoded == null) throw StateError('Aucune identité locale disponible.');
    return (jsonDecode(encoded) as Map).cast<String, dynamic>();
  }
}
