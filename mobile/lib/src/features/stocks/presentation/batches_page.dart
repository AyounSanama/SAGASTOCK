import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';
import '../../../core/data/never_loaded.dart';
import '../../../core/security/form_fields.dart';
import '../../../core/security/account_fields.dart';
import '../../../core/widgets/app_date_field.dart';

import '../../../core/sync/refresh_after_sync.dart';
import '../../../core/theme/app_tokens.dart';

import '../../../core/access/application_access.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../../core/widgets/app_navigation_drawer.dart';
import '../../auth/data/auth_service.dart';
import '../data/stock_service.dart';
import '../../../core/widgets/app_pagination.dart';
import '../../../core/widgets/app_select_field.dart';
import '../../../core/widgets/app_search_field.dart';
import '../data/stock_origin.dart';
import 'origin_field.dart';
import 'stock_movement_form.dart' show stockServerError;
import '../../../core/localization/app_texts.dart';

/// La page des lots.
class BatchesPage extends StatefulWidget {
  const BatchesPage({super.key});

  @override
  State<BatchesPage> createState() => _BatchesPageState();
}

/// Ce que « BatchesPage » retient pendant qu'on s'en sert.
class _BatchesPageState extends State<BatchesPage> with RefreshAfterSync {
  final _service = StockService();
  final _search = TextEditingController();
  List<Map<String, dynamic>> _organizations = [];
  List<Map<String, dynamic>> _batches = [];
  Map<String, dynamic>? _user;
  String? _organizationId;
  String _status = '';
  bool _loading = true;
  String? _error;

  /// Dit si la personne peut modifier.
  bool get _canManage => ApplicationAccess.allows(_user, 'batches.manage');

  @override
  void initState() {
    super.initState();
    refreshWhenStockMoves(() => _load(spinner: false));
    _initialize();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  /// Prépare l'écran.
  Future<void> _initialize() async {
    try {
      _user = await AuthService().cachedUser();
      _organizations = await _service.organizations();
      _organizationId = _organizations.isEmpty
          ? null
          : '${_organizations.first['id']}';
      await _load();
    } catch (_) {
      // La roue s'arrête et le message s'affiche.
      if (mounted) {
        setState(() {
          _loading = false;
          _error = 'Impossible de charger les lots.';
        });
      }
    }
  }

  /// Montre un petit message en bas de l'écran.
  void _message(String text) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text)));
  }

  /// Une phrase simple pour une erreur du serveur ou du réseau.
  String _errorText(Object error, String fallback) {
    if (error is! DioException) return fallback;
    final response = error.response;
    if (response == null) return 'Pas d’Internet. Réessayez plus tard.';
    if (response.statusCode == 403) {
      return 'Votre rôle ne permet pas cette action.';
    }
    final data = response.data;
    if (data is Map && data['message'] is String) {
      final message = data['message'] as String;
      if (message.isNotEmpty) return message;
    }
    return fallback;
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load({bool spinner = true}) async {
    if (_organizationId == null) {
      if (mounted) setState(() => _loading = false);
      return;
    }
    setState(() {
      if (spinner) _loading = true;
      _error = null;
    });
    try {
      _batches = await _service.batches(
        _organizationId!,
        search: _search.text,
        status: _status,
      );
    } on DioException catch (error) {
      _error = error.response?.statusCode == 403
          ? 'Vous n’avez pas la permission de consulter les lots.'
          : 'Chargement des lots impossible.';
    } catch (_) {
      _error = 'Chargement des lots impossible.';
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Ouvre le formulaire.
  Future<void> _openForm([Map<String, dynamic>? batch]) async {
    final organizationId = _organizationId;
    if (organizationId == null) {
      _message('Choisissez d’abord une organisation.');
      return;
    }
    final bool? saved;
    try {
      saved = await openBatchForm(
        context,
        service: _service,
        organizationId: organizationId,
        batch: batch,
      );
    } catch (error) {
      _message(
        _errorText(error, 'Impossible de préparer le formulaire du lot.'),
      );
      return;
    }
    if (saved != null) {
      await _load();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              !saved
                  ? 'Lot enregistré, en attente de synchronisation.'
                  : batch == null
                  ? 'Lot ajouté avec succès.'
                  : 'Lot mis à jour.',
            ),
          ),
        );
      }
    }
  }

  /// Archive ou ressort, après confirmation.
  Future<void> _archiveOrRestore(Map<String, dynamic> batch) async {
    final archived = _status == 'archived';
    final confirmed = await showAppDialogAsFormSheet<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(archived ? 'Restaurer le lot ?' : 'Archiver le lot ?'),
        content: const Text(
          'Les mouvements et l’historique resteront conservés. Aucune donnée ne sera supprimée définitivement.',
        ),
        actions: [
          AppButton.cancel(
            compact: true,
            onPressed: () => Navigator.pop(context, false),
          ),
          _archiveButton(
            archived: archived,
            onPressed: () => Navigator.pop(context, true),
          ),
        ],
      ),
    );
    final organizationId = _organizationId;
    if (confirmed != true || organizationId == null) return;
    try {
      final online = archived
          ? await _service.restoreBatch(organizationId, '${batch['id']}')
          : await _service.archiveBatch(organizationId, '${batch['id']}');
      _message(
        !online
            ? 'Action enregistrée, en attente de synchronisation.'
            : archived
            ? 'Lot restauré.'
            : 'Lot archivé.',
      );
    } catch (error) {
      _message(
        _errorText(
          error,
          archived ? 'Restauration impossible.' : 'Archivage impossible.',
        ),
      );
    }
    await _load();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    drawer: AppNavigationDrawer.forPage(context),
    appBar: AppBar(title: const Text('Lots pharmaceutiques')),
    floatingActionButton: _canManage && _status != 'archived'
        ? AppFab(onPressed: _openForm, tooltip: tr('Ajouter un lot'))
        : null,
    body: RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 18, 16, 100),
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
                _load();
              },
            ),
          const SizedBox(height: 14),
          AppSearchField(
            controller: _search,
            hint: 'Rechercher un lot ou un produit',
            options: () => _batches.expand(
              (batch) => [
                '${batch['product']?['name']}',
                '${batch['batch_number']}',
              ],
            ),
            source: 'stock',
            onSubmitted: (_) => _load(),
          ),
          const SizedBox(height: 14),
          AppSelectField<String>(
            initialValue: _status,
            decoration: const InputDecoration(labelText: 'Statut'),
            items: const [
              DropdownMenuItem(value: '', child: Text('Tous les lots actifs')),
              DropdownMenuItem(value: 'available', child: Text('Disponibles')),
              DropdownMenuItem(
                value: 'quarantine',
                child: Text('En quarantaine'),
              ),
              DropdownMenuItem(value: 'expired', child: Text('Périmés')),
              DropdownMenuItem(value: 'destroyed', child: Text('Détruits')),
              DropdownMenuItem(value: 'archived', child: Text('Archivés')),
            ],
            onChanged: (value) {
              _status = value ?? '';
              _load();
            },
          ),
          const SizedBox(height: 18),
          if (_loading)
            const Center(
              child: Padding(
                padding: EdgeInsets.all(32),
                child: CircularProgressIndicator(),
              ),
            )
          else if (_error != null)
            _EmptyState(icon: Icons.error_outline, message: _error!)
          else if (_batches.isEmpty)
            _EmptyState(
              icon: Icons.inventory_2_outlined,
              message: NeverLoaded.text(
                StockService.batchListKey('$_organizationId', status: _status),
                'Aucun lot ne correspond aux critères.',
              ),
            )
          else
            AppPagedList(
              name: 'batches-$_organizationId-$_status-${_search.text}',
              items: _batches,
              builder: _batchCard,
            ),
        ],
      ),
    ),
  );

  /// « Archiver » est rouge ; « Restaurer » ne l'est pas : il ne retire rien.
  Widget _archiveButton({
    required bool archived,
    required VoidCallback onPressed,
  }) => archived
      ? AppButton.validate(
          compact: true,
          label: 'Restaurer',
          icon: Icons.restore_rounded,
          onPressed: onPressed,
        )
      : AppButton.archive(compact: true, onPressed: onPressed);

  /// La carte d'un lot.
  Widget _batchCard(Map<String, dynamic> batch) {
    final expiry = DateTime.tryParse('${batch['expires_on']}');
    final days = expiry?.difference(DateTime.now()).inDays;
    final urgent = days != null && days <= 90;
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                CircleAvatar(
                  backgroundColor: urgent
                      ? Theme.of(context).colorScheme.errorContainer
                      : null,
                  child: Icon(
                    Icons.inventory_2_outlined,
                    color: urgent ? Theme.of(context).colorScheme.error : null,
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        '${batch['product']?['name'] ?? 'Produit'}',
                        style: Theme.of(context).textTheme.titleMedium
                            ?.copyWith(fontWeight: FontWeight.w800),
                      ),
                      Text('Lot ${batchName(batch)}'),
                    ],
                  ),
                ),
                Chip(label: Text(batchStatusLabel('${batch['status']}'))),
              ],
            ),
            const SizedBox(height: 10),
            Text(
              'Expiration : ${frenchDateText(batch['expires_on'])} • Fournisseur : ${batch['supplier']?['name'] ?? 'Non renseigné'}',
              style: TextStyle(
                color: urgent ? Theme.of(context).colorScheme.error : null,
                fontWeight: urgent ? FontWeight.w700 : null,
              ),
            ),
            if (_canManage) ...[
              const SizedBox(height: 12),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  if (_status != 'archived')
                    AppButton.edit(
                      compact: true,
                      onPressed: () => _openForm(batch),
                    ),
                  _archiveButton(
                    archived: _status == 'archived',
                    onPressed: () => _archiveOrRestore(batch),
                  ),
                ],
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// Ouvre la fenêtre d'un lot, pour cette page et pour celle du stock.
/// Rend vrai si le serveur l'a reçu, faux s'il attend le réseau, rien si on annule.
Future<bool?> openBatchForm(
  BuildContext context, {
  required StockService service,
  required String organizationId,
  Map<String, dynamic>? batch,
}) async {
  final options = await service.batchOptions(organizationId);
  final origins = await service.batchOrigins(organizationId);
  if (!context.mounted) return null;
  // vrai : reçu par le serveur ; faux : gardé, en attente du réseau.
  return showAppFormSheet<bool>(
    context: context,
    title: batch == null ? 'Ajouter un lot' : 'Modifier le lot',
    description:
        'Renseignez les informations de traçabilité et la date d’expiration.',
    builder: (context) => _BatchForm(
      batch: batch,
      products: options['products'] ?? const [],
      suppliers: options['suppliers'] ?? const [],
      origins: origins,
      onSubmit:
          ({
            required productId,
            supplierId,
            required batchNumber,
            manufacturedOn,
            required expiresOn,
            unitCost,
            currency,
            origin,
            originId,
            required status,
          }) => service.saveBatch(
            organizationId,
            id: batch?['id']?.toString(),
            productId: productId,
            supplierId: supplierId,
            batchNumber: batchNumber,
            manufacturedOn: manufacturedOn,
            expiresOn: expiresOn,
            unitCost: unitCost,
            currency: currency,
            origin: origin,
            originId: originId,
            originLabel: origins.label(originId),
            status: status,
            current: batch,
            product: (options['products'] ?? const [])
                .where((item) => '${item['id']}' == productId)
                .firstOrNull,
          ),
    ),
  );
}

/// Demande si on range le lot aux archives.
Future<bool> confirmBatchArchive(BuildContext context) async =>
    await showAppDialogAsFormSheet<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Archiver le lot ?'),
        content: const Text(
          'Les mouvements et l’historique resteront conservés. Aucune donnée ne sera supprimée définitivement.',
        ),
        actions: [
          AppButton.cancel(
            compact: true,
            onPressed: () => Navigator.pop(context, false),
          ),
          AppButton.archive(
            compact: true,
            onPressed: () => Navigator.pop(context, true),
          ),
        ],
      ),
    ) ??
    false;

/// Envoie le lot. Rend vrai si le serveur l'a reçu, faux s'il attend le
/// réseau (gardé sur le téléphone).
typedef _BatchSubmit =
    Future<bool> Function({
      required String productId,
      String? supplierId,
      required String batchNumber,
      DateTime? manufacturedOn,
      required DateTime expiresOn,
      double? unitCost,
      String? currency,
      String? origin,
      String? originId,
      required String status,
    });

/// Le formulaire d'un lot.
class _BatchForm extends StatefulWidget {
  const _BatchForm({
    required this.batch,
    required this.products,
    required this.suppliers,
    required this.origins,
    required this.onSubmit,
  });
  final Map<String, dynamic>? batch;
  final List<Map<String, dynamic>> products;
  final List<Map<String, dynamic>> suppliers;

  /// Les origines (ONG/Bailleur) à proposer.
  final OriginChoice origins;
  final _BatchSubmit onSubmit;
  @override
  State<_BatchForm> createState() => _BatchFormState();
}

/// Ce que « _BatchForm » retient pendant qu'on s'en sert.
class _BatchFormState extends State<_BatchForm> {
  final _key = GlobalKey<FormState>();
  late final TextEditingController _number;
  late final TextEditingController _cost;
  late final TextEditingController _currency;
  late final TextEditingController _origin;
  String? _productId;
  String? _supplierId;
  String? _originId;

  /// Les origines proposées, avec celle du lot si elle n'est plus dans la liste.
  late final OriginChoice _origins;
  DateTime? _manufacturedOn;
  DateTime? _expiresOn;
  String _status = 'available';
  bool _saving = false;
  String? _error;

  /// Les produits proposés, avec celui du lot s'il n'est plus actif.
  late final List<Map<String, dynamic>> _products;

  /// Les fournisseurs proposés, avec celui du lot s'il n'est plus actif.
  late final List<Map<String, dynamic>> _suppliers;

  /// Ajoute à la liste l'élément déjà choisi s'il y manque,
  /// sinon la liste déroulante plante (écran rouge).
  static List<Map<String, dynamic>> _withCurrent(
    List<Map<String, dynamic>> items,
    String? id,
    Object? current,
    String fallbackName,
  ) {
    if (id == null || items.any((item) => '${item['id']}' == id)) return items;
    final name = current is Map ? current['name'] : null;
    return [
      ...items,
      {'id': id, 'name': '${name ?? fallbackName} (inactif)'},
    ];
  }

  @override
  void initState() {
    super.initState();
    final batch = widget.batch;
    _number = TextEditingController(text: batch?['batch_number']?.toString());
    _cost = TextEditingController(text: batch?['unit_cost']?.toString());
    _currency = TextEditingController(text: batch?['currency']?.toString());
    _origin = TextEditingController(text: batch?['origin']?.toString());
    _productId = batch?['product_id']?.toString();
    _supplierId = batch?['supplier_id']?.toString();
    _manufacturedOn = DateTime.tryParse('${batch?['manufactured_on'] ?? ''}');
    _expiresOn = DateTime.tryParse('${batch?['expires_on'] ?? ''}');
    _status = batch?['status']?.toString() ?? 'available';
    _products = _withCurrent(
      widget.products,
      _productId,
      batch?['product'],
      'Produit',
    );
    _originId = batch == null
        ? widget.origins.defaultId
        : batch['origin_id']?.toString();
    _origins = widget.origins.label(_originId) != null || _originId == null
        ? widget.origins
        : OriginChoice(
            origins: [
              ...widget.origins.origins,
              {'id': _originId, 'label': originLabel(batch) ?? '—'},
            ],
          );
    _suppliers = _withCurrent(
      widget.suppliers,
      _supplierId,
      batch?['supplier'],
      'Fournisseur',
    );
  }

  @override
  void dispose() {
    _number.dispose();
    _cost.dispose();
    _currency.dispose();
    _origin.dispose();
    super.dispose();
  }

  /// Ouvre le calendrier.
  Future<void> _pickDate(bool expiry) async {
    final value = await showDatePicker(
      context: context,
      initialDate: expiry
          ? (_expiresOn ?? DateTime.now().add(const Duration(days: 365)))
          : (_manufacturedOn ?? DateTime.now()),
      firstDate: DateTime(2000),
      lastDate: DateTime.now().add(const Duration(days: 3650)),
    );
    if (value != null) {
      setState(() => expiry ? _expiresOn = value : _manufacturedOn = value);
    }
  }

  /// Vérifie, puis enregistre.
  Future<void> _save() async {
    if (!(_key.currentState?.validate() ?? false)) return;
    if (_expiresOn == null) {
      setState(() => _error = 'La date d’expiration est obligatoire.');
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final online = await widget.onSubmit(
        productId: _productId!,
        supplierId: _supplierId,
        batchNumber: AccountFields.tidy(_number.text),
        manufacturedOn: _manufacturedOn,
        expiresOn: _expiresOn!,
        unitCost: FormFields.parse(_cost.text),
        currency: _currency.text,
        origin: _origin.text,
        originId: _originId,
        status: _status,
      );
      if (mounted) Navigator.pop(context, online);
    } on DioException catch (error) {
      if (!mounted) return;
      setState(() {
        _saving = false;
        _error = error.response?.statusCode == 422
            ? stockServerError(error.response?.data) ??
                  'Vérifiez l’unicité du lot et la cohérence des dates.'
            : error.response == null
            ? 'Pas d’Internet. Le lot n’a pas été enregistré.'
            : 'Enregistrement impossible.';
      });
    } catch (_) {
      if (mounted) {
        setState(() {
          _saving = false;
          _error = 'Enregistrement impossible.';
        });
      }
    }
  }

  /// Écrit une date.
  String _date(DateTime? value) => value == null
      ? 'Sélectionner une date'
      : value.toIso8601String().split('T').first;

  @override
  Widget build(BuildContext context) => SingleChildScrollView(
    padding: const EdgeInsets.all(20),
    child: Form(
      key: _key,
      child: Column(
        children: [
          AppSelectField<String>(
            initialValue: _productId,
            decoration: const InputDecoration(labelText: 'Produit médical *'),
            items: _products
                .map(
                  (item) => DropdownMenuItem(
                    value: '${item['id']}',
                    child: Text('${item['name']}'),
                  ),
                )
                .toList(),
            onChanged: (value) => _productId = value,
            validator: (value) =>
                value == null ? tr('Sélectionnez un produit.') : null,
          ),
          const SizedBox(height: 14),
          TextFormField(
            controller: _number,
            decoration: const InputDecoration(labelText: 'Numéro de lot *'),
            validator: FormFields.label,
          ),
          const SizedBox(height: 14),
          AppSelectField<String>(
            initialValue: _supplierId,
            decoration: const InputDecoration(labelText: 'Fournisseur'),
            items: [
              const DropdownMenuItem<String>(
                value: null,
                child: Text('Non renseigné'),
              ),
              ..._suppliers.map(
                (item) => DropdownMenuItem(
                  value: '${item['id']}',
                  child: Text('${item['name']}'),
                ),
              ),
            ],
            onChanged: (value) => _supplierId = value,
          ),
          const SizedBox(height: 14),
          Row(
            children: [
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: () => _pickDate(false),
                  icon: const Icon(Icons.calendar_month_outlined),
                  label: Text('Fabrication : ${_date(_manufacturedOn)}'),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: () => _pickDate(true),
                  icon: const Icon(Icons.event_busy_outlined),
                  label: Text('Expiration : ${_date(_expiresOn)}'),
                ),
              ),
            ],
          ),
          if (_expiresOn == null)
            Align(
              alignment: Alignment.centerLeft,
              child: Text(
                'La date d’expiration est obligatoire.',
                style: TextStyle(color: AppColors.dangerText),
              ),
            ),
          const SizedBox(height: 14),
          Row(
            children: [
              Expanded(
                child: TextFormField(
                  controller: _cost,
                  keyboardType: const TextInputType.numberWithOptions(
                    decimal: true,
                  ),
                  decoration: const InputDecoration(labelText: 'Coût unitaire'),
                  validator: (value) =>
                      FormFields.number(value, zero: true, optional: true),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: TextFormField(
                  controller: _currency,
                  maxLength: 3,
                  textCapitalization: TextCapitalization.characters,
                  decoration: const InputDecoration(labelText: 'Devise'),
                ),
              ),
            ],
          ),
          const SizedBox(height: 14),
          OriginField(
            choice: _origins,
            value: _originId,
            required: widget.batch == null,
            onChanged: (value) => setState(() => _originId = value),
          ),
          const SizedBox(height: 14),
          TextFormField(
            controller: _origin,
            decoration: const InputDecoration(labelText: 'Origine'),
          ),
          const SizedBox(height: 14),
          AppSelectField<String>(
            initialValue: _status,
            decoration: const InputDecoration(labelText: 'Statut'),
            items: const [
              DropdownMenuItem(value: 'available', child: Text('Disponible')),
              DropdownMenuItem(value: 'quarantine', child: Text('Quarantaine')),
              DropdownMenuItem(value: 'expired', child: Text('Périmé')),
              DropdownMenuItem(value: 'destroyed', child: Text('Détruit')),
            ],
            onChanged: (value) => _status = value ?? _status,
          ),
          if (_error != null) ...[
            const SizedBox(height: 12),
            Text(
              _error!,
              style: TextStyle(color: Theme.of(context).colorScheme.error),
            ),
          ],
          const SizedBox(height: 20),
          Row(
            children: [
              Expanded(
                child: AppButton.cancel(
                  onPressed: _saving ? null : () => Navigator.pop(context),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: AppButton.save(loading: _saving, onPressed: _save),
              ),
            ],
          ),
        ],
      ),
    ),
  );
}

/// Ce qu'on montre quand il n'y a rien.
class _EmptyState extends StatelessWidget {
  const _EmptyState({required this.icon, required this.message});
  final IconData icon;
  final String message;
  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(28),
      child: Column(
        children: [
          Icon(icon, size: 40),
          const SizedBox(height: 10),
          Text(message, textAlign: TextAlign.center),
        ],
      ),
    ),
  );
}

/// Le nom français de l'état d'un lot (le serveur envoie « available »…).
String batchStatusLabel(String status) => switch (status) {
  'available' => 'Disponible',
  'quarantine' => 'Quarantaine',
  'expired' => 'Périmé',
  'destroyed' => 'Détruit',
  'archived' => 'Archivé',
  _ => status,
};
