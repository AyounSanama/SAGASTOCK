import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/core/sync/refresh_after_sync.dart';
import 'package:sagastock_mobile/src/core/sync/stock_watch.dart';

/// Un petit écran qui compte combien de fois il s'est rechargé.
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
    refreshWhenStockMoves(widget.onLoad);
  }

  @override
  Widget build(BuildContext context) => const SizedBox();
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('le téléphone voit quand le numéro du stock change', () async {
    FlutterSecureStorage.setMockInitialValues({'auth_token': 'jeton'});
    String? version = '4';
    final dio = Dio(BaseOptions(baseUrl: 'https://example.test'));
    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) => version == null
            ? handler.reject(DioException(requestOptions: options))
            : handler.resolve(
                Response<Map<String, dynamic>>(
                  requestOptions: options,
                  statusCode: 200,
                  data: {'stock_version': version},
                ),
              ),
      ),
    );
    final client = ApiClient(dio: dio);
    Future<bool> ask(String who) => StockWatch.moved(who, client: client);

    expect(await ask('agent'), isFalse, reason: 'première fois');
    expect(await ask('agent'), isFalse, reason: 'rien de neuf');
    version = '5';
    expect(await ask('agent'), isTrue);
    expect(await ask('agent'), isFalse, reason: 'déjà vu');
    // Sans Internet : on ne sait pas, et on n'oublie pas le numéro connu.
    version = null;
    expect(await ask('agent'), isFalse);
    version = '6';
    expect(await ask('agent'), isTrue);
    // Une autre personne n'hérite pas du numéro de la première.
    version = '90';
    expect(await ask('chef'), isFalse);
  });

  testWidgets('un écran de stock se recharge, puis se tait une fois fermé', (
    tester,
  ) async {
    var loads = 0;
    await tester.pumpWidget(
      _Screen(() async {
        loads++;
        throw StateError('réseau perdu');
      }),
    );
    StockWatch.tell();
    await tester.pump();
    expect(loads, 1);
    await tester.pumpWidget(const SizedBox());
    StockWatch.tell();
    expect(loads, 1);
  });
}
