// Vérifie le retour de médicaments : le bouton, les règles, et sans Internet.
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/features/dispensations/data/clinical_supply_service.dart';
import 'package:sagastock_mobile/src/features/dispensations/presentation/clinical_supply_page.dart';

/// Une remise : 6 boîtes d'un lot, 2 d'un autre déjà toutes rendues.
Map<String, dynamic> _dispensation({num returned = 0}) => {
  'id': 'd1',
  'reference': 'DSP-1',
  'status': 'validated',
  'patient': {'last_name': 'Essai'},
  'items': [
    {
      'id': 'l1',
      'quantity': '6.0000',
      'quantity_returned': '$returned',
      'product': {'name': 'Paracétamol'},
      'batch': {'batch_number': 'LOT-A'},
    },
    {
      'id': 'l2',
      'quantity': '2.0000',
      'quantity_returned': '2.0000',
      'product': {'name': 'Amoxicilline'},
      'batch': {'batch_number': 'LOT-B'},
    },
  ],
};

/// Un faux serveur : il refuse la première demande si on le lui dit.
class _Service extends ClinicalSupplyService {
  _Service(this.dispensation, {this.refuseOnce = false});

  final Map<String, dynamic> dispensation;
  bool refuseOnce;
  final sent = <Map<String, dynamic>>[];

  @override
  Future<List<Map<String, dynamic>>> patients(String id) async => [];
  @override
  Future<List<Map<String, dynamic>>> prescriptions(String id) async => [];
  @override
  Future<List<Map<String, dynamic>>> dispensations(String id) async => [
    dispensation,
  ];
  @override
  Future<int> pendingCount() async => 0;
  @override
  Stream<int> waiting() => const Stream.empty();

  @override
  Future<bool> returnDispensation(
    String id,
    String dispensationId,
    Map<String, dynamic> data,
  ) async {
    if (refuseOnce) {
      refuseOnce = false;
      final request = RequestOptions(path: '/return');
      throw DioException(
        requestOptions: request,
        response: Response(
          requestOptions: request,
          statusCode: 423,
          data: {'message': 'Stock bloqué : un inventaire est en cours.'},
        ),
      );
    }
    sent.add(data);
    return true;
  }
}

void _signIn(List<String> permissions) =>
    FlutterSecureStorage.setMockInitialValues({
      'auth_token': 'essai',
      'cached_user': jsonEncode({
        'id': 'u1',
        'role': 'site_user',
        'organization': {'id': 'o1', 'name': 'ONG Essai'},
        'permissions': permissions,
      }),
    });

Future<void> _pump(WidgetTester tester, ClinicalSupplyService service) async {
  tester.view.physicalSize = const Size(1200, 2600);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    MaterialApp(home: ClinicalSupplyPage(initialTab: 2, service: service)),
  );
  await tester.pumpAndSettle();
}

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.tap(finder.last);
  await tester.pumpAndSettle();
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  const rights = ['dispensations.view', 'dispensations.manage'];

  testWidgets('retour : règles, refus du serveur, puis enregistré', (
    tester,
  ) async {
    _signIn(rights);
    final service = _Service(_dispensation(returned: 1), refuseOnce: true);
    await _pump(tester, service);
    await _tap(tester, find.text('Retour de boîtes'));
    expect(find.text('Retour de médicaments'), findsOneWidget);
    // Un seul lot peut encore revenir : il est déjà choisi.
    expect(find.text('LOT-A · Paracétamol'), findsOneWidget);

    expect(find.text('Le patient peut rendre 5 au maximum.'), findsOneWidget);

    // Rien n'est écrit : tout est demandé.
    await _tap(tester, find.text('Enregistrer'));
    expect(find.text('Champ obligatoire.'), findsOneWidget);
    expect(find.text('Dites dans quel état sont les boîtes.'), findsOneWidget);

    await tester.enterText(find.byKey(const ValueKey('return-quantity')), '6');
    await tester.enterText(
      find.byKey(const ValueKey('return-reason')),
      'Boîtes ouvertes',
    );
    await _tap(tester, find.byKey(const ValueKey('return-condition')));
    await _tap(tester, find.text('Abîmées ou douteuses'));
    expect(
      find.text('Elles vont en quarantaine. Le Responsable décide.'),
      findsOneWidget,
    );
    await _tap(tester, find.text('Enregistrer'));
    expect(find.text('Le patient peut rendre 5 au maximum.'), findsOneWidget);
    expect(service.sent, isEmpty);

    // Le serveur refuse : la saisie revient, avec la raison.
    await tester.enterText(find.byKey(const ValueKey('return-quantity')), '2');
    await _tap(tester, find.text('Enregistrer'));
    expect(
      find.text('Stock bloqué : un inventaire est en cours.'),
      findsOneWidget,
    );
    await _tap(tester, find.text('Enregistrer'));
    expect(service.sent.single, {
      'reason': 'Boîtes ouvertes',
      'items': [
        {
          'dispensation_item_id': 'l1',
          'quantity': 2.0,
          'condition': 'doubtful',
        },
      ],
    });
    expect(
      find.text('Retour enregistré. Les boîtes sont en quarantaine.'),
      findsOneWidget,
    );
  });

  testWidgets('pas de bouton sans le droit, ni quand tout est rendu', (
    tester,
  ) async {
    _signIn(['dispensations.view']);
    await _pump(tester, _Service(_dispensation()));
    expect(find.text('DSP-1'), findsOneWidget);
    expect(find.text('Retour de boîtes'), findsNothing);

    await tester.pumpWidget(const SizedBox());
    _signIn(rights);
    await _pump(tester, _Service(_dispensation(returned: 6)));
    expect(find.text('Retour de boîtes'), findsNothing);
  });

  testWidgets('même numéro chez deux bailleurs : l’origine est écrite', (
    tester,
  ) async {
    Map<String, dynamic> item(String id, String donor) => {
      'id': id,
      'quantity': '4',
      'quantity_returned': '0',
      'product': {'name': 'Paracétamol'},
      'batch': {
        'batch_number': 'LOT-A',
        'stock_origin': {'label': donor},
      },
    };
    _signIn(rights);
    await _pump(
      tester,
      _Service({
        ..._dispensation(),
        'items': [item('l1', 'ONG Un'), item('l2', 'ONG Deux')],
      }),
    );
    await _tap(tester, find.text('Retour de boîtes'));
    await _tap(tester, find.byKey(const ValueKey('return-item')));
    expect(find.text('LOT-A (ONG Un) · Paracétamol'), findsWidgets);
    expect(find.text('LOT-A (ONG Deux) · Paracétamol'), findsWidgets);
  });

  test('sans Internet, le retour attend et se voit sur la remise', () async {
    _signIn(rights);
    final database = AppDatabase.forTesting(NativeDatabase.memory());
    addTearDown(database.close);
    var online = true;
    final client = ApiClient(
      dio: Dio(BaseOptions(baseUrl: 'https://example.test'))
        ..interceptors.add(
          InterceptorsWrapper(
            onRequest: (options, handler) => online
                ? handler.resolve(
                    Response<Map<String, dynamic>>(
                      requestOptions: options,
                      statusCode: 200,
                      data: {
                        'data': [_dispensation()],
                      },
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
    );
    final service = ClinicalSupplyService(client: client, database: database);
    expect((await service.dispensations('o1')).single['status'], 'validated');

    online = false;
    Future<bool> giveBack(num quantity) =>
        service.returnDispensation('o1', 'd1', {
          'reason': 'Traitement arrêté',
          'items': [
            {
              'dispensation_item_id': 'l1',
              'quantity': quantity,
              'condition': 'good',
            },
          ],
        });
    expect(await giveBack(2), isFalse);
    var row = (await service.dispensations('o1')).single;
    expect(row['status'], 'partially_returned');
    expect(row['offline_pending'], isTrue);
    expect(row['items'][0]['quantity_returned'], 2);

    expect(await giveBack(4), isFalse);
    row = (await service.dispensations('o1')).single;
    expect(row['status'], 'returned');
  });
}
