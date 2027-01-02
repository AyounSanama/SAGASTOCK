import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:sagastock_mobile/src/app.dart';
import 'package:sagastock_mobile/src/core/access/application_access.dart';
import 'package:sagastock_mobile/src/core/localization/app_locale.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/core/sync/sync_service.dart';
import 'package:sagastock_mobile/src/core/theme/app_appearance.dart';
import 'package:sagastock_mobile/src/core/theme/app_tokens.dart';
import 'package:sagastock_mobile/src/features/auth/data/auth_service.dart';
import 'package:sagastock_mobile/src/features/auth/presentation/audit_page.dart';
import 'package:sagastock_mobile/src/features/auth/presentation/login_page.dart';
import 'package:sagastock_mobile/src/features/auth/presentation/settings_page.dart';

/// Un faux serveur : on lui dit quoi répondre, il note ce qu'on lui demande.
AuthService _auth(
  List<RequestOptions> asked,
  (int, Object?) Function(RequestOptions) answer,
) {
  final dio = Dio(BaseOptions(baseUrl: 'http://essai.test/api/v1'));
  dio.interceptors.add(
    InterceptorsWrapper(
      onRequest: (options, handler) {
        asked.add(options);
        final (status, data) = answer(options);
        final response = Response<Map<String, dynamic>>(
          requestOptions: options,
          statusCode: status,
          data: data as Map<String, dynamic>?,
        );
        status < 400
            ? handler.resolve(response)
            : handler.reject(
                DioException(
                  requestOptions: options,
                  response: response,
                  type: DioExceptionType.badResponse,
                ),
              );
      },
    ),
  );
  return AuthService(client: ApiClient(dio: dio));
}

GoRouter _router(Widget page) => GoRouter(
  routes: [GoRoute(path: '/', builder: (_, _) => page)],
);

void main() {
  setUp(() {
    // Sans jeton : le verrou par code PIN ne couvre pas l'écran d'essai.
    FlutterSecureStorage.setMockInitialValues({
      // Un Agent n'a pas de droits à régler (ces boutons : rights_card_test).
      'cached_user': '{"id":1,"role":"site_user"}',
    });
  });
  tearDown(() {
    AppAppearance.apply('light');
    AppLocale.apply('fr');
    AppColors.dark = false;
  });

  testWidgets('sombre et anglais s’appliquent tout de suite à l’écran ouvert', (
    tester,
  ) async {
    final asked = <RequestOptions>[];
    await tester.pumpWidget(
      SagaStockApp(
        router: _router(SettingsPage(auth: _auth(asked, (_) => (200, {})))),
      ),
    );
    await tester.pumpAndSettle();
    expect(AppColors.dark, isFalse);

    await tester.tap(find.text('Clair'));
    await tester.pumpAndSettle();
    // Un petit menu, jamais toute la largeur de l'écran.
    expect(
      tester
          .getSize(find.byType(PopupMenuItem<DropdownMenuItem<String>>).first)
          .width,
      lessThanOrEqualTo(300),
    );
    await tester.tap(find.text('Sombre'));
    await tester.pumpAndSettle();
    expect(AppColors.dark, isTrue);
    expect(
      Theme.of(tester.element(find.text('Sombre'))).brightness,
      Brightness.dark,
    );
    expect(asked.last.path, '/auth/theme');
    expect(asked.last.data, {'theme_preference': 'dark'});

    AppLocale.apply('en');
    await tester.pumpAndSettle();
    expect(find.text('Settings'), findsOneWidget);
    expect(find.text('Dark'), findsOneWidget);
    expect(find.text('Sombre'), findsNothing);
  });

  testWidgets('« Système » suit le téléphone', (tester) async {
    addTearDown(tester.platformDispatcher.clearPlatformBrightnessTestValue);
    await tester.pumpWidget(SagaStockApp(router: _router(const SizedBox())));
    AppAppearance.apply('system');
    expect(AppColors.dark, isFalse);
    tester.platformDispatcher.platformBrightnessTestValue = Brightness.dark;
    await tester.pump();
    expect(AppColors.dark, isTrue);
  });

  testWidgets(
    'activer la double authentification montre la clé puis les codes de secours',
    (tester) async {
      tester.view.physicalSize = const Size(1080, 3200);
      tester.view.devicePixelRatio = 2;
      addTearDown(tester.view.reset);
      final asked = <RequestOptions>[];
      final auth = _auth(
        asked,
        (request) => switch (request.path) {
          '/auth/two-factor' => (200, {'secret': 'ABCDEFGH', 'uri': 'x'}),
          '/auth/two-factor/confirm' when request.data['code'] == '123456' => (
            200,
            {
              'recovery_codes': ['AAAA-BBBB'],
            },
          ),
          _ => (
            422,
            {
              'errors': {
                'code': ['Code incorrect ou déjà utilisé.'],
              },
            },
          ),
        },
      );
      await tester.pumpWidget(
        MaterialApp.router(routerConfig: _router(SettingsPage(auth: auth))),
      );
      await tester.pumpAndSettle();

      await tester.enterText(
        find.byType(TextFormField).last,
        'mot-de-passe-essai',
      );
      await tester.tap(find.text('Activer'));
      await tester.pumpAndSettle();
      expect(find.text('ABCD EFGH'), findsOneWidget);

      await tester.enterText(find.byType(TextFormField).last, '000000');
      await tester.tap(find.text('Valider'));
      await tester.pumpAndSettle();
      expect(find.text('Code incorrect ou déjà utilisé.'), findsOneWidget);
      expect(find.text('Inactive'), findsOneWidget);

      await tester.enterText(find.byType(TextFormField).last, '123456');
      await tester.tap(find.text('Valider'));
      await tester.pumpAndSettle();
      expect(find.text('AAAA-BBBB'), findsOneWidget);
      expect(find.text('ABCD EFGH'), findsNothing);
      expect((await auth.cachedUser())!['two_factor_enabled'], isTrue);
    },
  );

  testWidgets(
    'le journal d’audit affiche les actions et cherche dès la première lettre',
    (tester) async {
      final asked = <RequestOptions>[];
      final auth = _auth(
        asked,
        (_) => (
          200,
          {
            'current_page': 1,
            'last_page': 2,
            'data': [
              {
                'label': 'Connexion : échec',
                'sensitive': true,
                'created_at': '2026-12-21T08:00:00Z',
                'user': {'name': 'Personne inventée'},
              },
            ],
          },
        ),
      );
      await tester.pumpWidget(
        MaterialApp.router(routerConfig: _router(AuditPage(auth: auth))),
      );
      await tester.pumpAndSettle();
      expect(find.text('Connexion : échec'), findsOneWidget);
      expect(find.text('Action sensible'), findsOneWidget);
      expect(find.text('Voir plus'), findsOneWidget);

      await tester.enterText(find.byType(TextField), 'c');
      await tester.pump(const Duration(milliseconds: 100));
      // On écrit encore : une demande pour les alertes, une pour les lignes.
      expect(asked, hasLength(2));
      await tester.pump(const Duration(milliseconds: 400));
      await tester.pumpAndSettle();
      expect(asked.last.queryParameters['search'], 'c');
    },
  );

  testWidgets('la page de connexion n’a plus « Paramètres serveur »', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp.router(routerConfig: _router(const LoginPage())),
    );
    await tester.pumpAndSettle();
    expect(find.text('Se connecter'), findsWidgets);
    expect(find.textContaining('serveur'), findsNothing);
  });

  test('sans code, le serveur fait demander le code du téléphone', () async {
    final asked = <RequestOptions>[];
    final auth = _auth(asked, (_) => (403, {'code': 'two_factor_required'}));
    await expectLater(
      auth.login(email: 'essai', password: 'essai'),
      throwsA(isA<TwoFactorRequiredException>()),
    );
    expect((asked.last.data as Map).containsKey('two_factor_code'), isFalse);
  });

  test(
    'une protection devenue obligatoire garde les opérations en attente',
    () {
      final request = RequestOptions(path: '/x');
      expect(
        SyncService.requiresAuthentication(
          DioException(
            requestOptions: request,
            response: Response(
              requestOptions: request,
              statusCode: 403,
              data: {'code': 'two_factor_setup_required'},
            ),
          ),
        ),
        isTrue,
      );
      expect(
        ApplicationAccess.landingPath({
          'role': 'site_user',
          'two_factor_setup_required': true,
        }),
        '/profile/settings',
      );
    },
  );

  testWidgets(
    'l’Admin Sago débloque un compte Coordination depuis le journal',
    (tester) async {
      final asked = <RequestOptions>[];
      Map<String, dynamic> account(String name, bool canAct) => {
        'id': name,
        'name': name,
        'username': name,
        'role': 'Rôle inventé',
        'is_active': true,
        'is_locked': true,
        'can_act': canAct,
        'locked_since': '2026-12-21T08:15:00Z',
      };
      final auth = _auth(
        asked,
        (request) => (
          200,
          request.path == '/security/alerts'
              ? {
                  'alerts': [
                    {
                      'type': 'locked',
                      'level': 'danger',
                      'detail': '1 fois',
                      'title': 'Compte bloqué après 5 erreurs',
                      'at': '2026-12-21T08:00:00Z',
                      'account': account('coordination', true),
                    },
                  ],
                  'blocked': [
                    account('coordination', true),
                    account('agent', false),
                  ],
                }
              : {'current_page': 1, 'last_page': 1, 'data': <dynamic>[]},
        ),
      );
      await tester.pumpWidget(
        MaterialApp.router(routerConfig: _router(AuditPage(auth: auth))),
      );
      await tester.pumpAndSettle();
      await tester.tap(find.text('Activités suspectes (1)'));
      await tester.pumpAndSettle();
      expect(find.text('Compte bloqué après 5 erreurs'), findsOneWidget);
      expect(asked.last.queryParameters['suspicious'], 1);

      await tester.ensureVisible(find.text('Bloqués ou désactivés (2)'));
      await tester.tap(find.text('Bloqués ou désactivés (2)'));
      await tester.pumpAndSettle();
      // Deux comptes bloqués, mais un seul que l'Admin Sago peut traiter.
      expect(find.text('agent'), findsOneWidget);
      expect(find.byIcon(Icons.more_vert_rounded), findsOneWidget);
      await tester.tap(find.byIcon(Icons.more_vert_rounded));
      await tester.pumpAndSettle();
      expect(find.text('Désactiver'), findsOneWidget);
      await tester.tap(find.text('Débloquer'));
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(FilledButton, 'Débloquer'));
      await tester.pumpAndSettle();
      expect(
        asked.map((request) => request.path),
        contains('/security/accounts/coordination/unlock'),
      );
    },
  );

  test('le journal d’audit est réservé à l’Admin Sago', () {
    Map<String, dynamic> user(String role) => {
      'role': role,
      'permissions': ['audit.view'],
    };
    expect(
      ApplicationAccess.navigation(user('sago_admin')).map((e) => e.path),
      contains('/audit'),
    );
    expect(
      ApplicationAccess.moduleAvailable(user('sago_admin'), '/audit'),
      isTrue,
    );
    for (final role in [
      'coordination_admin',
      'project_admin',
      'site_admin',
      'site_user',
    ]) {
      expect(
        ApplicationAccess.navigation(user(role)).map((e) => e.path),
        isNot(contains('/audit')),
      );
      expect(ApplicationAccess.moduleAvailable(user(role), '/audit'), isFalse);
    }
  });
}
