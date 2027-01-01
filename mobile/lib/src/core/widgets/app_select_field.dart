import '../localization/material.dart';

import '../localization/app_texts.dart';
import '../text/plain_text.dart';
import '../theme/app_tokens.dart';
import 'app_form_sheet.dart';

/// Une liste à choisir. Courte, elle se déroule. Longue (produits, pays,
/// fuseaux horaires…), elle s'ouvre avec une case pour écrire.
class AppSelectField<T> extends StatelessWidget {
  const AppSelectField({
    super.key,
    required this.items,
    required this.onChanged,
    this.initialValue,
    this.decoration = const InputDecoration(),
    this.validator,
    this.isExpanded = true,
    this.hint,
  });

  /// Au-delà, on cherche au lieu de faire défiler.
  static const longList = 8;

  final List<DropdownMenuItem<T>>? items;
  final ValueChanged<T?>? onChanged;
  final T? initialValue;
  final InputDecoration decoration;
  final FormFieldValidator<T>? validator;
  final bool isExpanded;
  final Widget? hint;

  @override
  Widget build(BuildContext context) {
    final choices = items ?? <DropdownMenuItem<T>>[];
    if (choices.length <= longList) {
      return DropdownButtonFormField<T>(
        initialValue: initialValue,
        decoration: decoration,
        items: items,
        // On lâche le champ texte en cours : sinon, une fois le choix fait, le
        // clavier revenait sur lui et la page remontait (vu le 22/12/2026).
        onTap: () => FocusManager.instance.primaryFocus?.unfocus(),
        // Le message rouge disparaît dès qu'une valeur est choisie.
        autovalidateMode: AutovalidateMode.onUserInteraction,
        onChanged: onChanged,
        validator: validator,
        isExpanded: isExpanded,
        hint: hint,
      );
    }
    final enabled = onChanged != null;
    return FormField<T>(
      // Si l'écran change la valeur, le champ repart de cette valeur.
      key: ValueKey(initialValue),
      initialValue: initialValue,
      validator: validator,
      builder: (field) {
        final selected = choices
            .where((item) => item.value == field.value)
            .firstOrNull;
        return InkWell(
          borderRadius: BorderRadius.circular(AppRadius.lg),
          onTap: !enabled
              ? null
              : () async {
                  // Même chose ici : on lâche le champ texte avant de choisir.
                  FocusManager.instance.primaryFocus?.unfocus();
                  final chosen = await showAppFormSheet<DropdownMenuItem<T>>(
                    context: context,
                    title: decoration.labelText ?? tr('Choisir'),
                    builder: (_) => _SearchableChoices<T>(
                      choices: choices,
                      selected: field.value,
                    ),
                  );
                  if (chosen == null || !field.mounted) return;
                  field.didChange(chosen.value);
                  // Le message rouge s'efface dès qu'une valeur est choisie.
                  if (field.hasError) field.validate();
                  onChanged!(chosen.value);
                },
          child: InputDecorator(
            isEmpty: selected == null && hint == null,
            decoration: decoration.copyWith(
              errorText: field.errorText,
              enabled: enabled,
              suffixIcon: const Icon(Icons.arrow_drop_down_rounded),
            ),
            // La même écriture que la liste courte, juste à côté.
            child: DefaultTextStyle.merge(
              style: Theme.of(context).textTheme.titleMedium,
              child: selected?.child ?? hint ?? const SizedBox.shrink(),
            ),
          ),
        );
      },
    );
  }
}

/// Retrouve le texte affiché par une ligne, pour chercher dedans.
String choiceLabel(Widget? widget) => switch (widget) {
  Text(:final data) => tr(data),
  Flex(:final children) =>
    children.map(choiceLabel).where((text) => text.isNotEmpty).join(' '),
  Flexible(:final child) => choiceLabel(child),
  Padding(:final child) => choiceLabel(child),
  _ => '',
};

/// La fenêtre : une case pour écrire, et la liste qui se réduit.
class _SearchableChoices<T> extends StatefulWidget {
  const _SearchableChoices({required this.choices, required this.selected});

  final List<DropdownMenuItem<T>> choices;
  final T? selected;

  @override
  State<_SearchableChoices<T>> createState() => _SearchableChoicesState<T>();
}

/// Ce que « _SearchableChoices » retient pendant qu'on s'en sert.
class _SearchableChoicesState<T> extends State<_SearchableChoices<T>> {
  String _term = '';

  @override
  Widget build(BuildContext context) {
    final visible = _term.isEmpty
        ? widget.choices
        // La ligne vide (« Non renseigné ») n'est pas un résultat.
        : bestMatches(
            widget.choices.where(
              (item) => item.value != null && item.value != '',
            ),
            _term,
            (item) => choiceLabel(item.child),
          );
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 16, 20, 8),
          child: TextField(
            autofocus: true,
            style: AppTypography.input,
            onChanged: (value) => setState(() => _term = plainText(value)),
            decoration: InputDecoration(
              hintText: tr('Écrire pour chercher'),
              prefixIcon: const Icon(Icons.search_rounded, size: AppSizes.icon),
            ),
          ),
        ),
        Expanded(
          child: visible.isEmpty
              ? Center(child: Text(tr('Aucun résultat')))
              : ListView.builder(
                  itemCount: visible.length,
                  itemBuilder: (context, index) {
                    final item = visible[index];
                    final chosen = item.value == widget.selected;
                    return ListTile(
                      title: item.child,
                      enabled: item.enabled,
                      selected: chosen,
                      trailing: chosen ? const Icon(Icons.check_rounded) : null,
                      onTap: () => Navigator.pop(context, item),
                    );
                  },
                ),
        ),
      ],
    );
  }
}
