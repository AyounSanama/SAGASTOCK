// Vérifie « Ma Coordination ».
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/connectivity/connectivity_service.dart';
import 'package:sagastock_mobile/src/features/coordination/data/coordination_service.dart';
import 'package:sagastock_mobile/src/features/coordination/presentation/coordination_dashboard_page.dart';
import 'package:sagastock_mobile/src/features/coordination/presentation/coordination_page.dart';

class _FakeConnectivity implements ConnectivityService {
  _FakeConnectivity(this.online);
  final bool online;
  @override
  Future<bool> get hasNetwork async => online;
  @override
  Stream<bool> get networkChanges => const Stream.empty();
}

class _FakeService implements CoordinationService {
  _FakeService({this.canAct = true, this.failWith, this.queueOffline = false});
  final bool canAct;
  final String? failWith;

  /// Vrai : la décision est gardée sur le téléphone (pas d'Internet).
  final bool queueOffline;
  final validated = <String>[];
  final unlocked = <String>[];
  String pendingStatus = 'pending';

  @override
  Future<Map<String, dynamic>> overview() async => {
    'mission': {
      'id': 'm1',
      'name': 'Coordination Yaoundé',
      'country': 'Cameroun',
    },
    'can_act': canAct,
    'stats': {'projects': 1, 'pending': pendingStatus == 'pending' ? 1 : 0},
    'projects': [
      {
        'id': 'p1',
        'code': 'GFFO5',
        'name': 'Appui aux soins de santé primaire',
        'type': 'donor_project',
        'type_label': 'Projet bailleur',
        'status': 'active',
        'status_label': 'Actif',
        'donor_name': 'Bailleur A',
        'admin_name': 'M. Atangana',
        'validated_facilities_count': 6,
        'pending_facilities_count': 1,
      },
    ],
    'facilities': [
      {
        'id': 'f1',
        'code': 'FOSA-015',
        'name': 'CSI d’Ekoumdoum',
        'validation_status': pendingStatus,
        'category': 'Centre de santé intégré (CSI)',
        'care_level': 'Soins de santé primaire',
        'declared_by': 'M. Atangana',
        'created_at': '2026-09-28T10:00:00Z',
        'standard_list_count': 186,
        'projects': [
          {'id': 'p1', 'code': 'GFFO5'},
        ],
        'accounts': [],
        'target_populations': ['Adultes'],
        'pathologies': ['Paludisme simple'],
      },
    ],
    'accounts': [
      {
        'id': 'u1',
        'name': 'M. Atangana Joseph',
        'username': 'j.atangana',
        'is_active': true,
        'is_locked': true,
        'role': 'Admin Projet, GFFO5',
        'status': 'Bloqué',
      },
    ],
  };

  @override
  Stream<int> waiting() => const Stream.empty();

  @override
  Future<Map<String, dynamic>> dashboard() async => {
    'mission': {
      'id': 'm1',
      'name': 'Coordination Yaoundé',
      'country': 'Cameroun',
    },
    'generated_at': '2026-10-05T10:45:00Z',
    'stats': {
      'validated': 14,
      'total': 17,
      'pending': 3,
      'sync_failed': 1,
      'sync_late': 1,
    },
    'todo': [
      {
        'tone': 'info',
        'action': 'validate',
        'title': '3 FOSA attendent votre validation',
        'detail': 'Projets GFFO5 et FH4',
      },
      {
        'tone': 'danger',
        'action': 'facility',
        'title': 'CSI d’Ekounou ne s’est pas synchronisée depuis 6 jours',
        'detail': 'Projet GFFO5',
      },
    ],
    'facilities': [
      {
        'name': 'CSI de Nkolndongo',
        'category': 'CSI',
        'last_contact_days': 0,
        'sync_status': 'ok',
        'sync_label': 'À jour',
      },
      {
        'name': 'CSI d’Ekounou',
        'category': 'CSI',
        'last_contact_days': 6,
        'sync_status': 'late',
        'sync_label': 'À surveiller',
      },
      {
        'name': 'CMA de Mvog-Ada',
        'category': 'CMA',
        'last_contact_days': 1,
        'sync_status': 'failed',
        'sync_label': 'Échec de synchro',
      },
    ],
  };

  @override
  Future<bool> validateFacility(String id) async {
    if (failWith != null) throw CoordinationActionException(failWith!);
    validated.add(id);
    pendingStatus = 'validated';
    return !queueOffline;
  }

  @override
  Future<bool> refuseFacility(String id, String reason) async => true;
  @override
  Future<bool> suspendFacility(String id, String reason) async => true;
  @override
  Future<bool> reactivateFacility(String id) async => true;
  @override
  Future<bool> unlockAccount(String userId) async {
    unlocked.add(userId);
    return true;
  }

  @override
  Future<bool> setAccountActive(String userId, {required bool active}) async =>
      true;
}

Future<void> _pump(
  WidgetTester tester,
  CoordinationService service, {
  bool online = true,
}) async {
  tester.view.physicalSize = const Size(390 * 3, 844 * 3);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    MaterialApp(
      home: CoordinationPage(
        organizationId: 'o1',
        service: service,
        connectivity: _FakeConnectivity(online),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('onglets et projets de la coordination (maquette 05)', (
    tester,
  ) async {
    await _pump(tester, _FakeService());
    expect(find.text('Coordination Yaoundé'), findsOneWidget);
    expect(find.text('Admin Coordination'), findsOneWidget);
    // Le pays n'est pas répété : il se lit déjà dans la coordination.
    expect(find.textContaining('Cameroun'), findsNothing);
    for (final tab in ['Projets', 'À valider', 'FOSA', 'Comptes']) {
      expect(find.text(tab), findsOneWidget);
    }
    expect(find.text('GFFO5'), findsOneWidget);
    expect(find.text('Admin Projet : M. Atangana'), findsOneWidget);
    expect(find.text('FOSA validées / en attente : 6 / 1'), findsOneWidget);
    expect(find.byTooltip('Créer un projet / programme'), findsOneWidget);
  });

  testWidgets('débloquer un compte avec les trois points', (tester) async {
    final service = _FakeService();
    await _pump(tester, service);
    await tester.ensureVisible(find.text('Comptes'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Comptes'));
    await tester.pumpAndSettle();
    expect(find.text('Bloqué'), findsOneWidget);
    await tester.tap(find.byIcon(Icons.more_vert_rounded));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Débloquer'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Débloquer'));
    await tester.pumpAndSettle();
    expect(service.unlocked, ['u1']);
  });

  testWidgets('valider une FOSA en attente (maquette 06)', (tester) async {
    final service = _FakeService();
    await _pump(tester, service);
    await tester.tap(find.text('À valider'));
    await tester.pumpAndSettle();
    expect(find.text('Liste Standard générée : 186 produits'), findsOneWidget);
    await tester.tap(find.text('Valider'));
    await tester.pumpAndSettle();
    expect(service.validated, ['f1']);
    expect(find.text('Aucune FOSA n’attend votre validation.'), findsOneWidget);
  });

  testWidgets(
    'refus du serveur : message affiché, liste hors ligne consultable',
    (tester) async {
      await _pump(
        tester,
        _FakeService(failWith: CoordinationService.offlineMessage),
        online: false,
      );
      expect(
        find.text('Hors ligne : données de la dernière synchronisation.'),
        findsOneWidget,
      );
      await tester.tap(find.text('À valider'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Valider'));
      await tester.pump();
      expect(find.text(CoordinationService.offlineMessage), findsWidgets);
    },
  );

  testWidgets('hors ligne : la validation est gardée et le message le dit', (
    tester,
  ) async {
    final service = _FakeService(queueOffline: true);
    await _pump(tester, service, online: false);
    await tester.tap(find.text('À valider'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Valider'));
    await tester.pump();
    expect(service.validated, ['f1']);
    expect(find.text(CoordinationService.queuedMessage), findsOneWidget);
  });

  testWidgets('lecture seule : tout visible, aucune action', (tester) async {
    await _pump(tester, _FakeService(canAct: false));
    expect(find.byTooltip('Créer un projet / programme'), findsNothing);
    await tester.tap(find.text('À valider'));
    await tester.pumpAndSettle();
    expect(find.text('CSI d’Ekoumdoum'), findsOneWidget);
    expect(find.text('Valider'), findsNothing);
    expect(find.text('Refuser'), findsNothing);
  });

  testWidgets(
    'tableau de bord : chiffres réels FOSA et synchro (maquette 08)',
    (tester) async {
      tester.view.physicalSize = const Size(390 * 3, 844 * 3);
      tester.view.devicePixelRatio = 3;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(
        MaterialApp(
          home: CoordinationDashboardPage(
            service: _FakeService(),
            connectivity: _FakeConnectivity(true),
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text('14 / 17'), findsOneWidget);
      // Sans le droit de voir les rapports : aucun chiffre du stock (lot A5).
      expect(find.text('Produits en rupture'), findsNothing);
      expect(find.text('3 FOSA attendent votre validation'), findsOneWidget);
      await tester.scrollUntilVisible(
        find.text('Échec de synchro'),
        200,
        scrollable: find.byType(Scrollable).first,
      );
      expect(find.text('Échec de synchro'), findsOneWidget);
    },
  );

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
              builder: (_, _) => CoordinationDashboardPage(
                service: _FakeService(),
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
