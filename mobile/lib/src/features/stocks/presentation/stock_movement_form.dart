// Le formulaire « Nouveau mouvement de stock » du téléphone.
import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';
import '../../../core/security/form_fields.dart';
import '../../../core/security/account_fields.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_select_field.dart';
import '../data/stock_origin.dart';
import 'origin_field.dart';
import '../../../core/localization/app_texts.dart';

/// Lit la première erreur envoyée par le serveur, sans planter
/// si elle n'a pas la forme attendue.
String? stockServerError(Object? data) {
  if (data is! Map) return null;
  final errors = data['errors'];
  if (errors is Map && errors.isNotEmpty) {
    final first = errors.values.first;
    if (first is List && first.isNotEmpty) return '${first.first}';
    if (first is String && first.isNotEmpty) return first;
  }
  final message = data['message'];
  return message is String && message.isNotEmpty ? message : null;
}

/// Ce que le formulaire envoie quand on valide.
typedef MovementSubmit =
    Future<void> Function({
      required String siteId,
      required String batchId,
      required String movementType,
      required double quantity,
      String? reason,
      String? productId,
      String? newBatchNumber,
      DateTime? newBatchExpiresOn,
      String? originId,
    });

/// Le formulaire d'une entrée ou d'une sortie.
class StockMovementForm extends StatefulWidget {
  const StockMovementForm({
    super.key,
    required this.sites,
    required this.batches,
    required this.onSubmit,
    this.products = const [],
    this.origins = const {},
  });

  final List<Map<String, dynamic>> sites;
  final List<Map<String, dynamic>> batches;

  /// Tous les médicaments : un premier stock peut créer un lot encore inconnu.
  final List<Map<String, dynamic>> products;

  /// Les origines (ONG/Bailleur) possibles de chaque site.
  final Map<String, OriginChoice> origins;
  final MovementSubmit onSubmit;

  @override
  State<StockMovementForm> createState() => _StockMovementFormState();
}

/// Ce que « StockMovementForm » retient pendant qu'on s'en sert.
class _StockMovementFormState extends State<StockMovementForm> {
  static const _types = movementTypeLabels;
  static const _reasonRequired = {
    'adjustment_in',
    'adjustment_out',
    'loss',
    'damage',
    'expiry',
    'quarantine',
    'destruction',
  };

  /// Les mouvements qui font entrer du stock : eux seuls créent un lot.
  static const _entryTypes = {
    'opening',
    'receipt',
    'entry',
    'return_in',
    'adjustment_in',
  };

  /// Les médicaments proposés : ceux envoyés par le serveur, sinon ceux des lots.
  List<Map<String, dynamic>> get _products {
    if (widget.products.isNotEmpty) return widget.products;
    final seen = <String, Map<String, dynamic>>{};
    for (final batch in widget.batches) {
      final product = batch['product'];
      if (product is Map) {
        seen['${product['id']}'] = Map<String, dynamic>.from(product);
      }
    }
    return seen.values.toList();
  }

  /// Une date « 2028-06-30 » écrite « 30/06/2028 ».
  static String _day(Object? value) {
    final date = DateTime.tryParse('$value');
    if (date == null) return '—';
    String two(int number) => number.toString().padLeft(2, '0');
    return '${two(date.day)}/${two(date.month)}/${date.year}';
  }

  final _formKey = GlobalKey<FormState>();
  final _quantity = TextEditingController();
  final _reason = TextEditingController();
  final _newBatchNumber = TextEditingController();
  DateTime? _newBatchExpiresOn;
  String? _siteId;
  String? _productId;
  String? _batchId;
  String? _type;
  String? _originId;
  bool _saving = false;
  String? _error;

  /// Les origines du site choisi.
  OriginChoice get _origins =>
      widget.origins[_siteId] ?? const OriginChoice(known: false);

  /// On demande l'origine pour un nouveau lot, ou un ancien lot qui n'en a
  /// pas. Un lot connu a déjà la sienne.
  bool get _asksOrigin {
    if (_siteId == null || !_entryTypes.contains(_type)) return false;
    if (_batchId == 'new') return true;
    final batch = widget.batches
        .where((item) => '${item['id']}' == _batchId)
        .firstOrNull;
    return batch != null && batch['origin_id'] == null;
  }

  @override
  void dispose() {
    _quantity.dispose();
    _reason.dispose();
    _newBatchNumber.dispose();
    super.dispose();
  }

  /// Vérifie, puis enregistre.
  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await widget.onSubmit(
        siteId: _siteId!,
        batchId: _batchId!,
        movementType: _type!,
        quantity: FormFields.parse(_quantity.text)!,
        reason: _reason.text,
        productId: _productId,
        newBatchNumber: AccountFields.tidy(_newBatchNumber.text),
        newBatchExpiresOn: _newBatchExpiresOn,
        originId: _asksOrigin ? _originId : null,
      );
      if (mounted) Navigator.pop(context, true);
    } on DioException catch (error) {
      if (mounted) {
        setState(
          () => _error = error.response == null
              ? 'Pas d’Internet. Le mouvement n’a pas été enregistré.'
              : stockServerError(error.response?.data) ??
                    'Le mouvement n’a pas pu être enregistré. Vérifiez le stock disponible.',
        );
      }
    } catch (_) {
      if (mounted) {
        setState(() => _error = 'Le mouvement n’a pas pu être enregistré.');
      }
    } finally {
      // Le bouton « Valider » redevient toujours utilisable.
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 12, 20, 20),
      child: SingleChildScrollView(
        child: Form(
          key: _formKey,
          onChanged: AppChangesScope.onChanged(context),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const SizedBox(height: 8),
              AppSelectField<String>(
                decoration: const InputDecoration(
                  labelText: 'Site de stockage / dispensation',
                  prefixIcon: Icon(Icons.location_on_outlined),
                ),
                items: widget.sites
                    .map(
                      (site) => DropdownMenuItem(
                        value: '${site['id']}',
                        child: Text(
                          '${site['name']} · ${site['health_facility']?['name']}',
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    )
                    .toList(),
                onChanged: (value) => setState(() {
                  _siteId = value;
                  // Une seule origine possible : elle est déjà mise.
                  _originId = _origins.defaultId;
                }),
                validator: (value) =>
                    value == null ? tr('Sélectionnez un site.') : null,
              ),
              const SizedBox(height: 14),
              AppSelectField<String>(
                decoration: const InputDecoration(
                  labelText: 'Nature du mouvement',
                  prefixIcon: Icon(Icons.swap_vert),
                ),
                items: _types.entries
                    .map(
                      (entry) => DropdownMenuItem(
                        value: entry.key,
                        child: Text(entry.value),
                      ),
                    )
                    .toList(),
                onChanged: (value) => setState(() {
                  _type = value;
                  // Une sortie ne peut pas créer de lot : « Nouveau lot »
                  // disparaît, le choix est effacé avec ses cases.
                  if (_batchId == 'new' && !_entryTypes.contains(value)) {
                    _batchId = null;
                  }
                }),
                validator: (value) =>
                    value == null ? tr('Sélectionnez une opération.') : null,
              ),
              const SizedBox(height: 14),
              AppSelectField<String>(
                key: const ValueKey('movement-product'),
                decoration: const InputDecoration(
                  labelText: 'Médicament / produit médical',
                  prefixIcon: Icon(Icons.medication_outlined),
                ),
                items: _products
                    .map(
                      (product) => DropdownMenuItem(
                        value: '${product['id']}',
                        child: Text(
                          '${product['name']} · ${product['code']}',
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    )
                    .toList(),
                onChanged: (value) => setState(() {
                  _productId = value;
                  _batchId = null;
                }),
                validator: (value) =>
                    value == null ? tr('Sélectionnez un médicament.') : null,
              ),
              const SizedBox(height: 14),
              AppSelectField<String>(
                // La liste repart quand le médicament change, ou quand
                // « Nouveau lot » apparaît ou disparaît. Elle reprend
                // toujours le lot retenu : ce qui est affiché = ce qui part.
                key: ValueKey(
                  'movement-batch-$_productId-${_entryTypes.contains(_type)}',
                ),
                initialValue: _batchId,
                decoration: const InputDecoration(
                  labelText: 'Lot',
                  prefixIcon: Icon(Icons.qr_code_2_outlined),
                ),
                items: [
                  for (final batch in widget.batches.where(
                    (batch) =>
                        '${batch['product_id'] ?? batch['product']?['id']}' ==
                        _productId,
                  ))
                    DropdownMenuItem(
                      value: '${batch['id']}',
                      child: Text(
                        '${batchName(batch)} · expire le ${_day(batch['expires_on'])}',
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                  if (_productId != null && _entryTypes.contains(_type))
                    const DropdownMenuItem(
                      value: 'new',
                      child: Text('＋ Nouveau lot'),
                    ),
                ],
                onChanged: (value) => setState(() => _batchId = value),
                validator: (value) =>
                    value == null ? tr('Sélectionnez un lot.') : null,
              ),
              if (_asksOrigin) ...[
                const SizedBox(height: 14),
                OriginField(
                  choice: _origins,
                  value: _originId,
                  onChanged: (value) => setState(() => _originId = value),
                ),
              ],
              if (_batchId == 'new') ...[
                const SizedBox(height: 14),
                TextFormField(
                  controller: _newBatchNumber,
                  decoration: const InputDecoration(
                    labelText: 'Numéro du nouveau lot',
                    hintText: 'Ex. LOT-2026-001',
                  ),
                  validator: (value) => (value ?? '').trim().isEmpty
                      ? tr('Indiquez le numéro du lot.')
                      : FormFields.label(value),
                ),
                const SizedBox(height: 14),
                FormField<DateTime>(
                  validator: (_) => _newBatchExpiresOn == null
                      ? tr('Indiquez la date d’expiration.')
                      : null,
                  builder: (field) => InkWell(
                    onTap: () async {
                      final picked = await showDatePicker(
                        context: context,
                        initialDate: DateTime.now().add(
                          const Duration(days: 365),
                        ),
                        firstDate: DateTime(2000),
                        lastDate: DateTime(2099, 12, 31),
                      );
                      if (picked != null) {
                        setState(() => _newBatchExpiresOn = picked);
                        field.didChange(picked);
                      }
                    },
                    child: InputDecorator(
                      decoration: InputDecoration(
                        labelText: 'Date d’expiration',
                        prefixIcon: const Icon(Icons.event_outlined),
                        errorText: field.errorText,
                      ),
                      child: Text(
                        _newBatchExpiresOn == null
                            ? 'Choisir une date'
                            : _day(_newBatchExpiresOn!.toIso8601String()),
                      ),
                    ),
                  ),
                ),
              ],
              const SizedBox(height: 14),
              TextFormField(
                controller: _quantity,
                keyboardType: const TextInputType.numberWithOptions(
                  decimal: true,
                ),
                decoration: const InputDecoration(
                  labelText: 'Quantité',
                  prefixIcon: Icon(Icons.numbers),
                ),
                validator: FormFields.number,
              ),
              const SizedBox(height: 14),
              TextFormField(
                controller: _reason,
                minLines: 2,
                maxLines: 4,
                decoration: InputDecoration(
                  labelText: _reasonRequired.contains(_type)
                      ? 'Justification obligatoire'
                      : 'Justification',
                  prefixIcon: const Icon(Icons.notes),
                ),
                // Une perte, une casse, une correction : il faut expliquer.
                validator: (value) => _reasonRequired.contains(_type)
                    ? FormFields.reason(value)
                    : null,
              ),
              if (_error != null) ...[
                const SizedBox(height: 14),
                Text(
                  _error!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              ],
              const SizedBox(height: 22),
              Row(
                children: [
                  Expanded(
                    child: AppButton.cancel(
                      label: 'Annuler',
                      onPressed: _saving ? null : () => Navigator.pop(context),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: AppButton.validate(
                      label: 'Valider',
                      icon: Icons.check,
                      loading: _saving,
                      onPressed: _save,
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Le nom français de chaque type de mouvement (le serveur envoie « opening »…).
const movementTypeLabels = {
  'opening': 'Stock initial',
  'receipt': 'Réception pharmaceutique',
  'entry': 'Autre entrée',
  'issue': 'Sortie de stock',
  'return_in': 'Retour entrant',
  'return_out': 'Retour sortant',
  'adjustment_in': 'Ajustement positif',
  'adjustment_out': 'Ajustement négatif',
  'loss': 'Perte',
  'damage': 'Détérioration',
  'expiry': 'Péremption',
  'quarantine': 'Mise en quarantaine',
  'quarantine_release': 'Sortie de quarantaine',
  'destruction': 'Destruction',
};
