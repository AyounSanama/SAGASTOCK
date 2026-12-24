import 'package:flutter/foundation.dart';

import '../../../core/data/local_first_repository.dart';
import '../../../core/network/api_client.dart';
import '../../../core/sync/offline_operation_service.dart';

/// Les messages de la cloche.
class NotificationService {
  /// Change quand des messages viennent d'être lus : la cloche recompte.
  static final ValueNotifier<int> changes = ValueNotifier(0);

  NotificationService({
    ApiClient? client,
    LocalFirstRepository? repository,
    OfflineOperationService? operations,
  }) {
    final api = client ?? ApiClient();
    _repository = repository ?? LocalFirstRepository(client: api);
    _operations = operations ?? OfflineOperationService(client: api);
  }
  late final LocalFirstRepository _repository;
  late final OfflineOperationService _operations;

  /// Lit les messages, le plus récent en premier.
  /// [onOffline] est appelé quand on montre la copie du téléphone.
  Future<List<Map<String, dynamic>>> list({void Function()? onOffline}) async =>
      _newestFirst(
        await _repository.list(
          collection: 'notifications',
          endpoint: '/notifications',
          onOffline: onOffline,
        ),
      );

  /// Lit la copie gardée sur le téléphone, sans Internet.
  Future<List<Map<String, dynamic>>> localList() async =>
      _newestFirst(await _repository.localList(collection: 'notifications'));

  /// Combien de messages ne sont pas lus, d'après le serveur (ou la copie).
  Future<int> unreadCount() async => _unread(await list());

  /// Combien de messages ne sont pas lus dans la copie du téléphone.
  Future<int> savedUnreadCount() async => _unread(await localList());

  /// Garde les messages dans le téléphone tels qu'ils sont à l'écran.
  /// Ainsi, un message lu sans Internet reste lu quand on revient.
  Future<void> save(List<Map<String, dynamic>> items) async {
    await _repository.cacheList(
      collection: 'notifications',
      organizationId: null,
      values: items,
    );
    changes.value++;
  }

  /// Compte les messages pas encore lus.
  int _unread(List<Map<String, dynamic>> items) =>
      items.where((item) => item['read'] != true).length;

  /// Range du plus récent au plus ancien.
  List<Map<String, dynamic>> _newestFirst(List<Map<String, dynamic>> items) =>
      [...items]..sort(
        (a, b) =>
            '${b['created_at'] ?? ''}'.compareTo('${a['created_at'] ?? ''}'),
      );

  /// Marque un message comme lu.
  Future<bool> markRead(String id) => _operations.execute(
    method: 'post',
    endpoint: '/notifications/$id/read',
    payload: const {},
    entityType: 'notifications',
  );

  /// Marque tous les messages comme lus.
  Future<bool> markAllRead() => _operations.execute(
    method: 'post',
    endpoint: '/notifications/read-all',
    payload: const {},
    entityType: 'notifications',
  );
}
