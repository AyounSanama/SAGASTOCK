import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:uuid/uuid.dart';
import '../../../core/data/session_organizations.dart';
import '../../../core/database/app_database.dart';
import '../../../core/network/api_client.dart';
import '../../../core/sync/offline_operation_service.dart';
import '../../../core/data/local_first_repository.dart';

/// Les commandes, même sans Internet.
class OrderService {
  OrderService({ApiClient? client, AppDatabase? database}) {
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

  /// Les commandes.
  Future<List<Map<String, dynamic>>> orders(String id) async {
    await sync();
    return _list('/organizations/$id/orders', 'offline_orders_$id');
  }

  /// Les choix à proposer.
  Future<Map<String, dynamic>> options(String id) async {
    return _repository.document(
      collection: 'order.options',
      organizationId: id,
      endpoint: '/organizations/$id/orders/options',
    );
  }

  /// Crée.
  Future<bool> create(String id, Map<String, dynamic> data) {
    data['offline_uuid'] ??= const Uuid().v4();
    return _send('post', '/organizations/$id/orders', data);
  }

  /// Envoie pour validation.
  Future<bool> submit(String id, String order) =>
      _send('post', '/organizations/$id/orders/$order/submit', {});

  /// Dit oui ou non.
  Future<bool> decide(
    String id,
    String order,
    String decision, {
    String? comment,
  }) => _send('post', '/organizations/$id/orders/$order/decision', {
    'decision': decision,
    'comment': comment,
  });

  /// Prépare les produits.
  Future<bool> prepare(
    String id,
    String order,
    List<Map<String, dynamic>> lines, {
    bool complete = false,
  }) => _send('post', '/organizations/$id/orders/$order/prepare', {
    'lines': lines,
    'complete': complete,
  });

  /// Combien d'actions attendent d'être envoyées.
  Future<int> pendingCount() => _operations.pendingCount(entityType: 'orders');

  /// Envoie, ou met en attente.
  Future<bool> _send(String method, String path, Map<String, dynamic> data) =>
      _operations.execute(
        method: method,
        endpoint: path,
        payload: data,
        entityType: 'orders',
        organizationId: RegExp(
          r'/organizations/([^/]+)',
        ).firstMatch(path)?.group(1),
      );

  /// Envoie ce qui attend.
  Future<void> sync() => _operations.synchronize();

  /// Lit une liste.
  Future<List<Map<String, dynamic>>> _list(String path, String key) async {
    return _repository.list(
      collection: key,
      organizationId: RegExp(
        r'/organizations/([^/]+)',
      ).firstMatch(path)?.group(1),
      endpoint: path,
    );
  }
}
