import '../../../core/localization/material.dart';

import '../../../core/localization/app_texts.dart';
import '../../../core/widgets/app_select_field.dart';

/// Lot E2 : le code et les cases cochées marchent ensemble, dans les deux
/// sens. Mêmes règles que sur le site (`funding-link.blade.php`).
class FundingLink {
  FundingLink({
    required this.choices,
    required this.selected,
    required this.code,
    required this.single,
  });

  /// Les bailleurs (ou les programmes) : numéro, code et nom.
  final List<Map<String, dynamic>> choices;

  /// Les numéros cochés.
  final Set<String> selected;

  /// Le code choisi. Vide : non renseigné.
  final TextEditingController code;

  /// Vrai pour le bailleur : un seul à la fois.
  final bool single;

  /// Dit si ce code est celui d'une case de la liste.
  bool isKnown(String value) =>
      choices.any((item) => '${item['code']}' == value);

  /// Un code est choisi : sa case se coche, celle du code d'avant se décoche.
  void chooseCode(String value) {
    final before = code.text;
    code.text = value;
    // L'ancienne valeur n'a pas de case : on ne décoche rien.
    if (value.isNotEmpty && !isKnown(value)) return;
    for (final item in choices) {
      final id = '${item['id']}';
      if (single || '${item['code']}' == before) selected.remove(id);
      if (value.isNotEmpty && '${item['code']}' == value) selected.add(id);
    }
  }

  /// Une case est touchée : le code suit. Avec plusieurs programmes, le
  /// premier code choisi reste.
  void tick(Map<String, dynamic> item, bool checked) {
    final id = '${item['id']}';
    final own = '${item['code']}';
    if (single) selected.clear();
    if (checked) {
      selected.add(id);
      if (single || !isKnown(code.text)) code.text = own;
      return;
    }
    selected.remove(id);
    if (code.text != own) return;
    final next = choices
        .where((other) => selected.contains('${other['id']}'))
        .firstOrNull;
    code.text = '${next?['code'] ?? ''}';
  }
}

/// Les choix d'une liste. Une ancienne valeur absente reste proposée.
List<DropdownMenuItem<String>> choicesWithOldValue(
  Map<String, String> choices,
  String current,
) => [
  DropdownMenuItem(value: '', child: Text(tr('Non renseigné'))),
  if (current.isNotEmpty && !choices.containsKey(current))
    DropdownMenuItem(
      value: current,
      child: Text(
        '$current (${tr('ancienne valeur')})',
        overflow: TextOverflow.ellipsis,
      ),
    ),
  for (final choice in choices.entries)
    DropdownMenuItem(
      value: choice.key,
      child: Text(choice.value, overflow: TextOverflow.ellipsis),
    ),
];

/// La liste des codes déjà enregistrés.
class FundingCodeField extends StatefulWidget {
  const FundingCodeField({
    super.key,
    required this.label,
    required this.link,
    required this.onChanged,
    this.enabled = true,
  });

  final String label;
  final FundingLink link;
  final VoidCallback onChanged;
  final bool enabled;

  @override
  State<FundingCodeField> createState() => _FundingCodeFieldState();
}

/// Retient la valeur du départ, pour pouvoir y revenir.
class _FundingCodeFieldState extends State<FundingCodeField> {
  late final String _start = widget.link.code.text;

  @override
  Widget build(BuildContext context) => AppSelectField<String>(
    initialValue: widget.link.code.text,
    decoration: InputDecoration(labelText: tr(widget.label)),
    items: choicesWithOldValue({
      for (final item in widget.link.choices)
        '${item['code']}': '${item['code']} · ${item['name']}',
    }, _start),
    onChanged: widget.enabled
        ? (value) {
            widget.link.chooseCode(value ?? '');
            widget.onChanged();
          }
        : null,
  );
}

/// Les cases à cocher, dans une zone qui défile quand la liste est longue.
class FundingChoices extends StatefulWidget {
  const FundingChoices({
    super.key,
    required this.link,
    required this.onChanged,
    this.enabled = true,
  });

  final FundingLink link;
  final VoidCallback onChanged;
  final bool enabled;

  @override
  State<FundingChoices> createState() => _FundingChoicesState();
}

/// Garde la position de la liste.
class _FundingChoicesState extends State<FundingChoices> {
  final _scroll = ScrollController();

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => ConstrainedBox(
    constraints: const BoxConstraints(maxHeight: 260),
    child: Scrollbar(
      controller: _scroll,
      thumbVisibility: true,
      child: ListView(
        controller: _scroll,
        shrinkWrap: true,
        padding: const EdgeInsets.only(right: 10),
        children: [
          for (final item in widget.link.choices)
            CheckboxListTile(
              contentPadding: EdgeInsets.zero,
              title: Text('${item['name']}'),
              subtitle: Text('${item['code']}'),
              value: widget.link.selected.contains('${item['id']}'),
              onChanged: widget.enabled
                  ? (checked) {
                      widget.link.tick(item, checked == true);
                      widget.onChanged();
                    }
                  : null,
            ),
        ],
      ),
    ),
  );
}
