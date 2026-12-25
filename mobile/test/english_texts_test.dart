import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter/widgets.dart' as flutter;
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/connectivity/server_status.dart';
import 'package:sagastock_mobile/src/core/localization/app_locale.dart';
import 'package:sagastock_mobile/src/core/localization/app_texts.dart';
import 'package:sagastock_mobile/src/core/localization/material.dart';
import 'package:sagastock_mobile/src/core/network/api_client.dart';
import 'package:sagastock_mobile/src/core/security/account_fields.dart';
import 'package:sagastock_mobile/src/core/security/form_fields.dart';
import 'package:sagastock_mobile/src/core/security/password_policy.dart';

import 'support/french_text_scanner.dart';

/// Pareils dans les deux langues, ou jamais montrés à une personne.
const _same = <String>{
  'HTTPS obligatoire en production : {}',
  'URL API invalide : {}',
  'Accept',
  'Authorization',
  'Bearer {}',
  'Idempotency-Key',
  'Android PharmaCare',
  'Pharma',
  'Care',
  'PharmaCare-{}-{}-{}.{}',
  'Inter',
  'Poppins',
  'Helvetica',
  'Helvetica-Bold',
  'Helvetica-Oblique',
  'English',
  'Español',
  'Français',
  'FR (Français)',
  'Português',
  'January',
  'February',
  'March',
  'April',
  'May',
  'June',
  'July',
  'August',
  'September',
  'October',
  'November',
  'December',
  'DatabaseLockedException: {}',
  'Utiliser AppIconButton. Cet alias sera supprimé après la migration.',
  'missing organization scope',
  'missing project',
  'missing project scope',
  'missing scope',
  '{} rg {} {} {} {} re f',
  'àâäáãçéèêëîïíìôöóòõùûüúÿñ',
};

void main() {
  void language(String code) => AppLocale.current.value = Locale(code);
  tearDown(() => language('fr'));

  test('chaque texte français du téléphone a son anglais', () {
    final forgotten = <String>[];
    for (final file in Directory('lib').listSync(recursive: true)) {
      final path = file.path.replaceAll(r'\', '/');
      if (file is! File ||
          !path.endsWith('.dart') ||
          path.endsWith('.g.dart') ||
          path.contains('/localization/')) {
        continue;
      }
      for (final text in frenchTexts(file.readAsStringSync())) {
        if (!hasEnglish(text) && !_same.contains(text)) {
          forgotten.add('$path : $text');
        }
      }
    }
    expect(
      forgotten,
      isEmpty,
      reason:
          'Ajoutez leur anglais dans english_texts.dart :\n'
          '${forgotten.toSet().join('\n')}',
    );
  });

  test('les deux langues ont le même nombre de trous', () {
    allEnglish.forEach((french, english) {
      expect(english.trim(), isNotEmpty, reason: french);
      expect(
        '{}'.allMatches(english).length,
        '{}'.allMatches(french).length,
        reason: french,
      );
    });
  });

  test('en français, rien ne change', () {
    expect(tr('Enregistrer'), 'Enregistrer');
    expect(tr('  Page 2 sur 7 '), '  Page 2 sur 7 ');
  });

  test('les phrases à trous et les morceaux suivent la langue', () {
    language('en');
    expect(tr('Page 2 sur 7'), 'Page 2 of 7');
    expect(tr('Bailleurs associés : 4'), 'Linked donors: 4');
    expect(tr('Motif du refus *'), 'Reason for refusal *');
    expect(tr('Décembre 2026'), 'December 2026');
    expect(tr('Départements (3)'), 'Departments (3)');
    expect(tr('4. Résumé'), '4. Summary');
    expect(
      tr('Produit 1 : choisissez le produit.'),
      'Product 1: choose the product.',
    );
    expect(tr('Admin Projet, P-UN'), 'Project Admin, P-UN');
    expect(tr('F-CM • Centre de santé'), 'F-CM • Health center');
    expect(
      tr('Inventaire à valider\n25/12/2026 à 14:10'),
      'Inventory to approve\n25/12/2026 at 14:10',
    );
    expect(
      tr(
        'Stock bloqué : l’inventaire INV-1 de « Pharmacie Essai » est en cours de comptage. Terminez le comptage et envoyez-le. Rien n’a été enregistré.',
      ),
      'Stock frozen: inventory INV-1 of “Pharmacie Essai” is being counted. Finish the count and send it. Nothing was saved.',
    );
  });

  test('un nom saisi par une personne n’est jamais changé', () {
    language('en');
    for (final name in [
      'Projet Essai Un',
      'Centre de santé Essai Cameroun',
      'Awa Ngono',
      'le projet Santé',
      'PARA500',
      'Kit produits divers',
    ]) {
      expect(tr(name), name);
    }
  });

  testWidgets('l’écran change de langue tout de suite, puis revient', (
    tester,
  ) async {
    await tester.pumpWidget(
      flutter.ValueListenableBuilder(
        valueListenable: AppLocale.current,
        builder: (_, locale, _) => MaterialApp(
          key: ValueKey(locale),
          home: const DefaultTabController(
            length: 1,
            child: Scaffold(
              body: Column(
                children: [
                  TabBar(tabs: [Tab(text: 'Projets')]),
                  Text('Enregistrer'),
                  TextField(decoration: InputDecoration(labelText: 'Quantité')),
                ],
              ),
            ),
          ),
        ),
      ),
    );
    expect(find.text('Enregistrer'), findsOneWidget);
    language('en');
    await tester.pumpAndSettle();
    for (final text in ['Projects', 'Save', 'Quantity']) {
      expect(find.text(text), findsOneWidget, reason: text);
    }
    language('fr');
    await tester.pumpAndSettle();
    for (final text in ['Projets', 'Enregistrer', 'Quantité']) {
      expect(find.text(text), findsOneWidget, reason: text);
    }
  });

  test('chaque erreur de saisie est dite en anglais', () {
    // Trouvé au téléphone : la case devenait rouge, avec un message français.
    List<String?> errors() => [
      FormFields.number(''),
      FormFields.number('1,123456'),
      FormFields.number('-1'),
      FormFields.number('abc'),
      FormFields.number('0'),
      FormFields.number('9999999999'),
      FormFields.code(''),
      FormFields.code('a b'),
      FormFields.label(''),
      FormFields.label('<b>'),
      FormFields.label('a' * 101),
      FormFields.reason('a'),
      FormFields.reason('mot ' * 600),
      FormFields.email('jean'),
      FormFields.coordinate('100', 90),
      AccountFields.name(''),
      AccountFields.name('<'),
      AccountFields.name('a' * 81),
      AccountFields.email(''),
      AccountFields.username(''),
      AccountFields.username('a b'),
      AccountFields.phone('12'),
      AccountFields.address('<'),
      AccountFields.address('a' * 256),
      PasswordPolicy.validate('a'),
      PasswordPolicy.validate('aaaaaaaa'),
      PasswordPolicy.validate('AAAAAAAA'),
      PasswordPolicy.validate('Aaaaaaaa'),
      PasswordPolicy.validate('Aaaaaaa1'),
    ];
    final french = errors();
    language('en');
    final english = errors();
    for (var i = 0; i < french.length; i++) {
      expect(french[i], isNotNull, reason: 'erreur $i');
      expect(english[i], isNot(french[i]));
    }
  });

  test('un message écrit dans une case passe par tr()', () {
    // Une erreur rendue par « validator: » ne passe pas par notre Text.
    final forgotten = <String>[];
    for (final file in Directory('lib').listSync(recursive: true)) {
      if (file is! File || !file.path.endsWith('.dart')) continue;
      final code = file.readAsStringSync();
      for (final found in RegExp(
        r"validator:[^;]{0,400}?(?:\?|\s:)\s*'([A-ZÉ][^'\n]*\.)'",
      ).allMatches(code)) {
        forgotten.add('${file.path} : ${found[1]}');
      }
    }
    expect(forgotten, isEmpty);
  });

  test('le serveur sait dans quelle langue répondre', () async {
    language('en');
    final client = ApiClient();
    Object? sent;
    client.dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) {
          sent = options.headers['X-Langue'];
          handler.reject(DioException(requestOptions: options));
        },
      ),
    );
    await expectLater(
      client.dio.post<void>('/essai'),
      throwsA(isA<DioException>()),
    );
    expect(sent, 'en');
    expect(ServerStatus.shared, isNotNull);
  });
}
