import '../../../core/localization/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/connectivity/connectivity_service.dart';
import '../../../core/connectivity/server_status.dart';
import '../../../core/sync/refresh_after_sync.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_badge.dart';
import '../../../core/widgets/account_actions_menu.dart';
import '../../../core/widgets/app_pagination.dart';
import '../../users/presentation/coordination_account_sheet.dart';
import '../data/coordination_service.dart';
import '../../../core/localization/app_texts.dart';

/// AM-172 — « Ma Coordination » mobile (maquettes Coordination 05 et 06) :
/// Projets, À valider, FOSA, Comptes. Mêmes règles serveur que le Web.
class CoordinationPage extends StatefulWidget {
  const CoordinationPage({
    this.organizationId,
    this.initialTab = 0,
    this.service,
    this.connectivity,
    super.key,
  });

  final String? organizationId;

  /// L'onglet à ouvrir en premier (1 : « À valider »).
  final int initialTab;
  final CoordinationService? service;
  final ConnectivityService? connectivity;

  @override
  State<CoordinationPage> createState() => _CoordinationPageState();
}

/// Ce que « CoordinationPage » retient pendant qu'on s'en sert.
class _CoordinationPageState extends State<CoordinationPage>
    with SingleTickerProviderStateMixin, RefreshAfterSync {
  late final CoordinationService _service =
      widget.service ?? CoordinationService();
  late final ConnectivityService _connectivity =
      widget.connectivity ?? ConnectivityService();
  late final TabController _tabs = TabController(
    length: 4,
    initialIndex: widget.initialTab,
    vsync: this,
  );
  Map<String, dynamic> _data = const {};
  bool _loading = true;
  bool _online = true;

  /// L'état du serveur s'il est connu, sinon celui du réseau.
  ServerState get _server =>
      ServerStatus.shared.state.value ??
      (_online ? ServerState.online : ServerState.offline);

  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    // Glisser d'un onglet à l'autre redessine l'écran (bouton « + »).
    _tabs.addListener(_onTabChanged);
    refreshWhenOnline(_load);
    _load();
  }

  @override
  void dispose() {
    _tabs.removeListener(_onTabChanged);
    _tabs.dispose();
    super.dispose();
  }

  /// L'onglet a changé : on redessine pour montrer ou cacher le bouton « + ».
  void _onTabChanged() {
    if (mounted) setState(() {});
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final online = await _connectivity.hasNetwork;
      final data = await _service.overview();
      if (!mounted) return;
      setState(() {
        _online = online;
        _data = data;
        if (data.isEmpty) {
          _error = online
              ? 'Impossible de charger votre coordination.'
              : 'Aucune donnée enregistrée sur ce téléphone. Connectez-vous à internet une première fois.';
        }
      });
    } catch (_) {
      if (mounted) {
        setState(() => _error = 'Impossible de charger votre coordination.');
      }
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

  /// Les chiffres.
  Map<String, dynamic> get _stats =>
      Map<String, dynamic>.from(_data['stats'] as Map? ?? const {});

  /// La coordination.
  Map<String, dynamic> get _mission =>
      Map<String, dynamic>.from(_data['mission'] as Map? ?? const {});

  /// Dit si la personne peut agir.
  bool get _canAct => _data['can_act'] == true;

  /// Les FOSA qui attendent.
  List<Map<String, dynamic>> get _pending => _list('facilities')
      .where((facility) => facility['validation_status'] == 'pending')
      .toList(growable: false);

  /// Fait l'action, montre le résultat, puis recharge.
  /// [action] rend vrai si le serveur a reçu la décision, faux si elle
  /// attend le réseau (gardée sur le téléphone).
  Future<void> _run(Future<bool> Function() action, String success) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      final online = await action();
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(online ? success : CoordinationService.queuedMessage),
        ),
      );
      await _load();
    } on CoordinationActionException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  /// Demande le motif.
  Future<String?> _askReason({
    required String title,
    required String help,
    required String confirm,
  }) => showDialog<String>(
    context: context,
    builder: (context) =>
        _ReasonDialog(title: title, help: help, confirm: confirm),
  );

  /// Dit non, avec un motif.
  Future<void> _refuse(Map<String, dynamic> facility) async {
    final reason = await _askReason(
      title: 'Refuser ${facility['name']}',
      help:
          'Le motif est obligatoire et sera visible par l’Admin Projet. Après correction, la FOSA reviendra en attente.',
      confirm: 'Refuser la FOSA',
    );
    if (reason == null) return;
    await _run(
      () => _service.refuseFacility('${facility['id']}', reason),
      'FOSA refusée. Le motif est visible par l’Admin Projet.',
    );
  }

  /// Met en pause, avec un motif.
  Future<void> _suspend(Map<String, dynamic> facility) async {
    final reason = await _askReason(
      title: 'Suspendre ${facility['name']}',
      help:
          'Les comptes de la FOSA perdront l’accès à PharmaCare. Le motif est obligatoire.',
      confirm: 'Suspendre la FOSA',
    );
    if (reason == null) return;
    await _run(
      () => _service.suspendFacility('${facility['id']}', reason),
      'FOSA suspendue. Ses comptes n’ont plus accès à PharmaCare.',
    );
  }

  /// Allume, éteint ou débloque un compte.
  Future<void> _accountAction(
    Map<String, dynamic> account,
    AccountAction action,
  ) {
    final id = '${account['id']}';
    return switch (action) {
      AccountAction.unlock => _run(
        () => _service.unlockAccount(id),
        'Compte débloqué. La personne peut se reconnecter.',
      ),
      AccountAction.suspend => _run(
        () => _service.setAccountActive(id, active: false),
        'Compte désactivé.',
      ),
      AccountAction.reactivate => _run(
        () => _service.setAccountActive(id, active: true),
        'Compte réactivé.',
      ),
    };
  }

  @override
  Widget build(BuildContext context) {
    final facilities = _list('facilities');
    final accounts = _list('accounts');
    return Scaffold(
      backgroundColor: AppColors.background,
      floatingActionButton: _canAct && _tabs.index == 0
          ? FloatingActionButton(
              tooltip: tr('Créer un projet / programme'),
              backgroundColor: AppColors.primaryStrong,
              foregroundColor: Colors.white,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(AppRadius.lg),
              ),
              onPressed: () => context.push('/projects?create=1'),
              child: const Icon(Icons.add),
            )
          : null,
      body: Column(
        children: [
          Material(
            color: AppColors.sidebar,
            child: SafeArea(
              bottom: false,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 14, 16, 4),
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
                          '${_mission['name'] ?? 'Ma Coordination'}',
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 20,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ],
                    ),
                  ),
                  TabBar(
                    controller: _tabs,
                    isScrollable: true,
                    tabAlignment: TabAlignment.start,
                    // Blanc sur bleu : l'orange ne se lisait pas.
                    indicatorColor: Colors.white,
                    labelColor: Colors.white,
                    labelPadding: const EdgeInsets.symmetric(horizontal: 16),
                    unselectedLabelColor: AppColors.sidebarText,
                    dividerColor: Colors.transparent,
                    onTap: (_) => setState(() {}),
                    tabs: [
                      _CountTab('Projets', _stats['projects']),
                      _CountTab('À valider', _stats['pending']),
                      _CountTab('FOSA', facilities.length),
                      _CountTab('Comptes', accounts.length),
                    ],
                  ),
                ],
              ),
            ),
          ),
          if (_server != ServerState.online && _data.isNotEmpty)
            Container(
              width: double.infinity,
              color: AppColors.infoSurface,
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
              child: Text(
                '${_server.opening} : données de la dernière synchronisation.',
                style: TextStyle(color: AppColors.infoText),
              ),
            ),
          if (_busy) const LinearProgressIndicator(minHeight: 2),
          Expanded(
            child: _loading && _data.isEmpty
                ? const Center(child: CircularProgressIndicator())
                : _error != null
                ? _Message(text: _error!, onRetry: _load)
                : TabBarView(
                    controller: _tabs,
                    children: [
                      _refreshable(_projectsTab()),
                      _refreshable(_pendingTab()),
                      _refreshable(_facilitiesTab(facilities)),
                      _refreshable(_accountsTab(accounts)),
                    ],
                  ),
          ),
        ],
      ),
    );
  }

  /// On tire vers le bas pour recharger.
  Widget _refreshable(List<Widget> children) => RefreshIndicator(
    onRefresh: _load,
    child: ListView(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
      children: children,
    ),
  );

  /// L'onglet des projets.
  List<Widget> _projectsTab() {
    final pending = _stats['pending'] as int? ?? 0;
    final projects = _list('projects');
    return [
      if (pending > 0)
        _Banner(
          text: Text.rich(
            TextSpan(
              children: [
                TextSpan(
                  text: '$pending FOSA',
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
                TextSpan(
                  text: pending > 1
                      ? ' ${tr('attendent votre validation.')}'
                      : ' ${tr('attend votre validation.')}',
                ),
              ],
            ),
          ),
          action: 'Voir',
          onAction: () => setState(() => _tabs.animateTo(1)),
        ),
      if (projects.isEmpty)
        const _Message(
          text: 'Aucun projet ni programme dans cette coordination.',
        ),
      AppPagedList(
        name: 'coordination-projects',
        items: projects,
        builder: (project) => _Card(
          // Toucher un projet ouvre « Configuration des projets » : Voir,
          // Modifier, Configuration médicale (défaut vu au téléphone le 22/12/2026).
          onTap: () => context.go('/projects'),
          children: [
            _TitleRow(
              title: '${project['code']}',
              badge: AppBadge(
                label: '${project['status_label'] ?? ''}',
                variant: switch (project['status']) {
                  'active' => AppBadgeVariant.success,
                  'draft' => AppBadgeVariant.info,
                  'suspended' => AppBadgeVariant.danger,
                  _ => AppBadgeVariant.neutral,
                },
              ),
            ),
            const SizedBox(height: 4),
            Text('${project['name']}'),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              runSpacing: 6,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                _Chip(
                  '${project['type_label'] ?? 'Projet bailleur'}',
                  brand: project['type'] == 'national_program',
                ),
                if (project['donor_name'] != null)
                  Text(
                    '${project['donor_name']}',
                    style: TextStyle(color: AppColors.textMuted),
                  ),
              ],
            ),
            const SizedBox(height: 8),
            _Muted('Admin Projet : ${project['admin_name'] ?? 'Non attribué'}'),
            _Muted(
              'FOSA validées / en attente : ${project['validated_facilities_count'] ?? 0} / ${project['pending_facilities_count'] ?? 0}',
            ),
          ],
        ),
      ),
    ];
  }

  /// L'onglet « À valider ».
  List<Widget> _pendingTab() => [
    const _Muted(CoordinationService.offlineMessage),
    const SizedBox(height: 10),
    if (_pending.isEmpty)
      const _Message(text: 'Aucune FOSA n’attend votre validation.'),
    for (final facility in _pending)
      _Card(
        children: [
          _TitleRow(
            title: '${facility['name']}',
            badge: const AppBadge(
              label: 'En attente',
              variant: AppBadgeVariant.info,
            ),
          ),
          const SizedBox(height: 6),
          _Muted(
            'Projet ${_projectCodes(facility)}, déclarée${facility['declared_by'] != null ? ' par ${facility['declared_by']}' : ''} le ${_date(facility['created_at'])}',
          ),
          _Muted(
            [
              facility['category'],
              facility['care_level'],
            ].where((value) => value != null).join(', '),
          ),
          _Muted(
            'Liste Standard générée : ${facility['standard_list_count'] ?? 0} produits',
          ),
          if (_canAct) ...[
            const SizedBox(height: 12),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton(
                    style: OutlinedButton.styleFrom(
                      foregroundColor: AppColors.dangerText,
                      side: BorderSide(color: AppColors.dangerText),
                      minimumSize: const Size.fromHeight(46),
                    ),
                    onPressed: _busy ? null : () => _refuse(facility),
                    child: const Text('Refuser'),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: FilledButton.icon(
                    style: FilledButton.styleFrom(
                      backgroundColor: AppColors.primaryStrong,
                      minimumSize: const Size.fromHeight(46),
                    ),
                    onPressed: _busy
                        ? null
                        : () => _run(
                            () =>
                                _service.validateFacility('${facility['id']}'),
                            'FOSA validée. L’Admin Projet peut créer ses comptes.',
                          ),
                    icon: const Icon(Icons.check, size: 18),
                    label: const Text('Valider'),
                  ),
                ),
              ],
            ),
          ],
          Center(
            child: TextButton(
              style: TextButton.styleFrom(foregroundColor: AppColors.textMuted),
              onPressed: () => _showDetail(facility),
              child: const Text('Voir le détail complet'),
            ),
          ),
        ],
      ),
  ];

  /// L'onglet des FOSA.
  List<Widget> _facilitiesTab(List<Map<String, dynamic>> facilities) => [
    if (facilities.isEmpty)
      const _Message(text: 'Aucune FOSA dans cette coordination.'),
    AppPagedList(
      name: 'coordination-facilities',
      items: facilities,
      builder: (facility) => _Card(
        children: [
          _TitleRow(
            title: '${facility['name']}',
            badge: _facilityBadge('${facility['validation_status']}'),
          ),
          const SizedBox(height: 4),
          _Muted(
            // La catégorie n'apparaît que si elle est connue (pas de « — » au milieu).
            [
              _projectCodes(facility),
              if (facility['category'] != null) '${facility['category']}',
              _accountCount(facility),
            ].join(' · '),
          ),
          if (facility['refusal_reason'] != null &&
              facility['validation_status'] == 'refused')
            _Muted('Motif du refus : ${facility['refusal_reason']}'),
          if (facility['suspension_reason'] != null &&
              facility['validation_status'] == 'suspended')
            _Muted('Motif de la suspension : ${facility['suspension_reason']}'),
          for (final account in _accounts(facility))
            _AccountRow(
              account: account,
              // Sans identifiant, on montre l'adresse e-mail (jamais « null »).
              subtitle:
                  '${account['role']} · ${account['username'] ?? account['email'] ?? '—'}',
              onAction: _canAct && !_busy
                  ? (action) => _accountAction(account, action)
                  : null,
            ),
          if (_canAct) ...[
            const SizedBox(height: 8),
            Align(
              alignment: Alignment.centerRight,
              child: switch (facility['validation_status']) {
                'validated' => OutlinedButton(
                  style: OutlinedButton.styleFrom(
                    foregroundColor: AppColors.dangerText,
                    side: BorderSide(color: AppColors.dangerText),
                  ),
                  onPressed: _busy ? null : () => _suspend(facility),
                  child: const Text('Suspendre la FOSA'),
                ),
                'suspended' => OutlinedButton(
                  onPressed: _busy
                      ? null
                      : () => _run(
                          () =>
                              _service.reactivateFacility('${facility['id']}'),
                          'FOSA réactivée.',
                        ),
                  child: const Text('Réactiver la FOSA'),
                ),
                'pending' => TextButton(
                  onPressed: () => setState(() => _tabs.animateTo(1)),
                  child: const Text('Voir dans « À valider »'),
                ),
                _ => const SizedBox.shrink(),
              },
            ),
          ],
        ],
      ),
    ),
  ];

  /// L'onglet des comptes.
  List<Widget> _accountsTab(List<Map<String, dynamic>> accounts) => [
    const _Muted(
      'Vous pouvez créer des comptes Admin Projet et Coordination (lecture seule). Les comptes FOSA sont créés par les Admin Projet.',
    ),
    if (_canAct && widget.organizationId != null && _mission['id'] != null) ...[
      const SizedBox(height: 10),
      Align(
        alignment: Alignment.centerLeft,
        child: FilledButton.icon(
          style: FilledButton.styleFrom(
            backgroundColor: AppColors.primaryStrong,
          ),
          onPressed: () async {
            final created = await openCoordinationAccountSheet(
              context,
              organizationId: widget.organizationId!,
              missionId: '${_mission['id']}',
            );
            if (created) await _load();
          },
          icon: const Icon(Icons.person_add_alt_1_outlined, size: 18),
          label: const Text('Créer un compte'),
        ),
      ),
    ],
    const SizedBox(height: 12),
    if (accounts.isEmpty) const _Message(text: 'Aucun compte de coordination.'),
    AppPagedList(
      name: 'coordination-accounts',
      items: accounts,
      builder: (account) => _Card(
        children: [
          _AccountRow(
            account: account,
            title: true,
            subtitle:
                '${account['role']}\n${account['email'] ?? account['username']}',
            onAction: _canAct && !_busy
                ? (action) => _accountAction(account, action)
                : null,
          ),
        ],
      ),
    ),
  ];

  /// Ouvre la fiche.
  void _showDetail(Map<String, dynamic> facility) => showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (context) => DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.75,
      builder: (context, controller) => ListView(
        controller: controller,
        padding: const EdgeInsets.fromLTRB(20, 0, 20, 32),
        children: [
          Text(
            '${facility['name']}',
            style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: 4),
          _Muted(
            'Projet ${_projectCodes(facility)}, déclarée${facility['declared_by'] != null ? ' par ${facility['declared_by']}' : ''} le ${_date(facility['created_at'])}',
          ),
          const _Section('Détails de la FOSA'),
          _Line('Code', facility['code']),
          _Line('Catégorie', facility['category']),
          _Line('Niveau de soins', facility['care_level']),
          _Line(
            'Localisation',
            [
              facility['locality'],
              facility['district'],
              facility['region'],
            ].where((value) => value != null && '$value'.isNotEmpty).join(', '),
          ),
          const _Section('Paramètres d’approvisionnement'),
          _Line(
            'Périodicité de commande',
            '${facility['order_period_months'] ?? '—'} mois',
          ),
          _Line(
            'Délai de livraison',
            '${facility['delivery_lead_time_months'] ?? '—'} mois',
          ),
          _Line(
            'Stock de sécurité',
            '${_months(facility['safety_stock_months'])} mois',
          ),
          const _Section('Population cible'),
          _ChipWrap(
            (facility['target_populations'] as List? ?? const []).map(
              (e) => '$e',
            ),
          ),
          const _Section('Pathologies et activités'),
          _ChipWrap(
            (facility['pathologies'] as List? ?? const []).map((e) => '$e'),
          ),
          const SizedBox(height: 12),
          _Muted(
            'Liste Standard générée : ${facility['standard_list_count'] ?? 0} produits',
          ),
        ],
      ),
    ),
  );

  /// La pastille d'état de la FOSA.
  static AppBadge _facilityBadge(String status) => switch (status) {
    'pending' => const AppBadge(
      label: 'En attente',
      variant: AppBadgeVariant.info,
    ),
    'validated' => const AppBadge(
      label: 'Validée',
      variant: AppBadgeVariant.success,
    ),
    'refused' => const AppBadge(
      label: 'Refusée',
      variant: AppBadgeVariant.danger,
    ),
    'suspended' => const AppBadge(
      label: 'Suspendue',
      variant: AppBadgeVariant.danger,
    ),
    _ => AppBadge(label: status),
  };

  /// Les comptes.
  static List<Map<String, dynamic>> _accounts(Map<String, dynamic> facility) =>
      (facility['accounts'] as List? ?? const [])
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList(growable: false);

  /// Combien de comptes.
  static String _accountCount(Map<String, dynamic> facility) {
    final count = _accounts(facility).length;
    return count == 0 ? 'Aucun compte' : '$count compte${count > 1 ? 's' : ''}';
  }

  /// Les codes des projets.
  static String _projectCodes(Map<String, dynamic> facility) {
    final codes = (facility['projects'] as List? ?? const [])
        .whereType<Map>()
        .map((project) => '${project['code']}')
        .join(', ');
    return codes.isEmpty ? '—' : codes;
  }

  /// Écrit une date.
  static String _date(Object? value) {
    final date = DateTime.tryParse('${value ?? ''}')?.toLocal();
    if (date == null) return '—';
    String two(int n) => n.toString().padLeft(2, '0');
    return '${two(date.day)}/${two(date.month)}/${date.year}';
  }

  /// Écrit un nombre de mois.
  static String _months(Object? value) {
    final number = num.tryParse('${value ?? ''}');
    if (number == null) return '—';
    return number == number.roundToDouble()
        ? '${number.round()}'
        : number.toString().replaceAll('.', ',');
  }
}

/// Un onglet avec un nombre.
class _CountTab extends StatelessWidget {
  const _CountTab(this.label, this.count);
  final String label;
  final Object? count;

  @override
  Widget build(BuildContext context) => Tab(
    child: Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(label, style: const TextStyle(fontWeight: FontWeight.w600)),
        const SizedBox(width: 6),
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 1),
          decoration: BoxDecoration(
            color: AppColors.surface,
            borderRadius: BorderRadius.circular(AppRadius.pill),
          ),
          child: Text(
            '${count ?? 0}',
            style: TextStyle(
              color: AppColors.text,
              fontSize: 12,
              fontWeight: FontWeight.w700,
            ),
          ),
        ),
      ],
    ),
  );
}

/// La fenêtre qui demande le motif.
class _ReasonDialog extends StatefulWidget {
  const _ReasonDialog({
    required this.title,
    required this.help,
    required this.confirm,
  });
  final String title;
  final String help;
  final String confirm;

  @override
  State<_ReasonDialog> createState() => _ReasonDialogState();
}

/// Ce que « _ReasonDialog » retient pendant qu'on s'en sert.
class _ReasonDialogState extends State<_ReasonDialog> {
  final _controller = TextEditingController();
  String? _error;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: Text(widget.title),
    content: Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(widget.help),
        const SizedBox(height: 12),
        TextField(
          controller: _controller,
          maxLines: 3,
          maxLength: 1000,
          decoration: InputDecoration(labelText: 'Motif *', errorText: _error),
        ),
      ],
    ),
    actions: [
      TextButton(
        onPressed: () => Navigator.pop(context),
        child: const Text('Annuler'),
      ),
      FilledButton(
        style: FilledButton.styleFrom(
          backgroundColor: AppColors.fill(AppColors.dangerText),
        ),
        onPressed: () {
          final reason = _controller.text.trim();
          if (reason.length < 5) {
            setState(
              () => _error = 'Le motif doit contenir au moins 5 caractères.',
            );
            return;
          }
          Navigator.pop(context, reason);
        },
        child: Text(widget.confirm),
      ),
    ],
  );
}

/// Une carte.
class _Card extends StatelessWidget {
  const _Card({required this.children, this.onTap});
  final List<Widget> children;

  /// Ce qui se passe quand on touche la carte (rien si nul).
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 12),
    child: Material(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(AppRadius.lg),
      child: InkWell(
        borderRadius: BorderRadius.circular(AppRadius.lg),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.lg),
            border: Border.all(color: AppColors.border),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: children,
          ),
        ),
      ),
    ),
  );
}

/// Le titre et ce qui va à côté.
class _TitleRow extends StatelessWidget {
  const _TitleRow({required this.title, required this.badge});
  final String title;
  final Widget badge;

  @override
  Widget build(BuildContext context) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Expanded(
        child: Text(
          title,
          style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
        ),
      ),
      const SizedBox(width: 8),
      badge,
    ],
  );
}

/// La ligne d'un compte.
class _AccountRow extends StatelessWidget {
  const _AccountRow({
    required this.account,
    required this.subtitle,
    this.onAction,
    this.title = false,
  });
  final Map<String, dynamic> account;
  final String subtitle;
  final ValueChanged<AccountAction>? onAction;
  final bool title;

  @override
  Widget build(BuildContext context) {
    final status = '${account['status'] ?? ''}';
    return Padding(
      padding: EdgeInsets.only(top: title ? 0 : 10),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  '${account['name']}',
                  style: TextStyle(
                    fontWeight: title ? FontWeight.w700 : FontWeight.w600,
                  ),
                ),
                _Muted(subtitle),
                const SizedBox(height: 4),
                AppBadge(
                  label: status,
                  variant: switch (status) {
                    'Actif' => AppBadgeVariant.success,
                    'À activer' => AppBadgeVariant.info,
                    _ => AppBadgeVariant.danger,
                  },
                ),
              ],
            ),
          ),
          if (onAction != null)
            AccountActionsMenu(account: account, onSelected: onAction!),
        ],
      ),
    );
  }
}

/// Un bandeau d'information.
class _Banner extends StatelessWidget {
  const _Banner({
    required this.text,
    required this.action,
    required this.onAction,
  });
  final Widget text;
  final String action;
  final VoidCallback onAction;

  @override
  Widget build(BuildContext context) => Container(
    margin: const EdgeInsets.only(bottom: 12),
    padding: const EdgeInsets.fromLTRB(14, 6, 6, 6),
    decoration: BoxDecoration(
      color: AppColors.infoSurface,
      borderRadius: BorderRadius.circular(AppRadius.md),
      border: Border.all(color: AppColors.infoSurface),
    ),
    child: Row(
      children: [
        Expanded(
          child: DefaultTextStyle.merge(
            style: TextStyle(color: AppColors.infoText),
            child: text,
          ),
        ),
        TextButton(
          onPressed: onAction,
          style: TextButton.styleFrom(foregroundColor: AppColors.infoText),
          child: Text(
            action,
            style: const TextStyle(fontWeight: FontWeight.w700),
          ),
        ),
      ],
    ),
  );
}

/// Une petite étiquette.
class _Chip extends StatelessWidget {
  const _Chip(this.label, {this.brand = false});
  final String label;
  final bool brand;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
    decoration: BoxDecoration(
      color: brand ? AppColors.primarySoft : AppColors.neutralSurface,
      borderRadius: BorderRadius.circular(AppRadius.pill),
    ),
    child: Text(
      label,
      style: TextStyle(
        fontSize: 13,
        color: brand ? AppColors.primaryText : AppColors.neutralText,
      ),
    ),
  );
}

/// Plusieurs petites étiquettes.
class _ChipWrap extends StatelessWidget {
  const _ChipWrap(this.values);
  final Iterable<String> values;

  @override
  Widget build(BuildContext context) => values.isEmpty
      ? const _Muted('—')
      : Wrap(
          spacing: 8,
          runSpacing: 6,
          children: [for (final value in values) _Chip(value, brand: true)],
        );
}

/// Une partie de la page, avec son titre.
class _Section extends StatelessWidget {
  const _Section(this.title);
  final String title;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 18, bottom: 6),
    child: Text(title, style: const TextStyle(fontWeight: FontWeight.w700)),
  );
}

/// Une ligne : un nom et sa valeur.
class _Line extends StatelessWidget {
  const _Line(this.label, this.value);
  final String label;
  final Object? value;

  @override
  Widget build(BuildContext context) {
    final text = '${value ?? ''}'.trim();
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 8),
      decoration: BoxDecoration(
        border: Border(top: BorderSide(color: AppColors.border)),
      ),
      child: Row(
        children: [
          Expanded(child: _Muted(label)),
          Flexible(
            child: Text(text.isEmpty ? '—' : text, textAlign: TextAlign.right),
          ),
        ],
      ),
    );
  }
}

/// Un texte gris, moins important.
class _Muted extends StatelessWidget {
  const _Muted(this.text);
  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 2),
    child: Text(text, style: TextStyle(color: AppColors.textMuted)),
  );
}

/// Un message au milieu de la page.
class _Message extends StatelessWidget {
  const _Message({required this.text, this.onRetry});
  final String text;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.all(24),
    child: Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(
          text,
          textAlign: TextAlign.center,
          style: TextStyle(color: AppColors.textMuted),
        ),
        if (onRetry != null) ...[
          const SizedBox(height: 12),
          OutlinedButton(onPressed: onRetry, child: const Text('Réessayer')),
        ],
      ],
    ),
  );
}
