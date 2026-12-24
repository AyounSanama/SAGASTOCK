import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/connectivity/connectivity_service.dart';
import 'package:sagastock_mobile/src/features/organizations/presentation/project_dashboard_page.dart';

/// Un faux réseau : on choisit s'il y a Internet ou pas.
class _FakeConnectivity extends ConnectivityService {
  _FakeConnectivity(this.online);
  final bool online;

  @override
  Future<bool> get hasNetwork async => online;
}

/// Une réponse du serveur comme celle de /projects/{id}/dashboard.
Map<String, dynamic> _board() => {
  'generated_at': '2026-12-22T08:00:00Z',
  'project': {
    'name': 'Projet VIH',
    'code': 'VIH',
    'order_period_months': 3,
    'delivery_lead_time_months': 1,
    'safety_stock_months': 0.5,
  },
  'stats': {
    'validated': 1,
    'total': 2,
    'pending': 1,
    'sync_ok': 1,
    'sync_problems': 0,
    'accounts_active': 2,
    'accounts_to_activate': 1,
  },
  'facilities': [
    {
      'name': 'CSI Dogba',
      'code': 'CSI-1',
      'care_levels': 'Niveau 1',
      'validation_status': 'validated',
      'validation_label': 'Validée',
      'sync_status': 'ok',
      'sync_label': 'À jour',
      'last_contact_days': 0,
    },
    {
      'name': 'CSI Mora',
      'code': 'CSI-2',
      'care_levels': null,
      'validation_status': 'pending',
      'validation_label': 'En attente',
      'sync_status': 'none',
      'sync_label': 'En attente',
    },
  ],
  'todo': [
    {
      'tone': 'info',
      'action': 'none',
      'title': '1 FOSA attend la validation de la Coordination',
      'detail': 'CSI Mora',
    },
  ],
  'standard_list': {'status': 'published', 'version': 2, 'products': 14},
};

void main() {
  testWidgets('le tableau de bord montre les vrais chiffres du projet', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        home: ProjectDashboardPage(
          load: () async => _board(),
          connectivity: _FakeConnectivity(true),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Projet VIH'), findsOneWidget);
    expect(find.text('1 / 2'), findsOneWidget);
    expect(find.text('1 en attente de la Coordination'), findsOneWidget);
    expect(find.text('14'), findsOneWidget);
    expect(
      find.text('1 FOSA attend la validation de la Coordination'),
      findsOneWidget,
    );
    await tester.scrollUntilVisible(
      find.text('CSI-2'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('En attente'), findsOneWidget);
  });

  testWidgets('hors ligne, il le dit et garde les dernières données', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        home: ProjectDashboardPage(
          load: () async => _board(),
          connectivity: _FakeConnectivity(false),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.textContaining('Hors ligne, données au'), findsOneWidget);
  });

  testWidgets('sans aucune donnée gardée, il explique quoi faire', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        home: ProjectDashboardPage(
          load: () async => <String, dynamic>{},
          connectivity: _FakeConnectivity(false),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(
      find.textContaining('Connectez-vous à internet une première fois'),
      findsOneWidget,
    );
    expect(find.text('Réessayer'), findsOneWidget);
  });

  testWidgets('le bouton de menu ouvre le menu avec la déconnexion', (
    tester,
  ) async {
    FlutterSecureStorage.setMockInitialValues({});
    tester.view.physicalSize = const Size(390 * 3, 844 * 3);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      MaterialApp.router(
        routerConfig: GoRouter(
          routes: [
            GoRoute(
              path: '/',
              builder: (_, _) => ProjectDashboardPage(
                load: () async => _board(),
                connectivity: _FakeConnectivity(true),
              ),
            ),
          ],
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Déconnexion'), findsNothing);
    await tester.tap(find.byTooltip('Menu principal'));
    await tester.pumpAndSettle();
    expect(find.text('Déconnexion'), findsOneWidget);
    expect(tester.takeException(), isNull);

    // Sur tablette, le menu est déjà affiché : pas de bouton.
    tester.view.physicalSize = const Size(1000 * 3, 800 * 3);
    await tester.pumpAndSettle();
    expect(find.byTooltip('Menu principal'), findsNothing);
  });
}
