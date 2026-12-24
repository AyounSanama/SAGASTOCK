import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/data/local_first_repository.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/core/sync/sync_bootstrap.dart';

void main() {
  late AppDatabase database;

  setUp(() => database = AppDatabase.forTesting(NativeDatabase.memory()));
  tearDown(() => database.close());

  // Un faux serveur qui refuse toujours la fiche du projet.
  Future<(List<String>, Map<String, dynamic>)> prime(
    List<String> permissions,
  ) async {
    final asked = <String>[];
    final dio = Dio(BaseOptions(baseUrl: 'https://example.test'));
    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) {
          asked.add(options.path);
          if (options.path == '/projects/p1') {
            handler.reject(
              DioException(
                requestOptions: options,
                response: Response(requestOptions: options, statusCode: 403),
              ),
            );
            return;
          }
          handler.resolve(
            Response<Map<String, dynamic>>(
              requestOptions: options,
              statusCode: 200,
              data: {'name': 'Liste standard'},
            ),
          );
        },
      ),
    );
    final user = {
      'id': 'agent',
      'organization_id': 'ong',
      'project_id': 'p1',
      'permissions': permissions,
    };
    final repository = LocalFirstRepository(
      database: database,
      client: ApiClient(dio: dio),
      readSecureValue: (key) async =>
          {'auth_token': 'jeton', 'cached_user': jsonEncode(user)}[key],
    );
    await SyncBootstrap.primeProjectContext(user, repository);
    final requested = [...asked];

    // On coupe Internet, puis on relit la liste gardée dans le téléphone.
    dio.interceptors.clear();
    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) => handler.reject(
          DioException(
            requestOptions: options,
            type: DioExceptionType.connectionError,
          ),
        ),
      ),
    );
    final offline = await repository.document(
      collection: 'project.standard-list',
      endpoint: '/projects/p1/standard-list',
      organizationId: 'ong',
      query: {'project_id': 'p1'},
    );
    return (requested, offline);
  }

  test(
    'un agent garde la Liste Standard sans demander la fiche projet',
    () async {
      final (asked, offline) = await prime(['standard_lists.view']);
      expect(asked, ['/projects/p1/standard-list']);
      expect(offline['name'], 'Liste standard');
    },
  );

  test('un refus de la fiche projet n’empêche pas la Liste Standard', () async {
    final (asked, offline) = await prime([
      'projects.view',
      'standard_lists.view',
    ]);
    expect(asked, ['/projects/p1', '/projects/p1/standard-list']);
    expect(offline['name'], 'Liste standard');
  });

  // Défaut vu au téléphone le 22/12/2026 : la liste gardée pour le hors ligne
  // (rangée sous l'organisation) et celle de la page (sans organisation)
  // faisaient deux copies, et « Modifier » plantait.
  test('deux copies de la même liste n’empêchent pas de la relire', () async {
    final dio = Dio(BaseOptions(baseUrl: 'https://example.test'));
    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) => handler.resolve(
          Response<Map<String, dynamic>>(
            requestOptions: options,
            statusCode: 200,
            data: {'name': 'Liste standard'},
          ),
        ),
      ),
    );
    final repository = LocalFirstRepository(
      database: database,
      client: ApiClient(dio: dio),
      readSecureValue: (key) async => {
        'auth_token': 'jeton',
        'cached_user': jsonEncode({'id': 'coord', 'organization_id': 'ong'}),
      }[key],
    );
    for (final organizationId in ['ong', null]) {
      await repository.document(
        collection: 'project.standard-list',
        endpoint: '/projects/p1/standard-list',
        organizationId: organizationId,
        query: {'project_id': 'p1'},
      );
    }
    final again = await repository.document(
      collection: 'project.standard-list',
      endpoint: '/projects/p1/standard-list',
      query: {'project_id': 'p1'},
    );
    expect(again['name'], 'Liste standard');
  });
}
