// Vérifie l'écran « Rapports » : le bouton Télécharger seulement avec le
// droit, et les messages quand Internet manque.
import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/features/reports/data/periodic_report_service.dart';
import 'package:sagastock_mobile/src/features/reports/data/report_catalog.dart';
import 'package:sagastock_mobile/src/features/reports/presentation/reports_page.dart';

/// Un faux service : une personne connue et une réponse choisie à l'avance.
class _FakeReportService extends PeriodicReportService {
  _FakeReportService({required this.permissions, required this.answer});

  final List<String> permissions;
  final ReportLoad answer;
  final asked = <String>[];

  @override
  Future<Map<String, dynamic>?> currentUser() async => {
    'id': 'u1',
    'organization': {'id': 'o1', 'name': 'ONG Essai'},
    'permissions': permissions,
  };

  @override
  Future<ReportLoad> load({
    required String organizationId,
    required String type,
    required ReportPeriod period,
    String? siteId,
  }) async {
    asked.add(
      '$organizationId/$type/${period.kind.name}/${period.startKey}'
      '${siteId == null ? '' : '/$siteId'}',
    );
    return answer;
  }
}

/// Le rapport d'essai, copie d'une vraie réponse du serveur.
Map<String, dynamic> _report() =>
    jsonDecode(File('test/fixtures/report_stock_year.json').readAsStringSync())
        as Map<String, dynamic>;

/// Ouvre la page avec ce faux service.
Future<void> _open(WidgetTester tester, _FakeReportService service) async {
  await tester.pumpWidget(
    MaterialApp(
      supportedLocales: const [Locale('fr'), Locale('en')],
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
      home: ReportsPage(service: service),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('plusieurs FOSA : on choisit une seule, puis toutes', (
    tester,
  ) async {
    final report = _report();
    (report['scope'] as Map)['available_sites'] = [
      {'id': 's1', 'name': 'CSI Un'},
      {'id': 's2', 'name': 'CSI Deux'},
    ];
    final service = _FakeReportService(
      permissions: ['reports.view'],
      answer: ReportLoad(report: report, offline: false),
    );
    await _open(tester, service);
    Future<void> choose(String name) async {
      await tester.tap(find.byKey(const ValueKey('report-site')));
      await tester.pumpAndSettle();
      await tester.tap(find.text(name).last);
      await tester.pumpAndSettle();
    }

    expect(find.text('Toutes mes FOSA'), findsOneWidget);
    await choose('CSI Deux');
    expect(service.asked.last, endsWith('/s2'));
    await choose('Toutes mes FOSA');
    expect(service.asked.last, isNot(contains('/s')));
  });

  testWidgets('une seule FOSA : pas de liste de FOSA', (tester) async {
    final service = _FakeReportService(
      permissions: ['reports.view'],
      answer: ReportLoad(report: _report(), offline: false),
    );
    await _open(tester, service);
    expect(find.byKey(const ValueKey('report-site')), findsNothing);
  });

  testWidgets('sans droit d’export : on lit le rapport, sans bouton', (
    tester,
  ) async {
    final service = _FakeReportService(
      permissions: ['reports.view'],
      answer: ReportLoad(report: _report(), offline: false),
    );
    await _open(tester, service);
    expect(find.text('Stock et consommation'), findsOneWidget);
    expect(find.text('Consommation par produit'), findsOneWidget);
    expect(find.text('Aucun mouvement de stock.'), findsOneWidget);
    expect(find.text('Télécharger'), findsNothing);
    expect(service.asked.single, startsWith('o1/activity/month/'));
  });

  testWidgets('avec reports.export_local : le bouton Télécharger est là', (
    tester,
  ) async {
    final service = _FakeReportService(
      permissions: ['reports.view', 'reports.export_local'],
      answer: ReportLoad(report: _report(), offline: false),
    );
    await _open(tester, service);
    expect(find.text('Télécharger'), findsOneWidget);
    await tester.tap(find.text('Télécharger'));
    await tester.pumpAndSettle();
    for (final label in [
      'Excel (.xlsx)',
      'Word (.docx)',
      'CSV (.csv)',
      'PDF (.pdf)',
    ]) {
      expect(find.text(label), findsOneWidget);
    }
  });

  testWidgets('hors ligne sans copie : il faut Internet une fois', (
    tester,
  ) async {
    final service = _FakeReportService(
      permissions: ['reports.view', 'reports.export'],
      answer: const ReportLoad(report: null, offline: true),
    );
    await _open(tester, service);
    expect(
      find.textContaining('jamais été ouvert avec Internet'),
      findsOneWidget,
    );
    expect(find.text('Télécharger'), findsNothing);
  });

  testWidgets('hors ligne avec copie : on dit de quand datent les données', (
    tester,
  ) async {
    final service = _FakeReportService(
      permissions: ['reports.view', 'reports.export'],
      answer: ReportLoad(report: _report(), offline: true),
    );
    await _open(tester, service);
    expect(find.textContaining('Données du 22/12/2026 à'), findsOneWidget);
    expect(find.text('Télécharger'), findsOneWidget);
  });

  testWidgets('les flèches changent de période, la liste de sorte', (
    tester,
  ) async {
    final service = _FakeReportService(
      permissions: ['reports.view'],
      answer: ReportLoad(report: _report(), offline: false),
    );
    await _open(tester, service);
    await _choosePeriod(tester, 'Annuel');
    expect(find.text('Année ${DateTime.now().year}'), findsWidgets);
    await tester.tap(find.byTooltip('Période précédente'));
    await tester.pumpAndSettle();
    // Dans la case de la période : le faux rapport, lui, garde son année à lui.
    expect(
      find.descendant(
        of: find.byKey(const ValueKey('report-period-picker')),
        matching: find.text('Année ${DateTime.now().year - 1}'),
      ),
      findsOneWidget,
    );
    expect(
      service.asked.last,
      'o1/activity/year/${DateTime.now().year - 1}-01-01',
    );
  });

  testWidgets('le calendrier choisit la date : la semaine suit', (
    tester,
  ) async {
    final service = _FakeReportService(
      permissions: ['reports.view'],
      answer: ReportLoad(report: _report(), offline: false),
    );
    await _open(tester, service);
    await _choosePeriod(tester, 'Hebdomadaire');
    await tester.tap(find.byKey(const ValueKey('report-period-picker')));
    await tester.pumpAndSettle();
    expect(find.text('Choisir une date'), findsWidgets);
    // On écrit la date au clavier (bouton crayon du calendrier).
    await tester.tap(find.byIcon(Icons.edit_outlined));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField).last, '15/03/2025');
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();
    expect(
      find.text('Semaine 11 · du 10/03/2025 au 16/03/2025'),
      findsOneWidget,
    );
    expect(service.asked.last, 'o1/activity/week/2025-03-10');
  });

  testWidgets(
    'Journalier : liste « Période » dans l’ordre, Mensuel par défaut',
    (tester) async {
      final service = _FakeReportService(
        permissions: ['reports.view'],
        answer: ReportLoad(report: _report(), offline: false),
      );
      await _open(tester, service);
      final field = find.byKey(const ValueKey('report-period-kind'));
      expect(
        find.descendant(of: field, matching: find.text('Mensuel')),
        findsOneWidget,
      );
      await tester.tap(field);
      await tester.pumpAndSettle();
      for (final label in ['Journalier', 'Hebdomadaire', 'Annuel']) {
        expect(find.text(label), findsWidgets);
      }
      await tester.tap(find.text('Journalier').last);
      await tester.pumpAndSettle();
      final today = ReportPeriod.containing(
        ReportPeriodKind.day,
        DateTime.now(),
      );
      expect(find.text(today.label), findsOneWidget);
      await tester.tap(find.byTooltip('Période précédente'));
      await tester.pumpAndSettle();
      expect(find.text(today.previous.label), findsOneWidget);
      expect(service.asked.last, 'o1/activity/day/${today.previous.startKey}');
    },
  );
}

/// Choisit une période dans la liste déroulante « Période ».
Future<void> _choosePeriod(WidgetTester tester, String label) async {
  await tester.tap(find.byKey(const ValueKey('report-period-kind')));
  await tester.pumpAndSettle();
  await tester.tap(find.text(label).last);
  await tester.pumpAndSettle();
}
