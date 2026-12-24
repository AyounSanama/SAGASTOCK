import 'dart:convert';

import 'package:crypto/crypto.dart';
import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/features/configuration/data/effective_configuration_service.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  // Un faux serveur : il donne les configurations et garde les confirmations.
  Future<List<Map<String, dynamic>>> confirmations(
    List<Map<String, dynamic>> configurations,
  ) async {
    FlutterSecureStorage.setMockInitialValues({
      'auth_token': 'jeton',
      'device_id': 'telephone',
      'cached_user': jsonEncode({'organization_id': 'ong'}),
    });
    final sent = <Map<String, dynamic>>[];
    final dio = Dio(BaseOptions(baseUrl: 'http://localhost'));
    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) {
          // Une confirmation : on la note.
          if (options.path.endsWith('/acknowledge')) {
            sent.add(Map<String, dynamic>.from(options.data as Map));
          }
          handler.resolve(
            Response<Map<String, dynamic>>(
              requestOptions: options,
              statusCode: 200,
              data: {
                'organization_id': 'ong',
                'configurations': configurations,
              },
            ),
          );
        },
      ),
    );
    await EffectiveConfigurationService(client: ApiClient(dio: dio)).refresh();
    return sent;
  }

  test('sans configuration, le téléphone ne confirme rien', () async {
    expect(await confirmations([]), isEmpty);
  });

  test('avec une configuration, le téléphone la confirme', () async {
    final content = {'langue': 'fr'};
    final checksum = sha256
        .convert(utf8.encode(jsonEncode(content)))
        .toString();
    final sent = await confirmations([
      {'id': 'c1', 'checksum': checksum, 'configuration': content},
    ]);
    expect(sent.single['configurations'], [
      {'id': 'c1', 'checksum': checksum},
    ]);
  });
}
