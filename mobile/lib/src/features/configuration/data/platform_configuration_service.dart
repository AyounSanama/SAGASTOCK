import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_client.dart';
import '../../../core/data/local_first_repository.dart';

/// Une partie de l'historique : les lignes, la page, et s'il en reste.
typedef HistoryPage = ({
  List<Map<String, dynamic>> items,
  int page,
  bool hasMore,
});

/// L'aide de l'Admin Sago aux organisations.
class PlatformConfigurationService {
  PlatformConfigurationService({
    ApiClient? client,
    LocalFirstRepository? repository,
  }) : _client = client ?? ApiClient(),
       _repository = repository ?? LocalFirstRepository(client: client);
  final ApiClient _client;
  final LocalFirstRepository _repository;
  final _storage = const FlutterSecureStorage();

  /// Joint la clé de la personne à la demande.
  Future<Options> _options() async => Options(
    headers: {
      'Authorization': 'Bearer ${await _storage.read(key: 'auth_token')}',
    },
  );

  /// Les chiffres de l'accueil.
  Future<Map<String, dynamic>> home() => _repository.document(
    collection: 'platform_configuration_home',
    endpoint: '/platform-configuration',
  );

  /// Les organisations de la personne.
  Future<List<Map<String, dynamic>>> organizations({String search = ''}) async {
    return _repository.list(
      collection: 'platform_configuration_organizations',
      endpoint: '/platform-configuration/organizations',
      query: search.isEmpty ? const {} : {'search': search},
      responsePages: (body) =>
          body['data'] as Map<String, dynamic>? ?? const {},
      responseItems: (body) =>
          ((body['data'] as Map<String, dynamic>?)?['data'] as List<dynamic>? ??
          const []),
    );
  }

  /// Une organisation.
  Future<Map<String, dynamic>> organization(String id) => _repository.document(
    collection: 'platform_configuration_organization',
    endpoint: '/platform-configuration/organizations/$id',
    organizationId: id,
  );

  /// Montre ce qui va changer, sans rien enregistrer.
  Future<Map<String, dynamic>> preview(
    String id,
    String category,
    Map<String, dynamic> settings,
  ) async {
    try {
      return (await _client.dio.post<Map<String, dynamic>>(
            '/platform-configuration/organizations/$id/preview',
            data: {'category': category, 'settings': settings},
            options: await _options(),
          )).data ??
          {};
    } on DioException catch (error) {
      if (error.response != null) rethrow;
      return {
        'preview': {
          'offline': true,
          'changed_fields': settings.keys.toList(),
          'message':
              'Cette modification sera synchronisée au retour du réseau.',
        },
      };
    }
  }

  /// Applique les réglages à l'organisation.
  Future<bool> apply(
    String id,
    String category,
    Map<String, dynamic> settings,
  ) => _repository.mutate(
    collection: 'platform_configuration_history',
    organizationId: id,
    endpoint: '/platform-configuration/organizations/$id/apply',
    method: 'POST',
    payload: {'category': category, 'settings': settings},
    optimisticPayload: {
      'organization': 'Organisation',
      'category': category,
      'category_label': category,
      'action': 'Modification de configuration',
      'version': 'En attente',
      'author': 'Utilisateur local',
      'status': 'pending',
      'created_at': DateTime.now().toIso8601String(),
    },
  );

  /// Le nom de la liste des changements gardée sur le téléphone.
  static const _historyKey = 'platform_configuration_history';

  /// Les derniers changements (vingt), et s'il y en a d'autres sur le serveur.
  /// Sans Internet : ceux déjà vus, gardés sur le téléphone.
  Future<HistoryPage> history() async {
    var lastPage = 1;
    final items = await _repository.list(
      collection: _historyKey,
      endpoint: '/platform-configuration/history',
      responseItems: (body) {
        final page = body['data'] as Map<String, dynamic>? ?? const {};
        lastPage = (page['last_page'] as num?)?.toInt() ?? 1;
        return page['data'] as List<dynamic>? ?? const [];
      },
    );
    return (items: _sorted(items), page: 1, hasMore: lastPage > 1);
  }

  /// « Voir plus » : les vingt suivants, ajoutés à [current]. Le tout est
  /// gardé sur le téléphone, pour le relire sans Internet.
  Future<HistoryPage> moreHistory(HistoryPage current) async {
    final next = current.page + 1;
    final body =
        (await _client.dio.get<Map<String, dynamic>>(
              '/platform-configuration/history',
              queryParameters: {'page': next},
              options: await _options(),
            )).data?['data']
            as Map<String, dynamic>? ??
        const {};
    final items = _sorted([
      ...current.items,
      for (final row in body['data'] as List<dynamic>? ?? const [])
        (row as Map).cast<String, dynamic>(),
    ]);
    await _repository.cacheList(
      collection: _historyKey,
      organizationId: null,
      // Ce qui attend l'envoi est déjà gardé à part.
      values: [
        for (final item in items)
          if (item['_sync_status'] != 'pending') item,
      ],
    );
    return (
      items: items,
      page: next,
      hasMore: next < ((body['last_page'] as num?)?.toInt() ?? 1),
    );
  }

  /// Du plus récent au plus ancien, chaque changement une seule fois.
  static List<Map<String, dynamic>> _sorted(List<Map<String, dynamic>> rows) {
    final once = {for (final row in rows) '${row['id']}': row};
    DateTime date(Map<String, dynamic> row) =>
        DateTime.tryParse('${row['created_at']}') ?? DateTime(0);
    return once.values.toList()..sort((a, b) => date(b).compareTo(date(a)));
  }
}
