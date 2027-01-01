import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';

import '../../../core/localization/app_texts.dart';
import '../../../core/theme/app_tokens.dart';

import '../../../core/access/application_access.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../../core/widgets/app_navigation_drawer.dart';
import '../../auth/data/auth_service.dart';
import '../../organizations/data/organization_service.dart';
import '../../organizations/presentation/project_medical_configuration.dart';
import '../data/catalog_service.dart';
import '../../../core/sync/pending_sync_message.dart';
import '../../../core/widgets/app_pagination.dart';
import '../../../core/widgets/app_select_field.dart';
import '../../../core/widgets/app_search_field.dart';
import 'facility_lists_page.dart';
import 'product_links_editor.dart';
import 'project_lists_view.dart';
import 'standard_list_entry_page.dart';
import '../../../core/network/form_error.dart';

/// La page des produits, des références et des listes.
class CatalogPage extends StatefulWidget {
  const CatalogPage({this.initialTab = 0, this.service, super.key});

  final int initialTab;

  /// Remplacé dans les tests.
  final CatalogService? service;

  @override
  State<CatalogPage> createState() => _CatalogPageState();
}

/// Ce que « CatalogPage » retient pendant qu'on s'en sert.
class _CatalogPageState extends State<CatalogPage>
    with SingleTickerProviderStateMixin {
  late final _service = widget.service ?? CatalogService();
  final _search = TextEditingController();
  late final TabController _tabs;
  List<Map<String, dynamic>> _items = [];
  List<Map<String, dynamic>> _references = [];
  List<Map<String, dynamic>> _products = [];
  List<Map<String, dynamic>> _projects = [];
  Map<String, dynamic>? _user;
  String? _organizationId;
  String _status = 'active';
  String _productType = '';
  String _referenceType = '';
  bool _loading = true;
  String? _error;

  static const referenceTypes = <String, String>{
    'category': 'Catégorie',
    'therapeutic_family': 'Famille thérapeutique',
    'unit': 'Unité',
    'dosage_form': 'Forme pharmaceutique',
    'dosage': 'Dosage',
    'administration_route': 'Voie d’administration',
    'pathology': 'Pathologie',
    'target_population': 'Population cible',
    'protocol': 'Protocole',
    'activity_type': 'Type d’activité',
    'care_level': 'Niveau de soins',
  };

  static const productTypes = <String, String>{
    'medicine': 'Médicament',
    'consumable': 'Consommable',
    'device': 'Dispositif médical',
    'reagent': 'Réactif',
    'program_input': 'Intrant de programme',
    'other': 'Autre',
  };

  @override
  void initState() {
    super.initState();
    _tabs =
        TabController(length: 3, vsync: this, initialIndex: widget.initialTab)
          ..addListener(() {
            if (_tabs.indexIsChanging) return;
            // Chaque onglet s'ouvre sur ce qui est en service.
            _status = 'active';
            _load();
          });
    _initialize();
  }

  @override
  void dispose() {
    _tabs.dispose();
    _search.dispose();
    super.dispose();
  }

  /// Dit si la personne peut modifier.
  bool get _canManage => switch (_tabs.index) {
    0 =>
      ApplicationAccess.allows(_user, 'products.manage') ||
          ApplicationAccess.allows(_user, 'catalog.manage'),
    1 => ApplicationAccess.allows(_user, 'catalog.manage'),
    _ =>
      ApplicationAccess.allows(_user, 'standard_lists.manage') ||
          ApplicationAccess.allows(_user, 'catalog.manage'),
  };

  /// Prépare l'écran.
  Future<void> _initialize() async {
    try {
      final values = await Future.wait([
        AuthService().cachedUser(),
        _service.organizations(),
      ]);
      _user = values[0] as Map<String, dynamic>?;
      final organizations = values[1] as List<Map<String, dynamic>>;
      _organizationId = organizations.isEmpty
          ? null
          : '${organizations.first['id']}';
      await _load();
    } catch (_) {
      if (mounted) {
        setState(() {
          _loading = false;
          _error = 'Impossible de charger cette page.';
        });
      }
    }
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load() async {
    final organizationId = _organizationId;
    if (organizationId == null) {
      if (mounted) setState(() => _loading = false);
      return;
    }
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final search = _search.text.trim();
      final tab = _tabs.index;
      if (tab == 0) {
        final products = await _service.products(
          organizationId,
          search: search,
          type: _productType,
          status: _status,
        );
        _references = await _service.references(organizationId);
        // On a changé d'onglet entre-temps : cette réponse ne sert plus.
        if (tab != _tabs.index) return;
        _items = products;
      } else if (tab == 1) {
        final references = await _service.references(
          organizationId,
          search: search,
          type: _referenceType,
          status: _status,
        );
        if (tab != _tabs.index) return;
        _items = references;
      } else {
        final values = await Future.wait([
          // Les projets rangés par état, ou les listes archivées.
          _status == 'archived'
              ? _service.lists(organizationId, search: search, status: _status)
              : _service.projectListStates(organizationId),
          _service.products(organizationId, status: 'active'),
          _service.projects(organizationId),
        ]);
        if (tab != _tabs.index) return;
        _items = values[0];
        _products = values[1];
        _projects = values[2];
      }
    } on DioException catch (error) {
      _error = error.response?.statusCode == 403
          ? 'Vous n’avez pas la permission d’accéder à ce catalogue.'
          : 'Impossible de charger les données.';
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Demande avant d'archiver ou de ressortir.
  Future<void> _confirmAction(Map<String, dynamic> item) async {
    final archived = _status == 'archived';
    final accepted = await showAppDialogAsFormSheet<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(
          archived ? 'Restaurer cet élément ?' : 'Archiver cet élément ?',
        ),
        content: Text(
          archived
              ? 'Les données seront conservées et l’élément redeviendra actif.'
              : 'Aucune donnée ne sera supprimée définitivement.',
        ),
        actions: [
          AppButton.cancel(
            label: 'Annuler',
            compact: true,
            onPressed: () => Navigator.pop(context, false),
          ),
          AppButton.archive(
            label: archived ? 'Restaurer' : 'Archiver',
            compact: true,
            onPressed: () => Navigator.pop(context, true),
          ),
        ],
      ),
    );
    if (accepted != true) return;
    final resource = switch (_tabs.index) {
      0 => 'products',
      1 => 'references',
      _ => 'lists',
    };
    try {
      final online = archived
          ? await _service.restore(_organizationId!, resource, '${item['id']}')
          : await _service.archive(_organizationId!, resource, '${item['id']}');
      if (!online) _toast(pendingSyncMessage);
    } catch (error) {
      // Refus du serveur (409, 422…) ou pas d'internet : on le dit.
      _toast(
        _failureMessage(
          error,
          fallback: archived
              ? 'Restauration impossible.'
              : 'Archivage impossible.',
          offline: 'Connexion requise pour cette action.',
        ),
      );
      return;
    }
    await _load();
  }

  /// Ouvre le formulaire.
  Future<void> _openForm([Map<String, dynamic>? item]) async {
    if (_tabs.index == 0) return _productForm(item);
    return _referenceForm(item);
  }

  /// Le message à montrer après un échec : celui du serveur s'il y en a un.
  String _failureMessage(
    Object error, {
    required String fallback,
    String offline = 'Connexion requise pour enregistrer.',
  }) {
    if (error is! DioException) return fallback;
    final data = error.response?.data;
    final status = error.response?.statusCode;
    // Un refus expliqué (409, 422) sans détail par champ : on reprend sa phrase.
    if ((status == 409 || status == 422) &&
        data is Map &&
        data['errors'] is! Map &&
        '${data['message'] ?? ''}'.trim().isNotEmpty) {
      return '${data['message']}'.trim();
    }
    return formErrorMessage(error, fallback: fallback, offline: offline);
  }

  /// Montre un court message en bas de la page.
  void _toast(String message) {
    if (!mounted) return;
    ScaffoldMessenger.of(
      context,
    ).showSnackBar(SnackBar(content: Text(message)));
  }

  /// La version la plus récente (brouillon ou publiée) du détail d'un projet.
  Map<String, dynamic>? _currentVersion(Map<String, dynamic> detail) {
    final versions =
        ((detail['list'] as Map?)?['versions'] as List? ?? const [])
            .whereType<Map>()
            .map((v) => v.cast<String, dynamic>())
            .toList()
          ..sort(
            (a, b) => ((b['version_number'] as num?) ?? 0).compareTo(
              (a['version_number'] as num?) ?? 0,
            ),
          );
    return versions.firstOrNull;
  }

  /// Le formulaire d'une liste.
  Future<void> _projectListForm(Map<String, dynamic> item) async {
    if (_projects.isEmpty) {
      _toast('Aucun projet accessible.');
      return;
    }
    final projectIds = _projects.map((p) => '${p['id']}').toSet();
    // Le projet de la liste. S'il n'est plus accessible, rien n'est choisi
    // (sinon la liste déroulante plante).
    final wanted = '${item['scope_id']}';
    String? projectId = projectIds.contains(wanted) ? wanted : null;
    var detail = <String, dynamic>{};
    if (projectId != null) {
      try {
        detail = await _service.projectStandardList(projectId);
      } catch (error) {
        _toast(
          _failureMessage(
            error,
            fallback: 'Impossible d’ouvrir la liste standard de ce projet.',
            offline: 'Connexion requise pour ouvrir la liste standard.',
          ),
        );
        return;
      }
    }
    if (!mounted) return;
    final key = GlobalKey<FormState>();
    final code = TextEditingController(text: '${item['code']}');
    final name = TextEditingController(text: '${item['name']}');
    final exams = <String>{};
    final selectedProducts = <String>{};
    // Les produits montrés avec une case : ceux de l'organisation, puis la proposition.
    var choices = [..._products];
    var generating = false;
    var saving = false;
    String? sheetError;

    /// Coche ce que la version en cours contient déjà.
    void prefill() {
      exams.clear();
      selectedProducts.clear();
      final version = _currentVersion(detail);
      if (version == null) return;
      exams.addAll(
        ((version['laboratory_exam_ids'] as List?) ?? const []).map(
          (id) => '$id',
        ),
      );
      for (final product
          in (version['products'] as List? ?? const []).whereType<Map>()) {
        final id = '${product['id']}';
        selectedProducts.add(id);
        // Un produit retenu mais absent des choix : on l'ajoute pour le voir.
        if (!choices.any((p) => '${p['id']}' == id)) {
          choices = [...choices, product.cast<String, dynamic>()];
        }
      }
    }

    prefill();
    bool configured() =>
        ((detail['project_context']?['target_population_ids'] as List?) ??
                const [])
            .isNotEmpty;
    List<Map<String, dynamic>> refs(String type) =>
        ((detail['options']?[type] as List?) ?? const [])
            .cast<Map<String, dynamic>>();
    final saved = await showAppFormSheet<bool>(
      context: context,
      title: 'Liste standard du projet',
      description: 'Proposez les produits, puis décochez ceux à ne pas garder.',
      builder: (sheetContext) => StatefulBuilder(
        builder: (context, setSheetState) => SingleChildScrollView(
          padding: const EdgeInsets.all(20),
          child: Form(
            key: key,
            child: Column(
              children: [
                AppSelectField<String>(
                  initialValue: projectId,
                  decoration: const InputDecoration(labelText: 'Projet *'),
                  validator: (value) =>
                      value == null ? tr('Choisissez un projet') : null,
                  items: _projects
                      .map(
                        (p) => DropdownMenuItem(
                          value: '${p['id']}',
                          child: Text('${p['name']}'),
                        ),
                      )
                      .toList(),
                  onChanged: saving || generating
                      ? null
                      : (value) async {
                          if (value == null || value == projectId) return;
                          setSheetState(() {
                            projectId = value;
                            sheetError = null;
                          });
                          try {
                            final loaded = await _service.projectStandardList(
                              value,
                            );
                            if (!sheetContext.mounted) return;
                            setSheetState(() {
                              detail = loaded;
                              choices = [..._products];
                              prefill();
                            });
                          } catch (error) {
                            if (!sheetContext.mounted) return;
                            setSheetState(() {
                              detail = {};
                              exams.clear();
                              selectedProducts.clear();
                              sheetError = _failureMessage(
                                error,
                                fallback:
                                    'Impossible de charger ce projet. Réessayez.',
                                offline:
                                    'Connexion requise pour charger ce projet.',
                              );
                            });
                          }
                        },
                ),
                const SizedBox(height: 14),
                _requiredField(code, 'Code de la liste'),
                const SizedBox(height: 14),
                _requiredField(name, 'Nom de la liste'),
                const SizedBox(height: 14),
                // Tout vient de la configuration médicale du projet : rien à ressaisir.
                Text(
                  configured()
                      ? 'Les produits sont proposés d’après la configuration médicale du projet.'
                      : 'Ce projet n’est pas encore configuré : choisissez d’abord ses niveaux de soins et ses populations.',
                ),
                _referenceChecks(
                  'Examens de laboratoire',
                  refs('laboratory_exam'),
                  exams,
                  setSheetState,
                ),
                const SizedBox(height: 12),
                AppButton.primary(
                  label: 'Proposer les produits',
                  loading: generating,
                  onPressed:
                      generating || saving || projectId == null || !configured()
                      ? null
                      : () async {
                          setSheetState(() {
                            generating = true;
                            sheetError = null;
                          });
                          try {
                            final products = await _service
                                .generateProjectStandardList(projectId!, {
                                  'laboratory_exam_ids': exams.toList(),
                                });
                            if (!sheetContext.mounted) return;
                            // Rien de proposé : on garde les choix actuels et
                            // on dit pourquoi (défaut vu au téléphone le 22/12/2026).
                            if (products.isEmpty) {
                              setSheetState(
                                () => sheetError =
                                    'Aucun produit n’est relié aux pathologies de ce projet. '
                                    'Reliez des produits aux pathologies dans « Référentiel », '
                                    'ou cochez les produits vous-même. Vos choix sont gardés.',
                              );
                              return;
                            }
                            setSheetState(() {
                              choices = products;
                              selectedProducts
                                ..clear()
                                ..addAll(products.map((p) => '${p['id']}'));
                            });
                          } catch (error) {
                            if (!sheetContext.mounted) return;
                            setSheetState(
                              () => sheetError = _failureMessage(
                                error,
                                fallback: 'La proposition a échoué. Réessayez.',
                                offline:
                                    'La proposition automatique demande internet.',
                              ),
                            );
                          } finally {
                            // Le bouton redevient utilisable, quoi qu'il arrive.
                            if (sheetContext.mounted) {
                              setSheetState(() => generating = false);
                            }
                          }
                        },
                ),
                ...choices.map(
                  (p) => CheckboxListTile(
                    value: selectedProducts.contains('${p['id']}'),
                    title: Text('${p['name']}'),
                    subtitle: Text('${p['strength'] ?? ''}'),
                    onChanged: (v) => setSheetState(() {
                      v == true
                          ? selectedProducts.add('${p['id']}')
                          : selectedProducts.remove('${p['id']}');
                      sheetError = null;
                    }),
                  ),
                ),
                // Le message d'erreur reste dans la fenêtre, au-dessus des boutons.
                if (sheetError != null)
                  Padding(
                    padding: const EdgeInsets.only(top: 12),
                    child: Text(
                      sheetError!,
                      key: const ValueKey('standard-list-error'),
                      style: TextStyle(color: AppColors.dangerText),
                    ),
                  ),
                _formActions(sheetContext, saving, () async {
                  if (saving) return;
                  if (!(key.currentState?.validate() ?? false)) return;
                  if (selectedProducts.isEmpty) {
                    setSheetState(
                      () => sheetError = 'Cochez au moins un produit.',
                    );
                    return;
                  }
                  setSheetState(() {
                    saving = true;
                    sheetError = null;
                  });
                  try {
                    final online = await _service.saveProjectStandardList(
                      projectId: projectId!,
                      code: code.text.trim(),
                      name: name.text.trim(),
                      context: {'laboratory_exam_ids': exams.toList()},
                      productIds: selectedProducts.toList(),
                      organizationId: _organizationId,
                    );
                    // Sans Internet : gardé sur le téléphone, on le dit.
                    _toast(
                      online
                          ? 'Brouillon enregistré. Il reste à le valider.'
                          : pendingSyncMessage,
                    );
                    if (sheetContext.mounted) Navigator.pop(sheetContext, true);
                  } catch (error) {
                    if (!sheetContext.mounted) return;
                    setSheetState(
                      () => sheetError = _failureMessage(
                        error,
                        fallback:
                            'Enregistrement impossible. Vérifiez les informations.',
                      ),
                    );
                  } finally {
                    // Le bouton s'arrête de tourner et « Annuler » revient.
                    if (sheetContext.mounted) {
                      setSheetState(() => saving = false);
                    }
                  }
                }),
              ],
            ),
          ),
        ),
      ),
    );
    code.dispose();
    name.dispose();
    if (saved == true) await _load();
  }

  /// Les cases à cocher des références.
  Widget _referenceChecks(
    String title,
    List<Map<String, dynamic>> values,
    Set<String> selected,
    StateSetter setSheetState,
  ) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      // Rien à cocher : pas de titre tout seul.
      if (values.isNotEmpty)
        Padding(
          padding: const EdgeInsets.only(top: 14),
          child: Text(title, style: Theme.of(context).textTheme.titleSmall),
        ),
      ...values.map(
        (r) => CheckboxListTile(
          dense: true,
          value: selected.contains('${r['id']}'),
          title: Text('${r['name']}'),
          onChanged: (v) => setSheetState(
            () => v == true
                ? selected.add('${r['id']}')
                : selected.remove('${r['id']}'),
          ),
        ),
      ),
    ],
  );

  /// Le formulaire d'une référence.
  Future<void> _referenceForm(Map<String, dynamic>? item) async {
    final key = GlobalKey<FormState>();
    final code = TextEditingController(text: item?['code']?.toString());
    final name = TextEditingController(text: item?['name']?.toString());
    final description = TextEditingController(
      text: item?['description']?.toString(),
    );
    var type = item?['reference_type']?.toString() ?? 'category';
    var active = item?['is_active'] != false;
    var saving = false;
    final saved = await showAppFormSheet<bool>(
      context: context,
      title: item == null
          ? 'Ajouter un référentiel'
          : 'Modifier le référentiel',
      description: 'Les choix contrôlés garantissent la qualité des données.',
      builder: (sheetContext) => StatefulBuilder(
        builder: (context, setSheetState) => SingleChildScrollView(
          padding: const EdgeInsets.all(20),
          child: Form(
            key: key,
            child: Column(
              children: [
                AppSelectField<String>(
                  initialValue: type,
                  decoration: const InputDecoration(
                    labelText: 'Type de référentiel',
                  ),
                  items: referenceTypes.entries
                      .map(
                        (entry) => DropdownMenuItem(
                          value: entry.key,
                          child: Text(entry.value),
                        ),
                      )
                      .toList(),
                  onChanged: (value) => type = value ?? type,
                ),
                const SizedBox(height: 14),
                _requiredField(code, 'Code'),
                const SizedBox(height: 14),
                _requiredField(name, 'Libellé'),
                const SizedBox(height: 14),
                TextFormField(
                  controller: description,
                  maxLines: 3,
                  decoration: const InputDecoration(labelText: 'Description'),
                ),
                SwitchListTile.adaptive(
                  value: active,
                  title: const Text('Référentiel actif'),
                  onChanged: (value) => setSheetState(() => active = value),
                ),
                _formActions(sheetContext, saving, () async {
                  if (!(key.currentState?.validate() ?? false)) return;
                  setSheetState(() => saving = true);
                  try {
                    final online = await _service.saveReference(
                      organizationId: _organizationId!,
                      id: item?['id']?.toString(),
                      type: type,
                      code: code.text.trim(),
                      name: name.text.trim(),
                      description: description.text.trim(),
                      active: active,
                    );
                    // Sans Internet : gardé sur le téléphone, on le dit.
                    if (!online) _toast(pendingSyncMessage);
                    if (sheetContext.mounted) Navigator.pop(sheetContext, true);
                  } catch (_) {
                    setSheetState(() => saving = false);
                    if (sheetContext.mounted) {
                      ScaffoldMessenger.of(sheetContext).showSnackBar(
                        const SnackBar(
                          content: Text(
                            'Enregistrement impossible. Vérifiez les informations.',
                          ),
                        ),
                      );
                    }
                  }
                }),
              ],
            ),
          ),
        ),
      ),
    );
    code.dispose();
    name.dispose();
    description.dispose();
    if (saved == true) await _load();
  }

  /// Le formulaire d'un produit.
  Future<void> _productForm(Map<String, dynamic>? item) async {
    final key = GlobalKey<FormState>();
    final code = TextEditingController(text: item?['code']?.toString());
    final name = TextEditingController(text: item?['name']?.toString());
    final generic = TextEditingController(
      text: item?['generic_name']?.toString(),
    );
    final strength = TextEditingController(text: item?['strength']?.toString());
    final packaging = TextEditingController(
      text: item?['packaging']?.toString(),
    );
    final barcode = TextEditingController(text: _barcodes(item));
    final links = readProductLinks(item);
    final description = TextEditingController(
      text: item?['description']?.toString(),
    );
    var type = item?['product_type']?.toString() ?? 'medicine';
    var category = item?['category_id']?.toString();
    var family = item?['therapeutic_family_id']?.toString();
    var unit = item?['base_unit_id']?.toString();
    var form = item?['dosage_form_id']?.toString();
    var route = item?['administration_route_id']?.toString();
    var controlled = item?['is_controlled'] == true;
    var active = item?['is_active'] != false;
    var saving = false;
    final saved = await showAppFormSheet<bool>(
      context: context,
      title: item == null ? 'Ajouter un produit' : 'Modifier le produit',
      builder: (sheetContext) => StatefulBuilder(
        builder: (context, setSheetState) => SingleChildScrollView(
          padding: const EdgeInsets.all(20),
          child: Form(
            key: key,
            child: Column(
              children: [
                _requiredField(name, 'Désignation'),
                const SizedBox(height: 14),
                _requiredField(code, 'Code interne'),
                const SizedBox(height: 14),
                AppSelectField<String>(
                  initialValue: type,
                  decoration: const InputDecoration(
                    labelText: 'Type de produit',
                  ),
                  items: [
                    for (final choice in productTypes.entries)
                      DropdownMenuItem(
                        value: choice.key,
                        child: Text(choice.value),
                      ),
                  ],
                  onChanged: (value) => type = value ?? type,
                ),
                const SizedBox(height: 14),
                TextFormField(
                  controller: strength,
                  decoration: const InputDecoration(
                    labelText: 'Dosage',
                    hintText: 'Ex. 500 mg',
                  ),
                ),
                const SizedBox(height: 14),
                _requiredField(packaging, 'Conditionnement'),
                const SizedBox(height: 20),
                ProductLinksEditor(links: links, references: _references),
                const SizedBox(height: 14),
                TextFormField(
                  controller: barcode,
                  minLines: 1,
                  maxLines: 4,
                  decoration: const InputDecoration(
                    labelText: 'Codes-barres (un par ligne)',
                  ),
                ),
                const SizedBox(height: 8),
                // Le moins utile reste fermé : la fiche est plus courte.
                ExpansionTile(
                  tilePadding: EdgeInsets.zero,
                  childrenPadding: const EdgeInsets.only(top: 8, bottom: 8),
                  shape: const Border(),
                  title: Text(tr('Plus de détails')),
                  children: [
                    TextFormField(
                      controller: generic,
                      decoration: const InputDecoration(
                        labelText: 'DCI (nom générique)',
                      ),
                    ),
                    ..._referenceSelect(
                      'Catégorie',
                      'category',
                      category,
                      (value) => category = value,
                    ),
                    ..._referenceSelect(
                      'Famille thérapeutique',
                      'therapeutic_family',
                      family,
                      (value) => family = value,
                    ),
                    ..._referenceSelect(
                      'Unité de base',
                      'unit',
                      unit,
                      (value) => unit = value,
                    ),
                    ..._referenceSelect(
                      'Forme pharmaceutique',
                      'dosage_form',
                      form,
                      (value) => form = value,
                    ),
                    ..._referenceSelect(
                      'Voie d’administration',
                      'administration_route',
                      route,
                      (value) => route = value,
                    ),
                    const SizedBox(height: 14),
                    TextFormField(
                      controller: description,
                      maxLines: 3,
                      decoration: const InputDecoration(
                        labelText: 'Description',
                      ),
                    ),
                    SwitchListTile.adaptive(
                      contentPadding: EdgeInsets.zero,
                      value: controlled,
                      title: const Text('Sous contrôle particulier'),
                      onChanged: (value) =>
                          setSheetState(() => controlled = value),
                    ),
                    SwitchListTile.adaptive(
                      contentPadding: EdgeInsets.zero,
                      value: active,
                      title: const Text('Produit en service'),
                      onChanged: (value) => setSheetState(() => active = value),
                    ),
                  ],
                ),
                _formActions(sheetContext, saving, () async {
                  if (!(key.currentState?.validate() ?? false)) return;
                  setSheetState(() => saving = true);
                  try {
                    final online = await _service.saveProduct(
                      organizationId: _organizationId!,
                      id: item?['id']?.toString(),
                      data: {
                        'code': code.text.trim(),
                        'name': name.text.trim(),
                        'generic_name': generic.text.trim(),
                        'product_type': type,
                        'category_id': category,
                        'therapeutic_family_id': family,
                        'base_unit_id': unit,
                        'dosage_form_id': form,
                        'administration_route_id': route,
                        'strength': strength.text.trim(),
                        'packaging': packaging.text.trim(),
                        'description': description.text.trim(),
                        'is_controlled': controlled,
                        'is_active': active,
                        'codes': _codes(item, barcode.text),
                        'links': links,
                      },
                    );
                    // Sans Internet : gardé sur le téléphone, on le dit.
                    if (!online) _toast(pendingSyncMessage);
                    if (sheetContext.mounted) Navigator.pop(sheetContext, true);
                  } on DioException catch (error) {
                    setSheetState(() => saving = false);
                    if (sheetContext.mounted) {
                      ScaffoldMessenger.of(sheetContext).showSnackBar(
                        SnackBar(
                          content: Text(
                            formErrorMessage(
                              error,
                              fallback:
                                  'Enregistrement impossible. Vérifiez les champs.',
                            ),
                          ),
                        ),
                      );
                    }
                  }
                }),
              ],
            ),
          ),
        ),
      ),
    );
    for (final controller in [
      code,
      name,
      generic,
      strength,
      packaging,
      barcode,
      description,
    ]) {
      controller.dispose();
    }
    if (saved == true) await _load();
  }

  /// Une case obligatoire.
  Widget _requiredField(TextEditingController controller, String label) =>
      TextFormField(
        controller: controller,
        decoration: InputDecoration(labelText: label),
        validator: (value) => value == null || value.trim().isEmpty
            ? tr('Champ obligatoire')
            : null,
      );

  /// Une liste de références à choisir, si le référentiel en contient.
  List<Widget> _referenceSelect(
    String label,
    String type,
    String? value,
    ValueChanged<String?> changed,
  ) {
    final values = _references
        .where((item) => item['reference_type'] == type)
        .toList();
    // Aucun choix dans le référentiel : une liste vide ne sert à rien.
    if (values.isEmpty) return const [];
    final field = AppSelectField<String>(
      initialValue: values.any((item) => '${item['id']}' == value)
          ? value
          : null,
      decoration: InputDecoration(labelText: label),
      items: [
        const DropdownMenuItem<String>(
          value: null,
          child: Text('Non renseigné'),
        ),
        ...values.map(
          (item) => DropdownMenuItem(
            value: '${item['id']}',
            child: Text('${item['name']}'),
          ),
        ),
      ],
      onChanged: changed,
    );
    return [const SizedBox(height: 14), field];
  }

  /// Les boutons du bas du formulaire.
  Widget _formActions(
    BuildContext context,
    bool saving,
    Future<void> Function() save,
  ) => Padding(
    padding: const EdgeInsets.only(top: 18),
    child: Row(
      children: [
        Expanded(
          child: AppButton.cancel(
            onPressed: saving ? null : () => Navigator.pop(context, false),
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: AppButton.save(loading: saving, onPressed: save),
        ),
      ],
    ),
  );

  /// Les codes déjà enregistrés.
  List<Map<String, dynamic>> _savedCodes(Map<String, dynamic>? item) =>
      ((item?['codes'] as List?) ?? const [])
          .map((code) => (code as Map).cast<String, dynamic>())
          .toList();

  /// Les codes-barres enregistrés, un par ligne.
  String _barcodes(Map<String, dynamic>? item) => _savedCodes(item)
      .where((code) => code['code_type'] == 'barcode')
      .map((code) => '${code['value']}')
      .join('\n');

  /// Les codes-barres écrits, plus les autres codes (QR, interne) qu'on garde.
  List<Map<String, dynamic>> _codes(Map<String, dynamic>? item, String text) =>
      [
        for (final value
            in text
                .split('\n')
                .map((line) => line.trim())
                .where((line) => line.isNotEmpty)
                .toSet())
          {'code_type': 'barcode', 'value': value},
        for (final code in _savedCodes(item))
          if (code['code_type'] != 'barcode')
            {'code_type': code['code_type'], 'value': code['value']},
      ];

  /// Le nom du bouton d'ajout. Les listes se préparent depuis leur projet.
  String get _addLabel => switch (_tabs.index) {
    0 => 'Ajouter un produit',
    _ => 'Ajouter une référence',
  };

  /// « 1 produit », « 12 produits »…
  String get _countLabel {
    final plural = _items.length > 1 ? 's' : '';
    return switch (_tabs.index) {
      0 => '${_items.length} produit$plural',
      1 => '${_items.length} référence$plural',
      _ => '${_items.length} liste$plural',
    };
  }

  /// Une liste pour trier : l'état, ou le type.
  Widget _filter(
    String label,
    String value,
    Map<String, String> choices,
    ValueChanged<String> changed,
  ) => AppSelectField<String>(
    initialValue: value,
    decoration: InputDecoration(labelText: tr(label)),
    items: [
      for (final choice in choices.entries)
        DropdownMenuItem(
          value: choice.key,
          child: Text(tr(choice.value), overflow: TextOverflow.ellipsis),
        ),
    ],
    onChanged: (value) {
      changed(value ?? '');
      _load();
    },
  );

  @override
  Widget build(BuildContext context) => Scaffold(
    drawer: const AppNavigationDrawer(),
    appBar: AppBar(
      title: Text(tr('Produits et listes')),
      bottom: TabBar(
        controller: _tabs,
        // Trois parts égales : aucun nom n'est coupé.
        isScrollable: false,
        tabAlignment: TabAlignment.fill,
        labelPadding: const EdgeInsets.symmetric(horizontal: 4),
        tabs: [
          Tab(text: tr('Produits')),
          Tab(text: tr('Référentiel')),
          Tab(text: tr('Listes')),
        ],
      ),
    ),
    body: RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
        children: [
          if (_tabs.index == 2 && _status == 'archived') ...[
            AppButton.text(
              label: 'Retour aux projets',
              icon: Icons.arrow_back_rounded,
              onPressed: () {
                _status = 'active';
                _load();
              },
            ),
            const SizedBox(height: 12),
          ],
          // Les projets rangés par état ont leur propre recherche.
          if (!_projectsView) ...[
            AppSearchField(
              controller: _search,
              hint: _tabs.index == 0
                  ? 'Nom, code ou code-barres'
                  : 'Nom ou code',
              options: () => _items.map((item) => '${item['name']}'),
              source: _tabs.index == 0 ? 'products' : null,
              onSubmitted: (_) => _load(),
            ),
            const SizedBox(height: 12),
            if (_tabs.index < 2)
              Row(
                children: [
                  Expanded(
                    child: _filter('État', _status, const {
                      'active': 'En service',
                      'inactive': 'Hors service',
                      'archived': 'Archivés',
                    }, (value) => _status = value),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: _tabs.index == 0
                        ? _filter('Type', _productType, const {
                            '': 'Tous',
                            ...productTypes,
                          }, (value) => _productType = value)
                        : _filter('Type', _referenceType, const {
                            '': 'Tous',
                            ...referenceTypes,
                          }, (value) => _referenceType = value),
                  ),
                ],
              ),
            if (_canManage && _status != 'archived') ...[
              const SizedBox(height: 12),
              AppButton.add(
                label: _addLabel,
                expanded: true,
                // On attend l'organisation : sans elle, rien ne s'enregistre.
                onPressed: _organizationId == null ? null : () => _openForm(),
              ),
            ],
            const SizedBox(height: 16),
          ],
          if (_loading)
            const Center(
              child: Padding(
                padding: EdgeInsets.all(32),
                child: CircularProgressIndicator(),
              ),
            )
          else if (_error != null)
            _MessageCard(
              icon: Icons.error_outline,
              text: tr(_error!),
              onRetry: _organizationId == null ? _initialize : _load,
            )
          else if (_projectsView) ...[
            ProjectListsView(rows: _items, onAction: _listAction),
            if (_canManage)
              AppButton.text(
                label: 'Listes archivées',
                icon: Icons.archive_outlined,
                onPressed: () {
                  _status = 'archived';
                  _load();
                },
              ),
          ] else if (_items.isEmpty)
            _MessageCard(
              icon: Icons.inventory_2_outlined,
              text: tr(
                _search.text.trim().isEmpty
                    ? 'Rien à montrer pour le moment.'
                    : 'Aucun résultat pour cette recherche.',
              ),
            )
          else ...[
            Text(
              _countLabel,
              style: TextStyle(color: AppColors.textMuted, fontSize: 13),
            ),
            const SizedBox(height: 8),
            AppPagedList(
              name:
                  'catalog-${_tabs.index}-$_status-$_productType-$_referenceType-${_search.text}',
              items: _items,
              builder: (item) => _itemCard(item),
            ),
          ],
        ],
      ),
    ),
  );

  /// La petite ligne grise sous le nom.
  String _subtitle(Map<String, dynamic> item) => [
    '${item['code']}',
    ...switch (_tabs.index) {
      0 => [
        productTypes[item['product_type']] ?? '${item['product_type'] ?? ''}',
        '${item['strength'] ?? ''}',
        '${item['packaging'] ?? ''}',
      ],
      1 => [
        referenceTypes[item['reference_type']] ?? '${item['reference_type']}',
      ],
      _ => ['Version ${item['latest_version']?['version_number'] ?? 1}'],
    },
  ].where((text) => text.isNotEmpty).join(' · ');

  /// Les niveaux de soins où le produit sert.
  Widget _productLevels(Map<String, dynamic> item) {
    final levels = ((item['standard_links'] as List?) ?? const [])
        .map(
          (link) => '${((link as Map)['care_level'] as Map?)?['name'] ?? ''}',
        )
        .where((name) => name.isNotEmpty)
        .toSet();
    return Padding(
      padding: const EdgeInsets.only(top: 6),
      child: Text(
        levels.isEmpty
            ? tr('Relié à aucun niveau de soins')
            : levels.join(', '),
        style: TextStyle(
          color: levels.isEmpty ? AppColors.primaryText : AppColors.textMuted,
          fontSize: 12,
        ),
      ),
    );
  }

  /// Vrai quand on voit les projets rangés par état.
  bool get _projectsView => _tabs.index == 2 && _status != 'archived';

  /// Fait l'action choisie sur la liste d'un projet.
  void _listAction(ProjectListAction action, Map<String, dynamic> row) {
    final list = row['list'] as Map?;
    // Une liste neuve reçoit un code et un nom, à corriger si besoin.
    final item = <String, dynamic>{
      'id': list?['id'],
      'scope_id': row['id'],
      'code': list?['code'] ?? '${row['code']}_STD',
      'name': list?['name'] ?? 'Liste standard ${row['name']}',
    };
    switch (action) {
      case ProjectListAction.open:
        _openList(row);
      case ProjectListAction.validate:
        _openList(row, review: true);
      case ProjectListAction.prepare || ProjectListAction.edit:
        _projectListForm(item);
      case ProjectListAction.configure:
        _configure(row);
      case ProjectListAction.facilities:
        _openFacilities(item);
      case ProjectListAction.archive:
        _confirmAction(item);
    }
  }

  /// Ouvre la liste d'un projet. Avec [review], on lit le brouillon et on
  /// peut le valider : rien n'est validé sans avoir vu les produits.
  Future<void> _openList(
    Map<String, dynamic> row, {
    bool review = false,
  }) async {
    final online = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => ProjectStandardListPage(
          user: _user ?? const {},
          projectId: '${row['id']}',
          review: review,
          service: _service,
        ),
      ),
    );
    if (online == null || !mounted) return;
    _toast(online ? 'Liste standard validée et activée.' : pendingSyncMessage);
    await _load();
  }

  /// Ouvre les choix médicaux d'un projet pas encore configuré.
  Future<void> _configure(Map<String, dynamic> row) async {
    final saved = await showMedicalConfigurationEditor(
      context,
      service: OrganizationService(),
      projectId: '${row['id']}',
      organizationId: _organizationId!,
      projectName: '${row['name']}',
    );
    if (saved != true || !mounted) return;
    _toast('Configuration médicale enregistrée.');
    await _load();
  }

  /// Ouvre les listes par FOSA de ce projet.
  void _openFacilities(Map<String, dynamic> item) => Navigator.of(context).push(
    MaterialPageRoute<void>(
      builder: (_) => FacilityListsPage(
        service: _service,
        projectId: '${item['scope_id']}',
        organizationId: _organizationId,
        canManage: ApplicationAccess.allows(_user, 'standard_lists.manage'),
      ),
    ),
  );

  /// La carte d'un élément. On la touche pour l'ouvrir ; le reste est dans le menu.
  Widget _itemCard(Map<String, dynamic> item) {
    final archived = _status == 'archived';
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      clipBehavior: Clip.antiAlias,
      child: ListTile(
        contentPadding: const EdgeInsets.fromLTRB(16, 8, 6, 8),
        onTap: _canManage && !archived ? () => _openForm(item) : null,
        title: Text(
          '${item['name']}',
          style: const TextStyle(fontWeight: FontWeight.w700),
        ),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const SizedBox(height: 2),
            Text(_subtitle(item)),
            if (_tabs.index == 0) _productLevels(item),
            if (item['_sync_status'] != null) ...[
              const SizedBox(height: 8),
              _SyncStatusBadge(status: '${item['_sync_status']}'),
            ],
          ],
        ),
        trailing: !_canManage
            ? null
            : PopupMenuButton<String>(
                tooltip: tr('Actions'),
                onSelected: (action) => switch (action) {
                  'edit' => _openForm(item),
                  _ => _confirmAction(item),
                },
                itemBuilder: (_) => [
                  if (!archived)
                    PopupMenuItem(value: 'edit', child: Text(tr('Modifier'))),
                  PopupMenuItem(
                    value: 'archive',
                    child: Text(tr(archived ? 'Restaurer' : 'Archiver')),
                  ),
                ],
              ),
      ),
    );
  }
}

/// La pastille « en attente d'envoi ».
class _SyncStatusBadge extends StatelessWidget {
  const _SyncStatusBadge({required this.status});

  final String status;

  @override
  Widget build(BuildContext context) {
    final (label, icon, color) = switch (status) {
      'conflict' => (
        'Conflit',
        Icons.warning_amber_rounded,
        AppColors.dangerText,
      ),
      'failed' => ('Échec', Icons.error_outline_rounded, AppColors.dangerText),
      'synced' => (
        'Synchronisé',
        Icons.cloud_done_outlined,
        AppColors.successText,
      ),
      _ => ('En attente', Icons.cloud_upload_outlined, AppColors.infoText),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 6),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: color.withValues(alpha: 0.35)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 15, color: color),
          const SizedBox(width: 5),
          Text(
            label,
            style: TextStyle(
              color: color,
              fontSize: 12,
              fontWeight: FontWeight.w700,
            ),
          ),
        ],
      ),
    );
  }
}

/// Une carte avec un message.
class _MessageCard extends StatelessWidget {
  const _MessageCard({required this.icon, required this.text, this.onRetry});
  final IconData icon;
  final String text;

  /// Pour essayer encore, après une erreur.
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(28),
      child: Column(
        children: [
          Icon(icon, size: 38),
          const SizedBox(height: 10),
          Text(text, textAlign: TextAlign.center),
          if (onRetry != null) ...[
            const SizedBox(height: 14),
            AppButton.secondary(
              label: 'Réessayer',
              icon: Icons.refresh_rounded,
              onPressed: onRetry,
            ),
          ],
        ],
      ),
    ),
  );
}
