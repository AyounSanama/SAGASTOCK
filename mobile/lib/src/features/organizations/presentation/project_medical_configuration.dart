import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../../core/sync/pending_sync_message.dart';
import '../data/organization_service.dart';
import '../../../core/network/form_error.dart';
import '../../../core/localization/app_texts.dart';

/// Configuration médicale du projet :
/// niveau de soins → populations de ce niveau → pathologies de chaque population.

/// Range la réponse du serveur en fiches.
List<Map<String, dynamic>> _maps(dynamic value) => value is List
    ? value.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList()
    : const [];

/// Les choix d'un niveau de soins : ses populations, et leurs pathologies.
class MedicalLevelChoice {
  final Set<String> populations = {};

  /// Pathologie → populations concernées.
  final Map<String, Set<String>> pathologies = {};

  /// Décocher une population enlève aussi ses pathologies.
  void setPopulation(String id, bool selected) {
    if (selected) {
      populations.add(id);
      return;
    }
    populations.remove(id);
    for (final linked in pathologies.values) {
      linked.remove(id);
    }
  }

  /// Coche ou décoche une pathologie.
  void setPathology(String id, String population, bool selected) {
    final linked = pathologies.putIfAbsent(id, () => {});
    selected ? linked.add(population) : linked.remove(population);
  }
}

/// Lit les choix enregistrés : niveau → choix du niveau.
Map<String, MedicalLevelChoice> readMedicalLevels(
  Map<String, dynamic> configuration,
) => {
  for (final level in _maps(configuration['levels']))
    '${level['id']}': MedicalLevelChoice()
      ..populations.addAll(
        (level['target_population_ids'] as List? ?? const []).map(
          (id) => '$id',
        ),
      )
      ..pathologies.addAll({
        for (final row in _maps(level['pathologies']))
          '${row['pathology_id']}': {
            for (final id in row['target_population_ids'] as List? ?? const [])
              '$id',
          },
      }),
};

/// Prépare l'envoi au serveur, dans le même format que le site.
List<Map<String, dynamic>> medicalLevelsPayload(
  Map<String, MedicalLevelChoice> levels,
) => [
  for (final entry in levels.entries)
    {
      'care_level_id': entry.key,
      'target_population_ids': entry.value.populations.toList(),
      'pathologies': [
        for (final row in entry.value.pathologies.entries)
          if (row.value.isNotEmpty)
            {
              'pathology_id': row.key,
              'target_population_ids': row.value.toList(),
            },
      ],
    },
];

/// Résumé des cases cochées, toujours dans le même ordre,
/// pour savoir si quelque chose a changé.
String medicalLevelsDraft(Map<String, MedicalLevelChoice> levels) {
  final keys = levels.keys.toList()..sort();
  return [
    for (final key in keys)
      [
        key,
        (levels[key]!.populations.toList()..sort()).join(','),
        for (final pathology
            in levels[key]!.pathologies.entries.toList()
              ..sort((a, b) => a.key.compareTo(b.key)))
          if (pathology.value.isNotEmpty)
            '${pathology.key}:${(pathology.value.toList()..sort()).join(',')}',
      ].join(';'),
  ].join('|');
}

/// Section en lecture seule (Admin Projet, Coordination).
class MedicalConfigurationSection extends StatelessWidget {
  const MedicalConfigurationSection({
    super.key,
    required this.configuration,
    this.onEdit,
  });

  /// Contenu de la clé `configuration` renvoyée par l'API.
  final Map<String, dynamic> configuration;
  final VoidCallback? onEdit;

  @override
  Widget build(BuildContext context) {
    Map<String, String> names(String key) => {
      for (final item in _maps(configuration[key]))
        '${item['id']}': '${item['name']}',
    };
    final levels = _maps(configuration['levels']);
    final populations = names('target_populations');
    final pathologies = names('pathologies');
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                const Expanded(
                  child: Text(
                    'Configuration médicale',
                    style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800),
                  ),
                ),
                if (onEdit != null)
                  TextButton.icon(
                    onPressed: onEdit,
                    icon: const Icon(Icons.edit_outlined, size: 18),
                    label: const Text('Modifier'),
                  ),
              ],
            ),
            if (configuration['is_configured'] != true)
              Padding(
                padding: EdgeInsets.only(top: 6),
                child: Text(
                  'Configuration incomplète : niveau de soins et population cible requis.',
                  style: TextStyle(color: AppTheme.orange),
                ),
              ),
            for (final level in levels) ...[
              const SizedBox(height: 14),
              Text(
                '${level['name']}',
                style: const TextStyle(fontWeight: FontWeight.w700),
              ),
              for (final id in level['target_population_ids'] as List? ?? [])
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text(
                    '${populations['$id'] ?? ''} : ${_pathologyNames(level, '$id', pathologies)}',
                    style: TextStyle(color: AppTheme.muted),
                  ),
                ),
            ],
          ],
        ),
      ),
    );
  }
}

/// Les pathologies d'une population, dans un niveau.
String _pathologyNames(
  Map<String, dynamic> level,
  String populationId,
  Map<String, String> names,
) {
  final found = [
    for (final row in _maps(level['pathologies']))
      if ((row['target_population_ids'] as List? ?? const []).contains(
        populationId,
      ))
        names['${row['pathology_id']}'] ?? '',
  ].where((name) => name.isNotEmpty);
  return found.isEmpty ? 'aucune pathologie' : found.join(', ');
}

/// Éditeur de la Coordination. Renvoie `true` après enregistrement.
Future<bool?> showMedicalConfigurationEditor(
  BuildContext context, {
  required OrganizationService service,
  required String projectId,
  required String organizationId,
  required String projectName,
}) async {
  Map<String, dynamic> data;
  try {
    data = await service.medicalConfiguration(
      projectId: projectId,
      organizationId: organizationId,
    );
  } catch (_) {
    if (context.mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Configuration indisponible. Vérifiez la connexion.'),
        ),
      );
    }
    return null;
  }
  if (!context.mounted) return null;
  if (data['can_manage'] != true || data['options'] is! Map) {
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(content: Text('Action réservée à la Coordination.')),
    );
    return null;
  }
  final configuration = Map<String, dynamic>.from(data['configuration'] as Map);
  final levels = readMedicalLevels(configuration);
  var options = Map<String, dynamic>.from(data['options'] as Map);
  var saving = false;
  final initialDraft = medicalLevelsDraft(levels);

  return showAppFormSheet<bool>(
    context: context,
    title: 'Configuration médicale',
    description: projectName,
    builder: (sheetContext) => StatefulBuilder(
      builder: (_, setSheetState) {
        Future<void> addReference(String type, String title) async {
          final added = await _promptReference(
            sheetContext,
            service: service,
            type: type,
            title: title,
          );
          if (added != true) return;
          final refreshed = await service.medicalConfiguration(
            projectId: projectId,
            organizationId: organizationId,
          );
          if (refreshed['options'] is Map) {
            setSheetState(
              () => options = Map<String, dynamic>.from(
                refreshed['options'] as Map,
              ),
            );
          }
        }

        final levelOptions = _maps(options['care_level_tree']);
        final populationOptions = _maps(options['target_populations']);
        final pathologyOptions = _maps(options['pathologies']);
        final incomplete =
            levels.isEmpty ||
            levels.values.any((choice) => choice.populations.isEmpty);

        // La garde demande avant de perdre les cases cochées.
        return AppFormSheetGuard(
          isDirty: () => medicalLevelsDraft(levels) != initialDraft,
          isBusy: saving,
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(20),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Cochez les niveaux couverts par le projet, puis les populations et les pathologies de chacun.',
                  style: TextStyle(color: AppTheme.muted),
                ),
                Wrap(
                  children: [
                    for (final (type, label) in const [
                      ('care_level', 'Ajouter un service'),
                      ('target_population', 'Ajouter une population'),
                      ('pathology', 'Ajouter une pathologie'),
                    ])
                      TextButton.icon(
                        onPressed: saving
                            ? null
                            : () => addReference(type, label),
                        icon: const Icon(Icons.add_circle_outline),
                        label: Text(label),
                      ),
                  ],
                ),
                for (final level in levelOptions)
                  MedicalLevelEditor(
                    name: '${level['name']}',
                    choice: levels['${level['id']}'],
                    populations: populationOptions,
                    pathologies: pathologyOptions,
                    enabled: !saving,
                    onToggle: (checked) => setSheetState(
                      () => checked
                          ? levels['${level['id']}'] = MedicalLevelChoice()
                          : levels.remove('${level['id']}'),
                    ),
                    onChanged: () => setSheetState(() {}),
                  ),
                if (incomplete)
                  Padding(
                    padding: const EdgeInsets.only(top: 12),
                    child: Text(
                      'Cochez au moins un niveau, et une population pour chaque niveau coché.',
                      style: TextStyle(color: AppTheme.muted),
                    ),
                  ),
                const SizedBox(height: 20),
                Row(
                  children: [
                    Expanded(
                      child: AppButton.cancel(
                        onPressed: saving
                            ? null
                            : () => Navigator.pop(sheetContext),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: AppButton.save(
                        label: 'Enregistrer',
                        loading: saving,
                        onPressed: saving || incomplete
                            ? null
                            : () async {
                                setSheetState(() => saving = true);
                                try {
                                  final online = await service
                                      .saveMedicalConfiguration(
                                        projectId: projectId,
                                        levels: medicalLevelsPayload(levels),
                                      );
                                  // Sans Internet : gardé, on le dit.
                                  if (!online && context.mounted) {
                                    ScaffoldMessenger.of(context).showSnackBar(
                                      const SnackBar(
                                        content: Text(pendingSyncMessage),
                                      ),
                                    );
                                  }
                                  if (sheetContext.mounted) {
                                    Navigator.pop(sheetContext, true);
                                  }
                                } on DioException catch (error) {
                                  setSheetState(() => saving = false);
                                  if (!sheetContext.mounted) return;
                                  ScaffoldMessenger.of(
                                    sheetContext,
                                  ).showSnackBar(
                                    SnackBar(
                                      content: Text(_errorMessage(error)),
                                    ),
                                  );
                                } catch (_) {
                                  // Toute autre panne : le bouton revient.
                                  if (!sheetContext.mounted) return;
                                  setSheetState(() => saving = false);
                                  ScaffoldMessenger.of(
                                    sheetContext,
                                  ).showSnackBar(
                                    const SnackBar(
                                      content: Text(
                                        'Enregistrement impossible. Réessayez.',
                                      ),
                                    ),
                                  );
                                }
                              },
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        );
      },
    ),
  );
}

/// Une phrase simple pour cette erreur.
String _errorMessage(DioException error) => formErrorMessage(
  error,
  offline: 'Connexion requise pour enregistrer la configuration médicale.',
  fallback: 'Enregistrement impossible. Vérifiez les informations.',
);

/// Un niveau de soins : sa case, puis ses populations et leurs pathologies.
class MedicalLevelEditor extends StatelessWidget {
  const MedicalLevelEditor({
    super.key,
    required this.name,
    required this.choice,
    required this.populations,
    required this.pathologies,
    required this.onToggle,
    required this.onChanged,
    this.enabled = true,
  });

  final String name;

  /// Vide quand le niveau n'est pas coché.
  final MedicalLevelChoice? choice;
  final List<Map<String, dynamic>> populations;
  final List<Map<String, dynamic>> pathologies;
  final ValueChanged<bool> onToggle;
  final VoidCallback onChanged;
  final bool enabled;

  @override
  Widget build(BuildContext context) {
    final choice = this.choice;
    Widget chip(String label, bool selected, ValueChanged<bool> onSelected) =>
        FilterChip(
          label: Text(label),
          selected: selected,
          onSelected: enabled
              ? (value) {
                  onSelected(value);
                  onChanged();
                }
              : null,
        );
    return Card(
      margin: const EdgeInsets.only(top: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          CheckboxListTile(
            controlAffinity: ListTileControlAffinity.leading,
            title: Text(
              name,
              style: const TextStyle(fontWeight: FontWeight.w700),
            ),
            value: choice != null,
            onChanged: enabled ? (value) => onToggle(value == true) : null,
          ),
          if (choice != null)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Populations cibles',
                    style: TextStyle(color: AppTheme.muted),
                  ),
                  Wrap(
                    spacing: 6,
                    children: [
                      for (final population in populations)
                        chip(
                          '${population['name']}',
                          choice.populations.contains('${population['id']}'),
                          (value) => choice.setPopulation(
                            '${population['id']}',
                            value,
                          ),
                        ),
                    ],
                  ),
                  if (choice.populations.isNotEmpty)
                    for (final pathology in pathologies) ...[
                      const SizedBox(height: 10),
                      Text('${pathology['name']}'),
                      Wrap(
                        spacing: 6,
                        children: [
                          for (final population in populations)
                            if (choice.populations.contains(
                              '${population['id']}',
                            ))
                              chip(
                                '${population['name']}',
                                choice.pathologies['${pathology['id']}']
                                        ?.contains('${population['id']}') ??
                                    false,
                                (value) => choice.setPathology(
                                  '${pathology['id']}',
                                  '${population['id']}',
                                  value,
                                ),
                              ),
                        ],
                      ),
                    ],
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// Demande le nom de la nouvelle référence.
Future<bool?> _promptReference(
  BuildContext context, {
  required OrganizationService service,
  required String type,
  required String title,
}) {
  final code = TextEditingController();
  final name = TextEditingController();
  final key = GlobalKey<FormState>();
  var saving = false;
  return showDialog<bool>(
    context: context,
    builder: (dialogContext) => StatefulBuilder(
      builder: (_, setState) => AlertDialog(
        title: Text(title),
        content: Form(
          key: key,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextFormField(
                controller: code,
                decoration: const InputDecoration(labelText: 'Code *'),
                validator: (v) =>
                    (v ?? '').trim().isEmpty ? tr('Champ obligatoire') : null,
              ),
              TextFormField(
                controller: name,
                decoration: const InputDecoration(labelText: 'Nom *'),
                validator: (v) =>
                    (v ?? '').trim().isEmpty ? tr('Champ obligatoire') : null,
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: saving ? null : () => Navigator.pop(dialogContext),
            child: const Text('Annuler'),
          ),
          FilledButton(
            onPressed: saving
                ? null
                : () async {
                    if (!(key.currentState?.validate() ?? false)) return;
                    setState(() => saving = true);
                    try {
                      final online = await service.addMedicalReference(
                        type: type,
                        code: code.text.trim(),
                        name: name.text.trim(),
                      );
                      if (!online && dialogContext.mounted) {
                        ScaffoldMessenger.of(dialogContext).showSnackBar(
                          const SnackBar(content: Text(pendingSyncMessage)),
                        );
                      }
                      if (dialogContext.mounted) {
                        Navigator.pop(dialogContext, true);
                      }
                    } on DioException catch (error) {
                      setState(() => saving = false);
                      if (!dialogContext.mounted) return;
                      ScaffoldMessenger.of(dialogContext).showSnackBar(
                        SnackBar(content: Text(_errorMessage(error))),
                      );
                    }
                  },
            child: const Text('Ajouter'),
          ),
        ],
      ),
    ),
  );
}
