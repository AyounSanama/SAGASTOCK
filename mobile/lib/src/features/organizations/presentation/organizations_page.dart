import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';

import '../../../core/data/never_loaded.dart';
import '../../../core/localization/app_texts.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_navigation_drawer.dart';
import '../../../core/sync/pending_sync_message.dart';
import '../data/organization_service.dart';
import 'organization_creation_page.dart';
import '../../../core/widgets/app_pagination.dart';
import '../../../core/widgets/app_search_field.dart';

/// La page des organisations.
class OrganizationsPage extends StatefulWidget {
  const OrganizationsPage({super.key});

  @override
  State<OrganizationsPage> createState() => _OrganizationsPageState();
}

/// Ce que « OrganizationsPage » retient pendant qu'on s'en sert.
class _OrganizationsPageState extends State<OrganizationsPage> {
  final _service = OrganizationService();
  final _search = TextEditingController();
  List<Map<String, dynamic>> _organizations = [];
  bool _archived = false;
  bool _loading = true;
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
      final values = await (_archived
          ? _service.archivedOrganizations()
          : _service.list(search: _search.text.trim()));
      if (mounted) setState(() => _organizations = values);
    } on DioException catch (error) {
      if (mounted) {
        setState(
          () => _error = error.response?.statusCode == 403
              ? 'Vous n’avez pas la permission de consulter les organisations.'
              : 'Impossible de charger les organisations.',
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Une organisation revient des archives, avec ses coordinations et ses comptes.
  Future<void> _restore(Map<String, dynamic> organization) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(tr('Désarchiver cette organisation ?')),
        content: Text('${organization['name']}'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: Text(tr('Annuler')),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: Text(tr('Désarchiver')),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    var message = tr('Organisation désarchivée.');
    try {
      final online = await _service.restoreOrganization(
        '${organization['id']}',
      );
      if (!online) message = pendingSyncMessage;
    } on DioException {
      message = tr('Action refusée. Vérifiez la connexion puis réessayez.');
    }
    if (!mounted) return;
    ScaffoldMessenger.of(
      context,
    ).showSnackBar(SnackBar(content: Text(message)));
    await _load();
  }

  /// Ouvre la création.
  Future<void> _create() async {
    final result = await Navigator.of(context).push<Map<String, dynamic>>(
      MaterialPageRoute(builder: (_) => const OrganizationCreationPage()),
    );
    if (result == null || !mounted) return;
    await _load();
    if (!mounted) return;
    // Créée sans Internet : elle partira au retour du réseau.
    final queued = result['offline'] == true;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          queued
              ? 'Organisation enregistrée, en attente de synchronisation. Elle sera créée au retour du réseau.'
              // La phrase du serveur : l'e-mail est parti, ou pas.
              : '${result['message'] ?? 'Organisation créée.'}',
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      drawer: AppNavigationDrawer.forPage(context),
      appBar: AppBar(title: const Text('Organisations')),
      floatingActionButton: AppFab(
        onPressed: _create,
        tooltip: tr('Ajouter une organisation'),
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          // En bas, la place du bouton « + » : il ne cache rien.
          padding: const EdgeInsets.fromLTRB(16, 20, 16, 96),
          children: [
            Text(
              'Organisations',
              style: Theme.of(
                context,
              ).textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.w800),
            ),
            const SizedBox(height: 6),
            Text(
              'Gérez les ONG et leur hiérarchie opérationnelle.',
              style: TextStyle(
                color: Theme.of(context).colorScheme.onSurfaceVariant,
              ),
            ),
            const SizedBox(height: 18),
            AppSearchField(
              controller: _search,
              hint: 'Rechercher une organisation…',
              options: () => _organizations.map((item) => '${item['name']}'),
              source: 'organizations',
              onSubmitted: (_) => _load(),
            ),
            const SizedBox(height: 10),
            Align(
              alignment: Alignment.centerLeft,
              child: FilterChip(
                avatar: const Icon(Icons.inventory_2_outlined, size: 18),
                label: Text(tr('Archives')),
                selected: _archived,
                onSelected: (value) {
                  _archived = value;
                  _load();
                },
              ),
            ),
            const SizedBox(height: 12),
            if (_loading)
              const Center(
                child: Padding(
                  padding: EdgeInsets.all(36),
                  child: CircularProgressIndicator(),
                ),
              )
            else if (_error != null)
              _MessageCard(
                icon: Icons.cloud_off_rounded,
                title: 'Chargement impossible',
                message: _error!,
                action: AppButton.text(
                  label: 'Réessayer',
                  icon: Icons.refresh_rounded,
                  onPressed: _load,
                ),
              )
            else if (_organizations.isEmpty && _archived)
              Text(
                NeverLoaded.text(
                  'organizations.archived',
                  tr('Aucune organisation archivée.'),
                ),
              )
            else if (_organizations.isEmpty)
              _MessageCard(
                icon: Icons.business_outlined,
                title: NeverLoaded.has('organizations')
                    ? tr(NeverLoaded.title)
                    : 'Aucune organisation trouvée',
                message: NeverLoaded.text(
                  'organizations',
                  'Créez la première organisation pour commencer.',
                ),
                action: AppButton.add(
                  label: 'Nouvelle organisation',
                  icon: Icons.add_rounded,
                  onPressed: _create,
                ),
              )
            else
              AppPagedList(
                name: 'organizations-${_search.text}-$_archived',
                items: _organizations,
                builder: (organization) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    _OrganizationCard(
                      organization: organization,
                      onRestore: _archived
                          ? () => _restore(organization)
                          : null,
                    ),
                    const SizedBox(height: 12),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// La carte d'une organisation.
class _OrganizationCard extends StatelessWidget {
  const _OrganizationCard({required this.organization, this.onRestore});
  final Map<String, dynamic> organization;

  /// Donné seulement dans les archives : faire revenir l'organisation.
  final VoidCallback? onRestore;

  @override
  Widget build(BuildContext context) {
    final active = organization['is_active'] == true;
    final name = organization['name'] as String? ?? 'Organisation';
    return Card(
      clipBehavior: Clip.antiAlias,
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            Row(
              children: [
                CircleAvatar(
                  radius: 24,
                  child: Text(name.substring(0, 1).toUpperCase()),
                ),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        name,
                        style: const TextStyle(fontWeight: FontWeight.w800),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        '${organization['code']} · ${organization['country_code'] ?? 'Pays non renseigné'}',
                        style: TextStyle(
                          color: Theme.of(context).colorScheme.onSurfaceVariant,
                        ),
                      ),
                      const SizedBox(height: 9),
                      Chip(
                        avatar: Icon(
                          active ? Icons.check_circle : Icons.pause_circle,
                          size: 16,
                        ),
                        label: Text(active ? 'Active' : 'Inactive'),
                        visualDensity: VisualDensity.compact,
                      ),
                    ],
                  ),
                ),
                if (onRestore != null)
                  PopupMenuButton<void>(
                    tooltip: tr('Actions'),
                    icon: const Icon(Icons.more_vert_rounded),
                    itemBuilder: (_) => [
                      PopupMenuItem(
                        onTap: onRestore,
                        child: Text(tr('Désarchiver')),
                      ),
                    ],
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// Une carte avec un message.
class _MessageCard extends StatelessWidget {
  const _MessageCard({
    required this.icon,
    required this.title,
    required this.message,
    required this.action,
  });
  final IconData icon;
  final String title;
  final String message;
  final Widget action;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(28),
        child: Column(
          children: [
            Icon(icon, size: 42),
            const SizedBox(height: 12),
            Text(title, style: const TextStyle(fontWeight: FontWeight.w800)),
            const SizedBox(height: 6),
            Text(message, textAlign: TextAlign.center),
            const SizedBox(height: 16),
            action,
          ],
        ),
      ),
    );
  }
}
