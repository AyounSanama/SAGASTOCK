import '../../../core/localization/material.dart';
import 'package:go_router/go_router.dart';

import '../../notifications/presentation/notification_bell.dart';
import '../../../core/connectivity/connectivity_service.dart';
import '../../../core/connectivity/server_status.dart';
import '../../../core/localization/app_texts.dart';
import '../../../core/sync/refresh_after_sync.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_badge.dart';
import '../../../core/widgets/app_navigation_drawer.dart';
import '../../../core/widgets/banner_menu_button.dart';
import '../../../core/widgets/dashboard_parts.dart';
import '../../analyses/data/stock_analysis_service.dart';
import '../../analyses/presentation/stock_figures.dart';
import '../data/coordination_service.dart';

/// AM-172 — Tableau de bord mobile de la Coordination (maquette 08) : chiffres
/// réels pour les FOSA, la synchronisation et le stock (lot A5) ; jamais de
/// chiffre inventé.
class CoordinationDashboardPage extends StatefulWidget {
  const CoordinationDashboardPage({
    this.service,
    this.stock,
    this.connectivity,
    super.key,
  });

  /// Pour les tests : remplace la lecture des analyses.
  final StockAnalysisService? stock;

  final CoordinationService? service;
  final ConnectivityService? connectivity;

  @override
  State<CoordinationDashboardPage> createState() =>
      _CoordinationDashboardPageState();
}

/// Ce que « CoordinationDashboardPage » retient pendant qu'on s'en sert.
class _CoordinationDashboardPageState extends State<CoordinationDashboardPage>
    with RefreshAfterSync {
  late final CoordinationService _service =
      widget.service ?? CoordinationService();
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

  /// Charge ce que l'écran doit montrer.
  Future<void> _load() async {
    _loadStock();
    setState(() => _loading = true);
    try {
      final online = await _connectivity.hasNetwork;
      final data = await _service.dashboard();
      if (mounted) {
        setState(() {
          _online = online;
          _data = data;
        });
      }
    } catch (_) {
      // Écran vide avec message ci-dessous.
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Range la réponse en lignes.
  List<Map<String, dynamic>> _list(String key) =>
      (_data[key] as List? ?? const [])
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList(growable: false);

  @override
  Widget build(BuildContext context) {
    final mission = Map<String, dynamic>.from(
      _data['mission'] as Map? ?? const {},
    );
    final stats = Map<String, dynamic>.from(_data['stats'] as Map? ?? const {});
    return Scaffold(
      backgroundColor: AppColors.background,
      drawer: const AppNavigationDrawer(),
      body: Column(
        children: [
          Material(
            color: AppColors.sidebar,
            child: SafeArea(
              bottom: false,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
                child: Row(
                  children: [
                    const BannerMenuButton(),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Admin Coordination',
                            style: const TextStyle(
                              color: AppColors.sidebarText,
                              fontSize: 13,
                            ),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            '${mission['name'] ?? 'Tableau de bord'}',
                            style: const TextStyle(
                              color: Colors.white,
                              fontSize: 20,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                          if (_data.isNotEmpty) ...[
                            const SizedBox(height: 4),
                            Text(
                              _server == ServerState.online
                                  ? 'Données au ${dashboardStamp(_data['generated_at'])}'
                                  : '${_server.opening}, données au ${dashboardStamp(_data['generated_at'])}',
                              style: TextStyle(
                                color: _server == ServerState.online
                                    ? AppColors.sidebarSuccess
                                    : AppColors.sidebarText,
                                fontSize: 13,
                              ),
                            ),
                          ],
                        ],
                      ),
                    ),
                    const NotificationBell(onBanner: true),
                  ],
                ),
              ),
            ),
          ),
          Expanded(
            child: RefreshIndicator(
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
                          padding: EdgeInsets.all(24),
                          child: Text(
                            'Aucune donnée enregistrée sur ce téléphone. Connectez-vous à internet une première fois.',
                            textAlign: TextAlign.center,
                            style: TextStyle(color: AppColors.textMuted),
                          ),
                        ),
                      ]
                    : [
                        DashboardKpiGrid(
                          children: [
                            if (_showStock)
                              ...stockFigureCards(context, _analysis),
                            DashboardKpi(
                              label: 'FOSA validées',
                              value:
                                  '${stats['validated'] ?? 0} / ${stats['total'] ?? 0}',
                              note: '${stats['pending'] ?? 0} en attente',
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
                                onTap: () => context.go('/missions'),
                                child: Padding(
                                  padding: const EdgeInsets.symmetric(
                                    vertical: 10,
                                  ),
                                  child: Row(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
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
                        if (_showStock && _analysis != null) ...[
                          const SizedBox(height: 14),
                          DashboardPanel(
                            title: tr('Stock par projet'),
                            children: [
                              for (final project in _analysis!.projects)
                                StockFigureRow(
                                  name: '${project['name']}',
                                  projectId: '${project['id']}',
                                  sites: _analysis!.sitesOf(
                                    projectId: '${project['id']}',
                                  ),
                                ),
                            ],
                          ),
                        ],
                        const SizedBox(height: 14),
                        DashboardPanel(
                          title: 'Synchronisation des FOSA',
                          children: [
                            if (_list('facilities').isEmpty)
                              Text(
                                'Aucune FOSA validée.',
                                style: TextStyle(color: AppColors.textMuted),
                              ),
                            for (final facility in _list('facilities'))
                              Padding(
                                padding: const EdgeInsets.symmetric(
                                  vertical: 8,
                                ),
                                child: Row(
                                  children: [
                                    Expanded(
                                      child: Column(
                                        crossAxisAlignment:
                                            CrossAxisAlignment.start,
                                        children: [
                                          Text(
                                            '${facility['name']}',
                                            style: const TextStyle(
                                              fontWeight: FontWeight.w600,
                                            ),
                                          ),
                                          // Vide ou déjà dit par l'étiquette : on n'écrit rien.
                                          if (dashboardContact(
                                                facility['category'],
                                                facility['last_contact_days'],
                                              )
                                              case final line
                                              when line.isNotEmpty)
                                            Text(
                                              line,
                                              style: TextStyle(
                                                color: AppColors.textMuted,
                                                fontSize: 13,
                                              ),
                                            ),
                                        ],
                                      ),
                                    ),
                                    AppBadge(
                                      label: '${facility['sync_label']}',
                                      variant:
                                          switch (facility['sync_status']) {
                                            'ok' => AppBadgeVariant.success,
                                            'late' => AppBadgeVariant.info,
                                            'failed' || 'suspended' =>
                                              AppBadgeVariant.danger,
                                            _ => AppBadgeVariant.neutral,
                                          },
                                    ),
                                  ],
                                ),
                              ),
                          ],
                        ),
                      ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
