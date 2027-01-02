// Vérifie les boutons de droits du téléphone (lot D6) : lire, allumer,
// éteindre après confirmation, être bloqué, être refusé, et sans Internet.
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/widgets/app_select_field.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/localization/app_locale.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/features/auth/data/rights_service.dart';
import 'package:sagastock_mobile/src/features/auth/presentation/rights_card.dart';
import 'package:sagastock_mobile/src/features/synchronization/presentation/pending_changes_page.dart';

/// Un faux serveur qui retient l'état de chaque bouton.
class _Server extends Interceptor {
  bool online = true;

  /// Le refus à renvoyer au prochain bouton touché.
  (int, String)? refusal;
  final pressed = <String>[];
  final on = {'1/receipts': false, '1/orders': false, '2/receipts': true};

  @override
  void onRequest(RequestOptions options, RequestInterceptorHandler handler) {
    void fail([Response<dynamic>? response]) => handler.reject(
      DioException(
        requestOptions: options,
        response: response,
        type: response == null
            ? DioExceptionType.connectionError
            : DioExceptionType.badResponse,
      ),
      true,
    );
    if (!online) return fail();
    if (options.method == 'PUT') {
      final no = refusal;
      if (no != null) {
        return fail(
          Response(
            requestOptions: options,
            statusCode: no.$1,
            data: {'message': no.$2},
          ),
        );
      }
      pressed.add('${options.path} ${(options.data as Map)['enabled']}');
      on[options.path.replaceFirst('/profile/rights/user/', '')] =
          (options.data as Map)['enabled'] == true;
    }
    Map<String, dynamic> button(String id, String key, String label) => {
      'key': key,
      'label': label,
      'warning': null,
      'blocked': id == '1' && key == 'orders',
      'on': on['$id/$key'],
      'changed_at': id == '2' ? '24/12/2026 14:36' : null,
      'changed_by': id == '2' ? 'Chef' : null,
    };
    handler.resolve(
      Response<Map<String, dynamic>>(
        requestOptions: options,
        statusCode: 200,
        data: {
          'type': 'user',
          'title': 'Droits des Agents',
          'help': 'Aide',
          'choice': 'Agent',
          'empty': 'Aucun Agent pour le moment.',
          'places': [
            {
              'id': '1',
              'name': 'Awa (awa)',
              'buttons': [
                button('1', 'receipts', 'Enregistrer les entrées en stock'),
                button('1', 'orders', 'Préparer les commandes'),
              ],
            },
            {
              'id': '2',
              'name': 'Ali (ali)',
              'buttons': [
                button('2', 'receipts', 'Enregistrer les entrées en stock'),
              ],
            },
          ],
        },
      ),
    );
  }
}

/// Le service, sans la surveillance de la file (elle a son propre essai).
class _Service extends RightsService {
  _Service({super.client, super.database});

  @override
  Stream<int> waiting() => const Stream.empty();
}

void main() {
  late AppDatabase database;
  late _Server server;
  late RightsService service;

  setUp(() {
    FlutterSecureStorage.setMockInitialValues({
      'auth_token': 'jeton',
      'cached_user': jsonEncode({'id': 'u1', 'role': 'site_admin'}),
    });
    database = AppDatabase.forTesting(NativeDatabase.memory());
    server = _Server();
    service = _Service(
      client: ApiClient(dio: Dio()..interceptors.add(server)),
      database: database,
    );
  });
  tearDown(() async {
    AppLocale.apply('fr');
    await database.close();
  });

  Map<String, dynamic> placeOf(Map<String, dynamic> panel, int index) =>
      RightsService.maps(panel['places'])[index];
  Map<String, dynamic> buttonOf(Map<String, dynamic> panel, int index) =>
      RightsService.maps(placeOf(panel, index)['buttons']).first;

  Future<void> open(WidgetTester tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SingleChildScrollView(child: RightsCard(service: service)),
        ),
      ),
    );
    await tester.pumpAndSettle();
  }

  Future<void> choose(WidgetTester tester, String name) async {
    await tester.tap(find.byType(AppSelectField<String>));
    await tester.pumpAndSettle();
    await tester.tap(find.text(name).last);
    await tester.pumpAndSettle();
  }

  testWidgets('allumer part tout de suite, éteindre demande d’abord', (
    tester,
  ) async {
    await open(tester);
    expect(find.text('Droits des Agents'), findsOneWidget);
    expect(find.byType(Switch), findsNothing, reason: 'on choisit d’abord');
    await choose(tester, 'Awa (awa)');
    expect(find.byType(Switch), findsNWidgets(2));

    await tester.tap(find.byType(Switch).first);
    await tester.pumpAndSettle();
    expect(server.pressed, ['/profile/rights/user/1/receipts true']);
    expect(find.text('Droit activé.'), findsOneWidget);

    await tester.tap(find.byType(Switch).first);
    await tester.pumpAndSettle();
    expect(find.text('Désactiver ce droit ?'), findsOneWidget);
    await tester.tap(find.text('Annuler'));
    await tester.pumpAndSettle();
    expect(server.pressed, hasLength(1), reason: '« Annuler » ne change rien');

    await tester.tap(find.byType(Switch).first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Désactiver'));
    await tester.pumpAndSettle();
    expect(server.pressed.last, '/profile/rights/user/1/receipts false');
  });

  testWidgets('un droit coupé pour toute la FOSA est bloqué, avec la raison', (
    tester,
  ) async {
    await open(tester);
    await choose(tester, 'Awa (awa)');
    expect(tester.widgetList<Switch>(find.byType(Switch)).last.onChanged, null);
    expect(
      find.textContaining('L’Admin Projet a désactivé ce droit'),
      findsOneWidget,
    );
  });

  testWidgets('un refus du serveur est dit tel quel, le bouton ne bouge pas', (
    tester,
  ) async {
    await open(tester);
    await choose(tester, 'Awa (awa)');
    server.refusal = (
      403,
      'Vous ne pouvez pas régler les droits de ce niveau.',
    );
    await tester.tap(find.byType(Switch).first);
    await tester.pumpAndSettle();
    expect(find.text(server.refusal!.$2), findsOneWidget);
    expect(tester.widget<Switch>(find.byType(Switch).first).value, isFalse);
  });

  testWidgets('en anglais', (tester) async {
    AppLocale.apply('en');
    await open(tester);
    await choose(tester, 'Ali (ali)');
    expect(find.text('Agent rights'), findsOneWidget);
    expect(find.text('Record stock receipts'), findsOneWidget);
    expect(find.text('Enabled · 24/12/2026 14:36 · Chef'), findsOneWidget);
  });

  test('sans Internet : le choix se voit, attend, puis reste juste', () async {
    var panel = await service.panel();
    server.online = false;
    Future<bool> press(bool enabled) => service.press(
      type: 'user',
      place: placeOf(panel, 0),
      button: buttonOf(panel, 0),
      enabled: enabled,
    );
    expect(await press(true), isFalse);
    panel = await service.panel();
    expect(buttonOf(panel, 0)['on'], isTrue);
    expect(buttonOf(panel, 0)['pending'], isTrue);
    expect(buttonOf(panel, 1)['pending'], isNull, reason: 'l’autre Agent');

    // Trois gestes dans la même seconde partent dans l'ordre.
    await press(false);
    await press(true);
    final queue = await database.pendingOperations(ownerUserId: 'u1');
    expect(
      queue.map((one) => (jsonDecode(one.payloadJson) as Map)['enabled']),
      [true, false, true],
    );
    for (final old in queue.take(2)) {
      await database.completeOperation(old.operationId);
    }

    // Internet revient avant l'envoi : l'ancien état du serveur ne gagne pas.
    server.online = true;
    expect(buttonOf(await service.panel(), 0)['on'], isTrue);

    // Une fois envoyé, plus rien n'est « en attente », même sans Internet.
    server.online = false;
    final waiting = (await database.watchOperations('u1').first).single;
    expect(waiting.endpoint, '/profile/rights/user/1/receipts');
    expect(operationTitle(waiting), 'Modification — Droit');
    expect(
      operationSubject(waiting),
      'Enregistrer les entrées en stock · Awa (awa) · Activé',
    );
    await database.completeOperationWithResponse(waiting, {
      'message': 'Droit activé.',
      'right': {'id': 'user/1/receipts', 'enabled': true},
    });
    panel = await service.panel();
    expect(buttonOf(panel, 0)['pending'], isNull);
    expect(buttonOf(panel, 0)['on'], isTrue);
  });

  testWidgets('jamais chargé et sans Internet : on l’explique', (tester) async {
    server.online = false;
    await open(tester);
    expect(find.textContaining('Connectez-vous à Internet'), findsOneWidget);
    server.online = true;
    await tester.tap(find.text('Réessayer'));
    await tester.pumpAndSettle();
    expect(find.text('Droits des Agents'), findsOneWidget);
  });

  test('seuls les chefs qui peuvent modifier ont ces boutons', () {
    bool sees(String role, [bool readOnly = false]) =>
        RightsService.concerns({'role': role, 'read_only': readOnly});
    expect(RightsService.chiefs.every(sees), isTrue);
    expect(sees('site_user'), isFalse);
    expect(sees('coordination_admin', true), isFalse);
    expect(RightsService.concerns(null), isFalse);
  });
}
