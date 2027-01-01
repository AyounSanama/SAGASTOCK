import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:uuid/uuid.dart';
import '../../../core/data/session_organizations.dart';
import '../../../core/database/app_database.dart';
import '../../../core/network/api_client.dart';
import '../../../core/sync/offline_operation_service.dart';
import '../../../core/data/local_first_repository.dart';

/// Les inventaires : compter le stock, même sans Internet.
class InventoryService {
  InventoryService({ApiClient? client, AppDatabase? database}) {
    _client = client ?? ApiClient();
    _operations = OfflineOperationService(client: _client, database: database);
    _repository = LocalFirstRepository(
      client: _client,
      storage: _storage,
      database: database,
    );
  }
  late final ApiClient _client;
  late final OfflineOperationService _operations;
  late final LocalFirstRepository _repository;
  final _storage = const FlutterSecureStorage();

  /// Les organisations de la personne.
  Future<List<Map<String, dynamic>>> organizations() => sessionOrganizations(
    _storage,
    () => _list('/organizations', 'offline_organizations'),
  );

  /// Les inventaires.
  Future<List<Map<String, dynamic>>> inventories(String id) async {
    await sync();
    return _list('/organizations/$id/inventories', 'offline_inventories_$id');
  }

  /// Les sites.
  Future<List<Map<String, dynamic>>> sites(String id) async {
    return _repository.list(
      collection: 'inventory.sites',
      organizationId: id,
      endpoint: '/organizations/$id/inventories/options',
      responseKey: 'sites',
    );
  }

  /// Crée. Sans Internet, une fiche « en attente » est aussi gardée sur le
  /// téléphone pour que la personne la voie tout de suite dans la liste.
  Future<bool> create(
    String id,
    Map<String, dynamic> data, {
    Map<String, dynamic>? site,
  }) async {
    data['offline_uuid'] ??= const Uuid().v4();
    final online = await _send('post', '/organizations/$id/inventories', data);
    if (!online) {
      final cached = [
        ...await _repository.localList(
          collection: 'offline_inventories_$id',
          organizationId: id,
        ),
        {
          ...data,
          'id': 'local-${data['offline_uuid']}',
          'status': 'draft',
          'lines': const [],
          'site': ?site,
          '_sync_status': 'pending',
          '_pending_action': 'create',
        },
      ];
      await _repository.cacheList(
        collection: 'offline_inventories_$id',
        organizationId: id,
        values: cached,
      );
    }
    return online;
  }

  /// Commence le comptage. Sans Internet, la fiche est marquée « en attente »
  /// pour qu'on ne puisse pas mettre la même action deux fois dans la file.
  Future<bool> start(String id, String inventory) async {
    final online = await _send(
      'post',
      '/organizations/$id/inventories/$inventory/start',
      {},
    );
    if (!online) await _markPending(id, inventory, 'start');
    return online;
  }

  /// Rouvre un inventaire refusé, pour le corriger. Sans Internet, le comptage
  /// se rouvre tout de suite sur le téléphone, avec les quantités déjà écrites.
  /// Au retour du réseau, un lot dont le stock a bougé sera à recompter.
  Future<bool> reopen(String id, String inventory) async {
    final online = await _send(
      'post',
      '/organizations/$id/inventories/$inventory/reopen',
      {},
    );
    if (!online) {
      final cached = await _repository.localList(
        collection: 'offline_inventories_$id',
        organizationId: id,
      );
      for (final item in cached.where((item) => '${item['id']}' == inventory)) {
        item['status'] = 'counting';
        item['_sync_status'] = 'pending';
      }
      await _repository.cacheList(
        collection: 'offline_inventories_$id',
        organizationId: id,
        values: cached,
      );
    }
    return online;
  }

  /// Suit ce qui attend l'envoi, pour recharger la page quand c'est parti.
  Stream<int> waiting() => _repository.pendingCount();

  /// Dit si une action attend déjà d'être envoyée pour cet inventaire
  /// (création ou démarrage faits sans Internet).
  static bool hasPendingAction(Map<String, dynamic> inventory) =>
      inventory['_pending_action'] != null;

  /// Marque une fiche gardée sur le téléphone : « action en attente ».
  Future<void> _markPending(String id, String inventory, String action) async {
    final cached = await _repository.localList(
      collection: 'offline_inventories_$id',
      organizationId: id,
    );
    for (final item in cached.where((item) => '${item['id']}' == inventory)) {
      item['_sync_status'] = 'pending';
      item['_pending_action'] = action;
    }
    await _repository.cacheList(
      collection: 'offline_inventories_$id',
      organizationId: id,
      values: cached,
    );
  }

  /// Compte.
  Future<bool> count(
    String id,
    String inventory,
    List<Map<String, dynamic>> lines,
  ) async {
    final online = await _send(
      'put',
      '/organizations/$id/inventories/$inventory/count',
      {'lines': lines},
    );
    if (!online) {
      final cached = await _repository.localList(
        collection: 'offline_inventories_$id',
        organizationId: id,
      );
      for (final item in cached.where((item) => '${item['id']}' == inventory)) {
        final cachedLines = (item['lines'] as List? ?? [])
            .whereType<Map>()
            .map((line) => Map<String, dynamic>.from(line))
            .toList();
        for (final update in lines) {
          final target = cachedLines
              .where((line) => '${line['id']}' == '${update['id']}')
              .firstOrNull;
          if (target != null) {
            target['physical_quantity'] = update['physical_quantity'];
            target['justification'] = update['justification'];
            target['needs_recount'] = false;
          }
        }
        item['lines'] = cachedLines;
        item['_sync_status'] = 'pending';
      }
      await _repository.cacheList(
        collection: 'offline_inventories_$id',
        organizationId: id,
        values: cached,
      );
    }
    return online;
  }

  /// Envoie pour validation. Sans Internet, la fiche est marquée « en attente ».
  Future<bool> submit(String id, String inventory) async {
    final endpoint = '/organizations/$id/inventories/$inventory/submit';
    final online = await _send('post', endpoint, {});
    if (!online) await _markPending(id, inventory, 'submit');
    // Un envoi d'avant avait pu être refusé (lot à recompter) : c'est réglé.
    try {
      await _operations.forgetRefused(endpoint);
    } catch (_) {
      // L'inventaire est parti : un vieux message ne doit pas dire le contraire.
    }
    return online;
  }

  /// L'Admin Projet valide (« approve ») ou refuse (« reject », avec un motif)
  /// un inventaire soumis (décision du porteur, 22/12/2026). Sans Internet,
  /// la décision attend et part au retour du réseau.
  Future<bool> decide(
    String id,
    String inventory, {
    required bool approve,
    String? reason,
  }) async {
    final online = await _send(
      'post',
      '/organizations/$id/inventories/$inventory/validate',
      {
        'decision': approve ? 'approve' : 'reject',
        if (!approve) 'rejection_reason': reason,
      },
    );
    if (!online) {
      await _markPending(id, inventory, approve ? 'approve' : 'reject');
    }
    return online;
  }

  /// Combien d'actions attendent d'être envoyées.
  Future<int> pendingCount() =>
      _operations.pendingCount(entityType: 'inventories');

  /// Envoie, ou met en attente.
  Future<bool> _send(
    String method,
    String path,
    Map<String, dynamic> data,
  ) async {
    return _operations.execute(
      method: method,
      endpoint: path,
      payload: data,
      entityType: 'inventories',
      organizationId: _organizationFrom(path),
    );
  }

  /// Envoie ce qui attend.
  Future<void> sync() => _operations.synchronize();

  /// Lit une liste.
  Future<List<Map<String, dynamic>>> _list(String path, String key) async {
    return _repository.list(
      collection: key,
      organizationId: _organizationFrom(path),
      endpoint: path,
    );
  }

  /// Retrouve l'organisation dans l'adresse.
  String? _organizationFrom(String path) =>
      RegExp(r'/organizations/([^/]+)').firstMatch(path)?.group(1);
}
