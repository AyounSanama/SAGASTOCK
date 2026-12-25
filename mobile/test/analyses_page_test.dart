// Les analyses du téléphone (lot A5) : la page, les accueils et la copie
// gardée sans Internet.
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:sagastock_mobile/src/core/connectivity/connectivity_service.dart';
import 'package:sagastock_mobile/src/core/data/local_first_repository.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/features/analyses/data/stock_analysis_service.dart';
import 'package:sagastock_mobile/src/features/analyses/presentation/analyses_page.dart';
import 'package:sagastock_mobile/src/features/coordination/data/coordination_service.dart';
import 'package:sagastock_mobile/src/features/coordination/presentation/coordination_dashboard_page.dart';
import 'package:sagastock_mobile/src/features/organizations/presentation/project_dashboard_page.dart';

/// Une FOSA comme le serveur l'envoie.
Map<String, dynamic> _site(
  String id,
  String name,
  List<String> projects, {
  int stockouts = 0,
  int low = 0,
  int risk = 0,
  int soon = 0,
  int waiting = 0,
  Map<String, dynamic>? plan,
}) => {
  'site_id': id,
  'site': name,
  'facility_id': 'f-$id',
  'project_ids': projects,
  'products': 2,
  'stockouts': stockouts,
  'low': low,
  'risk': risk,
  'soon': soon,
  'waiting': waiting,
  'unplanned': 0,
  'plan': plan ?? {'state': 'unknown', 'missing': <String>[]},
};

/// Un produit comme le serveur l'envoie.
Map<String, dynamic> _product(
  String site,
  String name,
  String status, {
  num? average = 1000,
  num stock = 0,
}) => {
  'site_id': site,
  'code': name.toUpperCase(),
  'product': name,
  'months': 3,
  'average': average,
  'stock': stock,
  'coverage': average == null ? null : stock / average,
  'stockout_days': 0,
  'status': status,
  'exceptional_order': null,
  'since': null,
  'since_days': null,
};

/// La réponse du serveur : deux projets, deux FOSA.
Map<String, dynamic> _data({int months = 3}) => {
  'generated_at': '2026-12-25T13:10:00Z',
  'period': months,
  'months': ['2026-09', '2026-10', '2026-11'],
  'projects': [
    {'id': 'p1', 'code': 'P1', 'name': 'Projet Un'},
    {'id': 'p2', 'code': 'P2', 'name': 'Projet Deux'},
  ],
  'sites': [
    _site(
      's1',
      'CSI Un',
      ['p1'],
      stockouts: 1,
      low: 1,
      risk: 1,
      soon: 2,
      plan: {
        'state': 'late',
        'late_days': 4,
        'expected_on': '2026-12-21',
        'missing': ['Stock de sécurité'],
      },
    ),
    _site('s2', 'CSI Deux', ['p1', 'p2'], waiting: 1),
  ],
  'products': [
    _product('s1', 'Étoile', 'stockout'),
    _product('s1', 'Paracétamol', 'low', stock: 1200),
    _product('s2', 'Nouveau', 'waiting', average: null, stock: 50),
  ],
  'lots': [
    {
      'site_id': 's1',
      'code': 'PARA',
      'product': 'Paracétamol',
      'batch': 'LOT-A',
      'expires_on': '2027-01-24',
      'days': 30,
      'quantity': 1500,
      'usable': true,
      'soon': true,
      'at_risk': 500,
    },
    {
      'site_id': 's1',
      'code': 'PARA',
      'product': 'Paracétamol',
      'batch': 'LOT-B',
      'expires_on': '2027-02-24',
      'days': 61,
      'quantity': 40,
      'usable': false,
      'soon': true,
      'at_risk': null,
    },
  ],
};

/// Un faux service : la réponse est choisie d'avance.
class _FakeAnalysis extends StockAnalysisService {
  _FakeAnalysis({this.answer, this.canSee = true, this.offline = false});
  final Map<String, dynamic>? answer;
  final bool canSee;
  final bool offline;
  final asked = <int>[];

  @override
  Future<bool> allowed() async => canSee;

  @override
  Future<StockAnalysis?> load({int months = StockAnalysisService.usual}) async {
    asked.add(months);
    return answer == null ? null : StockAnalysis(answer!, offline: offline);
  }
}

class _FakeCoordination extends CoordinationService {
  @override
  Future<Map<String, dynamic>> dashboard() async => {
    'generated_at': '2026-12-25T13:10:00Z',
    'mission': {'name': 'Coordination Essai'},
    'stats': {'validated': 2, 'total': 2, 'pending': 0},
    'facilities': <dynamic>[],
    'todo': <dynamic>[],
  };
}

class _Online extends ConnectivityService {
  @override
  Future<bool> get hasNetwork async => true;
}

/// Un écran haut comme un long téléphone, pour voir toutes les cartes.
void _tall(WidgetTester tester) {
  tester.view.physicalSize = const Size(390 * 3, 3000 * 3);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);
}

Future<void> _open(WidgetTester tester, AnalysesPage page) async {
  _tall(tester);
  await tester.pumpWidget(MaterialApp(home: page));
  await tester.pumpAndSettle();
}

/// Choisit une ligne d'une liste déroulante.
Future<void> _choose(WidgetTester tester, String label, String choice) async {
  await tester.tap(find.text(label).last);
  await tester.pumpAndSettle();
  await tester.tap(find.text(choice).last);
  await tester.pumpAndSettle();
}

/// Ouvre un accueil dans une petite application avec la page « Analyses ».
Future<List<Uri>> _openHome(WidgetTester tester, Widget home) async {
  _tall(tester);
  final seen = <Uri>[];
  await tester.pumpWidget(
    MaterialApp.router(
      routerConfig: GoRouter(
        routes: [
          GoRoute(path: '/', builder: (_, _) => home),
          GoRoute(
            path: '/analyses',
            builder: (_, state) {
              seen.add(state.uri);
              return const Scaffold(body: Text('page analyses'));
            },
          ),
        ],
      ),
    ),
  );
  await tester.pumpAndSettle();
  return seen;
}

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  testWidgets('la page montre les chiffres, la date et les livraisons', (
    tester,
  ) async {
    await _open(tester, AnalysesPage(service: _FakeAnalysis(answer: _data())));
    expect(find.textContaining('Calculé le 25/12/2026 à'), findsOneWidget);
    expect(find.textContaining('Sans Internet'), findsNothing);
    expect(find.text('Étoile'), findsOneWidget);
    expect(find.text('Paracétamol'), findsOneWidget);
    expect(find.text('Livraison en retard'), findsOneWidget);
    expect(find.text('En retard de 4 jours'), findsOneWidget);
    expect(find.text('À renseigner : Stock de sécurité'), findsOneWidget);
    expect(find.textContaining('septembre 2026, octobre 2026'), findsOneWidget);
  });

  testWidgets('les filtres projet, FOSA, état et recherche', (tester) async {
    await _open(tester, AnalysesPage(service: _FakeAnalysis(answer: _data())));
    // Un toucher sur la carte « Pré-ruptures » filtre la liste.
    await tester.tap(find.text('Pré-ruptures'));
    await tester.pumpAndSettle();
    expect(find.text('Paracétamol'), findsOneWidget);
    expect(find.text('Étoile'), findsNothing);
    expect(find.text('Pré-rupture (1)'), findsOneWidget);
    // Le deuxième projet n'a que la FOSA « Deux ».
    await _choose(tester, 'Tous mes projets', 'Projet Deux');
    expect(find.text('Aucun produit trouvé'), findsOneWidget);
    expect(find.text('CSI Un'), findsNothing);
  });

  testWidgets('le filtre ONG/Bailleur change les produits et les lots', (
    tester,
  ) async {
    final data = _data();
    data['origins'] = [
      {'id': 'or1', 'label': 'ONG / NGOSSO'},
      {'id': 'or2', 'label': 'ONG / UNICEF'},
    ];
    data['products_by_origin'] = {
      'or1': [_product('s1', 'Paracétamol', 'stockout')],
      'or2': [_product('s1', 'Paracétamol', 'ok', stock: 1200)],
    };
    (data['lots'] as List)[0]['origin_id'] = 'or2';
    (data['lots'] as List)[0]['origin'] = 'ONG / UNICEF';
    (data['lots'] as List)[1]['origin_id'] = 'or1';
    await _open(tester, AnalysesPage(service: _FakeAnalysis(answer: data)));
    expect(find.text('Tous les états (3)'), findsOneWidget);
    await _choose(tester, 'Toutes les origines', 'ONG / NGOSSO');
    expect(find.text('Tous les états (1)'), findsOneWidget);
    expect(find.text('Étoile'), findsNothing);
    expect(find.textContaining('Avec ce filtre, on compte'), findsOneWidget);
    // Le même choix vaut pour l'onglet des péremptions.
    await tester.tap(find.text('Péremptions'));
    await tester.pumpAndSettle();
    expect(find.text('LOT-B'), findsOneWidget);
    expect(find.text('LOT-A'), findsNothing);
    await _choose(tester, 'ONG / NGOSSO', 'ONG / UNICEF');
    expect(find.text('LOT-A'), findsOneWidget);
    expect(find.text('Origine'), findsOneWidget);
  });

  testWidgets('une copie d’avant les origines s’ouvre toujours', (
    tester,
  ) async {
    await _open(tester, AnalysesPage(service: _FakeAnalysis(answer: _data())));
    expect(find.text('ONG/Bailleur'), findsNothing);
    expect(find.text('Étoile'), findsOneWidget);
  });

  testWidgets('chercher sans accent', (tester) async {
    await _open(tester, AnalysesPage(service: _FakeAnalysis(answer: _data())));
    await tester.enterText(find.byType(TextField).first, 'etoile');
    await tester.pumpAndSettle(const Duration(seconds: 1));
    expect(find.text('ÉTOILE · CSI Un'), findsOneWidget);
    expect(find.text('PARACÉTAMOL · CSI Un'), findsNothing);
  });

  testWidgets('descendre, remonter et changer d’onglet ne casse rien', (
    tester,
  ) async {
    // Un vrai petit écran : les cadres du haut sortent de la vue, puis
    // reviennent (carré gris vu sur le téléphone le 25/12/2026).
    tester.view.physicalSize = const Size(390 * 3, 700 * 3);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);
    final many = _data();
    many['products'] = [
      for (var i = 0; i < 40; i++) _product('s1', 'Produit $i', 'ok'),
    ];
    await tester.pumpWidget(
      MaterialApp(
        home: AnalysesPage(service: _FakeAnalysis(answer: many)),
      ),
    );
    await tester.pumpAndSettle();
    for (final move in [-600.0, -600.0, -3000.0, 9000.0, -600.0, 600.0]) {
      await tester.drag(
        find.byType(ListView).first,
        Offset(0, move),
        warnIfMissed: false,
      );
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
    }
    await tester.tap(find.text('Péremptions'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Stock et livraisons'));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    expect(find.textContaining('Calculé le'), findsOneWidget);
  });

  testWidgets('téléphone couché : rien sous les boutons d’Android', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(2340, 1080);
    tester.view.devicePixelRatio = 3;
    tester.view.padding = const FakeViewPadding(right: 135);
    tester.view.viewPadding = const FakeViewPadding(right: 135);
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      MaterialApp(
        home: AnalysesPage(service: _FakeAnalysis(answer: _data())),
      ),
    );
    await tester.pumpAndSettle();
    final list = tester.getRect(find.byType(ListView).first);
    expect(list.right, lessThanOrEqualTo((2340 - 135) / 3));
  });

  testWidgets('la période demande une autre copie', (tester) async {
    final service = _FakeAnalysis(answer: _data());
    await _open(tester, AnalysesPage(service: service));
    await _choose(tester, '3 mois', '12 mois');
    expect(service.asked, [3, 12]);
    expect(find.textContaining('gardent la règle des 3 mois'), findsOneWidget);
  });

  testWidgets('l’onglet Péremptions, ouvert depuis un accueil', (tester) async {
    await _open(
      tester,
      AnalysesPage(
        service: _FakeAnalysis(answer: _data()),
        expiries: true,
        status: 'risk',
        projectId: 'p1',
        siteId: 's1',
      ),
    );
    expect(find.text('LOT-A'), findsOneWidget);
    expect(find.text('LOT-B'), findsNothing);
    expect(find.text('500'), findsWidgets);
    await tester.tap(find.text('Lots bientôt périmés'));
    await tester.pumpAndSettle();
    expect(find.text('LOT-B'), findsOneWidget);
    expect(find.text('Mis de côté'), findsOneWidget);
  });

  testWidgets('sans Internet : la copie, puis le message si rien n’est gardé', (
    tester,
  ) async {
    await _open(
      tester,
      AnalysesPage(service: _FakeAnalysis(answer: _data(), offline: true)),
    );
    expect(find.textContaining('Sans Internet · Calculé le'), findsOneWidget);
    await tester.pumpWidget(const SizedBox());
    await _open(tester, AnalysesPage(service: _FakeAnalysis()));
    expect(find.text('Analyses pas encore reçues'), findsOneWidget);
  });

  testWidgets('une FOSA qui n’est plus à la personne : on montre tout', (
    tester,
  ) async {
    await _open(
      tester,
      AnalysesPage(
        service: _FakeAnalysis(answer: _data()),
        projectId: 'parti',
        siteId: 'parti',
      ),
    );
    expect(find.text('Étoile'), findsOneWidget);
    expect(find.text('Nouveau'), findsOneWidget);
  });

  testWidgets(
    'accueil Coordination : vrais chiffres, un toucher ouvre la liste',
    (tester) async {
      final seen = await _openHome(
        tester,
        CoordinationDashboardPage(
          service: _FakeCoordination(),
          stock: _FakeAnalysis(answer: _data()),
          connectivity: _Online(),
        ),
      );
      expect(find.text('Moyenne pas encore connue : 1'), findsWidgets);
      expect(find.text('Périment dans les 90 jours : 2'), findsOneWidget);
      expect(find.text('Stock par projet'), findsOneWidget);
      expect(find.text('Projet Deux'), findsOneWidget);
      await tester.tap(find.text('Produits en rupture'));
      await tester.pumpAndSettle();
      expect(seen.last.queryParameters, {'status': 'stockout'});
    },
  );

  testWidgets('accueil Projet : une ligne par FOSA, avec son adresse', (
    tester,
  ) async {
    final seen = await _openHome(
      tester,
      ProjectDashboardPage(
        load: () async => {
          'project': {'id': 'p1', 'name': 'Projet Un'},
          'stats': <String, dynamic>{},
        },
        stock: _FakeAnalysis(answer: _data()),
        connectivity: _Online(),
      ),
    );
    expect(find.text('Stock par FOSA'), findsOneWidget);
    expect(find.text('CSI Deux'), findsOneWidget);
    await tester.tap(find.text('Lots à risque').first);
    await tester.pumpAndSettle();
    expect(seen.last.queryParameters, {
      'tab': 'expiries',
      'status': 'risk',
      'project': 'p1',
      'site': 's1',
    });
  });

  testWidgets('droit éteint : pas de chiffres ; rien reçu : un tiret', (
    tester,
  ) async {
    await _openHome(
      tester,
      CoordinationDashboardPage(
        service: _FakeCoordination(),
        stock: _FakeAnalysis(answer: _data(), canSee: false),
        connectivity: _Online(),
      ),
    );
    expect(find.text('Produits en rupture'), findsNothing);
    expect(find.text('FOSA validées'), findsOneWidget);
    await tester.pumpWidget(const SizedBox());
    await _openHome(
      tester,
      CoordinationDashboardPage(
        service: _FakeCoordination(),
        stock: _FakeAnalysis(),
        connectivity: _Online(),
      ),
    );
    expect(find.text('Pas encore reçu sur ce téléphone'), findsNWidgets(3));
  });

  group('la copie gardée', () {
    late AppDatabase database;
    late LocalFirstRepository repository;
    var online = true;
    final asked = <int>[];

    setUp(() {
      online = true;
      asked.clear();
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
                  if (!online) {
                    return handler.reject(
                      DioException(
                        requestOptions: options,
                        type: DioExceptionType.connectionError,
                      ),
                    );
                  }
                  final months = options.queryParameters['months'] as int;
                  asked.add(months);
                  handler.resolve(
                    Response<Map<String, dynamic>>(
                      requestOptions: options,
                      statusCode: 200,
                      data: {'data': _data(months: months)},
                    ),
                  );
                },
              ),
            ),
        ),
      );
    });
    tearDown(() => database.close());

    test('les quatre périodes sont gardées et s’ouvrent hors ligne', () async {
      final user = {
        'id': 'u-copie',
        'role': 'project_admin',
        'organization': {'id': 'o1'},
        'permissions': ['reports.view'],
      };
      final start = DateTime(2026, 12, 25, 14);
      await StockAnalysisService.prefetch(user, repository, now: start);
      expect(asked, [3, 1, 6, 12]);
      // Vingt minutes après : seulement la période habituelle.
      await StockAnalysisService.prefetch(
        user,
        repository,
        now: start.add(const Duration(minutes: 20)),
      );
      expect(asked, [3, 1, 6, 12, 3]);
      online = false;
      for (final months in StockAnalysisService.periods) {
        final kept = await StockAnalysisService.fetch(repository, 'o1', months);
        expect(kept!.offline, isTrue);
        expect(kept.data['period'], months);
        expect(kept.products, hasLength(3));
      }
    });

    test('jamais reçu, sans Internet : rien', () async {
      online = false;
      expect(await StockAnalysisService.fetch(repository, 'o1', 3), isNull);
    });

    test('pas de droit, ou Admin Sago : on ne demande rien', () async {
      for (final user in [
        {'id': 'a', 'role': 'site_user', 'permissions': <String>[]},
        {
          'id': 'b',
          'role': 'sago_admin',
          'permissions': ['reports.view'],
        },
      ]) {
        await StockAnalysisService.prefetch(user, repository);
      }
      expect(asked, isEmpty);
    });
  });
}
