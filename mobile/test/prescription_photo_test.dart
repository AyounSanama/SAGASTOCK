// Vérifie « Voir l'ordonnance » : le bouton, la photo, les messages et les droits.
import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/features/dispensations/data/clinical_supply_service.dart';
import 'package:sagastock_mobile/src/features/dispensations/presentation/clinical_supply_page.dart';

/// Une toute petite image, d'un seul point.
final _image = base64Decode(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
);

const _patient = {'last_name': 'ESSAI', 'first_name': 'Awa'};

/// Une ordonnance, avec ou sans photo.
Map<String, dynamic> _prescription({String? type = 'image/jpeg'}) => {
  'id': 'p1',
  'reference': 'ORD-1',
  'status': 'dispensed',
  'patient': _patient,
  'items': <dynamic>[],
  'attachment_mime_type': type,
  'attachment_captured_at': '2027-01-02T12:00:00.000000Z',
};

/// Un faux serveur : il donne la photo, ou la panne qu'on lui dit.
class _Service extends ClinicalSupplyService {
  _Service(this.prescription, {this.dispensation = const {}});

  final Map<String, dynamic> prescription, dispensation;
  DioException? failure;
  final asked = <String>[];

  @override
  Future<List<Map<String, dynamic>>> patients(String id) async => [];
  @override
  Future<List<Map<String, dynamic>>> prescriptions(String id) async => [
    prescription,
  ];
  @override
  Future<List<Map<String, dynamic>>> dispensations(String id) async => [
    {
      'id': 'd1',
      'reference': 'DIS-1',
      'status': 'validated',
      'patient': _patient,
      'items': <dynamic>[],
      ...dispensation,
    },
  ];
  @override
  Future<int> pendingCount() async => 0;
  @override
  Stream<int> waiting() => const Stream.empty();
  @override
  Future<Uint8List> photo(String id, String kind, String paperId) async {
    asked.add('$kind/$paperId');
    if (failure case final problem?) throw problem;
    return _image;
  }
}

void _signIn({String role = 'site_user', List<String>? rights}) =>
    FlutterSecureStorage.setMockInitialValues({
      'auth_token': 'essai',
      'cached_user': jsonEncode({
        'id': 'u1',
        'role': role,
        'organization': {'id': 'o1', 'name': 'ONG Essai'},
        'permissions': rights ?? ['prescriptions.view', 'dispensations.view'],
      }),
    });

Future<void> _pump(WidgetTester tester, _Service service, int tab) async {
  // Un petit téléphone : rien ne doit dépasser.
  tester.view.physicalSize = const Size(320, 640);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    MaterialApp(
      key: UniqueKey(),
      home: ClinicalSupplyPage(initialTab: tab, service: service),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  final button = find.text('Voir l’ordonnance');

  testWidgets('la photo s’ouvre ; sans réseau, on le dit et on réessaie', (
    tester,
  ) async {
    _signIn();
    final service = _Service(_prescription())
      ..failure = DioException.connectionError(
        requestOptions: RequestOptions(),
        reason: 'essai',
      );
    await _pump(tester, service, 1);
    await tester.tap(button);
    await tester.pumpAndSettle();
    expect(find.textContaining('Pas de réseau.'), findsOneWidget);
    expect(find.byType(InteractiveViewer), findsNothing);

    service.failure = null;
    await tester.tap(find.text('Réessayer'));
    await tester.pumpAndSettle();
    expect(find.byType(InteractiveViewer), findsOneWidget);
    expect(find.text('ORD-1'), findsOneWidget);
    expect(find.text('ESSAI Awa · 02/01/2027'), findsOneWidget);
    expect(service.asked, ['prescriptions/p1', 'prescriptions/p1']);
    expect(tester.takeException(), isNull);
  });

  testWidgets('un PDF n’est pas demandé : il se lit sur le site', (
    tester,
  ) async {
    _signIn();
    final service = _Service(_prescription(type: 'application/pdf'));
    await _pump(tester, service, 1);
    await tester.tap(button);
    await tester.pumpAndSettle();
    expect(find.textContaining('Ouvrez-le sur le site.'), findsOneWidget);
    expect(service.asked, isEmpty);
  });

  testWidgets('la remise montre sa photo, sinon celle de son ordonnance', (
    tester,
  ) async {
    _signIn();
    for (final (dispensation, wanted) in [
      ({'prescription_attachment_mime_type': 'image/png'}, 'dispensations/d1'),
      ({'prescription': _prescription()}, 'prescriptions/p1'),
    ]) {
      final service = _Service(_prescription(), dispensation: dispensation);
      await _pump(tester, service, 2);
      await tester.tap(button);
      await tester.pumpAndSettle();
      expect(service.asked, [wanted]);
      expect(tester.takeException(), isNull);
    }
  });

  testWidgets('pas de bouton sans photo, sans droit, ou hors de la FOSA', (
    tester,
  ) async {
    _signIn();
    await _pump(tester, _Service(_prescription(type: null)), 1);
    expect(find.text('ORD-1'), findsOneWidget);
    expect(button, findsNothing);
    _signIn(rights: ['dispensations.view']);
    await _pump(tester, _Service(_prescription()), 1);
    expect(button, findsNothing);
    _signIn(role: 'coordination_admin');
    await _pump(tester, _Service(_prescription()), 1);
    expect(button, findsNothing);
  });

  test('la photo est demandée avec la clé de la personne', () async {
    _signIn();
    final database = AppDatabase.forTesting(NativeDatabase.memory());
    addTearDown(database.close);
    late RequestOptions seen;
    final service = ClinicalSupplyService(
      database: database,
      client: ApiClient(
        dio: Dio(BaseOptions(baseUrl: 'https://example.test'))
          ..interceptors.add(
            InterceptorsWrapper(
              onRequest: (options, handler) {
                seen = options;
                handler.resolve(
                  Response<List<int>>(requestOptions: options, data: _image),
                );
              },
            ),
          ),
      ),
    );
    expect(await service.photo('o1', 'dispensations', 'd1'), _image);
    expect(seen.path, '/organizations/o1/dispensations/d1/photo');
    expect(seen.headers['Authorization'], 'Bearer essai');
    expect(seen.responseType, ResponseType.bytes);
  });
}
