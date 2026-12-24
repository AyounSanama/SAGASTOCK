import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../network/api_client.dart';

/// Demande au serveur des propositions pour une barre de recherche.
class SuggestionService {
  SuggestionService({ApiClient? client, FlutterSecureStorage? storage})
    : _client = client ?? ApiClient(),
      _storage = storage ?? const FlutterSecureStorage();

  final ApiClient _client;
  final FlutterSecureStorage _storage;

  /// Sans Internet, la réponse est vide : l'écran propose alors ce qu'il a déjà.
  Future<List<String>> search(String source, String term) async {
    try {
      final response = await _client.dio.get<Map<String, dynamic>>(
        '/suggestions/$source',
        queryParameters: {'q': term},
        options: Options(
          headers: {
            'Authorization': 'Bearer ${await _storage.read(key: 'auth_token')}',
          },
        ),
      );
      return ((response.data?['data'] as List?) ?? const [])
          .map((row) => '${(row as Map)['label']}')
          .toList();
    } catch (_) {
      return const [];
    }
  }
}
