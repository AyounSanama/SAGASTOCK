import '../../../core/localization/material.dart';
import 'package:go_router/go_router.dart';

import '../../notifications/presentation/notification_bell.dart';
import '../../../core/access/session_scope.dart';
import '../../../core/connectivity/connectivity_service.dart';
import '../../../core/connectivity/server_status.dart';
import '../../../core/localization/app_texts.dart';
import '../../../core/sync/refresh_after_sync.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_badge.dart';
import '../../../core/widgets/app_banner_bar.dart';
import '../../../core/widgets/app_navigation_drawer.dart';
import '../../../core/widgets/banner_menu_button.dart';
import '../../../core/widgets/dashboard_parts.dart';
import '../../auth/data/auth_service.dart';
import '../../analyses/data/stock_analysis_service.dart';
import '../../analyses/presentation/stock_figures.dart';
import '../data/organization_service.dart';

/// Tableau de bord de l'Admin Projet (maquette Admin Projet 05) : FOSA,
/// synchronisation, comptes et Liste standard. Mêmes chiffres que le site.
class ProjectDashboardPage extends StatefulWidget {
  const ProjectDashboardPage({
    this.load,
    this.stock,
    this.connectivity,
    super.key,
  });

  /// Pour les tests : remplace la lecture des analyses.
  final StockAnalysisService? stock;

  /// Pour les tests : remplace la lecture des données.
  final Future<Map<String, dynamic>> Function()? load;
  final ConnectivityService? connectivity;

  @override
  State<ProjectDashboardPage> createState() => _ProjectDashboardPageState();
}

/// Ce que « ProjectDashboardPage » retient pendant qu'on s'en sert.
class _ProjectDashboardPageState extends State<ProjectDashboardPage>
    with RefreshAfterSync {
  late final StockAnalysisService _stock =
      widget.stock ?? StockAnalysisService();
  late final ConnectivityService _connectivity =
      widget.connectivity ?? ConnectivityService();
  Map<String, dynamic> _data = const {};
  bool _online = true;

  /// L'état du serveur s'il est connu, sinon celui du réseau.
  ServerState get _server =>
      ServerStatus.shared.state.value ??
      (_online ? ServerState.online : ServerState.offline);

  bool _loading = true;

  /// Les chiffres du stock (rien tant qu'ils ne sont pas arrivés).
  StockAnalysis? _analysis;

  /// Faux si le droit de voir les rapports est éteint : pas de chiffres.
  bool _showStock = false;

  /// Lit les chiffres du stock à part : l'accueil ne les attend pas.
  Future<void> _loadStock() async {
    try {
      final allowed = await _stock.allowed();
      if (mounted) setState(() => _showStock = allowed);
      if (!allowed) return;
      final analysis = await _stock.load();
      if (mounted) setState(() => _analysis = analysis);
    } catch (_) {
      // Pas de réponse : les cartes gardent ce qu'elles montraient.
    }
  }

  @override
  void initState() {
    super.initState();
    refreshWhenStockMoves(_load);
    refreshWhenOnline(_load);
    _load();
  }

  /// Lit le tableau de bord du projet de la personne connectée.
  Future<Map<String, dynamic>> _read() async {
    final user = await AuthService().cachedUser();
    return OrganizationService().projectDashboard(
      projectId: SessionScope.projectId(user),
      organizationId: SessionScope.organizationId(user),
    );
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load() async {
    _loadStock();
    setState(() => _loading = true);
    try {
      final online = await _connectivity.hasNetwork;
      final data = await (widget.load ?? _read)();
      if (mounted) {
        setState(() {
          _online = online;
          _data = data;
        });
      }
    } catch (_) {
      // Écran vide avec un message ci-dessous.
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Range une partie de la réponse en lignes.
  List<Map<String, dynamic>> _list(String key) =>
      (_data[key] as List? ?? const [])
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList(growable: false);

  @override
  Widget build(BuildContext context) {
    final project = Map<String, dynamic>.from(
      _data['project'] as Map? ?? const {},
    );
    final stats = Map<String, dynamic>.from(_data['stats'] as Map? ?? const {});
    final list = Map<String, dynamic>.from(
      _data['standard_list'] as Map? ?? const {},
    );
    return Scaffold(
      backgroundColor: AppColors.background,
      drawer: AppNavigationDrawer.forPage(context),
      appBar: AppBannerBar(
        leading: const BannerMenuButton(),
        actions: const [NotificationBell(onBanner: true)],
        overline: 'Admin Projet',
        title: '${project['name'] ?? 'Tableau de bord'}',
        subtitle: _data.isEmpty
            ? null
            : _server == ServerState.online
            ? 'Données au ${dashboardStamp(_data['generated_at'])}'
            : '${_server.opening}, données au ${dashboardStamp(_data['generated_at'])}',
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
          children: _loading && _data.isEmpty
              ? const [
                  Padding(
                    padding: EdgeInsets.all(32),
                    child: Center(child: CircularProgressIndicator()),
                  ),
                ]
              : _data.isEmpty
              ? [
                  Padding(
                    padding: const EdgeInsets.all(24),
                    child: Column(
                      children: [
                        Text(
                          'Aucune donnée enregistrée sur ce téléphone. Connectez-vous à internet une première fois.',
                          textAlign: TextAlign.center,
                          style: TextStyle(color: AppColors.textMuted),
                        ),
                        TextButton(
                          onPressed: _load,
                          child: const Text('Réessayer'),
                        ),
                      ],
                    ),
                  ),
                ]
              : [
                  DashboardKpiGrid(
                    children: [
                      if (_showStock)
                        ...stockFigureCards(
                          context,
                          _analysis,
                          projectId: '${project['id']}',
                        ),
                      DashboardKpi(
                        label: 'FOSA validées',
                        value:
                            '${stats['validated'] ?? 0} / ${stats['total'] ?? 0}',
                        note:
                            '${stats['pending'] ?? 0} en attente de la Coordination',
                      ),
                      DashboardKpi(
                        label: 'Synchronisation',
                        value: '${stats['sync_ok'] ?? 0} à jour',
                        note: '${stats['sync_problems'] ?? 0} à surveiller',
                      ),
                      DashboardKpi(
                        label: 'Comptes actifs',
                        value: '${stats['accounts_active'] ?? 0}',
                        note:
                            '${stats['accounts_to_activate'] ?? 0} jamais connecté(s)',
                      ),
                      DashboardKpi(
                        label: 'Liste standard',
                        value: '${list['products'] ?? 0}',
                        note: list['status'] == 'published'
                            ? 'produits, version ${list['version']}'
                            : 'Pas encore publiée',
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  DashboardPanel(
                    title: 'À traiter',
                    children: [
                      if (_list('todo').isEmpty)
                        Text(
                          'Rien à traiter pour le moment.',
                          style: TextStyle(color: AppColors.textMuted),
                        ),
                      for (final item in _list('todo'))
                        InkWell(
                          onTap: switch (item['action']) {
                            'facility' => () => context.go(
                              '/health-facilities',
                            ),
                            'accounts' => () => context.go('/users'),
                            'inventories' => () => context.go('/inventories'),
                            _ => null,
                          },
                          child: Padding(
                            padding: const EdgeInsets.symmetric(vertical: 10),
                            child: Row(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Container(
                                  width: 9,
                                  height: 9,
                                  margin: const EdgeInsets.only(
                                    top: 6,
                                    right: 12,
                                  ),
                                  decoration: BoxDecoration(
                                    shape: BoxShape.circle,
                                    color: item['tone'] == 'danger'
                                        ? AppColors.dangerText
                                        : AppColors.infoText,
                                  ),
                                ),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        '${item['title']}',
                                        style: const TextStyle(
                                          fontWeight: FontWeight.w700,
                                        ),
                                      ),
                                      Text(
                                        '${item['detail']}',
                                        style: TextStyle(
                                          color: AppColors.textMuted,
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ),
                    ],
                  ),
                  if (_showStock &&
                      (_analysis
                              ?.sitesOf(projectId: '${project['id']}')
                              .isNotEmpty ??
                          false)) ...[
                    const SizedBox(height: 14),
                    DashboardPanel(
                      title: tr('Stock par FOSA'),
                      children: [
                        for (final site in _analysis!.sitesOf(
                          projectId: '${project['id']}',
                        ))
                          StockFigureRow(
                            name: '${site['site']}',
                            projectId: '${project['id']}',
                            siteId: '${site['site_id']}',
                            sites: [site],
                          ),
                      ],
                    ),
                  ],
                  const SizedBox(height: 14),
                  DashboardPanel(
                    title: 'Formations sanitaires',
                    action: TextButton(
                      onPressed: () => context.go('/health-facilities'),
                      child: const Text('Gérer'),
                    ),
                    children: [
                      if (_list('facilities').isEmpty)
                        Text(
                          'Aucune FOSA déclarée.',
                          style: TextStyle(color: AppColors.textMuted),
                        ),
                      for (final facility in _list('facilities'))
                        Padding(
                          padding: const EdgeInsets.symmetric(vertical: 8),
                          child: Row(
                            children: [
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      '${facility['name']}',
                                      style: const TextStyle(
                                        fontWeight: FontWeight.w600,
                                      ),
                                    ),
                                    Text(
                                      facility['sync_status'] == 'none'
                                          ? '${facility['care_levels'] ?? facility['code']}'
                                          : dashboardContact(
                                              facility['care_levels'] ??
                                                  facility['code'],
                                              facility['last_contact_days'],
                                            ),
                                      style: TextStyle(
                                        color: AppColors.textMuted,
                                        fontSize: 13,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                              AppBadge(
                                label: facility['sync_status'] == 'none'
                                    ? '${facility['validation_label']}'
                                    : '${facility['sync_label']}',
                                variant: switch (facility['sync_status'] ==
                                        'none'
                                    ? facility['validation_status']
                                    : facility['sync_status']) {
                                  'ok' ||
                                  'validated' => AppBadgeVariant.success,
                                  'late' || 'pending' => AppBadgeVariant.info,
                                  'failed' ||
                                  'suspended' ||
                                  'refused' => AppBadgeVariant.danger,
                                  _ => AppBadgeVariant.neutral,
                                },
                              ),
                            ],
                          ),
                        ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  DashboardPanel(
                    title: 'Approvisionnement',
                    children: [
                      _Fact(
                        'Période de commande',
                        _months(project['order_period_months']),
                      ),
                      _Fact(
                        'Délai de livraison',
                        _months(project['delivery_lead_time_months']),
                      ),
                      _Fact(
                        'Stock de sécurité',
                        _months(project['safety_stock_months']),
                      ),
                    ],
                  ),
                ],
        ),
      ),
    );
  }

  /// Écrit un nombre de mois, ou un tiret.
  static String _months(Object? value) => value == null ? '—' : '$value mois';
}

/// Une ligne : un nom à gauche, sa valeur à droite.
class _Fact extends StatelessWidget {
  const _Fact(this.label, this.value);
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 6),
    child: Row(
      children: [
        Expanded(
          child: Text(label, style: TextStyle(color: AppColors.textMuted)),
        ),
        Text(value, style: const TextStyle(fontWeight: FontWeight.w600)),
      ],
    ),
  );
}
