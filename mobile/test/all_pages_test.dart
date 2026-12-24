// Le serveur envoie ses listes par pages de 20 : le téléphone doit montrer
// toutes les FOSA et toutes les organisations, avec et sans Internet.
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/data/local_first_repository.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/features/configuration/data/platform_configuration_service.dart';
import 'package:sagastock_mobile/src/features/structures/data/structure_service.dart';

void main() {
  late AppDatabase database;
  late LocalFirstRepository repository;
  var brokenFrom = 0;
  var total = 45;
  final pages = <int>[];

  setUp(() {
    brokenFrom = 100;
    total = 45;
    pages.clear();
    database = AppDatabase.forTesting(NativeDatabase.memory());
    repository = LocalFirstRepository(
      database: database,
      readSecureValue: (key) async => {
        'auth_token': 'token',
        'cached_user': jsonEncode({'id': 'u1'}),
      }[key],
      client: ApiClient(
        dio: Dio(BaseOptions(baseUrl: 'https://example.test'))
          ..interceptors.add(
            InterceptorsWrapper(
              onRequest: (options, handler) {
                final page = options.queryParameters['page'] as int? ?? 1;
                pages.add(page);
                // Le réseau tombe à partir de cette page.
                if (page >= brokenFrom) {
                  return handler.reject(
                    DioException(
                      requestOptions: options,
                      type: DioExceptionType.connectionError,
                    ),
                  );
                }
                final content = {
                  'last_page': (total / 20).ceil(),
                  'data': [
                    for (
                      var i = (page - 1) * 20 + 1;
                      i <= page * 20 && i <= total;
                      i++
                    )
                      {
                        'id': 'n$i',
                        'name': 'Nom ${'$i'.padLeft(2, '0')}',
                        'code': 'C$i',
                        'sites': [
                          {'id': 's$i', 'name': 'Site $i', 'code': 'S$i'},
                        ],
                      },
                  ],
                };
                handler.resolve(
                  Response<Map<String, dynamic>>(
                    requestOptions: options,
                    statusCode: 200,
                    data: options.path.contains('structures')
                        ? {
                            'facilities': content,
                            'archived_facilities': <dynamic>[],
                          }
                        : {'data': content},
                  ),
                );
              },
            ),
          ),
      ),
    );
  });
  tearDown(() => database.close());

  /// Les FOSA montrées par l'écran.
  Future<List<dynamic>> facilities({String search = ''}) async =>
      (await StructureService(
            repository: repository,
          ).list('o1', search: search))['facilities']['data']
          as List<dynamic>;

  test(
    'les 45 FOSA arrivent, avec leurs sites, et restent hors ligne',
    () async {
      final online = await facilities();
      expect(pages, [1, 2, 3]);
      expect(online, hasLength(45));
      expect(online.last['name'], 'Nom 45');
      expect((online.last['sites'] as List).single['name'], 'Site 45');

      brokenFrom = 1;
      expect(await facilities(), hasLength(45));
      expect((await facilities(search: 'C45')).single['id'], 'n45');
    },
  );

  test('une recherche lit aussi toutes les pages', () async {
    expect(await facilities(search: 'nom'), hasLength(45));
  });

  test('vingt FOSA ou moins : une seule demande', () async {
    total = 20;
    expect(await facilities(), hasLength(20));
    expect(pages, [1]);
  });

  test('un réseau coupé au milieu ne raccourcit pas la liste gardée', () async {
    await facilities();
    brokenFrom = 2;
    expect(await facilities(), hasLength(45));
  });

  test('l’Admin Sago voit ses 45 organisations', () async {
    final values = await PlatformConfigurationService(
      repository: repository,
    ).organizations();
    expect(values, hasLength(45));
    expect(pages, [1, 2, 3]);
  });
}
