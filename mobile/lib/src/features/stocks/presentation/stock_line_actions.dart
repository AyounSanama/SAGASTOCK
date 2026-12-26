import '../../../core/localization/app_texts.dart';
import '../../../core/localization/material.dart';
import '../../../core/security/form_fields.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_button.dart';

/// Ce que le Responsable FOSA peut faire sur une ligne de stock.
enum StockLineAction {
  edit('Modifier le lot', Icons.edit_outlined),
  correct('Corriger la quantité', Icons.exposure_outlined),
  archive('Archiver', Icons.archive_outlined);

  const StockLineAction(this.label, this.icon);

  final String label;
  final IconData icon;
}

/// Le menu à trois points d'une ligne de stock. L'Agent ne le voit pas.
class StockLineMenu extends StatelessWidget {
  const StockLineMenu({
    required this.canEdit,
    required this.canCorrect,
    required this.onSelected,
    super.key,
  });

  /// Le droit sur les lots (modifier, archiver), et celui sur les quantités.
  final bool canEdit, canCorrect;
  final ValueChanged<StockLineAction> onSelected;

  @override
  Widget build(BuildContext context) {
    final actions = [
      if (canEdit) StockLineAction.edit,
      if (canCorrect) StockLineAction.correct,
      if (canEdit) StockLineAction.archive,
    ];
    if (actions.isEmpty) return const SizedBox.shrink();
    return PopupMenuButton<StockLineAction>(
      tooltip: tr('Actions'),
      icon: const Icon(Icons.more_vert_rounded),
      onSelected: onSelected,
      itemBuilder: (_) => [
        for (final action in actions)
          PopupMenuItem(
            value: action,
            child: Row(
              children: [
                Icon(
                  action.icon,
                  size: 20,
                  color: action == StockLineAction.archive
                      ? AppColors.dangerText
                      : null,
                ),
                const SizedBox(width: 12),
                Flexible(
                  child: Text(
                    tr(action.label),
                    style: action == StockLineAction.archive
                        ? TextStyle(color: AppColors.dangerText)
                        : null,
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}

/// Écrire la bonne quantité et dire pourquoi. Un mouvement de correction sera
/// ajouté : l'ancien reste visible.
class StockCorrectionForm extends StatefulWidget {
  const StockCorrectionForm({
    required this.balance,
    required this.onSubmit,
    required this.refusal,
    super.key,
  });

  final Map<String, dynamic> balance;

  /// Envoie la correction.
  final Future<void> Function(double quantity, String reason) onSubmit;

  /// La phrase à montrer si c'est refusé.
  final String Function(Object error) refusal;

  @override
  State<StockCorrectionForm> createState() => _StockCorrectionFormState();
}

/// Ce que « StockCorrectionForm » retient pendant qu'on s'en sert.
class _StockCorrectionFormState extends State<StockCorrectionForm> {
  final _key = GlobalKey<FormState>();
  final _quantity = TextEditingController();
  final _reason = TextEditingController();
  bool _saving = false;
  String? _error;

  /// Un nombre de la ligne de stock (0 s'il manque).
  double _read(String name) =>
      double.tryParse('${widget.balance[name] ?? ''}') ?? 0;

  @override
  void dispose() {
    _quantity.dispose();
    _reason.dispose();
    super.dispose();
  }

  /// Vérifie la quantité, comme le serveur.
  String? _check(String? value) {
    final problem = FormFields.number(value, zero: true);
    if (problem != null) return problem;
    final quantity = FormFields.parse(value)!;
    if ((quantity - _read('theoretical_quantity')).abs() < 0.0001) {
      return tr('C’est déjà la quantité en stock.');
    }
    return quantity < _read('reserved_quantity')
        ? tr(
            'Des boîtes de ce lot sont réservées : la quantité ne peut pas descendre en dessous.',
          )
        : null;
  }

  /// Envoie, puis ferme la fenêtre. Un refus reste écrit dans la fenêtre.
  Future<void> _save() async {
    if (!_key.currentState!.validate()) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await widget.onSubmit(
        FormFields.parse(_quantity.text)!,
        _reason.text.trim(),
      );
      if (mounted) Navigator.pop(context, true);
    } catch (error) {
      if (mounted) {
        setState(() {
          _saving = false;
          _error = widget.refusal(error);
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.all(20),
    child: Form(
      key: _key,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (_error != null) ...[
            Text(tr(_error!), style: TextStyle(color: AppColors.dangerText)),
            const SizedBox(height: 12),
          ],
          TextFormField(
            key: const ValueKey('stock-correct-quantity'),
            controller: _quantity,
            autovalidateMode: AutovalidateMode.onUserInteraction,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            decoration: const InputDecoration(labelText: 'Bonne quantité'),
            validator: _check,
          ),
          const SizedBox(height: 14),
          TextFormField(
            key: const ValueKey('stock-correct-reason'),
            controller: _reason,
            autovalidateMode: AutovalidateMode.onUserInteraction,
            minLines: 2,
            maxLines: 4,
            decoration: const InputDecoration(
              labelText: 'Motif de la correction',
            ),
            validator: FormFields.reason,
          ),
          const SizedBox(height: 18),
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
                  label: 'Corriger',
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
