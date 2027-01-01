import 'package:dio/dio.dart';

import '../../../core/localization/material.dart';

import '../../../core/access/session_scope.dart';
import '../../../core/network/form_error.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_button.dart';
import '../../auth/data/auth_service.dart';
import '../data/catalog_service.dart';
import '../data/facility_list.dart';
import '../../../core/widgets/app_banner_bar.dart';
import 'catalog_page.dart';
import 'facility_lists_page.dart';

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
  const ProjectStandardListPage({
    required this.user,
    this.projectId,
    this.review = false,
    this.service,
    super.key,
  });
  final Map<String, dynamic> user;

  /// Le projet à ouvrir. Sans lui, c'est le projet de la personne.
  final String? projectId;

  /// Vrai : la Coordination relit le brouillon avant de le valider.
  final bool review;

  /// Remplacé dans les tests.
  final CatalogService? service;

  @override
  State<ProjectStandardListPage> createState() =>
      _ProjectStandardListPageState();
}

/// Ce que « ProjectStandardListPage » retient pendant qu'on s'en sert.
class _ProjectStandardListPageState extends State<ProjectStandardListPage> {
  late final _service = widget.service ?? CatalogService();
  bool _loading = true, _saving = false;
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
      final projectId = widget.projectId ?? SessionScope.projectId(widget.user);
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

  /// Met le brouillon en service, puis revient à la page d'avant.
  Future<void> _validate(Object? listId) async {
    setState(() => _saving = true);
    try {
      final online = await _service.publishProjectStandardList(
        projectId: widget.projectId!,
        listId: '$listId',
        organizationId: SessionScope.organizationId(widget.user),
      );
      if (mounted) Navigator.of(context).pop(online);
    } catch (error) {
      if (!mounted) return;
      setState(() => _saving = false);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            error is DioException
                ? formErrorMessage(error, fallback: 'Validation impossible.')
                : 'Validation impossible.',
          ),
        ),
      );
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
    // Seule la version publiée compte pour les FOSA : un brouillon ne se lit
    // que pour le valider.
    final draft = widget.review
        ? versions.where((v) => '${v['status']}' == 'draft').firstOrNull
        : null;
    final version = draft ?? published;
    final facilities = listFacilities(_data);
    // La FOSA voit sa liste : celle du projet, moins ses articles retirés.
    final gone =
        !const {
          'site_admin',
          'site_user',
        }.contains('${widget.user['role']}'.toLowerCase())
        ? const <Object?>{}
        : {
            if (facilities.length == 1)
              for (final item in removedItems(facilities.single))
                item['product_id'],
          };
    final products = (version?['products'] as List? ?? const [])
        .whereType<Map>()
        .where((product) => !gone.contains(product['id']))
        .toList();
    return Scaffold(
      appBar: AppBannerBar(
        overline: '${project?['name'] ?? 'Mon projet'}',
        title: 'Liste standard',
        subtitle: version == null
            ? null
            : '${products.length} produit${products.length > 1 ? 's' : ''} · version ${version['version_number']}',
      ),
      bottomNavigationBar: draft == null || products.isEmpty
          ? null
          : SafeArea(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                child: AppButton.validate(
                  label: 'Valider la liste',
                  expanded: true,
                  loading: _saving,
                  onPressed: _saving ? null : () => _validate(list!['id']),
                ),
              ),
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
                  draft != null
                      ? 'Brouillon à valider. Une fois validée, cette liste sert à toutes les FOSA du projet.'
                      : published == null
                      ? 'En préparation par la Coordination : rien n’est encore en vigueur.'
                      : '${list['name'] ?? 'Liste standard'} — en vigueur pour les FOSA du projet.',
                  style: TextStyle(color: AppTheme.muted),
                ),
                const SizedBox(height: 12),
                if (draft != null && published != null)
                  _Changes(before: published, after: draft),
                for (final facility in facilities)
                  if (removedItems(facility).isNotEmpty)
                    RemovedItemsCard(facility: facility),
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

/// Ce que le brouillon change par rapport à la liste en vigueur.
class _Changes extends StatelessWidget {
  const _Changes({required this.before, required this.after});
  final Map before, after;

  /// Les produits d'une version : leur numéro et leur nom.
  static Map<String, String> _names(Map version) => {
    for (final product
        in (version['products'] as List? ?? const []).whereType<Map>())
      '${product['id']}': '${product['name'] ?? product['designation'] ?? ''}',
  };

  @override
  Widget build(BuildContext context) {
    final old = _names(before), next = _names(after);
    final added = [
      for (final entry in next.entries)
        if (!old.containsKey(entry.key)) entry.value,
    ];
    final removed = [
      for (final entry in old.entries)
        if (!next.containsKey(entry.key)) entry.value,
    ];
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Changements depuis la version ${before['version_number']}',
              style: const TextStyle(fontWeight: FontWeight.w700),
            ),
            const SizedBox(height: 6),
            if (added.isEmpty && removed.isEmpty)
              const Text('Les produits sont les mêmes.'),
            if (added.isNotEmpty)
              Text(
                'Ajoutés : ${added.join(', ')}',
                style: TextStyle(color: AppColors.successText),
              ),
            if (removed.isNotEmpty)
              Text(
                'Retirés : ${removed.join(', ')}',
                style: TextStyle(color: AppColors.dangerText),
              ),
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
