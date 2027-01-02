import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';

import '../../../core/data/never_loaded.dart';
import '../../../core/theme/app_tokens.dart';
import 'package:go_router/go_router.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../../core/widgets/app_pagination.dart';

import '../data/organization_service.dart';
import '../../../core/localization/app_texts.dart';

/// La page des projets d'une organisation.
class ProjectsPage extends StatefulWidget {
  const ProjectsPage({
    required this.organizationId,
    required this.missionId,
    required this.missionName,
    super.key,
  });

  final String organizationId;
  final String missionId;
  final String missionName;

  @override
  State<ProjectsPage> createState() => _ProjectsPageState();
}

/// Ce que « ProjectsPage » retient pendant qu'on s'en sert.
class _ProjectsPageState extends State<ProjectsPage> {
  final _service = OrganizationService();
  List<Map<String, dynamic>> _projects = [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final projects = await _service.projects(
        organizationId: widget.organizationId,
        missionId: widget.missionId,
      );
      if (mounted) setState(() => _projects = projects);
    } on DioException catch (error) {
      if (mounted) {
        setState(
          () => _error = error.response?.statusCode == 403
              ? 'Vous n’avez pas la permission de consulter les projets.'
              : 'Impossible de charger les projets.',
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Ouvre la création.
  Future<void> _create() async {
    final code = TextEditingController();
    final name = TextEditingController();
    final description = TextEditingController();
    final key = GlobalKey<FormState>();
    final created = await showAppDialogAsFormSheet<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Nouveau projet'),
        content: Form(
          key: key,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextFormField(
                controller: code,
                decoration: const InputDecoration(labelText: 'Code projet'),
                validator: (value) => value?.trim().isEmpty == true
                    ? tr('Champ obligatoire')
                    : null,
              ),
              TextFormField(
                controller: name,
                decoration: const InputDecoration(labelText: 'Nom'),
                validator: (value) => value?.trim().isEmpty == true
                    ? tr('Champ obligatoire')
                    : null,
              ),
              TextFormField(
                controller: description,
                decoration: const InputDecoration(labelText: 'Description'),
                maxLines: 3,
              ),
            ],
          ),
        ),
        actions: [
          AppButton.cancel(
            label: 'Annuler',
            onPressed: () => Navigator.pop(context, false),
          ),
          AppButton.add(
            label: 'Créer',
            icon: Icons.create_new_folder_outlined,
            onPressed: () async {
              if (!(key.currentState?.validate() ?? false)) return;
              try {
                await _service.createProject(
                  organizationId: widget.organizationId,
                  missionId: widget.missionId,
                  code: code.text.trim(),
                  name: name.text.trim(),
                  description: description.text.trim(),
                );
                if (context.mounted) Navigator.pop(context, true);
              } on DioException catch (error) {
                if (!context.mounted) return;
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(
                    content: Text(
                      error.response?.statusCode == 403
                          ? 'Vous n’avez pas la permission de créer un projet.'
                          : 'Création impossible. Vérifiez les informations.',
                    ),
                  ),
                );
              }
            },
          ),
        ],
      ),
    );
    code.dispose();
    name.dispose();
    description.dispose();
    if (created == true) await _load();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(widget.missionName)),
      floatingActionButton: AppFab(
        onPressed: _create,
        tooltip: tr('Ajouter un projet'),
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          // En bas, la place du bouton « + » : il ne cache rien.
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
          children: [
            Text(
              'Projets de la mission',
              style: Theme.of(context).textTheme.titleLarge,
            ),
            const SizedBox(height: 16),
            if (_loading)
              const Center(child: CircularProgressIndicator())
            else if (_error != null)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Text(_error!),
                ),
              )
            else if (_projects.isEmpty)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(20),
                  child: Text(
                    NeverLoaded.text('projects', 'Aucun projet enregistré.'),
                  ),
                ),
              )
            else
              AppPagedList(
                name: 'projects',
                items: _projects,
                builder: (project) => Card(
                  // Un peu d'air entre deux cartes.
                  margin: const EdgeInsets.only(bottom: 10),
                  child: ListTile(
                    leading: const Icon(Icons.work_outline),
                    title: Text(project['name'] as String),
                    subtitle: Text(project['code'] as String),
                    trailing: Icon(
                      project['is_active'] == true
                          ? Icons.check_circle
                          : Icons.pause_circle,
                      color: project['is_active'] == true
                          ? AppColors.successText
                          : AppColors.neutralText,
                    ),
                    onTap: () => context.push(
                      '/organizations/${widget.organizationId}/projects/${project['id']}/funding',
                      extra: project['name'] as String,
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
