// Vérifie la cloche : le compteur, la page des messages et le mode hors ligne.
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:sagastock_mobile/src/core/data/local_first_repository.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/features/notifications/data/notification_service.dart';
import 'package:sagastock_mobile/src/features/notifications/presentation/notification_bell.dart';
import 'package:sagastock_mobile/src/features/notifications/presentation/notifications_page.dart';

/// Un faux service : pas de serveur, pas de base.
class _FakeService implements NotificationService {
  _FakeService({this.offline = false, this.refuse = false});
  final bool offline;
  final bool refuse;
  int saved = 0;
  final items = <Map<String, dynamic>>[
    {
      'id': 'n1',
      'title': 'Inventaire à valider',
      'message': 'CSI Un a envoyé l’inventaire INV-1.',
      'action_path': '/inventories',
      'read': false,
      'created_at': '2026-12-23T08:00:00Z',
    },
  ];

  @override
  Future<List<Map<String, dynamic>>> list({void Function()? onOffline}) async {
    if (refuse) {
      final request = RequestOptions(path: '/notifications');
      throw DioException(
        requestOptions: request,
        response: Response(requestOptions: request, statusCode: 500),
      );
    }
    if (offline) onOffline?.call();
    return items;
  }

  @override
  Future<List<Map<String, dynamic>>> localList() async => items;
  @override
  Future<bool> markRead(String id) async => !offline;
  @override
  Future<bool> markAllRead() async => !offline;
  @override
  Future<void> save(List<Map<String, dynamic>> items) async => saved++;
  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

/// Un faux serveur : il répond ces messages, ou il est injoignable.
LocalFirstRepository _repository(
  AppDatabase database,
  List<Map<String, dynamic>>? answer,
) => LocalFirstRepository(
  database: database,
  client: ApiClient(
    dio: Dio(BaseOptions(baseUrl: 'https://example.test'))
      ..interceptors.add(
        InterceptorsWrapper(
          onRequest: (options, handler) => answer == null
              ? handler.reject(
                  DioException(
                    requestOptions: options,
                    type: DioExceptionType.connectionError,
                  ),
                )
              : handler.resolve(
                  Response<Map<String, dynamic>>(
                    requestOptions: options,
                    statusCode: 200,
                    data: {'data': answer},
                  ),
                ),
        ),
      ),
  ),
  readSecureValue: (key) async => {
    'auth_token': 'token',
    'cached_user': jsonEncode({'id': 'user-a'}),
  }[key],
);

void main() {
  testWidgets('la cloche montre le nombre du téléphone puis du serveur', (
    tester,
  ) async {
    var now = 3;
    final router = GoRouter(
      routes: [
        GoRoute(
          path: '/',
          builder: (_, _) => Scaffold(
            body: NotificationBell(
              countSaved: () async => 1,
              countNow: () async => now,
            ),
          ),
        ),
        GoRoute(
          path: '/notifications',
          builder: (_, _) =>
              Scaffold(appBar: AppBar(), body: const Text('Mes messages')),
        ),
      ],
    );
    await tester.pumpWidget(MaterialApp.router(routerConfig: router));
    await tester.pumpAndSettle();
    expect(find.text('3'), findsOneWidget);
    expect(find.byTooltip('Notifications : 3 non lues'), findsOneWidget);

    await tester.tap(find.byType(NotificationBell));
    await tester.pumpAndSettle();
    expect(find.text('Mes messages'), findsOneWidget);

    // Au retour, tout est lu : plus de pastille.
    now = 0;
    await tester.pageBack();
    await tester.pumpAndSettle();
    expect(find.byTooltip('Notifications'), findsOneWidget);
    expect(find.text('3'), findsNothing);
  });

  testWidgets('une cloche en panne garde le dernier nombre', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: NotificationBell(
            countSaved: () async => 2,
            countNow: () async => throw Exception('panne'),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('2'), findsOneWidget);
  });

  testWidgets('la cloche recompte quand un message est lu ailleurs', (
    tester,
  ) async {
    var saved = 2;
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: NotificationBell(
            countSaved: () async => saved,
            countNow: () async => 2,
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('2'), findsOneWidget);
    saved = 1;
    NotificationService.changes.value++;
    await tester.pumpAndSettle();
    expect(find.text('1'), findsOneWidget);
  });

  testWidgets('la page dit « Hors ligne » et garde la lecture', (tester) async {
    final service = _FakeService(offline: true);
    await tester.pumpWidget(
      MaterialApp(home: NotificationsPage(service: service)),
    );
    await tester.pumpAndSettle();
    expect(find.text('Hors ligne'), findsOneWidget);
    expect(find.text('Inventaire à valider'), findsOneWidget);

    await tester.tap(find.text('Tout lire'));
    await tester.pumpAndSettle();
    expect(service.items.single['read'], isTrue);
    expect(service.saved, 1);
  });

  testWidgets('avec Internet, pas de bandeau ; une erreur est dite', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(home: NotificationsPage(service: _FakeService())),
    );
    await tester.pumpAndSettle();
    expect(find.text('Hors ligne'), findsNothing);

    await tester.pumpWidget(
      MaterialApp(
        home: NotificationsPage(
          key: const Key('erreur'),
          service: _FakeService(refuse: true),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.textContaining('Le serveur ne répond pas'), findsOneWidget);
    expect(find.text('Inventaire à valider'), findsOneWidget);
  });

  test('le service range, compte et garde les messages hors ligne', () async {
    final database = AppDatabase.forTesting(NativeDatabase.memory());
    addTearDown(database.close);
    final online = NotificationService(
      repository: _repository(database, [
        {'id': 'a', 'read': true, 'created_at': '2026-12-21T08:00:00Z'},
        {'id': 'b', 'read': false, 'created_at': '2026-12-23T08:00:00Z'},
        {'id': 'c', 'read': false, 'created_at': '2026-12-22T08:00:00Z'},
      ]),
    );
    expect((await online.list()).map((item) => item['id']), ['b', 'c', 'a']);
    expect(await online.unreadCount(), 2);

    // Sans Internet : la copie, et on le sait.
    final offline = NotificationService(
      repository: _repository(database, null),
    );
    var told = false;
    final items = await offline.list(onOffline: () => told = true);
    expect(told, isTrue);
    expect(items.map((item) => item['id']), ['b', 'c', 'a']);

    // Un message lu sans Internet reste lu quand on revient.
    items.first['read'] = true;
    await offline.save(items);
    expect(await offline.savedUnreadCount(), 1);
  });
}
