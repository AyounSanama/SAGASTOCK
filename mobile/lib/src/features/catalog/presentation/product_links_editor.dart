import '../../../core/localization/material.dart';

import '../../../core/localization/app_texts.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_select_field.dart';

/// Les trois parties d'un lien, et la liste où chacune se choisit.
const productLinkFields = {
  'care_level_id': 'care_level',
  'target_population_id': 'target_population',
  'pathology_id': 'pathology',
};

/// Lit les liens envoyés par le serveur, ou gardés sur le téléphone.
List<Map<String, String?>> readProductLinks(Map<String, dynamic>? product) =>
    ((product?['standard_links'] ?? product?['links']) as List? ?? const [])
        .cast<Map>()
        .map(
          (link) => {
            for (final field in productLinkFields.keys)
              field: link[field]?.toString(),
          },
        )
        .toList();

/// « À quoi sert ce produit ? » : une ligne par niveau de soins.
class ProductLinksEditor extends StatefulWidget {
  const ProductLinksEditor({
    required this.links,
    required this.references,
    super.key,
  });

  /// Les lignes. L'éditeur les modifie directement.
  final List<Map<String, String?>> links;

  /// Toutes les références de l'organisation.
  final List<Map<String, dynamic>> references;

  @override
  State<ProductLinksEditor> createState() => _ProductLinksEditorState();
}

/// Ce que « ProductLinksEditor » retient pendant qu'on s'en sert.
class _ProductLinksEditorState extends State<ProductLinksEditor> {
  /// Les choix en service. Un choix éteint reste visible s'il est déjà pris.
  List<Map<String, dynamic>> _choices(String type, String? current) => widget
      .references
      .where(
        (item) =>
            item['reference_type'] == type &&
            (item['is_active'] != false || '${item['id']}' == current),
      )
      .toList();

  /// Une case du formulaire.
  Widget _field(Map<String, String?> link, String field, String label) {
    final required = field == 'care_level_id';
    final choices = _choices(productLinkFields[field]!, link[field]);
    return AppSelectField<String?>(
      initialValue: choices.any((item) => '${item['id']}' == link[field])
          ? link[field]
          : null,
      decoration: InputDecoration(
        labelText: required ? '${tr(label)} *' : tr(label),
      ),
      items: [
        DropdownMenuItem(
          value: null,
          child: Text(tr(required ? 'Choisir…' : 'Toutes')),
        ),
        for (final item in choices)
          DropdownMenuItem(
            value: '${item['id']}',
            child: Text('${item['name']}', overflow: TextOverflow.ellipsis),
          ),
      ],
      validator: (value) => required && value == null
          ? tr('Choisissez un niveau, ou retirez cette ligne')
          : null,
      onChanged: (value) => setState(() => link[field] = value),
    );
  }

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(
        tr('À quoi sert ce produit ?'),
        style: Theme.of(context).textTheme.titleSmall,
      ),
      const SizedBox(height: 4),
      Text(
        tr(
          'Une ligne par niveau de soins. Sans ligne, aucune Liste Standard ne le propose.',
        ),
        style: TextStyle(color: AppColors.textMuted, fontSize: 12),
      ),
      const SizedBox(height: 10),
      for (final link in widget.links)
        Container(
          key: ObjectKey(link),
          margin: const EdgeInsets.only(bottom: 12),
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(
            border: Border.all(color: AppColors.border),
            borderRadius: BorderRadius.circular(AppRadius.lg),
          ),
          child: Column(
            children: [
              _field(link, 'care_level_id', 'Niveau de soins'),
              const SizedBox(height: 10),
              _field(link, 'target_population_id', 'Population'),
              const SizedBox(height: 10),
              _field(link, 'pathology_id', 'Pathologie'),
              Align(
                alignment: Alignment.centerRight,
                child: TextButton.icon(
                  style: TextButton.styleFrom(
                    foregroundColor: AppColors.dangerText,
                  ),
                  onPressed: () => setState(() => widget.links.remove(link)),
                  icon: const Icon(Icons.delete_outline_rounded),
                  label: Text(tr('Retirer cette ligne')),
                ),
              ),
            ],
          ),
        ),
      AppButton.text(
        label: 'Ajouter une ligne',
        icon: Icons.add_rounded,
        onPressed: () => setState(
          () => widget.links.add({
            for (final field in productLinkFields.keys) field: null,
          }),
        ),
      ),
    ],
  );
}
