import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:sagastock_mobile/src/core/theme/app_theme.dart';
import 'package:sagastock_mobile/src/core/theme/app_tokens.dart';
import 'package:sagastock_mobile/src/core/widgets/app_navigation_drawer.dart';

/// Le menu du téléphone est le même que celui du site : fond foncé, page ouverte en orange.
void main() {
  for (final dark in [false, true]) {
    testWidgets('menu foncé comme sur le site (${dark ? 'sombre' : 'clair'})', (
      tester,
    ) async {
      AppColors.dark = dark;
      addTearDown(() => AppColors.dark = false);
      FlutterSecureStorage.setMockInitialValues({});
      await tester.pumpWidget(
        MaterialApp.router(
          theme: dark ? AppTheme.dark : AppTheme.light,
          routerConfig: GoRouter(
            initialLocation: '/home',
            routes: [
              GoRoute(
                path: '/home',
                builder: (_, _) =>
                    const Scaffold(body: AppNavigationDrawer(persistent: true)),
              ),
            ],
          ),
        ),
      );
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      final menu = tester.widget<NavigationDrawer>(
        find.byType(NavigationDrawer),
      );
      expect(menu.backgroundColor, AppColors.sidebar);
      final open = tester.widget<ListTile>(
        find.widgetWithText(ListTile, 'Tableau de bord'),
      );
      // Charte v1.0 : la ligne choisie du menu bleu a son propre texte.
      expect(open.textColor, AppColors.sidebarActiveText);
      final other = tester.widget<ListTile>(
        find.widgetWithText(ListTile, 'Déconnexion'),
      );
      expect(other.textColor, AppColors.sidebarText);
    });
  }

  testWidgets('longue liste, petit écran : « Déconnexion » reste visible', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(360, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    FlutterSecureStorage.setMockInitialValues({
      'cached_user': jsonEncode({
        'role': 'project_admin',
        'permissions': ['reports.view'],
        'navigation': [
          for (final (key, path) in [
            ('dashboard', '/home'),
            ('projects', '/projects'),
            ('facilities', '/health-facilities'),
            ('users', '/users'),
            ('standard-lists', '/standard-lists'),
            ('inventories', '/inventories'),
            ('reports', '/reports'),
            ('profile', '/profile'),
          ])
            {'key': key, 'label': key, 'path': path, 'permission': null},
        ],
      }),
    });
    await tester.pumpWidget(
      MaterialApp.router(
        theme: AppTheme.light,
        routerConfig: GoRouter(
          initialLocation: '/home',
          routes: [
            GoRoute(
              path: '/home',
              builder: (_, _) =>
                  const Scaffold(body: AppNavigationDrawer(persistent: true)),
            ),
          ],
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    expect(
      find.text('Rapports').evaluate().length +
          find.text('reports').evaluate().length,
      1,
    );
    // On peut les toucher tout de suite, sans faire défiler.
    expect(find.text('Paramètres').hitTestable(), findsOneWidget);
    expect(find.text('Déconnexion').hitTestable(), findsOneWidget);
  });
}
