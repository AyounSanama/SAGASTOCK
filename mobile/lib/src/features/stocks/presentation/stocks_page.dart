import 'package:dio/dio.dart';
import '../../../core/text/plain_text.dart';
import '../../../core/localization/material.dart';
import '../../../core/data/never_loaded.dart';
import '../../../core/security/form_fields.dart';
import '../../../core/sync/refresh_after_sync.dart';
import '../../../core/widgets/app_date_field.dart';

import '../../../core/theme/app_tokens.dart';
import 'package:go_router/go_router.dart';

import '../../../core/widgets/app_navigation_drawer.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_pagination.dart';
import '../../../core/widgets/refusal_message.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../../core/access/application_access.dart';
import '../../auth/data/auth_service.dart';
import '../data/stock_service.dart';
import 'batches_page.dart' show confirmBatchArchive, openBatchForm;
import 'quarantines.dart';
import 'stock_line_actions.dart';
import 'stock_movement_form.dart';
import '../../../core/widgets/app_select_field.dart';
import '../../../core/widgets/app_search_field.dart';
import '../data/stock_origin.dart';
import '../../../core/localization/app_texts.dart';

/// La page du stock.
class StocksPage extends StatefulWidget {
  const StocksPage({this.service, super.key});

  /// Donné seulement par les tests.
  final StockService? service;

  @override
  State<StocksPage> createState() => _StocksPageState();
}

/// Ce que « StocksPage » retient pendant qu'on s'en sert.
class _StocksPageState extends State<StocksPage> with RefreshAfterSync {
  late final StockService _service = widget.service ?? StockService();
  final _search = TextEditingController();
  List<Map<String, dynamic>> _organizations = [];
  List<Map<String, dynamic>> _balances = [];
  List<Map<String, dynamic>> _movements = [];
  List<Map<String, dynamic>> _holds = [];
  Map<String, dynamic>? _user;
  String? _organizationId;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    refreshAfterSync(_service.pendingCount(), _loadStocks);
    refreshWhenStockMoves(_loadStocks);
    _loadOrganizations();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  /// Charge les organisations.
  Future<void> _loadOrganizations() async {
    try {
      _user = await AuthService().cachedUser();
      final organizations = await _service.organizations();
      if (!mounted) return;
      setState(() {
        _organizations = organizations;
        _organizationId = organizations.isEmpty
            ? null
            : organizations.first['id'] as String;
      });
      if (_organizationId != null) await _loadStocks();
    } on DioException catch (error) {
      if (mounted) {
        setState(
          () => _error = error.response?.statusCode == 403
              ? 'Vous n’avez pas la permission de consulter les stocks.'
              : 'Impossible de charger les stocks.',
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Dit si la personne peut corriger le stock.
  bool get _canAdjust => ApplicationAccess.allows(_user, 'stocks.adjust');

  /// Dit si la personne peut modifier et archiver un lot.
  bool get _canEditBatch => ApplicationAccess.allows(_user, 'batches.manage');

  /// Dit si la personne peut corriger une quantité, comme sur le site.
  bool get _canCorrect =>
      _canAdjust && ApplicationAccess.allows(_user, 'stocks.manage');

  /// Montre un petit message en bas.
  void _say(String text) {
    if (!mounted) return;
    ScaffoldMessenger.of(
      context,
    ).showSnackBar(SnackBar(content: Text(tr(text))));
  }

  /// La phrase du serveur, ou une phrase simple.
  String _refusal(Object error) =>
      (error is DioException ? stockServerError(error.response?.data) : null) ??
      'Action impossible pour le moment.';

  /// Fait ce que la personne a choisi dans le menu d'une ligne.
  Future<void> _lineAction(Map<String, dynamic> line, StockLineAction action) =>
      switch (action) {
        StockLineAction.edit => _editBatch(line),
        StockLineAction.correct => _correct(line),
        StockLineAction.archive => _archiveBatch(line),
      };

  /// Modifie le lot de cette ligne.
  Future<void> _editBatch(Map<String, dynamic> line) async {
    final organizationId = _organizationId!, batchId = '${line['batch_id']}';
    try {
      final sent = await openBatchForm(
        context,
        service: _service,
        organizationId: organizationId,
        batch: {
          ...?(line['batch'] as Map?)?.cast<String, dynamic>(),
          'product': line['product'],
        },
      );
      if (sent == null) return;
      if (!sent) await _service.showEditedBatch(organizationId, batchId);
      _say(
        sent
            ? 'Lot mis à jour.'
            : 'Lot enregistré, en attente de synchronisation.',
      );
    } catch (error) {
      _say(_refusal(error));
      return;
    }
    await _loadStocks();
  }

  /// Écrit la bonne quantité, avec un motif.
  Future<void> _correct(Map<String, dynamic> line) async {
    var sent = true;
    final saved = await showAppFormSheet<bool>(
      context: context,
      title: 'Corriger la quantité',
      description:
          '${line['product']?['name'] ?? ''} · ${batchName(line['batch'])} · ${_quantityText(line['theoretical_quantity'])}',
      builder: (_) => StockCorrectionForm(
        balance: line,
        refusal: _refusal,
        onSubmit: (quantity, reason) async {
          sent = await _service.correctQuantity(
            _organizationId!,
            balance: line,
            quantity: quantity,
            reason: reason,
          );
        },
      ),
    );
    if (saved != true) return;
    _say(
      sent
          ? 'Quantité corrigée. L’ancien mouvement reste visible dans le registre.'
          : 'Enregistré sur le téléphone, sera synchronisé.',
    );
    await _loadStocks();
  }

  /// Range le lot aux archives, seulement s'il est vide.
  Future<void> _archiveBatch(Map<String, dynamic> line) async {
    final left = double.tryParse('${line['theoretical_quantity']}') ?? 0;
    if (left > 0) {
      showRefusal(
        context,
        'Il reste ${frenchQuantity(left)} en stock dans ce lot. Sortez d’abord les boîtes, ou corrigez la quantité.',
      );
      return;
    }
    if (!await confirmBatchArchive(context)) return;
    final organizationId = _organizationId!, batchId = '${line['batch_id']}';
    try {
      final sent = await _service.archiveBatch(organizationId, batchId);
      if (!sent) await _service.hideArchivedBatch(organizationId, batchId);
      _say(
        sent
            ? 'Lot archivé.'
            : 'Action enregistrée, en attente de synchronisation.',
      );
    } catch (error) {
      if (mounted) showRefusal(context, _refusal(error));
      return;
    }
    await _loadStocks();
  }

  /// Corrige une erreur, après confirmation.
  Future<void> _compensate(Map<String, dynamic> movement) => _withReason(
    title: 'Compenser le mouvement',
    description:
        'Le mouvement original restera visible. Une écriture inverse traçable sera créée.',
    label: 'Motif de la correction *',
    button: 'Compenser',
    done: 'Compensation enregistrée.',
    action: (reason) =>
        _service.compensate(_organizationId!, '${movement['id']}', reason),
    refusal: _compensationError,
  );

  /// Libère une quarantaine, après confirmation.
  Future<void> _release(Map<String, dynamic> hold) => _withReason(
    title: 'Libérer la quarantaine',
    description: 'Les boîtes reviennent dans le stock disponible.',
    label: 'Motif de la libération *',
    button: 'Libérer',
    done: 'Quarantaine libérée et stock recalculé.',
    action: (reason) => _service.releaseHold(_organizationId!, hold, reason),
    refusal: (error) =>
        (error is DioException
            ? stockServerError(error.response?.data)
            : null) ??
        'Libération impossible pour le moment.',
  );

  /// Demande un motif, fait l'action, puis dit ce qui s'est passé.
  Future<void> _withReason({
    required String title,
    required String description,
    required String label,
    required String button,
    required String done,
    required Future<bool> Function(String reason) action,
    required String Function(Object error) refusal,
  }) async {
    final reason = TextEditingController();
    final key = GlobalKey<FormState>();
    var saving = false;
    var synced = true;
    final saved = await showAppFormSheet<bool>(
      context: context,
      title: title,
      description: description,
      builder: (sheetContext) => StatefulBuilder(
        builder: (context, setSheetState) => Padding(
          padding: const EdgeInsets.all(20),
          child: Form(
            key: key,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextFormField(
                  controller: reason,
                  minLines: 3,
                  maxLines: 5,
                  decoration: InputDecoration(
                    labelText: label,
                    prefixIcon: const Icon(Icons.history_outlined),
                  ),
                  validator: FormFields.reason,
                ),
                const SizedBox(height: 18),
                Row(
                  children: [
                    Expanded(
                      child: AppButton.cancel(
                        onPressed: saving
                            ? null
                            : () => Navigator.pop(sheetContext, false),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: AppButton.validate(
                        label: button,
                        loading: saving,
                        onPressed: () async {
                          if (!(key.currentState?.validate() ?? false)) return;
                          setSheetState(() => saving = true);
                          try {
                            final online = await action(reason.text.trim());
                            synced = online;
                            if (sheetContext.mounted) {
                              Navigator.pop(sheetContext, true);
                            }
                          } catch (error) {
                            if (sheetContext.mounted) {
                              setSheetState(() => saving = false);
                              showRefusal(sheetContext, refusal(error));
                            }
                          }
                        },
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
    reason.dispose();
    if (saved != true) return;
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            synced ? done : 'Enregistré sur le téléphone, sera synchronisé.',
          ),
        ),
      );
    }
    await _loadStocks();
  }

  /// Dit pourquoi la compensation n'a pas marché : le serveur a refusé,
  /// ou autre chose (identité locale absente, etc.).
  String _compensationError(Object error) {
    if (error is DioException) {
      final status = error.response?.statusCode;
      if (status == 403) return 'Votre rôle ne permet pas de compenser.';
      final message = stockServerError(error.response?.data);
      return message ??
          'Le serveur a refusé : compensation impossible ou déjà effectuée.';
    }
    return 'Compensation impossible pour le moment.';
  }

  /// Charge le stock. Sans [spinner], la page garde ce qu'elle montre et ne
  /// remonte pas en haut pendant qu'on la lit.
  Future<void> _loadStocks({bool spinner = false}) async {
    final id = _organizationId;
    if (id == null) return;
    setState(() {
      if (spinner) _loading = true;
      _error = null;
    });
    try {
      final results = await Future.wait([
        _service.balances(id),
        _service.movements(id),
        _service.holds(id),
      ]);
      if (mounted) {
        setState(() {
          _balances = results[0];
          _movements = results[1];
          _holds = results[2];
        });
      }
    } on DioException catch (error) {
      if (mounted) {
        setState(
          () => _error = error.response?.statusCode == 403
              ? 'Le module Stocks est désactivé ou votre rôle ne permet pas cet accès.'
              : 'Chargement impossible. Vérifiez la connexion au serveur.',
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Ouvre le formulaire « Mettre en quarantaine ».
  Future<void> _openQuarantineForm() async {
    var synced = true;
    final saved = await showAppFormSheet<bool>(
      context: context,
      title: 'Mettre en quarantaine',
      description:
          'Les boîtes isolées sortent du stock disponible jusqu’à leur libération.',
      builder: (context) => QuarantineForm(
        balances: _balances,
        holds: _holds,
        onSubmit: (balance, quantity, reason) async {
          synced = await _service.quarantine(
            _organizationId!,
            balance: balance,
            quantity: quantity,
            reason: reason,
          );
        },
      ),
    );
    if (saved != true || !mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          synced
              ? 'Lot placé en quarantaine.'
              : 'Enregistré sur le téléphone, sera synchronisé.',
        ),
      ),
    );
    await _loadStocks();
  }

  /// Ouvre le formulaire d'une entrée ou d'une sortie.
  Future<void> _openMovementForm() async {
    final organizationId = _organizationId;
    if (organizationId == null) return;
    // Vrai si le mouvement est parti au serveur, faux s'il attend sur le téléphone.
    var synced = true;
    try {
      final data = await _service.movementOptions(organizationId);
      if (!mounted) return;
      // Jamais eu Internet depuis la connexion : un formulaire vide ne sert à rien.
      if (data.lists['sites']!.isEmpty) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text(
              'Les listes ne sont pas encore sur ce téléphone. Connectez-vous à Internet une fois, puis réessayez.',
            ),
          ),
        );
        return;
      }
      final saved = await showAppFormSheet<bool>(
        context: context,
        title: 'Nouveau mouvement de stock',
        description:
            'Le registre est immuable. Toute erreur est corrigée par compensation.',
        builder: (context) => StockMovementForm(
          sites: data.lists['sites']!,
          batches: data.lists['batches']!,
          products: data.lists['products'] ?? const [],
          origins: data.origins,
          onSubmit:
              ({
                required siteId,
                required batchId,
                required movementType,
                required quantity,
                reason,
                productId,
                newBatchNumber,
                newBatchExpiresOn,
                originId,
              }) async {
                // Une quarantaine passe par sa liste : elle s'y voit tout de
                // suite, même sans Internet.
                final balance = movementType == 'quarantine' && _canAdjust
                    ? stockLine(_balances, siteId, batchId)
                    : null;
                if (balance != null) {
                  synced = await _service.quarantine(
                    organizationId,
                    balance: balance,
                    quantity: quantity,
                    reason: (reason ?? '').trim(),
                  );
                  return;
                }
                synced = await _service.createMovement(
                  organizationId,
                  siteId: siteId,
                  batchId: batchId,
                  movementType: movementType,
                  quantity: quantity,
                  reason: reason,
                  productId: productId,
                  newBatchNumber: newBatchNumber,
                  newBatchExpiresOn: newBatchExpiresOn,
                  originId: originId,
                );
              },
        ),
      );
      if (saved == true && mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              synced
                  ? 'Mouvement enregistré et stock recalculé.'
                  : 'Enregistré sur le téléphone, sera synchronisé.',
            ),
          ),
        );
        await _loadStocks();
      }
    } on DioException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            error.response?.statusCode == 403
                ? 'Votre rôle ne permet pas d’enregistrer un mouvement.'
                : 'Impossible de préparer le formulaire de mouvement.',
          ),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    // Sans accents, dans l'ordre donné par le serveur.
    final visibleBalances = _balances
        .where(
          (row) => containsWords(
            '${row['product']?['name']} ${row['product']?['code']} ${row['batch']?['batch_number']} ${row['site']?['name']}',
            _search.text,
          ),
        )
        .toList();
    final fefo =
        visibleBalances.where((row) {
          final available =
              double.tryParse('${row['available_quantity']}') ?? 0;
          final expiry = DateTime.tryParse('${row['batch']?['expires_on']}');
          return available > 0 &&
              expiry != null &&
              !expiry.isBefore(DateTime.now());
        }).toList()..sort(
          (a, b) => '${a['batch']?['expires_on']}'.compareTo(
            '${b['batch']?['expires_on']}',
          ),
        );
    // Stock jamais reçu : on ne connaît pas le nombre, « 0 » serait faux.
    final unknown =
        _balances.isEmpty &&
        NeverLoaded.has('offline_stock_balances_$_organizationId');
    final total = visibleBalances.fold<double>(
      0,
      (sum, row) =>
          sum + (double.tryParse('${row['theoretical_quantity']}') ?? 0),
    );
    return Scaffold(
      drawer: AppNavigationDrawer.forPage(context),
      appBar: AppBar(
        title: const Text('Stocks'),
        actions: [
          IconButton(
            // Sans le droit, la page des lots ne fait que montrer.
            tooltip: ApplicationAccess.allows(_user, 'batches.manage')
                ? tr('Gérer les lots')
                : tr('Voir les lots'),
            onPressed: () => context.go('/stocks/lots'),
            icon: const Icon(Icons.inventory_2_outlined),
          ),
          if (_canAdjust)
            IconButton(
              tooltip: tr('Mettre en quarantaine'),
              onPressed: _organizationId == null || _loading
                  ? null
                  : _openQuarantineForm,
              icon: const Icon(Icons.shield_outlined),
            ),
          // Seul qui peut gérer le stock voit ce bouton (pas l'Utilisateur
          // du Site, que le serveur refuserait ; vu le 22/12/2026).
          if (ApplicationAccess.allows(_user, 'stocks.manage'))
            IconButton(
              tooltip: tr('Nouveau mouvement'),
              onPressed: _organizationId == null ? null : _openMovementForm,
              icon: const Icon(Icons.add_circle_outline),
            ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _loadStocks,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            // Une seule organisation : on ne la répète pas (règle du porteur).
            if (_organizations.length > 1) ...[
              AppSelectField<String>(
                initialValue: _organizationId,
                decoration: const InputDecoration(
                  labelText: 'Organisation',
                  prefixIcon: Icon(Icons.business_outlined),
                ),
                items: _organizations
                    .map(
                      (item) => DropdownMenuItem(
                        value: item['id'] as String,
                        child: Text(item['name'] as String),
                      ),
                    )
                    .toList(),
                onChanged: (value) {
                  setState(() => _organizationId = value);
                  _loadStocks(spinner: true);
                },
              ),
              const SizedBox(height: 16),
            ],
            AppSearchField(
              controller: _search,
              hint: 'Rechercher un produit, lot ou site',
              options: () => _balances.expand(
                (row) => [
                  '${row['product']?['name']}',
                  '${row['batch']?['batch_number']}',
                  '${row['site']?['name']}',
                ],
              ),
              source: 'stock',
              onChanged: (_) => setState(() {}),
            ),
            const SizedBox(height: 16),
            if (_loading)
              const Center(child: CircularProgressIndicator())
            else if (_error != null)
              Card(
                color: Theme.of(context).colorScheme.errorContainer,
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Text(_error!),
                ),
              )
            else ...[
              // Les deux cartes ont toujours la même hauteur.
              IntrinsicHeight(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Expanded(
                      child: _SummaryCard(
                        label: 'Lignes de stock',
                        value: unknown ? '—' : '${visibleBalances.length}',
                        icon: Icons.inventory_2_outlined,
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: _SummaryCard(
                        label: 'Quantité totale',
                        // À la française : « 100 », « 12,5 » (pas « 100.00 »).
                        value: unknown ? '—' : frenchQuantity(total),
                        icon: Icons.stacked_bar_chart,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 20),
              // La pastille passe dessous quand la place manque.
              Wrap(
                alignment: WrapAlignment.spaceBetween,
                crossAxisAlignment: WrapCrossAlignment.center,
                spacing: 8,
                children: [
                  Text(
                    'À utiliser en premier',
                    style: Theme.of(context).textTheme.titleLarge,
                  ),
                  const Chip(label: Text('Premier expiré, premier sorti')),
                ],
              ),
              const SizedBox(height: 8),
              if (fefo.isEmpty)
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(18),
                    child: Text(
                      NeverLoaded.text(
                        'offline_stock_balances_$_organizationId',
                        'Aucun lot disponible à prioriser.',
                      ),
                    ),
                  ),
                )
              else
                for (final indexed in fefo.take(5).indexed)
                  Card(
                    // Un peu d'air entre deux cartes.
                    margin: const EdgeInsets.only(bottom: 10),
                    child: ListTile(
                      leading: CircleAvatar(child: Text('#${indexed.$1 + 1}')),
                      title: Text(
                        '${indexed.$2['product']?['name'] ?? 'Produit'}',
                      ),
                      subtitle: Text(
                        'Lot ${batchName(indexed.$2['batch'])} • expiration ${frenchDateText(indexed.$2['batch']?['expires_on'])}\n${indexed.$2['site']?['name']}',
                      ),
                      isThreeLine: true,
                      trailing: Text(
                        _quantityText(indexed.$2['available_quantity']),
                        style: const TextStyle(fontWeight: FontWeight.w800),
                      ),
                    ),
                  ),
              const SizedBox(height: 20),
              Text(
                'Stock de médicaments par lot',
                style: Theme.of(context).textTheme.titleLarge,
              ),
              const SizedBox(height: 8),
              if (visibleBalances.isEmpty)
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(18),
                    child: Text(
                      NeverLoaded.text(
                        'offline_stock_balances_$_organizationId',
                        'Aucun stock enregistré pour cette organisation.',
                      ),
                    ),
                  ),
                )
              else
                AppPagedList(
                  name: 'stock-$_organizationId-${_search.text}',
                  items: visibleBalances,
                  builder: (balance) => _StockLine(
                    balance: balance,
                    menu: StockLineMenu(
                      canEdit: _canEditBatch,
                      canCorrect: _canCorrect,
                      onSelected: (action) => _lineAction(balance, action),
                    ),
                  ),
                ),
              const SizedBox(height: 20),
              Text(
                'Quarantaines et destructions',
                style: Theme.of(context).textTheme.titleLarge,
              ),
              const SizedBox(height: 8),
              if (_holds.isEmpty)
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(18),
                    child: Text(
                      NeverLoaded.text(
                        'offline_stock_holds_$_organizationId',
                        'Aucune quarantaine ni destruction.',
                      ),
                    ),
                  ),
                )
              else
                for (final hold in sortedHolds(_holds))
                  QuarantineCard(
                    hold: hold,
                    onRelease: _canAdjust ? () => _release(hold) : null,
                  ),
              const SizedBox(height: 20),
              Text(
                'Mouvements récents',
                style: Theme.of(context).textTheme.titleLarge,
              ),
              const SizedBox(height: 8),
              if (_movements.isEmpty)
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(18),
                    child: Text(
                      NeverLoaded.text(
                        'offline_stock_movements_$_organizationId',
                        'Aucun mouvement enregistré.',
                      ),
                    ),
                  ),
                ),
              for (final movement in _movements.take(20))
                Card(
                  // Un peu d'air entre deux cartes.
                  margin: const EdgeInsets.only(bottom: 10),
                  child: ListTile(
                    leading: Icon(
                      '${movement['quantity']}'.startsWith('-')
                          ? Icons.arrow_upward
                          : Icons.arrow_downward,
                      color: '${movement['quantity']}'.startsWith('-')
                          ? AppColors.dangerText
                          : AppColors.successText,
                    ),
                    title: Text('${movement['product']?['name'] ?? 'Produit'}'),
                    subtitle: Text(
                      '${movementTypeLabels[movement['movement_type']] ?? movement['movement_type']} · ${movement['site']?['name'] ?? 'Site'}',
                    ),
                    trailing: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(
                          _quantityText(movement['quantity']),
                          style: const TextStyle(fontWeight: FontWeight.w800),
                        ),
                        // Une dispensation a son propre « retour », et un écart
                        // d'inventaire a été validé par l'Admin Projet. Une
                        // quarantaine se termine par « Libérer ».
                        if (_canAdjust &&
                            movement['compensates_movement_id'] == null &&
                            // Déjà corrigé : une seule fois suffit.
                            movement['compensation_exists'] != true &&
                            !const [
                              'dispensation',
                              'dispensation_return',
                              'inventory',
                              'stock_hold',
                            ].contains(movement['reference_type']))
                          IconButton(
                            tooltip: tr('Compenser'),
                            onPressed: () => _compensate(movement),
                            icon: const Icon(Icons.history_outlined),
                          ),
                      ],
                    ),
                  ),
                ),
            ],
          ],
        ),
      ),
    );
  }
}

/// Une ligne de stock : le médicament, ce qui reste et le menu en haut ; le lot
/// en dessous, sur toute la largeur.
class _StockLine extends StatelessWidget {
  const _StockLine({required this.balance, required this.menu});

  final Map<String, dynamic> balance;
  final Widget menu;

  @override
  Widget build(BuildContext context) {
    final texts = Theme.of(context).textTheme;
    return Card(
      // Un peu d'air entre deux cartes.
      margin: const EdgeInsets.only(bottom: 10),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                const CircleAvatar(child: Icon(Icons.medication_outlined)),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    '${balance['product']?['name'] ?? 'Produit'}',
                    style: texts.titleMedium,
                  ),
                ),
                const SizedBox(width: 8),
                Column(
                  children: [
                    Text(
                      _quantityText(balance['available_quantity']),
                      style: const TextStyle(
                        fontWeight: FontWeight.w800,
                        fontSize: 17,
                      ),
                    ),
                    Text('disponible', style: texts.bodySmall),
                  ],
                ),
                menu,
              ],
            ),
            const SizedBox(height: 8),
            Text(
              [
                '${balance['site']?['name'] ?? 'Site'} · Lot ${batchName(balance['batch'])}\n'
                    'Expiration : ${frenchDateText(balance['batch']?['expires_on'])}',
                if (balance['waiting'] == true) tr('En attente d’envoi'),
              ].join('\n'),
              style: texts.bodyMedium,
            ),
          ],
        ),
      ),
    );
  }
}

/// Une carte de chiffre.
class _SummaryCard extends StatelessWidget {
  const _SummaryCard({
    required this.label,
    required this.value,
    required this.icon,
  });

  final String label;
  final String value;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            Icon(icon, color: Theme.of(context).colorScheme.primary),
            const SizedBox(height: 8),
            Text(value, style: Theme.of(context).textTheme.headlineSmall),
            Text(label, textAlign: TextAlign.center),
          ],
        ),
      ),
    );
  }
}

/// Une quantité écrite à la française, sans zéros inutiles (100 ; 12,5),
/// avec une espace tous les trois chiffres (12 500), comme sur le site.
/// L'espace est insécable : « 12 » et « 500 » ne sont jamais coupés en deux
/// lignes (choix du porteur, 22/12/2026).
String frenchQuantity(num value) {
  var text = value
      .toStringAsFixed(2)
      .replaceAll(RegExp(r'0+$'), '')
      .replaceAll(RegExp(r'\.$'), '');
  if (text == '-0') text = '0';
  final parts = text.split('.');
  final whole = parts.first.replaceAllMapped(
    RegExp(r'(\d)(?=(\d{3})+$)'),
    (match) => '${match[1]}\u00A0',
  );
  return parts.length > 1 ? '$whole,${parts[1]}' : whole;
}

/// Un nombre lu dans une réponse, écrit à la française (12 500). Ce qui
/// n'est pas un nombre est rendu tel quel.
String frenchNumberText(Object? value) {
  final number = value is num ? value : num.tryParse('${value ?? ''}');
  return number == null ? '${value ?? ''}' : frenchQuantity(number);
}

/// Une quantité du serveur (« 100.0000 ») écrite simplement (« 100 »).
String _quantityText(Object? value) {
  final number = num.tryParse('${value ?? ''}');
  return number == null ? '—' : frenchQuantity(number);
}
