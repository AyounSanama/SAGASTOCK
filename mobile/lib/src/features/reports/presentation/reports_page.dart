// L'écran « Rapports » du téléphone.
// On choisit un rapport et une période (jour, semaine, mois, année), on voit
// les chiffres et les tableaux, puis on peut le télécharger en Excel,
// Word, CSV ou PDF — même sans Internet, avec la copie gardée.
import '../../../core/widgets/app_centered.dart';
import '../../../core/localization/material.dart';
import 'package:flutter/services.dart';

import '../../../core/access/application_access.dart';
import '../../../core/access/session_scope.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_choice_menu.dart';
import '../../../core/widgets/app_navigation_drawer.dart';
import '../../../core/widgets/app_select_field.dart';
import '../../../core/widgets/pharmacare_wordmark.dart';
import '../data/periodic_report_service.dart';
import '../data/report_catalog.dart';
import '../export/report_exporter.dart';
import '../export/report_file_saver.dart';
import '../export/report_text.dart';
import '../../../core/localization/app_locale.dart';
import '../../../core/localization/app_texts.dart';

/// Le message quand un rapport n'a jamais été gardé sur le téléphone.
const neverOpenedMessage =
    'Ce rapport n’a jamais été ouvert avec Internet. '
    'Connectez-vous une fois pour le préparer.';

/// Le logo mis dans les fichiers.
const reportLogoAsset = 'assets/images/pharmacare-logo-rapport.png';

/// Au-delà, l'écran montre seulement le début du tableau (le fichier a tout).
const _previewRows = 200;

/// La page des rapports par période.
class ReportsPage extends StatefulWidget {
  const ReportsPage({super.key, this.service, this.saver});

  /// Le service qui charge les rapports (un faux dans les tests).
  final PeriodicReportService? service;

  /// Ce qui enregistre les fichiers (un faux dans les tests).
  final ReportFileSaver? saver;

  @override
  State<ReportsPage> createState() => _ReportsPageState();
}

/// Ce que la page des rapports retient pendant qu'on s'en sert.
class _ReportsPageState extends State<ReportsPage> {
  late final PeriodicReportService _service =
      widget.service ?? PeriodicReportService();
  late final ReportFileSaver _saver = widget.saver ?? const ReportFileSaver();

  String _type = reportTypes.first.code;
  ReportPeriod _period = ReportPeriod.containing(
    ReportPeriodKind.month,
    DateTime.now(),
  );

  /// Les FOSA qu'on peut choisir (identifiant et nom), et celle choisie
  /// (`null` : toutes).
  List<({String id, String name})> _sites = const [];
  String? _siteId;
  Map<String, dynamic>? _user;
  ReportLoad? _result;
  bool _loading = true;
  bool _exporting = false;
  String? _error;

  /// Un numéro pour oublier les réponses trop vieilles (choix changé entre-temps).
  int _request = 0;

  @override
  void initState() {
    super.initState();
    _load();
  }

  /// Vrai si la personne peut télécharger les rapports.
  /// Télécharger, c'est lire : on regarde seulement le droit lui-même.
  bool get _canExport {
    final permissions = ApplicationAccess.permissions(_user);
    return permissions.contains('reports.export') ||
        permissions.contains('reports.export_local');
  }

  /// Charge le rapport choisi.
  Future<void> _load() async {
    final request = ++_request;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      _user ??= await _service.currentUser();
      final organizationId = SessionScope.organizationId(_user);
      if (organizationId.isEmpty) {
        throw StateError('Organisation inconnue');
      }
      final result = await _service.load(
        organizationId: organizationId,
        type: _type,
        period: _period,
        siteId: _siteId,
      );
      if (!mounted || request != _request) return;
      setState(() {
        _result = result;
        // Sans rapport (jamais ouvert, sans Internet), on garde la liste d'avant.
        if (result.report != null) _sites = reportSites(result.report!);
      });
    } catch (_) {
      if (!mounted || request != _request) return;
      setState(() {
        _result = null;
        _error = 'Impossible de charger ce rapport. Réessayez plus tard.';
      });
    } finally {
      if (mounted && request == _request) setState(() => _loading = false);
    }
  }

  /// Change de rapport.
  void _chooseType(String? type) {
    if (type == null || type == _type) return;
    _type = type;
    _load();
  }

  /// Change de FOSA (`null` : toutes).
  void _chooseSite(String? siteId) {
    if (siteId == _siteId) return;
    _siteId = siteId;
    _load();
  }

  /// Change de sorte de période (on garde le même jour de départ).
  void _chooseKind(ReportPeriodKind kind) {
    if (kind == _period.kind) return;
    final today = DateTime.now();
    final day = _period.containsOrAfter(today) ? today : _period.start;
    _period = ReportPeriod.containing(kind, day);
    _load();
  }

  /// Va à la période d'avant ou d'après.
  void _move(ReportPeriod period) {
    _period = period;
    _load();
  }

  /// Ouvre le calendrier : la date choisie fixe la semaine, le mois ou
  /// l'année affichés (comme sur le site).
  Future<void> _pickDate() async {
    final today = DateTime.now();
    final first = DateTime(2020);
    final last = DateTime(today.year, today.month, today.day);
    var start = _period.containsOrAfter(today) ? last : _period.start;
    if (start.isBefore(first)) start = first;
    final picked = await showDatePicker(
      context: context,
      initialDate: start,
      firstDate: first,
      lastDate: last,
      // Le calendrier en français (lundi en premier, mois en français).
      locale: AppLocale.current.value,
      helpText: tr('Choisir une date'),
    );
    if (picked == null || !mounted) return;
    _move(ReportPeriod.containing(_period.kind, picked));
  }

  /// Ouvre le choix du format, puis fabrique et enregistre le fichier.
  Future<void> _download(BuildContext button) async {
    final report = _result?.report;
    if (report == null) return;
    // On retire le message d'un fichier précédent : il cacherait le choix.
    ScaffoldMessenger.of(context).clearSnackBars();
    final chosen = await showAppChoiceMenu<ReportFileFormat>(
      context: button,
      showCheck: false,
      itemHeight: 64,
      choices: [
        for (final format in ReportFileFormat.values)
          DropdownMenuItem(
            value: format,
            child: Row(
              children: [
                Icon(_formatIcon(format), color: AppColors.primaryText),
                const SizedBox(width: 12),
                Flexible(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        '${format.label} (.${format.extension})',
                        style: const TextStyle(fontSize: 16),
                      ),
                      Text(
                        _formatHint(format),
                        style: TextStyle(
                          fontSize: 13,
                          fontWeight: FontWeight.w400,
                          color: AppColors.textMuted,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
      ],
    );
    final format = chosen?.value;
    if (format == null || !mounted) return;
    setState(() => _exporting = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      final logo = await _logo();
      final file = buildReportFile(
        report,
        format,
        logo: logo,
        dataStamp: _result!.offline ? reportDataStamp(report) : null,
      );
      final saved = await _saver.save(file);
      if (!mounted) return;
      messenger.clearSnackBars();
      messenger.showSnackBar(
        SnackBar(
          content: Text('Rapport enregistré : ${saved.name}'),
          duration: const Duration(seconds: 6),
          // Le message part tout seul après 6 secondes, même avec « Ouvrir »
          // (sinon Flutter le garde jusqu'à ce qu'on le touche).
          persist: false,
          action: SnackBarAction(
            label: 'Ouvrir',
            onPressed: () async {
              final opened = await _saver.open(saved);
              if (!opened) {
                messenger.showSnackBar(
                  const SnackBar(
                    content: Text(
                      'Fichier enregistré dans Téléchargements/PharmaCare',
                    ),
                  ),
                );
              }
            },
          ),
        ),
      );
    } catch (_) {
      messenger.showSnackBar(
        const SnackBar(
          content: Text('Le fichier n’a pas pu être enregistré. Réessayez.'),
        ),
      );
    } finally {
      if (mounted) setState(() => _exporting = false);
    }
  }

  /// Lit le logo embarqué dans l'application (rien s'il manque).
  Future<Uint8List?> _logo() async {
    try {
      final data = await rootBundle.load(reportLogoAsset);
      return data.buffer.asUint8List(data.offsetInBytes, data.lengthInBytes);
    } catch (_) {
      return null;
    }
  }

  @override
  Widget build(BuildContext context) {
    final report = _result?.report;
    return Scaffold(
      drawer: AppNavigationDrawer.forPage(context),
      appBar: AppBar(title: const Text('Rapports')),
      body: RefreshIndicator(
        onRefresh: _load,
        child: AppCentered(
          maxWidth: 960,
          child: ListView(
            padding: const EdgeInsets.all(AppSpacing.lg),
            children: [
              _Filters(
                type: _type,
                period: _period,
                sites: _sites,
                siteId: _siteId,
                onSite: _chooseSite,
                onType: _chooseType,
                onKind: _chooseKind,
                onMove: _move,
                onPick: _pickDate,
              ),
              const SizedBox(height: AppSpacing.lg),
              if (_canExport && report != null && !_loading) ...[
                Builder(
                  builder: (context) => AppButton.primary(
                    label: 'Télécharger',
                    icon: Icons.download_rounded,
                    loading: _exporting,
                    expanded: true,
                    onPressed: () => _download(context),
                  ),
                ),
                const SizedBox(height: AppSpacing.lg),
              ],
              if (_loading)
                const Padding(
                  padding: EdgeInsets.all(AppSpacing.xxl),
                  child: Center(child: CircularProgressIndicator()),
                )
              else if (_error != null)
                _Message(icon: Icons.error_outline, text: _error!)
              else if (report == null)
                const _Message(
                  icon: Icons.cloud_off_outlined,
                  text: neverOpenedMessage,
                )
              else
                _ReportPreview(report: report, offline: _result!.offline),
            ],
          ),
        ),
      ),
    );
  }
}

/// L'icône de chaque format.
IconData _formatIcon(ReportFileFormat format) => switch (format) {
  ReportFileFormat.xlsx => Icons.grid_on_outlined,
  ReportFileFormat.docx => Icons.description_outlined,
  ReportFileFormat.csv => Icons.table_rows_outlined,
  ReportFileFormat.pdf => Icons.picture_as_pdf_outlined,
};

/// Une petite phrase pour aider à choisir le format.
String _formatHint(ReportFileFormat format) => switch (format) {
  ReportFileFormat.xlsx => 'Pour recalculer et filtrer',
  ReportFileFormat.docx => 'Pour modifier et joindre à un courrier',
  ReportFileFormat.csv => 'Données brutes, séparateur « ; »',
  ReportFileFormat.pdf => 'Pour imprimer ou envoyer tel quel',
};

/// Le haut de la page : le rapport, la sorte de période, et les flèches.
class _Filters extends StatelessWidget {
  const _Filters({
    required this.type,
    required this.period,
    required this.sites,
    required this.siteId,
    required this.onSite,
    required this.onType,
    required this.onKind,
    required this.onMove,
    required this.onPick,
  });

  final String type;
  final ReportPeriod period;
  final List<({String id, String name})> sites;
  final String? siteId;
  final ValueChanged<String?> onSite;
  final ValueChanged<String?> onType;
  final ValueChanged<ReportPeriodKind> onKind;
  final ValueChanged<ReportPeriod> onMove;

  /// Ouvre le calendrier pour choisir une date.
  final VoidCallback onPick;

  @override
  Widget build(BuildContext context) {
    final canGoNext = !period.containsOrAfter(DateTime.now());
    final selected = reportTypes.firstWhere((item) => item.code == type);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        AppSelectField<String>(
          initialValue: type,
          decoration: const InputDecoration(labelText: 'Rapport'),
          items: [
            for (final item in reportTypes)
              DropdownMenuItem(value: item.code, child: Text(item.title)),
          ],
          onChanged: onType,
        ),
        const SizedBox(height: AppSpacing.xs),
        Text(
          selected.description,
          style: TextStyle(fontSize: 13, color: AppColors.textMuted),
        ),
        const SizedBox(height: AppSpacing.md),
        // La période dans une liste déroulante (demande du porteur) :
        // Journalier, Hebdomadaire, Mensuel ou Annuel.
        AppSelectField<ReportPeriodKind>(
          key: const ValueKey('report-period-kind'),
          initialValue: period.kind,
          decoration: const InputDecoration(labelText: 'Période'),
          items: [
            for (final kind in ReportPeriodKind.values)
              DropdownMenuItem(value: kind, child: Text(kind.label)),
          ],
          onChanged: (kind) {
            if (kind != null) onKind(kind);
          },
        ),
        // Avec plusieurs FOSA : toutes ensemble, ou une seule (comme sur le site).
        if (sites.length > 1) ...[
          const SizedBox(height: AppSpacing.md),
          AppSelectField<String>(
            key: const ValueKey('report-site'),
            // Une FOSA retirée entre-temps n'est plus dans la liste.
            initialValue: sites.any((site) => site.id == siteId) ? siteId! : '',
            decoration: const InputDecoration(labelText: 'FOSA'),
            items: [
              const DropdownMenuItem(value: '', child: Text('Toutes mes FOSA')),
              for (final site in sites)
                DropdownMenuItem(
                  value: site.id,
                  child: Text(
                    site.name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
            ],
            onChanged: (id) => onSite(id == null || id.isEmpty ? null : id),
          ),
        ],
        const SizedBox(height: AppSpacing.sm),
        Row(
          children: [
            IconButton(
              tooltip: tr('Période précédente'),
              icon: const Icon(Icons.chevron_left_rounded),
              onPressed: () => onMove(period.previous),
            ),
            Expanded(
              // On touche la période (ou le calendrier) pour choisir une date.
              child: Semantics(
                button: true,
                label: tr('Choisir une date'),
                child: InkWell(
                  key: const ValueKey('report-period-picker'),
                  borderRadius: BorderRadius.circular(AppRadius.sm),
                  onTap: onPick,
                  child: Padding(
                    padding: const EdgeInsets.symmetric(
                      vertical: AppSpacing.sm,
                      horizontal: AppSpacing.xs,
                    ),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Icon(
                          Icons.calendar_month_outlined,
                          size: 20,
                          color: AppColors.primaryText,
                        ),
                        const SizedBox(width: AppSpacing.xs),
                        Flexible(
                          child: Text(
                            period.label,
                            textAlign: TextAlign.center,
                            style: TextStyle(
                              fontSize: 15,
                              fontWeight: FontWeight.w700,
                              color: AppColors.primaryText,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
            IconButton(
              tooltip: tr('Période suivante'),
              icon: const Icon(Icons.chevron_right_rounded),
              onPressed: canGoNext ? () => onMove(period.next) : null,
            ),
          ],
        ),
      ],
    );
  }
}

/// Un message simple dans une carte (erreur, rien de gardé…).
class _Message extends StatelessWidget {
  const _Message({required this.icon, required this.text});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(AppSpacing.xl),
    decoration: BoxDecoration(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(AppRadius.md),
      border: Border.all(color: AppColors.border),
    ),
    child: Column(
      children: [
        Icon(icon, size: 36, color: AppColors.textMuted),
        const SizedBox(height: AppSpacing.md),
        Text(
          text,
          textAlign: TextAlign.center,
          style: TextStyle(fontSize: 15, color: AppColors.text),
        ),
      ],
    ),
  );
}

/// L'aperçu du rapport : en-tête, chiffres clés, puis chaque tableau.
class _ReportPreview extends StatelessWidget {
  const _ReportPreview({required this.report, required this.offline});

  final Map<String, dynamic> report;
  final bool offline;

  @override
  Widget build(BuildContext context) {
    final summary = reportMaps(report['summary']);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (offline) ...[
          Container(
            padding: const EdgeInsets.all(AppSpacing.md),
            decoration: BoxDecoration(
              color: AppColors.warningSurface,
              borderRadius: BorderRadius.circular(AppRadius.sm),
            ),
            child: Row(
              children: [
                Icon(Icons.cloud_off_outlined, color: AppColors.warningText),
                const SizedBox(width: AppSpacing.sm),
                Expanded(
                  child: Text(
                    'Sans Internet · ${reportDataStamp(report)}',
                    style: TextStyle(
                      fontSize: 14,
                      fontWeight: FontWeight.w600,
                      color: AppColors.warningText,
                    ),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: AppSpacing.md),
        ],
        // Le rapport sur une feuille blanche, comme le modèle du porteur.
        Container(
          padding: const EdgeInsets.all(AppSpacing.md),
          decoration: BoxDecoration(
            color: AppColors.surface,
            borderRadius: BorderRadius.circular(AppRadius.md),
            border: Border.all(color: AppColors.border),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              // Le logo en haut à gauche, comme sur le site et dans les fichiers.
              Row(
                children: [
                  ClipRRect(
                    borderRadius: BorderRadius.circular(AppRadius.sm),
                    child: Image.asset(
                      reportLogoAsset,
                      width: 40,
                      height: 40,
                      semanticLabel: tr('Logo PharmaCare'),
                    ),
                  ),
                  const SizedBox(width: AppSpacing.sm),
                  const PharmaCareWordmark(fontSize: 18),
                ],
              ),
              const SizedBox(height: AppSpacing.md),
              Text(
                '${report['title'] ?? ''}',
                style: TextStyle(
                  fontSize: 20,
                  fontWeight: FontWeight.w800,
                  color: AppColors.text,
                ),
              ),
              const SizedBox(height: 2),
              // La période en orange, sous le titre.
              Text(
                '${reportMap(report['period'])['label'] ?? ''}',
                style: TextStyle(
                  fontSize: 15,
                  fontWeight: FontWeight.w700,
                  color: AppColors.primaryText,
                ),
              ),
              const SizedBox(height: AppSpacing.md),
              _Facts(report: report),
              if (summary.isNotEmpty) ...[
                const SizedBox(height: AppSpacing.md),
                for (final group in reportSummaryGroups(report))
                  Padding(
                    padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                    child: _Panel(group: group),
                  ),
              ],
              for (final section in reportMaps(report['sections']))
                _SectionView(section: section),
            ],
          ),
        ),
      ],
    );
  }
}

/// La petite fiche : Organisation, Structure, Type, Édité par, Édité le.
/// Les noms en gris, les valeurs en gras, comme le modèle du porteur.
class _Facts extends StatelessWidget {
  const _Facts({required this.report});

  final Map<String, dynamic> report;

  @override
  Widget build(BuildContext context) {
    final scope = reportMap(report['scope']);
    final facts = {
      'Organisation': scope['organization'],
      'Structure': scope['label'],
      'Type': reportMap(report['period'])['kind_label'],
      'Édité par': report['generated_by'],
      'Édité le': reportGeneratedOn(report),
    };
    return Column(
      children: [
        for (final fact in facts.entries)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 2),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                SizedBox(
                  width: MediaQuery.textScalerOf(context).scale(104),
                  child: Text(
                    fact.key,
                    style: TextStyle(fontSize: 13, color: AppColors.textMuted),
                  ),
                ),
                Expanded(
                  child: Text(
                    '${fact.value ?? ''}',
                    style: TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w700,
                      color: AppColors.text,
                    ),
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}

/// Un panneau de chiffres clés : titre bleu centré, puis chaque chiffre en
/// grand avec son nom en petit gris dessous, sur fond clair et sans bordure.
class _Panel extends StatelessWidget {
  const _Panel({required this.group});

  final ReportSummaryGroup group;

  @override
  Widget build(BuildContext context) {
    // Un chiffre du panneau.
    Widget figure(Map<String, dynamic> item) => Column(
      children: [
        Text(
          reportCellText(item['value'], 'number'),
          textAlign: TextAlign.center,
          style: TextStyle(
            fontSize: 20,
            fontWeight: FontWeight.w800,
            color: AppColors.text,
          ),
        ),
        const SizedBox(height: 2),
        Text(
          '${item['label'] ?? ''}',
          textAlign: TextAlign.center,
          style: TextStyle(fontSize: 12, color: AppColors.textMuted),
        ),
      ],
    );

    // Au plus trois chiffres par ligne, pour rester lisible sur un téléphone.
    final rows = <List<Map<String, dynamic>>>[];
    for (var i = 0; i < group.items.length; i += 3) {
      rows.add(group.items.sublist(i, (i + 3).clamp(0, group.items.length)));
    }
    return Container(
      padding: const EdgeInsets.fromLTRB(8, 10, 8, 12),
      decoration: BoxDecoration(
        color: AppColors.reportPanel,
        borderRadius: BorderRadius.circular(AppRadius.sm),
      ),
      child: Column(
        children: [
          Text(
            group.title,
            textAlign: TextAlign.center,
            style: TextStyle(
              fontSize: 15,
              fontWeight: FontWeight.w700,
              color: AppColors.reportPanelTitle,
            ),
          ),
          for (final line in rows) ...[
            const SizedBox(height: AppSpacing.sm),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                for (final item in line) Expanded(child: figure(item)),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

/// Un tableau du rapport. Il défile de côté s'il est plus large que l'écran.
class _SectionView extends StatelessWidget {
  const _SectionView({required this.section});

  final Map<String, dynamic> section;

  /// La largeur d'une colonne selon ce qu'elle contient.
  static double _width(Map<String, dynamic> column) {
    final type = '${column['type']}';
    if (type == 'date') return 104;
    if (isNumberType(type)) return 112;
    return {'product', 'products'}.contains(column['key']) ? 200 : 150;
  }

  @override
  Widget build(BuildContext context) {
    final columns = reportMaps(section['columns']);
    final rows = reportMaps(section['rows']);
    final totals = reportTotals(section);
    final shown = rows.length > _previewRows
        ? rows.sublist(0, _previewRows)
        : rows;
    const cellStyle = TextStyle(fontSize: 13);

    // Une case du tableau.
    Widget cell(
      Map<String, dynamic> column,
      String text, {
      TextStyle style = cellStyle,
    }) => Container(
      width: _width(column),
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 8),
      alignment: isNumberType('${column['type']}')
          ? Alignment.centerRight
          : Alignment.centerLeft,
      child: Text(text, style: style),
    );

    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.xl),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            '${section['title'] ?? ''}',
            style: TextStyle(
              fontSize: 16,
              fontWeight: FontWeight.w800,
              color: AppColors.reportHeading,
            ),
          ),
          const SizedBox(height: AppSpacing.sm),
          if (rows.isEmpty)
            // Le message « aucun… » dans un bandeau clair.
            Container(
              padding: const EdgeInsets.all(AppSpacing.md),
              decoration: BoxDecoration(
                color: AppColors.reportPanel,
                borderRadius: BorderRadius.circular(AppRadius.sm),
              ),
              child: Text(
                '${section['empty'] ?? ''}',
                style: TextStyle(fontSize: 14, color: AppColors.textMuted),
              ),
            )
          else ...[
            ClipRRect(
              borderRadius: BorderRadius.circular(AppRadius.sm),
              child: SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Container(
                      color: AppColors.brandBlue,
                      child: Row(
                        children: [
                          for (final column in columns)
                            cell(
                              column,
                              '${column['label'] ?? ''}',
                              style: const TextStyle(
                                fontSize: 13,
                                fontWeight: FontWeight.w700,
                                color: AppColors.sidebarText,
                              ),
                            ),
                        ],
                      ),
                    ),
                    for (var index = 0; index < shown.length; index++)
                      // Un trait fin gris entre les lignes, aucun trait vertical.
                      Container(
                        decoration: BoxDecoration(
                          color: AppColors.surface,
                          border: Border(
                            bottom: BorderSide(color: AppColors.border),
                          ),
                        ),
                        child: Row(
                          children: [
                            for (final column in columns)
                              cell(
                                column,
                                reportCellText(
                                  shown[index][column['key']],
                                  '${column['type']}',
                                ),
                              ),
                          ],
                        ),
                      ),
                    if (totals != null)
                      Container(
                        // La ligne Total en gras sur le fond clair.
                        color: AppColors.reportPanel,
                        child: Row(
                          children: [
                            for (final column in columns)
                              cell(
                                column,
                                reportTotalText(
                                  totals[column['key']],
                                  '${column['type']}',
                                ),
                                style: const TextStyle(
                                  fontSize: 13,
                                  fontWeight: FontWeight.w800,
                                ),
                              ),
                          ],
                        ),
                      ),
                  ],
                ),
              ),
            ),
            if (rows.length > shown.length)
              Padding(
                padding: const EdgeInsets.only(top: AppSpacing.sm),
                child: Text(
                  '… et ${rows.length - shown.length} autres lignes, '
                  'toutes présentes dans le fichier téléchargé.',
                  style: TextStyle(fontSize: 13, color: AppColors.textMuted),
                ),
              ),
          ],
        ],
      ),
    );
  }
}
