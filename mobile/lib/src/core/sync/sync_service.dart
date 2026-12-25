import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../connectivity/connectivity_service.dart';
import '../connectivity/server_status.dart';
import '../database/app_database.dart';
import '../network/api_client.dart';
import 'offline_request_data.dart';

typedef OperationSender =
    Future<Map<String, dynamic>?> Function(OfflineOperation operation);

/// Le bilan d'une synchronisation : combien d'envois réussis, combien d'échecs.
class SyncReport {
  const SyncReport({
    required this.processed,
    required this.succeeded,
    required this.failed,
    required this.conflicts,
    this.authenticationRequired = false,
    this.postponed = 0,
  });

  const SyncReport.empty()
    : processed = 0,
      succeeded = 0,
      failed = 0,
      conflicts = 0,
      postponed = 0,
      authenticationRequired = false;

  final int processed;
  final int succeeded;
  final int failed;
  final int conflicts;

  /// Parmi les échecs : ceux qui repartiront tout seuls (serveur muet ou en
  /// panne). La personne n'a rien à corriger.
  final int postponed;

  /// Jeton expiré ou révoqué : les opérations restent en attente (S-03).
  final bool authenticationRequired;
}

/// Envoie au serveur ce qui attendait, dans l'ordre, sans doublon.
class SyncService {
  SyncService({
    required this.database,
    required this.ownerUserId,
    ConnectivityService? connectivity,
    ApiClient? client,
    FlutterSecureStorage? storage,
    OperationSender? sender,
    this.afterSync,
  }) : _connectivity = connectivity ?? ConnectivityService(),
       _client = client ?? ApiClient(),
       _storage = storage ?? const FlutterSecureStorage(),
       _sender = sender;

  final AppDatabase database;
  final String ownerUserId;
  final ConnectivityService _connectivity;
  final ApiClient _client;
  final FlutterSecureStorage _storage;
  final OperationSender? _sender;

  /// Ce qu'on fait après une synchronisation réussie (ex. : garder les
  /// rapports du jour, de la semaine, du mois et de l'année). Ses erreurs sont ignorées.
  final Future<void> Function()? afterSync;

  StreamSubscription<bool>? _networkSubscription;
  Future<SyncReport>? _running;

  /// S-03 : passe à `true` quand le serveur refuse le jeton (expiré, révoqué)
  /// ou exige un nouveau mot de passe. L'application redemande la connexion ;
  /// les opérations en attente sont conservées et repartent ensuite.
  static final ValueNotifier<bool> authenticationRequired = ValueNotifier(
    false,
  );

  /// Dit si le serveur redemande la connexion.
  static bool requiresAuthentication(DioException error) {
    final status = error.response?.statusCode;
    if (status == 401) return true;
    final data = error.response?.data;
    return status == 403 &&
        data is Map &&
        const {
          'password_change_required',
          'two_factor_setup_required',
        }.contains(data['code']);
  }

  /// Commence.
  Future<void> start() async {
    await _networkSubscription?.cancel();
    _networkSubscription = _connectivity.networkChanges.listen((online) {
      if (online) unawaited(syncNow());
    });
    if (await _connectivity.hasNetwork) unawaited(syncNow());
  }

  /// Arrête.
  Future<void> stop() async {
    await _networkSubscription?.cancel();
    _networkSubscription = null;
  }

  /// Envoie tout de suite ce qui attend.
  ///
  /// [force] : la personne a touché le bouton. On n'attend pas l'heure prévue
  /// du prochain essai, et cet essai ne compte pas dans la limite des dix.
  Future<SyncReport> syncNow({bool force = false}) async {
    // Un seul envoi à la fois. Avec le bouton, on attend la fin de l'autre.
    while (_running != null) {
      if (!force) return const SyncReport.empty();
      try {
        await _running;
      } catch (_) {
        // L'autre envoi a échoué : on fait le nôtre.
      }
    }
    final run = _synchronize(force);
    _running = run;
    try {
      return await run;
    } finally {
      _running = null;
    }
  }

  /// Envoie les actions une par une et fait le bilan.
  Future<SyncReport> _synchronize(bool force) async {
    // Le serveur ne répond pas : inutile d'essayer. Le bouton essaie quand même.
    final reachable = ServerStatus.shared.isOnline;
    if (reachable == false && !force) return const SyncReport.empty();
    if (reachable == null && !await _connectivity.hasNetwork) {
      return const SyncReport.empty();
    }
    var postponed = 0;
    var processed = 0;
    var succeeded = 0;
    var failed = 0;
    var conflicts = 0;
    var authenticationRequired = false;
    final operations = await database.pendingOperations(
      ownerUserId: ownerUserId,
      ignoreDelay: force,
    );
    for (final operation in operations) {
      if (!await _dependencyIsResolved(operation)) continue;
      processed++;
      await database.markOperationSyncing(operation.operationId);
      try {
        final response = await (_sender ?? _send)(operation);
        await database.completeOperationWithResponse(operation, response);
        succeeded++;
      } on DioException catch (error) {
        if (requiresAuthentication(error)) {
          // L'opération repart telle quelle après reconnexion : aucune
          // tentative comptée, aucune perte.
          await database.failOperation(
            operationId: operation.operationId,
            status: 'pending',
            attemptCount: operation.attemptCount,
            error: 'Reconnexion nécessaire',
          );
          authenticationRequired = true;
          SyncService.authenticationRequired.value = true;
          break;
        }
        final result = await _handleDioFailure(operation, error, force);
        failed++;
        if (result == 'conflict') conflicts++;
        if (result == 'retry') postponed++;
        if (error.response == null) break;
      } catch (error) {
        await _scheduleRetry(operation, error.toString(), force);
        failed++;
        postponed++;
      }
    }
    if (!authenticationRequired && afterSync != null) {
      unawaited(afterSync!().catchError((Object _) {}));
    }
    return SyncReport(
      processed: processed,
      succeeded: succeeded,
      failed: failed,
      conflicts: conflicts,
      postponed: postponed,
      authenticationRequired: authenticationRequired,
    );
  }

  /// Dit si l'action d'avant est bien passée.
  Future<bool> _dependencyIsResolved(OfflineOperation operation) async {
    final dependencyId = operation.dependencyOperationId;
    if (dependencyId == null) return true;
    final dependency = await database.operationById(dependencyId);
    return dependency == null;
  }

  /// Envoie, ou met en attente.
  Future<Map<String, dynamic>?> _send(OfflineOperation operation) async {
    final token = await _storage.read(key: 'auth_token');
    if (token == null || token.isEmpty) {
      throw StateError('Session locale absente pour la synchronisation.');
    }
    final mappings = await database.localToRemoteIds(ownerUserId);
    final endpoint = _resolveString(operation.endpoint, mappings);
    final payload = _resolveReferences(
      (jsonDecode(operation.payloadJson) as Map).cast<String, dynamic>(),
      mappings,
    );
    final response = await _client.dio.request<Map<String, dynamic>>(
      endpoint,
      data: await prepareOfflineRequestData(payload, database: database),
      options: Options(
        method: operation.method.toUpperCase(),
        headers: operationHeaders(operation, token),
      ),
    );
    return response.data;
  }

  /// Ce qu'on dit au serveur avec l'action : qui, quel numéro, et depuis
  /// combien de secondes elle attend. Le serveur accepte ainsi ce qui a été
  /// fait avant que le chef coupe un droit. On envoie l'âge, pas l'heure :
  /// une horloge mal réglée ne gêne pas.
  static Map<String, String> operationHeaders(
    OfflineOperation operation,
    String token, {
    DateTime? now,
  }) {
    final age = (now ?? DateTime.now()).difference(operation.createdAt);
    return {
      'Authorization': 'Bearer $token',
      'Idempotency-Key': operation.idempotencyKey,
      if (!age.isNegative) 'X-Offline-Age': '${age.inSeconds}',
    };
  }

  /// Remplace un identifiant du téléphone par celui du serveur.
  String _resolveString(String value, Map<String, String> mappings) {
    var resolved = value;
    for (final entry in mappings.entries) {
      resolved = resolved.replaceAll(entry.key, entry.value);
    }
    return resolved;
  }

  /// Remplace tous les identifiants du téléphone.
  Map<String, dynamic> _resolveReferences(
    Map<String, dynamic> payload,
    Map<String, String> mappings,
  ) => payload.map(
    (key, value) => MapEntry(key, _resolveValue(value, mappings)),
  );

  /// Remplace un identifiant, même rangé dans une liste.
  dynamic _resolveValue(dynamic value, Map<String, String> mappings) {
    if (value is String) return mappings[value] ?? value;
    if (value is List) {
      return value.map((item) => _resolveValue(item, mappings)).toList();
    }
    if (value is Map) {
      return value.map(
        (key, item) => MapEntry('$key', _resolveValue(item, mappings)),
      );
    }
    return value;
  }

  /// Décide quoi faire après un échec : attendre, ou demander de l'aide.
  Future<String> _handleDioFailure(
    OfflineOperation operation,
    DioException error,
    bool force,
  ) async {
    final statusCode = error.response?.statusCode;
    // La réponse du serveur est gardée en JSON : l'écran Synchronisation
    // y retrouve les champs à corriger (H-3).
    final data = error.response?.data;
    final message = data is Map || data is List
        ? jsonEncode(data)
        : data?.toString() ??
              error.message ??
              'Erreur de synchronisation inconnue';
    if (statusCode == 409) {
      await database.failOperation(
        operationId: operation.operationId,
        status: 'conflict',
        attemptCount: operation.attemptCount + 1,
        error: message,
      );
      await database.updateEntitySyncStateForOperation(operation, 'conflict');
      return 'conflict';
    }
    if (statusCode != null &&
        statusCode >= 400 &&
        statusCode < 500 &&
        statusCode != 408 &&
        statusCode != 429) {
      await database.failOperation(
        operationId: operation.operationId,
        status: 'failed',
        attemptCount: operation.attemptCount + 1,
        error: message,
      );
      await database.updateEntitySyncStateForOperation(operation, 'failed');
      return 'failed';
    }
    // Serveur introuvable : la personne n'a rien fait de faux. Cet essai ne
    // compte pas, et le travail ne passe jamais dans « À corriger ».
    final unreachable =
        error.type == DioExceptionType.connectionError ||
        error.type == DioExceptionType.connectionTimeout;
    await _scheduleRetry(operation, message, force || unreachable);
    return 'retry';
  }

  /// Prévoit un nouvel essai, un peu plus tard à chaque fois.
  Future<void> _scheduleRetry(
    OfflineOperation operation,
    String message,
    bool force,
  ) async {
    final attempts = operation.attemptCount + (force ? 0 : 1);
    final exhausted = attempts >= operation.maxAttempts;
    final delaySeconds = min(300, pow(2, min(attempts, 8)).toInt());
    await database.failOperation(
      operationId: operation.operationId,
      status: exhausted ? 'failed' : 'retry',
      attemptCount: attempts,
      error: message,
      nextAttemptAt: exhausted
          ? null
          : DateTime.now().toUtc().add(Duration(seconds: delaySeconds)),
    );
    await database.updateEntitySyncStateForOperation(
      operation,
      exhausted ? 'failed' : 'pending',
    );
  }
}
