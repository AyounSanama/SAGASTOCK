import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/connectivity/connectivity_service.dart';
import 'package:sagastock_mobile/src/core/connectivity/local_server_finder.dart';
import 'package:sagastock_mobile/src/core/connectivity/server_status.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/core/sync/refresh_after_sync.dart';
import 'package:sagastock_mobile/src/features/home/presentation/home_page.dart';

/// Un faux réseau que le test allume et éteint.
class _Network implements ConnectivityService {
  bool on = true;
  @override
  Future<bool> get hasNetwork async => on;
  @override
  Stream<bool> get networkChanges => const Stream.empty();
}

class _Screen extends StatefulWidget {
  const _Screen(this.onLoad);
  final Future<void> Function() onLoad;
  @override
  State<_Screen> createState() => _ScreenState();
}

class _ScreenState extends State<_Screen> with RefreshAfterSync {
  @override
  void initState() {
    super.initState();
    refreshWhenOnline(widget.onLoad);
  }

  @override
  Widget build(BuildContext context) => const SizedBox();
}

void main() {
  final network = _Network();
  var server = true;
  var asked = 0;
  String? near;

  ServerStatus make() => ServerStatus(
    connectivity: network,
    ping: (address) async {
      asked++;
      return server;
    },
    find: () async => near,
  );

  setUp(() {
    network.on = true;
    server = true;
    asked = 0;
    near = null;
    ServerStatus.shared = make();
  });
  tearDown(() => ServerStatus.shared.stop());

  test('trois états : en ligne, serveur injoignable, hors connexion', () async {
    final status = ServerStatus.shared;
    expect(status.isOnline, isNull);
    await status.check();
    expect(status.state.value, ServerState.online);
    server = false;
    await status.check();
    expect(status.state.value, ServerState.unreachable);
    network.on = false;
    await status.check();
    expect(status.state.value, ServerState.offline);
  });

  test('l’ordinateur trouvé sur le Wi-Fi devient l’adresse utilisée', () async {
    server = false;
    network.on = false;
    near = 'http://192.168.1.7:8091/api/v1';
    await ServerStatus.shared.check();
    expect(ServerStatus.shared.state.value, ServerState.online);
    expect(ServerStatus.shared.address, near);
  });

  test('les demandes suivent l’adresse trouvée, et n’attendent pas longtemps '
      'un serveur absent', () async {
    final client = ApiClient();
    RequestOptions? seen;
    client.dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) {
          seen = options;
          handler.resolve(Response(requestOptions: options, statusCode: 200));
        },
      ),
    );
    near = 'http://192.168.1.7:8091/api/v1';
    server = false;
    await ServerStatus.shared.check();
    await client.dio.get<dynamic>('/stocks');
    expect(seen!.uri.toString(), '$near/stocks');
    expect(seen!.connectTimeout, const Duration(seconds: 10));

    near = null;
    await ServerStatus.shared.check();
    seen = null;
    await expectLater(
      client.dio.get<dynamic>('/stocks'),
      throwsA(isA<DioException>()),
    );
    expect(seen, isNull, reason: 'la lecture ne part pas');
    await client.dio.post<dynamic>('/stocks');
    expect(seen!.connectTimeout, const Duration(seconds: 3));
  });

  testWidgets('hors ligne : on redemande toutes les 15 secondes, et l’écran '
      'se recharge une fois au retour', (tester) async {
    server = false;
    var loads = 0;
    ServerStatus.shared.start();
    await tester.pumpWidget(_Screen(() async => loads++));
    await tester.pump();
    expect(ServerStatus.shared.isOnline, isFalse);
    expect(loads, 0);

    server = true;
    await tester.pump(const Duration(seconds: 15));
    await tester.pump();
    expect(ServerStatus.shared.isOnline, isTrue);
    expect(loads, 1);

    // En ligne : une question par minute, et aucun rechargement inutile.
    final before = asked;
    await tester.pump(const Duration(seconds: 60));
    await tester.pump(const Duration(seconds: 60));
    expect(asked - before, inInclusiveRange(1, 8));
    expect(loads, 1);
    ServerStatus.shared.stop();
  });

  testWidgets(
    'application cachée : aucune question ; rouverte : tout de suite',
    (tester) async {
      ServerStatus.shared.start();
      await tester.pump();
      ServerStatus.shared.didChangeAppLifecycleState(AppLifecycleState.paused);
      final before = asked;
      await tester.pump(const Duration(minutes: 5));
      expect(asked, before);
      ServerStatus.shared.didChangeAppLifecycleState(AppLifecycleState.resumed);
      await tester.pump();
      expect(asked, before + 1);
      ServerStatus.shared.stop();
    },
  );

  testWidgets('le badge de l’accueil change tout seul', (tester) async {
    await tester.binding.setSurfaceSize(const Size(360, 780));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      MaterialApp(
        home: HomePage(
          loadFuture: Future.value([
            <String, dynamic>{'offline': true},
            <String, dynamic>{'name': 'Awa Essai', 'role': 'fosa_admin'},
          ]),
        ),
      ),
    );
    await tester.pump(const Duration(milliseconds: 50));
    expect(find.text('Hors connexion'), findsOneWidget);
    for (final state in [ServerState.unreachable, ServerState.offline]) {
      ServerStatus.shared.state.value = state;
      await tester.pump();
      expect(find.text(state.label), findsOneWidget);
      expect(tester.takeException(), isNull);
    }
    await tester.pumpWidget(const SizedBox());
  });

  test('recherche sur le Wi-Fi : seulement PharmaCare, et éteinte sans '
      'réglage', () async {
    expect(await LocalServerFinder().find(), isNull);
    final list = LocalServerFinder.neighbours('192.168.1.7');
    expect(list, hasLength(253));
    expect(list, isNot(contains('192.168.1.7')));

    // L'outil de test bloque les vraies demandes : on les permet ici, vers
    // une petite maison ouverte sur cet ordinateur seulement.
    final before = HttpOverrides.current;
    HttpOverrides.global = null;
    addTearDown(() => HttpOverrides.global = before);
    {
      Future<String?> visit(Object answer) async {
        final house = await HttpServer.bind('127.0.0.1', 0);
        house.listen((request) {
          request.response
            ..headers.contentType = ContentType.json
            ..write(jsonEncode(answer))
            ..close();
        });
        final found = await LocalServerFinder(
          port: house.port,
        ).knock('127.0.0.1');
        await house.close(force: true);
        return found;
      }

      expect(
        await visit({'service': 'sagastock-api'}),
        startsWith('http://127'),
      );
      expect(await visit({'service': 'autre'}), isNull);
    }
  });
}
