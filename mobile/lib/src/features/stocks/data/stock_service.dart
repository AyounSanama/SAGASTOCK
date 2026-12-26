import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:uuid/uuid.dart';

import '../../../core/data/session_organizations.dart';
import '../../../core/database/app_database.dart';
import '../../../core/network/api_client.dart';
import '../../../core/sync/offline_operation_service.dart';
import '../../../core/data/local_first_repository.dart';
import 'stock_origin.dart';

/// Le stock : ce qui reste, ce qui entre, ce qui sort.
class StockService {
  StockService({
    ApiClient? client,
    AppDatabase? database,
    LocalFirstRepository? repository,
  }) {
    _client = client ?? ApiClient();
    _operations = OfflineOperationService(client: _client, database: database);
    _repository =
        repository ??
        LocalFirstRepository(
          client: _client,
          storage: _storage,
          database: database,
        );
  }

  late final ApiClient _client;
  late final OfflineOperationService _operations;
  late final LocalFirstRepository _repository;
  final _storage = const FlutterSecureStorage();

  /// Joint la clé de la personne à la demande.
  Future<Options> _authorized() async => Options(
    headers: {
      'Authorization': 'Bearer ${await _storage.read(key: 'auth_token')}',
    },
  );

  /// Les organisations de la personne.
  Future<List<Map<String, dynamic>>> organizations() => sessionOrganizations(
    _storage,
    () => _cachedList('/organizations', 'offline_organizations'),
  );

  /// Ce qui reste en stock.
  Future<List<Map<String, dynamic>>> balances(String organizationId) async {
    await _operations.synchronize();
    return keepBalances(organizationId);
  }

  /// Lit le stock et le garde sur le téléphone, sans rien envoyer.
  Future<List<Map<String, dynamic>>> keepBalances(String organizationId) =>
      _cachedList(
        '/organizations/$organizationId/stocks/balances',
        'offline_stock_balances_$organizationId',
      );

  /// Change une ligne du stock gardé sur le téléphone, en attendant le réseau.
  /// Rendre « nul » enlève la ligne.
  Future<void> _changeKeptBalance(
    String organizationId,
    bool Function(Map<String, dynamic> line) isIt,
    Map<String, dynamic>? Function(Map<String, dynamic> line) change,
  ) async {
    final collection = 'offline_stock_balances_$organizationId';
    final lines = await _repository.localList(
      collection: collection,
      organizationId: organizationId,
    );
    await _repository.cacheList(
      collection: collection,
      organizationId: organizationId,
      values: [for (final line in lines) ?(isIt(line) ? change(line) : line)],
    );
  }

  /// Met la bonne quantité sur une ligne de stock : un mouvement est ajouté
  /// pour la différence. Rend faux si cela attend le réseau : la ligne montre
  /// déjà la nouvelle quantité.
  Future<bool> correctQuantity(
    String organizationId, {
    required Map<String, dynamic> balance,
    required double quantity,
    required String reason,
  }) async {
    double read(String name) => double.tryParse('${balance[name] ?? ''}') ?? 0;
    // Quatre chiffres après la virgule, comme le serveur.
    final gap = double.parse(
      (quantity - read('theoretical_quantity')).toStringAsFixed(4),
    );
    final sent = await createMovement(
      organizationId,
      siteId: '${balance['site_id']}',
      batchId: '${balance['batch_id']}',
      movementType: gap > 0 ? 'adjustment_in' : 'adjustment_out',
      quantity: gap.abs(),
      reason: reason,
    );
    if (!sent) {
      await _changeKeptBalance(
        organizationId,
        (line) => line['id'] == balance['id'],
        (line) => {
          ...line,
          'theoretical_quantity': quantity.toStringAsFixed(4),
          'available_quantity': (quantity - read('reserved_quantity'))
              .toStringAsFixed(4),
          'waiting': true,
        },
      );
    }
    return sent;
  }

  /// Le lot a été modifié sans Internet : ses lignes de stock le montrent.
  Future<void> showEditedBatch(String organizationId, String batchId) async {
    final edited = (await _repository.localList(
      collection: batchListKey(organizationId),
      organizationId: organizationId,
    )).where((batch) => '${batch['id']}' == batchId).firstOrNull;
    if (edited == null) return;
    await _changeKeptBalance(
      organizationId,
      (line) => '${line['batch_id']}' == batchId,
      (line) => {
        ...line,
        'batch': {...?line['batch'] as Map?, ...edited},
        'waiting': true,
      },
    );
  }

  /// Le lot a été archivé sans Internet : ses lignes vides quittent la liste.
  Future<void> hideArchivedBatch(String organizationId, String batchId) =>
      _changeKeptBalance(
        organizationId,
        (line) => '${line['batch_id']}' == batchId,
        (_) => null,
      );

  /// Les entrées et les sorties.
  Future<List<Map<String, dynamic>>> movements(String organizationId) async {
    return _cachedList(
      '/organizations/$organizationId/stocks/movements',
      'offline_stock_movements_$organizationId',
    );
  }

  /// Combien d'actions attendent d'être envoyées.
  Stream<int> pendingCount() => _repository.pendingCount();

  /// Les quarantaines et les destructions.
  Future<List<Map<String, dynamic>>> holds(String organizationId) =>
      _cachedList(
        '/organizations/$organizationId/stocks/holds',
        _holdsKey(organizationId),
      );

  /// Le nom de la liste des quarantaines gardée sur le téléphone.
  static String _holdsKey(String organizationId) =>
      'offline_stock_holds_$organizationId';

  /// Met des boîtes en quarantaine : elles sortent du stock disponible.
  /// Rend faux si cela attend le réseau : la ligne est déjà dans la liste.
  /// [balance] : la ligne de stock choisie (site, lot et médicament).
  Future<bool> quarantine(
    String organizationId, {
    required Map<String, dynamic> balance,
    required double quantity,
    required String reason,
  }) {
    final data = <String, dynamic>{
      'site_id': balance['site_id'],
      'batch_id': balance['batch_id'],
      'hold_type': 'quarantine',
      'quantity': quantity,
      'reason': reason,
    };
    return _repository.mutate(
      collection: _holdsKey(organizationId),
      organizationId: organizationId,
      endpoint: '/organizations/$organizationId/stocks/holds',
      method: 'POST',
      payload: data,
      optimisticPayload: {
        ...data,
        'status': 'active',
        'created_at': DateTime.now().toUtc().toIso8601String(),
        'site': balance['site'],
        'batch': {...?balance['batch'] as Map?, 'product': balance['product']},
      },
    );
  }

  /// Libère une quarantaine : les boîtes reviennent dans le stock.
  /// Rend faux si cela attend le réseau.
  Future<bool> releaseHold(
    String organizationId,
    Map<String, dynamic> hold,
    String reason,
  ) => _repository.mutate(
    collection: _holdsKey(organizationId),
    organizationId: organizationId,
    endpoint:
        '/organizations/$organizationId/stocks/holds/${hold['id']}/release',
    method: 'POST',
    remoteId: '${hold['id']}',
    payload: {'reason': reason},
    optimisticPayload: {...hold, 'status': 'released'},
  );

  /// Les lots.
  Future<List<Map<String, dynamic>>> batches(
    String organizationId, {
    String search = '',
    String status = '',
  }) async {
    final query = <String, dynamic>{
      if (search.trim().isNotEmpty) 'search': search.trim(),
      if (status.isNotEmpty) 'status': status,
    };
    return _cachedList(
      '/organizations/$organizationId/catalog/batches',
      // Le mot cherché n'est pas dans le nom : ainsi, sans Internet, on
      // cherche dans la liste entière gardée.
      batchListKey(organizationId, status: status),
      queryParameters: query,
    );
  }

  /// Les choix pour un lot.
  Future<Map<String, List<Map<String, dynamic>>>> batchOptions(
    String organizationId,
  ) async {
    final results = await Future.wait([
      _cachedList(
        '/organizations/$organizationId/catalog/products',
        'offline_batch_products_$organizationId',
        queryParameters: const {'status': 'active'},
      ),
      _cachedList(
        '/organizations/$organizationId/catalog/suppliers',
        'offline_batch_suppliers_$organizationId',
      ),
    ]);
    return {'products': results[0], 'suppliers': results[1]};
  }

  /// Les origines (ONG/Bailleur) à proposer pour un lot, gardées aussi pour
  /// travailler sans Internet.
  Future<OriginChoice> batchOrigins(String organizationId) async =>
      OriginChoice.from(
        await _repository.document(
          collection: 'stock.batch-origins',
          organizationId: organizationId,
          endpoint: '/organizations/$organizationId/catalog/batch-origins',
        ),
      );

  /// Enregistre un lot. Rend vrai si le serveur l'a reçu, faux s'il attend
  /// sur le téléphone (pas d'Internet) : il apparaît tout de suite dans la
  /// liste, marqué « en attente », et part au retour du réseau.
  /// [current] : la fiche déjà affichée (pour garder le nom du produit).
  Future<bool> saveBatch(
    String organizationId, {
    String? id,
    required String productId,
    String? supplierId,
    required String batchNumber,
    DateTime? manufacturedOn,
    required DateTime expiresOn,
    double? unitCost,
    String? currency,
    String? origin,
    String? originId,
    String? originLabel,
    required String status,
    Map<String, dynamic>? current,
    Map<String, dynamic>? product,
  }) async {
    final path = '/organizations/$organizationId/catalog/batches';
    final data = <String, dynamic>{
      'client_reference': const Uuid().v4(),
      'product_id': productId,
      'supplier_id': supplierId,
      'batch_number': batchNumber,
      'manufactured_on': manufacturedOn?.toIso8601String().split('T').first,
      'expires_on': expiresOn.toIso8601String().split('T').first,
      'unit_cost': unitCost,
      'currency': currency?.trim().toUpperCase(),
      'origin': origin?.trim(),
      'origin_id': ?originId,
      'status': status,
    };
    return _repository.mutate(
      collection: batchListKey(organizationId),
      organizationId: organizationId,
      endpoint: id == null ? path : '$path/$id',
      method: id == null ? 'POST' : 'PUT',
      payload: data,
      remoteId: id,
      optimisticPayload: {
        ...?current,
        ...data,
        'product': ?product,
        // Le nom de l'origine, pour la fiche qui attend Internet.
        if (originLabel != null)
          'stock_origin': {'id': originId, 'label': originLabel},
      },
    );
  }

  /// Le nom de la liste des lots gardée pour un filtre donné.
  static String batchListKey(String organizationId, {String status = ''}) =>
      'offline_batches_${organizationId}_${status}_';

  /// Range un lot aux archives. Rend faux si cela attend le réseau.
  Future<bool> archiveBatch(String organizationId, String id) =>
      _repository.mutateEntityState(
        collection: batchListKey(organizationId),
        organizationId: organizationId,
        remoteId: id,
        endpoint: '/organizations/$organizationId/catalog/batches/$id',
        deleted: true,
        method: 'DELETE',
      );

  /// Ressort un lot des archives. Rend faux si cela attend le réseau.
  Future<bool> restoreBatch(
    String organizationId,
    String id,
  ) => _repository.mutateEntityState(
    collection: batchListKey(organizationId, status: 'archived'),
    organizationId: organizationId,
    remoteId: id,
    endpoint:
        '/organizations/$organizationId/catalog/batches/archived/$id/restore',
    // Le lot quitte la liste des archives du téléphone.
    deleted: true,
  );

  /// Corrige une erreur avec un mouvement contraire.
  /// Rend vrai si c'est parti au serveur, faux si c'est gardé sur le
  /// téléphone (pas d'Internet) pour être envoyé plus tard.
  /// Un refus du serveur remonte comme une erreur.
  Future<bool> compensate(
    String organizationId,
    String movementId,
    String reason,
  ) {
    return _operations.execute(
      method: 'POST',
      endpoint:
          '/organizations/$organizationId/stocks/movements/$movementId/compensate',
      payload: {'reason': reason.trim()},
      entityType: 'stocks',
      organizationId: organizationId,
    );
  }

  /// Propose les lots qui périment en premier.
  Future<List<Map<String, dynamic>>> fefo(
    String organizationId, {
    required String siteId,
    required String productId,
    required double quantity,
  }) async {
    final response = await _client.dio.get<Map<String, dynamic>>(
      '/organizations/$organizationId/stocks/fefo',
      queryParameters: {
        'site_id': siteId,
        'product_id': productId,
        'quantity': quantity,
      },
      options: await _authorized(),
    );
    return (response.data?['allocations'] as List<dynamic>? ?? const [])
        .cast<Map<String, dynamic>>();
  }

  /// Les choix pour une entrée ou une sortie, avec les origines de chaque site.
  Future<
    ({
      Map<String, List<Map<String, dynamic>>> lists,
      Map<String, OriginChoice> origins,
    })
  >
  movementOptions(String organizationId) async {
    final data = await _repository.document(
      collection: 'stock.options',
      organizationId: organizationId,
      endpoint: '/organizations/$organizationId/stocks/options',
    );
    return (lists: _optionsFrom(data), origins: originsBySite(data['origins']));
  }

  /// Enregistre une entrée ou une sortie.
  /// Rend vrai si c'est parti au serveur, faux si c'est gardé sur le
  /// téléphone (pas d'Internet) pour être envoyé plus tard.
  Future<bool> createMovement(
    String organizationId, {
    required String siteId,
    required String batchId,
    required String movementType,
    required double quantity,
    String? reason,
    String? productId,
    String? newBatchNumber,
    DateTime? newBatchExpiresOn,
    String? originId,
  }) async {
    final path = '/organizations/$organizationId/stocks/movements';
    final clientReference = const Uuid().v4();
    final data = <String, dynamic>{
      'client_reference': clientReference,
      'site_id': siteId,
      'batch_id': batchId,
      // « new » : premier stock d'un lot encore inconnu (numéro et expiration).
      'product_id': ?productId,
      // D'où viennent les boîtes : l'ONG et le bailleur.
      'origin_id': ?originId,
      if (batchId == 'new') 'new_batch_number': newBatchNumber,
      if (batchId == 'new' && newBatchExpiresOn != null)
        'new_batch_expires_on':
            '${newBatchExpiresOn.year.toString().padLeft(4, '0')}-${newBatchExpiresOn.month.toString().padLeft(2, '0')}-${newBatchExpiresOn.day.toString().padLeft(2, '0')}',
      'movement_type': movementType,
      'quantity': quantity,
      if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
    };
    return _operations.execute(
      method: 'POST',
      endpoint: path,
      payload: data,
      entityType: 'stocks',
      organizationId: organizationId,
    );
  }

  /// Lit la copie gardée.
  Future<List<Map<String, dynamic>>> _cachedList(
    String path,
    String cacheKey, {
    Map<String, dynamic>? queryParameters,
  }) async {
    return _repository.list(
      collection: cacheKey,
      organizationId: RegExp(
        r'/organizations/([^/]+)',
      ).firstMatch(path)?.group(1),
      endpoint: path,
      query: queryParameters ?? const {},
    );
  }

  /// Range les choix.
  Map<String, List<Map<String, dynamic>>> _optionsFrom(
    Map<String, dynamic> data,
  ) => {
    'sites': (data['sites'] as List<dynamic>? ?? [])
        .cast<Map<String, dynamic>>(),
    'batches': (data['batches'] as List<dynamic>? ?? [])
        .cast<Map<String, dynamic>>(),
    'products': (data['products'] as List<dynamic>? ?? [])
        .cast<Map<String, dynamic>>(),
  };
}
