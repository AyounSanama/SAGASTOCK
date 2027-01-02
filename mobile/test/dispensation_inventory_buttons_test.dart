import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:image_picker/image_picker.dart';
import 'package:sagastock_mobile/src/core/files/photo_vault.dart';
import 'package:sagastock_mobile/src/core/widgets/app_select_field.dart';
import 'package:sagastock_mobile/src/features/dispensations/data/clinical_supply_service.dart';
import 'package:sagastock_mobile/src/features/dispensations/presentation/clinical_supply_page.dart';
import 'package:sagastock_mobile/src/features/inventories/data/inventory_service.dart';
import 'package:sagastock_mobile/src/features/inventories/presentation/inventories_page.dart';

/// Un faux service : le premier patient est refusé (code déjà pris), le second passe.
class _FakeClinicalService extends ClinicalSupplyService {
  /// Ce qui a été envoyé pour créer un patient.
  final sent = <Map<String, dynamic>>[];

  @override
  Future<Map<String, List<Map<String, dynamic>>>> options(String id) async => {
    'sites': [
      {'id': 's1', 'name': 'FOSA A'},
    ],
    'patients': [
      for (final p in sent.skip(1))
        {
          ...p,
          'id': 'p-${p['code']}',
          'client_reference': p['client_reference'],
        },
    ],
    'products': [],
  };

  @override
  Future<bool> createPatient(String id, Map<String, dynamic> data) async {
    data['id'] ??= 'tmp';
    data['client_reference'] ??= 'ref-${sent.length}';
    sent.add(Map<String, dynamic>.from(data));
    if (sent.length == 1) {
      final request = RequestOptions(path: '/organizations/$id/patients');
      throw DioException(
        requestOptions: request,
        response: Response(
          requestOptions: request,
          statusCode: 422,
          data: {
            'message': 'Erreur',
            'errors': {
              'code': ['Ce code patient est déjà utilisé.'],
            },
          },
        ),
      );
    }
    return true;
  }
}

/// Ouvre un formulaire dans une vraie fenêtre de test.
Future<void> _pumpForm(WidgetTester tester, Widget form) async {
  await tester.pumpWidget(
    MaterialApp(
      home: Scaffold(body: SizedBox(height: 900, child: form)),
    ),
  );
}

void main() {
  test('la quantité prescrite : nombre > 0, virgule acceptée', () {
    expect(positiveQuantity('2 boîtes'), isNotNull);
    expect(positiveQuantity('deux'), isNotNull);
    expect(positiveQuantity('0'), isNotNull);
    expect(positiveQuantity(''), 'Champ obligatoire.');
    expect(positiveQuantity('1,5'), isNull);
    expect(parseQuantity('1,5'), 1.5);
    expect(parseQuantity('deux'), isNull);
  });

  testWidgets('Nouvelle ordonnance : « 2 boîtes » ne plante pas', (
    tester,
  ) async {
    await _pumpForm(
      tester,
      const PrescriptionForm(
        options: {'patients': [], 'sites': [], 'products': []},
      ),
    );
    await tester.enterText(
      find.byKey(const ValueKey('prescription-quantity')),
      '2 boîtes',
    );
    await tester.ensureVisible(find.text('Enregistrer'));
    await tester.tap(find.text('Enregistrer'));
    await tester.pump();
    expect(tester.takeException(), isNull);
    expect(find.text('Écrivez un nombre, par exemple 2 ou 1,5.'), findsOne);
  });

  testWidgets('Validation clinique : le message est dans la fenêtre', (
    tester,
  ) async {
    await _pumpForm(tester, const ClinicalValidationForm());
    await tester.ensureVisible(find.text('Enregistrer'));
    await tester.tap(find.text('Enregistrer'));
    await tester.pump();
    expect(find.byKey(const ValueKey('form-blocked-message')), findsOne);
    expect(find.text('Confirmez les trois contrôles cliniques.'), findsOne);
    expect(find.byType(SnackBar), findsNothing);
  });

  testWidgets('Comptage : « Justifiez l’écart » est dans la fenêtre', (
    tester,
  ) async {
    await _pumpForm(
      tester,
      const InventoryCountForm(line: {'id': 'l1', 'theoretical_quantity': 10}),
    );
    await tester.enterText(find.byType(TextFormField).first, '7');
    await tester.tap(find.text('Enregistrer'));
    await tester.pump();
    expect(find.text('Justifiez précisément l’écart.'), findsOne);
    expect(find.byType(SnackBar), findsNothing);
  });

  testWidgets('Comptage : « deux » est refusé sans planter', (tester) async {
    await _pumpForm(
      tester,
      const InventoryCountForm(line: {'id': 'l1', 'theoretical_quantity': 10}),
    );
    await tester.enterText(find.byType(TextFormField).first, 'deux');
    await tester.tap(find.text('Enregistrer'));
    await tester.pump();
    expect(tester.takeException(), isNull);
    expect(find.text('Écrivez un nombre, par exemple 2 ou 1,5.'), findsOne);
  });

  test('un inventaire en attente bloque un second « Démarrer »', () {
    expect(InventoryService.hasPendingAction({'id': 'i1'}), isFalse);
    expect(
      InventoryService.hasPendingAction({
        'id': 'i1',
        '_pending_action': 'start',
      }),
      isTrue,
    );
  });

  testWidgets(
    'Nouveau patient : code déjà pris → message et formulaire rouvert pré-rempli',
    (tester) async {
      tester.view.physicalSize = const Size(1200, 2400);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      // Un Admin Site : il a le droit de créer un patient.
      _signIn(['patients.manage']);
      final service = _FakeClinicalService();
      await tester.pumpWidget(
        MaterialApp(
          home: NewDispensationFlowPage(organizationId: 'o1', service: service),
        ),
      );
      await tester.pumpAndSettle();

      await tester.tap(find.text('Nouveau patient'));
      await tester.pumpAndSettle();
      await tester.enterText(
        find.widgetWithText(TextFormField, 'Nom'),
        'Mbarga',
      );
      await tester.enterText(
        find.widgetWithText(TextFormField, 'Prénom'),
        'Alice',
      );
      for (final (list, answer) in [
        ('Sexe', 'Féminin'),
        ('La date de naissance', 'L’âge en années'),
      ]) {
        await tester.tap(find.text(list).last);
        await tester.pumpAndSettle();
        await tester.tap(find.text(answer).last);
        await tester.pumpAndSettle();
      }
      await tester.enterText(find.byKey(const ValueKey('patient-age')), '30');
      await tester.ensureVisible(find.text('Enregistrer'));
      await tester.tap(find.text('Enregistrer'));
      await tester.pumpAndSettle();

      // Le serveur refuse : la fenêtre revient avec son message et la saisie.
      expect(tester.takeException(), isNull);
      expect(find.text('Ce code patient est déjà utilisé.'), findsOne);
      expect(find.widgetWithText(TextFormField, 'Mbarga'), findsOne);
      expect(find.widgetWithText(TextFormField, 'Alice'), findsOne);

      // On change le code puis on réessaie : cette fois, c'est accepté.
      await tester.enterText(
        find.widgetWithText(TextFormField, 'Code patient'),
        'PAT-NEUF',
      );
      await tester.ensureVisible(find.text('Enregistrer'));
      await tester.tap(find.text('Enregistrer'));
      await tester.pumpAndSettle();
      expect(service.sent, hasLength(2));
      expect(service.sent.last['code'], 'PAT-NEUF');
      expect(service.sent.last['last_name'], 'Mbarga');
      expect(find.text('Ce code patient est déjà utilisé.'), findsNothing);
    },
  );

  testWidgets(
    'Ordonnance refusée : la saisie revient, avec le message et la posologie',
    (tester) async {
      await _pumpForm(
        tester,
        const PrescriptionForm(
          options: {
            'patients': [
              {'id': 'p1', 'last_name': 'ABENA', 'first_name': 'Essai'},
            ],
            'sites': [
              {'id': 's1', 'name': 'Pharmacie A'},
            ],
            'products': [
              {'id': 'x1', 'code': 'PARA500', 'name': 'Paracétamol'},
            ],
          },
          initial: {
            'patient_id': 'p1',
            'site_id': 's1',
            'reference': 'ORD-1',
            'prescriber_name': 'Dr Test',
            'items': [
              {
                'product_id': 'x1',
                'quantity_prescribed': 10,
                'dosage': '',
                'frequency': '3 fois par jour',
                'duration': '5 jours',
              },
            ],
          },
          serverError: 'La posologie est obligatoire.',
        ),
      );
      // La saisie est revenue et le message du serveur est visible.
      expect(find.text('Dr Test'), findsOne);
      expect(find.text('3 fois par jour'), findsOne);
      expect(find.text('ABENA Essai'), findsOne);
      expect(find.text('La posologie est obligatoire.'), findsOne);
      // La posologie vide est refusée avant même l'envoi.
      await tester.ensureVisible(find.text('Enregistrer'));
      await tester.tap(find.text('Enregistrer'));
      await tester.pump();
      expect(find.text('Champ obligatoire.'), findsOne);
      // Le message rouge s'efface dès qu'on écrit.
      await tester.enterText(
        find.widgetWithText(TextFormField, 'Posologie'),
        '1 comprimé',
      );
      await tester.pump();
      expect(find.text('Champ obligatoire.'), findsNothing);
    },
  );

  testWidgets('Utilisateur du Site : pas de bouton « Nouveau patient »', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(1200, 2400);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    _signIn(['dispensations.manage', 'prescriptions.manage']);
    await tester.pumpWidget(
      MaterialApp(
        home: NewDispensationFlowPage(
          organizationId: 'o1',
          service: _FakeClinicalService(),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Nouveau patient'), findsNothing);
  });

  testWidgets(
    'Ordonnance : prendre ou importer, et le rappel pour la galerie',
    (tester) async {
      final picker = _FakePicker(), vault = _FakeVault();
      await _openPhotoStep(tester, picker, vault);
      expect(find.text('Prendre la photo'), findsOne);
      expect(find.text('Importer une photo'), findsOne);
      // Sans photo, on ne passe pas à la suite.
      await tester.tap(find.text('Continuer'));
      await tester.pumpAndSettle();
      expect(find.text('Photographiez ou importez l’ordonnance.'), findsOne);

      // Galerie fermée sans choisir : rien ne change.
      await _tap(tester, 'Importer une photo');
      expect(vault.kept, 0);
      expect(find.text('Importer une photo'), findsOne);

      // Photo importée : on la voit, et on rappelle d'effacer l'original.
      picker.next = _image;
      await _tap(tester, 'Importer une photo');
      expect(picker.asked, [ImageSource.gallery, ImageSource.gallery]);
      expect(find.byType(Image), findsOne);
      expect(find.textContaining('reste dans votre galerie'), findsOne);
      await tester.drag(find.byType(ListView).last, const Offset(0, -400));
      await tester.pumpAndSettle();
      expect(find.text('Importer une autre photo'), findsOne);

      // Photo prise à la place : l'ancienne est oubliée, le rappel disparaît.
      await _tap(tester, 'Reprendre la photo');
      expect(picker.asked.last, ImageSource.camera);
      expect(vault.forgotten, ['photo-1']);
      expect(find.textContaining('reste dans votre galerie'), findsNothing);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('Photo importée trop lourde ou illisible : refusée et dite', (
    tester,
  ) async {
    final picker = _FakePicker(), vault = _FakeVault();
    await _openPhotoStep(tester, picker, vault);
    picker.next = Uint8List(5 * 1024 * 1024 + 1);
    await _tap(tester, 'Importer une photo');
    expect(find.textContaining('trop lourde'), findsOne);
    expect(vault.discarded, 1);
    expect(vault.kept, 0);

    // Un format que le serveur refuse (ici une image WebP).
    picker.next = utf8.encode('RIFF1234WEBP');
    await _tap(tester, 'Importer une photo');
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    expect(find.textContaining('JPG ou PNG'), findsOne);
    expect(vault.discarded, 2);

    picker.broken = true;
    await _tap(tester, 'Importer une photo');
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    expect(find.textContaining('pas pu être importée'), findsOne);
    expect(vault.kept, 0);
  });
}

/// Une toute petite image, d'un seul point.
final _image = base64Decode(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
);

/// Un faux choix de photo : il rend l'image qu'on lui donne.
class _FakePicker extends ImagePicker {
  Uint8List? next;
  bool broken = false;
  final asked = <ImageSource>[];

  @override
  Future<XFile?> pickImage({
    required ImageSource source,
    double? maxWidth,
    double? maxHeight,
    int? imageQuality,
    CameraDevice preferredCameraDevice = CameraDevice.rear,
    bool requestFullMetadata = true,
  }) async {
    asked.add(source);
    if (broken) throw StateError('image illisible');
    return next == null ? null : XFile.fromData(next!);
  }
}

/// Un faux rangement : il compte les photos.
class _FakeVault implements PhotoVault {
  int kept = 0, discarded = 0;
  final forgotten = <String>[];

  @override
  Future<String> keep(XFile photo) async => 'photo-${++kept}';
  @override
  Future<void> forget(String id) async => forgotten.add(id);
  @override
  Future<void> discard(XFile photo) async => discarded++;
  @override
  Future<void> tidy() async {}
}

/// Touche ce bouton, puis attend la fin.
Future<void> _tap(WidgetTester tester, String label) async {
  if (find.text(label).evaluate().isEmpty) {
    await tester.drag(find.byType(ListView).last, const Offset(0, -400));
    await tester.pumpAndSettle();
  }
  await tester.ensureVisible(find.text(label));
  await tester.tap(find.text(label));
  await tester.pumpAndSettle();
}

/// Ouvre une remise sur un petit téléphone, jusqu'à l'étape de la photo.
Future<void> _openPhotoStep(
  WidgetTester tester,
  ImagePicker picker,
  PhotoVault vault,
) async {
  tester.view.physicalSize = const Size(360, 740);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  _signIn(['dispensations.manage']);
  final service = _FakeClinicalService()
    ..sent.addAll([
      {},
      {'code': 'P1', 'last_name': 'ABENA', 'first_name': 'Essai'},
    ]);
  await tester.pumpWidget(
    MaterialApp(
      home: NewDispensationFlowPage(
        organizationId: 'o1',
        service: service,
        picker: picker,
        vault: vault,
      ),
    ),
  );
  await tester.pumpAndSettle();
  await tester.tap(find.byType(AppSelectField<String>).last);
  await tester.pumpAndSettle();
  await tester.tap(find.textContaining('ABENA').last);
  await tester.pumpAndSettle();
  await _tap(tester, 'Continuer');
}

/// Simule une personne connectée avec ces droits.
void _signIn(List<String> permissions) =>
    FlutterSecureStorage.setMockInitialValues({
      'auth_token': 'essai',
      'cached_user': jsonEncode({
        'id': 'u1',
        'role': 'site_admin',
        'organization': {'id': 'o1', 'name': 'ONG Essai'},
        'permissions': permissions,
      }),
    });
