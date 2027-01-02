// Vérifie le geste « Retour » d'Android : il ferme la page, pas PharmaCare.
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:sagastock_mobile/src/app.dart';

void main() {
  testWidgets('un menu se ferme : la page ouverte dessous garde « Retour »', (
    tester,
  ) async {
    FlutterSecureStorage.setMockInitialValues({});
    // Ce que l'application dit à Android : vrai = « je m'occupe du retour ».
    bool? handled;
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
      SystemChannels.platform,
      (call) async {
        if (call.method == 'SystemNavigator.setFrameworkHandlesBack') {
          handled = call.arguments as bool;
        }
        return null;
      },
    );
    // Comme dans PharmaCare : les pages vivent dans un cadre commun.
    final router = GoRouter(
      routes: [
        ShellRoute(
          builder: (_, _, child) => child,
          routes: [
            GoRoute(
              path: '/',
              builder: (context, _) => TextButton(
                onPressed: () => Navigator.of(
                  context,
                ).push<void>(MaterialPageRoute(builder: (_) => const _Form())),
                child: const Text('ouvrir'),
              ),
            ),
          ],
        ),
      ],
    );
    await tester.pumpWidget(SagaStockApp(router: router));
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    await tester.pumpAndSettle();
    expect(handled, isNot(true), reason: 'accueil : Android peut quitter');

    await tester.tap(find.text('ouvrir'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('menu'));
    await tester.pumpAndSettle();
    expect(handled, isTrue);
    await tester.tap(find.text('choix'));
    await tester.pumpAndSettle();
    expect(handled, isTrue, reason: 'le formulaire est encore ouvert');

    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    expect(find.text('ouvrir'), findsOne);
    expect(handled, isFalse, reason: 'de nouveau sur l’accueil');
  });
}

/// Un formulaire avec un petit menu qui couvre tout l'écran.
class _Form extends StatelessWidget {
  const _Form();

  @override
  Widget build(BuildContext context) => TextButton(
    onPressed: () => showMenu<int>(
      context: context,
      useRootNavigator: true,
      position: RelativeRect.fill,
      items: const [PopupMenuItem(value: 1, child: Text('choix'))],
    ),
    child: const Text('menu'),
  );
}
