import 'package:dio/dio.dart';
import '../../../core/widgets/whole_word.dart';
import '../../../core/localization/material.dart';

import '../../../core/data/never_loaded.dart';
import '../../../core/security/form_fields.dart';
import '../../../core/sync/refresh_after_sync.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_pagination.dart';
import '../../../core/widgets/refusal_form.dart';
import '../../../core/widgets/refusal_message.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../../core/widgets/app_navigation_drawer.dart';
import '../../stocks/data/stock_origin.dart';
import '../../stocks/presentation/origin_field.dart';
import '../../stocks/presentation/stock_movement_form.dart'
    show stockServerError;
import '../data/receipt_service.dart';
import '../../../core/access/application_access.dart';
import '../../auth/data/auth_service.dart';
import '../../../core/widgets/app_select_field.dart';
import '../../../core/widgets/app_step_chip.dart';
import '../../../core/localization/app_texts.dart';

/// Pourquoi le serveur n'a pas validé la réception. On répète sa phrase :
/// elle dit, par exemple, quel inventaire bloque le stock.
String receiptRefusal(DioException error) => error.response?.statusCode == 403
    ? 'Vous n’avez pas la permission de valider cette réception.'
    : stockServerError(error.response?.data) ??
          'Le serveur a refusé la validation. Le brouillon est conservé.';

/// Pourquoi « Refuser » n'a pas marché.
String receiptRefuseFailure(DioException error) =>
    error.response?.statusCode == 403
    ? 'Vous n’avez pas la permission de refuser cette réception.'
    : stockServerError(error.response?.data) ??
          'La réception n’a pas été refusée. Le brouillon est conservé.';

/// La page des réceptions.
class ReceiptsPage extends StatefulWidget {
  const ReceiptsPage({super.key});

  @override
  State<ReceiptsPage> createState() => _ReceiptsPageState();
}

/// Ce que « ReceiptsPage » retient pendant qu'on s'en sert.
class _ReceiptsPageState extends State<ReceiptsPage> with RefreshAfterSync {
  final _service = ReceiptService();
  List<Map<String, dynamic>> _organizations = [];
  List<Map<String, dynamic>> _receipts = [];
  String? _organizationId;
  bool _loading = true;
  String? _error;
  int _pending = 0;

  /// La personne connectée (pour savoir si elle peut créer une réception).
  Map<String, dynamic>? _user;

  @override
  void initState() {
    super.initState();
    refreshWhenStockMoves(() => _loadReceipts(spinner: false));
    // Internet revient : ce qui attendait part, puis la liste se met à jour.
    refreshWhenOnline(() => _loadReceipts(spinner: false));
    AuthService().cachedUser().then((user) {
      if (mounted) setState(() => _user = user);
    });
    _loadOrganizations();
  }

  /// Charge les organisations.
  Future<void> _loadOrganizations() async {
    try {
      final organizations = await _service.organizations();
      if (!mounted) return;
      setState(() {
        _organizations = organizations;
        _organizationId = organizations.isEmpty
            ? null
            : '${organizations.first['id']}';
      });
      if (_organizationId != null) {
        await _loadReceipts();
      }
    } on DioException {
      if (mounted) {
        setState(() => _error = 'Impossible de charger les organisations.');
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Charge les réceptions.
  Future<void> _loadReceipts({bool spinner = true}) async {
    final organizationId = _organizationId;
    if (organizationId == null) return;
    setState(() {
      if (spinner) _loading = true;
      _error = null;
    });
    try {
      final results = await Future.wait([
        _service.list(organizationId),
        _service.pendingCount(),
      ]);
      if (!mounted) return;
      setState(() {
        _receipts = results[0] as List<Map<String, dynamic>>;
        _pending = results[1] as int;
      });
    } on DioException catch (error) {
      if (mounted) {
        setState(() {
          _error = error.response?.statusCode == 403
              ? 'Le module Entrées en stock est désactivé ou votre rôle ne permet pas cet accès.'
              : 'Chargement impossible. Les données hors connexion restent disponibles.';
        });
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Ouvre la création.
  Future<void> _openCreate() async {
    final organizationId = _organizationId;
    if (organizationId == null) return;
    try {
      final options = await _service.options(organizationId);
      if (!mounted) return;
      final result = await showAppFormSheet<_ReceiptResult>(
        context: context,
        title: 'Nouvelle réception',
        description:
            'Enregistrez les produits et les lots reçus. Le stock sera crédité après validation.',
        builder: (context) => ReceiptWizard(
          sites: options.sites,
          suppliers: options.suppliers,
          products: options.products,
          origins: options.origins,
          onSubmit: (data) => _service.create(
            organizationId,
            data: data,
            originLabel: options.origins['${data['site_id']}']?.label(
              data['origin_id'] as String?,
            ),
          ),
        ),
      );
      if (result != null && mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              result.online
                  ? 'Réception enregistrée comme brouillon.'
                  : 'Réception enregistrée hors connexion. Elle sera synchronisée automatiquement.',
            ),
          ),
        );
        await _loadReceipts();
      }
    } on DioException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            error.response?.statusCode == 403
                ? 'Vous n’avez pas la permission de créer une réception.'
                : 'Le formulaire ne peut pas être préparé sans données de référence locales.',
          ),
        ),
      );
    }
  }

  /// Dit oui, après confirmation.
  Future<void> _validate(Map<String, dynamic> receipt) async {
    final organizationId = _organizationId;
    if (organizationId == null) return;
    final confirmed = await showAppDialogAsFormSheet<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Valider la réception ?'),
        content: const Text(
          'Les quantités acceptées seront ajoutées au stock. Cette opération ne peut pas être annulée directement.',
        ),
        actions: [
          AppButton.cancel(
            onPressed: () => Navigator.pop(context, false),
            compact: true,
          ),
          AppButton.validate(
            onPressed: () => Navigator.pop(context, true),
            compact: true,
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      final online = await _service.validate(
        organizationId,
        '${receipt['id']}',
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            online
                ? 'Réception validée et stock mis à jour.'
                : 'Validation enregistrée, en attente de synchronisation. Le stock sera mis à jour au retour du réseau.',
          ),
        ),
      );
      await _loadReceipts();
    } on DioException catch (error) {
      if (mounted) {
        showRefusal(context, receiptRefusal(error));
      }
    }
  }

  /// Dit non, avec un motif obligatoire. Le stock ne bouge pas.
  Future<void> _refuse(Map<String, dynamic> receipt) async {
    final organizationId = _organizationId;
    if (organizationId == null) return;
    final reason = await showAppFormSheet<String>(
      context: context,
      title: 'Refuser la réception',
      description:
          'Le stock ne changera pas. La personne qui l’a saisie sera prévenue.',
      builder: (_) => const RefusalForm(),
    );
    if (reason == null) return;
    try {
      final online = await _service.refuse(
        organizationId,
        '${receipt['id']}',
        reason,
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            online
                ? 'Réception refusée. Le stock n’a pas changé.'
                : 'Refus enregistré, en attente de synchronisation. Il partira au retour du réseau.',
          ),
        ),
      );
    } on DioException catch (error) {
      if (mounted) showRefusal(context, receiptRefuseFailure(error));
    }
    // Même après un échec : quelqu'un d'autre a peut-être déjà répondu.
    if (mounted) await _loadReceipts();
  }

  /// Peut-on répondre à cette réception ? Sans le droit, le serveur
  /// refuserait : pas de bouton.
  bool _canAnswer(Map<String, dynamic> receipt) =>
      receipt['status'] == 'draft' &&
      ApplicationAccess.allows(_user, 'receipts.manage') &&
      !ReceiptService.hasPendingAction(receipt);

  @override
  Widget build(BuildContext context) {
    // Liste jamais reçue : on ne connaît pas le nombre, « 0 » serait faux.
    final unknown =
        _receipts.isEmpty &&
        NeverLoaded.has('offline_receipts_$_organizationId');
    final draftCount = _receipts
        .where((item) => item['status'] == 'draft')
        .length;
    return Scaffold(
      drawer: AppNavigationDrawer.forPage(context),
      appBar: AppBar(title: const Text('Entrées en stock')),
      // Seul qui peut gérer les réceptions voit ce bouton (pas l'Utilisateur
      // du Site, que le serveur refuserait ; vu le 22/12/2026).
      floatingActionButton: !ApplicationAccess.allows(_user, 'receipts.manage')
          ? null
          : AppFab(
              tooltip: tr('Nouvelle réception'),
              onPressed: _organizationId == null ? null : _openCreate,
            ),
      body: RefreshIndicator(
        onRefresh: _loadReceipts,
        child: ListView(
          // En bas, la place du bouton « + » : il ne cache rien.
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
          children: [
            // Une seule organisation : on ne la répète pas (règle du porteur).
            if (_organizations.length > 1)
              AppSelectField<String>(
                initialValue: _organizationId,
                decoration: const InputDecoration(
                  labelText: 'Organisation',
                  prefixIcon: Icon(Icons.business_outlined),
                ),
                items: _organizations
                    .map(
                      (item) => DropdownMenuItem(
                        value: '${item['id']}',
                        child: Text('${item['name']}'),
                      ),
                    )
                    .toList(),
                onChanged: (value) {
                  setState(() => _organizationId = value);
                  _loadReceipts();
                },
              ),
            if (_pending > 0) ...[
              const SizedBox(height: 12),
              Card(
                color: AppTheme.orange.withValues(alpha: .07),
                child: ListTile(
                  leading: Icon(
                    Icons.cloud_upload_outlined,
                    color: AppTheme.orange,
                  ),
                  title: Text(
                    '$_pending réception(s) en attente de synchronisation',
                  ),
                  subtitle: const Text(
                    'La synchronisation sera retentée automatiquement.',
                  ),
                ),
              ),
            ],
            const SizedBox(height: 16),
            Row(
              children: [
                Expanded(
                  child: _Summary(
                    label: 'Réceptions',
                    value: unknown ? '—' : '${_receipts.length}',
                    icon: Icons.move_to_inbox_outlined,
                    color: AppTheme.blue,
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: _Summary(
                    label: 'Brouillons',
                    value: unknown ? '—' : '$draftCount',
                    icon: Icons.pending_actions_outlined,
                    color: AppTheme.orange,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 20),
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
            else if (_receipts.isEmpty)
              Card(
                child: Padding(
                  padding: EdgeInsets.all(24),
                  child: Column(
                    children: [
                      Icon(
                        Icons.move_to_inbox_outlined,
                        size: 42,
                        color: AppTheme.muted,
                      ),
                      SizedBox(height: 10),
                      Text(
                        NeverLoaded.text(
                          'offline_receipts_$_organizationId',
                          'Aucune réception enregistrée',
                        ),
                        textAlign: TextAlign.center,
                      ),
                    ],
                  ),
                ),
              )
            else
              AppPagedList(
                name: 'receipts-$_organizationId',
                items: _receipts,
                builder: (receipt) => ReceiptCard(
                  receipt: receipt,
                  // Une réception qui attend déjà le réseau (créée, validée ou
                  // refusée sans Internet) ne reçoit pas une 2e réponse.
                  onValidate: _canAnswer(receipt)
                      ? () => _validate(receipt)
                      : null,
                  onRefuse: _canAnswer(receipt) ? () => _refuse(receipt) : null,
                ),
              ),
            const SizedBox(height: 90),
          ],
        ),
      ),
    );
  }
}

/// Le résumé.
class _Summary extends StatelessWidget {
  const _Summary({
    required this.label,
    required this.value,
    required this.icon,
    required this.color,
  });

  final String label;
  final String value;
  final IconData icon;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Row(
          children: [
            CircleAvatar(
              backgroundColor: color.withValues(alpha: .10),
              foregroundColor: color,
              child: Icon(icon),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    value,
                    style: const TextStyle(
                      fontSize: 22,
                      fontWeight: FontWeight.w900,
                    ),
                  ),
                  WholeWord(
                    text: tr(label),
                    child: Text(
                      label,
                      style: TextStyle(fontSize: 12, color: AppTheme.muted),
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// La carte d'une réception.
class ReceiptCard extends StatelessWidget {
  const ReceiptCard({
    super.key,
    required this.receipt,
    this.onValidate,
    this.onRefuse,
  });

  final Map<String, dynamic> receipt;
  final VoidCallback? onValidate;
  final VoidCallback? onRefuse;

  @override
  Widget build(BuildContext context) {
    final validated = receipt['status'] == 'validated';
    final refused = receipt['status'] == 'refused';
    final reason = '${receipt['refusal_reason'] ?? ''}';
    final items = receipt['items'] as List? ?? const [];
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: Padding(
        padding: const EdgeInsets.all(15),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    '${receipt['reference']}',
                    style: const TextStyle(
                      fontSize: 15,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 9,
                    vertical: 5,
                  ),
                  decoration: BoxDecoration(
                    color: validated
                        ? AppColors.successSurface
                        : refused
                        ? AppColors.dangerSurface
                        : AppColors.neutralSurface,
                    borderRadius: BorderRadius.circular(999),
                  ),
                  child: Text(
                    ReceiptService.hasPendingAction(receipt)
                        ? 'En attente de synchronisation'
                        : validated
                        ? 'Validée'
                        : refused
                        ? 'Refusée'
                        : 'Brouillon',
                    style: TextStyle(
                      color: validated
                          ? AppColors.successText
                          : refused
                          ? AppColors.dangerText
                          : AppColors.neutralText,
                      fontSize: 12,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 9),
            Text(
              // La date à la française (« 22/12/2026 »), pas le format du serveur.
              '${receipt['site']?['name'] ?? 'Site'} · ${DateTime.tryParse('${receipt['received_on'] ?? ''}') == null ? '' : _frenchDate(DateTime.parse('${receipt['received_on']}'))}',
              style: TextStyle(color: AppTheme.muted, fontSize: 12),
            ),
            const SizedBox(height: 3),
            Text(
              '${items.length} ligne(s) · ${_receiptOrigin(receipt)}',
              style: TextStyle(color: AppTheme.muted, fontSize: 12),
            ),
            // Refusée : qui, quand et pourquoi.
            if (refused) ...[
              const SizedBox(height: 9),
              Text(
                'Refusée par ${receipt['refuser']?['name'] ?? '—'}, le ${_dayOf(receipt['refused_at'])}',
                style: TextStyle(
                  color: AppColors.dangerText,
                  fontSize: 12,
                  fontWeight: FontWeight.w800,
                ),
              ),
            ],
            if (reason.isNotEmpty) ...[
              const SizedBox(height: 3),
              Text(
                'Motif du refus : $reason',
                style: TextStyle(color: AppColors.dangerText, fontSize: 12),
              ),
            ],
            if (onValidate != null) ...[
              const SizedBox(height: 12),
              AppButton.validate(
                label: 'Valider et créditer le stock',
                onPressed: onValidate,
                expanded: true,
                compact: true,
              ),
            ],
            if (onRefuse != null) ...[
              const SizedBox(height: 8),
              AppButton.archive(
                label: 'Refuser',
                icon: Icons.close_rounded,
                onPressed: onRefuse,
                expanded: true,
                compact: true,
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// Le jour, à la française et à l'heure du téléphone. « — » si on ne sait pas.
String _dayOf(Object? value) {
  final date = DateTime.tryParse('${value ?? ''}');
  return date == null ? '—' : _frenchDate(date.toLocal());
}

/// L'origine (ONG/Bailleur) d'une réception, lue sur ses lots. Une réception
/// qui attend Internet garde le nom choisi dans le formulaire.
String _receiptOrigin(Map<String, dynamic> receipt) {
  final names = {
    for (final item in (receipt['items'] as List? ?? const []).whereType<Map>())
      ?originLabel(item['batch']),
  };
  return names.isNotEmpty
      ? names.join(', ')
      : '${receipt['_origin_label'] ?? 'Origine non renseignée'}';
}

/// Ce que rend le formulaire quand il se ferme.
class _ReceiptResult {
  const _ReceiptResult(this.online);
  final bool online;
}

/// Ce qui envoie la réception. Rend vrai si le serveur l'a reçue,
/// faux si elle attend sur le téléphone (hors connexion).
typedef ReceiptSubmit = Future<bool> Function(Map<String, dynamic> data);

/// Le formulaire d'une réception, étape par étape.
/// Public seulement pour que le test puisse l'ouvrir sans serveur.
@visibleForTesting
class ReceiptWizard extends StatefulWidget {
  const ReceiptWizard({
    super.key,
    required this.sites,
    required this.suppliers,
    required this.products,
    required this.onSubmit,
    this.origins = const {},
  });

  final List<Map<String, dynamic>> sites;
  final List<Map<String, dynamic>> suppliers;
  final List<Map<String, dynamic>> products;

  /// Les origines (ONG/Bailleur) possibles de chaque site.
  final Map<String, OriginChoice> origins;
  final ReceiptSubmit onSubmit;

  @override
  State<ReceiptWizard> createState() => _ReceiptWizardState();
}

/// Ce que « ReceiptWizard » retient pendant qu'on s'en sert.
class _ReceiptWizardState extends State<ReceiptWizard> {
  final _informationKey = GlobalKey<FormState>();
  final _productsKey = GlobalKey<FormState>();
  final _lotsKey = GlobalKey<FormState>();
  final _pages = PageController();
  int _step = 0;
  final _reference = TextEditingController(
    text: 'REC-${DateTime.now().millisecondsSinceEpoch}',
  );
  final _orderReference = TextEditingController();
  final _notes = TextEditingController();
  final _lines = <_ReceiptLine>[_ReceiptLine()];
  String? _siteId;
  String? _supplierId;
  String? _originId;
  DateTime _receivedOn = DateTime.now();
  bool _saving = false;

  /// Pourquoi on ne peut pas avancer ou enregistrer. Écrit dans la fenêtre,
  /// juste au-dessus des boutons (avant, le message restait caché derrière).
  String? _blockedMessage;

  /// Les origines du site choisi.
  OriginChoice get _origins =>
      widget.origins[_siteId] ?? const OriginChoice(known: false);

  @override
  void dispose() {
    _pages.dispose();
    _reference.dispose();
    _orderReference.dispose();
    _notes.dispose();
    for (final line in _lines) {
      line.dispose();
    }
    super.dispose();
  }

  /// Vérifie, puis enregistre.
  /// Défaut corrigé le 22/12/2026 : à l'étape « Résumé », les formulaires des
  /// étapes 1 à 3 ne sont plus à l'écran. On vérifie donc les valeurs gardées
  /// (site, produits, lots…) et non plus les formulaires absents.
  Future<void> _save() async {
    if (_saving) return;
    final problem = _firstProblem();
    if (problem != null) {
      // On ramène la personne sur l'étape à compléter et on dit pourquoi.
      setState(() => _blockedMessage = problem.message);
      if (problem.step != _step) {
        await _pages.animateToPage(
          problem.step,
          duration: const Duration(milliseconds: 240),
          curve: Curves.easeOut,
        );
        if (mounted) setState(() => _blockedMessage = problem.message);
      }
      return;
    }
    setState(() {
      _saving = true;
      _blockedMessage = null;
    });
    String? failure;
    try {
      final online = await widget.onSubmit({
        'site_id': _siteId,
        if (_supplierId != null) 'supplier_id': _supplierId,
        'origin_id': ?_originId,
        'reference': _reference.text.trim(),
        if (_orderReference.text.trim().isNotEmpty)
          'order_reference': _orderReference.text.trim(),
        'received_on': _isoDate(_receivedOn),
        if (_notes.text.trim().isNotEmpty) 'notes': _notes.text.trim(),
        'items': _lines.map((line) => line.toJson()).toList(),
      });
      if (mounted) Navigator.pop(context, _ReceiptResult(online));
    } on DioException catch (error) {
      failure = _serverMessage(error.response?.data);
    } catch (_) {
      // Toute autre panne : on le dit, sans bloquer les boutons.
      failure = 'La réception n’a pas pu être enregistrée.';
    } finally {
      // Toujours remettre les boutons en marche, quoi qu'il arrive.
      if (mounted) {
        setState(() {
          _saving = false;
          if (failure != null) _blockedMessage = failure;
        });
      }
    }
  }

  /// Lit le message d'erreur du serveur sans planter, quelle que soit
  /// sa forme (liste, texte ou rien du tout).
  static String _serverMessage(Object? data) {
    const fallback = 'La réception n’a pas pu être enregistrée.';
    if (data is! Map) return fallback;
    final errors = data['errors'];
    if (errors is Map && errors.isNotEmpty) {
      final first = errors.values.first;
      if (first is List && first.isNotEmpty) return '${first.first}';
      if (first is String && first.trim().isNotEmpty) return first;
    }
    final message = data['message'];
    if (message is String && message.trim().isNotEmpty) return message;
    return fallback;
  }

  /// Cherche le premier oubli, étape par étape. Rend l'étape à corriger et
  /// la phrase à afficher, ou rien si tout est bon. Avec [onlyStep], ne
  /// regarde que cette étape-là.
  ({int step, String message})? _firstProblem({int? onlyStep}) {
    bool check(int step) => onlyStep == null || onlyStep == step;
    if (check(0)) {
      if (_siteId == null) {
        return (step: 0, message: 'Choisissez le point de dispensation.');
      }
      final origin = originProblem(_origins, _originId);
      if (origin != null) return (step: 0, message: origin);
      if (_reference.text.trim().isEmpty) {
        return (step: 0, message: 'La référence de réception est obligatoire.');
      }
      if (FormFields.label(_reference.text, max: 80) != null) {
        return (step: 0, message: 'La référence de réception est incorrecte.');
      }
      if (FormFields.label(_orderReference.text, optional: true) != null) {
        return (step: 0, message: 'La référence du bon est incorrecte.');
      }
    }
    if (check(1)) {
      for (var index = 0; index < _lines.length; index++) {
        final line = _lines[index];
        final name = 'Produit ${index + 1}';
        if (line.productId == null) {
          return (step: 1, message: '$name : choisissez le produit.');
        }
        if (!_isNumber(line.ordered.text, allowZero: true)) {
          return (step: 1, message: '$name : quantité commandée invalide.');
        }
        if (!_isNumber(line.received.text)) {
          return (
            step: 1,
            message: (line.number(line.received.text) > 0)
                ? '$name : quantité livrée invalide.'
                : '$name : la quantité livrée doit être plus grande que 0.',
          );
        }
      }
    }
    if (check(2)) {
      for (var index = 0; index < _lines.length; index++) {
        final line = _lines[index];
        final name = 'Lot du produit ${index + 1}';
        if (line.batch.text.trim().isEmpty) {
          return (step: 2, message: '$name : le numéro de lot manque.');
        }
        if (FormFields.label(line.batch.text) != null) {
          return (step: 2, message: '$name : numéro de lot incorrect.');
        }
        final expiry = line.expiresOn;
        if (expiry == null || !expiry.isAfter(DateTime.now())) {
          return (
            step: 2,
            message: '$name : choisissez une date de péremption future.',
          );
        }
        if (!_isNumber(line.accepted.text, allowZero: true) ||
            !_isNumber(line.rejected.text, allowZero: true)) {
          return (
            step: 2,
            message:
                '$name : quantités acceptée et rejetée à remplir (0 ou plus).',
          );
        }
        if (line.cost.text.trim().isNotEmpty &&
            !_isNumber(line.cost.text, allowZero: true)) {
          return (step: 2, message: '$name : coût unitaire invalide.');
        }
        final received = line.number(line.received.text);
        final accepted = line.number(line.accepted.text);
        final rejected = line.number(line.rejected.text);
        if ((accepted + rejected - received).abs() > .0001) {
          return (
            step: 2,
            message:
                '$name : acceptée + rejetée doit être égal à la quantité livrée.',
          );
        }
        final hasGap =
            (line.number(line.ordered.text) - received).abs() > .0001 ||
            rejected > 0;
        if (hasGap && FormFields.reason(line.reason.text) != null) {
          return (
            step: 2,
            message:
                '$name : justifiez l’écart ou le rejet (5 lettres au moins).',
          );
        }
      }
    }
    return null;
  }

  /// Dit si le texte est un nombre correct (plus grand que 0, ou 0 permis).
  static bool _isNumber(String value, {bool allowZero = false}) {
    return FormFields.number(value, zero: allowZero) == null;
  }

  @override
  Widget build(BuildContext context) {
    const labels = ['Informations', 'Produits', 'Lots & péremptions', 'Résumé'];
    return SizedBox(
      height: MediaQuery.sizeOf(context).height * .74,
      child: Column(
        children: [
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Row(
              children: List.generate(
                labels.length,
                (index) => Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: AppStepChip(
                    index: index,
                    label: labels[index],
                    current: _step,
                    onTap: () => _goTo(index),
                  ),
                ),
              ),
            ),
          ),
          const SizedBox(height: 8),
          Expanded(
            child: PageView(
              controller: _pages,
              onPageChanged: (index) async {
                if (index > _step && !_validStep(_step)) {
                  await _pages.animateToPage(
                    _step,
                    duration: const Duration(milliseconds: 220),
                    curve: Curves.easeOut,
                  );
                  return;
                }
                setState(() {
                  // Le message ne s'efface que si on change vraiment d'étape
                  // (pas quand on revient sur l'étape refusée).
                  if (index != _step) _blockedMessage = null;
                  _step = index;
                });
              },
              children: [
                _body(
                  Form(
                    key: _informationKey,
                    onChanged: AppChangesScope.onChanged(context),
                    child: Column(
                      children: [
                        AppSelectField<String>(
                          initialValue: _siteId,
                          decoration: const InputDecoration(
                            labelText: 'Point de dispensation destinataire *',
                            prefixIcon: Icon(Icons.location_on_outlined),
                          ),
                          items: widget.sites
                              .map(
                                (site) => DropdownMenuItem(
                                  value: '${site['id']}',
                                  child: Text(
                                    '${site['name']}',
                                    overflow: TextOverflow.ellipsis,
                                  ),
                                ),
                              )
                              .toList(),
                          onChanged: (value) => setState(() {
                            _siteId = value;
                            // Une seule origine possible : elle est déjà mise.
                            _originId = _origins.defaultId;
                            _blockedMessage = null;
                          }),
                          validator: (value) => value == null
                              ? tr('Sélectionnez un point de dispensation.')
                              : null,
                        ),
                        if (_siteId != null) ...[
                          const SizedBox(height: 12),
                          OriginField(
                            choice: _origins,
                            value: _originId,
                            onChanged: (value) => setState(() {
                              _originId = value;
                              _blockedMessage = null;
                            }),
                          ),
                        ],
                        const SizedBox(height: 12),
                        AppSelectField<String>(
                          initialValue: _supplierId,
                          decoration: const InputDecoration(
                            labelText: 'Fournisseur',
                            prefixIcon: Icon(Icons.local_shipping_outlined),
                          ),
                          items: widget.suppliers
                              .map(
                                (supplier) => DropdownMenuItem(
                                  value: '${supplier['id']}',
                                  child: Text('${supplier['name']}'),
                                ),
                              )
                              .toList(),
                          onChanged: (value) => _supplierId = value,
                        ),
                        const SizedBox(height: 12),
                        TextFormField(
                          controller: _reference,
                          decoration: const InputDecoration(
                            labelText: 'Référence de réception *',
                          ),
                          validator: (value) =>
                              value == null || value.trim().isEmpty
                              ? tr('La référence est obligatoire.')
                              : FormFields.label(value, max: 80),
                        ),
                        const SizedBox(height: 12),
                        TextFormField(
                          controller: _orderReference,
                          decoration: const InputDecoration(
                            labelText: 'Référence du bon de commande',
                          ),
                          validator: (value) =>
                              FormFields.label(value, optional: true),
                        ),
                        const SizedBox(height: 12),
                        InkWell(
                          onTap: _saving ? null : _pickReceivedDate,
                          child: InputDecorator(
                            decoration: const InputDecoration(
                              labelText: 'Date de réception',
                              prefixIcon: Icon(Icons.calendar_today_outlined),
                            ),
                            child: Text(_frenchDate(_receivedOn)),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                _body(
                  Form(
                    key: _productsKey,
                    onChanged: AppChangesScope.onChanged(context),
                    child: Column(
                      children: [
                        Row(
                          children: [
                            const Expanded(
                              child: Text(
                                'Produits reçus',
                                style: TextStyle(
                                  fontSize: 16,
                                  fontWeight: FontWeight.w800,
                                ),
                              ),
                            ),
                            AppButton.add(
                              label: 'Produit',
                              compact: true,
                              onPressed: () =>
                                  setState(() => _lines.add(_ReceiptLine())),
                            ),
                          ],
                        ),
                        const SizedBox(height: 10),
                        for (var index = 0; index < _lines.length; index++)
                          _productCard(index),
                      ],
                    ),
                  ),
                ),
                _body(
                  Form(
                    key: _lotsKey,
                    onChanged: AppChangesScope.onChanged(context),
                    child: Column(
                      children: [
                        const Align(
                          alignment: Alignment.centerLeft,
                          child: Text(
                            'Lots et péremptions',
                            style: TextStyle(
                              fontSize: 16,
                              fontWeight: FontWeight.w800,
                            ),
                          ),
                        ),
                        const SizedBox(height: 10),
                        for (var index = 0; index < _lines.length; index++)
                          _lotCard(index),
                      ],
                    ),
                  ),
                ),
                _body(
                  Column(
                    children: [
                      _ReceiptSummaryLine(
                        'Origine (ONG/Bailleur)',
                        _origins.label(_originId) ?? 'Non renseignée',
                      ),
                      _ReceiptSummaryLine(
                        'Fournisseur',
                        widget.suppliers
                                .where((s) => '${s['id']}' == _supplierId)
                                .firstOrNull?['name']
                                ?.toString() ??
                            'Non renseigné',
                      ),
                      _ReceiptSummaryLine('Date', _frenchDate(_receivedOn)),
                      _ReceiptSummaryLine('Référence', _reference.text),
                      _ReceiptSummaryLine(
                        'Commande liée',
                        _orderReference.text,
                      ),
                      for (var index = 0; index < _lines.length; index++)
                        Card(
                          // Un peu d'air entre deux cartes.
                          margin: const EdgeInsets.only(bottom: 10),
                          child: ListTile(
                            title: Text(
                              widget.products
                                      .where(
                                        (p) =>
                                            '${p['id']}' ==
                                            _lines[index].productId,
                                      )
                                      .firstOrNull?['name']
                                      ?.toString() ??
                                  'Produit ${index + 1}',
                            ),
                            subtitle: Text(
                              'Lot ${_lines[index].batch.text} · reçu ${_lines[index].received.text} · accepté ${_lines[index].accepted.text}\nPéremption ${_lines[index].expiresOn == null ? '—' : _frenchDate(_lines[index].expiresOn!)}',
                            ),
                          ),
                        ),
                      TextFormField(
                        controller: _notes,
                        minLines: 2,
                        maxLines: 4,
                        decoration: const InputDecoration(
                          labelText: 'Observations',
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          // Pourquoi on ne passe pas : écrit dans la fenêtre,
          // juste au-dessus des boutons.
          if (_blockedMessage != null)
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 8, 20, 0),
              child: Text(
                _blockedMessage!,
                key: const ValueKey('receipt-blocked-message'),
                style: TextStyle(
                  color: AppTheme.red,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 10, 20, 18),
            child: Row(
              children: [
                Expanded(
                  child: AppButton.cancel(
                    label: _step == 0 ? 'Annuler' : 'Précédent',
                    onPressed: _saving
                        ? null
                        : () => _step == 0
                              ? Navigator.pop(context)
                              : _goTo(_step - 1),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: _step == 3
                      ? AppButton.save(
                          label: 'Enregistrer la réception',
                          loading: _saving,
                          onPressed: _save,
                        )
                      : AppButton.primary(
                          label: 'Suivant',
                          icon: Icons.arrow_forward_rounded,
                          onPressed: _saving ? null : () => _goTo(_step + 1),
                        ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  /// Le contenu de l'étape.
  Widget _body(Widget child) => SingleChildScrollView(
    padding: const EdgeInsets.fromLTRB(20, 12, 20, 20),
    child: child,
  );

  /// La carte d'un produit.
  Widget _productCard(int index) {
    final line = _lines[index];
    return Card(
      // Un peu d'air entre deux cartes.
      margin: const EdgeInsets.only(bottom: 10),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    'Produit ${index + 1}',
                    style: const TextStyle(fontWeight: FontWeight.w800),
                  ),
                ),
                if (_lines.length > 1)
                  IconButton(
                    onPressed: () => setState(() {
                      final removed = _lines.removeAt(index);
                      removed.dispose();
                    }),
                    icon: const Icon(Icons.delete_outline),
                  ),
              ],
            ),
            // Un peu d'air : « Produit 1 » chevauchait le titre du champ.
            const SizedBox(height: 12),
            AppSelectField<String>(
              initialValue: line.productId,
              decoration: const InputDecoration(labelText: 'Produit *'),
              items: widget.products
                  .map(
                    (product) => DropdownMenuItem(
                      value: '${product['id']}',
                      child: Text(
                        '${product['code']} · ${product['name']}',
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                  )
                  .toList(),
              onChanged: (value) => setState(() {
                line.productId = value;
                _blockedMessage = null;
              }),
              validator: (value) =>
                  value == null ? tr('Sélectionnez un produit.') : null,
            ),
            const SizedBox(height: 10),
            Row(
              children: [
                Expanded(
                  child: _numberField(
                    line.ordered,
                    'Commandée',
                    allowZero: true,
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: _numberField(
                    line.received,
                    'Livrée',
                    onChanged: line.followReceived,
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  /// La carte d'un lot.
  Widget _lotCard(int index) {
    final line = _lines[index];
    return Card(
      // Un peu d'air entre deux cartes.
      margin: const EdgeInsets.only(bottom: 10),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          children: [
            Align(
              alignment: Alignment.centerLeft,
              child: Text(
                'Lot — produit ${index + 1}',
                style: const TextStyle(fontWeight: FontWeight.w800),
              ),
            ),
            const SizedBox(height: 8),
            TextFormField(
              controller: line.batch,
              decoration: const InputDecoration(labelText: 'Numéro de lot *'),
              validator: (value) => value == null || value.trim().isEmpty
                  ? tr('Numéro obligatoire.')
                  : FormFields.label(value),
            ),
            const SizedBox(height: 10),
            // La date se choisit dans un calendrier (plus besoin de taper
            // AAAA-MM-JJ). Affichée en JJ/MM/AAAA, envoyée en AAAA-MM-JJ.
            FormField<DateTime>(
              key: ObjectKey(line),
              initialValue: line.expiresOn,
              validator: (value) =>
                  value == null || !value.isAfter(DateTime.now())
                  ? tr('Date future obligatoire.')
                  : null,
              builder: (field) => InkWell(
                key: ValueKey('receipt-expiry-$index'),
                onTap: _saving ? null : () => _pickExpiry(line, field),
                child: InputDecorator(
                  isEmpty: field.value == null,
                  decoration: InputDecoration(
                    labelText: 'Date de péremption *',
                    hintText: 'JJ/MM/AAAA',
                    prefixIcon: const Icon(Icons.event_outlined),
                    errorText: field.errorText,
                  ),
                  child: Text(
                    field.value == null ? '' : _frenchDate(field.value!),
                  ),
                ),
              ),
            ),
            const SizedBox(height: 10),
            Row(
              children: [
                Expanded(
                  child: _numberField(
                    line.accepted,
                    'Acceptée',
                    allowZero: true,
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: _numberField(
                    line.rejected,
                    'Rejetée',
                    allowZero: true,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),
            _numberField(
              line.cost,
              'Coût unitaire',
              allowZero: true,
              optional: true,
            ),
            const SizedBox(height: 10),
            TextFormField(
              controller: line.reason,
              minLines: 2,
              maxLines: 3,
              decoration: const InputDecoration(
                labelText: 'Justification si écart ou rejet',
              ),
              validator: (value) {
                final hasGap =
                    (line.number(line.ordered.text) -
                                line.number(line.received.text))
                            .abs() >
                        .0001 ||
                    line.number(line.rejected.text) > 0;
                return hasGap && FormFields.reason(value) != null
                    ? tr('Justifiez l’écart ou le rejet.')
                    : null;
              },
            ),
          ],
        ),
      ),
    );
  }

  /// Dit si l'étape est bien remplie. Sinon, écrit pourquoi au-dessus
  /// des boutons et entoure de rouge les cases à corriger.
  bool _validStep(int step) {
    final form = switch (step) {
      0 => _informationKey.currentState,
      1 => _productsKey.currentState,
      2 => _lotsKey.currentState,
      _ => null,
    };
    // Met en rouge les cases de l'étape affichée (si elle est à l'écran).
    final formValid = form?.validate() ?? true;
    final problem = _firstProblem(onlyStep: step);
    if (problem == null && formValid) {
      setState(() => _blockedMessage = null);
      return true;
    }
    setState(
      () =>
          _blockedMessage = problem?.message ?? 'Vérifiez les champs en rouge.',
    );
    return false;
  }

  /// Une case pour un nombre.
  Widget _numberField(
    TextEditingController controller,
    String label, {
    bool allowZero = false,
    bool optional = false,
    ValueChanged<String>? onChanged,
  }) => TextFormField(
    controller: controller,
    keyboardType: const TextInputType.numberWithOptions(decimal: true),
    decoration: InputDecoration(labelText: label),
    onChanged: onChanged,
    // Une case facultative (le coût) peut rester vide.
    validator: (value) =>
        FormFields.number(value, zero: allowZero, optional: optional),
  );

  /// Change d'étape. Pour avancer de plusieurs étapes d'un coup (par les
  /// onglets du haut), chaque étape sautée doit être remplie : sinon on
  /// s'arrête sur la première incomplète et on dit pourquoi.
  Future<void> _goTo(int target) async {
    String? stopMessage;
    if (target > _step) {
      if (!_validStep(_step)) return;
      for (var step = _step + 1; step < target; step++) {
        final problem = _firstProblem(onlyStep: step);
        if (problem != null) {
          target = step;
          stopMessage = problem.message;
          break;
        }
      }
    }
    await _pages.animateToPage(
      target,
      duration: const Duration(milliseconds: 240),
      curve: Curves.easeOut,
    );
    if (stopMessage != null && mounted) {
      setState(() => _blockedMessage = stopMessage);
    }
  }

  /*
    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(20, 12, 20, 24),
      child: Form(
        key: _formKey,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            AppSelectField<String>(
              decoration: const InputDecoration(
                labelText: 'Site destinataire',
                prefixIcon: Icon(Icons.location_on_outlined),
              ),
              items: widget.sites
                  .map(
                    (site) => DropdownMenuItem(
                      value: '${site['id']}',
                      child: Text('${site['name']}', overflow: TextOverflow.ellipsis),
                    ),
                  )
                  .toList(),
              onChanged: (value) => _siteId = value,
              validator: (value) => value == null ? tr('Sélectionnez un site.') : null,
            ),
            const SizedBox(height: 12),
            AppSelectField<String>(
              decoration: const InputDecoration(
                labelText: 'Fournisseur / origine',
                prefixIcon: Icon(Icons.local_shipping_outlined),
              ),
              items: widget.suppliers
                  .map(
                    (supplier) => DropdownMenuItem(
                      value: '${supplier['id']}',
                      child: Text('${supplier['name']}'),
                    ),
                  )
                  .toList(),
              onChanged: (value) => _supplierId = value,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _reference,
              decoration: const InputDecoration(labelText: 'Référence de réception'),
              validator: (value) => value == null || value.trim().isEmpty
                  ? tr('La référence est obligatoire.')
                  : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _orderReference,
              decoration: const InputDecoration(labelText: 'Référence du bon de commande'),
            ),
            const SizedBox(height: 12),
            InkWell(
              onTap: _saving ? null : _pickReceivedDate,
              borderRadius: BorderRadius.circular(12),
              child: InputDecorator(
                decoration: const InputDecoration(
                  labelText: 'Date de réception',
                  prefixIcon: Icon(Icons.calendar_today_outlined),
                ),
                child: Text(_date(_receivedOn)),
              ),
            ),
            const SizedBox(height: 16),
            Row(
              children: [
                const Expanded(
                  child: Text(
                    'Produits et lots',
                    style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800),
                  ),
                ),
                AppButton.add(
                  label: 'Ligne',
                  compact: true,
                  onPressed: () => setState(() => _lines.add(_ReceiptLine())),
                ),
              ],
            ),
            const SizedBox(height: 10),
            for (var index = 0; index < _lines.length; index++)
              _ReceiptLineCard(
                key: ObjectKey(_lines[index]),
                index: index,
                line: _lines[index],
                products: widget.products,
                onRemove: _lines.length == 1
                    ? null
                    : () => setState(() {
                        final removed = _lines.removeAt(index);
                        removed.dispose();
                      }),
              ),
            TextFormField(
              controller: _notes,
              minLines: 2,
              maxLines: 4,
              decoration: const InputDecoration(labelText: 'Observations'),
            ),
            if (_error != null) ...[
              const SizedBox(height: 12),
              Text(_error!, style: const TextStyle(color: AppTheme.red)),
            ],
            const SizedBox(height: 20),
            Row(
              children: [
                Expanded(
                  child: AppButton.cancel(
                    onPressed: _saving ? null : () => Navigator.pop(context),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: AppButton.save(
                    label: 'Enregistrer',
                    loading: _saving,
                    onPressed: _save,
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

*/

  /// Ouvre le calendrier pour la date de péremption d'un lot.
  Future<void> _pickExpiry(
    _ReceiptLine line,
    FormFieldState<DateTime> field,
  ) async {
    final today = DateTime.now();
    final tomorrow = DateTime(today.year, today.month, today.day + 1);
    final selected = await showDatePicker(
      context: context,
      initialDate:
          line.expiresOn ?? DateTime(today.year + 1, today.month, today.day),
      firstDate: tomorrow,
      lastDate: DateTime(today.year + 30),
      helpText: tr('Date de péremption'),
    );
    if (selected == null || !mounted) return;
    line.expiresOn = selected;
    field.didChange(selected);
    setState(() => _blockedMessage = null);
  }

  /// Choisit la date d'arrivée.
  Future<void> _pickReceivedDate() async {
    final selected = await showDatePicker(
      context: context,
      initialDate: _receivedOn,
      firstDate: DateTime.now().subtract(const Duration(days: 3650)),
      lastDate: DateTime.now(),
      helpText: tr('Date de réception'),
    );
    if (selected != null && mounted) {
      setState(() => _receivedOn = selected);
    }
  }
}

/// Écrit une date pour le serveur : AAAA-MM-JJ.
String _isoDate(DateTime value) =>
    '${value.year.toString().padLeft(4, '0')}-${value.month.toString().padLeft(2, '0')}-${value.day.toString().padLeft(2, '0')}';

/// Écrit une date pour la personne : JJ/MM/AAAA.
String _frenchDate(DateTime value) =>
    '${value.day.toString().padLeft(2, '0')}/${value.month.toString().padLeft(2, '0')}/${value.year.toString().padLeft(4, '0')}';

/// Une ligne de réception : un lot et sa quantité.
class _ReceiptLine {
  final batch = TextEditingController();

  /// La date de péremption choisie dans le calendrier.
  DateTime? expiresOn;
  final ordered = TextEditingController(text: '0');
  final received = TextEditingController();
  final accepted = TextEditingController();
  final rejected = TextEditingController(text: '0');

  /// Ce que la quantité acceptée valait quand on l'a recopiée pour la dernière fois.
  String _copiedAccepted = '';

  /// « Acceptée » suit « Livrée » tant que la personne ne l'a pas changée
  /// elle-même. Avant, seul le premier chiffre était recopié : 20 livrés
  /// donnaient « Acceptée : 2 » (vu au téléphone le 22/12/2026).
  void followReceived(String value) {
    if (accepted.text.isEmpty || accepted.text == _copiedAccepted) {
      accepted.text = value;
      _copiedAccepted = value;
    }
  }

  final cost = TextEditingController();
  final reason = TextEditingController();
  String? productId;

  /// Prépare la ligne pour le serveur.
  Map<String, dynamic> toJson() => {
    'product_id': productId,
    'batch_number': batch.text.trim(),
    'expires_on': expiresOn == null ? null : _isoDate(expiresOn!),
    'quantity_ordered': number(ordered.text),
    'quantity_received': number(received.text),
    'quantity_accepted': number(accepted.text),
    'quantity_rejected': number(rejected.text),
    if (cost.text.trim().isNotEmpty) 'unit_cost': number(cost.text),
    if (reason.text.trim().isNotEmpty) 'discrepancy_reason': reason.text.trim(),
  };

  /// Lit un nombre.
  double number(String value) =>
      double.tryParse(value.replaceAll(',', '.')) ?? 0;

  /// Libère les cases quand la ligne disparaît.
  void dispose() {
    batch.dispose();
    ordered.dispose();
    received.dispose();
    accepted.dispose();
    rejected.dispose();
    cost.dispose();
    reason.dispose();
  }
}

/// Une ligne du résumé.
class _ReceiptSummaryLine extends StatelessWidget {
  const _ReceiptSummaryLine(this.label, this.value);
  final String label, value;
  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 6),
    child: Row(
      children: [
        SizedBox(
          width: 120,
          child: Text(label, style: TextStyle(color: AppTheme.muted)),
        ),
        Expanded(
          child: Text(
            value.trim().isEmpty ? '—' : value,
            style: const TextStyle(fontWeight: FontWeight.w700),
          ),
        ),
      ],
    ),
  );
}

/* Legacy line card retained temporarily as migration reference.
/// La carte d'une ligne de réception.
class _ReceiptLineCard extends StatelessWidget {
  const _ReceiptLineCard({
    super.key,
    required this.index,
    required this.line,
    required this.products,
    this.onRemove,
  });

  final int index;
  final _ReceiptLine line;
  final List<Map<String, dynamic>> products;
  final VoidCallback? onRemove;

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    'Ligne ${index + 1}',
                    style: const TextStyle(fontWeight: FontWeight.w800),
                  ),
                ),
                if (onRemove != null)
                  AppIconAction(
                    icon: Icons.delete_outline_rounded,
                    tooltip: tr('Retirer la ligne'),
                    color: AppActionColor.red,
                    onPressed: onRemove,
                  ),
              ],
            ),
            const SizedBox(height: 8),
            AppSelectField<String>(
              decoration: const InputDecoration(
                labelText: 'Médicament / produit',
              ),
              items: products
                  .map(
                    (product) => DropdownMenuItem(
                      value: '${product['id']}',
                      child: Text(
                        '${product['code']} · ${product['name']}',
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                  )
                  .toList(),
              onChanged: (value) => line.productId = value,
              validator: (value) =>
                  value == null ? tr('Sélectionnez un produit.') : null,
            ),
            const SizedBox(height: 10),
            TextFormField(
              controller: line.batch,
              decoration: const InputDecoration(labelText: 'Numéro de lot'),
              validator: (value) => value == null || value.trim().isEmpty
                  ? tr('Le numéro de lot est obligatoire.')
                  : null,
            ),
            const SizedBox(height: 10),
            TextFormField(
              controller: line.expiry,
              keyboardType: TextInputType.datetime,
              decoration: const InputDecoration(
                labelText: 'Date de péremption',
                hintText: 'AAAA-MM-JJ',
              ),
              validator: (value) {
                final parsed = DateTime.tryParse(value ?? '');
                return parsed == null || !parsed.isAfter(DateTime.now())
                    ? tr('Saisissez une date future au format AAAA-MM-JJ.')
                    : null;
              },
            ),
            const SizedBox(height: 10),
            Row(
              children: [
                Expanded(
                  child: _numberField(
                    line.ordered,
                    'Commandée',
                    allowZero: true,
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: _numberField(
                    line.received,
                    'Reçue',
                    onChanged: line.followReceived,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),
            Row(
              children: [
                Expanded(
                  child: _numberField(
                    line.accepted,
                    'Acceptée',
                    allowZero: true,
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: _numberField(
                    line.rejected,
                    'Rejetée',
                    allowZero: true,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),
            _numberField(line.cost, 'Coût unitaire', allowZero: true),
            const SizedBox(height: 10),
            TextFormField(
              controller: line.reason,
              minLines: 2,
              maxLines: 3,
              decoration: const InputDecoration(
                labelText: 'Justification si écart ou rejet',
              ),
              validator: (value) {
                final ordered = line.number(line.ordered.text);
                final received = line.number(line.received.text);
                final rejected = line.number(line.rejected.text);
                final hasDiscrepancy =
                    (ordered - received).abs() > .0001 || rejected > 0;
                return hasDiscrepancy &&
                        (value == null || value.trim().length < 5)
                    ? tr('Justifiez l’écart ou le rejet.')
                    : null;
              },
            ),
          ],
        ),
      ),
    );
  }

  /// Une case pour un nombre.
  static Widget _numberField(
    TextEditingController controller,
    String label, {
    bool allowZero = false,
    ValueChanged<String>? onChanged,
  }) {
    return TextFormField(
      controller: controller,
      keyboardType: const TextInputType.numberWithOptions(decimal: true),
      decoration: InputDecoration(labelText: label),
      onChanged: onChanged,
      validator: (value) {
        final number = double.tryParse((value ?? '').replaceAll(',', '.'));
        if (number == null || (allowZero ? number < 0 : number <= 0)) {
          return allowZero ? '≥ 0 requis' : '> 0 requis';
        }
        return null;
      },
    );
  }
}
*/
