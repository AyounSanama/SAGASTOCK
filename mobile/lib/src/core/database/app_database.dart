import 'dart:convert';

import 'package:drift/drift.dart';

import 'database_connection.dart';

part 'app_database.g.dart';

/// Le tiroir des copies : une ligne par fiche gardée sur le téléphone.
class LocalEntities extends Table {
  /// L'identifiant sur le téléphone.
  TextColumn get localId => text()();

  /// La sorte de fiche.
  TextColumn get entityType => text()();

  /// La personne à qui appartient la fiche.
  TextColumn get ownerUserId => text()();

  /// L'organisation de la personne.
  TextColumn get organizationId => text().nullable()();

  /// L'identifiant sur le serveur.
  TextColumn get remoteId => text().nullable()();

  /// Le contenu de la fiche.
  TextColumn get payloadJson => text()();

  /// Envoyée, ou en attente.
  TextColumn get syncState => text().withDefault(const Constant('synced'))();

  /// La version connue du serveur.
  TextColumn get serverVersion => text().nullable()();

  /// Archivée ou non.
  BoolColumn get isDeleted => boolean().withDefault(const Constant(false))();

  /// Créée quand.
  DateTimeColumn get createdAt => dateTime()();

  /// Changée quand.
  DateTimeColumn get updatedAt => dateTime()();

  /// Échangée avec le serveur quand.
  DateTimeColumn get lastSyncedAt => dateTime().nullable()();

  /// Ce qui rend chaque ligne unique.
  @override
  Set<Column<Object>> get primaryKey => {localId};
}

/// La file d'attente : ce qui a été fait sans Internet et reste à envoyer.
class OfflineOperations extends Table {
  /// Le numéro de l'action.
  TextColumn get operationId => text()();

  /// Le numéro qui évite de faire deux fois la même action.
  TextColumn get idempotencyKey => text().unique()();

  /// La personne à qui appartient la fiche.
  TextColumn get ownerUserId => text()();

  /// L'organisation de la personne.
  TextColumn get organizationId => text().nullable()();

  /// La sorte de fiche.
  TextColumn get entityType => text()();

  /// La fiche concernée.
  TextColumn get localEntityId => text().nullable()();

  /// Créer, modifier ou archiver.
  TextColumn get method => text()();

  /// L'adresse sur le serveur.
  TextColumn get endpoint => text()();

  /// Le contenu de la fiche.
  TextColumn get payloadJson => text()();

  /// L'action à envoyer avant celle-ci.
  TextColumn get dependencyOperationId => text().nullable()();

  /// Où en est l'action.
  TextColumn get status => text().withDefault(const Constant('pending'))();

  /// Combien d'essais déjà faits.
  IntColumn get attemptCount => integer().withDefault(const Constant(0))();

  /// Combien d'essais au plus.
  IntColumn get maxAttempts => integer().withDefault(const Constant(10))();

  /// Quand réessayer.
  DateTimeColumn get nextAttemptAt => dateTime().nullable()();

  /// La dernière erreur.
  TextColumn get lastError => text().nullable()();

  /// Créée quand.
  DateTimeColumn get createdAt => dateTime()();

  /// Changée quand.
  DateTimeColumn get updatedAt => dateTime()();

  /// Ce qui rend chaque ligne unique.
  @override
  Set<Column<Object>> get primaryKey => {operationId};
}

/// Se souvient de la dernière fois où l'on a échangé avec le serveur.
class SynchronizationStates extends Table {
  /// L'endroit concerné.
  TextColumn get scopeKey => text()();

  /// La personne à qui appartient la fiche.
  TextColumn get ownerUserId => text()();

  /// L'organisation de la personne.
  TextColumn get organizationId => text().nullable()();

  /// La sorte de fiche.
  TextColumn get entityType => text()();

  /// Où l'on s'est arrêté.
  TextColumn get cursor => text().nullable()();

  /// La version connue du serveur.
  TextColumn get serverVersion => text().nullable()();

  /// Dernière lecture.
  DateTimeColumn get lastPulledAt => dateTime().nullable()();

  /// Dernier envoi.
  DateTimeColumn get lastPushedAt => dateTime().nullable()();

  /// La dernière erreur.
  TextColumn get lastError => text().nullable()();

  /// Changée quand.
  DateTimeColumn get updatedAt => dateTime()();

  /// Ce qui rend chaque ligne unique.
  @override
  Set<Column<Object>> get primaryKey => {scopeKey};
}

/// Les photos d'ordonnances qui attendent d'être envoyées (lot C2).
class PrivateAttachments extends Table {
  /// Le numéro de la photo.
  TextColumn get attachmentId => text()();

  /// La photo elle-même.
  BlobColumn get content => blob()();

  /// Prise quand.
  DateTimeColumn get createdAt => dateTime()();

  /// Ce qui rend chaque ligne unique.
  @override
  Set<Column<Object>> get primaryKey => {attachmentId};
}

@DriftDatabase(
  tables: [
    LocalEntities,
    OfflineOperations,
    SynchronizationStates,
    PrivateAttachments,
  ],
)
/// La petite base de données du téléphone.
class AppDatabase extends _$AppDatabase {
  AppDatabase() : super(openPharmaCareDatabase());

  AppDatabase.forTesting(super.executor);

  static final AppDatabase shared = AppDatabase();

  /// Ouvre la base dès le démarrage : une ancienne base est ainsi chiffrée
  /// tout de suite, même si personne n'est connecté.
  Future<void> warmUp() => customSelect('SELECT 1').get();

  /// Le numéro de version de la base.
  @override
  int get schemaVersion => 2;

  /// Version 2 : le tiroir des photos s'ajoute, sans toucher au reste.
  @override
  MigrationStrategy get migration => MigrationStrategy(
    onUpgrade: (migrator, from, to) async {
      if (from < 2) await migrator.createTable(privateAttachments);
    },
  );

  /// Range une photo.
  Future<void> putAttachment(String id, Uint8List content) =>
      into(privateAttachments).insert(
        PrivateAttachmentsCompanion.insert(
          attachmentId: id,
          content: content,
          createdAt: DateTime.now().toUtc(),
        ),
      );

  /// Relit une photo, ou rien.
  Future<Uint8List?> attachmentBytes(String id) async => (await (select(
    privateAttachments,
  )..where((row) => row.attachmentId.equals(id))).getSingleOrNull())?.content;

  /// Efface une photo.
  Future<void> deleteAttachment(String id) => (delete(
    privateAttachments,
  )..where((row) => row.attachmentId.equals(id))).go();

  /// Les actions dont la photo est encore un fichier (anciennes versions).
  Future<List<OfflineOperation>> operationsWithPhotoFile() async => [
    for (final operation in await select(offlineOperations).get())
      if ('${operation.payload['_attachment_path'] ?? ''}'.isNotEmpty)
        operation,
  ];

  /// Change le contenu d'une action, sans toucher à son état.
  Future<void> replaceOperationPayload(
    String operationId,
    Map<String, dynamic> payload,
  ) =>
      (update(
        offlineOperations,
      )..where((row) => row.operationId.equals(operationId))).write(
        OfflineOperationsCompanion(payloadJson: Value(jsonEncode(payload))),
      );

  /// Efface les photos prises avant [limit] qu'aucune action n'utilise.
  Future<void> deleteForgottenAttachments(DateTime limit) async {
    final used = {
      for (final operation in await select(offlineOperations).get())
        '${operation.payload['_attachment_id'] ?? ''}',
    };
    await (delete(privateAttachments)..where(
          (row) =>
              row.createdAt.isSmallerThanValue(limit) &
              row.attachmentId.isNotIn(used),
        ))
        .go();
  }

  /// Range une fiche.
  Future<void> putEntity({
    required String localId,
    required String entityType,
    required String ownerUserId,
    required Map<String, dynamic> payload,
    String? organizationId,
    String? remoteId,
    String syncState = 'synced',
    String? serverVersion,
    bool isDeleted = false,
    DateTime? lastSyncedAt,
  }) async {
    final now = DateTime.now().toUtc();
    await into(localEntities).insertOnConflictUpdate(
      LocalEntitiesCompanion.insert(
        localId: localId,
        entityType: entityType,
        ownerUserId: ownerUserId,
        organizationId: Value(organizationId),
        remoteId: Value(remoteId),
        payloadJson: jsonEncode(payload),
        syncState: Value(syncState),
        serverVersion: Value(serverVersion),
        isDeleted: Value(isDeleted),
        createdAt: now,
        updatedAt: now,
        lastSyncedAt: Value(lastSyncedAt?.toUtc()),
      ),
    );
  }

  /// Lit les fiches d'une personne et de son organisation, jamais celles d'une autre.
  Future<List<LocalEntity>> entitiesFor({
    required String entityType,
    required String ownerUserId,
    String? organizationId,
    bool includeDeleted = false,
  }) {
    final query = select(localEntities)
      ..where(
        (row) =>
            row.entityType.equals(entityType) &
            row.ownerUserId.equals(ownerUserId),
      );
    if (organizationId != null) {
      query.where((row) => row.organizationId.equals(organizationId));
    }
    if (!includeDeleted) {
      query.where((row) => row.isDeleted.equals(false));
    }
    query.orderBy([(row) => OrderingTerm.desc(row.updatedAt)]);
    return query.get();
  }

  /// Remplace l'ancienne copie, sans perdre ce qui attend d'être envoyé.
  Future<void> replaceEntities({
    required String entityType,
    required String ownerUserId,
    required List<Map<String, dynamic>> payloads,
    String? organizationId,
    required String Function(Map<String, dynamic>) localIdFor,
  }) async {
    await transaction(() async {
      final removal = delete(localEntities)
        ..where(
          (row) =>
              row.entityType.equals(entityType) &
              row.ownerUserId.equals(ownerUserId) &
              row.syncState.equals('synced'),
        );
      if (organizationId == null) {
        removal.where((row) => row.organizationId.isNull());
      } else {
        removal.where((row) => row.organizationId.equals(organizationId));
      }
      await removal.go();
      for (final payload in payloads) {
        await putEntity(
          localId: localIdFor(payload),
          entityType: entityType,
          ownerUserId: ownerUserId,
          organizationId: organizationId,
          remoteId: payload['id']?.toString(),
          payload: payload,
          lastSyncedAt: DateTime.now().toUtc(),
        );
      }
    });
  }

  /// Marque une fiche comme archivée ou non.
  /// [organizationId] vide : fiche commune à toutes les organisations
  /// (par exemple les comptes).
  Future<void> markRemoteEntity({
    required String ownerUserId,
    required String? organizationId,
    required String remoteId,
    required bool deleted,
    required String syncState,
  }) =>
      (update(localEntities)..where(
            (row) =>
                row.ownerUserId.equals(ownerUserId) &
                (organizationId == null
                    ? row.organizationId.isNull()
                    : row.organizationId.equals(organizationId)) &
                row.remoteId.equals(remoteId),
          ))
          .write(
            LocalEntitiesCompanion(
              isDeleted: Value(deleted),
              syncState: Value(syncState),
              updatedAt: Value(DateTime.now().toUtc()),
            ),
          );

  /// Change l'état d'envoi de la fiche.
  Future<void> updateEntitySyncStateForOperation(
    OfflineOperation operation,
    String state,
  ) async {
    final reference = operation.localEntityId;
    if (reference == null) return;
    final rows =
        await (select(localEntities)..where(
              (row) =>
                  row.ownerUserId.equals(operation.ownerUserId) &
                  (row.localId.equals(reference) |
                      row.remoteId.equals(reference)),
            ))
            .get();
    for (final row in rows) {
      final payload = row.payload;
      if (state == 'synced') {
        payload.remove('_operation_id');
      }
      payload['_sync_status'] = state;
      await (update(
        localEntities,
      )..where((item) => item.localId.equals(row.localId))).write(
        LocalEntitiesCompanion(
          payloadJson: Value(jsonEncode(payload)),
          syncState: Value(state),
          updatedAt: Value(DateTime.now().toUtc()),
          lastSyncedAt: state == 'synced'
              ? Value(DateTime.now().toUtc())
              : const Value.absent(),
        ),
      );
    }
  }

  /// Ajoute une action à la file d'attente.
  Future<void> enqueueOperation(OfflineOperationsCompanion operation) => into(
    offlineOperations,
  ).insert(operation, mode: InsertMode.insertOrIgnore);

  /// Les actions qui attendent.
  Future<List<OfflineOperation>> pendingOperations({
    required String ownerUserId,
    int limit = 100,
    // Vrai : ne pas attendre l'heure prévue du prochain essai.
    bool ignoreDelay = false,
  }) {
    final now = DateTime.now().toUtc();
    final query = select(offlineOperations)
      ..where(
        (row) =>
            row.ownerUserId.equals(ownerUserId) &
            row.status.isIn(const ['pending', 'retry']) &
            (Constant(ignoreDelay) |
                row.nextAttemptAt.isNull() |
                row.nextAttemptAt.isSmallerOrEqualValue(now)),
      )
      // L'heure est gardée à la seconde : deux gestes très rapprochés partent
      // dans l'ordre où ils ont été enregistrés.
      ..orderBy([
        (row) => OrderingTerm.asc(row.createdAt),
        (row) => OrderingTerm.asc(row.rowId),
      ])
      ..limit(limit);
    return query.get();
  }

  /// Retrouve une action.
  Future<OfflineOperation?> operationById(String operationId) => (select(
    offlineOperations,
  )..where((row) => row.operationId.equals(operationId))).getSingleOrNull();

  /// Trouve l'action qu'il faut envoyer avant celle-ci.
  Future<String?> dependencyForLocalReference(
    String ownerUserId,
    String localReference,
  ) async {
    final entities = await (select(
      localEntities,
    )..where((row) => row.ownerUserId.equals(ownerUserId))).get();
    for (final entity in entities) {
      if ('${entity.payload['id']}' != localReference) continue;
      final operation =
          await (select(offlineOperations)..where(
                (row) =>
                    row.ownerUserId.equals(ownerUserId) &
                    row.localEntityId.equals(entity.localId),
              ))
              .getSingleOrNull();
      return operation?.operationId;
    }
    return null;
  }

  /// Relie les identifiants du téléphone à ceux du serveur.
  Future<Map<String, String>> localToRemoteIds(String ownerUserId) async {
    final entities =
        await (select(localEntities)..where(
              (row) =>
                  row.ownerUserId.equals(ownerUserId) &
                  row.remoteId.isNotNull(),
            ))
            .get();
    return {
      for (final entity in entities)
        if (entity.payload['_local_id'] is String)
          entity.payload['_local_id'] as String: entity.remoteId!,
    };
  }

  /// Termine une action et garde la réponse du serveur.
  Future<void> completeOperationWithResponse(
    OfflineOperation operation,
    Map<String, dynamic>? response,
  ) async {
    await transaction(() async {
      final reference = operation.localEntityId;
      if (reference != null && response != null) {
        final entity =
            await (select(localEntities)..where(
                  (row) =>
                      row.ownerUserId.equals(operation.ownerUserId) &
                      row.localId.equals(reference),
                ))
                .getSingleOrNull();
        final serverPayload = _serverEntity(response);
        final serverId = serverPayload?['id']?.toString();
        if (entity != null && serverPayload != null && serverId != null) {
          final previous = entity.payload;
          final localId = '${previous['id']}';
          final payload = <String, dynamic>{
            ...previous,
            ...serverPayload,
            '_local_id': localId,
            '_sync_status': 'synced',
          }..remove('_operation_id');
          await (update(
            localEntities,
          )..where((row) => row.localId.equals(entity.localId))).write(
            LocalEntitiesCompanion(
              remoteId: Value(serverId),
              payloadJson: Value(jsonEncode(payload)),
              syncState: const Value('synced'),
              updatedAt: Value(DateTime.now().toUtc()),
              lastSyncedAt: Value(DateTime.now().toUtc()),
            ),
          );
        }
      }
      await completeOperation(operation.operationId);
    });
  }

  /// Trouve la fiche dans la réponse du serveur.
  Map<String, dynamic>? _serverEntity(Map<String, dynamic> response) {
    if (response['id'] != null) return response;
    for (final value in response.values) {
      if (value is Map && value['id'] != null) {
        return Map<String, dynamic>.from(value);
      }
    }
    return null;
  }

  /// Marque une action comme « en train de partir ».
  Future<void> markOperationSyncing(String operationId) =>
      (update(
        offlineOperations,
      )..where((row) => row.operationId.equals(operationId))).write(
        OfflineOperationsCompanion(
          status: const Value('syncing'),
          updatedAt: Value(DateTime.now().toUtc()),
        ),
      );

  /// Termine une action.
  /// Sa photo part avec elle : le serveur l'a reçue, ou l'action est
  /// abandonnée.
  Future<void> completeOperation(String operationId) => transaction(() async {
    final operation = await operationById(operationId);
    final photo = '${operation?.payload['_attachment_id'] ?? ''}';
    if (photo.isNotEmpty) await deleteAttachment(photo);
    await (delete(
      offlineOperations,
    )..where((row) => row.operationId.equals(operationId))).go();
  });

  /// Note qu'une action n'est pas passée.
  Future<void> failOperation({
    required String operationId,
    required String status,
    required int attemptCount,
    required String error,
    DateTime? nextAttemptAt,
  }) =>
      (update(
        offlineOperations,
      )..where((row) => row.operationId.equals(operationId))).write(
        OfflineOperationsCompanion(
          status: Value(status),
          attemptCount: Value(attemptCount),
          lastError: Value(error),
          nextAttemptAt: Value(nextAttemptAt?.toUtc()),
          updatedAt: Value(DateTime.now().toUtc()),
        ),
      );

  /// Suit le nombre d'actions en attente.
  Stream<int> watchPendingOperationCount(
    String ownerUserId, {
    String? entityType,
  }) {
    final count = offlineOperations.operationId.count();
    final query = selectOnly(offlineOperations)..addColumns([count]);
    var predicate =
        offlineOperations.ownerUserId.equals(ownerUserId) &
        offlineOperations.status.isIn(const ['pending', 'retry', 'syncing']);
    if (entityType != null) {
      predicate = predicate & offlineOperations.entityType.equals(entityType);
    }
    query.where(predicate);
    return query.watchSingle().map((row) => row.read(count) ?? 0);
  }

  /// Suit toutes les actions de la personne, la plus ancienne d'abord (H-6).
  Stream<List<OfflineOperation>> watchOperations(String ownerUserId) =>
      (select(offlineOperations)
            ..where((row) => row.ownerUserId.equals(ownerUserId))
            ..orderBy([(row) => OrderingTerm.asc(row.createdAt)]))
          .watch();

  /// Suit le nombre d'actions refusées par le serveur, « À corriger » (H-3).
  Stream<int> watchBlockedOperationCount(String ownerUserId) {
    final count = offlineOperations.operationId.count();
    final query = selectOnly(offlineOperations)
      ..addColumns([count])
      ..where(
        offlineOperations.ownerUserId.equals(ownerUserId) &
            offlineOperations.status.isIn(const ['failed', 'conflict']),
      );
    return query.watchSingle().map((row) => row.read(count) ?? 0);
  }

  /// Remet une action dans la file, avec ses informations corrigées si on
  /// les donne (H-3 : par exemple un code déjà pris remplacé par un autre).
  Future<void> retryOperation(
    String operationId, {
    Map<String, dynamic>? payload,
  }) async {
    final operation = await operationById(operationId);
    if (operation == null) return;
    await (update(
      offlineOperations,
    )..where((row) => row.operationId.equals(operationId))).write(
      OfflineOperationsCompanion(
        status: const Value('pending'),
        attemptCount: const Value(0),
        lastError: const Value(null),
        nextAttemptAt: const Value(null),
        payloadJson: payload == null
            ? const Value.absent()
            : Value(jsonEncode(payload)),
        updatedAt: Value(DateTime.now().toUtc()),
      ),
    );
    await updateEntitySyncStateForOperation(operation, 'pending');
  }

  /// Abandonne une action, et celles qui attendaient qu'elle passe.
  /// Une fiche créée sur le téléphone disparaît ; une fiche archivée en
  /// attente revient. Rend le nombre d'actions abandonnées.
  Future<int> discardOperation(String operationId) => transaction(() async {
    final toDiscard = <OfflineOperation>[];
    final queue = [operationId];
    while (queue.isNotEmpty) {
      final current = await operationById(queue.removeLast());
      if (current == null) continue;
      toDiscard.add(current);
      final children =
          await (select(offlineOperations)..where(
                (row) => row.dependencyOperationId.equals(current.operationId),
              ))
              .get();
      queue.addAll(children.map((child) => child.operationId));
    }
    for (final operation in toDiscard) {
      final reference = operation.localEntityId;
      if (reference != null) {
        final created = operation.method == 'POST';
        final rows =
            await (select(localEntities)..where(
                  (row) =>
                      row.ownerUserId.equals(operation.ownerUserId) &
                      (row.localId.equals(reference) |
                          row.remoteId.equals(reference)),
                ))
                .get();
        for (final row in rows) {
          if (created && row.remoteId == null) {
            // Jamais arrivée sur le serveur : on l'efface du téléphone.
            await (delete(
              localEntities,
            )..where((item) => item.localId.equals(row.localId))).go();
          } else {
            await (update(
              localEntities,
            )..where((item) => item.localId.equals(row.localId))).write(
              const LocalEntitiesCompanion(
                isDeleted: Value(false),
                syncState: Value('synced'),
              ),
            );
          }
        }
      }
      await completeOperation(operation.operationId);
    }
    return toDiscard.length;
  });

  /// Compte les actions en attente.
  Future<int> pendingOperationCount(String ownerUserId, {String? entityType}) =>
      watchPendingOperationCount(ownerUserId, entityType: entityType).first;

  /// Efface les données d'une personne de ce téléphone.
  Future<void> clearIdentityData(String ownerUserId) async {
    await transaction(() async {
      // D'abord les photos de ses actions.
      final operations = await (select(
        offlineOperations,
      )..where((row) => row.ownerUserId.equals(ownerUserId))).get();
      for (final operation in operations) {
        final photo = '${operation.payload['_attachment_id'] ?? ''}';
        if (photo.isNotEmpty) await deleteAttachment(photo);
      }
      await (delete(
        localEntities,
      )..where((row) => row.ownerUserId.equals(ownerUserId))).go();
      await (delete(
        offlineOperations,
      )..where((row) => row.ownerUserId.equals(ownerUserId))).go();
      await (delete(
        synchronizationStates,
      )..where((row) => row.ownerUserId.equals(ownerUserId))).go();
    });
  }
}

/// Une aide pour relire une fiche gardée.
extension LocalEntityPayload on LocalEntity {
  /// Le contenu de la fiche.
  Map<String, dynamic> get payload =>
      (jsonDecode(payloadJson) as Map).cast<String, dynamic>();
}

/// Une aide pour relire une action en attente.
extension OfflineOperationPayload on OfflineOperation {
  /// Le contenu de l'action.
  Map<String, dynamic> get payload =>
      (jsonDecode(payloadJson) as Map).cast<String, dynamic>();
}
