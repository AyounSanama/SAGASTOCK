// La case « Origine (ONG/Bailleur) » : d'où viennent les boîtes qui entrent.
import '../../../core/localization/material.dart';

import '../../../core/localization/app_texts.dart';
import '../../../core/widgets/app_select_field.dart';
import '../data/stock_origin.dart';

/// Montre les origines possibles. S'il n'y en a pas, elle dit quoi faire.
class OriginField extends StatelessWidget {
  const OriginField({
    super.key,
    required this.choice,
    required this.value,
    required this.onChanged,
    this.required = true,
  });

  final OriginChoice choice;
  final String? value;
  final ValueChanged<String?> onChanged;

  /// Faux pour une ancienne fiche qui n'a pas encore d'origine.
  final bool required;

  @override
  Widget build(BuildContext context) => AppSelectField<String>(
    // Un autre site : la liste et le choix repartent.
    key: ValueKey('origin-${choice.origins.map((item) => item['id'])}-$value'),
    initialValue: choice.label(value) == null ? null : value,
    decoration: InputDecoration(
      labelText: '${tr('Origine (ONG/Bailleur)')}${required ? ' *' : ''}',
      prefixIcon: const Icon(Icons.handshake_outlined),
      helperText: choice.problem == null
          ? choice.known
                ? null
                : tr('Connectez-vous à Internet pour choisir l’origine.')
          : tr(choice.problem!),
      helperMaxLines: 3,
    ),
    items: [
      for (final origin in choice.origins)
        DropdownMenuItem(
          value: '${origin['id']}',
          child: Text('${origin['label']}', overflow: TextOverflow.ellipsis),
        ),
    ],
    onChanged: onChanged,
    validator: (id) => required ? originProblem(choice, id) : null,
  );
}

/// Pourquoi l'entrée ne peut pas partir, ou rien si tout va bien.
String? originProblem(OriginChoice choice, String? id) {
  // Vieille copie du téléphone : on laisse partir, le serveur vérifiera.
  if (!choice.known) return null;
  if (choice.problem != null) return tr(choice.problem!);
  return choice.label(id) == null
      ? tr('Choisissez l’origine (ONG/Bailleur) de ces boîtes.')
      : null;
}
