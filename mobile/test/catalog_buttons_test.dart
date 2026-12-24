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
import 'package:sagastock_mobile/src/features/catalog/presentation/standard_list_entry_page.dart';

/// Un faux serveur pour l'onglet « Listes » : on choisit ses réponses.
class _FakeServer implements HttpClientAdapter {
  _FakeServer({this.scopeId = 'pr1'});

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
          'versions': [
            {
              'version_number': 1,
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
Future<_FakeServer> _open(WidgetTester tester, {String scopeId = 'pr1'}) async {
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
  final server = _FakeServer(scopeId: scopeId);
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
    expect(find.text('Liste A'), findsOneWidget);
    await _tap(tester, find.text('Liste A'));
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
    await _tap(tester, find.text('Liste A'));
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
