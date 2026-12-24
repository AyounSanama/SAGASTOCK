import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/features/structures/data/structure_service.dart';
import 'package:sagastock_mobile/src/features/structures/presentation/facilities_page.dart';

/// Faux service : la fiche est déjà donnée, rien n'est demandé au serveur.
class _NoService implements StructureService {
  @override
  Stream<int> pendingCount() => const Stream.empty();

  @override
  dynamic noSuchMethod(Invocation invocation) =>
      throw StateError('pas de réseau dans cet essai');
}

/// Lot V2 : sans le droit de gérer les FOSA, la fiche se lit mais ne se change pas.
void main() {
  /// Ouvre la fiche d'une FOSA, avec ou sans le droit.
  Future<void> open(WidgetTester tester, {required bool canManage}) async {
    await tester.binding.setSurfaceSize(const Size(420, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      MaterialApp(
        home: FacilityDetailsPage(
          organizationId: 'o1',
          canManage: canManage,
          service: _NoService(),
          facility: const {
            'id': 'f1',
            'name': 'CSI Essai',
            'code': 'CSI',
            'pharmacies': [
              {'id': 'p1', 'name': 'Pharmacie A', 'code': 'PA'},
            ],
          },
        ),
      ),
    );
    await tester.pump();
  }

  testWidgets('avec le droit, « Ajouter » et « Actions » sont là', (t) async {
    await open(t, canManage: true);
    expect(find.byTooltip('Ajouter'), findsNWidgets(3));
    expect(find.byTooltip('Actions'), findsOneWidget);
  });

  testWidgets('sans le droit, on lit seulement', (t) async {
    await open(t, canManage: false);
    expect(find.text('Pharmacie A'), findsOneWidget);
    expect(find.byTooltip('Ajouter'), findsNothing);
    expect(find.byTooltip('Actions'), findsNothing);
  });
}
