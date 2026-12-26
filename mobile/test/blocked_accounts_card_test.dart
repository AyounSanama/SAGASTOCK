// Vérifie la carte des comptes bloqués, dans les Paramètres de la Coordination :
// lire, débloquer après confirmation, attendre le réseau, et lecture seule.
import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:sagastock_mobile/src/core/localization/app_locale.dart';
import 'package:sagastock_mobile/src/features/auth/presentation/settings_page.dart';
import 'package:sagastock_mobile/src/features/coordination/data/coordination_service.dart';
import 'package:sagastock_mobile/src/features/coordination/presentation/blocked_accounts_card.dart';

/// Un faux service : il retient les comptes débloqués.
class _Service extends CoordinationService {
  _Service({this.online = true, this.canAct = true, this.refusal});

  bool online;
  final changes = StreamController<int>.broadcast();
  final bool canAct;
  final String? refusal;
  final unlocked = <String>[];

  @override
  Stream<int> waiting() => changes.stream;

  @override
  Future<Map<String, dynamic>> overview() async => {
    'blocked': [
      if (!online || !unlocked.contains('7'))
        {
          'id': '7',
          'name': 'Agent Essai',
          'username': 'agent',
          'role': 'Agent FOSA',
          'locked_since': '2026-12-26T08:15:00Z',
          'can_act': canAct,
          if (unlocked.contains('7')) '_sync_status': 'pending',
        },
    ],
  };

  @override
  Future<bool> unlockAccount(String userId) async {
    if (refusal != null) throw CoordinationActionException(refusal!);
    unlocked.add(userId);
    return online;
  }
}

Future<void> _pump(WidgetTester tester, CoordinationService service) async {
  await tester.pumpWidget(
    MaterialApp(
      home: Scaffold(
        body: SingleChildScrollView(
          child: BlockedAccountsCard(service: service),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

/// Éteint l'interrupteur, puis répond à la question.
Future<void> _turnOff(WidgetTester tester, String answer) async {
  await tester.tap(find.byType(Switch));
  await tester.pumpAndSettle();
  await tester.tap(find.text(answer));
  await tester.pumpAndSettle();
}

void main() {
  tearDown(() => AppLocale.apply('fr'));

  testWidgets('éteindre l’interrupteur débloque, après confirmation', (
    tester,
  ) async {
    final service = _Service();
    await _pump(tester, service);
    expect(find.text('Agent Essai'), findsOneWidget);
    expect(find.textContaining('Bloqué depuis le 26/12/2026'), findsOneWidget);
    expect(tester.widget<Switch>(find.byType(Switch)).value, isTrue);

    await _turnOff(tester, 'Annuler');
    expect(service.unlocked, isEmpty);
    await _turnOff(tester, 'Débloquer');
    expect(service.unlocked, ['7']);
    expect(find.text('Aucun compte bloqué'), findsOneWidget);
    expect(
      find.text('Compte débloqué. La personne peut se reconnecter.'),
      findsOneWidget,
    );
  });

  testWidgets('sans Internet, le déblocage attend le réseau', (tester) async {
    final service = _Service(online: false);
    await _pump(tester, service);
    service.changes.add(1);
    await _turnOff(tester, 'Débloquer');
    expect(find.textContaining('En attente d’envoi'), findsOneWidget);
    final toggle = tester.widget<Switch>(find.byType(Switch));
    expect(toggle.value, isFalse);
    expect(toggle.onChanged, isNull);

    // Le réseau revient et l'envoi part : la carte se met à jour toute seule.
    service.online = true;
    service.changes.add(0);
    await tester.pumpAndSettle();
    expect(find.text('Aucun compte bloqué'), findsOneWidget);
  });

  testWidgets('un refus du serveur est montré', (tester) async {
    await _pump(tester, _Service(refusal: 'Refus du serveur.'));
    await _turnOff(tester, 'Débloquer');
    expect(find.text('Refus du serveur.'), findsOneWidget);
    expect(tester.widget<Switch>(find.byType(Switch)).value, isTrue);
  });

  testWidgets('la lecture seule voit la liste, sans interrupteur', (
    tester,
  ) async {
    await _pump(tester, _Service(canAct: false));
    expect(find.text('Agent Essai'), findsOneWidget);
    expect(find.byType(Switch), findsNothing);
  });

  testWidgets('la carte est en anglais aussi', (tester) async {
    AppLocale.apply('en');
    await _pump(tester, _Service());
    expect(find.text('Locked accounts'), findsOneWidget);
    expect(find.textContaining('Locked since'), findsOneWidget);
  });

  testWidgets('dans les Paramètres, seule la Coordination voit la carte', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(1080, 4800);
    tester.view.devicePixelRatio = 2;
    addTearDown(tester.view.reset);
    for (final (role, seen) in [
      ('coordination_admin', findsOneWidget),
      ('site_user', findsNothing),
    ]) {
      FlutterSecureStorage.setMockInitialValues({
        'cached_user': '{"id":1,"role":"$role","read_only":true}',
      });
      await tester.pumpWidget(
        MaterialApp(
          key: ValueKey(role),
          home: SettingsPage(coordination: _Service()),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.byType(BlockedAccountsCard), seen, reason: role);
    }
  });
}
