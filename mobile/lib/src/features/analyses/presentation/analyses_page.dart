// La page « Analyses » du téléphone : le stock et les livraisons, puis les
// péremptions. Les filtres travaillent sur la copie gardée : ils marchent
// aussi sans Internet.
import '../../../core/widgets/app_tab.dart';
import '../../../core/localization/material.dart';

import '../../../core/localization/app_locale.dart';
import '../../../core/localization/app_texts.dart';
import '../../../core/sync/refresh_after_sync.dart';
import '../../../core/text/plain_text.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_badge.dart';
import '../../../core/widgets/app_empty_state.dart';
import '../../../core/widgets/app_navigation_drawer.dart';
import '../../../core/widgets/app_pagination.dart';
import '../../../core/widgets/app_search_field.dart';
import '../../../core/widgets/app_select_field.dart';
import '../../../core/widgets/dashboard_parts.dart';
import '../../reports/export/report_text.dart';
import '../data/stock_analysis_service.dart';

/// La page des analyses, avec ses deux onglets.
class AnalysesPage extends StatefulWidget {
  const AnalysesPage({
    this.service,
    this.expiries = false,
    this.status,
    this.projectId,
    this.siteId,
    super.key,
  });

  /// Le service qui charge les analyses (un faux dans les tests).
  final StockAnalysisService? service;

  /// Vrai pour ouvrir directement l'onglet « Péremptions ».
  final bool expiries;

  /// Les filtres choisis d'avance, quand on vient d'un accueil.
  final String? status;
  final String? projectId;
  final String? siteId;

  @override
  State<AnalysesPage> createState() => _AnalysesPageState();
}

/// Ce que la page des analyses retient pendant qu'on s'en sert.
class _AnalysesPageState extends State<AnalysesPage>
    with SingleTickerProviderStateMixin, RefreshAfterSync {
  late final StockAnalysisService _service =
      widget.service ?? StockAnalysisService();
  late final TabController _tabs = TabController(
    length: 2,
    vsync: this,
    initialIndex: widget.expiries ? 1 : 0,
  );
  final _search = TextEditingController();

  StockAnalysis? _analysis;
  int _months = StockAnalysisService.usual;
  late String? _projectId = widget.projectId;
  late String? _siteId = widget.siteId;
  String? _originId;
  late String? _status = widget.expiries ? null : widget.status;
  late String? _lotStatus = widget.expiries ? widget.status : null;
  bool _loading = true;
  bool _failed = false;

  /// Un numéro pour oublier les réponses trop vieilles.
  int _request = 0;

  @override
  void initState() {
    super.initState();
    refreshWhenStockMoves(_load);
    refreshWhenOnline(_load);
    _load();
  }

  @override
  void dispose() {
    _tabs.dispose();
    _search.dispose();
    super.dispose();
  }

  /// Charge la période choisie.
  Future<void> _load() async {
    final request = ++_request;
    setState(() {
      _loading = true;
      _failed = false;
    });
    try {
      final analysis = await _service.load(months: _months);
      if (!mounted || request != _request) return;
      setState(() {
        _analysis = analysis;
        if (analysis == null) return;
        // Un projet ou une FOSA qui n'est plus à la personne : on montre tout.
        if (!analysis.projects.any((item) => item['id'] == _projectId)) {
          _projectId = null;
        }
        if (analysis.sitesOf(projectId: _projectId, siteId: _siteId).isEmpty) {
          _siteId = null;
        }
        if (!analysis.origins.any((item) => item['id'] == _originId)) {
          _originId = null;
        }
      });
    } catch (_) {
      if (!mounted || request != _request) return;
      setState(() {
        _analysis = null;
        _failed = true;
      });
    } finally {
      if (mounted && request == _request) setState(() => _loading = false);
    }
  }

  /// Change la période de la moyenne.
  void _choosePeriod(int? months) {
    if (months == null || months == _months) return;
    _months = months;
    _load();
  }

  /// Change de projet. Une FOSA d'un autre projet est oubliée.
  void _chooseProject(String? id) => setState(() {
    _projectId = id == null || id.isEmpty ? null : id;
    if (_analysis!.sitesOf(projectId: _projectId, siteId: _siteId).isEmpty) {
      _siteId = null;
    }
  });

  @override
  Widget build(BuildContext context) => Scaffold(
    drawer: AppNavigationDrawer.forPage(context),
    appBar: AppBar(
      title: Text(tr('Analyses')),
      bottom: TabBar(
        controller: _tabs,
        tabs: [AppTab('Stock et livraisons'), AppTab('Péremptions')],
      ),
    ),
    // Téléphone couché : rien ne passe sous les boutons d'Android.
    body: SafeArea(
      top: false,
      bottom: false,
      child: TabBarView(
        controller: _tabs,
        children: [_page(expiries: false), _page(expiries: true)],
      ),
    ),
  );

  /// Un onglet : les filtres et les chiffres en haut, puis une carte par ligne.
  Widget _page({required bool expiries}) {
    final analysis = _analysis;
    final sites =
        analysis?.sitesOf(projectId: _projectId, siteId: _siteId) ?? const [];
    final siteIds = {for (final site in sites) site['site_id']};
    final names = {for (final site in sites) site['site_id']: site['site']};
    final all = [
      for (final row
          in (expiries ? analysis?.lots : analysis?.productsOf(_originId)) ??
              const <Map<String, dynamic>>[])
        if (siteIds.contains(row['site_id']) &&
            // Le risque d'un lot ne change pas avec l'origine : on trie.
            (!expiries || _originId == null || row['origin_id'] == _originId))
          row,
    ];
    final words = _search.text;
    final rows = [
      for (final row in all)
        if ((expiries ? _lotMatches(row) : _matches(row)) &&
            containsWords(
              '${row['product']} ${row['code']} ${row['batch'] ?? ''}',
              words,
            ))
          row,
    ];
    final top = <Widget>[
      if (analysis != null) _Stamp(analysis: analysis),
      _filters(analysis, all, expiries: expiries),
      if (_loading)
        const Padding(
          padding: EdgeInsets.all(AppSpacing.xxl),
          child: Center(child: CircularProgressIndicator()),
        )
      else if (_failed)
        AppEmptyState(
          icon: Icons.error_outline,
          title: tr('Impossible de charger les analyses.'),
          description: tr('Réessayez plus tard.'),
        )
      else if (analysis == null)
        AppEmptyState(
          icon: Icons.cloud_off_outlined,
          title: tr('Analyses pas encore reçues'),
          description: tr(
            'Connectez-vous une fois à Internet pour garder ces chiffres sur ce téléphone.',
          ),
        )
      else ...[
        if (expiries) _lotNumbers(all) else ..._stockTop(analysis, sites, all),
        if (rows.isEmpty) _nothing(all.isEmpty, expiries: expiries),
      ],
    ];
    final cards = _loading || analysis == null
        ? const <Map<String, dynamic>>[]
        : rows;
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        key: PageStorageKey(expiries ? 'lots' : 'products'),
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
        physics: const AlwaysScrollableScrollPhysics(),
        children: [
          for (final part in top)
            Padding(padding: const EdgeInsets.only(bottom: 12), child: part),
          AppPagedList(
            // Un autre filtre ou une autre recherche repart à la première page.
            name:
                '$expiries-$words-$_status-$_lotStatus-$_originId-${siteIds.join()}',
            items: cards,
            builder: (row) {
              final site = sites.length > 1 ? '${names[row['site_id']]}' : null;
              return Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: expiries
                    ? _LotCard(row: row, site: site)
                    : _ProductCard(
                        row: row,
                        months: analysis!.months.length,
                        site: site,
                      ),
              );
            },
          ),
        ],
      ),
    );
  }

  /// Ce produit a-t-il l'état choisi ?
  bool _matches(Map<String, dynamic> row) =>
      _status == null || row['status'] == _status;

  /// Ce lot fait-il partie des lots à montrer ?
  bool _lotMatches(Map<String, dynamic> row) => switch (_lotStatus) {
    'soon' => row['soon'] == true,
    'risk' => _atRisk(row) > 0,
    _ => true,
  };

  /// Les filtres : projet, FOSA, origine, période, état et recherche.
  Widget _filters(
    StockAnalysis? analysis,
    List<Map<String, dynamic>> all, {
    required bool expiries,
  }) {
    int withStatus(String code) =>
        all.where((row) => row['status'] == code).length;
    final projectSites = analysis?.sitesOf(projectId: _projectId) ?? const [];
    Text line(String text) =>
        Text(text, maxLines: 1, overflow: TextOverflow.ellipsis);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: AppSpacing.md,
      children: [
        if ((analysis?.projects.length ?? 0) > 1)
          AppSelectField<String>(
            key: ValueKey('analysis-project-$_projectId'),
            initialValue: _projectId ?? '',
            decoration: InputDecoration(labelText: tr('Projet')),
            items: [
              DropdownMenuItem(value: '', child: line(tr('Tous mes projets'))),
              for (final project in analysis!.projects)
                DropdownMenuItem(
                  value: '${project['id']}',
                  child: line('${project['name']}'),
                ),
            ],
            onChanged: _chooseProject,
          ),
        if (projectSites.length > 1)
          AppSelectField<String>(
            key: ValueKey('analysis-site-$_projectId-$_siteId'),
            initialValue: _siteId ?? '',
            decoration: const InputDecoration(labelText: 'FOSA'),
            items: [
              DropdownMenuItem(value: '', child: line(tr('Toutes mes FOSA'))),
              for (final site in projectSites)
                DropdownMenuItem(
                  value: '${site['site_id']}',
                  child: line('${site['site']}'),
                ),
            ],
            onChanged: (id) =>
                setState(() => _siteId = id == null || id.isEmpty ? null : id),
          ),
        if (analysis?.origins.isNotEmpty ?? false)
          AppSelectField<String>(
            key: ValueKey('analysis-origin-$_originId'),
            initialValue: _originId ?? '',
            decoration: InputDecoration(labelText: tr('ONG/Bailleur')),
            items: [
              DropdownMenuItem(
                value: '',
                child: line(tr('Toutes les origines')),
              ),
              for (final origin in analysis!.origins)
                DropdownMenuItem(
                  value: '${origin['id']}',
                  child: line(tr('${origin['label']}')),
                ),
            ],
            onChanged: (id) => setState(
              () => _originId = id == null || id.isEmpty ? null : id,
            ),
          ),
        AppSelectField<int>(
          key: ValueKey('analysis-period-$_months'),
          initialValue: _months,
          decoration: InputDecoration(labelText: tr('Période de la moyenne')),
          items: [
            for (final months in StockAnalysisService.periods)
              DropdownMenuItem(value: months, child: Text(tr('$months mois'))),
          ],
          onChanged: _choosePeriod,
        ),
        if (analysis != null) ...[
          if (expiries)
            AppSelectField<String>(
              key: ValueKey('analysis-lots-$_lotStatus'),
              initialValue: const ['soon', 'risk'].contains(_lotStatus)
                  ? _lotStatus!
                  : '',
              decoration: InputDecoration(labelText: tr('Lots à montrer')),
              items: [
                DropdownMenuItem(value: '', child: Text(tr('Tous'))),
                DropdownMenuItem(
                  value: 'soon',
                  child: Text(tr('Bientôt périmés')),
                ),
                DropdownMenuItem(value: 'risk', child: Text(tr('À risque'))),
              ],
              onChanged: (code) => setState(
                () => _lotStatus = code == null || code.isEmpty ? null : code,
              ),
            )
          else
            AppSelectField<String>(
              key: ValueKey('analysis-status-$_status'),
              initialValue: analysisStatuses.containsKey(_status)
                  ? _status!
                  : '',
              decoration: InputDecoration(labelText: tr('État')),
              items: [
                DropdownMenuItem(
                  value: '',
                  child: line('${tr('Tous les états')} (${all.length})'),
                ),
                for (final status in analysisStatuses.entries)
                  DropdownMenuItem(
                    value: status.key,
                    child: line(
                      '${tr(status.value)} (${withStatus(status.key)})',
                    ),
                  ),
              ],
              onChanged: (code) => setState(
                () => _status = code == null || code.isEmpty ? null : code,
              ),
            ),
          AppSearchField(
            controller: _search,
            hint: tr(expiries ? 'Produit, code ou lot' : 'Produit ou code'),
            options: () => {for (final row in all) '${row['product']}'},
            onChanged: (_) => setState(() {}),
          ),
        ],
      ],
    );
  }

  /// Le haut du premier onglet : les chiffres, les livraisons, l'explication.
  List<Widget> _stockTop(
    StockAnalysis analysis,
    List<Map<String, dynamic>> sites,
    List<Map<String, dynamic>> all,
  ) {
    final deliveries = StockAnalysis.deliveries(sites);
    final late = deliveries
        .where((row) => ((row['late_days'] as num?) ?? 0) > 0)
        .length;
    int count(String status) =>
        all.where((row) => row['status'] == status).length;
    Widget card(
      String label,
      String status,
      String note, {
      bool alert = false,
    }) => DashboardKpi(
      label: tr(label),
      value: '${count(status)}',
      note: tr(note),
      alert: alert && count(status) > 0,
      onTap: () => setState(() => _status = status),
    );
    final inStock = all
        .where((row) => ((row['stock'] as num?) ?? 0) > 0)
        .length;
    return [
      DashboardKpiGrid(
        children: [
          card(
            'Produits en rupture',
            'stockout',
            'Produits remis, plus rien en stock',
            alert: true,
          ),
          card(
            'Pré-ruptures',
            'low',
            'Le stock finira avant la livraison',
            alert: true,
          ),
          DashboardKpi(
            label: tr('Livraisons en retard'),
            value: '$late',
            note: tr('Commandes toujours attendues'),
            alert: late > 0,
          ),
          card('Surstocks', 'overstock', 'Plus de stock que nécessaire'),
        ],
      ),
      if (deliveries.isNotEmpty) _Deliveries(rows: deliveries),
      _Help(
        '${tr('Moyenne calculée sur les mois finis :')} ${_monthNames(analysis.months)}. '
        '${tr('Les jours de rupture sont comptés sur les mêmes mois.')}'
        '${count('dormant') > 0 && inStock > 0 ? ' ${tr('Part des dormants dans les produits en stock :')} ${_quantity(count('dormant') / inStock * 100)} %.' : ''}'
        '${_months == StockAnalysisService.usual ? '' : ' ${tr('Les ruptures et les produits dormants gardent la règle des 3 mois.')}'}'
        '${_originId == null ? '' : ' ${tr('Avec ce filtre, on compte seulement les boîtes de cette origine.')} ${tr('Un produit peut donc être en rupture ici et rester disponible avec une autre origine.')}'}',
      ),
    ];
  }

  /// Les chiffres de l'onglet « Péremptions ».
  Widget _lotNumbers(List<Map<String, dynamic>> all) {
    final soon = all.where((row) => row['soon'] == true);
    final risk = all.where((row) => _atRisk(row) > 0);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: AppSpacing.md,
      children: [
        DashboardKpiGrid(
          children: [
            DashboardKpi(
              label: tr('Lots bientôt périmés'),
              value: '${soon.length}',
              note: tr('Dans les 90 prochains jours'),
              onTap: () => setState(() => _lotStatus = 'soon'),
            ),
            DashboardKpi(
              label: tr('Unités dans ces lots'),
              value: _quantity(
                soon.fold<num>(0, (sum, row) => sum + (row['quantity'] as num)),
              ),
              note: tr('Encore en stock'),
            ),
            DashboardKpi(
              label: tr('Lots à risque'),
              value: '${risk.length}',
              note: tr('Trop de stock pour la date'),
              alert: risk.isNotEmpty,
              onTap: () => setState(() => _lotStatus = 'risk'),
            ),
            DashboardKpi(
              label: tr('Unités à risque'),
              value: _quantity(
                risk.fold<num>(0, (sum, row) => sum + _atRisk(row)),
              ),
              note: tr('Sans doute pas utilisées à temps'),
              alert: risk.isNotEmpty,
            ),
          ],
        ),
        _Help(
          tr(
            'Le lot qui périme en premier est utilisé en premier. La quantité à risque est ce qui devrait rester à la date de péremption, avec la consommation moyenne d’aujourd’hui.',
          ),
        ),
      ],
    );
  }

  /// Rien à montrer : la liste est vide, ou les filtres sont trop serrés.
  Widget _nothing(bool nothingAtAll, {required bool expiries}) => AppEmptyState(
    icon: expiries
        ? Icons.event_available_outlined
        : Icons.query_stats_outlined,
    title: tr(
      nothingAtAll
          ? (expiries ? 'Aucun lot à surveiller' : 'Aucun produit à analyser')
          : (expiries ? 'Aucun lot trouvé' : 'Aucun produit trouvé'),
    ),
    description: tr(
      nothingAtAll
          ? (expiries
                ? 'Aucun lot ne périme bientôt et aucun n’est à risque.'
                : 'Les produits apparaîtront après la première entrée en stock.')
          : 'Changez ou effacez les filtres.',
    ),
  );
}

/// La quantité à risque d'un lot, zéro si on ne la connaît pas.
num _atRisk(Map<String, dynamic> row) => (row['at_risk'] as num?) ?? 0;

/// Un nombre écrit comme sur le site : « 16 380 », « 13,3 ».
String _quantity(num? value) => value == null
    ? '—'
    : reportNumber(value, decimals: (value * 10).round() % 10 == 0 ? 0 : 1);

/// Les noms des mois, dans la langue de la personne. Au-delà de trois, on
/// écrit seulement le premier et le dernier.
String _monthNames(List<String> months) {
  const french = [
    'janvier', 'février', 'mars', 'avril', 'mai', 'juin', //
    'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre',
  ];
  const english = [
    'January', 'February', 'March', 'April', 'May', 'June', //
    'July', 'August', 'September', 'October', 'November', 'December',
  ];
  final names = AppLocale.current.value.languageCode == 'en' ? english : french;
  String name(String month) =>
      '${names[int.parse(month.substring(5)) - 1]} ${month.substring(0, 4)}';
  return months.length > 3
      ? '${name(months.first)} – ${name(months.last)}'
      : months.map(name).join(', ');
}

/// La date du calcul, et un mot si Internet manque.
class _Stamp extends StatelessWidget {
  const _Stamp({required this.analysis});
  final StockAnalysis analysis;

  @override
  Widget build(BuildContext context) {
    String two(int value) => value.toString().padLeft(2, '0');
    final date = analysis.generatedAt;
    final when = date == null
        ? '—'
        : '${two(date.day)}/${two(date.month)}/${date.year} '
              '${tr('à')} ${two(date.hour)}:${two(date.minute)}';
    final offline = analysis.offline;
    final color = offline ? AppColors.warningText : AppColors.textMuted;
    return Container(
      padding: EdgeInsets.all(offline ? AppSpacing.md : 0),
      decoration: BoxDecoration(
        color: offline ? AppColors.warningSurface : null,
        borderRadius: BorderRadius.circular(AppRadius.sm),
      ),
      child: Row(
        children: [
          Icon(
            offline ? Icons.cloud_off_outlined : Icons.schedule_outlined,
            size: 18,
            color: color,
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Text(
              '${offline ? '${tr('Sans Internet')} · ' : ''}${tr('Calculé le')} $when',
              style: TextStyle(color: color, fontSize: 14),
            ),
          ),
        ],
      ),
    );
  }
}

/// Une petite explication grise.
class _Help extends StatelessWidget {
  const _Help(this.text);
  final String text;

  @override
  Widget build(BuildContext context) =>
      Text(text, style: TextStyle(fontSize: 13, color: AppColors.textMuted));
}

/// Les prochaines livraisons. Plus de trois FOSA : fermé, sauf un retard.
class _Deliveries extends StatelessWidget {
  const _Deliveries({required this.rows});
  final List<Map<String, dynamic>> rows;

  /// Le mot et la couleur de chaque état de commande.
  static const _states = <String, (String, AppBadgeVariant)>{
    'late': ('Livraison en retard', AppBadgeVariant.danger),
    'waiting': ('Commande en route', AppBadgeVariant.success),
    'planned': ('Commande prévue', AppBadgeVariant.neutral),
    'received': ('Commande arrivée', AppBadgeVariant.success),
    'unknown': ('Date de commande à renseigner', AppBadgeVariant.warning),
  };

  @override
  Widget build(BuildContext context) => Material(
    color: AppColors.surface,
    shape: RoundedRectangleBorder(
      borderRadius: BorderRadius.circular(AppRadius.lg),
      side: BorderSide(color: AppColors.border),
    ),
    clipBehavior: Clip.antiAlias,
    child: ExpansionTile(
      // Son propre nom : sinon il lit la place de la liste au lieu de savoir
      // s'il est ouvert, et la page se casse en remontant.
      key: PageStorageKey('deliveries-${rows.length}-${rows.first['site']}'),
      shape: const Border(),
      initiallyExpanded: rows.length <= 3 || _days(rows.first, 'late_days') > 0,
      title: Text(
        tr('Prochaines livraisons'),
        style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
      ),
      childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
      children: [for (final row in rows) _line(row)],
    ),
  );

  /// Un nombre de jours. Zéro s’il manque.
  static int _days(Map<String, dynamic> row, String key) =>
      (row[key] as num?)?.toInt() ?? 0;

  /// « 3 jours » ou « 1 jour ».
  static String _count(int days) => '$days ${tr(days > 1 ? 'jours' : 'jour')}';

  /// Une FOSA : son état, ses dates et ce qui manque.
  Widget _line(Map<String, dynamic> row) {
    final (label, color) = _states[row['state']] ?? _states['unknown']!;
    String? date(String key) =>
        row[key] == null ? null : reportDate('${row[key]}');
    final missing = (row['missing'] as List? ?? []).map((item) => tr('$item'));
    final late = _days(row, 'late_days');
    final overdue = _days(row, 'order_overdue_days');
    final pending = const ['waiting', 'late'].contains(row['state']);
    final lines = [
      if (row['state'] != 'planned' && date('ordered_on') != null)
        '${tr('Dernière commande :')} ${date('ordered_on')}',
      if (date('received_on') != null)
        '${tr('Arrivée le')} ${date('received_on')}',
      if (date('expected_on') != null)
        '${tr('Livraison prévue :')} ${date('expected_on')}',
      if (late > 0) '${tr('En retard de')} ${_count(late)}',
      if (!pending && date('next_order_on') != null)
        '${tr('Prochaine commande le')} ${date('next_order_on')}',
      if (overdue > 0)
        '${tr('Commande suivante à faire depuis')} ${_count(overdue)}',
      if (missing.isNotEmpty) '${tr('À renseigner :')} ${missing.join(', ')}',
    ];
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          Text(
            '${row['site'] ?? '—'}',
            style: const TextStyle(fontWeight: FontWeight.w600),
          ),
          Align(
            alignment: Alignment.centerLeft,
            child: AppBadge(label: tr(label), variant: color),
          ),
          for (final line in lines)
            Text(
              line,
              style: TextStyle(fontSize: 14, color: AppColors.textMuted),
            ),
        ],
      ),
    );
  }
}

/// La carte d'un produit ou d'un lot : le nom, les états, puis les chiffres.
class _RowCard extends StatelessWidget {
  const _RowCard({
    required this.row,
    required this.site,
    required this.badges,
    required this.facts,
    this.note,
  });

  final Map<String, dynamic> row;

  /// Le nom de la FOSA, seulement s'il y en a plusieurs à l'écran.
  final String? site;
  final List<Widget> badges;
  final String? note;

  /// Un nom à gauche, sa valeur à droite.
  final List<(String, String)> facts;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(14),
    decoration: BoxDecoration(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(AppRadius.lg),
      border: Border.all(color: AppColors.border),
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        Text(
          '${row['product']}',
          style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
        ),
        Text(
          ['${row['code']}', ?site].join(' · '),
          style: TextStyle(fontSize: 13, color: AppColors.textMuted),
        ),
        Wrap(spacing: 8, runSpacing: 6, children: badges),
        if (note != null)
          Text(
            note!,
            style: TextStyle(fontSize: 13, color: AppColors.textMuted),
          ),
        for (final (label, value) in facts)
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Text(
                  tr(label),
                  style: TextStyle(fontSize: 14, color: AppColors.textMuted),
                ),
              ),
              const SizedBox(width: AppSpacing.md),
              Text(value, style: const TextStyle(fontWeight: FontWeight.w600)),
            ],
          ),
      ],
    ),
  );
}

/// Un produit : sa moyenne, son stock, ce qu'il faut commander.
class _ProductCard extends StatelessWidget {
  const _ProductCard({
    required this.row,
    required this.months,
    required this.site,
  });
  final Map<String, dynamic> row;

  /// Le nombre de mois de la période choisie.
  final int months;
  final String? site;

  static const _colors = <String, AppBadgeVariant>{
    'stockout': AppBadgeVariant.danger,
    'low': AppBadgeVariant.danger,
    'overstock': AppBadgeVariant.info,
    'dormant': AppBadgeVariant.info,
    'ok': AppBadgeVariant.success,
  };

  @override
  Widget build(BuildContext context) {
    final average = row['average'] as num?;
    final used = (row['months'] as num?)?.toInt() ?? 0;
    final days = (row['since_days'] as num?)?.toInt() ?? 0;
    return _RowCard(
      row: row,
      site: site,
      badges: [
        AppBadge(
          label: tr(analysisStatuses[row['status']] ?? '${row['status']}'),
          variant: _colors[row['status']] ?? AppBadgeVariant.neutral,
          icon: row['status'] == 'low' ? Icons.warning_amber_rounded : null,
        ),
      ],
      note: row['since'] == null
          ? null
          : '${tr('Depuis le')} ${reportDate('${row['since']}')}'
                '${days > 0 ? ' · ${_Deliveries._count(days)}' : ''}',
      facts: [
        (
          'Consommation moyenne par mois',
          average == null
              ? '—'
              : '${reportNumber(average, decimals: average < 10 && average % 1 != 0 ? 1 : 0)}'
                    '${used < months ? ' (${tr('$used mois')})' : ''}',
        ),
        ('Stock utilisable', _quantity(row['stock'] as num?)),
        ('Mois de stock', _quantity(row['coverage'] as num?)),
        (
          'Commande exceptionnelle',
          _quantity(row['exceptional_order'] as num?),
        ),
        ('Jours de rupture', _quantity(row['stockout_days'] as num?)),
      ],
    );
  }
}

/// Un lot : sa date, sa quantité, ce qui risque d'être perdu.
class _LotCard extends StatelessWidget {
  const _LotCard({required this.row, required this.site});
  final Map<String, dynamic> row;
  final String? site;

  @override
  Widget build(BuildContext context) {
    final usable = row['usable'] == true;
    return _RowCard(
      row: row,
      site: site,
      badges: [
        if (_atRisk(row) > 0)
          AppBadge(
            label: tr('À risque'),
            variant: AppBadgeVariant.danger,
            icon: Icons.warning_amber_rounded,
          ),
        if (row['soon'] == true)
          AppBadge(
            label: tr('Bientôt périmé'),
            variant: AppBadgeVariant.warning,
          ),
        if (!usable) AppBadge(label: tr('Mis de côté')),
      ],
      facts: [
        ('Lot', '${row['batch']}'),
        if (row['origin'] != null) ('Origine', '${row['origin']}'),
        ('Péremption', reportDate('${row['expires_on']}')),
        ('Jours restants', _quantity(row['days'] as num?)),
        ('Quantité', _quantity(row['quantity'] as num?)),
        (
          'Quantité à risque',
          row['at_risk'] == null && usable
              ? tr('Pas encore connue')
              : _quantity(row['at_risk'] as num?),
        ),
      ],
    );
  }
}
