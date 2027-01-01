// Le formulaire « Retour de médicaments » : quel lot, combien, dans quel état
// et pourquoi.
import '../../../core/localization/app_texts.dart';
import '../../../core/localization/material.dart';
import '../../../core/security/account_fields.dart';
import '../../../core/security/form_fields.dart';
import '../../../core/widgets/app_select_field.dart';
import '../../stocks/data/stock_origin.dart';
import '../../stocks/presentation/stocks_page.dart' show frenchQuantity;
import '../data/dispensation_return.dart';
import 'clinical_supply_page.dart' show FormBody;

/// Reprendre des boîtes déjà remises.
class DispensationReturnForm extends StatefulWidget {
  const DispensationReturnForm({
    super.key,
    required this.dispensation,
    this.initial,
    this.serverError,
  });

  final Map<String, dynamic> dispensation;

  /// Ce que la personne avait déjà écrit.
  final Map<String, dynamic>? initial;

  /// Le message du serveur à montrer en rouge.
  final String? serverError;

  @override
  State<DispensationReturnForm> createState() => _DispensationReturnFormState();
}

/// Ce que « DispensationReturnForm » retient pendant qu'on s'en sert.
class _DispensationReturnFormState extends State<DispensationReturnForm> {
  final _key = GlobalKey<FormState>();
  late final _items = returnableItems(widget.dispensation);

  /// La ligne déjà remplie, ou rien.
  late final Map _line =
      (widget.initial?['items'] as List?)?.firstOrNull as Map? ?? const {};

  /// Un seul lot remis : il est déjà choisi.
  late String? _item = _items.length == 1
      ? '${_items.single['id']}'
      : _line['dispensation_item_id'] as String?;
  late String? _condition = _line['condition'] as String?;
  late final _quantity = TextEditingController(
    text: _line['quantity'] == null
        ? null
        : frenchQuantity(_line['quantity'] as num),
  );
  late final _reason = TextEditingController(
    text: widget.initial?['reason'] as String?,
  );

  @override
  void dispose() {
    _quantity.dispose();
    _reason.dispose();
    super.dispose();
  }

  /// On ne rend pas plus que ce qui a été remis.
  String? _checkQuantity(String? value) {
    final error = FormFields.number(value);
    if (error != null || _item == null) return error;
    return FormFields.parse(value!)! > _left ? tr(_maximum!) : null;
  }

  /// Le numéro du lot. Deux bailleurs ont le même : on ajoute l'origine.
  String _lotName(Map<String, dynamic> item) {
    final number = batchName(item['batch'], origin: false);
    final same = _items.where(
      (other) => batchName(other['batch'], origin: false) == number,
    );
    return same.length > 1 ? batchName(item['batch']) : number;
  }

  /// Ce qui peut encore être rendu sur le lot choisi.
  double get _left =>
      returnable(_items.firstWhere((item) => '${item['id']}' == _item));

  /// La phrase qui le dit, sous la quantité (rien tant qu'aucun lot n'est choisi).
  String? get _maximum => _item == null
      ? null
      : 'Le patient peut rendre ${frenchQuantity(_left)} au maximum.';

  /// Vérifie, puis rend la réponse à la page.
  void _save() {
    if (!_key.currentState!.validate()) return;
    Navigator.pop(context, {
      'reason': AccountFields.tidy(_reason.text),
      'items': [
        {
          'dispensation_item_id': _item,
          'quantity': FormFields.parse(_quantity.text),
          'condition': _condition,
        },
      ],
    });
  }

  @override
  Widget build(BuildContext context) => FormBody(
    keyForm: _key,
    message: widget.serverError,
    onSave: _save,
    children: [
      AppSelectField<String>(
        key: const ValueKey('return-item'),
        initialValue: _item,
        decoration: const InputDecoration(
          labelText: 'Médicament et lot *',
          prefixIcon: Icon(Icons.medication_outlined),
        ),
        items: [
          for (final item in _items)
            DropdownMenuItem(
              value: '${item['id']}',
              child: Text(
                // Le lot d'abord : c'est lui qu'on lit sur la boîte.
                '${_lotName(item)} · '
                '${item['product']?['name'] ?? '—'}',
                overflow: TextOverflow.ellipsis,
              ),
            ),
        ],
        onChanged: (value) => setState(() => _item = value),
        validator: (value) => value == null ? tr('Sélectionnez un lot.') : null,
      ),
      TextFormField(
        key: const ValueKey('return-quantity'),
        controller: _quantity,
        keyboardType: const TextInputType.numberWithOptions(decimal: true),
        decoration: InputDecoration(
          labelText: 'Quantité rendue *',
          helperText: _maximum,
          prefixIcon: const Icon(Icons.numbers),
        ),
        validator: _checkQuantity,
      ),
      AppSelectField<String>(
        key: const ValueKey('return-condition'),
        initialValue: _condition,
        decoration: InputDecoration(
          labelText: 'État des boîtes *',
          // Ce qui va se passer, dit tout de suite.
          helperText: switch (_condition) {
            'good' => 'Elles reviennent dans le stock.',
            'doubtful' => 'Elles vont en quarantaine. Le Responsable décide.',
            _ => null,
          },
          prefixIcon: const Icon(Icons.fact_check_outlined),
        ),
        items: const [
          DropdownMenuItem(
            value: 'good',
            child: Text('Bon état', overflow: TextOverflow.ellipsis),
          ),
          DropdownMenuItem(
            value: 'doubtful',
            child: Text(
              'Abîmées ou douteuses',
              overflow: TextOverflow.ellipsis,
            ),
          ),
        ],
        onChanged: (value) => setState(() => _condition = value),
        validator: (value) =>
            value == null ? tr('Dites dans quel état sont les boîtes.') : null,
      ),
      TextFormField(
        key: const ValueKey('return-reason'),
        controller: _reason,
        minLines: 2,
        maxLines: 4,
        decoration: const InputDecoration(
          labelText: 'Motif du retour *',
          prefixIcon: Icon(Icons.notes),
        ),
        validator: FormFields.reason,
      ),
    ],
  );
}
