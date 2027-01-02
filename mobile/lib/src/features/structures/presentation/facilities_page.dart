import 'dart:async';
import 'dart:convert';

import 'package:dio/dio.dart';
import '../../../core/widgets/app_tab.dart';
import '../../../core/localization/material.dart';

import '../../../core/access/application_access.dart';
import '../../../core/data/never_loaded.dart';
import '../../../core/localization/app_texts.dart';
import '../../../core/sync/refresh_after_sync.dart';
import '../../../core/security/form_fields.dart';
import '../../../core/security/account_fields.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../auth/data/auth_service.dart';
import '../../organizations/data/organization_service.dart';
import '../data/structure_service.dart';
import '../../../core/widgets/app_pagination.dart';
import '../../../core/widgets/app_select_field.dart';
import '../../../core/widgets/app_search_field.dart';
import '../../../core/widgets/app_step_chip.dart';

/// La première étape mal remplie.
@visibleForTesting
int? facilityFormFirstInvalidStep({
  required String code,
  required String name,
  required String? careLevel,
  required String facilityType,
}) {
  if (FormFields.code(code) != null ||
      AccountFields.name(name, max: 180) != null) {
    return 0;
  }
  if (careLevel == null ||
      !_FacilityFormState._types.containsKey(facilityType)) {
    return 1;
  }
  return null;
}

/// Ouvre le formulaire d'une FOSA avec des choix donnés à l'avance.
/// Sert aux tests d'écran : sans passer par le serveur.
@visibleForTesting
Future<String?> showFacilityFormSheetForTesting({
  required BuildContext context,
  required String organizationId,
  required StructureService service,
  List<Map<String, dynamic>> projects = const [],
  Map<String, dynamic>? v1Options,
  String? scopedProjectId,
}) => showAppFormSheet<String>(
  context: context,
  title: 'Nouvelle formation sanitaire',
  builder: (_) => _FacilityForm(
    organizationId: organizationId,
    service: service,
    missions: const [],
    projects: projects,
    v1Options: v1Options,
    scopedProjectId: scopedProjectId,
  ),
);

/// Ouvre le formulaire d'un site.
Future<String?> showDispensingSiteFormSheet({
  required BuildContext context,
  required String organizationId,
  required Map<String, dynamic> facility,
  required StructureService service,
}) => showAppFormSheet<String>(
  context: context,
  title: 'Ajouter un point de dispensation',
  description: 'Ce site sera rattaché à ${facility['name']}.',
  builder: (_) => _ChildForm(
    organizationId: organizationId,
    facilityId: '${facility['id']}',
    kind: 'site',
    service: service,
  ),
);

/// Les populations et pathologies permises pour les niveaux cochés.
/// Le serveur applique exactement la même règle.
class FacilityChoices {
  const FacilityChoices(this.populations, this.pathologies);

  factory FacilityChoices.from(
    List<Map<String, dynamic>> configuration, {
    required Set<String> levels,
    required Set<String> selectedPopulations,
  }) {
    final chosen = configuration.where((l) => levels.contains('${l['id']}'));
    return FacilityChoices(
      {
        for (final level in chosen)
          for (final id in level['target_population_ids'] as List? ?? const [])
            '$id',
      },
      {
        for (final level in chosen)
          for (final row
              in (level['pathologies'] as List? ?? const []).whereType<Map>())
            if ((row['target_population_ids'] as List? ?? const []).any(
              (id) => selectedPopulations.contains('$id'),
            ))
              '${row['pathology_id']}',
      },
    );
  }

  final Set<String> populations;
  final Set<String> pathologies;
}

/// La page des FOSA.
class FacilitiesPage extends StatefulWidget {
  const FacilitiesPage({
    required this.organizationId,
    required this.organizationName,
    this.scopedProject,
    this.embedded = false,
    this.projectAdmin = false,
    super.key,
  });

  /// Vrai quand la page est un onglet de « Projet & FOSA » : pas de barre en haut.
  final bool embedded;

  /// Vrai pour l'Admin Projet : le formulaire propose les choix validés
  /// par la Coordination (règles « V1 »).
  final bool projectAdmin;
  final String organizationId;
  final String organizationName;
  final Map<String, dynamic>? scopedProject;

  @override
  State<FacilitiesPage> createState() => _FacilitiesPageState();
}

/// Ce que « FacilitiesPage » retient pendant qu'on s'en sert.
class _FacilitiesPageState extends State<FacilitiesPage>
    with SingleTickerProviderStateMixin, RefreshAfterSync {
  final _service = StructureService();
  final _organizationService = OrganizationService();
  final _search = TextEditingController();
  late final TabController _tabs;
  List<Map<String, dynamic>> _active = [];
  List<Map<String, dynamic>> _archived = [];

  /// Vrai si la personne peut ajouter, modifier et ranger des FOSA.
  bool _canManage = false;
  List<Map<String, dynamic>> _missions = [];
  List<Map<String, dynamic>> _projects = [];
  bool _loading = true;
  bool _offline = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _tabs = TabController(length: 2, vsync: this);
    _load();
    _readRights();
    refreshAfterSync(_service.pendingCount(), _load);
  }

  /// Relit les droits gardés sur le téléphone.
  Future<void> _readRights() async {
    final user = await AuthService().cachedUser();
    if (!mounted) return;
    setState(
      () => _canManage = ApplicationAccess.allows(
        user,
        'health_facilities.manage',
      ),
    );
  }

  @override
  void dispose() {
    _tabs.dispose();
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
      final values = await Future.wait([
        _service.list(widget.organizationId, search: _search.text.trim()),
        // L'Admin Projet n'a pas accès aux coordinations : sa FOSA prend
        // celle du projet. Un refus ici ne doit pas bloquer la page.
        _organizationService
            .missions(widget.organizationId)
            .catchError((Object _) => <Map<String, dynamic>>[]),
        _organizationService.projects(organizationId: widget.organizationId),
      ]);
      final result = values[0] as Map<String, dynamic>;
      final pagination =
          result['facilities'] as Map<String, dynamic>? ?? const {};
      if (!mounted) return;
      setState(() {
        _active = (pagination['data'] as List<dynamic>? ?? [])
            .cast<Map<String, dynamic>>();
        _archived = (result['archived_facilities'] as List<dynamic>? ?? [])
            .cast<Map<String, dynamic>>();
        _offline = result['offline'] == true;
        _missions = values[1] as List<Map<String, dynamic>>;
        _projects = values[2] as List<Map<String, dynamic>>;
        if (widget.scopedProject != null &&
            !_projects.any(
              (item) => '${item['id']}' == '${widget.scopedProject!['id']}',
            )) {
          _projects = [widget.scopedProject!, ..._projects];
        }
      });
    } on DioException catch (error) {
      if (mounted) {
        setState(() {
          _error = error.response?.statusCode == 403
              ? 'Vous n’avez pas accès aux formations sanitaires.'
              : 'Impossible de charger les formations sanitaires.';
        });
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Ouvre le formulaire d'une FOSA.
  Future<void> _openFacilityForm([Map<String, dynamic>? facility]) async {
    Map<String, dynamic>? v1Options;
    final scopedProjectId = widget.scopedProject?['id']?.toString();
    if (widget.projectAdmin) {
      String? refusal;
      try {
        v1Options = await _service.facilityOptions(
          widget.organizationId,
          projectId: scopedProjectId,
        );
      } on DioException catch (error) {
        // Le serveur a répondu « non » : ce n'est pas un problème de réseau.
        v1Options = null;
        if (error.response != null) {
          refusal =
              'Les choix de la FOSA sont introuvables pour votre projet. Vérifiez que votre compte est rattaché à un seul projet.';
        }
      } catch (_) {
        v1Options = null;
      }
      if (!mounted) return;
      // Une réponse vide (hors ligne, jamais synchronisé) compte comme « rien ».
      if (v1Options != null && v1Options['care_levels'] == null) {
        v1Options = null;
      }
      if (v1Options == null) {
        _success(
          refusal ??
              'Les choix de la FOSA ne sont pas encore disponibles hors ligne : connectez-vous une première fois.',
          error: refusal != null,
        );
        return;
      }
    }
    if (!mounted) return;
    final saved = await showAppFormSheet<String>(
      context: context,
      title: facility == null
          ? 'Nouvelle formation sanitaire'
          : 'Modifier la formation sanitaire',
      description: 'Informations administratives et niveau de prise en charge.',
      builder: (sheetContext) => _FacilityForm(
        organizationId: widget.organizationId,
        facility: facility,
        service: _service,
        missions: _missions,
        projects: _projects,
        v1Options: v1Options,
        scopedProjectId: scopedProjectId,
      ),
    );
    if (saved != null) {
      _success(
        saved == 'pending'
            ? 'Formation enregistrée hors connexion. Synchronisation en attente.'
            : facility == null
            ? 'Formation sanitaire créée.'
            : 'Formation sanitaire modifiée.',
      );
      await _load();
    }
  }

  /// Range aux archives, après confirmation.
  Future<void> _archive(Map<String, dynamic> facility) async {
    final confirmed = await _confirm(
      title: 'Archiver cette formation ?',
      message:
          '${facility['name']} sera déplacée dans les formations archivées. Ses données seront conservées.',
      action: 'Archiver',
    );
    if (!confirmed) return;
    await _run(
      () => _service.archiveFacility(
        widget.organizationId,
        facility['id'] as String,
      ),
      'Formation sanitaire archivée.',
    );
  }

  /// Ressort des archives, après confirmation.
  Future<void> _restore(Map<String, dynamic> facility) async {
    final confirmed = await _confirm(
      title: 'Restaurer cette formation ?',
      message: '${facility['name']} réapparaîtra dans la liste active.',
      action: 'Restaurer',
    );
    if (!confirmed) return;
    await _run(
      () => _service.restoreFacility(
        widget.organizationId,
        facility['id'] as String,
      ),
      'Formation sanitaire restaurée.',
    );
  }

  /// Fait l'action, montre le résultat, puis recharge.
  Future<void> _run(Future<Object?> Function() action, String message) async {
    try {
      await action();
      _success(message);
      await _load();
    } on DioException catch (error) {
      if (!mounted) return;
      _success(
        error.response?.statusCode == 403
            ? 'Action non autorisée pour votre rôle.'
            : 'L’action n’a pas pu être effectuée.',
        error: true,
      );
    }
  }

  /// Demande si on est sûr.
  Future<bool> _confirm({
    required String title,
    required String message,
    required String action,
  }) async {
    return await showAppDialogAsFormSheet<bool>(
          context: context,
          builder: (context) => AlertDialog(
            icon: Icon(Icons.archive_outlined, color: AppTheme.red, size: 34),
            title: Text(title),
            content: Text(message),
            actions: [
              AppButton.cancel(
                compact: true,
                onPressed: () => Navigator.pop(context, false),
              ),
              AppButton.archive(
                compact: true,
                label: action,
                onPressed: () => Navigator.pop(context, true),
              ),
            ],
          ),
        ) ??
        false;
  }

  /// Montre un message de réussite.
  void _success(String message, {bool error = false}) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        backgroundColor: AppColors.fill(error ? AppTheme.red : AppTheme.green),
        content: Text(message),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    // Les onglets Actives / Archivées : dans la barre du haut, ou en tête de page en mode onglet.
    final stateTabs = TabBar(
      controller: _tabs,
      tabs: [
        AppTab('Actives (${_active.length})'),
        AppTab('Archivées (${_archived.length})'),
      ],
    );
    return Scaffold(
      appBar: widget.embedded
          ? null
          : AppBar(
              title: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Formations sanitaires'),
                  Text(
                    widget.organizationName,
                    style: TextStyle(
                      color: AppTheme.muted,
                      fontSize: 12,
                      fontWeight: FontWeight.w500,
                    ),
                  ),
                ],
              ),
              bottom: stateTabs,
            ),
      // La Coordination peut couper ce droit : sans lui, on ne fait que regarder.
      floatingActionButton: !_canManage
          ? null
          : AppFab(
              tooltip: tr('Ajouter une formation sanitaire'),
              onPressed: _openFacilityForm,
            ),
      body: Column(
        children: [
          if (widget.embedded)
            Material(color: AppColors.surface, child: stateTabs),
          if (_offline)
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
              color: AppTheme.blue.withValues(alpha: .09),
              child: Row(
                children: [
                  Icon(Icons.cloud_off_rounded, color: AppTheme.blue, size: 18),
                  SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      'Mode hors connexion — les modifications seront synchronisées automatiquement.',
                      style: TextStyle(
                        color: AppTheme.blue,
                        fontWeight: FontWeight.w600,
                        fontSize: 12,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 10),
            child: AppSearchField(
              controller: _search,
              hint: 'Rechercher par nom ou code',
              options: () => _active.map((item) => '${item['name']}'),
              source: 'facilities',
              onSubmitted: (_) => _load(),
            ),
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _error != null
                ? _EmptyState(
                    icon: Icons.cloud_off_rounded,
                    title: 'Chargement impossible',
                    message: _error!,
                    action: AppButton.text(
                      label: 'Réessayer',
                      icon: Icons.refresh_rounded,
                      onPressed: _load,
                    ),
                  )
                : TabBarView(
                    controller: _tabs,
                    children: [
                      _FacilityList(
                        facilities: _active,
                        search: _search.text,
                        onRefresh: _load,
                        emptyMessage:
                            'Aucune formation sanitaire active pour cette organisation.',
                        showProjects: widget.scopedProject == null,
                        onTap: (facility) async {
                          await Navigator.of(context).push(
                            MaterialPageRoute<void>(
                              builder: (_) => FacilityDetailsPage(
                                organizationId: widget.organizationId,
                                facility: facility,
                                service: _service,
                                canManage: _canManage,
                              ),
                            ),
                          );
                          await _load();
                        },
                        onEdit: _canManage ? _openFacilityForm : null,
                        onArchive: _canManage ? _archive : null,
                      ),
                      _FacilityList(
                        facilities: _archived,
                        search: _search.text,
                        onRefresh: _load,
                        emptyMessage: 'Aucune formation sanitaire archivée.',
                        archived: true,
                        onRestore: _canManage ? _restore : null,
                      ),
                    ],
                  ),
          ),
        ],
      ),
    );
  }
}

/// Le formulaire d'une FOSA, étape par étape.
class _FacilityForm extends StatefulWidget {
  const _FacilityForm({
    required this.organizationId,
    required this.service,
    required this.missions,
    required this.projects,
    this.facility,
    this.v1Options,
    this.scopedProjectId,
  });

  final String organizationId;
  final StructureService service;
  final List<Map<String, dynamic>> missions;
  final List<Map<String, dynamic>> projects;
  final Map<String, dynamic>? facility;

  /// Admin Projet (V1) : choix issus de la configuration validée du projet.
  final Map<String, dynamic>? v1Options;

  /// Le projet de l'Admin Projet : la FOSA y est rattachée d'office.
  final String? scopedProjectId;

  @override
  State<_FacilityForm> createState() => _FacilityFormState();
}

/// Ce que « _FacilityForm » retient pendant qu'on s'en sert.
class _FacilityFormState extends State<_FacilityForm> {
  final _informationKey = GlobalKey<FormState>();
  final _classificationKey = GlobalKey<FormState>();
  final _locationKey = GlobalKey<FormState>();
  final _pages = PageController();
  int _step = 0;

  /// Le message qui explique pourquoi « Suivant » ne passe pas (nul = rien à dire).
  String? _blockedMessage;

  /// L'étape qui a bloqué « Suivant » (nul = aucune).
  int? _blockedStep;
  late final TextEditingController _code;
  late final TextEditingController _name;
  String? _careLevel;
  late final TextEditingController _email;
  late final TextEditingController _phone;
  late final TextEditingController _address;
  late final TextEditingController _region;
  late final TextEditingController _district;
  late final TextEditingController _locality;
  late final TextEditingController _latitude;
  late final TextEditingController _longitude;
  late String _type;
  String? _missionId;
  late Set<String> _projectIds;
  bool _isActive = true;
  bool _saving = false;
  late final String _initialDraft;
  // AM-162 — Champs V1 de l'Admin Projet.
  /// Les niveaux de soins suivis par la FOSA (un ou plusieurs).
  final Set<String> _careLevelIds = {};
  String? _categoryId;
  final Set<String> _populationIds = {};
  final Set<String> _pathologyIds = {};
  int? _orderPeriod;
  int? _leadTime;
  double? _safetyStock;
  DateTime? _inventoryDate;
  DateTime? _submissionDate;
  DateTime? _receiptDate;

  /// Dit si l'on suit les règles de la version 1.
  bool get _v1 => widget.v1Options != null;

  static const _safetyStockOptions = [0.25, 0.5, 0.75, 1.0, 1.5, 2.0];

  /// Les choix d'une liste.
  List<Map<String, dynamic>> _option(String key) =>
      ((widget.v1Options?[key] as List?) ?? const [])
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList(growable: false);

  /// Une photo du formulaire, pour savoir s'il a changé.
  String get _draft => jsonEncode([
    _code.text,
    _name.text,
    _careLevel,
    _email.text,
    _phone.text,
    _address.text,
    _region.text,
    _district.text,
    _locality.text,
    _latitude.text,
    _longitude.text,
    _type,
    _missionId,
    _projectIds.toList()..sort(),
    _isActive,
    // Les choix « V1 » comptent aussi : sinon « Annuler » fermait sans demander.
    _careLevelIds.toList()..sort(),
    _categoryId,
    _populationIds.toList()..sort(),
    _pathologyIds.toList()..sort(),
    _orderPeriod,
    _leadTime,
    _safetyStock,
    _inventoryDate?.toIso8601String(),
    _submissionDate?.toIso8601String(),
    _receiptDate?.toIso8601String(),
  ]);

  static const _types = {
    'hospital': 'Hôpital',
    'health_center': 'Centre de santé',
    'clinic': 'Clinique',
    'warehouse': 'Dépôt sanitaire',
    'community': 'Structure communautaire',
    'other': 'Autre',
  };
  static const _careLevels = {
    'primary': 'Primaire',
    'secondary': 'Secondaire',
    'tertiary': 'Tertiaire',
    'national': 'National',
  };

  @override
  void initState() {
    super.initState();
    final value = widget.facility ?? const <String, dynamic>{};
    _code = TextEditingController(text: '${value['code'] ?? ''}');
    _name = TextEditingController(text: '${value['name'] ?? ''}');
    final savedCareLevel = '${value['care_level'] ?? ''}';
    _careLevel = _careLevels.containsKey(savedCareLevel)
        ? savedCareLevel
        : null;
    _email = TextEditingController(text: '${value['email'] ?? ''}');
    _phone = TextEditingController(text: '${value['phone'] ?? ''}');
    _address = TextEditingController(text: '${value['address'] ?? ''}');
    _region = TextEditingController(text: '${value['region'] ?? ''}');
    _district = TextEditingController(text: '${value['district'] ?? ''}');
    _locality = TextEditingController(text: '${value['locality'] ?? ''}');
    _latitude = TextEditingController(text: '${value['latitude'] ?? ''}');
    _longitude = TextEditingController(text: '${value['longitude'] ?? ''}');
    _type = '${value['facility_type'] ?? 'health_center'}';
    final savedMissionId = value['mission_id']?.toString();
    _missionId =
        widget.missions.any((mission) => '${mission['id']}' == savedMissionId)
        ? savedMissionId
        : null;
    final availableProjectIds = widget.projects
        .map((project) => '${project['id']}')
        .toSet();
    _projectIds = (value['projects'] as List<dynamic>? ?? const [])
        .map((item) => '${(item as Map)['id']}')
        .where(availableProjectIds.contains)
        .toSet();
    if (widget.facility == null &&
        _projectIds.isEmpty &&
        widget.projects.length == 1) {
      _projectIds = {'${widget.projects.single['id']}'};
      _missionId ??= widget.projects.single['mission_id']?.toString();
    }
    _isActive = value['is_active'] != false;
    if (_v1) {
      final defaults = Map<String, dynamic>.from(
        (widget.v1Options!['supply_defaults'] as Map?) ?? const {},
      );
      _careLevelIds.addAll(
        ((value['care_levels'] as List?) ?? const []).map(
          (item) => '${(item as Map)['id']}',
        ),
      );
      _categoryId = value['facility_category_id']?.toString();
      _populationIds.addAll(
        ((value['target_populations'] as List?) ?? const []).map(
          (item) => '${(item as Map)['id']}',
        ),
      );
      _pathologyIds.addAll(
        ((value['pathologies'] as List?) ?? const []).map(
          (item) => '${(item as Map)['id']}',
        ),
      );
      _orderPeriod = int.tryParse(
        '${value['order_period_months'] ?? defaults['order_period_months'] ?? ''}',
      );
      _leadTime = int.tryParse(
        '${value['delivery_lead_time_months'] ?? defaults['delivery_lead_time_months'] ?? ''}',
      );
      final safety = double.tryParse(
        '${value['safety_stock_months'] ?? defaults['safety_stock_months'] ?? ''}',
      );
      _safetyStock = _safetyStockOptions.contains(safety) ? safety : null;
      _inventoryDate = DateTime.tryParse('${value['inventory_date'] ?? ''}');
      _submissionDate = DateTime.tryParse(
        '${value['order_submission_date'] ?? ''}',
      );
      _receiptDate = DateTime.tryParse('${value['order_receipt_date'] ?? ''}');
      // L'Admin Projet n'a qu'un projet : la FOSA y est rattachée d'office.
      final scoped = widget.scopedProjectId;
      if (_projectIds.isEmpty && scoped != null && scoped.isNotEmpty) {
        _projectIds = {scoped};
      }
    }
    _initialDraft = _draft;
    // Dès qu'on tape le code ou le nom, le message d'erreur se met à jour.
    _code.addListener(_onTextChanged);
    _name.addListener(_onTextChanged);
  }

  /// Un texte a changé : on revoit le message qui bloque « Suivant ».
  void _onTextChanged() {
    if (_blockedStep != null && mounted) setState(_refreshBlocked);
  }

  /// Change un choix, puis revoit le message qui bloque « Suivant ».
  void _update(VoidCallback change) => setState(() {
    change();
    _refreshBlocked();
  });

  /// Efface le message si l'étape est maintenant bien remplie, sinon le
  /// remet à jour (sans faire clignoter les cases en rouge).
  void _refreshBlocked() {
    final step = _blockedStep;
    if (step == null) return;
    if (_stepIsFilled(step)) {
      _blockedStep = null;
      _blockedMessage = null;
    } else {
      _blockedMessage = _blockedText(step);
    }
  }

  /// Les noms des projets choisis.
  String get _selectedProjectNames => widget.projects
      .where((project) => _projectIds.contains('${project['id']}'))
      .map((project) => '${project['name']}')
      .where((name) => name.trim().isNotEmpty)
      .join(', ');

  @override
  void dispose() {
    _pages.dispose();
    _code.dispose();
    _name.dispose();
    _email.dispose();
    _phone.dispose();
    _address.dispose();
    _region.dispose();
    _district.dispose();
    _locality.dispose();
    _latitude.dispose();
    _longitude.dispose();
    super.dispose();
  }

  /// Vérifie, puis enregistre.
  Future<void> _save() async {
    if (_saving) return;

    final invalidStep = _firstInvalidStep();
    if (invalidStep != null) {
      await _goTo(invalidStep, validateCurrentStep: false);
      if (!mounted) return;
      _formKeyFor(invalidStep)?.currentState?.validate();
      return;
    }
    setState(() => _saving = true);
    try {
      final synchronized = await widget.service.saveFacility(
        organizationId: widget.organizationId,
        facilityId: widget.facility?['id'] as String?,
        data: {
          'code': AccountFields.tidy(_code.text),
          'name': AccountFields.tidy(_name.text),
          if (!_v1) 'facility_type': _type,
          if (!_v1) 'care_level': _careLevel,
          if (_v1) ..._v1Payload(),
          'email': AccountFields.tidy(_email.text),
          'phone': AccountFields.tidy(_phone.text),
          'address': AccountFields.tidy(_address.text),
          'region': AccountFields.tidy(_region.text),
          'district': AccountFields.tidy(_district.text),
          'locality': AccountFields.tidy(_locality.text),
          'latitude': double.tryParse(_latitude.text.replaceAll(',', '.')),
          'longitude': double.tryParse(_longitude.text.replaceAll(',', '.')),
          if (!_v1) 'mission_id': _missionId,
          // Envoyé aussi en V1 : le serveur s'en sert pour retrouver le projet
          // (pour l'Admin Projet, il impose de toute façon son projet).
          'project_ids': _projectIds.toList(growable: false),
          'is_active': _isActive,
        },
      );
      if (mounted) {
        Navigator.pop(context, synchronized ? 'saved' : 'pending');
      }
    } on DioException catch (error) {
      if (!mounted) return;
      setState(() => _saving = false);
      final body = error.response?.data;
      final errors = body is Map ? body['errors'] : null;
      final serverMessage = errors is Map && errors.isNotEmpty
          ? (errors.values.first is List
                ? '${(errors.values.first as List).first}'
                : '${errors.values.first}')
          : (body is Map ? body['message']?.toString() : null);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: AppTheme.red,
          content: Text(
            error.response?.statusCode == 422
                ? (serverMessage ??
                      'Vérifiez les informations et l’unicité du code.')
                : 'Enregistrement impossible.',
          ),
        ),
      );
    } catch (_) {
      // Toute autre panne : on débloque le bouton et on le dit.
      if (!mounted) return;
      setState(() => _saving = false);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: AppTheme.red,
          content: const Text('Enregistrement impossible. Réessayez.'),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    const labels = ['Informations', 'Classification', 'Localisation', 'Résumé'];
    return AppFormSheetGuard(
      isDirty: () => _draft != _initialDraft,
      isBusy: _saving,
      child: SizedBox(
        height: MediaQuery.sizeOf(context).height * .72,
        child: Column(
          children: [
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: Row(
                children: List.generate(
                  labels.length,
                  (index) => Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: AppStepChip(
                      index: index,
                      label: labels[index],
                      current: _step,
                      onTap: () => _goTo(index),
                    ),
                  ),
                ),
              ),
            ),
            const SizedBox(height: 8),
            Expanded(
              child: PageView(
                controller: _pages,
                onPageChanged: (index) async {
                  if (index > _step && !_validStep(_step)) {
                    _explainBlocked(_step);
                    await _pages.animateToPage(
                      _step,
                      duration: const Duration(milliseconds: 220),
                      curve: Curves.easeOut,
                    );
                    return;
                  }
                  setState(() {
                    _step = index;
                    _blockedMessage = null;
                    _blockedStep = null;
                  });
                },
                children: [
                  _stepBody(
                    Form(
                      key: _informationKey,
                      child: Column(
                        children: [
                          _ResponsiveRow(
                            children: [
                              Expanded(
                                child: TextFormField(
                                  controller: _code,
                                  decoration: const InputDecoration(
                                    labelText: 'Code établissement *',
                                    prefixIcon: Icon(Icons.tag_rounded),
                                  ),
                                  validator: FormFields.code,
                                ),
                              ),
                              const SizedBox(width: 12),
                              Expanded(
                                child: TextFormField(
                                  controller: _name,
                                  decoration: const InputDecoration(
                                    labelText: 'Nom officiel *',
                                    prefixIcon: Icon(Icons.business_outlined),
                                  ),
                                  validator: (value) =>
                                      AccountFields.name(value, max: 180),
                                ),
                              ),
                            ],
                          ),
                          if (widget.projects.isNotEmpty) ...[
                            const SizedBox(height: 16),
                            _InheritedValue(
                              label: 'Projet hérité',
                              value: _selectedProjectNames,
                            ),
                          ],
                          if (widget.missions.isNotEmpty) ...[
                            const SizedBox(height: 12),
                            AppSelectField<String?>(
                              initialValue: _missionId,
                              decoration: const InputDecoration(
                                labelText: 'Coordination / Mission',
                              ),
                              items: [
                                const DropdownMenuItem<String?>(
                                  value: null,
                                  child: Text('Mission héritée du projet'),
                                ),
                                for (final mission in widget.missions)
                                  DropdownMenuItem<String?>(
                                    value: '${mission['id']}',
                                    child: Text('${mission['name']}'),
                                  ),
                              ],
                              onChanged: (value) => _missionId = value,
                            ),
                          ],
                          SwitchListTile.adaptive(
                            contentPadding: EdgeInsets.zero,
                            title: const Text('Formation sanitaire active'),
                            value: _isActive,
                            onChanged: _saving
                                ? null
                                : (value) => setState(() => _isActive = value),
                          ),
                        ],
                      ),
                    ),
                  ),
                  _stepBody(
                    _v1
                        ? _v1Classification()
                        : Form(
                            key: _classificationKey,
                            child: Column(
                              children: [
                                AppSelectField<String>(
                                  initialValue: _careLevel,
                                  decoration: const InputDecoration(
                                    labelText: 'Niveau de soins *',
                                    prefixIcon: Icon(
                                      Icons.health_and_safety_outlined,
                                    ),
                                  ),
                                  items: _careLevels.entries
                                      .map(
                                        (entry) => DropdownMenuItem(
                                          value: entry.key,
                                          child: Text(entry.value),
                                        ),
                                      )
                                      .toList(),
                                  onChanged: (value) =>
                                      _update(() => _careLevel = value),
                                  validator: (value) => value == null
                                      ? tr('Sélection obligatoire')
                                      : null,
                                ),
                                const SizedBox(height: 14),
                                AppSelectField<String>(
                                  initialValue: _type,
                                  decoration: const InputDecoration(
                                    labelText:
                                        'Catégorie de formation sanitaire *',
                                    prefixIcon: Icon(
                                      Icons.local_hospital_outlined,
                                    ),
                                  ),
                                  items: _types.entries
                                      .map(
                                        (entry) => DropdownMenuItem(
                                          value: entry.key,
                                          child: Text(entry.value),
                                        ),
                                      )
                                      .toList(),
                                  onChanged: (value) =>
                                      _update(() => _type = value ?? _type),
                                ),
                              ],
                            ),
                          ),
                  ),
                  _stepBody(
                    Form(
                      key: _locationKey,
                      child: Column(
                        children: [
                          _ResponsiveRow(
                            children: [
                              Expanded(
                                child: TextFormField(
                                  controller: _region,
                                  decoration: const InputDecoration(
                                    labelText: 'Région',
                                  ),
                                ),
                              ),
                              const SizedBox(width: 12),
                              Expanded(
                                child: TextFormField(
                                  controller: _district,
                                  decoration: const InputDecoration(
                                    labelText: 'District sanitaire',
                                  ),
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 14),
                          TextFormField(
                            controller: _locality,
                            decoration: const InputDecoration(
                              labelText: 'Localité',
                              prefixIcon: Icon(Icons.place_outlined),
                            ),
                          ),
                          const SizedBox(height: 14),
                          TextFormField(
                            controller: _address,
                            minLines: 2,
                            maxLines: 3,
                            decoration: const InputDecoration(
                              labelText: 'Adresse',
                              prefixIcon: Icon(Icons.location_on_outlined),
                            ),
                          ),
                          const SizedBox(height: 14),
                          _ResponsiveRow(
                            children: [
                              Expanded(
                                child: TextFormField(
                                  controller: _latitude,
                                  keyboardType:
                                      const TextInputType.numberWithOptions(
                                        decimal: true,
                                        signed: true,
                                      ),
                                  decoration: const InputDecoration(
                                    labelText: 'Latitude (facultatif)',
                                  ),
                                  validator: (value) =>
                                      FormFields.coordinate(value, 90),
                                ),
                              ),
                              const SizedBox(width: 12),
                              Expanded(
                                child: TextFormField(
                                  controller: _longitude,
                                  keyboardType:
                                      const TextInputType.numberWithOptions(
                                        decimal: true,
                                        signed: true,
                                      ),
                                  decoration: const InputDecoration(
                                    labelText: 'Longitude (facultatif)',
                                  ),
                                  validator: (value) =>
                                      FormFields.coordinate(value, 180),
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 14),
                          TextFormField(
                            controller: _email,
                            keyboardType: TextInputType.emailAddress,
                            decoration: const InputDecoration(
                              labelText: 'Adresse e-mail',
                              prefixIcon: Icon(Icons.email_outlined),
                            ),
                            validator: (value) =>
                                FormFields.email(value, initial: _oldEmail),
                          ),
                          const SizedBox(height: 14),
                          TextFormField(
                            controller: _phone,
                            keyboardType: TextInputType.phone,
                            decoration: const InputDecoration(
                              labelText: 'Téléphone',
                              helperText: AccountFields.phoneHelper,
                              prefixIcon: Icon(Icons.phone_outlined),
                            ),
                            validator: (value) =>
                                AccountFields.phone(value, initial: _oldPhone),
                          ),
                        ],
                      ),
                    ),
                  ),
                  _stepBody(
                    Column(
                      children: [
                        _SummaryLine('Nom', _name.text),
                        _SummaryLine('Code', _code.text),
                        // En V1, on montre les vrais choix faits à l'étape 2.
                        if (_v1) ...[
                          _SummaryLine(
                            'Niveaux de soins',
                            _names('care_levels', _careLevelIds),
                          ),
                          _SummaryLine(
                            'Catégorie',
                            _names('facility_categories', {?_categoryId}),
                          ),
                          _SummaryLine(
                            'Populations cibles',
                            _names('target_populations', _populationIds),
                          ),
                          _SummaryLine(
                            'Pathologies',
                            _names('pathologies', _pathologyIds),
                          ),
                        ] else ...[
                          _SummaryLine(
                            'Niveau de soins',
                            _careLevels[_careLevel] ?? '—',
                          ),
                          _SummaryLine('Catégorie', _types[_type] ?? '—'),
                        ],
                        _SummaryLine('Région', _region.text),
                        _SummaryLine('District', _district.text),
                        _SummaryLine('Localité', _locality.text),
                        _SummaryLine('Adresse', _address.text),
                        _SummaryLine(
                          'GPS',
                          [
                            _latitude.text,
                            _longitude.text,
                          ].where((v) => v.isNotEmpty).join(', '),
                        ),
                        _SummaryLine('Projet', _selectedProjectNames),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            // Pourquoi « Suivant » ne passe pas : écrit dans la fenêtre,
            // juste au-dessus des boutons (sinon le message restait caché derrière).
            if (_blockedMessage != null)
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 8, 20, 0),
                child: Text(
                  _blockedMessage!,
                  key: const ValueKey('facility-blocked-message'),
                  style: TextStyle(
                    color: AppTheme.red,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 10, 20, 18),
              child: Row(
                children: [
                  Expanded(
                    child: AppButton.cancel(
                      label: _step == 0 ? 'Annuler' : 'Précédent',
                      // La croix pour Annuler, une flèche retour pour Précédent.
                      icon: _step == 0
                          ? Icons.cancel_outlined
                          : Icons.arrow_back_rounded,
                      onPressed: _saving
                          ? null
                          : () => _step == 0
                                ? Navigator.pop(context)
                                : _goTo(_step - 1),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: _step == 3
                        ? AppButton.save(
                            label: widget.facility == null
                                ? 'Créer'
                                : 'Enregistrer',
                            loading: _saving,
                            onPressed: _save,
                          )
                        : AppButton.primary(
                            label: 'Suivant',
                            icon: Icons.arrow_forward_rounded,
                            onPressed: () => _goTo(_step + 1),
                          ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// Le contenu de l'étape.
  Widget _stepBody(Widget child) => SingleChildScrollView(
    padding: const EdgeInsets.fromLTRB(20, 12, 20, 20),
    child: child,
  );

  /// Dit si l'étape est bien remplie.
  bool _validStep(int step) => switch (step) {
    0 => _informationKey.currentState?.validate() ?? _informationIsValid,
    1 when _v1 => _v1ClassificationIsValid,
    1 => _classificationKey.currentState?.validate() ?? _classificationIsValid,
    2 => _locationKey.currentState?.validate() ?? _locationIsValid,
    _ => true,
  };

  /// Dit si l'étape est bien remplie, sans allumer les cases en rouge.
  bool _stepIsFilled(int step) => switch (step) {
    0 => _informationIsValid,
    1 when _v1 => _v1ClassificationIsValid,
    1 => _classificationIsValid,
    2 => _locationIsValid,
    _ => true,
  };

  /// Les noms des choix cochés dans une liste, séparés par des virgules.
  String _names(String key, Set<String> ids) => _option(key)
      .where((item) => ids.contains('${item['id']}'))
      .map((item) => '${item['name']}')
      .join(', ');

  /// Dit si les informations sont bien remplies.
  bool get _informationIsValid =>
      FormFields.code(_code.text) == null &&
      AccountFields.name(_name.text, max: 180) == null;

  /// L'ancien numéro et l'ancienne adresse : inchangés, ils ne bloquent rien.
  String? get _oldPhone => widget.facility?['phone']?.toString();
  String? get _oldEmail => widget.facility?['email']?.toString();

  /// Dit si l'adresse, le téléphone et la position sont corrects.
  bool get _locationIsValid =>
      FormFields.coordinate(_latitude.text, 90) == null &&
      FormFields.coordinate(_longitude.text, 180) == null &&
      FormFields.email(_email.text, initial: _oldEmail) == null &&
      AccountFields.phone(_phone.text, initial: _oldPhone) == null;

  /// Dit si le classement est bien rempli.
  bool get _classificationIsValid =>
      _careLevel != null && _types.containsKey(_type);

  /// Dit si le classement est bien rempli.
  bool get _v1ClassificationIsValid =>
      _careLevelIds.isNotEmpty &&
      _categoryId != null &&
      _populationIds.isNotEmpty &&
      _pathologyIds.isNotEmpty;

  /// Prépare le classement pour le serveur.
  Map<String, dynamic> _v1Payload() {
    String? day(DateTime? value) => value?.toIso8601String().substring(0, 10);
    return {
      'care_level_ids': _careLevelIds.toList(growable: false),
      'facility_category_id': _categoryId,
      'target_population_ids': _populationIds.toList(growable: false),
      'pathology_ids': _pathologyIds.toList(growable: false),
      'order_period_months': _orderPeriod,
      'delivery_lead_time_months': _leadTime,
      'safety_stock_months': _safetyStock,
      'inventory_date': day(_inventoryDate),
      'order_submission_date': day(_submissionDate),
      'order_receipt_date': day(_receiptDate),
    };
  }

  /// Ce que la Coordination permet pour les niveaux et populations cochés.
  FacilityChoices get _choices => FacilityChoices.from(
    _option('levels'),
    levels: _careLevelIds,
    selectedPopulations: _populationIds,
  );

  /// Seulement les choix permis par le projet.
  List<Map<String, dynamic>> _allowed(String key, Set<String> ids) =>
      _option(key).where((item) => ids.contains('${item['id']}')).toList();

  /// Un choix devenu impossible est décoché, sinon il resterait caché.
  void _dropImpossibleChoices() {
    _populationIds.retainAll(_choices.populations);
    _pathologyIds.retainAll(_choices.pathologies);
  }

  /// L'étape des niveaux, populations et pathologies.
  Widget _v1Classification() {
    final allowed = _choices;
    String months(num value) =>
        '${value.toString().replaceAll('.0', '').replaceAll('.', ',')} mois';
    Widget chips(
      String title,
      List<Map<String, dynamic>> items,
      Set<String> selected, {
      required String empty,
    }) => Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(title, style: const TextStyle(fontWeight: FontWeight.w600)),
        const SizedBox(height: 6),
        if (items.isEmpty)
          Text(empty)
        else
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final item in items)
                FilterChip(
                  label: Text('${item['name']}'),
                  selected: selected.contains('${item['id']}'),
                  onSelected: _saving
                      ? null
                      : (value) => _update(() {
                          value
                              ? selected.add('${item['id']}')
                              : selected.remove('${item['id']}');
                          _dropImpossibleChoices();
                        }),
                ),
            ],
          ),
      ],
    );
    Widget date(
      String label,
      DateTime? value,
      ValueChanged<DateTime?> set,
    ) => ListTile(
      contentPadding: EdgeInsets.zero,
      title: Text(label),
      subtitle: Text(
        value == null
            ? 'Non renseignée'
            : '${value.day.toString().padLeft(2, '0')}/${value.month.toString().padLeft(2, '0')}/${value.year}',
      ),
      trailing: const Icon(Icons.event_outlined),
      onTap: _saving
          ? null
          : () async {
              final picked = await showDatePicker(
                context: context,
                initialDate: value ?? DateTime.now(),
                firstDate: DateTime(2020),
                lastDate: DateTime(2100),
              );
              if (picked != null) setState(() => set(picked));
            },
    );
    // Rien à cocher alors qu'on a déjà choisi ce qu'il faut au-dessus : la
    // Coordination n'a pas fini. Les pathologies dépendent des populations : on ne
    // juge leur absence qu'une fois une population cochée (sinon l'encadré rouge
    // s'affichait à tort entre deux cases, vu au téléphone le 22/12/2026).
    final notConfigured =
        _option('care_levels').isEmpty ||
        (_careLevelIds.isNotEmpty && allowed.populations.isEmpty) ||
        (_populationIds.isNotEmpty && allowed.pathologies.isEmpty);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // En haut, bien visible : ce qu'il reste à choisir.
        if (notConfigured)
          _StepNotice(
            color: AppTheme.red,
            text:
                'La Coordination n’a pas fini la configuration médicale de ce projet (niveaux, populations ou pathologies). Demandez-lui de la compléter.',
          )
        else if (!_v1ClassificationIsValid)
          _StepNotice(
            color: AppTheme.orange,
            text: 'À choisir : ${_v1Missing.join(', ')}.',
          ),
        chips(
          'Niveaux de soins *',
          _option('care_levels'),
          _careLevelIds,
          empty: 'Non configuré par la Coordination pour ce projet.',
        ),
        const SizedBox(height: 16),
        AppSelectField<String>(
          initialValue: _categoryId,
          isExpanded: true,
          decoration: const InputDecoration(labelText: 'Catégorie de FOSA *'),
          items: [
            for (final category in _option('facility_categories'))
              DropdownMenuItem(
                value: '${category['id']}',
                child: Text('${category['name']}'),
              ),
          ],
          onChanged: (value) => _update(() => _categoryId = value),
        ),
        const SizedBox(height: 16),
        chips(
          'Population cible *',
          _allowed('target_populations', allowed.populations),
          _populationIds,
          empty: 'Cochez d’abord un niveau de soins.',
        ),
        const SizedBox(height: 16),
        chips(
          'Pathologies / activités *',
          _allowed('pathologies', allowed.pathologies),
          _pathologyIds,
          empty: 'Aucune pathologie pour ces choix.',
        ),
        const SizedBox(height: 20),
        const Text(
          'Paramètres d’approvisionnement (préremplis depuis le projet)',
          style: TextStyle(fontWeight: FontWeight.w600),
        ),
        const SizedBox(height: 8),
        AppSelectField<int>(
          initialValue: _orderPeriod,
          decoration: const InputDecoration(
            labelText: 'Périodicité de commande',
          ),
          items: [
            for (var month = 1; month <= 12; month++)
              DropdownMenuItem(value: month, child: Text(months(month))),
          ],
          onChanged: (value) => setState(() => _orderPeriod = value),
        ),
        const SizedBox(height: 12),
        AppSelectField<int>(
          initialValue: _leadTime,
          decoration: const InputDecoration(
            labelText: 'Délai de livraison (DL)',
          ),
          items: [
            for (var month = 1; month <= 12; month++)
              DropdownMenuItem(value: month, child: Text(months(month))),
          ],
          onChanged: (value) => setState(() => _leadTime = value),
        ),
        const SizedBox(height: 12),
        AppSelectField<double>(
          initialValue: _safetyStock,
          decoration: const InputDecoration(labelText: 'Stock de sécurité'),
          items: [
            for (final value in _safetyStockOptions)
              DropdownMenuItem(value: value, child: Text(months(value))),
          ],
          onChanged: (value) => setState(() => _safetyStock = value),
        ),
        date(
          'Date d’inventaire',
          _inventoryDate,
          (value) => _inventoryDate = value,
        ),
        date(
          'Date de soumission de commande',
          _submissionDate,
          (value) => _submissionDate = value,
        ),
        date(
          'Date de réception de commande',
          _receiptDate,
          (value) => _receiptDate = value,
        ),
      ],
    );
  }

  /// La première étape mal remplie.
  int? _firstInvalidStep() {
    if (_v1) {
      if (!_informationIsValid) return 0;
      if (!_v1ClassificationIsValid) return 1;
      return _locationIsValid ? null : 2;
    }
    return facilityFormFirstInvalidStep(
          code: _code.text,
          name: _name.text,
          careLevel: _careLevel,
          facilityType: _type,
        ) ??
        (_locationIsValid ? null : 2);
  }

  /// Le formulaire de cette étape.
  GlobalKey<FormState>? _formKeyFor(int step) => switch (step) {
    0 => _informationKey,
    1 => _classificationKey,
    2 => _locationKey,
    _ => null,
  };

  /// Change d'étape.
  Future<void> _goTo(int target, {bool validateCurrentStep = true}) async {
    if (_saving) return;
    if (validateCurrentStep && target > _step && !_validStep(_step)) {
      _explainBlocked(_step);
      return;
    }
    if (validateCurrentStep && target > _step) {
      final invalid = _firstInvalidStep();
      if (invalid != null && invalid < target) target = invalid;
    }
    await _pages.animateToPage(
      target,
      duration: const Duration(milliseconds: 240),
      curve: Curves.easeOut,
    );
  }

  /// Ce qui manque dans le classement (V1), en mots simples.
  List<String> get _v1Missing => [
    if (_careLevelIds.isEmpty) 'un niveau de soins',
    if (_categoryId == null) 'une catégorie',
    if (_populationIds.isEmpty) 'une population cible',
    if (_pathologyIds.isEmpty) 'une pathologie',
  ];

  /// Explique pourquoi « Suivant » ne passe pas (défaut signalé le 22/12/2026 :
  /// le bouton semblait ne rien faire).
  void _explainBlocked(int step) {
    setState(() {
      _blockedStep = step;
      _blockedMessage = _blockedText(step);
    });
  }

  /// La phrase qui dit ce qui manque à cette étape.
  String _blockedText(int step) => switch (step) {
    0 when _code.text.trim().isEmpty || _name.text.trim().isEmpty =>
      'Remplissez le code et le nom de la FOSA.',
    1 when _v1 => 'Il manque : ${_v1Missing.join(', ')}.',
    1 => 'Choisissez le niveau de soins et la catégorie.',
    _ => 'Vérifiez les champs en rouge.',
  };
}

/// Une valeur qui vient du projet : on la voit, on ne la change pas.
class _InheritedValue extends StatelessWidget {
  const _InheritedValue({required this.label, required this.value});
  final String label, value;
  @override
  Widget build(BuildContext context) => InputDecorator(
    decoration: InputDecoration(
      labelText: label,
      prefixIcon: const Icon(Icons.lock_outline_rounded),
    ),
    child: Text(value.isEmpty ? 'Déterminé automatiquement' : value),
  );
}

/// Une ligne du résumé.
class _SummaryLine extends StatelessWidget {
  const _SummaryLine(this.label, this.value);
  final String label, value;
  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 7),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SizedBox(
          width: 125,
          child: Text(label, style: TextStyle(color: AppTheme.muted)),
        ),
        Expanded(
          child: Text(
            value.trim().isEmpty ? '—' : value,
            style: const TextStyle(fontWeight: FontWeight.w700),
          ),
        ),
      ],
    ),
  );
}

/// La fiche d'une FOSA.
class FacilityDetailsPage extends StatefulWidget {
  const FacilityDetailsPage({
    required this.organizationId,
    required this.facility,
    required this.service,
    this.canManage = true,
    super.key,
  });

  /// Faux : on lit la fiche sans pouvoir la changer.
  final bool canManage;
  final String organizationId;
  final Map<String, dynamic> facility;
  final StructureService service;

  @override
  State<FacilityDetailsPage> createState() => _FacilityDetailsPageState();
}

/// Ce que « FacilityDetailsPage » retient pendant qu'on s'en sert.
class _FacilityDetailsPageState extends State<FacilityDetailsPage>
    with RefreshAfterSync {
  late Map<String, dynamic> _facility;

  @override
  void initState() {
    super.initState();
    _facility = widget.facility;
    refreshAfterSync(widget.service.pendingCount(), _refresh);
  }

  /// Recharge la fiche.
  Future<void> _refresh() async {
    final data = await widget.service.list(widget.organizationId);
    final values =
        ((data['facilities'] as Map<String, dynamic>?)?['data']
                    as List<dynamic>? ??
                [])
            .cast<Map<String, dynamic>>();
    // Une FOSA créée sans Internet change de numéro après l'envoi : son code reste.
    final sent = '${_facility['id']}'.startsWith('local-');
    final current = values.where(
      (item) =>
          item['id'] == _facility['id'] ||
          (sent && item['code'] == _facility['code']),
    );
    if (mounted && current.isNotEmpty) {
      setState(() => _facility = current.first);
    }
  }

  /// Ouvre un service, une pharmacie ou un site.
  Future<void> _openChild(String kind, [Map<String, dynamic>? existing]) async {
    final saved = await showAppFormSheet<String>(
      context: context,
      title: existing == null
          ? 'Ajouter ${_kindLabel(kind).toLowerCase()}'
          : 'Modifier ${_kindLabel(kind).toLowerCase()}',
      description: 'Cette structure sera rattachée à ${_facility['name']}.',
      builder: (_) => _ChildForm(
        organizationId: widget.organizationId,
        facilityId: _facility['id'] as String,
        kind: kind,
        existing: existing,
        service: widget.service,
      ),
    );
    if (saved != null) {
      await _refresh();
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: saved == 'pending'
              ? AppColors.infoText
              : AppColors.successText,
          content: Text(
            saved == 'pending'
                ? '${_kindLabel(kind)} enregistré hors connexion. Synchronisation en attente.'
                : '${_kindLabel(kind)} enregistré avec succès.',
          ),
        ),
      );
    }
  }

  /// Range aux archives un service, une pharmacie ou un site.
  Future<void> _archiveChild(String kind, Map<String, dynamic> child) async {
    final confirmed =
        await showAppDialogAsFormSheet<bool>(
          context: context,
          builder: (context) => AlertDialog(
            title: Text('Archiver ${child['name']} ?'),
            content: const Text(
              'Les données seront conservées et pourront être restaurées.',
            ),
            actions: [
              AppButton.cancel(
                compact: true,
                onPressed: () => Navigator.pop(context, false),
              ),
              AppButton.archive(
                compact: true,
                onPressed: () => Navigator.pop(context, true),
              ),
            ],
          ),
        ) ??
        false;
    if (!confirmed || !mounted) return;
    await _run(
      () => widget.service.archiveChild(
        organizationId: widget.organizationId,
        facilityId: _facility['id'] as String,
        kind: kind,
        childId: child['id'] as String,
      ),
      'Archivage effectué : ${child['name']}.',
    );
  }

  /// Ressort des archives un service, une pharmacie ou un site.
  Future<void> _restoreChild(String kind, Map<String, dynamic> child) => _run(
    () => widget.service.restoreChild(
      organizationId: widget.organizationId,
      facilityId: _facility['id'] as String,
      kind: kind,
      childId: child['id'] as String,
    ),
    'Restauration effectuée : ${child['name']}.',
  );

  /// Fait l'action, montre le résultat, puis recharge la fiche
  /// (même façon de faire que pour les FOSA).
  Future<void> _run(Future<bool> Function() action, String message) async {
    try {
      final synchronized = await action();
      if (!mounted) return;
      _message(
        synchronized ? message : '$message Synchronisation en attente.',
        color: synchronized ? AppColors.successText : AppColors.infoText,
      );
      await _refresh();
    } on DioException catch (error) {
      if (!mounted) return;
      _message(
        error.response?.statusCode == 403
            ? 'Action non autorisée pour votre rôle.'
            : 'L’action n’a pas pu être effectuée.',
        color: AppTheme.red,
      );
    } catch (_) {
      // Toute autre panne : on le dit au lieu de ne rien montrer.
      if (!mounted) return;
      _message('L’action n’a pas pu être effectuée.', color: AppTheme.red);
    }
  }

  /// Montre un message en bas de l'écran.
  void _message(String text, {required Color color}) {
    if (!mounted) return;
    ScaffoldMessenger.of(
      context,
    ).showSnackBar(SnackBar(backgroundColor: color, content: Text(text)));
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text('${_facility['name']}')),
      body: RefreshIndicator(
        onRefresh: _refresh,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 18, 16, 30),
          children: [
            _FacilityHeader(facility: _facility),
            const SizedBox(height: 18),
            _ChildSection(
              title: 'Départements',
              icon: Icons.account_tree_outlined,
              color: AppTheme.blue,
              values: _list('departments'),
              archivedValues: _list('archived_departments'),
              canManage: widget.canManage,
              onAdd: () => _openChild('department'),
              onEdit: (value) => _openChild('department', value),
              onArchive: (value) => _archiveChild('department', value),
              onRestore: (value) => _restoreChild('department', value),
            ),
            const SizedBox(height: 14),
            _ChildSection(
              title: 'Pharmacies',
              icon: Icons.local_pharmacy_outlined,
              color: AppTheme.green,
              values: _list('pharmacies'),
              archivedValues: _list('archived_pharmacies'),
              canManage: widget.canManage,
              onAdd: () => _openChild('pharmacy'),
              onEdit: (value) => _openChild('pharmacy', value),
              onArchive: (value) => _archiveChild('pharmacy', value),
              onRestore: (value) => _restoreChild('pharmacy', value),
            ),
            const SizedBox(height: 14),
            _ChildSection(
              title: 'Sites de stockage et dispensation',
              icon: Icons.inventory_2_outlined,
              color: AppTheme.purple,
              values: _list('sites'),
              archivedValues: _list('archived_sites'),
              canManage: widget.canManage,
              onAdd: () => _openChild('site'),
              onEdit: (value) => _openChild('site', value),
              onArchive: (value) => _archiveChild('site', value),
              onRestore: (value) => _restoreChild('site', value),
            ),
          ],
        ),
      ),
    );
  }

  /// Les services, pharmacies ou sites de la fiche.
  List<Map<String, dynamic>> _list(String key) =>
      (_facility[key] as List<dynamic>? ?? []).cast<Map<String, dynamic>>();
}

/// Le formulaire d'un service, d'une pharmacie ou d'un site.
class _ChildForm extends StatefulWidget {
  const _ChildForm({
    required this.organizationId,
    required this.facilityId,
    required this.kind,
    required this.service,
    this.existing,
  });

  final String organizationId;
  final String facilityId;
  final String kind;
  final StructureService service;
  final Map<String, dynamic>? existing;

  @override
  State<_ChildForm> createState() => _ChildFormState();
}

/// Ce que « _ChildForm » retient pendant qu'on s'en sert.
class _ChildFormState extends State<_ChildForm> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _code;
  late final TextEditingController _name;
  late final TextEditingController _location;
  late String _type;
  bool _saving = false;
  late final String _initialDraft;

  /// Une photo du formulaire, pour savoir s'il a changé.
  String get _draft =>
      jsonEncode([_code.text, _name.text, _location.text, _type]);

  /// Les types possibles.
  Map<String, String> get _types => switch (widget.kind) {
    'department' => {
      'clinical': 'Clinique',
      'pharmacy': 'Pharmacie',
      'laboratory': 'Laboratoire',
      'logistics': 'Logistique',
      'administration': 'Administration',
      'other': 'Autre',
    },
    'pharmacy' => {
      'central': 'Centrale',
      'hospital': 'Hospitalière',
      'dispensary': 'Dispensaire',
      'community': 'Communautaire',
      'other': 'Autre',
    },
    _ => {
      'stock': 'Stockage',
      'dispensing': 'Dispensation',
      'stock_and_dispensing': 'Stockage et dispensation',
      'quarantine': 'Quarantaine',
      'other': 'Autre',
    },
  };

  /// La case du type.
  String get _typeField => switch (widget.kind) {
    'department' => 'department_type',
    'pharmacy' => 'pharmacy_type',
    _ => 'site_type',
  };

  @override
  void initState() {
    super.initState();
    final value = widget.existing ?? const <String, dynamic>{};
    _code = TextEditingController(text: '${value['code'] ?? ''}');
    _name = TextEditingController(text: '${value['name'] ?? ''}');
    _location = TextEditingController(text: '${value['location'] ?? ''}');
    _type = '${value[_typeField] ?? _types.keys.first}';
    _initialDraft = _draft;
  }

  @override
  void dispose() {
    _code.dispose();
    _name.dispose();
    _location.dispose();
    super.dispose();
  }

  /// Vérifie, puis enregistre.
  Future<void> _save() async {
    if (_saving || !(_formKey.currentState?.validate() ?? false)) return;
    setState(() => _saving = true);
    try {
      final synchronized = await widget.service.saveChild(
        organizationId: widget.organizationId,
        facilityId: widget.facilityId,
        kind: widget.kind,
        childId: widget.existing?['id'] as String?,
        current: widget.existing,
        data: {
          'code': AccountFields.tidy(_code.text),
          'name': AccountFields.tidy(_name.text),
          _typeField: _type,
          if (widget.kind == 'site') 'location': _location.text.trim(),
          'is_active': true,
        },
      );
      if (mounted) Navigator.pop(context, synchronized ? 'saved' : 'pending');
    } on DioException catch (_) {
      if (!mounted) return;
      setState(() => _saving = false);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: AppTheme.red,
          content: Text('Enregistrement impossible. Vérifiez le code.'),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return AppFormSheetGuard(
      isDirty: () => _draft != _initialDraft,
      isBusy: _saving,
      child: Form(
        key: _formKey,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Flexible(
              child: SingleChildScrollView(
                padding: const EdgeInsets.all(24),
                child: Column(
                  children: [
                    TextFormField(
                      controller: _code,
                      decoration: const InputDecoration(
                        labelText: 'Code *',
                        prefixIcon: Icon(Icons.tag_outlined),
                      ),
                      validator: FormFields.code,
                    ),
                    const SizedBox(height: 16),
                    TextFormField(
                      controller: _name,
                      decoration: const InputDecoration(
                        labelText: 'Nom *',
                        prefixIcon: Icon(Icons.badge_outlined),
                      ),
                      validator: (value) => AccountFields.name(value, max: 160),
                    ),
                    const SizedBox(height: 16),
                    AppSelectField<String>(
                      initialValue: _type,
                      isExpanded: true,
                      decoration: const InputDecoration(
                        labelText: 'Type *',
                        prefixIcon: Icon(Icons.category_outlined),
                      ),
                      items: _types.entries
                          .map(
                            (entry) => DropdownMenuItem(
                              value: entry.key,
                              child: Text(entry.value),
                            ),
                          )
                          .toList(),
                      onChanged: (value) => _type = value ?? _type,
                    ),
                    if (widget.kind == 'site') ...[
                      const SizedBox(height: 16),
                      TextFormField(
                        controller: _location,
                        decoration: const InputDecoration(
                          labelText: 'Localisation',
                          prefixIcon: Icon(Icons.location_on_outlined),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            ),
            const Divider(height: 1),
            Padding(
              padding: const EdgeInsets.all(16),
              child: Row(
                children: [
                  Expanded(
                    child: AppButton.cancel(
                      onPressed: _saving ? null : () => Navigator.pop(context),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: AppButton.save(loading: _saving, onPressed: _save),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// La liste des FOSA.
class _FacilityList extends StatelessWidget {
  const _FacilityList({
    required this.facilities,
    required this.search,
    required this.emptyMessage,
    required this.onRefresh,
    this.archived = false,
    this.showProjects = true,
    this.onTap,
    this.onEdit,
    this.onArchive,
    this.onRestore,
  });

  final List<Map<String, dynamic>> facilities;

  /// Ce qu'on cherche : une autre recherche repart à la première page.
  final String search;
  final String emptyMessage;

  /// Recharge la liste quand on la tire vers le bas.
  final Future<void> Function() onRefresh;
  final bool archived;

  /// Faux quand la page ne montre qu'un projet : son nom est déjà en haut.
  final bool showProjects;
  final ValueChanged<Map<String, dynamic>>? onTap;
  final ValueChanged<Map<String, dynamic>>? onEdit;
  final ValueChanged<Map<String, dynamic>>? onArchive;
  final ValueChanged<Map<String, dynamic>>? onRestore;

  @override
  Widget build(BuildContext context) {
    if (facilities.isEmpty) {
      return _EmptyState(
        icon: archived
            ? Icons.inventory_2_outlined
            : Icons.local_hospital_outlined,
        title: NeverLoaded.has('structures')
            ? tr(NeverLoaded.title)
            : archived
            ? 'Aucune archive'
            : 'Aucune formation sanitaire',
        message: NeverLoaded.text('structures', emptyMessage),
      );
    }
    return RefreshIndicator(
      onRefresh: onRefresh,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 100),
        children: [
          AppPagedList(
            name: 'facilities-$archived-$search',
            items: facilities,
            builder: (facility) => Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: _FacilityCard(
                showProjects: showProjects,
                facility: facility,
                archived: archived,
                onTap: onTap == null ? null : () => onTap!(facility),
                onEdit: onEdit == null ? null : () => onEdit!(facility),
                onArchive: onArchive == null
                    ? null
                    : () => onArchive!(facility),
                onRestore: onRestore == null
                    ? null
                    : () => onRestore!(facility),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// La carte d'une FOSA.
class _FacilityCard extends StatelessWidget {
  const _FacilityCard({
    required this.facility,
    required this.archived,
    this.showProjects = true,
    this.onTap,
    this.onEdit,
    this.onArchive,
    this.onRestore,
  });

  final Map<String, dynamic> facility;
  final bool archived;
  final bool showProjects;
  final VoidCallback? onTap;
  final VoidCallback? onEdit;
  final VoidCallback? onArchive;
  final VoidCallback? onRestore;

  @override
  Widget build(BuildContext context) {
    final projects = facility['projects'] as List<dynamic>? ?? [];
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            children: [
              Row(
                children: [
                  Container(
                    width: 50,
                    height: 50,
                    decoration: BoxDecoration(
                      color: AppTheme.blue.withValues(alpha: .10),
                      borderRadius: BorderRadius.circular(14),
                    ),
                    child: Icon(
                      Icons.local_hospital_outlined,
                      color: AppTheme.blue,
                    ),
                  ),
                  const SizedBox(width: 13),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          '${facility['name']}',
                          style: TextStyle(
                            color: AppTheme.ink,
                            fontWeight: FontWeight.w800,
                            fontSize: 15,
                          ),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          _codeAndType(facility),
                          style: TextStyle(color: AppTheme.muted, fontSize: 12),
                        ),
                      ],
                    ),
                  ),
                  if (onTap != null)
                    Icon(Icons.chevron_right_rounded, color: AppTheme.gray),
                ],
              ),
              const SizedBox(height: 12),
              Align(
                alignment: Alignment.centerLeft,
                child: FacilityCounts(facility: facility),
              ),
              if (showProjects && projects.isNotEmpty) ...[
                const SizedBox(height: 10),
                Align(
                  alignment: Alignment.centerLeft,
                  child: Text(
                    'Projet : ${projects.map((item) => item['name']).join(', ')}',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(color: AppTheme.muted, fontSize: 12),
                  ),
                ),
              ],
              // Aucun bouton permis : ni trait, ni bouton gris.
              if (onEdit != null || onRestore != null) ...[
                const Divider(height: 22),
                Row(
                  mainAxisAlignment: MainAxisAlignment.end,
                  children: archived
                      ? [
                          AppButton.validate(
                            compact: true,
                            label: 'Restaurer',
                            icon: Icons.restore_rounded,
                            onPressed: onRestore,
                          ),
                        ]
                      : [
                          AppButton.edit(compact: true, onPressed: onEdit),
                          const SizedBox(width: 8),
                          AppButton.archive(
                            compact: true,
                            onPressed: onArchive,
                          ),
                        ],
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

/// Le nom et l'état de la FOSA.
class _FacilityHeader extends StatelessWidget {
  const _FacilityHeader({required this.facility});
  final Map<String, dynamic> facility;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        color: AppColors.sidebar,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(
            Icons.local_hospital_rounded,
            color: Colors.white,
            size: 34,
          ),
          const SizedBox(height: 12),
          Text(
            '${facility['name']}',
            style: const TextStyle(
              color: Colors.white,
              fontSize: 20,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 5),
          Text(
            '${_codeAndType(facility)}'
            '${facility['care_level'] == null || '${facility['care_level']}'.isEmpty ? '' : ' • ${facility['care_level']}'}',
            style: const TextStyle(color: Colors.white, fontSize: 12),
          ),
        ],
      ),
    );
  }
}

/// La liste des services, pharmacies ou sites.
class _ChildSection extends StatelessWidget {
  const _ChildSection({
    required this.title,
    required this.icon,
    required this.color,
    required this.values,
    required this.archivedValues,
    required this.canManage,
    required this.onAdd,
    required this.onEdit,
    required this.onArchive,
    required this.onRestore,
  });

  final String title;
  final IconData icon;
  final Color color;
  final List<Map<String, dynamic>> values;
  final List<Map<String, dynamic>> archivedValues;
  final bool canManage;
  final VoidCallback onAdd;
  final ValueChanged<Map<String, dynamic>> onEdit;
  final ValueChanged<Map<String, dynamic>> onArchive;
  final ValueChanged<Map<String, dynamic>> onRestore;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(15),
        child: Column(
          children: [
            Row(
              children: [
                Container(
                  width: 38,
                  height: 38,
                  decoration: BoxDecoration(
                    color: color.withValues(alpha: .10),
                    borderRadius: BorderRadius.circular(11),
                  ),
                  child: Icon(icon, color: color, size: 21),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    '$title (${values.length})',
                    style: TextStyle(
                      color: AppTheme.ink,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
                if (canManage)
                  AppIconAction(
                    icon: Icons.add_rounded,
                    tooltip: tr('Ajouter'),
                    color: AppActionColor.orange,
                    onPressed: onAdd,
                  ),
              ],
            ),
            if (values.isEmpty)
              Padding(
                padding: EdgeInsets.symmetric(vertical: 16),
                child: Text(
                  'Aucun élément enregistré.',
                  style: TextStyle(color: AppTheme.muted),
                ),
              )
            else
              for (final value in values)
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: Icon(icon, color: color, size: 20),
                  title: Text(
                    '${value['name']}',
                    style: const TextStyle(fontWeight: FontWeight.w700),
                  ),
                  subtitle: Text(
                    value['_sync_status'] == 'pending'
                        ? '${value['code']} · En attente de synchronisation'
                        : '${value['code']}',
                  ),
                  trailing: !canManage
                      ? null
                      : PopupMenuButton<String>(
                          tooltip: tr('Actions'),
                          onSelected: (action) => action == 'edit'
                              ? onEdit(value)
                              : onArchive(value),
                          itemBuilder: (_) => [
                            PopupMenuItem(
                              value: 'edit',
                              child: ListTile(
                                leading: Icon(
                                  Icons.edit_outlined,
                                  color: AppTheme.orange,
                                ),
                                title: Text('Modifier'),
                              ),
                            ),
                            PopupMenuItem(
                              value: 'archive',
                              child: ListTile(
                                leading: Icon(
                                  Icons.archive_outlined,
                                  color: AppTheme.red,
                                ),
                                title: Text('Archiver'),
                              ),
                            ),
                          ],
                        ),
                ),
            if (archivedValues.isNotEmpty) ...[
              const Divider(),
              ExpansionTile(
                tilePadding: EdgeInsets.zero,
                leading: Icon(Icons.inventory_2_outlined, color: AppTheme.gray),
                title: Text(
                  'Archivés (${archivedValues.length})',
                  style: TextStyle(
                    color: AppTheme.muted,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                children: [
                  for (final value in archivedValues)
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text('${value['name']}'),
                      subtitle: Text('${value['code']}'),
                      trailing: !canManage
                          ? null
                          : AppIconAction(
                              icon: Icons.restore_rounded,
                              tooltip: tr('Restaurer'),
                              color: AppActionColor.green,
                              onPressed: () => onRestore(value),
                            ),
                    ),
                ],
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// Les compteurs d'une FOSA : services, pharmacies, sites.
class FacilityCounts extends StatelessWidget {
  const FacilityCounts({required this.facility, super.key});
  final Map<String, dynamic> facility;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: 7,
    runSpacing: 7,
    children: [
      // Un compteur à zéro n'apprend rien : on ne le montre pas.
      if (_count(facility, 'departments') > 0)
        _CountChip(
          icon: Icons.account_tree_outlined,
          label: _counted(facility, 'departments', 'service'),
          color: AppTheme.blue,
        ),
      if (_count(facility, 'pharmacies') > 0)
        _CountChip(
          icon: Icons.local_pharmacy_outlined,
          label: _counted(facility, 'pharmacies', 'pharmacie'),
          color: AppTheme.green,
        ),
      _CountChip(
        icon: Icons.inventory_2_outlined,
        label: _counted(facility, 'sites', 'site'),
        color: AppTheme.purple,
      ),
    ],
  );
}

/// Une étiquette avec un nombre.
class _CountChip extends StatelessWidget {
  const _CountChip({
    required this.icon,
    required this.label,
    required this.color,
  });
  final IconData icon;
  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 7),
      decoration: BoxDecoration(
        color: color.withValues(alpha: .08),
        borderRadius: BorderRadius.circular(9),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 14, color: color),
          const SizedBox(width: 4),
          Flexible(
            child: Text(
              label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                color: color,
                fontSize: 12,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Ce qu'on montre quand il n'y a rien.
class _EmptyState extends StatelessWidget {
  const _EmptyState({
    required this.icon,
    required this.title,
    required this.message,
    this.action,
  });
  final IconData icon;
  final String title;
  final String message;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(32),
      children: [
        const SizedBox(height: 45),
        Icon(icon, size: 52, color: AppTheme.gray),
        const SizedBox(height: 14),
        Text(
          title,
          textAlign: TextAlign.center,
          style: TextStyle(
            color: AppTheme.ink,
            fontWeight: FontWeight.w800,
            fontSize: 17,
          ),
        ),
        const SizedBox(height: 7),
        Text(
          message,
          textAlign: TextAlign.center,
          style: TextStyle(color: AppTheme.muted),
        ),
        if (action != null) ...[
          const SizedBox(height: 18),
          Center(child: action),
        ],
      ],
    );
  }
}

/// Combien il y en a.
int _count(Map<String, dynamic> value, String key) =>
    (value[key] as List<dynamic>? ?? []).length;

/// Le nombre et le mot : « 1 site », « 2 sites ».
String _counted(Map<String, dynamic> value, String key, String word) {
  final count = _count(value, key);
  return '$count $word${count > 1 ? 's' : ''}';
}

/// Le code, puis le type. Créée sans Internet, une FOSA n'a pas encore son
/// type (le serveur le choisit) : on montre alors seulement son code.
String _codeAndType(Map<String, dynamic> facility) {
  final type = '${facility['facility_type'] ?? ''}';
  return type.isEmpty
      ? '${facility['code']}'
      : '${facility['code']} • ${_facilityType(type)}';
}

/// Le type de la FOSA, en français.
String _facilityType(String type) =>
    const {
      'hospital': 'Hôpital',
      'health_center': 'Centre de santé',
      'clinic': 'Clinique',
      'warehouse': 'Dépôt sanitaire',
      'community': 'Structure communautaire',
      'other': 'Autre',
    }[type] ??
    type;

/// Le nom français : service, pharmacie ou site.
String _kindLabel(String kind) =>
    const {
      'department': 'Département',
      'pharmacy': 'Pharmacie',
      'site': 'Site',
    }[kind] ??
    kind;

/// Un petit encadré en haut d'une étape : ce qu'il reste à faire.
class _StepNotice extends StatelessWidget {
  const _StepNotice({required this.text, required this.color});
  final String text;
  final Color color;
  @override
  Widget build(BuildContext context) => Container(
    margin: const EdgeInsets.only(bottom: 14),
    padding: const EdgeInsets.all(12),
    decoration: BoxDecoration(
      color: color.withValues(alpha: .08),
      border: Border.all(color: color.withValues(alpha: .4)),
      borderRadius: BorderRadius.circular(10),
    ),
    child: Row(
      children: [
        Icon(Icons.info_outline_rounded, color: color, size: 20),
        const SizedBox(width: 10),
        Expanded(child: Text(text)),
      ],
    ),
  );
}

/// Deux champs côte à côte sur un grand écran, l'un sous l'autre sur un
/// téléphone : leur titre n'est plus coupé (« Code ét… », vu le 22/12/2026).
class _ResponsiveRow extends StatelessWidget {
  const _ResponsiveRow({required this.children});

  /// Les champs, chacun dans un Expanded, séparés par un SizedBox.
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, constraints) {
      if (constraints.maxWidth >= 560) return Row(children: children);
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final child in children)
            if (child is Expanded) child.child else const SizedBox(height: 16),
        ],
      );
    },
  );
}
