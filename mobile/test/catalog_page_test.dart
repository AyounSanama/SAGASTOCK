import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/features/catalog/data/catalog_service.dart';
import 'package:sagastock_mobile/src/features/catalog/presentation/catalog_page.dart';

/// Un faux serveur : comme le vrai, il refuse la liste des organisations.
class _FakeServer implements HttpClientAdapter {
  _FakeServer({this.broken = false});

  bool broken;
  final asked = <String>[];

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    asked.add('${options.method} ${options.path}');
    final refused = broken || options.path == '/organizations';
    return ResponseBody.fromString(
      jsonEncode({
        'data': [
          if (options.path.endsWith('/products'))
            {
              'id': 'p1',
              'code': 'AMX',
              'name': 'Amoxicilline',
              'product_type': 'medicine',
              'strength': '500 mg',
              'packaging': 'Boîte de 100 comprimés',
              'is_active': true,
              'standard_links': [
                {
                  'care_level': {'id': 'n1', 'name': 'Soins primaires'},
                },
              ],
            },
        ],
        'last_page': 1,
      }),
      refused ? 403 : 200,
      headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

/// Ouvre la page avec le compte d'une personne.
Future<_FakeServer> _open(
  WidgetTester tester, {
  bool readOnly = false,
  bool broken = false,
  Size size = const Size(360, 780),
}) async {
  await tester.binding.setSurfaceSize(size);
  addTearDown(() => tester.binding.setSurfaceSize(null));
  FlutterSecureStorage.setMockInitialValues({
    'auth_token': 'essai',
    'cached_user': jsonEncode({
      'id': 'u1',
      'role': 'coordination_admin',
      'read_only': readOnly,
      'organization': {'id': 'o1', 'name': 'ONG Essai'},
      'permissions': ['catalog.view', 'products.view', 'products.manage'],
    }),
  });
  final server = _FakeServer(broken: broken);
  final database = AppDatabase.forTesting(NativeDatabase.memory());
  final dio = Dio(BaseOptions(baseUrl: 'http://essai.test/api/v1'))
    ..httpClientAdapter = server;
  await tester.pumpWidget(
    MaterialApp(
      home: CatalogPage(
        service: CatalogService(
          client: ApiClient(dio: dio),
          database: database,
        ),
      ),
    ),
  );
  await _wait(tester);
  addTearDown(database.close);
  return server;
}

/// Laisse le temps aux demandes d'aboutir.
Future<void> _wait(WidgetTester tester) async {
  for (var i = 0; i < 12; i++) {
    await tester.runAsync(
      () => Future<void>.delayed(const Duration(milliseconds: 25)),
    );
    await tester.pump(const Duration(milliseconds: 100));
  }
}

void main() {
  testWidgets('la Coordination voit ses produits, le bouton et la fiche', (
    tester,
  ) async {
    final server = await _open(tester);
    expect(server.asked, isNot(contains('GET /organizations')));
    expect(server.asked, contains('GET /organizations/o1/catalog/products'));
    expect(find.text('Amoxicilline'), findsOneWidget);
    expect(find.text('Soins primaires'), findsOneWidget);
    // L'organisation n'est pas à choisir : la personne n'en a qu'une.
    expect(find.text('Organisation'), findsNothing);

    await tester.tap(find.text('Ajouter un produit'));
    await _wait(tester);
    expect(find.text('Désignation'), findsOneWidget);
    expect(find.text('Conditionnement'), findsOneWidget);

    // La fiche se ferme sans faire planter l'écran.
    await tester.ensureVisible(find.text('Annuler'));
    await tester.pump();
    await tester.tap(find.text('Annuler'));
    await _wait(tester);
    expect(find.text('Désignation'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('un compte en lecture seule n’a pas le bouton', (tester) async {
    await _open(tester, readOnly: true);
    expect(find.text('Amoxicilline'), findsOneWidget);
    expect(find.text('Ajouter un produit'), findsNothing);
  });

  testWidgets('après une panne, on peut réessayer', (tester) async {
    final server = await _open(tester, broken: true);
    expect(find.text('Amoxicilline'), findsNothing);
    server.broken = false;
    await tester.tap(find.text('Réessayer'));
    await _wait(tester);
    expect(find.text('Amoxicilline'), findsOneWidget);
  });

  testWidgets('la page tient sur une tablette', (tester) async {
    await _open(tester, size: const Size(1024, 768));
    expect(find.text('Ajouter un produit'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
