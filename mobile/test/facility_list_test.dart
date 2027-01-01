// Un article de la Liste standard retiré pour une seule FOSA.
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
import 'package:sagastock_mobile/src/features/catalog/data/facility_list.dart';
import 'package:sagastock_mobile/src/features/catalog/presentation/facility_lists_page.dart';
import 'package:sagastock_mobile/src/features/catalog/presentation/standard_list_entry_page.dart';

/// Un faux serveur : une liste de deux produits et une ou deux FOSA.
class _Server implements HttpClientAdapter {
  bool offline = false;
  String? refusal;
  bool oneFacility = false;
  List<Map<String, dynamic>> removed = [];
  final sent = <Map<String, dynamic>>[];

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    if (offline) {
      throw DioException(
        requestOptions: options,
        type: DioExceptionType.connectionError,
      );
    }
    if (options.method == 'PUT') {
      if (refusal != null) {
        return _json({
          'errors': {
            'remove': [refusal],
          },
        }, 422);
      }
      sent.add((options.data as Map).cast<String, dynamic>());
      return _json({'facility': {}}, 200);
    }
    return _json({
      'project': {'id': 'pr1', 'name': 'Projet A'},
      'list': {
        'name': 'Liste A',
        'versions': [
          {
            'version_number': 1,
            'status': 'published',
            'products': [
              {'id': 'p2', 'name': 'Paracétamol', 'code': 'PARA'},
              {'id': 'p1', 'name': 'Amoxicilline', 'code': 'AMOX'},
            ],
          },
        ],
      },
      'facilities': [
        {
          'id': 'f1',
          'name': 'CSI Dogba',
          'removed': removed,
          'stock': {'p1': 12.0},
        },
        if (!oneFacility)
          {'id': 'f2', 'name': 'CSI Maga', 'removed': [], 'stock': {}},
      ],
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

const _amoxRemoved = {
  'product_id': 'p1',
  'name': 'Amoxicilline',
  'code': 'AMOX',
  'reason': 'Pas de médecin',
};

/// Le service branché sur le faux serveur.
CatalogService _service(_Server server) {
  FlutterSecureStorage.setMockInitialValues({
    'auth_token': 'essai',
    'cached_user': jsonEncode({'id': 'u1', 'role': 'coordination_admin'}),
  });
  final database = AppDatabase.forTesting(NativeDatabase.memory());
  addTearDown(database.close);
  final dio = Dio(BaseOptions(baseUrl: 'http://essai.test/api/v1'))
    ..httpClientAdapter = server;
  return CatalogService(
    client: ApiClient(dio: dio),
    database: database,
  );
}

/// Laisse le temps aux demandes d'aboutir.
Future<void> _wait(WidgetTester tester) async {
  for (var i = 0; i < 12; i++) {
    await tester.runAsync(
      () => Future<void>.delayed(const Duration(milliseconds: 10)),
    );
    await tester.pump(const Duration(milliseconds: 60));
  }
}

/// Ouvre un écran, puis le referme proprement à la fin.
Future<void> _open(WidgetTester tester, Widget page) async {
  await tester.binding.setSurfaceSize(const Size(400, 900));
  addTearDown(() => tester.binding.setSurfaceSize(null));
  await tester.pumpWidget(MaterialApp(home: page));
  await _wait(tester);
}

/// Ferme l'écran : plus rien n'écoute la base.
Future<void> _shut(WidgetTester tester) async {
  await tester.pumpWidget(const SizedBox());
  await _wait(tester);
}

void main() {
  testWidgets('la Coordination retire un article pour une FOSA', (
    tester,
  ) async {
    final server = _Server();
    await _open(
      tester,
      FacilityListsPage(
        service: _service(server),
        projectId: 'pr1',
        canManage: true,
      ),
    );
    expect(find.text('Toute la liste'), findsNWidgets(2));

    await tester.tap(find.text('CSI Dogba'));
    await _wait(tester);
    expect(find.textContaining('En stock : 12'), findsOneWidget);
    // Rien de changé : rien à enregistrer.
    await tester.tap(find.text('Enregistrer'));
    await _wait(tester);
    expect(find.byKey(const ValueKey('facility-reason')), findsNothing);

    await tester.tap(find.byKey(const ValueKey('facility-product-p1')));
    await tester.pump();
    // Partir sans enregistrer : on demande d'abord.
    await tester.binding.handlePopRoute();
    await _wait(tester);
    expect(find.text('Abandonner les modifications ?'), findsOneWidget);
    await tester.tap(find.text('Continuer la saisie'));
    await _wait(tester);

    await tester.tap(find.text('Enregistrer'));
    await _wait(tester);
    // Le motif est obligatoire.
    await tester.tap(find.text('Enregistrer').last);
    await _wait(tester);
    expect(find.textContaining('Expliquez avec des mots'), findsOneWidget);
    expect(server.sent, isEmpty);

    // Un refus du serveur garde la phrase écrite.
    server.refusal = 'Refus du serveur.';
    await tester.enterText(
      find.byKey(const ValueKey('facility-reason')),
      'Pas de médecin',
    );
    await tester.tap(find.text('Enregistrer').last);
    await _wait(tester);
    expect(find.text('Refus du serveur.'), findsOneWidget);
    expect(find.text('Pas de médecin'), findsOneWidget);

    server.refusal = null;
    await tester.tap(find.text('Enregistrer').last);
    await _wait(tester);
    expect(server.sent.single['remove'], ['p1']);
    expect(server.sent.single['restore'], isEmpty);
    expect(server.sent.single['reason'], 'Pas de médecin');
    expect(find.text('Liste standard par FOSA'), findsOneWidget);
    await _shut(tester);
  });

  testWidgets('sans droit, on lit sans pouvoir changer', (tester) async {
    final server = _Server()..removed = [_amoxRemoved];
    await _open(
      tester,
      FacilityListsPage(
        service: _service(server),
        projectId: 'pr1',
        canManage: false,
      ),
    );
    expect(find.text('1 article(s) retiré(s)'), findsOneWidget);
    await tester.tap(find.text('CSI Dogba'));
    await _wait(tester);
    expect(find.textContaining('Motif : Pas de médecin'), findsOneWidget);
    expect(find.text('Enregistrer'), findsNothing);
    final box = tester.widget<CheckboxListTile>(
      find.byKey(const ValueKey('facility-product-p1')),
    );
    expect(box.onChanged, isNull);
    expect(box.value, isFalse);
    await _shut(tester);
  });

  testWidgets('la FOSA voit son article retiré à part, avec le motif', (
    tester,
  ) async {
    final server = _Server()
      ..removed = [_amoxRemoved]
      ..oneFacility = true;
    await _open(
      tester,
      ProjectStandardListPage(
        service: _service(server),
        user: const {
          'id': 'u1',
          'role': 'site_admin',
          'organization': {'id': 'o1'},
          'project': {'id': 'pr1'},
          'scope': {'project_id': 'pr1', 'organization_id': 'o1'},
        },
      ),
    );
    expect(find.text('Articles retirés pour cette FOSA'), findsOneWidget);
    expect(find.text('Motif : Pas de médecin'), findsOneWidget);
    // Une seule fois : dans la carte, plus dans la liste en vigueur.
    expect(find.text('Amoxicilline'), findsOneWidget);
    expect(find.text('Paracétamol'), findsOneWidget);
    await _shut(tester);
  });

  test('sans Internet, le choix est gardé et déjà montré', () async {
    final server = _Server();
    final service = _service(server);
    final facility = listFacilities(
      await service.projectStandardList('pr1'),
    ).first;
    server.offline = true;
    Future<void> change(List<String> remove, List<String> restore) async =>
        expect(
          await service.adjustFacility(
            projectId: 'pr1',
            facility: facility,
            remove: remove,
            restore: restore,
            reason: 'Pas de médecin',
          ),
          isFalse,
        );

    await change(['p1'], []);
    var shown = listFacilities(await service.projectStandardList('pr1'));
    expect(removedItems(shown.first).single['name'], 'Amoxicilline');
    expect(shown.first['pending'], isTrue);
    // L'autre FOSA ne change pas.
    expect(removedItems(shown.last), isEmpty);
    expect(shown.last['pending'], isNull);

    await change([], ['p1']);
    shown = listFacilities(await service.projectStandardList('pr1'));
    expect(removedItems(shown.first), isEmpty);
  });
}
