import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';

import '../../../core/data/never_loaded.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_empty_state.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../../core/access/application_access.dart';
import '../../auth/data/auth_service.dart';
import '../../../core/sync/pending_sync_message.dart';
import '../data/organization_service.dart';
import '../../../core/widgets/app_pagination.dart';
import '../../../core/widgets/app_search_field.dart';
import '../../../core/localization/app_texts.dart';

/// Ce que la page montre : les bailleurs ou les programmes.
enum FundingSection { donors, programs }

/// La page des bailleurs et programmes de la personne.
class ScopedFundingPage extends StatefulWidget {
  const ScopedFundingPage({super.key, this.embedded = false, this.section});

  final bool embedded;
  final FundingSection? section;

  @override
  State<ScopedFundingPage> createState() => _ScopedFundingPageState();
}

/// Ce que « ScopedFundingPage » retient pendant qu'on s'en sert.
class _ScopedFundingPageState extends State<ScopedFundingPage> {
  final _service = OrganizationService();
  final _search = TextEditingController();
  String? _organizationId;
  Map<String, dynamic> _setup = {};
  bool _loading = true;
  bool _archived = false;
  bool _canManage = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final user = await AuthService().refreshedUser() ?? {};
      _canManage = ApplicationAccess.allows(user, 'funding.manage');
      final organization = user['organization'] as Map?;
      _organizationId =
          '${user['organization_id'] ?? organization?['id'] ?? ''}';
      if (_organizationId!.isEmpty) throw StateError('missing scope');
      final setup = await _service.projectSetup(_organizationId!);
      if (mounted) setState(() => _setup = setup);
    } on DioException catch (error) {
      if (mounted) {
        setState(
          () => _error = error.response?.statusCode == 403
              ? 'Vous n’avez pas la permission de gérer ces référentiels.'
              : 'Impossible de charger les bailleurs et programmes.',
        );
      }
    } catch (_) {
      if (mounted) setState(() => _error = 'Organisation introuvable.');
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Ouvre la création.
  Future<void> _create({
    required bool donor,
    Map<String, dynamic>? item,
  }) async {
    final editing = item != null;
    final code = TextEditingController(text: '${item?['code'] ?? ''}');
    final name = TextEditingController(text: '${item?['name'] ?? ''}');
    final key = GlobalKey<FormState>();
    var saving = false;
    // Vrai quand l'enregistrement attend le réseau (gardé sur le téléphone).
    var queued = false;
    final initialCode = code.text, initialName = name.text;
    final saved = await showAppFormSheet<bool>(
      context: context,
      title: editing
          ? donor
                ? 'Modifier le bailleur'
                : 'Modifier le programme'
          : donor
          ? 'Ajouter un bailleur'
          : 'Ajouter un programme',
      description:
          'Ce référentiel sera disponible dans les projets de votre coordination.',
      builder: (sheetContext) => StatefulBuilder(
        // La garde demande avant de perdre la saisie.
        builder: (_, setSheetState) => AppFormSheetGuard(
          isDirty: () => code.text != initialCode || name.text != initialName,
          isBusy: saving,
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(20),
            child: Form(
              key: key,
              child: Column(
                children: [
                  TextFormField(
                    controller: code,
                    decoration: const InputDecoration(labelText: 'Code *'),
                    validator: _required,
                  ),
                  const SizedBox(height: 14),
                  TextFormField(
                    controller: name,
                    decoration: const InputDecoration(labelText: 'Nom *'),
                    validator: _required,
                  ),
                  const SizedBox(height: 20),
                  Row(
                    children: [
                      Expanded(
                        child: AppButton.cancel(
                          onPressed: saving
                              ? null
                              // Sans résultat : la garde peut demander confirmation.
                              : () => Navigator.pop(sheetContext),
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: AppButton.add(
                          label: editing ? 'Enregistrer' : 'Ajouter',
                          loading: saving,
                          onPressed: saving
                              ? null
                              : () async {
                                  if (!(key.currentState?.validate() ??
                                      false)) {
                                    return;
                                  }
                                  setSheetState(() => saving = true);
                                  try {
                                    final bool online;
                                    if (editing && donor) {
                                      online = await _service.updateDonor(
                                        organizationId: _organizationId!,
                                        donorId: '${item['id']}',
                                        code: code.text.trim(),
                                        name: name.text.trim(),
                                      );
                                    } else if (editing) {
                                      online = await _service.updateProgram(
                                        organizationId: _organizationId!,
                                        programId: '${item['id']}',
                                        code: code.text.trim(),
                                        name: name.text.trim(),
                                      );
                                    } else if (donor) {
                                      online = await _service.createDonor(
                                        organizationId: _organizationId!,
                                        code: code.text.trim(),
                                        name: name.text.trim(),
                                      );
                                    } else {
                                      online = await _service.createProgram(
                                        organizationId: _organizationId!,
                                        code: code.text.trim(),
                                        name: name.text.trim(),
                                      );
                                    }
                                    queued = !online;
                                    if (sheetContext.mounted) {
                                      Navigator.pop(sheetContext, true);
                                    }
                                  } on DioException catch (error) {
                                    if (sheetContext.mounted) {
                                      setSheetState(() => saving = false);
                                      ScaffoldMessenger.of(
                                        sheetContext,
                                      ).showSnackBar(
                                        SnackBar(
                                          content: Text(_message(error)),
                                        ),
                                      );
                                    }
                                  } catch (_) {
                                    // Toute autre panne : le bouton revient.
                                    if (sheetContext.mounted) {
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
                                  }
                                },
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
    await Future<void>.delayed(const Duration(milliseconds: 350));
    code.dispose();
    name.dispose();
    if (saved == true) {
      await _load();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              queued
                  ? pendingSyncMessage
                  : editing
                  ? 'Modification enregistrée.'
                  : donor
                  ? 'Bailleur créé avec succès.'
                  : 'Programme créé avec succès.',
            ),
          ),
        );
      }
    }
  }

  /// Une phrase simple, ou un petit message.
  String _message(DioException error) {
    final status = error.response?.statusCode;
    final errors = error.response?.data is Map
        ? (error.response?.data as Map)['errors'] as Map?
        : null;
    final first = errors?.values
        .whereType<List>()
        .expand((value) => value)
        .firstOrNull;
    if (status == 422 && first != null) return '$first';
    if (status == 403) {
      return 'Vous n’avez pas la permission d’effectuer cette action.';
    }
    if (error.response == null) {
      return 'Cette opération nécessite une connexion au serveur.';
    }
    return 'L’enregistrement a échoué. Vérifiez les informations saisies.';
  }

  /// Archive ou ressort, après confirmation.
  Future<void> _changeState(
    Map<String, dynamic> item, {
    required bool donor,
  }) async {
    final restore = _archived;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(
          restore ? 'Restaurer cet élément ?' : 'Archiver cet élément ?',
        ),
        content: Text(
          restore
              ? 'L’élément réapparaîtra dans la liste active.'
              : 'Les données seront conservées et pourront être restaurées.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: const Text('Annuler'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: Text(restore ? 'Restaurer' : 'Archiver'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      final bool online;
      if (restore) {
        online = await _service.restoreFundingReference(
          organizationId: _organizationId!,
          referenceId: '${item['id']}',
          donor: donor,
        );
      } else {
        online = await _service.archiveFundingReference(
          organizationId: _organizationId!,
          referenceId: '${item['id']}',
          donor: donor,
        );
      }
      await _load();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              !online
                  ? pendingSyncMessage
                  : restore
                  ? 'Élément restauré.'
                  : 'Élément archivé.',
            ),
          ),
        );
      }
    } on DioException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(_message(error))));
      }
    }
  }

  /// Rappelle qu'une case est obligatoire.
  static String? _required(String? value) =>
      value?.trim().isEmpty == true ? tr('Champ obligatoire') : null;

  @override
  Widget build(BuildContext context) {
    final query = _search.text.trim().toLowerCase();
    final donors =
        ((_setup[_archived ? 'archived_donors' : 'donors'] as List?) ??
                const [])
            .whereType<Map>()
            .where(
              (item) =>
                  query.isEmpty ||
                  '${item['name']} ${item['code']}'.toLowerCase().contains(
                    query,
                  ),
            )
            .toList();
    final programs =
        ((_setup[_archived ? 'archived_programs' : 'programs'] as List?) ??
                const [])
            .whereType<Map>()
            .where(
              (item) =>
                  query.isEmpty ||
                  '${item['name']} ${item['code']}'.toLowerCase().contains(
                    query,
                  ),
            )
            .toList();
    final content = RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: EdgeInsets.fromLTRB(16, widget.embedded ? 10 : 16, 16, 96),
        children: [
          Text(
            widget.section == FundingSection.donors
                ? 'Bailleurs'
                : widget.section == FundingSection.programs
                ? 'Programmes'
                : 'Bailleurs & Programmes',
            style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800),
          ),
          const Text(
            'Gérez les référentiels utilisés par les projets de votre coordination.',
          ),
          const SizedBox(height: 18),
          AppSearchField(
            controller: _search,
            hint: 'Rechercher…',
            options: () => [
              for (final key in const [
                'donors',
                'programs',
                'archived_donors',
                'archived_programs',
              ])
                ...((_setup[key] as List?) ?? const []).map(
                  (item) => '${(item as Map)['name']}',
                ),
            ],
            onChanged: (_) => setState(() {}),
          ),
          const SizedBox(height: 12),
          if (_canManage)
            Align(
              alignment: Alignment.centerLeft,
              child: SegmentedButton<bool>(
                segments: const [
                  ButtonSegment(value: false, label: Text('Actifs')),
                  ButtonSegment(value: true, label: Text('Archives')),
                ],
                selected: {_archived},
                onSelectionChanged: (value) =>
                    setState(() => _archived = value.first),
              ),
            ),
          const SizedBox(height: 12),
          if (_loading)
            const Center(child: CircularProgressIndicator())
          else if (_error != null)
            AppEmptyState(
              icon: Icons.error_outline,
              title: 'Chargement impossible',
              description: _error!,
              action: AppButton.text(label: 'Réessayer', onPressed: _load),
            )
          else ...[
            if (widget.section != FundingSection.programs)
              _ReferenceSection(
                title: 'Bailleurs',
                items: donors,
                canManage: _canManage,
                archived: _archived,
                search: _search.text,
                onAdd: () => _create(donor: true),
                onEdit: (item) => _create(donor: true, item: item),
                onStateChange: (item) => _changeState(item, donor: true),
              ),
            if (widget.section == null) const SizedBox(height: 18),
            if (widget.section != FundingSection.donors)
              _ReferenceSection(
                title: 'Programmes',
                items: programs,
                canManage: _canManage,
                archived: _archived,
                search: _search.text,
                onAdd: () => _create(donor: false),
                onEdit: (item) => _create(donor: false, item: item),
                onStateChange: (item) => _changeState(item, donor: false),
              ),
          ],
        ],
      ),
    );
    if (widget.embedded) return content;
    return Scaffold(
      appBar: AppBar(title: const Text('Bailleurs & Programmes')),
      body: content,
    );
  }
}

/// Une liste de bailleurs ou de programmes.
class _ReferenceSection extends StatelessWidget {
  const _ReferenceSection({
    required this.title,
    required this.items,
    required this.onAdd,
    required this.onEdit,
    required this.onStateChange,
    required this.canManage,
    required this.archived,
    required this.search,
  });
  final String title;
  final List<Map> items;
  final VoidCallback onAdd;
  final ValueChanged<Map<String, dynamic>> onEdit;
  final ValueChanged<Map<String, dynamic>> onStateChange;
  final bool canManage;
  final bool archived;

  /// Ce qu'on cherche : une autre recherche repart à la première page.
  final String search;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  title,
                  style: const TextStyle(
                    fontSize: 17,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              if (canManage && !archived)
                AppButton.add(label: 'Ajouter', onPressed: onAdd),
            ],
          ),
          const SizedBox(height: 10),
          if (items.isEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 18),
              // Au singulier : « Aucun bailleur disponible. »
              child: Text(
                NeverLoaded.text(
                  'projects.setup',
                  'Aucun ${title.toLowerCase().replaceAll(RegExp(r's$'), '')} disponible.',
                ),
              ),
            )
          else
            AppPagedList(
              name: '$title-$search-$archived',
              items: items,
              builder: (raw) => ListTile(
                key: ValueKey(raw['id']),
                contentPadding: EdgeInsets.zero,
                leading: const Icon(Icons.account_balance_outlined),
                title: Text('${raw['name'] ?? ''}'),
                subtitle: Text('${raw['code'] ?? ''}'),
                trailing: canManage
                    ? PopupMenuButton<String>(
                        onSelected: (action) {
                          final item = Map<String, dynamic>.from(raw);
                          if (action == 'edit') onEdit(item);
                          if (action == 'state') onStateChange(item);
                        },
                        itemBuilder: (_) => [
                          if (!archived)
                            const PopupMenuItem(
                              value: 'edit',
                              child: Text('Modifier'),
                            ),
                          PopupMenuItem(
                            value: 'state',
                            child: Text(archived ? 'Restaurer' : 'Archiver'),
                          ),
                        ],
                      )
                    : const Icon(Icons.chevron_right_rounded),
              ),
            ),
        ],
      ),
    ),
  );
}
