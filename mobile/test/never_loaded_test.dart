// Vérifie que le téléphone sait dire « jamais chargée » au lieu de « Aucun… ».
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/data/local_first_repository.dart';
import 'package:sagastock_mobile/src/core/data/never_loaded.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/core/widgets/app_empty_state.dart';

void main() {
  late AppDatabase database;
  var online = true;
  var rows = <Map<String, dynamic>>[];
  var user = 'u1';

  /// Une application toute neuve, qui relit seulement la base du téléphone.
  LocalFirstRepository phone() => LocalFirstRepository(
    database: database,
    client: ApiClient(
      dio: Dio()
        ..interceptors.add(
          InterceptorsWrapper(
            onRequest: (options, handler) => online
                ? handler.resolve(
                    Response<Map<String, dynamic>>(
                      requestOptions: options,
                      data: {'data': rows},
                    ),
                  )
                : handler.reject(
                    DioException(
                      requestOptions: options,
                      type: DioExceptionType.connectionError,
                    ),
                  ),
          ),
        ),
    ),
    readSecureValue: (key) async => {
      'auth_token': 'jeton',
      'cached_user': jsonEncode({'id': user}),
    }[key],
  );

  Future<List<Map<String, dynamic>>> read({
    Map<String, dynamic> query = const {},
  }) => phone().list(
    collection: 'inventaires',
    endpoint: '/inventaires',
    organizationId: 'o1',
    query: query,
  );

  setUp(() {
    database = AppDatabase.forTesting(NativeDatabase.memory());
    online = true;
    rows = [];
    user = 'u1';
    NeverLoaded.note('inventaires', missing: false);
  });
  tearDown(() => database.close());

  String shown() => NeverLoaded.text('inventaires', 'Aucun inventaire');

  test('jamais reçue : on le dit ; reçue vide : « Aucun »', () async {
    online = false;
    expect(await read(), isEmpty);
    expect(shown(), NeverLoaded.message);

    online = true;
    await read();
    expect(shown(), 'Aucun inventaire');

    // Encore coupé : la liste est vraiment vide, et on le sait.
    online = false;
    expect(await read(), isEmpty);
    expect(shown(), 'Aucun inventaire');

    // Un mot cherché dans cette liste vide : pas de fausse alerte non plus.
    await read(query: {'search': 'abc'});
    expect(shown(), 'Aucun inventaire');

    // Un filtre jamais demandé avec Internet reste inconnu.
    await read(query: {'status': 'validated'});
    expect(shown(), NeverLoaded.message);

    // Le collègue qui prend le téléphone n'a, lui, rien reçu.
    user = 'u2';
    await read();
    expect(shown(), NeverLoaded.message);
  });

  test('une liste reçue se relit, sans la trace', () async {
    rows = [
      {'id': 'i1', 'name': 'Inventaire de mai'},
    ];
    await read();
    online = false;
    expect(await read(), hasLength(1));
    expect(await read(query: {'search': 'juin'}), isEmpty);
    expect(shown(), 'Aucun inventaire');
  });

  testWidgets('l’état vide commun change de message', (tester) async {
    Future<void> pump() => tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: AppEmptyState(
            key: ValueKey('vide'),
            title: 'Aucun projet',
            collection: 'inventaires',
          ),
        ),
      ),
    );
    await pump();
    expect(find.text('Aucun projet'), findsOneWidget);
    NeverLoaded.note('inventaires', missing: true);
    await tester.pumpWidget(const SizedBox());
    await pump();
    expect(find.text('Aucun projet'), findsNothing);
    expect(find.text(NeverLoaded.message), findsOneWidget);
    NeverLoaded.note('inventaires', missing: false);
  });
}
