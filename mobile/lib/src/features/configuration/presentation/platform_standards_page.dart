import '../../../core/localization/material.dart';
import '../../../core/widgets/app_date_field.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/connectivity/connectivity_service.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/app_empty_state.dart';
import '../../../core/widgets/app_kpi_card.dart';
import '../../../core/widgets/app_pagination.dart';
import '../../../core/widgets/app_search_field.dart';
import '../data/platform_configuration_service.dart';

/// Les parties de la page.
enum PlatformStandardsSection { home, assistance, history }

/// La page « Standards & Référentiels » de l'Admin Sago.
class PlatformStandardsPage extends StatefulWidget {
  const PlatformStandardsPage({
    super.key,
    this.section = PlatformStandardsSection.home,
    this.service,
  });
  final PlatformStandardsSection section;

  /// Donné seulement par les tests.
  final PlatformConfigurationService? service;
  @override
  State<PlatformStandardsPage> createState() => _PlatformStandardsPageState();
}

/// Ce que « PlatformStandardsPage » retient pendant qu'on s'en sert.
class _PlatformStandardsPageState extends State<PlatformStandardsPage> {
  late final _service = widget.service ?? PlatformConfigurationService();
  Map<String, dynamic> _home = {};
  List<Map<String, dynamic>> _items = [];
  bool _loading = true;
  String? _error;
  HistoryPage _history = (items: const [], page: 1, hasMore: false);
  bool _loadingMore = false;
  bool _offline = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      _offline = !await ConnectivityService().hasNetwork;
      if (widget.section == PlatformStandardsSection.home) {
        _home = await _service.home();
      } else if (widget.section == PlatformStandardsSection.assistance) {
        _items = await _service.organizations();
      } else {
        _history = await _service.history();
      }
    } catch (_) {
      _error = 'Impossible de charger les données. Vérifiez la connexion.';
    }
    if (mounted) setState(() => _loading = false);
  }

  /// « Voir plus » : ajoute les changements suivants à la liste.
  Future<void> _loadMore() async {
    setState(() => _loadingMore = true);
    try {
      _history = await _service.moreHistory(_history);
    } catch (_) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text(
              'Impossible de charger la suite. Vérifiez la connexion, puis réessayez.',
            ),
          ),
        );
      }
    }
    if (mounted) setState(() => _loadingMore = false);
  }

  /// Le titre de la page.
  String get _title => switch (widget.section) {
    PlatformStandardsSection.home => 'Standards & Référentiels',
    PlatformStandardsSection.assistance => 'Assistance aux organisations',
    PlatformStandardsSection.history => 'Historique',
  };

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(_title)),
    body: RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_offline && !_loading)
            Container(
              margin: const EdgeInsets.only(bottom: 12),
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: AppTheme.orange.withValues(alpha: .1),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Row(
                children: [
                  Icon(Icons.cloud_off_outlined, color: AppTheme.orange),
                  SizedBox(width: 9),
                  Expanded(
                    child: Text(
                      'Hors connexion — données de la dernière synchronisation.',
                      style: TextStyle(fontWeight: FontWeight.w700),
                    ),
                  ),
                ],
              ),
            ),
          if (_loading)
            const Padding(
              padding: EdgeInsets.all(48),
              child: Center(child: CircularProgressIndicator()),
            )
          else if (_error != null)
            _Error(message: _error!, retry: _load)
          else if (widget.section == PlatformStandardsSection.home)
            _Home(data: _home)
          else if (widget.section == PlatformStandardsSection.assistance)
            _Assistance(
              items: _items,
              onSearch: (value) async {
                _items = await _service.organizations(search: value);
                if (mounted) setState(() {});
              },
            )
          else ...[
            _History(items: _history.items),
            if (_loadingMore)
              const Center(child: CircularProgressIndicator())
            else if (_history.hasMore)
              AppButton.text(label: 'Voir plus', onPressed: _loadMore),
          ],
        ],
      ),
    ),
  );
}

/// L'accueil de cette page.
class _Home extends StatelessWidget {
  const _Home({required this.data});
  final Map<String, dynamic> data;
  @override
  Widget build(BuildContext context) {
    final stats = Map<String, dynamic>.from(data['stats'] as Map? ?? {});
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text(
          'Standards & Référentiels',
          style: TextStyle(fontSize: 22, fontWeight: FontWeight.w800),
        ),
        const SizedBox(height: 4),
        Text(
          'Assistance et traçabilité des configurations.',
          style: TextStyle(color: AppTheme.muted),
        ),
        const SizedBox(height: 18),
        // Deux cartes par ligne sur téléphone, quatre sur tablette.
        LayoutBuilder(
          builder: (context, constraints) => GridView(
            gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
              crossAxisCount: constraints.maxWidth >= 700 ? 4 : 2,
              mainAxisSpacing: 10,
              crossAxisSpacing: 10,
              mainAxisExtent: AppKpiCard.heightFor(context),
            ),
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            children: [
              AppKpiCard(
                label: 'Organisations',
                value: '${stats['organizations'] ?? 0}',
                icon: Icons.domain_outlined,
                tone: AppKpiTone.blue,
              ),
              AppKpiCard(
                label: 'Actives',
                value: '${stats['active'] ?? 0}',
                icon: Icons.verified_user_outlined,
                tone: AppKpiTone.green,
              ),
              AppKpiCard(
                label: 'Interventions',
                value: '${stats['interventions'] ?? 0}',
                icon: Icons.history,
                tone: AppKpiTone.blue,
              ),
              AppKpiCard(
                label: 'En attente',
                value: '${stats['pending'] ?? 0}',
                icon: Icons.sync,
                tone: AppKpiTone.orange,
              ),
            ],
          ),
        ),
        const SizedBox(height: 14),
        _ActionCard(
          icon: Icons.domain_outlined,
          title: 'Assistance aux organisations',
          text: 'Configurez uniquement les paramètres de plateforme autorisés.',
          color: AppTheme.orange,
          onTap: () => context.go('/standards/assistance'),
        ),
        _ActionCard(
          icon: Icons.history,
          title: 'Historique des interventions',
          text: 'Consultez les versions, auteurs et états de synchronisation.',
          color: AppTheme.blue,
          onTap: () => context.go('/standards/history'),
        ),
      ],
    );
  }
}

/// Une carte avec un bouton.
class _ActionCard extends StatelessWidget {
  const _ActionCard({
    required this.icon,
    required this.title,
    required this.text,
    required this.color,
    required this.onTap,
  });
  final IconData icon;
  final String title;
  final String text;
  final Color color;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 10),
    child: InkWell(
      borderRadius: BorderRadius.circular(12),
      onTap: onTap,
      child: AppCard(
        child: Row(
          children: [
            CircleAvatar(
              backgroundColor: color.withValues(alpha: .1),
              foregroundColor: color,
              child: Icon(icon),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: const TextStyle(fontWeight: FontWeight.w800),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    text,
                    style: TextStyle(color: AppTheme.muted, fontSize: 12),
                  ),
                ],
              ),
            ),
            Icon(Icons.arrow_forward, color: color),
          ],
        ),
      ),
    ),
  );
}

/// La liste des organisations à aider.
class _Assistance extends StatelessWidget {
  const _Assistance({required this.items, required this.onSearch});
  final List<Map<String, dynamic>> items;
  final ValueChanged<String> onSearch;
  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(
        'Périmètre protégé',
        style: TextStyle(fontWeight: FontWeight.w800, color: AppTheme.purple),
      ),
      Text(
        'Aucune donnée métier n’est accessible.',
        style: TextStyle(color: AppTheme.muted, fontSize: 12),
      ),
      const SizedBox(height: 14),
      AppSearchField(
        hint: 'Rechercher une organisation…',
        source: 'organizations',
        options: () => items.map((org) => '${org['name']}'),
        onSubmitted: onSearch,
      ),
      const SizedBox(height: 14),
      if (items.isEmpty)
        const AppEmptyState(
          icon: Icons.domain_disabled_outlined,
          title: 'Aucune organisation',
          description: 'Aucune organisation ne correspond à votre recherche.',
        )
      else
        AppPagedList(
          name: 'assistance',
          items: items,
          builder: (org) => Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: AppCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          '${org['name']}',
                          style: const TextStyle(fontWeight: FontWeight.w800),
                        ),
                      ),
                      _Status(active: org['is_active'] == true),
                    ],
                  ),
                  const SizedBox(height: 5),
                  Text(
                    '${org['access_type'] == 'multi_country' ? 'Multipays' : 'Unipays'} · ${org['code']}',
                    style: TextStyle(color: AppTheme.muted, fontSize: 12),
                  ),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          'Configuration ${org['configuration_version'] == null ? 'Aucune' : 'v${org['configuration_version']}'}',
                          style: const TextStyle(
                            fontWeight: FontWeight.w700,
                            fontSize: 12,
                          ),
                        ),
                      ),
                      FilledButton(
                        onPressed: () =>
                            context.push('/standards/assistance/${org['id']}'),
                        child: const Text('Accompagner'),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
        ),
    ],
  );
}

/// La liste des changements déjà faits.
class _History extends StatelessWidget {
  const _History({required this.items});
  final List<Map<String, dynamic>> items;
  @override
  Widget build(BuildContext context) => Column(
    children: [
      if (items.isEmpty)
        const AppEmptyState(
          icon: Icons.history,
          title: 'Aucune intervention',
          description: 'Les interventions apparaîtront ici.',
        )
      else
        ...items.map(
          (item) => Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: AppCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          '${item['organization'] ?? 'Organisation'}',
                          style: const TextStyle(fontWeight: FontWeight.w800),
                        ),
                      ),
                      _SyncStatus(status: '${item['status']}'),
                    ],
                  ),
                  const SizedBox(height: 5),
                  Text(
                    '${item['category_label']} · ${item['version']}',
                    style: TextStyle(color: AppTheme.muted, fontSize: 12),
                  ),
                  const SizedBox(height: 7),
                  Text(
                    '${item['author']} · ${frenchDateText(item['created_at'])}',
                    style: const TextStyle(fontSize: 12),
                  ),
                ],
              ),
            ),
          ),
        ),
    ],
  );
}

/// L'état, écrit dans une pastille.
class _Status extends StatelessWidget {
  const _Status({required this.active});
  final bool active;
  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 5),
    decoration: BoxDecoration(
      color: (active ? AppTheme.green : AppTheme.gray).withValues(alpha: .1),
      borderRadius: BorderRadius.circular(8),
    ),
    child: Text(
      active ? 'Active' : 'Inactive',
      style: TextStyle(
        color: active ? AppTheme.green : AppTheme.gray,
        fontWeight: FontWeight.w700,
        fontSize: 12,
      ),
    ),
  );
}

/// Dit si les appareils ont reçu les réglages.
class _SyncStatus extends StatelessWidget {
  const _SyncStatus({required this.status});
  final String status;
  @override
  Widget build(BuildContext context) {
    final color = status == 'synced'
        ? AppTheme.green
        : status == 'error'
        ? AppColors.dangerText
        : AppColors.infoText;
    final label = status == 'synced'
        ? 'Synchronisée'
        : status == 'error'
        ? 'Échec'
        : 'En attente';
    return Container(
      padding: const EdgeInsets.all(6),
      decoration: BoxDecoration(
        color: color.withValues(alpha: .1),
        borderRadius: BorderRadius.circular(7),
      ),
      child: Text(
        label,
        style: TextStyle(
          color: color,
          fontSize: 12,
          fontWeight: FontWeight.w700,
        ),
      ),
    );
  }
}

/// Le message quand la page ne se charge pas.
class _Error extends StatelessWidget {
  const _Error({required this.message, required this.retry});
  final String message;
  final VoidCallback retry;
  @override
  Widget build(BuildContext context) => AppCard(
    child: Column(
      children: [
        Icon(Icons.cloud_off, color: AppTheme.red),
        const SizedBox(height: 8),
        Text(message),
        TextButton(onPressed: retry, child: const Text('Réessayer')),
      ],
    ),
  );
}
