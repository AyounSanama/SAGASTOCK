import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';
import '../../../core/data/never_loaded.dart';
import '../../../core/security/form_fields.dart';
import '../../../core/sync/refresh_after_sync.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_date_field.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../../core/widgets/app_pagination.dart';
import '../../../core/widgets/refusal_form.dart';
import '../../../core/widgets/app_navigation_drawer.dart';
import '../data/inventory_service.dart';
import '../../../core/access/application_access.dart';
import '../../auth/data/auth_service.dart';
import '../../stocks/presentation/stocks_page.dart' show frenchQuantity;
import '../../../core/widgets/app_select_field.dart';
import '../../../core/widgets/app_step_chip.dart';
import '../../stocks/data/stock_origin.dart';
import '../../../core/localization/app_texts.dart';

/// La page des inventaires.
class InventoriesPage extends StatefulWidget {
  const InventoriesPage({super.key, this.service});

  /// Pour les tests seulement : un faux service, sans réseau.
  @visibleForTesting
  final InventoryService? service;
  @override
  State<InventoriesPage> createState() => _InventoriesPageState();
}

/// Ce que « InventoriesPage » retient pendant qu'on s'en sert.
class _InventoriesPageState extends State<InventoriesPage>
    with RefreshAfterSync {
  late final service = widget.service ?? InventoryService();
  List<Map<String, dynamic>> organizations = [], inventories = [], sites = [];
  String? organizationId;
  bool loading = true;
  int pending = 0;
  String? error;

  /// Vrai si la personne peut créer et compter un inventaire. L'Utilisateur
  /// du Site regarde seulement (niveau 7 de la feuille de route : à ouvrir).
  /// L'Admin Projet et la Coordination ne comptent pas : ils valident (voir « canValidate »).
  bool canManage = false;

  /// Vrai si la personne valide ou refuse les inventaires soumis
  /// (l'Admin Projet et la Coordination, porteur, 22 et 24/12/2026).
  bool canValidate = false;
  @override
  void initState() {
    super.initState();
    // Ce qui attendait est parti : la page se met à jour, sans roue qui tourne.
    refreshAfterSync(service.waiting(), () => _load(spinner: false));
    _init();
  }

  /// Prépare l'écran.
  Future<void> _init() async {
    try {
      final user = await AuthService().cachedUser();
      // L'Admin Projet et la Coordination valident, ils ne comptent pas.
      final validatesOnly = const {
        'project_admin',
        'coordination_admin',
      }.contains('${user?['role'] ?? ''}'.toLowerCase());
      canManage =
          !validatesOnly &&
          ApplicationAccess.allows(user, 'inventories.manage');
      canValidate = ApplicationAccess.allows(user, 'inventories.validate');
      organizations = await service.organizations();
      organizationId = organizations.isEmpty
          ? null
          : '${organizations.first['id']}';
      await _load();
    } catch (_) {
      error = 'Chargement impossible.';
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load({bool spinner = true}) async {
    if (organizationId == null) return;
    if (mounted && spinner) setState(() => loading = true);
    try {
      final r = await Future.wait([
        service.inventories(organizationId!),
        // La liste des sites ne sert qu'à créer : le serveur la refuse à qui
        // ne peut pas créer, et ce refus cachait toute la page (22/12/2026).
        canManage
            ? service.sites(organizationId!)
            : Future.value(<Map<String, dynamic>>[]),
        service.pendingCount(),
      ]);
      inventories = r[0] as List<Map<String, dynamic>>;
      sites = r[1] as List<Map<String, dynamic>>;
      pending = r[2] as int;
      error = null;
    } on DioException catch (e) {
      error = e.response == null
          ? 'Mode hors connexion : données locales affichées.'
          : 'Accès impossible.';
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  /// Montre un petit message (seulement si l'écran est encore ouvert).
  void msg(String text) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text)));
  }

  /// Le message quand l'action est gardée sur le téléphone, faute d'Internet.
  static const offlineMessage =
      'Enregistré sur le téléphone, sera synchronisé.';

  /// Fait l'action, puis recharge.
  /// [fn] rend vrai si le serveur a reçu l'action, faux si elle attend sur le téléphone.
  Future<void> action(Future<bool> Function() fn, String success) async {
    try {
      final online = await fn();
      msg(online ? success : offlineMessage);
      await _load();
    } on DioException catch (e) {
      msg(
        e.response?.data is Map
            ? '${e.response?.data['message'] ?? 'Opération impossible.'}'
            : 'Opération impossible.',
      );
    }
  }

  /// Crée.
  Future<void> create() async {
    final data = await showAppFormSheet<Map<String, dynamic>>(
      context: context,
      title: 'Nouvel inventaire',
      description: 'Choisissez le site et la période de comptage.',
      builder: (_) => InventoryCreateForm(sites: sites),
    );
    if (data != null && organizationId != null) {
      // Le site choisi, pour l'afficher sur la fiche gardée hors connexion.
      final site = sites
          .where((s) => '${s['id']}' == '${data['site_id']}')
          .firstOrNull;
      await action(
        () => service.create(organizationId!, data, site: site),
        'Inventaire créé.',
      );
    }
  }

  /// Compte.
  Future<void> count(
    Map<String, dynamic> inv,
    Map<String, dynamic> line,
  ) async {
    final data = await showAppFormSheet<Map<String, dynamic>>(
      context: context,
      title: 'Comptage physique',
      description:
          '${line['product']?['name']} · lot ${batchName(line['batch'])}',
      builder: (_) => InventoryCountForm(line: line),
    );
    if (data != null) {
      await action(
        () => service.count(organizationId!, '${inv['id']}', [data]),
        'Comptage enregistré.',
      );
    }
  }

  /// Rouvre un inventaire refusé, après confirmation.
  Future<void> _reopen(Map<String, dynamic> inv) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Corriger l’inventaire ?'),
        content: const Text(
          'Les quantités déjà comptées reviennent. Le stock est gelé jusqu’à la réponse.',
        ),
        actions: [
          AppButton.cancel(onPressed: () => Navigator.pop(context, false)),
          AppButton.validate(
            label: 'Corriger',
            onPressed: () => Navigator.pop(context, true),
          ),
        ],
      ),
    );
    if (ok != true || organizationId == null) return;
    await action(
      () => service.reopen(organizationId!, '${inv['id']}'),
      'Inventaire rouvert. Corrigez ce qui est faux, puis soumettez-le.',
    );
  }

  /// Les comptages refusés, repliés : le motif, qui a refusé et ce qui avait
  /// été compté.
  Widget _refusals(List<Map<String, dynamic>> refusals) => ExpansionTile(
    key: const ValueKey('inventory-refusals'),
    tilePadding: EdgeInsets.zero,
    title: Text('Comptages refusés (${refusals.length})'),
    children: [
      for (final refusal in refusals) ...[
        Align(
          alignment: Alignment.centerLeft,
          child: Text(
            [
              frenchDateText(refusal['refused_at']),
              if (refusal['refuser'] is Map) '${refusal['refuser']['name']}',
              '${refusal['reason'] ?? '—'}',
            ].join(' · '),
            style: const TextStyle(fontWeight: FontWeight.w700),
          ),
        ),
        for (final line
            in (refusal['lines'] as List? ?? const []).whereType<Map>())
          Align(
            alignment: Alignment.centerLeft,
            child: _gapLine({
              'product': {'name': line['product']},
              'batch': {'batch_number': line['batch']},
              'theoretical_quantity': line['theoretical'],
              'physical_quantity': line['physical'],
              'justification': line['justification'],
            }),
          ),
        const SizedBox(height: 12),
      ],
    ],
  );

  /// Ouvre l'inventaire.
  Future<void> openWorkflow(Map<String, dynamic> inventory) async {
    // Le petit message du bas cacherait le bouton « Suivant ».
    ScaffoldMessenger.of(context).clearSnackBars();
    final result = await Navigator.of(context).push<_InventoryWorkflowResult>(
      MaterialPageRoute(
        builder: (_) => _InventoryWorkflow(inventory: inventory),
      ),
    );
    if (result == null || organizationId == null) return;
    await action(
      () async {
        // Vrai seulement si le serveur a tout reçu ; faux si c'est gardé sur le téléphone.
        var online = true;
        if (result.lines.isNotEmpty) {
          online = await service.count(
            organizationId!,
            '${inventory['id']}',
            result.lines,
          );
        }
        if (result.submit) {
          final submitted = await service.submit(
            organizationId!,
            '${inventory['id']}',
          );
          online = online && submitted;
        }
        return online;
      },
      result.submit
          ? 'Inventaire soumis.'
          : 'Brouillon de comptage enregistré.',
    );
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    drawer: AppNavigationDrawer.forPage(context),
    appBar: AppBar(title: const Text('Inventaires physiques')),
    floatingActionButton: !canManage
        ? null
        : AppFab(
            tooltip: tr('Nouvel inventaire'),
            onPressed: organizationId == null ? null : create,
          ),
    body: Column(
      children: [
        // Une seule organisation : on ne la répète pas (règle du porteur).
        if (organizations.length > 1)
          Padding(
            padding: const EdgeInsets.all(16),
            child: AppSelectField<String>(
              initialValue: organizationId,
              decoration: const InputDecoration(
                labelText: 'Organisation',
                prefixIcon: Icon(Icons.apartment_outlined),
              ),
              items: organizations
                  .map(
                    (o) => DropdownMenuItem(
                      value: '${o['id']}',
                      child: Text('${o['name']}'),
                    ),
                  )
                  .toList(),
              onChanged: (v) {
                organizationId = v;
                _load();
              },
            ),
          ),
        if (pending > 0)
          Container(
            margin: const EdgeInsets.symmetric(horizontal: 16),
            padding: const EdgeInsets.all(10),
            decoration: BoxDecoration(
              color: AppTheme.orangeSoft,
              borderRadius: BorderRadius.circular(12),
            ),
            child: Text('$pending action(s) en attente de synchronisation'),
          ),
        if (error != null)
          Padding(
            padding: const EdgeInsets.all(8),
            child: Text(error!, style: TextStyle(color: AppTheme.red)),
          ),
        Expanded(
          child: loading
              ? const Center(child: CircularProgressIndicator())
              : inventories.isEmpty
              ? Center(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Text(
                      NeverLoaded.text(
                        'offline_inventories_$organizationId',
                        'Aucun inventaire',
                      ),
                      textAlign: TextAlign.center,
                    ),
                  ),
                )
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    // En bas, la place du bouton « + » : il ne cache rien.
                    padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
                    children: [
                      AppPagedList(
                        name: 'inventories-$organizationId',
                        items: inventories,
                        builder: card,
                      ),
                    ],
                  ),
                ),
        ),
      ],
    ),
  );

  /// La carte d'un inventaire.
  Widget card(Map<String, dynamic> inv) {
    final lines = (inv['lines'] as List? ?? []).cast<Map<String, dynamic>>(),
        status = '${inv['status']}',
        // Une action attend déjà d'être envoyée : on ne la remet pas en file.
        waiting = InventoryService.hasPendingAction(
          inv,
        );
    return Card(
      // Un peu d'air entre deux cartes.
      margin: const EdgeInsets.only(bottom: 10),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    '${inv['reference']}',
                    style: const TextStyle(
                      fontWeight: FontWeight.w900,
                      fontSize: 17,
                    ),
                  ),
                ),
                Chip(label: Text(inventoryStatusLabel(status))),
              ],
            ),
            Text(
              '${inv['site']?['name'] ?? ''} · ${frenchDateText(inv['period_date'])}',
              style: TextStyle(color: AppTheme.muted),
            ),
            if (status == 'counting')
              Text(
                '${lines.length} lot(s) à compter',
                style: TextStyle(color: AppTheme.muted),
              ),
            if (waiting)
              Text(
                'En attente de synchronisation',
                key: const ValueKey('inventory-pending-sync'),
                style: TextStyle(
                  color: AppTheme.orange,
                  fontWeight: FontWeight.w700,
                ),
              ),
            const SizedBox(height: 8),
            if (status == 'draft' && canManage)
              AppButton.primary(
                label: 'Démarrer et geler le stock',
                icon: Icons.lock_outline,
                expanded: true,
                onPressed: waiting
                    ? null
                    : () => action(
                        () => service.start(organizationId!, '${inv['id']}'),
                        'Comptage démarré.',
                      ),
              ),
            // Une correction : on rappelle pourquoi il avait été refusé.
            if (status == 'counting' && inv['rejection_reason'] != null)
              Text(
                'Motif du refus : ${inv['rejection_reason']}',
                style: TextStyle(color: AppTheme.red),
              ),
            if (status == 'counting' &&
                lines.any((line) => line['needs_recount'] == true))
              Text(
                '${lines.where((line) => line['needs_recount'] == true).length} lot(s) à recompter : le stock a bougé.',
                key: const ValueKey('inventory-to-recount'),
                style: TextStyle(
                  color: AppTheme.orange,
                  fontWeight: FontWeight.w700,
                ),
              ),
            if (status == 'counting' && !waiting && canManage)
              AppButton.primary(
                label: 'Continuer l’inventaire',
                expanded: true,
                onPressed: () => openWorkflow(inv),
              ),
            if (status == 'submitted' && canValidate) ...[
              // Ce qui a été compté, lot par lot, pour décider en connaissance.
              for (final line in lines) _gapLine(line),
              if (inv['rejection_reason'] != null)
                Text('${inv['rejection_reason']}'),
              const SizedBox(height: 8),
              if (!waiting)
                Row(
                  children: [
                    Expanded(
                      child: AppButton.archive(
                        label: 'Refuser',
                        icon: Icons.close_rounded,
                        onPressed: () => _refuse(inv),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: AppButton.validate(
                        label: 'Valider',
                        onPressed: () => _approve(inv),
                      ),
                    ),
                  ],
                ),
            ],
            if (status == 'rejected' && inv['rejection_reason'] != null)
              Text(
                'Motif du refus : ${inv['rejection_reason']}',
                style: TextStyle(color: AppTheme.red),
              ),
            // Le serveur dit si c'est le dernier inventaire de ce site.
            if (status == 'rejected' &&
                inv['can_correct'] == true &&
                !waiting &&
                canManage) ...[
              const SizedBox(height: 8),
              AppButton.edit(
                label: 'Corriger',
                expanded: true,
                onPressed: () => _reopen(inv),
              ),
            ],
            if ((inv['refusals'] as List? ?? const []).isNotEmpty)
              _refusals((inv['refusals'] as List).cast<Map<String, dynamic>>()),
          ],
        ),
      ),
    );
  }

  /// Une ligne d'écart : lot, quantité attendue, quantité comptée, écart.
  Widget _gapLine(Map<String, dynamic> line) {
    final theoretical = num.tryParse('${line['theoretical_quantity']}') ?? 0;
    final counted = num.tryParse('${line['physical_quantity'] ?? ''}');
    final gap = counted == null ? null : counted - theoretical;
    return Padding(
      padding: const EdgeInsets.only(top: 6),
      child: Text(
        '${line['product']?['name'] ?? 'Produit'} · lot ${batchName(line['batch'])} : '
        'attendu ${frenchQuantity(theoretical)}, compté ${counted == null ? '—' : frenchQuantity(counted)}'
        '${gap == null || gap == 0 ? '' : ' (écart ${gap > 0 ? '+' : ''}${frenchQuantity(gap)})'}'
        '${(line['justification'] ?? '').toString().isEmpty ? '' : ' — ${line['justification']}'}',
        style: TextStyle(
          color: gap == null || gap == 0 ? AppTheme.muted : AppTheme.red,
        ),
      ),
    );
  }

  /// Valide, après confirmation : le stock prend les quantités comptées et
  /// n'est plus gelé.
  Future<void> _approve(Map<String, dynamic> inv) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Valider l’inventaire ?'),
        content: Text(
          'Le stock de ${inv['site']?['name'] ?? 'la FOSA'} prendra les quantités comptées, '
          'et les écarts seront enregistrés. Le stock ne sera plus gelé.',
        ),
        actions: [
          AppButton.cancel(onPressed: () => Navigator.pop(context, false)),
          AppButton.validate(
            label: 'Valider',
            onPressed: () => Navigator.pop(context, true),
          ),
        ],
      ),
    );
    if (ok != true || organizationId == null) return;
    await action(
      () => service.decide(organizationId!, '${inv['id']}', approve: true),
      'Inventaire validé. Le stock est à jour et n’est plus gelé.',
    );
  }

  /// Refuse, avec un motif obligatoire (5 signes au moins) : la FOSA recompte.
  Future<void> _refuse(Map<String, dynamic> inv) async {
    final reason = await showAppFormSheet<String>(
      context: context,
      title: 'Refuser l’inventaire',
      description: 'Expliquez à la FOSA ce qu’il faut revoir.',
      builder: (_) => const RefusalForm(),
    );
    if (reason == null || organizationId == null) return;
    await action(
      () => service.decide(
        organizationId!,
        '${inv['id']}',
        approve: false,
        reason: reason,
      ),
      'Inventaire refusé. La FOSA verra le motif.',
    );
  }
}

/// Ce que rend l'écran de comptage quand il se ferme.
class _InventoryWorkflowResult {
  const _InventoryWorkflowResult(this.lines, {required this.submit});
  final List<Map<String, dynamic>> lines;
  final bool submit;
}

/// Faire un inventaire, étape par étape.
class _InventoryWorkflow extends StatefulWidget {
  const _InventoryWorkflow({required this.inventory});
  final Map<String, dynamic> inventory;
  @override
  State<_InventoryWorkflow> createState() => _InventoryWorkflowState();
}

/// Ce que « _InventoryWorkflow » retient pendant qu'on s'en sert.
class _InventoryWorkflowState extends State<_InventoryWorkflow> {
  final _pages = PageController();
  late final List<Map<String, dynamic>> _lines;
  late final Map<String, TextEditingController> _quantities;
  late final Map<String, TextEditingController> _reasons;
  int _step = 0;

  @override
  void initState() {
    super.initState();
    final lines = (widget.inventory['lines'] as List? ?? [])
        .cast<Map<String, dynamic>>();
    // Les lots à recompter passent en premier : c'est le travail à faire.
    _lines = [
      ...lines.where((line) => line['needs_recount'] == true),
      ...lines.where((line) => line['needs_recount'] != true),
    ];
    _quantities = {
      for (final line in _lines)
        '${line['id']}': TextEditingController(
          text: _typedQuantity(line['physical_quantity']),
        ),
    };
    _reasons = {
      for (final line in _lines)
        '${line['id']}': TextEditingController(
          text: '${line['justification'] ?? ''}',
        ),
    };
  }

  @override
  void dispose() {
    _pages.dispose();
    for (final c in _quantities.values) {
      c.dispose();
    }
    for (final c in _reasons.values) {
      c.dispose();
    }
    super.dispose();
  }

  /// La quantité comptée.
  double? _physical(Map<String, dynamic> line) =>
      FormFields.parse(_quantities['${line['id']}']!.text);

  /// La quantité écrite dans le stock.
  double _theoretical(Map<String, dynamic> line) =>
      double.tryParse('${line['theoretical_quantity']}') ?? 0;

  /// Prépare ce qu'il faut envoyer.
  List<Map<String, dynamic>> _payload() => _lines
      .map(
        (line) => {
          'id': line['id'],
          'physical_quantity': _physical(line),
          // Ce que la personne voyait : si le stock a bougé, le serveur le sait.
          'theoretical_seen': line['theoretical_quantity'],
          if (_reasons['${line['id']}']!.text.trim().isNotEmpty)
            'justification': _reasons['${line['id']}']!.text.trim(),
        },
      )
      .toList();

  /// Dit si tout est bien rempli. Sinon, la phrase nomme le lot à corriger.
  bool _valid(int step) {
    if (step < 1) return true;
    for (final line in _lines) {
      final id = '${line['id']}';
      final wrongCount = _countedQuantity(_quantities[id]!.text);
      final gap = wrongCount == null
          ? (_physical(line)! - _theoretical(line)).abs()
          : 0;
      final wrongReason = gap > .0001
          ? FormFields.reason(_reasons[id]!.text)
          : null;
      final problem = wrongCount != null
          ? 'quantité comptée. $wrongCount'
          : wrongReason != null
          ? 'écart. $wrongReason'
          : null;
      if (problem != null) {
        ScaffoldMessenger.of(context)
          ..hideCurrentSnackBar()
          ..showSnackBar(
            SnackBar(
              content: Text('Lot ${batchName(line['batch'])}, $problem'),
            ),
          );
        return false;
      }
    }
    return true;
  }

  /// Change d'étape.
  Future<void> _go(int target) async {
    if (target > _step && !_valid(_step)) return;
    await _pages.animateToPage(
      target,
      duration: const Duration(milliseconds: 240),
      curve: Curves.easeOut,
    );
  }

  /*  @override Widget build(BuildContext context) {
    const labels = ['Informations', 'Comptage', 'Écarts', 'Résumé'];
    return Scaffold(
      appBar: AppBar(title: const Text('Inventaire physique')),
      body: SafeArea(child: Column(children: [
        SingleChildScrollView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.all(10), child: Row(children: List.generate(4, (index) => Padding(padding: const EdgeInsets.only(right: 8), child: ChoiceChip(label: Text('${index + 1}. ${labels[index]}'), selected: _step == index, onSelected: (_) => _go(index))))),
        Expanded(child: PageView(controller: _pages, onPageChanged: (index) async { if (index > _step && !_valid(_step)) { await _pages.animateToPage(_step, duration: const Duration(milliseconds: 220), curve: Curves.easeOut); return; } setState(() => _step = index); }, children: [
          _page(Column(children: [
            _InventorySummaryLine('Référence', '${widget.inventory['reference']}'), _InventorySummaryLine('Date', frenchDateText(widget.inventory['period_date'])),
            _InventorySummaryLine('FOSA / Point', '${widget.inventory['site']?['name'] ?? ''}'), _InventorySummaryLine('Statut', 'Comptage en cours'),
          ])),
          _page(Column(children: [for (final line in _lines) Card(child: Padding(padding: const EdgeInsets.all(12), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('${line['product']?['code'] ?? ''} · ${line['product']?['name'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.w800)),
            Text('Lot ${batchName(line['batch'])} · Exp. ${line['batch']?['expires_on'] ?? '—'}'),
            const SizedBox(height: 8), Text('Stock théorique : ${line['theoretical_quantity']}'), const SizedBox(height: 8),
            TextField(controller: _quantities['${line['id']}'], keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Quantité comptée *')),
            const SizedBox(height: 8), TextField(controller: _reasons['${line['id']}'], decoration: const InputDecoration(labelText: 'Justification si écart')),
          ])))])),
          _page(Column(children: [for (final line in _lines) _differenceCard(line)])),
          _page(_summary()),
        ])),
        Padding(padding: const EdgeInsets.all(14), child: Row(children: [
          Expanded(child: AppButton.cancel(label: _step == 0 ? 'Retour' : 'Précédent', onPressed: () => _step == 0 ? Navigator.pop(context) : _go(_step - 1))), const SizedBox(width: 10),
          if (_step < 3) Expanded(child: AppButton.primary(label: 'Suivant', icon: Icons.arrow_forward, onPressed: () => _go(_step + 1))) else ...[
            Expanded(child: AppButton.save(label: 'Enregistrer brouillon', onPressed: () => Navigator.pop(context, _InventoryWorkflowResult(_payload(), submit: false)))), const SizedBox(width: 8),
            Expanded(child: AppButton.validate(label: 'Clôturer', onPressed: () { if (_valid(2)) Navigator.pop(context, _InventoryWorkflowResult(_payload(), submit: true)); })),
          ],
        ])),
      ])),
    );
  }
*/
  @override
  Widget build(BuildContext context) {
    const labels = ['Informations', 'Comptage', 'Écarts', 'Résumé'];
    return Scaffold(
      appBar: AppBar(title: const Text('Inventaire physique')),
      body: SafeArea(
        child: Column(
          children: [
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.all(10),
              child: Row(
                children: List.generate(
                  4,
                  (index) => Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: AppStepChip(
                      index: index,
                      label: labels[index],
                      current: _step,
                      onTap: () => _go(index),
                    ),
                  ),
                ),
              ),
            ),
            Expanded(
              child: PageView(
                controller: _pages,
                onPageChanged: (index) async {
                  if (index > _step && !_valid(_step)) {
                    await _pages.animateToPage(
                      _step,
                      duration: const Duration(milliseconds: 220),
                      curve: Curves.easeOut,
                    );
                    return;
                  }
                  setState(() => _step = index);
                },
                children: [
                  _page(
                    Column(
                      children: [
                        _InventorySummaryLine(
                          'Référence',
                          '${widget.inventory['reference']}',
                        ),
                        _InventorySummaryLine(
                          'Date',
                          frenchDateText(widget.inventory['period_date']),
                        ),
                        _InventorySummaryLine(
                          'FOSA / Point',
                          '${widget.inventory['site']?['name'] ?? ''}',
                        ),
                        const _InventorySummaryLine(
                          'Statut',
                          'Comptage en cours',
                        ),
                      ],
                    ),
                  ),
                  _page(
                    Column(
                      children: [
                        if (_lines.isEmpty) const _NoBatchNotice(),
                        for (final line in _lines) _countCard(line),
                      ],
                    ),
                  ),
                  _page(
                    Column(
                      children: [
                        if (_lines.isEmpty) const _NoBatchNotice(),
                        for (final line in _lines) _differenceCard(line),
                      ],
                    ),
                  ),
                  _page(_summary()),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.all(14),
              child: Row(
                children: [
                  Expanded(
                    child: AppButton.cancel(
                      label: _step == 0 ? 'Retour' : 'Précédent',
                      onPressed: () =>
                          _step == 0 ? Navigator.pop(context) : _go(_step - 1),
                    ),
                  ),
                  const SizedBox(width: 10),
                  if (_step < 3)
                    Expanded(
                      child: AppButton.primary(
                        label: 'Suivant',
                        icon: Icons.arrow_forward,
                        onPressed: () => _go(_step + 1),
                      ),
                    )
                  else ...[
                    Expanded(
                      child: AppButton.save(
                        label: 'Enregistrer brouillon',
                        onPressed: () => Navigator.pop(
                          context,
                          _InventoryWorkflowResult(_payload(), submit: false),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: AppButton.validate(
                        label: 'Soumettre',
                        onPressed: () {
                          if (_valid(2)) {
                            Navigator.pop(
                              context,
                              _InventoryWorkflowResult(
                                _payload(),
                                submit: true,
                              ),
                            );
                          }
                        },
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// Le contenu de la page.
  Widget _page(Widget child) =>
      SingleChildScrollView(padding: const EdgeInsets.all(16), child: child);

  /// La carte où l'on écrit la quantité.
  Widget _countCard(Map<String, dynamic> line) => Card(
    // Un peu d'air entre deux cartes.
    margin: const EdgeInsets.only(bottom: 10),
    child: Padding(
      padding: const EdgeInsets.all(12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            '${line['product']?['code'] ?? ''} · ${line['product']?['name'] ?? ''}',
            style: const TextStyle(fontWeight: FontWeight.w800),
          ),
          Text(
            'Lot ${batchName(line['batch'])} · Exp. ${frenchDateText(line['batch']?['expires_on'])}',
          ),
          if (line['needs_recount'] == true)
            Text(
              'À recompter',
              style: TextStyle(
                color: AppTheme.orange,
                fontWeight: FontWeight.w800,
              ),
            ),
          const SizedBox(height: 8),
          Text('Stock théorique : ${frenchQuantity(_theoretical(line))}'),
          const SizedBox(height: 8),
          TextFormField(
            controller: _quantities['${line['id']}'],
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            // La case devient rouge dès que le nombre est faux.
            autovalidateMode: AutovalidateMode.onUserInteraction,
            validator: _countedQuantity,
            decoration: const InputDecoration(labelText: 'Quantité comptée *'),
          ),
          const SizedBox(height: 8),
          TextField(
            controller: _reasons['${line['id']}'],
            decoration: const InputDecoration(
              labelText: 'Justification si écart',
            ),
          ),
        ],
      ),
    ),
  );

  /// La carte d'un écart.
  Widget _differenceCard(Map<String, dynamic> line) {
    final physical = _physical(line);
    final gap = physical == null ? null : physical - _theoretical(line);
    return Card(
      child: ListTile(
        title: Text(
          '${line['product']?['name']} · lot ${batchName(line['batch'])}',
        ),
        subtitle: Text(
          'Théorique ${frenchQuantity(_theoretical(line))} · Compté ${physical == null ? '—' : frenchQuantity(physical)}',
        ),
        trailing: Text(
          gap == null ? '—' : '${gap > 0 ? '+' : ''}${frenchQuantity(gap)}',
          style: TextStyle(
            fontWeight: FontWeight.w900,
            color: gap == 0 ? AppColors.successText : AppColors.dangerText,
          ),
        ),
      ),
    );
  }

  /// Le résumé.
  Widget _summary() {
    var positive = 0, negative = 0, equal = 0;
    double theoretical = 0, physical = 0;
    for (final line in _lines) {
      final t = _theoretical(line), p = _physical(line) ?? 0, gap = p - t;
      theoretical += t;
      physical += p;
      if (gap > 0) {
        positive++;
      } else if (gap < 0) {
        negative++;
      } else {
        equal++;
      }
    }
    return Column(
      children: [
        _InventorySummaryLine(
          'Date',
          frenchDateText(widget.inventory['period_date']),
        ),
        _InventorySummaryLine('Produits / lots', '${_lines.length}'),
        _InventorySummaryLine('Stock théorique', frenchQuantity(theoretical)),
        _InventorySummaryLine('Stock compté', frenchQuantity(physical)),
        _InventorySummaryLine('Écarts positifs', '$positive'),
        _InventorySummaryLine('Écarts négatifs', '$negative'),
        _InventorySummaryLine('Sans écart', '$equal'),
      ],
    );
  }
}

/// Une ligne du résumé.
class _InventorySummaryLine extends StatelessWidget {
  const _InventorySummaryLine(this.label, this.value);
  final String label, value;
  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 8),
    child: Row(
      children: [
        Expanded(
          child: Text(label, style: TextStyle(color: AppTheme.muted)),
        ),
        Text(value, style: const TextStyle(fontWeight: FontWeight.w800)),
      ],
    ),
  );
}

/// Le formulaire pour commencer un inventaire.
class InventoryCreateForm extends StatefulWidget {
  const InventoryCreateForm({super.key, required this.sites});
  final List<Map<String, dynamic>> sites;
  @override
  State<InventoryCreateForm> createState() => _InventoryCreateFormState();
}

/// Ce que « InventoryCreateForm » retient pendant qu'on s'en sert.
class _InventoryCreateFormState extends State<InventoryCreateForm> {
  final key = GlobalKey<FormState>(),
      reference = TextEditingController(
        text: 'INV-${DateTime.now().millisecondsSinceEpoch}',
      ),
      period = TextEditingController(
        text: DateTime.now().toIso8601String().substring(0, 10),
      );
  String? site;
  String type = 'monthly';
  @override
  Widget build(BuildContext c) => _Body(
    keyForm: key,
    onSave: () {
      if (key.currentState!.validate()) {
        Navigator.pop(c, {
          'site_id': site,
          'reference': reference.text,
          'inventory_type': type,
          'period_date': period.text,
        });
      }
    },
    children: [
      AppSelectField<String>(
        decoration: const InputDecoration(labelText: 'Site'),
        items: widget.sites
            .map(
              (s) => DropdownMenuItem(
                value: '${s['id']}',
                child: Text('${s['name']}'),
              ),
            )
            .toList(),
        onChanged: (v) => site = v,
        validator: (v) => v == null ? tr('Sélection obligatoire.') : null,
      ),
      TextFormField(
        controller: reference,
        decoration: const InputDecoration(labelText: 'Référence'),
        validator: (value) => FormFields.label(value, max: 80),
      ),
      AppSelectField<String>(
        initialValue: type,
        decoration: const InputDecoration(labelText: 'Type'),
        items: const [
          DropdownMenuItem(value: 'monthly', child: Text('Mensuel')),
          DropdownMenuItem(value: 'exceptional', child: Text('Exceptionnel')),
        ],
        onChanged: (v) => type = v ?? 'monthly',
      ),
      // La date se choisit au calendrier, affichée en JJ/MM/AAAA (avant : à
      // taper en « AAAA-MM-JJ » ; vu le 22/12/2026).
      AppDateField(
        label: 'Date du comptage',
        value: period.text,
        required: true,
        firstDate: DateTime(DateTime.now().year - 1),
        lastDate: DateTime.now(),
        onChanged: (v) => period.text = v,
      ),
    ],
  );
}

/// Le formulaire pour compter.
class InventoryCountForm extends StatefulWidget {
  const InventoryCountForm({super.key, required this.line});
  final Map<String, dynamic> line;
  @override
  State<InventoryCountForm> createState() => _InventoryCountFormState();
}

/// Ce que « InventoryCountForm » retient pendant qu'on s'en sert.
class _InventoryCountFormState extends State<InventoryCountForm> {
  final key = GlobalKey<FormState>(),
      quantity = TextEditingController(),
      justification = TextEditingController();

  /// Le message qui explique pourquoi on ne peut pas encore enregistrer (nul = rien à dire).
  String? _blockedMessage;
  @override
  Widget build(BuildContext c) => _Body(
    keyForm: key,
    message: _blockedMessage,
    onSave: () {
      if (!key.currentState!.validate()) return;
      final physical = FormFields.parse(quantity.text)!,
          theoretical =
              double.tryParse('${widget.line['theoretical_quantity']}') ?? 0;
      if ((physical - theoretical).abs() > .0001 &&
          FormFields.reason(justification.text) != null) {
        // Écrit dans la fenêtre : un message en bas resterait caché derrière.
        setState(() => _blockedMessage = 'Justifiez précisément l’écart.');
        return;
      }
      Navigator.pop(c, {
        'id': widget.line['id'],
        'physical_quantity': physical,
        if (justification.text.isNotEmpty) 'justification': justification.text,
      });
    },
    children: [
      TextFormField(
        controller: quantity,
        keyboardType: const TextInputType.numberWithOptions(decimal: true),
        decoration: const InputDecoration(labelText: 'Quantité physique'),
        validator: _countedQuantity,
      ),
      TextFormField(
        controller: justification,
        minLines: 2,
        maxLines: 4,
        decoration: const InputDecoration(
          labelText: 'Justification en cas d’écart',
        ),
      ),
    ],
  );
}

/// Le contenu de la page.
class _Body extends StatelessWidget {
  const _Body({
    required this.keyForm,
    required this.children,
    required this.onSave,
    this.message,
  });
  final GlobalKey<FormState> keyForm;
  final List<Widget> children;
  final VoidCallback onSave;

  /// Un message rouge montré juste au-dessus des boutons (nul = rien).
  final String? message;
  @override
  Widget build(BuildContext c) => SingleChildScrollView(
    padding: const EdgeInsets.all(20),
    child: Form(
      key: keyForm,
      onChanged: AppChangesScope.onChanged(c),
      child: Column(
        children: [
          for (final w in children) ...[w, const SizedBox(height: 12)],
          // Le message est dans la fenêtre, donc toujours visible.
          if (message != null) ...[
            Align(
              alignment: Alignment.centerLeft,
              child: Text(
                message!,
                key: const ValueKey('form-blocked-message'),
                style: TextStyle(
                  color: AppTheme.red,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
            const SizedBox(height: 12),
          ],
          Row(
            children: [
              Expanded(
                child: AppButton.cancel(onPressed: () => Navigator.pop(c)),
              ),
              const SizedBox(width: 10),
              Expanded(child: AppButton.save(onPressed: onSave)),
            ],
          ),
        ],
      ),
    ),
  );
}

/// Une quantité du serveur (« 12.5000 ») comme on la taperait (« 12,5 »).
String _typedQuantity(Object? value) {
  final text = '${value ?? ''}';
  return text.contains('.')
      ? text.replaceFirst(RegExp(r'\.?0+$'), '').replaceFirst('.', ',')
      : text;
}

/// Vérifie la quantité comptée : un nombre, zéro ou plus (la virgule est acceptée).
String? _countedQuantity(String? v) => FormFields.number(v, zero: true);

/// Le petit mot quand l'inventaire n'a aucun lot à compter.
class _NoBatchNotice extends StatelessWidget {
  const _NoBatchNotice();
  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 24),
    child: Text(
      'Aucun lot à compter',
      key: const ValueKey('inventory-no-batch'),
      style: TextStyle(color: AppTheme.muted, fontWeight: FontWeight.w700),
    ),
  );
}

/// Un bouton qui n'a qu'une image.
abstract final class AppIconButton {
  /// Ouvre la modification.
  static Widget edit({
    required String tooltip,
    required VoidCallback onPressed,
  }) => AppIconAction(
    icon: Icons.edit_outlined,
    tooltip: tooltip,
    color: AppActionColor.orange,
    onPressed: onPressed,
  );
}

/// Le nom français de l'état d'un inventaire (le serveur envoie « draft »…).
String inventoryStatusLabel(String status) => switch (status) {
  'draft' => 'Brouillon',
  'counting' => 'Comptage en cours',
  'submitted' => 'Soumis',
  'validated' => 'Validé',
  'approved' => 'Approuvé',
  'rejected' => 'Refusé',
  'cancelled' => 'Annulé',
  _ => status,
};
