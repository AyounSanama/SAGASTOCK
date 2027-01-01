import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:sagastock_mobile/src/core/localization/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/data/local_first_repository.dart';
import 'package:sagastock_mobile/src/core/data/suggestion_service.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/core/widgets/app_search_field.dart';
import 'package:sagastock_mobile/src/core/widgets/app_select_field.dart';
import 'package:sagastock_mobile/src/features/catalog/presentation/product_links_editor.dart';

/// Un faux serveur : il répond toujours les mêmes noms, et compte les demandes.
class _FakeSuggestions extends SuggestionService {
  _FakeSuggestions(this.names) : super(client: ApiClient(dio: Dio()));

  final List<String> names;
  final asked = <String>[];

  @override
  Future<List<String>> search(String source, String term) async {
    asked.add('$source:$term');
    return names;
  }
}

Widget _page(Widget child) => MaterialApp(
  home: Scaffold(
    body: Padding(padding: const EdgeInsets.all(16), child: child),
  ),
);

void main() {
  testWidgets('la recherche propose dès la première lettre', (tester) async {
    final server = _FakeSuggestions(['Paracétamol 500 mg']);
    final submitted = <String>[];
    await tester.pumpWidget(
      _page(
        AppSearchField(
          source: 'products',
          suggestions: server,
          options: () => [
            'Sirop de paracétamol',
            'Paracétamol sirop',
            'Amoxicilline',
          ],
          onSubmitted: submitted.add,
        ),
      ),
    );

    await tester.enterText(find.byType(TextField), 'p');
    await tester.pump(const Duration(milliseconds: 400));
    await tester.pumpAndSettle();
    expect(server.asked, ['products:p']);
    // Ce qui commence par la lettre vient en premier.
    expect(
      tester.getTopLeft(find.text('Paracétamol sirop')).dy,
      lessThan(tester.getTopLeft(find.text('Sirop de paracétamol')).dy),
    );

    // Sans accent, on trouve quand même « Paracétamol ».
    await tester.enterText(find.byType(TextField), 'parace');
    await tester.pump(const Duration(milliseconds: 400));
    await tester.pumpAndSettle();
    expect(server.asked, ['products:p', 'products:parace']);
    expect(find.text('Paracétamol sirop'), findsOneWidget);
    expect(find.text('Amoxicilline'), findsNothing);

    await tester.tap(find.text('Paracétamol 500 mg'));
    await tester.pumpAndSettle();
    expect(submitted, ['Paracétamol 500 mg']);
  });

  testWidgets(
    'sans Internet, la recherche propose ce que le téléphone connaît',
    (tester) async {
      await tester.pumpWidget(
        _page(
          AppSearchField(
            source: 'facilities',
            suggestions: _FakeSuggestions(const []),
            options: () => ['CSI Ekoumdoum', 'Hôpital central'],
          ),
        ),
      );
      await tester.enterText(find.byType(TextField), 'hop');
      await tester.pump(const Duration(milliseconds: 400));
      await tester.pumpAndSettle();
      expect(find.text('Hôpital central'), findsOneWidget);
      expect(find.text('CSI Ekoumdoum'), findsNothing);
    },
  );

  testWidgets('une longue liste s’ouvre avec une case pour écrire', (
    tester,
  ) async {
    String? chosen;
    await tester.pumpWidget(
      _page(
        AppSelectField<String>(
          decoration: const InputDecoration(labelText: 'Pays'),
          items: [
            const DropdownMenuItem(value: '', child: Text('Sans pays')),
            for (final name in [
              'Bénin',
              'Cameroun',
              'Congo',
              'Gabon',
              'Mali',
              'Niger',
              'Sénégal',
              'Tchad',
              'Togo',
            ])
              DropdownMenuItem(value: name, child: Text(name)),
          ],
          onChanged: (value) => chosen = value,
        ),
      ),
    );
    await tester.tap(find.text('Pays'));
    await tester.pumpAndSettle();
    // Une seule lettre suffit, et la ligne vide n'est pas un résultat.
    await tester.enterText(find.byType(TextField), 's');
    await tester.pumpAndSettle();
    expect(find.text('Sénégal'), findsOneWidget);
    expect(find.text('Sans pays'), findsNothing);
    await tester.enterText(find.byType(TextField), 'sen');
    await tester.pumpAndSettle();
    expect(find.text('Cameroun'), findsNothing);
    await tester.tap(find.text('Sénégal'));
    await tester.pumpAndSettle();
    expect(chosen, 'Sénégal');
    expect(find.text('Sénégal'), findsOneWidget);
  });

  testWidgets(
    'un produit reçoit plusieurs lignes, et une ligne sans niveau est refusée',
    (tester) async {
      final links = <Map<String, String?>>[];
      final form = GlobalKey<FormState>();
      await tester.pumpWidget(
        _page(
          SingleChildScrollView(
            child: Form(
              key: form,
              child: ProductLinksEditor(
                links: links,
                references: const [
                  {
                    'id': 'ssp',
                    'reference_type': 'care_level',
                    'name': 'Primaire',
                    'is_active': true,
                  },
                  {
                    'id': 'vieux',
                    'reference_type': 'care_level',
                    'name': 'Ancien',
                    'is_active': false,
                  },
                ],
              ),
            ),
          ),
        ),
      );
      await tester.tap(find.text('Ajouter une ligne'));
      await tester.pumpAndSettle();
      expect(form.currentState!.validate(), isFalse);

      await tester.tap(find.text('Choisir…'));
      await tester.pumpAndSettle();
      expect(find.text('Ancien'), findsNothing);
      await tester.tap(find.text('Primaire').last);
      await tester.pumpAndSettle();
      expect(form.currentState!.validate(), isTrue);
      expect(links.single, {
        'care_level_id': 'ssp',
        'target_population_id': null,
        'pathology_id': null,
      });

      await tester.ensureVisible(find.text('Retirer cette ligne'));
      await tester.tap(find.text('Retirer cette ligne'));
      await tester.pumpAndSettle();
      expect(links, isEmpty);
    },
  );

  test(
    'le téléphone garde toutes les pages, pas seulement la première',
    () async {
      final database = AppDatabase.forTesting(NativeDatabase.memory());
      addTearDown(database.close);
      var online = true;
      var cutAtPage = 99;
      final dio = Dio(BaseOptions(baseUrl: 'https://example.test'))
        ..interceptors.add(
          InterceptorsWrapper(
            onRequest: (options, handler) {
              final page = (options.queryParameters['page'] as int?) ?? 1;
              if (!online || page >= cutAtPage) {
                return handler.reject(
                  DioException.connectionError(
                    requestOptions: options,
                    reason: 'hors ligne',
                  ),
                );
              }
              handler.resolve(
                Response<Map<String, dynamic>>(
                  requestOptions: options,
                  statusCode: 200,
                  data: {
                    'last_page': 3,
                    'data': [
                      {'id': 'p$page', 'name': 'Produit $page'},
                    ],
                  },
                ),
              );
            },
          ),
        );
      final repository = LocalFirstRepository(
        database: database,
        client: ApiClient(dio: dio),
        readSecureValue: (key) async => {
          'auth_token': 'token',
          'cached_user': jsonEncode({'id': 'user-a'}),
        }[key],
      );
      Future<Set<Object?>> ids() async => {
        for (final row in await repository.list(
          collection: 'catalog.products',
          endpoint: '/products',
          organizationId: 'org-a',
        ))
          row['id'],
      };

      expect(await ids(), {'p1', 'p2', 'p3'});
      // Le réseau coupe au milieu : on garde l'ancienne liste entière.
      cutAtPage = 2;
      expect(await ids(), {'p1', 'p2', 'p3'});
      online = false;
      expect(await ids(), {'p1', 'p2', 'p3'});
    },
  );

  test('sans Internet, on retrouve un mot jamais cherché avant', () async {
    final database = AppDatabase.forTesting(NativeDatabase.memory());
    addTearDown(database.close);
    var online = true;
    final dio = Dio(BaseOptions(baseUrl: 'https://example.test'))
      ..interceptors.add(
        InterceptorsWrapper(
          onRequest: (options, handler) => online
              ? handler.resolve(
                  Response<Map<String, dynamic>>(
                    requestOptions: options,
                    statusCode: 200,
                    data: {
                      'data': [
                        {'id': 'p1', 'name': 'Paracétamol'},
                        {
                          'id': 'p2',
                          'name': 'Sérum',
                          'codes': [
                            {'value': '611000'},
                          ],
                        },
                      ],
                    },
                  ),
                )
              : handler.reject(
                  DioException.connectionError(
                    requestOptions: options,
                    reason: 'hors ligne',
                  ),
                ),
        ),
      );
    final repository = LocalFirstRepository(
      database: database,
      client: ApiClient(dio: dio),
      readSecureValue: (key) async => {
        'auth_token': 'token',
        'cached_user': jsonEncode({'id': 'user-a'}),
      }[key],
    );
    Future<List<Object?>> find(String term) async => [
      for (final row in await repository.list(
        collection: 'catalog.products',
        endpoint: '/products',
        organizationId: 'org-a',
        query: {'search': term, 'status': 'active'},
      ))
        row['id'],
    ];

    await find('');
    online = false;
    expect(await find('parace'), ['p1']);
    expect(await find('6110'), ['p2']);
    // Un identifiant technique n'est pas un nom.
    expect(await find('p1'), isEmpty);
    // La liste d'une autre ONG n'est jamais mélangée.
    expect(
      await repository.list(
        collection: 'catalog.products',
        endpoint: '/products',
        organizationId: 'org-b',
        query: {'search': 'parace', 'status': 'active'},
      ),
      isEmpty,
    );
  });

  // Les mêmes champs sur téléphone, tablette debout et tablette couchée.
  for (final size in const [Size(320, 640), Size(800, 1280), Size(1280, 800)]) {
    testWidgets(
      'recherche et liste longue tiennent en ${size.width.toInt()} px',
      (tester) async {
        tester.view.physicalSize = size;
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        await tester.pumpWidget(
          _page(
            Column(
              children: [
                AppSearchField(
                  options: () => ['Un très long nom de médicament ' * 4],
                ),
                AppSelectField<int>(
                  decoration: const InputDecoration(
                    labelText: 'Fuseau horaire',
                  ),
                  items: [
                    for (var i = 0; i < 40; i++)
                      DropdownMenuItem(
                        value: i,
                        child: Text('Choix numéro $i'),
                      ),
                  ],
                  onChanged: (_) {},
                ),
              ],
            ),
          ),
        );
        await tester.enterText(find.byType(TextField), 'tres');
        await tester.pumpAndSettle();
        expect(find.byType(ListTile), findsOneWidget);
        await tester.tap(find.byType(ListTile));
        await tester.pumpAndSettle();
        await tester.tap(find.text('Fuseau horaire'));
        await tester.pumpAndSettle();
        expect(find.text('Choix numéro 0'), findsOneWidget);
        expect(tester.takeException(), isNull);
      },
    );
  }
}
