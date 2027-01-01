import 'package:sagastock_mobile/src/features/users/presentation/scoped_users_page.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/features/auth/presentation/change_password_page.dart';
import 'package:sagastock_mobile/src/features/organizations/data/organization_service.dart';
import 'package:sagastock_mobile/src/features/organizations/presentation/project_medical_configuration.dart';
import 'package:sagastock_mobile/src/features/users/data/user_service.dart';
import 'package:sagastock_mobile/src/features/users/presentation/coordination_account_sheet.dart';

/// Faux service des comptes : rend seulement les rôles donnés.
class _FakeUsers implements UserService {
  _FakeUsers(this.roles);
  final List<Map<String, dynamic>> roles;

  @override
  Future<List<Map<String, dynamic>>> assignableRoles() async => roles;

  /// Vrai : le serveur ne répond pas.
  bool unreachable = false;

  /// Ce que l'écran a envoyé.
  Map<String, dynamic>? sent;

  @override
  Future<HandedAccount> createWithHandedPassword(
    Map<String, dynamic> data, {
    Map<String, dynamic>? preview,
  }) async {
    sent = data;
    return const HandedAccount(password: 'Essai#2026', synced: false);
  }

  @override
  Future<Map<String, dynamic>> create(Map<String, dynamic> data) async {
    sent = data;
    if (unreachable) {
      throw DioException(requestOptions: RequestOptions(path: '/users'));
    }
    return {
      'message':
          'Compte créé avec succès. Ses identifiants sont partis par e-mail à awa.essai@pharmacare.test.',
    };
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

/// Faux service des organisations : un seul projet.
class _FakeOrganizations implements OrganizationService {
  @override
  Future<List<Map<String, dynamic>>> projects({
    required String organizationId,
    String? missionId,
    String search = '',
    String status = '',
    bool archived = false,
  }) async => [
    {'id': 'p1', 'name': 'Projet A', 'code': 'PA'},
  ];

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

/// Un écran avec un bouton qui ouvre la fenêtre « Créer un compte ».
/// Avec [forProject], comme le bouton « Créer un Admin Projet » d'un projet.
Widget _host(UserService users, {Map<String, dynamic>? forProject}) =>
    MaterialApp(
      home: Scaffold(
        body: Builder(
          builder: (context) => Center(
            child: ElevatedButton(
              onPressed: () => openCoordinationAccountSheet(
                context,
                organizationId: 'o1',
                missionId: 'm1',
                forProject: forProject,
                users: users,
                organizations: _FakeOrganizations(),
              ),
              child: const Text('Ouvrir'),
            ),
          ),
        ),
      ),
    );

void main() {
  group('Admin Coordination : fenêtre « Créer un compte »', () {
    // « none » : pas d'internet ; « wifi » : internet.
    var network = 'none';
    setUp(() {
      network = 'none';
      TestWidgetsFlutterBinding.ensureInitialized().defaultBinaryMessenger
          .setMockMethodCallHandler(
            const MethodChannel('dev.fluttercommunity.plus/connectivity'),
            (call) async => [network],
          );
    });

    testWidgets('avec internet, le mot de passe part par e-mail', (
      tester,
    ) async {
      network = 'wifi';
      tester.view.physicalSize = const Size(400, 1800);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final users = _FakeUsers(const [
        {'id': 1, 'code': 'project_admin', 'name': 'Admin Projet'},
      ]);
      await tester.pumpWidget(
        _host(users, forProject: {'id': 'p9', 'name': 'Neuf', 'code': 'PN'}),
      );
      await tester.tap(find.text('Ouvrir'));
      await tester.pumpAndSettle();
      expect(find.text('Mot de passe généré automatiquement'), findsOne);
      Future<void> write(int index, String value) =>
          tester.enterText(find.byType(TextFormField).at(index), value);
      // Prénom, nom, e-mail, (téléphone, adresse), identifiant.
      await write(0, 'Awa');
      await write(1, 'Essai');
      await write(2, 'awa.essai@pharmacare.test');
      await write(5, 'awa.essai');
      await tester.tap(find.text('Créer le compte'));
      await tester.pumpAndSettle();
      // Aucun mot de passe à écrire, aucun mot de passe envoyé.
      expect(users.sent?.keys.where((key) => key.contains('pass')), [
        'must_change_password',
      ]);
      expect(users.sent?['scope_id'], 'p9');
      expect(find.text('Mot de passe à remettre'), findsNothing);
      expect(
        find.textContaining('partis par e-mail à awa.essai@pharmacare.test'),
        findsOne,
      );
    });

    testWidgets('si le serveur ne répond pas, le mot de passe est montré ici', (
      tester,
    ) async {
      network = 'wifi';
      tester.view.physicalSize = const Size(400, 1800);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final users = _FakeUsers(const [
        {'id': 1, 'code': 'project_admin', 'name': 'Admin Projet'},
      ])..unreachable = true;
      await tester.pumpWidget(
        _host(users, forProject: {'id': 'p9', 'name': 'Neuf', 'code': 'PN'}),
      );
      await tester.tap(find.text('Ouvrir'));
      await tester.pumpAndSettle();
      for (final (index, value) in [
        (0, 'Awa'),
        (1, 'Essai'),
        (2, 'awa.essai@pharmacare.test'),
        (5, 'awa.essai'),
      ]) {
        await tester.enterText(find.byType(TextFormField).at(index), value);
      }
      await tester.tap(find.text('Créer le compte'));
      await tester.pumpAndSettle();
      expect(find.textContaining('Essai#2026'), findsOne);
    });

    testWidgets('depuis un projet, le rôle et le projet sont déjà choisis', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(400, 1600);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final users = _FakeUsers(const [
        {'id': 1, 'code': 'project_admin', 'name': 'Admin Projet'},
        {'id': 2, 'code': 'coordination_admin', 'name': 'Coordination'},
      ]);
      await tester.pumpWidget(
        _host(
          users,
          forProject: {'id': 'p9', 'name': 'Projet Neuf', 'code': 'PN'},
        ),
      );
      await tester.tap(find.text('Ouvrir'));
      await tester.pumpAndSettle();
      expect(find.text('Créer un Admin Projet'), findsOne);
      expect(find.text('Projet Neuf (PN)'), findsOne);
      expect(find.text('Admin Coordination (lecture seule)'), findsNothing);

      Future<void> write(String label, String value) =>
          tester.enterText(find.widgetWithText(TextFormField, label), value);
      await write('Prénom *', 'Awa');
      await write('Nom *', 'Essai');
      await write('Adresse e-mail *', 'awa.essai@pharmacare.test');
      await write('Identifiant *', 'awa.essai');
      await tester.tap(find.text('Créer le compte'));
      await tester.pumpAndSettle();
      expect(users.sent?['scope_type'], 'project');
      expect(users.sent?['scope_id'], 'p9');
      expect(users.sent?['role_id'], 1);
      // Sans internet, le mot de passe est montré une seule fois.
      expect(find.textContaining('Essai#2026'), findsOne);
    });

    testWidgets('sans rôles, un message s’affiche au lieu de rien', (
      tester,
    ) async {
      await tester.pumpWidget(_host(_FakeUsers(const [])));
      await tester.tap(find.text('Ouvrir'));
      await tester.pumpAndSettle();
      expect(find.textContaining('Les rôles ne sont pas encore'), findsOne);
      expect(find.text('Créer un compte'), findsNothing);
    });

    testWidgets('Annuler et Créer sont visibles, et Annuler demande avant '
        'de perdre la saisie', (tester) async {
      // Petit écran de téléphone.
      tester.view.physicalSize = const Size(360, 640);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(
        _host(
          _FakeUsers(const [
            {'id': 1, 'code': 'project_admin', 'name': 'Admin Projet'},
            {'id': 2, 'code': 'coordination_admin', 'name': 'Coordination'},
          ]),
        ),
      );
      await tester.tap(find.text('Ouvrir'));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      expect(find.text('Annuler'), findsOne);
      expect(find.text('Créer le compte'), findsOne);

      // Fenêtre vide : Annuler ferme tout de suite.
      await tester.tap(find.text('Annuler'));
      await tester.pumpAndSettle();
      expect(find.text('Créer le compte'), findsNothing);

      // Avec une saisie : Annuler demande confirmation.
      await tester.tap(find.text('Ouvrir'));
      await tester.pumpAndSettle();
      await tester.enterText(find.byType(TextFormField).first, 'Awa');
      await tester.tap(find.text('Annuler'));
      await tester.pumpAndSettle();
      expect(find.text('Abandonner les modifications ?'), findsOne);
      await tester.tap(find.text('Continuer la saisie'));
      await tester.pumpAndSettle();
      expect(find.text('Créer le compte'), findsOne);

      // Formulaire incomplet : « Créer » montre les erreurs, sans planter.
      await tester.tap(find.text('Créer le compte'));
      await tester.pumpAndSettle();
      expect(find.text('Champ obligatoire'), findsWidgets);
      expect(tester.takeException(), isNull);
    });
  });

  group('Changer le mot de passe : messages', () {
    test('sans réseau, on ne dit pas que le mot de passe est faux', () {
      final message = changePasswordErrorMessage(
        DioException(
          requestOptions: RequestOptions(path: '/auth/password'),
          type: DioExceptionType.connectionError,
        ),
      );
      expect(message, isNot(contains('incorrect')));
      expect(message, contains('internet'));
    });

    test('le serveur refuse : on montre sa phrase', () {
      final options = RequestOptions(path: '/auth/password');
      final message = changePasswordErrorMessage(
        DioException(
          requestOptions: options,
          response: Response(
            requestOptions: options,
            statusCode: 422,
            data: {
              'errors': {
                'current_password': ['Le mot de passe actuel est incorrect.'],
              },
            },
          ),
        ),
      );
      expect(message, 'Le mot de passe actuel est incorrect.');
    });
  });

  test('configuration médicale : le résumé ne dépend pas de l’ordre', () {
    final first = {
      'a': MedicalLevelChoice()
        ..setPopulation('p2', true)
        ..setPopulation('p1', true),
    };
    final second = {
      'a': MedicalLevelChoice()
        ..setPopulation('p1', true)
        ..setPopulation('p2', true),
    };
    expect(medicalLevelsDraft(first), medicalLevelsDraft(second));
    second['a']!.setPathology('x', 'p1', true);
    expect(medicalLevelsDraft(first), isNot(medicalLevelsDraft(second)));
  });

  // Défaut vu au téléphone le 22/12/2026 : « Responsable FOSA » sans prénom.
  test('un nom complet seul est coupé en prénom et nom', () {
    expect(splitPersonName({'name': 'Responsable FOSA'}), (
      'Responsable',
      'FOSA',
    ));
    expect(splitPersonName({'name': 'Awa Marie Essai'}), (
      'Awa',
      'Marie Essai',
    ));
    expect(splitPersonName({'name': 'Agent'}), ('', 'Agent'));
    expect(
      splitPersonName({
        'first_name': 'Awa',
        'last_name': 'Essai',
        'name': 'X Y',
      }),
      ('Awa', 'Essai'),
    );
  });
}
