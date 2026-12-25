// Les quarantaines du téléphone : la liste, et le formulaire pour isoler
// des boîtes qu'on ne doit plus donner (abîmées, à contrôler…).
import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';

import '../../../core/security/form_fields.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_date_field.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../../core/widgets/app_select_field.dart';
import 'stock_movement_form.dart';
import 'stocks_page.dart';
import '../data/stock_origin.dart';
import '../../../core/localization/app_texts.dart';

/// Dit si cette ligne est une quarantaine encore en cours.
bool isActiveHold(Map<String, dynamic> hold) =>
    hold['hold_type'] == 'quarantine' && hold['status'] == 'active';

/// Dit si cette ligne attend encore d'être envoyée au serveur.
bool isPendingHold(Map<String, dynamic> hold) =>
    hold['_sync_status'] == 'pending';

/// Les lignes à montrer : d'abord les quarantaines en cours, puis les dix
/// dernières terminées.
List<Map<String, dynamic>> sortedHolds(List<Map<String, dynamic>> holds) {
  final rows = [...holds]
    ..sort((a, b) => '${b['created_at']}'.compareTo('${a['created_at']}'));
  // Celles encore en cours passent devant.
  bool first(Map<String, dynamic> hold) =>
      isActiveHold(hold) || isPendingHold(hold);
  return [...rows.where(first), ...rows.where((row) => !first(row)).take(10)];
}

/// Ce qu'on peut encore isoler sur cette ligne de stock : le stock disponible,
/// moins les quarantaines faites sans Internet que le serveur ne connaît pas.
double freeQuantity(
  Map<String, dynamic> balance,
  List<Map<String, dynamic>> holds,
) {
  var free = double.tryParse('${balance['available_quantity']}') ?? 0;
  for (final hold in holds) {
    if (isPendingHold(hold) &&
        isActiveHold(hold) &&
        hold['site_id'] == balance['site_id'] &&
        hold['batch_id'] == balance['batch_id']) {
      free -= double.tryParse('${hold['quantity']}') ?? 0;
    }
  }
  return free < 0 ? 0 : free;
}

/// La ligne de stock de ce lot sur ce site, si elle existe.
Map<String, dynamic>? stockLine(
  List<Map<String, dynamic>> balances,
  String siteId,
  String batchId,
) {
  for (final row in balances) {
    if (row['site_id'] == siteId && row['batch_id'] == batchId) return row;
  }
  return null;
}

/// Une ligne de la liste des quarantaines.
class QuarantineCard extends StatelessWidget {
  const QuarantineCard({super.key, required this.hold, this.onRelease});

  final Map<String, dynamic> hold;

  /// Vide si la personne n'a pas le droit de libérer.
  final VoidCallback? onRelease;

  @override
  Widget build(BuildContext context) {
    final active = isActiveHold(hold);
    final pending = isPendingHold(hold);
    final batch = hold['batch'] as Map?;
    final nature = hold['hold_type'] == 'quarantine'
        ? 'Quarantaine'
        : 'Destruction';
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
                Icon(
                  active ? Icons.shield_outlined : Icons.verified_outlined,
                  color: active ? AppColors.dangerText : AppColors.successText,
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    '${batch?['product']?['name'] ?? 'Produit'}',
                    style: const TextStyle(fontWeight: FontWeight.w800),
                  ),
                ),
                Text(
                  frenchNumberText(hold['quantity']),
                  style: const TextStyle(fontWeight: FontWeight.w800),
                ),
              ],
            ),
            const SizedBox(height: 6),
            Text(
              '$nature ${active ? 'active' : 'terminée'} · Lot ${batchName(batch)}\n'
              '${hold['site']?['name'] ?? 'Site'} · ${frenchDateText(hold['created_at'])}\n'
              '${hold['reason'] ?? ''}',
            ),
            if (pending)
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Text(
                  'En attente de synchronisation',
                  style: TextStyle(color: AppColors.infoText),
                ),
              )
            else if (active && onRelease != null)
              Align(
                alignment: Alignment.centerRight,
                child: AppButton.text(label: 'Libérer', onPressed: onRelease),
              ),
          ],
        ),
      ),
    );
  }
}

/// Ce que le formulaire envoie quand on valide.
typedef QuarantineSubmit =
    Future<void> Function(
      Map<String, dynamic> balance,
      double quantity,
      String reason,
    );

/// Le formulaire « Mettre en quarantaine ».
class QuarantineForm extends StatefulWidget {
  const QuarantineForm({
    super.key,
    required this.balances,
    required this.holds,
    required this.onSubmit,
  });

  /// Le stock de la personne : on n'isole que ce qui existe.
  final List<Map<String, dynamic>> balances;
  final List<Map<String, dynamic>> holds;
  final QuarantineSubmit onSubmit;

  @override
  State<QuarantineForm> createState() => _QuarantineFormState();
}

/// Ce que « QuarantineForm » retient pendant qu'on s'en sert.
class _QuarantineFormState extends State<QuarantineForm> {
  final _formKey = GlobalKey<FormState>();
  final _quantity = TextEditingController();
  final _reason = TextEditingController();
  int? _index;
  bool _saving = false;
  String? _error;

  @override
  void dispose() {
    _quantity.dispose();
    _reason.dispose();
    super.dispose();
  }

  /// Refuse une quantité plus grande que le stock disponible.
  String? _checkQuantity(String? value) {
    final error = FormFields.number(value);
    if (error != null || _index == null) return error;
    final free = freeQuantity(widget.balances[_index!], widget.holds);
    return FormFields.parse(value!)! > free
        ? tr('Il reste ${frenchQuantity(free)} en stock sur ce lot.')
        : null;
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
        widget.balances[_index!],
        FormFields.parse(_quantity.text)!,
        _reason.text.trim(),
      );
      if (mounted) Navigator.pop(context, true);
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _saving = false;
        _error =
            (error is DioException
                ? stockServerError(error.response?.data)
                : null) ??
            'La quarantaine n’a pas pu être enregistrée.';
      });
    }
  }

  @override
  Widget build(BuildContext context) => SingleChildScrollView(
    padding: const EdgeInsets.all(20),
    child: Form(
      key: _formKey,
      onChanged: AppChangesScope.onChanged(context),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          AppSelectField<int>(
            decoration: const InputDecoration(
              labelText: 'Médicament et lot *',
              prefixIcon: Icon(Icons.medication_outlined),
            ),
            items: [
              for (final (index, row) in widget.balances.indexed)
                if (freeQuantity(row, widget.holds) > 0)
                  DropdownMenuItem(
                    value: index,
                    child: Text(
                      '${row['product']?['name']} · ${batchName(row['batch'])} · '
                      '${row['site']?['name']} (${frenchQuantity(freeQuantity(row, widget.holds))})',
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
            ],
            onChanged: (value) => _index = value,
            validator: (value) =>
                value == null ? tr('Sélectionnez un lot.') : null,
          ),
          const SizedBox(height: 14),
          TextFormField(
            controller: _quantity,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            decoration: const InputDecoration(
              labelText: 'Quantité *',
              prefixIcon: Icon(Icons.numbers),
            ),
            validator: _checkQuantity,
          ),
          const SizedBox(height: 14),
          TextFormField(
            controller: _reason,
            minLines: 2,
            maxLines: 4,
            decoration: const InputDecoration(
              labelText: 'Justification *',
              prefixIcon: Icon(Icons.notes),
            ),
            validator: FormFields.reason,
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
                  onPressed: _saving ? null : () => Navigator.pop(context),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: AppButton.validate(
                  label: 'Isoler',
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
