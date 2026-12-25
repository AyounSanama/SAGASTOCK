import '../../../core/localization/material.dart';

import '../../../core/access/session_scope.dart';
import '../../../core/theme/app_theme.dart';
import '../../auth/data/auth_service.dart';
import '../data/catalog_service.dart';
import '../../../core/widgets/app_banner_bar.dart';
import 'catalog_page.dart';

/// Choisit la bonne page de Liste Standard selon le rôle.
class StandardListEntryPage extends StatefulWidget {
  const StandardListEntryPage({this.loadUser, super.key});

  /// Lit la personne connectée. Remplacé dans les tests.
  final Future<Map<String, dynamic>?> Function()? loadUser;

  @override
  State<StandardListEntryPage> createState() => _StandardListEntryPageState();
}

/// Ce que « StandardListEntryPage » retient : la lecture de la personne, faite une fois.
class _StandardListEntryPageState extends State<StandardListEntryPage> {
  late Future<Map<String, dynamic>?> _user;

  @override
  void initState() {
    super.initState();
    _user = _read();
  }

  /// Lit la personne connectée une seule fois (pas à chaque redessin).
  Future<Map<String, dynamic>?> _read() =>
      (widget.loadUser ?? AuthService().cachedUser)();

  /// Relance la lecture après un échec.
  Future<void> _retry() async => setState(() => _user = _read());

  @override
  Widget build(BuildContext context) => FutureBuilder<Map<String, dynamic>?>(
    future: _user,
    builder: (context, snapshot) {
      if (snapshot.connectionState != ConnectionState.done) {
        return const Scaffold(body: Center(child: CircularProgressIndicator()));
      }
      final user = snapshot.data;
      // Personne de connecté (ou lecture ratée) : on le dit au lieu de tourner sans fin.
      if (snapshot.hasError || user == null) {
        return Scaffold(
          appBar: AppBar(title: const Text('Liste standard')),
          body: Padding(
            padding: const EdgeInsets.all(16),
            child: _Message(
              message:
                  'Votre session est introuvable. Reconnectez-vous puis réessayez.',
              retry: _retry,
            ),
          ),
        );
      }
      // Le projet, la FOSA et l'Agent lisent la liste en vigueur du projet.
      return const {
            'project_admin',
            'site_admin',
            'site_user',
          }.contains('${user['role'] ?? ''}'.toLowerCase())
          ? ProjectStandardListPage(user: user)
          : const CatalogPage(initialTab: 2);
    },
  );
}

/// La Liste Standard du projet.
class ProjectStandardListPage extends StatefulWidget {
  const ProjectStandardListPage({required this.user, super.key});
  final Map<String, dynamic> user;

  @override
  State<ProjectStandardListPage> createState() =>
      _ProjectStandardListPageState();
}

/// Ce que « ProjectStandardListPage » retient pendant qu'on s'en sert.
class _ProjectStandardListPageState extends State<ProjectStandardListPage> {
  final _service = CatalogService();
  bool _loading = true;
  String? _error;
  Map<String, dynamic> _data = const {};

  @override
  void initState() {
    super.initState();
    _load();
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load() async {
    if (mounted) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    try {
      final projectId = SessionScope.projectId(widget.user);
      final organizationId = SessionScope.organizationId(widget.user);
      if (projectId.isEmpty || organizationId.isEmpty) {
        throw StateError('missing scope');
      }
      final data = await _service.projectStandardList(
        projectId,
        organizationId: organizationId,
      );
      if (mounted) setState(() => _data = data);
    } catch (_) {
      if (mounted) {
        setState(
          () => _error =
              'Impossible de charger la liste standard. Vérifiez la connexion puis réessayez.',
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final project = _data['project'] as Map?;
    final list = _data['list'] as Map?;
    final versions = (list?['versions'] as List? ?? const [])
        .whereType<Map>()
        .toList();
    final published = versions
        .where((v) => '${v['status']}' == 'published')
        .firstOrNull;
    // Seule la version publiée compte pour les FOSA : un brouillon reste caché.
    final version = published;
    final products = (version?['products'] as List? ?? const [])
        .whereType<Map>()
        .toList();
    return Scaffold(
      appBar: AppBannerBar(
        overline: '${project?['name'] ?? 'Mon projet'}',
        title: 'Liste standard',
        subtitle: published == null
            ? null
            : '${products.length} produit${products.length > 1 ? 's' : ''} · version ${published['version_number']}',
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            if (_loading)
              const Padding(
                padding: EdgeInsets.all(48),
                child: Center(child: CircularProgressIndicator()),
              )
            else if (_error != null)
              _Message(message: _error!, retry: _load)
            else ...[
              if (list == null)
                const _Message(
                  message:
                      'Aucune liste standard n’est encore publiée pour ce projet.',
                )
              else ...[
                // Le nom de la liste et son état : publiée ou encore en préparation.
                Text(
                  published == null
                      ? 'En préparation par la Coordination : rien n’est encore en vigueur.'
                      : '${list['name'] ?? 'Liste standard'} — en vigueur pour les FOSA du projet.',
                  style: TextStyle(color: AppTheme.muted),
                ),
                const SizedBox(height: 12),
                if (products.isEmpty)
                  const _Message(
                    message: 'Cette liste standard ne contient aucun produit.',
                  )
                else
                  ...products.map(
                    (product) => Card(
                      // Un peu d'air entre deux cartes.
                      margin: const EdgeInsets.only(bottom: 10),
                      child: ListTile(
                        leading: Icon(
                          Icons.medication_outlined,
                          color: AppTheme.orange,
                        ),
                        title: Text(
                          '${product['name'] ?? product['designation'] ?? 'Produit'}',
                          style: const TextStyle(fontWeight: FontWeight.w700),
                        ),
                        subtitle: Text(
                          [
                                product['code'],
                                (product['base_unit'] as Map?)?['name'],
                                (product['dosage_form'] as Map?)?['name'],
                              ]
                              .where((v) => v != null && '$v'.isNotEmpty)
                              .join(' · '),
                        ),
                      ),
                    ),
                  ),
              ],
            ],
          ],
        ),
      ),
    );
  }
}

/// Un message au milieu de la page.
class _Message extends StatelessWidget {
  const _Message({required this.message, this.retry});
  final String message;
  final Future<void> Function()? retry;
  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        children: [
          const Icon(Icons.info_outline, size: 36),
          const SizedBox(height: 12),
          Text(message, textAlign: TextAlign.center),
          if (retry != null)
            TextButton(onPressed: retry, child: const Text('Réessayer')),
        ],
      ),
    ),
  );
}
