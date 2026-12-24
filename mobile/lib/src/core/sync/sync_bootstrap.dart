import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../database/app_database.dart';
import '../access/application_access.dart';
import '../access/session_scope.dart';
import '../data/local_first_repository.dart';
import '../../features/reports/data/periodic_report_service.dart';
import 'offline_form_data.dart';
import 'stock_watch.dart';
import 'sync_service.dart';
import 'legacy_outbox_migrator.dart';

/// Allume et éteint la synchronisation avec la session.
abstract final class SyncBootstrap {
  static AppDatabase? _database;
  static SyncService? _service;
  static Timer? _periodicSync;

  /// Commence si une personne est déjà connectée.
  static Future<void> startForCachedSession() async {
    if (kIsWeb) return;
    const storage = FlutterSecureStorage();
    final cached = await storage.read(key: 'cached_user');
    if (cached == null) return;
    final user = (jsonDecode(cached) as Map).cast<String, dynamic>();
    final ownerUserId = '${user['id'] ?? ''}';
    if (ownerUserId.isEmpty) return;

    _database ??= AppDatabase.shared;
    await LegacyOutboxMigrator(
      database: _database!,
      storage: storage,
    ).migrate();
    await _service?.stop();
    _service = SyncService(
      database: _database!,
      ownerUserId: ownerUserId,
      afterSync: () async {
        // Le stock a bougé : les écrans ouverts se rechargent, et les listes
        // gardées pour travailler sans Internet sont reprises tout de suite.
        if (await StockWatch.moved(ownerUserId, storage: storage)) {
          OfflineFormData.renew();
          StockWatch.tell();
        }
        await prefetch(storage);
      },
    );
    await _service!.start();
    await primeProjectContext(
      user,
      LocalFirstRepository(database: _database!, storage: storage),
    );
    _periodicSync?.cancel();
    _periodicSync = Timer.periodic(const Duration(minutes: 2), (_) {
      unawaited(_service?.syncNow());
    });
  }

  /// Enregistre à l'avance ce qui sert sans Internet : projet et Liste Standard.
  @visibleForTesting
  static Future<void> primeProjectContext(
    Map<String, dynamic> user,
    LocalFirstRepository repository,
  ) async {
    final projectId = SessionScope.projectId(user);
    final organizationId = SessionScope.organizationId(user);
    if (projectId.isEmpty || organizationId.isEmpty) return;
    final permissions = ApplicationAccess.permissions(user);

    // Va chercher une fiche et la garde dans le téléphone.
    Future<void> save(String collection, String endpoint) async {
      try {
        await repository.document(
          collection: collection,
          endpoint: endpoint,
          organizationId: organizationId,
          query: {'project_id': projectId},
        );
      } catch (_) {
        // Une fiche ratée n'arrête ni l'application, ni la fiche suivante.
      }
    }

    // On demande seulement ce que l'utilisateur a le droit de voir.
    if (permissions.contains('projects.view')) {
      await save('project.current', '/projects/$projectId');
    }
    if (permissions.contains('standard_lists.view')) {
      await save('project.standard-list', '/projects/$projectId/standard-list');
    }
  }

  /// Après une synchronisation réussie : garde d'abord les listes des
  /// formulaires (pour travailler), puis les rapports (pour lire).
  static Future<void> prefetch(FlutterSecureStorage storage) async {
    final cached = await storage.read(key: 'cached_user');
    if (cached == null || _database == null) return;
    await OfflineFormData.prefetch(
      (jsonDecode(cached) as Map).cast<String, dynamic>(),
      storage: storage,
      database: _database,
    );
    await prefetchReports(storage);
  }

  /// Après une synchronisation réussie : garde les rapports du jour, de la semaine,
  /// du mois et de l'année en cours, pour les ouvrir sans Internet.
  static Future<void> prefetchReports(FlutterSecureStorage storage) async {
    final cached = await storage.read(key: 'cached_user');
    if (cached == null || _database == null) return;
    final user = (jsonDecode(cached) as Map).cast<String, dynamic>();
    await PeriodicReportService.prefetchCurrent(
      user,
      LocalFirstRepository(database: _database!, storage: storage),
    );
  }

  /// La personne dont la file d'attente tourne (vide si personne).
  static String? get ownerUserId => _service?.ownerUserId;

  /// Envoie tout de suite ce qui attend.
  /// [force] : la personne a touché le bouton, on n'attend pas l'heure prévue.
  static Future<SyncReport> syncNow({bool force = false}) async =>
      await _service?.syncNow(force: force) ?? const SyncReport.empty();

  /// Arrête.
  static Future<void> stop() async {
    await _service?.stop();
    _periodicSync?.cancel();
    _periodicSync = null;
    _service = null;
  }
}
