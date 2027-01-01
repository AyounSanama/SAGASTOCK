import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/core/widgets/app_button.dart';
import 'package:sagastock_mobile/src/features/catalog/data/catalog_service.dart';
import 'package:sagastock_mobile/src/features/catalog/presentation/catalog_page.dart';
import 'package:sagastock_mobile/src/features/catalog/presentation/standard_list_entry_page.dart';

/// Un projet et l'état de sa liste, comme le serveur les donne.
Map<String, dynamic> _row(
  String id,
  String name, {
  String state = 'outdated',
  String group = 'todo',
  int? version = 1,
  bool manage = true,
}) => {
  'id': id,
  'name': name,
  'code': id.toUpperCase(),
  'state': state,
  'group': group,
  'can_manage': manage,
  'facilities_count': 4,
  'products_count': version == null ? 0 : 12,
  'version_number': version,
  'published_at': '2026-12-12T08:00:00Z',
  'list': version == null && state != 'draft'
      ? null
      : {'id': 'l1', 'code': 'LS1', 'name': 'Liste A'},
};

/// Un faux serveur pour l'onglet « Listes » : on choisit ses réponses.
class _FakeServer implements HttpClientAdapter {
  _FakeServer({this.scopeId = 'pr1', this.rows});

  /// Les projets et l'état de leur liste.
  final List<Map<String, dynamic>>? rows;

  /// Le projet de la liste déjà enregistrée.
  final String scopeId;
  final asked = <String>[];

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    final path = options.path;
    asked.add('${options.method} $path');
    // La proposition automatique : comme sans internet.
    if (path.endsWith('/standard-list/generate')) {
      throw DioException(
        requestOptions: options,
        type: DioExceptionType.connectionError,
      );
    }
    if (path.endsWith('/publish')) return _json({'list': {}}, 200);
    if (options.method == 'POST' && path.endsWith('/standard-list')) {
      return _json({
        'message': 'Un produit ne dépend pas de cette organisation.',
      }, 422);
    }
    if (options.method == 'DELETE') {
      return _json({'message': 'Cette liste sert encore à des FOSA.'}, 409);
    }
    if (path == '/organizations') return _json({'data': []}, 403);
    if (path.endsWith('/standard-list')) {
      return _json({
        'project_context': {
          'target_population_ids': ['t1'],
        },
        'options': {'laboratory_exam': []},
        'list': {
          'id': 'l1',
          'versions': [
            {
              'version_number': 1,
              'status': 'published',
              'products': [
                {'id': 'p9', 'name': 'Quinine'},
              ],
            },
            {
              'version_number': 2,
              'status': 'draft',
              'laboratory_exam_ids': [],
              'products': [
                {'id': 'p1', 'name': 'Amoxicilline'},
              ],
            },
          ],
        },
      }, 200);
    }
    return _json({
      'data': [
        if (path == '/standard-lists') ...rows ?? [_row(scopeId, 'Projet A')],
        if (path.endsWith('/projects')) {'id': 'pr1', 'name': 'Projet A'},
        if (path.endsWith('/catalog/products')) ...[
          {'id': 'p1', 'name': 'Amoxicilline'},
          {'id': 'p2', 'name': 'Paracétamol'},
        ],
        if (path.endsWith('/catalog/lists'))
          {
            'id': 'l1',
            'code': 'LS1',
            'name': 'Liste A',
            'scope_id': scopeId,
            'versions': [],
          },
      ],
      'last_page': 1,
    }, 200);
  }

  /// Une réponse JSON.
  ResponseBody _json(Object body, int status) => ResponseBody.fromString(
    jsonEncode(body),
    status,
    headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    },
  );

  @override
  void close({bool force = false}) {}
}

/// Ouvre l'onglet « Listes » avec un compte de la Coordination.
Future<_FakeServer> _open(
  WidgetTester tester, {
  String scopeId = 'pr1',
  List<Map<String, dynamic>>? rows,
}) async {
  await tester.binding.setSurfaceSize(const Size(400, 900));
  addTearDown(() => tester.binding.setSurfaceSize(null));
  FlutterSecureStorage.setMockInitialValues({
    'auth_token': 'essai',
    'cached_user': jsonEncode({
      'id': 'u1',
      'role': 'coordination_admin',
      'organization': {'id': 'o1', 'name': 'ONG Essai'},
      'permissions': [
        'catalog.view',
        'catalog.manage',
        'standard_lists.manage',
      ],
    }),
  });
  final server = _FakeServer(scopeId: scopeId, rows: rows);
  final database = AppDatabase.forTesting(NativeDatabase.memory());
  addTearDown(database.close);
  final dio = Dio(BaseOptions(baseUrl: 'http://essai.test/api/v1'))
    ..httpClientAdapter = server;
  await tester.pumpWidget(
    MaterialApp(
      home: CatalogPage(
        initialTab: 2,
        service: CatalogService(
          client: ApiClient(dio: dio),
          database: database,
        ),
      ),
    ),
  );
  await _wait(tester);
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

/// Touche un bouton après l'avoir fait venir à l'écran.
Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.ensureVisible(finder);
  await tester.pump();
  await tester.tap(finder);
  await _wait(tester);
}

/// Dit si la case d'un produit est cochée.
bool _checked(WidgetTester tester, String name) => tester
    .widget<CheckboxListTile>(find.widgetWithText(CheckboxListTile, name))
    .value!;

void main() {
  testWidgets('« Modifier » arrive pré-coché, les erreurs restent visibles', (
    tester,
  ) async {
    await _open(tester);
    expect(find.text('Projet A'), findsOneWidget);
    await _tap(tester, find.widgetWithText(AppButton, 'Mettre à jour'));
    expect(find.text('Liste standard du projet'), findsOneWidget);
    // Le produit de la version en cours est déjà coché, l'autre non.
    expect(_checked(tester, 'Amoxicilline'), isTrue);
    expect(_checked(tester, 'Paracétamol'), isFalse);

    // Sans internet, la proposition le dit et le bouton redevient utilisable.
    await _tap(tester, find.text('Proposer les produits'));
    expect(
      find.text('La proposition automatique demande internet.'),
      findsOneWidget,
    );

    // Rien de coché : le message apparaît dans la fenêtre.
    await _tap(tester, find.widgetWithText(CheckboxListTile, 'Amoxicilline'));
    await _tap(tester, find.text('Enregistrer'));
    expect(find.text('Cochez au moins un produit.'), findsOneWidget);

    // Refus du serveur : sa phrase s'affiche, le bouton ne tourne plus.
    await _tap(tester, find.widgetWithText(CheckboxListTile, 'Paracétamol'));
    await _tap(tester, find.text('Enregistrer'));
    expect(
      find.text('Un produit ne dépend pas de cette organisation.'),
      findsOneWidget,
    );
    expect(find.byType(CircularProgressIndicator), findsNothing);

    // « Annuler » marche encore et ferme la fenêtre.
    await _tap(tester, find.text('Annuler'));
    expect(find.text('Liste standard du projet'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('un projet inconnu ne fait pas planter la fenêtre', (
    tester,
  ) async {
    await _open(tester, scopeId: 'projet-disparu');
    await _tap(tester, find.widgetWithText(AppButton, 'Mettre à jour'));
    expect(find.text('Liste standard du projet'), findsOneWidget);
    expect(tester.takeException(), isNull);
    // Le projet est à choisir avant d'enregistrer.
    await _tap(tester, find.widgetWithText(CheckboxListTile, 'Amoxicilline'));
    await _tap(tester, find.text('Enregistrer'));
    expect(find.text('Choisissez un projet'), findsOneWidget);
  });

  testWidgets('un archivage refusé montre le message du serveur', (
    tester,
  ) async {
    await _open(tester);
    await _tap(tester, find.byTooltip('Actions'));
    await _tap(tester, find.text('Archiver').last);
    // La confirmation, puis le refus.
    expect(find.text('Archiver cet élément ?'), findsOneWidget);
    await _tap(tester, find.text('Archiver').last);
    expect(find.text('Cette liste sert encore à des FOSA.'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  /// Un projet dans chaque état.
  List<Map<String, dynamic>> all({bool manage = true}) => [
    _row(
      'jour',
      'Projet Jour',
      state: 'current',
      group: 'current',
      manage: manage,
    ),
    _row(
      'neuf',
      'Projet Neuf',
      state: 'unconfigured',
      group: 'none',
      version: null,
      manage: manage,
    ),
    _row(
      'rien',
      'Projet Rien',
      state: 'none',
      group: 'none',
      version: null,
      manage: manage,
    ),
    _row('brou', 'Projet Brouillon', state: 'draft', manage: manage),
  ];

  testWidgets('les projets sont rangés par état, avec l’action à faire', (
    tester,
  ) async {
    await _open(tester, rows: all());
    expect(
      find.text('2 projets sur 4 ont une liste en vigueur.'),
      findsOneWidget,
    );
    double top(String text) => tester.getTopLeft(find.text(text)).dy;
    // Ce qui demande une action passe en premier.
    expect(top('Projet Brouillon'), lessThan(top('Projet Neuf')));
    expect(top('Projet Rien'), lessThan(top('Projet Jour')));
    for (final label in ['Valider', 'Configurer', 'Préparer', 'Ouvrir']) {
      expect(find.widgetWithText(AppButton, label), findsOneWidget);
    }
    expect(tester.takeException(), isNull);

    // Un filtre, gardé quand la page se recharge, puis la recherche.
    await _tap(tester, find.text('Sans liste 2'));
    await tester.drag(find.text('Tous 4'), const Offset(0, 400));
    await _wait(tester);
    expect(find.text('Projet Jour'), findsNothing);
    expect(find.text('Projets affichés : 2'), findsOneWidget);
    await _tap(tester, find.text('Tous 4'));
    await tester.enterText(find.byType(TextField), 'jou');
    await _wait(tester);
    expect(find.byKey(const ValueKey('list-group-current')), findsOneWidget);
    expect(find.byKey(const ValueKey('list-group-todo')), findsNothing);
  });

  testWidgets('en lecture seule, on peut seulement ouvrir', (tester) async {
    await _open(tester, rows: all(manage: false));
    expect(find.widgetWithText(AppButton, 'Ouvrir'), findsNWidgets(4));
    await _tap(tester, find.byTooltip('Actions').first);
    expect(find.text('Par FOSA'), findsOneWidget);
    expect(find.text('Archiver'), findsNothing);
    expect(find.text('Modifier'), findsNothing);
  });

  testWidgets('« Valider » montre le brouillon avant de le mettre en service', (
    tester,
  ) async {
    final server = await _open(
      tester,
      rows: [_row('pr1', 'Projet A', state: 'draft')],
    );
    await _tap(tester, find.widgetWithText(AppButton, 'Valider'));
    // Rien n'est validé tant qu'on n'a pas vu les produits.
    expect(server.asked.where((path) => path.endsWith('/publish')), isEmpty);
    expect(find.text('Changements depuis la version 1'), findsOneWidget);
    expect(find.text('Ajoutés : Amoxicilline'), findsOneWidget);
    expect(find.text('Retirés : Quinine'), findsOneWidget);

    await _tap(tester, find.text('Valider la liste'));
    expect(
      server.asked,
      contains('POST /projects/pr1/standard-list/l1/publish'),
    );
    expect(find.text('Liste standard validée et activée.'), findsOneWidget);
    expect(find.text('Projet A'), findsOneWidget);
  });

  testWidgets('les listes archivées restent accessibles', (tester) async {
    await _open(tester);
    await _tap(tester, find.text('Listes archivées'));
    expect(find.text('Liste A'), findsOneWidget);
    await _tap(tester, find.byTooltip('Actions'));
    expect(find.text('Restaurer'), findsOneWidget);
    await tester.tapAt(const Offset(5, 5));
    await _wait(tester);
    await _tap(tester, find.text('Retour aux projets'));
    expect(find.text('Projet A'), findsOneWidget);
  });

  testWidgets('sans personne connectée, la page le dit', (tester) async {
    await tester.pumpWidget(
      MaterialApp(home: StandardListEntryPage(loadUser: () async => null)),
    );
    await tester.pump();
    expect(find.byType(CircularProgressIndicator), findsNothing);
    expect(
      find.text(
        'Votre session est introuvable. Reconnectez-vous puis réessayez.',
      ),
      findsOneWidget,
    );
  });
}
