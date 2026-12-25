// Vérifie la fiche d'une FOSA sans Internet : ses pharmacies, départements et
// sites se comptent juste, avant et après l'envoi au serveur.
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/data/local_first_repository.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/features/structures/data/structure_service.dart';
import 'package:sagastock_mobile/src/features/structures/presentation/facilities_page.dart';

void main() {
  late AppDatabase database;
  late StructureService service;
  var network = true;
  late Map<String, dynamic> facility;
  final sent = <RequestOptions>[];

  setUp(() {
    network = true;
    sent.clear();
    facility = {
      'id': 'f1',
      'name': 'Hôpital de Maroua',
      'code': 'HOP',
      'facility_type': 'hospital',
      'departments': [
        {'id': 'd1', 'name': 'Pédiatrie', 'code': 'PED'},
      ],
      'pharmacies': [
        {'id': 'p1', 'name': 'Centrale', 'code': 'CEN', 'floor': '2'},
      ],
      'sites': [
        {'id': 's1', 'name': 'Magasin', 'code': 'MAG'},
      ],
    };
    database = AppDatabase.forTesting(NativeDatabase.memory());
    service = StructureService(
      repository: LocalFirstRepository(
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
                  if (!network) {
                    return handler.reject(
                      DioException(
                        requestOptions: options,
                        type: DioExceptionType.connectionError,
                      ),
                    );
                  }
                  sent.add(options);
                  final search = '${options.queryParameters['search'] ?? ''}';
                  handler.resolve(
                    Response<Map<String, dynamic>>(
                      requestOptions: options,
                      statusCode: 200,
                      data: {
                        'facilities': {
                          'data': search == 'rien'
                              ? <dynamic>[]
                              : [jsonDecode(jsonEncode(facility))],
                        },
                        'archived_facilities': <dynamic>[],
                      },
                    ),
                  );
                },
              ),
            ),
        ),
      ),
    );
  });
  tearDown(() => database.close());

  /// La fiche telle que l'écran la reçoit.
  Future<Map<String, dynamic>> read() async =>
      ((await service.list('o1'))['facilities']['data'] as List).single
          as Map<String, dynamic>;

  /// Les noms d'une liste de la fiche.
  List<String> names(Map<String, dynamic> value, String key) => [
    for (final item in value[key] as List) '${item['name']}',
  ];

  /// Enregistre une pharmacie.
  Future<bool> save(String name, {Map<String, dynamic>? current}) =>
      service.saveChild(
        organizationId: 'o1',
        facilityId: 'f1',
        kind: 'pharmacy',
        childId: current?['id'] as String?,
        current: current,
        data: {'code': 'NEW', 'name': name},
      );

  test('une pharmacie ajoutée sans Internet se compte tout de suite', () async {
    await read();
    network = false;
    expect(await save('Annexe'), isFalse);
    final offline = await read();
    expect(names(offline, 'pharmacies'), ['Annexe', 'Centrale']);
    expect(names(offline, 'departments'), ['Pédiatrie']);
    expect(names(offline, 'sites'), ['Magasin']);
    // Le serveur ne reçoit que ce qu'il attend.
    final operation = (await database.pendingOperations(
      ownerUserId: 'u1',
    )).single;
    expect(jsonDecode(operation.payloadJson), {
      'code': 'NEW',
      'name': 'Annexe',
    });
  });

  test('un changement sans Internet reste affiché, sans rien perdre', () async {
    final pharmacy = ((await read())['pharmacies'] as List).single as Map;
    network = false;
    await save('Grande pharmacie', current: pharmacy.cast());
    for (var i = 0; i < 2; i++) {
      final kept = ((await read())['pharmacies'] as List).single as Map;
      expect(kept['name'], 'Grande pharmacie');
      expect(kept['floor'], '2');
    }
  });

  test('un élément archivé sans Internet ne revient pas', () async {
    await read();
    network = false;
    for (final (kind, id) in [
      ('pharmacy', 'p1'),
      ('site', 's1'),
      ('department', 'd1'),
    ]) {
      await service.archiveChild(
        organizationId: 'o1',
        facilityId: 'f1',
        kind: kind,
        childId: id,
      );
    }
    final offline = await read();
    for (final key in ['pharmacies', 'sites', 'departments']) {
      expect(names(offline, key), isEmpty, reason: key);
    }
  });

  test('une recherche n’efface pas la liste gardée', () async {
    await read();
    final found = await service.list('o1', search: 'rien');
    expect(found['facilities']['data'], isEmpty);
    network = false;
    expect(names(await read(), 'pharmacies'), ['Centrale']);
    final offline = await service.list('o1', search: 'maroua');
    expect(names(offline['facilities'], 'data'), ['Hôpital de Maroua']);
    final nothing = await service.list('o1', search: 'garoua');
    expect(nothing['facilities']['data'], isEmpty);
  });

  testWidgets('la fiche se recharge seule après l’envoi', (tester) async {
    await tester.binding.setSurfaceSize(const Size(420, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    late Map<String, dynamic> value;
    // Une FOSA dont le type n'est pas encore connu.
    facility.remove('facility_type');
    await tester.runAsync(() async {
      await read();
      network = false;
      await save('Annexe');
      value = await read();
    });
    await tester.pumpWidget(
      MaterialApp(
        home: FacilityDetailsPage(
          organizationId: 'o1',
          facility: value,
          service: service,
        ),
      ),
    );
    await tester.runAsync(
      () => Future<void>.delayed(const Duration(milliseconds: 200)),
    );
    await tester.pumpAndSettle();
    expect(find.text('Pharmacies (2)'), findsOneWidget);
    expect(find.text('NEW · En attente de synchronisation'), findsOneWidget);
    // Pas encore de type connu : on ne montre jamais « null ».
    expect(find.textContaining('null'), findsNothing);

    // Le réseau revient : la file se vide et le serveur connaît la pharmacie.
    await tester.runAsync(() async {
      network = true;
      (facility['pharmacies'] as List).add({
        'id': 'p2',
        'name': 'Annexe',
        'code': 'NEW',
      });
      final operation = (await database.pendingOperations(
        ownerUserId: 'u1',
      )).single;
      await database.completeOperationWithResponse(operation, {
        'pharmacy': {'id': 'p2', 'name': 'Annexe', 'code': 'NEW'},
      });
      await Future<void>.delayed(const Duration(milliseconds: 400));
    });
    await tester.pumpAndSettle();
    expect(find.text('Pharmacies (2)'), findsOneWidget);
    expect(find.text('NEW'), findsOneWidget);
    // On ferme l'écran pour arrêter l'écoute de la file.
    await tester.pumpWidget(const SizedBox());
    await tester.pump(const Duration(seconds: 1));
  });
}
