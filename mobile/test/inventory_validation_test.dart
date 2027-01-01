import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/access/application_access.dart';
import 'package:sagastock_mobile/src/features/inventories/data/inventory_service.dart';
import 'package:sagastock_mobile/src/features/inventories/presentation/inventories_page.dart';

/// Un faux service : un inventaire soumis, et on note la décision envoyée.
class _FakeInventoryService extends InventoryService {
  _FakeInventoryService({this.status = 'submitted'});
  final String status;
  final decisions = <Map<String, dynamic>>[];

  @override
  Future<List<Map<String, dynamic>>> organizations() async => [
    {'id': 'o1', 'name': 'ONG Essai'},
  ];

  @override
  Future<List<Map<String, dynamic>>> inventories(String id) async => [
    {
      'id': 'i1',
      'reference': 'INV-1',
      'status': status,
      'period_date': '2026-12-22',
      'site': {'name': 'Pharmacie Essai'},
      'lines': [
        {
          'id': 'l1',
          'theoretical_quantity': '10.0000',
          'physical_quantity': '8.0000',
          'justification': 'Deux boîtes abîmées',
          'product': {'name': 'Paracétamol'},
          'batch': {'batch_number': 'LOT-1'},
        },
      ],
    },
  ];

  @override
  Future<List<Map<String, dynamic>>> sites(String id) async => const [];

  @override
  Future<int> pendingCount() async => 0;

  @override
  Stream<int> waiting() => const Stream.empty();

  @override
  Future<bool> decide(
    String id,
    String inventory, {
    required bool approve,
    String? reason,
  }) async {
    decisions.add({'approve': approve, 'reason': reason});
    return true;
  }
}

/// Connecte un faux compte avec ce rôle et ces droits.
void _signIn(String role, List<String> permissions) =>
    FlutterSecureStorage.setMockInitialValues({
      'auth_token': 'essai',
      'cached_user': jsonEncode({
        'id': 'u1',
        'role': role,
        'organization': {'id': 'o1', 'name': 'ONG Essai'},
        'permissions': permissions,
      }),
    });

/// Décision du porteur (22/12/2026) : l'Admin Projet valide ou refuse les
/// inventaires soumis par ses FOSA, sans pouvoir en créer.
void main() {
  testWidgets('Admin Projet : voit l’écart, valide après confirmation', (
    tester,
  ) async {
    _signIn('project_admin', [
      'inventories.view',
      'inventories.manage',
      'inventories.validate',
    ]);
    final service = _FakeInventoryService();
    await tester.pumpWidget(
      MaterialApp(home: InventoriesPage(service: service)),
    );
    await tester.pumpAndSettle();

    expect(
      find.textContaining('attendu 10, compté 8 (écart -2)'),
      findsOneWidget,
    );
    expect(find.byType(FloatingActionButton), findsNothing);
    await tester.tap(find.text('Valider'));
    await tester.pumpAndSettle();
    expect(find.text('Valider l’inventaire ?'), findsOneWidget);
    await tester.tap(find.text('Valider').last);
    await tester.pumpAndSettle();
    expect(service.decisions.single['approve'], isTrue);
  });

  testWidgets('Coordination : valide, sans pouvoir créer ni compter', (
    tester,
  ) async {
    const rights = [
      'inventories.view',
      'inventories.manage',
      'inventories.validate',
    ];
    final account = {'role': 'coordination_admin', 'permissions': rights};
    expect(ApplicationAccess.moduleAvailable(account, '/inventories'), isTrue);
    expect(
      ApplicationAccess.navigation(account).map((item) => item.key),
      contains('inventories'),
    );
    _signIn('coordination_admin', rights);
    final service = _FakeInventoryService();
    await tester.pumpWidget(
      MaterialApp(home: InventoriesPage(service: service)),
    );
    await tester.pumpAndSettle();
    expect(find.byType(FloatingActionButton), findsNothing);
    await tester.tap(find.text('Valider'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Valider').last);
    await tester.pumpAndSettle();
    expect(service.decisions.single['approve'], isTrue);
  });

  testWidgets('Admin Projet : refuser demande un motif', (tester) async {
    _signIn('project_admin', ['inventories.view', 'inventories.validate']);
    final service = _FakeInventoryService();
    await tester.pumpWidget(
      MaterialApp(home: InventoriesPage(service: service)),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.text('Refuser'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Refuser').last);
    await tester.pumpAndSettle();
    expect(
      find.text('Expliquez avec des mots (5 lettres au moins).'),
      findsOneWidget,
    );
    expect(service.decisions, isEmpty);
    await tester.enterText(find.byType(TextFormField), 'Recompter le lot 1');
    await tester.tap(find.text('Refuser').last);
    await tester.pumpAndSettle();
    expect(service.decisions.single, {
      'approve': false,
      'reason': 'Recompter le lot 1',
    });
  });

  testWidgets('Comptage : la phrase nomme le lot à corriger', (tester) async {
    tester.view.physicalSize = const Size(1200, 3000);
    addTearDown(tester.view.reset);
    _signIn('site_admin', ['inventories.view', 'inventories.manage']);
    await tester.pumpWidget(
      MaterialApp(
        home: InventoriesPage(
          service: _FakeInventoryService(status: 'counting'),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Continuer l’inventaire'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Suivant'));
    await tester.pumpAndSettle();

    // Un faux nombre : la case est rouge et la phrase dit quel lot.
    await tester.enterText(find.byType(TextFormField), '1e2');
    await tester.pump();
    expect(find.textContaining('Écrivez un nombre'), findsOne);
    await tester.tap(find.text('Suivant'));
    await tester.pump();
    expect(find.textContaining('Lot LOT-1, quantité comptée.'), findsOne);

    // Un écart expliqué par des points : la phrase dit encore quel lot.
    await tester.enterText(find.byType(TextFormField), '7');
    await tester.enterText(find.byType(TextField).last, '.....');
    await tester.tap(find.text('Suivant'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Lot LOT-1, écart.'), findsOne);
  });

  testWidgets('Admin Site : pas de bouton Valider', (tester) async {
    _signIn('site_admin', ['inventories.view', 'inventories.manage']);
    await tester.pumpWidget(
      MaterialApp(home: InventoriesPage(service: _FakeInventoryService())),
    );
    await tester.pumpAndSettle();
    expect(find.text('Valider'), findsNothing);
    expect(find.text('Refuser'), findsNothing);
  });
}
