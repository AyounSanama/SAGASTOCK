import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/widgets/app_password_field.dart';
import '../../../core/access/application_access.dart';
import '../../../core/connectivity/connectivity_service.dart';
import '../../../core/localization/app_texts.dart';
import '../../../core/network/form_error.dart';
import '../../../core/security/account_fields.dart';
import '../../../core/security/password_policy.dart';
import '../../../core/sync/refresh_after_sync.dart';
import '../../users/data/user_service.dart';
import '../../users/presentation/coordination_account_sheet.dart';
import '../../users/presentation/handed_password_dialog.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_empty_state.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../auth/data/auth_service.dart';
import '../data/organization_service.dart';
import 'project_funding.dart';
import 'project_medical_configuration.dart';
import '../../../core/widgets/app_select_field.dart';
import '../../../core/widgets/app_search_field.dart';

/// Les projets que la personne peut voir.
class ScopedProjectsPage extends StatefulWidget {
  const ScopedProjectsPage({
    super.key,
    this.openCreate = false,
    this.embedded = false,
  });

  final bool openCreate;
  final bool embedded;
  @override
  State<ScopedProjectsPage> createState() => _ScopedProjectsPageState();
}

/// Ce que « ScopedProjectsPage » retient pendant qu'on s'en sert.
class _ScopedProjectsPageState extends State<ScopedProjectsPage>
    with RefreshAfterSync {
  final _service = OrganizationService();
  final _users = UserService();

  /// Les Admin Projet créés sans internet : ils attendent l'envoi.
  Map<String, String> _waitingAdmins = {};
  final _search = TextEditingController();
  String? _organizationId;
  List<Map<String, dynamic>> _missions = [], _projects = [];
  Map<String, dynamic> _setup = {};
  bool _loading = true, _archived = false;
  bool _coordinationMode = false;
  bool _projectMode = false;
  bool _canManage = false;

  /// Vrai si la personne peut créer le compte d'un Admin Projet.
  bool _canCreateAdmin = false;
  bool _createOpened = false;
  String _status = '', _missionId = '';
  String? _error;

  @override
  void initState() {
    super.initState();
    refreshAfterSync(_users.pendingCount(), _load);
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
      final user = await AuthService().cachedUser() ?? {};
      final organization = user['organization'] as Map?;
      _coordinationMode =
          '${user['role'] ?? ''}'.toLowerCase() == 'coordination_admin';
      _projectMode = '${user['role'] ?? ''}'.toLowerCase() == 'project_admin';
      _canManage = ApplicationAccess.allows(user, 'projects.manage');
      _canCreateAdmin =
          _coordinationMode && ApplicationAccess.allows(user, 'users.manage');
      final cachedCoordination = user['coordination'] is Map
          ? Map<String, dynamic>.from(user['coordination'] as Map)
          : null;
      if (_coordinationMode && cachedCoordination != null) {
        _missionId = '${cachedCoordination['id'] ?? ''}';
      }
      _organizationId =
          '${user['organization_id'] ?? organization?['id'] ?? ''}';
      if (_organizationId!.isEmpty) throw StateError('missing scope');
      final values = await Future.wait([
        _service.missions(_organizationId!),
        _service.projects(
          organizationId: _organizationId!,
          missionId: _missionId.isEmpty ? null : _missionId,
          search: _search.text.trim(),
          status: _status,
          archived: _archived,
        ),
        _service.projectSetup(_organizationId!),
      ]);
      final waitingAdmins = _canCreateAdmin
          ? await _users.waitingProjectAdmins()
          : <String, String>{};
      if (mounted) {
        setState(() {
          final loadedMissions = values[0] as List<Map<String, dynamic>>;
          _missions = loadedMissions.isEmpty && cachedCoordination != null
              ? [cachedCoordination]
              : loadedMissions;
          _projects = values[1] as List<Map<String, dynamic>>;
          _setup = values[2] as Map<String, dynamic>;
          _waitingAdmins = waitingAdmins;
        });
      }
    } on DioException catch (error) {
      if (mounted) {
        setState(
          () => _error = error.response?.statusCode == 403
              ? 'Vous n’avez pas la permission de consulter les projets.'
              : 'Impossible de charger les projets.',
        );
      }
    } catch (_) {
      if (mounted) {
        setState(
          () => _error = 'Aucune organisation n’est rattachée à ce compte.',
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
      if (mounted &&
          widget.openCreate &&
          !_createOpened &&
          _canManage &&
          _error == null) {
        _createOpened = true;
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (mounted) _openForm();
        });
      }
    }
  }

  /// Ouvre le formulaire.
  Future<void> _openForm([Map<String, dynamic>? project]) async {
    if (_missions.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Créez d’abord une mission.')),
      );
      return;
    }
    final editing = project != null;
    // Règle H-2 : sans internet, pas de mot de passe à taper pour le premier
    // Admin Projet ; l'application le fabrique et le montre une seule fois.
    final offline = !editing && !await ConnectivityService().hasNetwork;
    if (!mounted) return;
    String? handedPassword;
    var handedName = '';
    final key = GlobalKey<FormState>();
    final code = TextEditingController(text: '${project?['code'] ?? ''}');
    final name = TextEditingController(text: '${project?['name'] ?? ''}');
    final description = TextEditingController(
      text: '${project?['description'] ?? ''}',
    );
    final partner = TextEditingController(
      text: '${project?['implementing_partner'] ?? ''}',
    );
    final donorCode = TextEditingController(
      text: '${project?['donor_reference_code'] ?? ''}',
    );
    final mohCode = TextEditingController(
      text: '${project?['moh_program_code'] ?? ''}',
    );
    final responsibleName = TextEditingController(
      text: '${project?['responsible_name'] ?? ''}',
    );
    final responsibleContact = TextEditingController(
      text: '${project?['responsible_contact'] ?? ''}',
    );
    final adminFirstName = TextEditingController();
    final adminLastName = TextEditingController();
    final adminEmail = TextEditingController();
    final adminPhone = TextEditingController();
    final adminUsername = TextEditingController();
    final adminPassword = TextEditingController();
    final donors = _withOwn(_setup['donors'], project?['donors']);
    final programs = _withOwn(_setup['programs'], project?['programs']);
    final selectedDonors = ((project?['donors'] as List?) ?? const [])
        .map((item) => '${(item as Map)['id']}')
        .toSet();
    final selectedPrograms = ((project?['programs'] as List?) ?? const [])
        .map((item) => '${(item as Map)['id']}')
        .toSet();
    // Lot E2 : le code et les cases marchent ensemble.
    final donorLink = FundingLink(
      choices: donors,
      selected: selectedDonors,
      code: donorCode,
      single: true,
    );
    final programLink = FundingLink(
      choices: programs,
      selected: selectedPrograms,
      code: mohCode,
      single: false,
    );
    // L'organisation, le Ministère et les programmes enregistrés.
    final startPartner = partner.text;
    final partners = {
      for (final value in [
        '${(_setup['organization'] as Map?)?['name'] ?? ''}',
        'Ministère de la Santé',
        for (final program in programs) '${program['name']}',
      ])
        if (value.isNotEmpty) value: value,
    };
    String missionId =
        '${project?['mission_id'] ?? (project?['mission'] as Map?)?['id'] ?? _missions.first['id']}';
    DateTime? startsOn = DateTime.tryParse('${project?['starts_on'] ?? ''}');
    DateTime? endsOn = DateTime.tryParse('${project?['ends_on'] ?? ''}');
    bool saving = false;
    String status =
        '${project?['status'] ?? (project?['is_active'] == false ? 'suspended' : 'active')}';
    Map<String, dynamic> identity() => {
      'implementing_partner': partner.text.trim(),
      'donor_reference_code': donorCode.text.trim(),
      'moh_program_code': mohCode.text.trim(),
      'responsible_name': responsibleName.text.trim(),
      'responsible_contact': responsibleContact.text.trim(),
      'status': status,
    };
    String? adminRequired(String? value) =>
        adminEmail.text.trim().isEmpty ? null : AccountFields.name(value);
    int? orderPeriodMonths = project?['order_period_months'] as int?;
    int? deliveryLeadTimeMonths = project?['delivery_lead_time_months'] as int?;
    // Décision D-06 : 0,25 / 0,5 / 0,75 / 1 / 1,5 / 2 mois (une valeur ancienne
    // hors de cette liste est laissée vide : il faut la choisir de nouveau).
    final savedSafety = num.tryParse(
      '${project?['safety_stock_months'] ?? ''}',
    )?.toDouble();
    double? safetyStockMonths = _safetyStockOptions.contains(savedSafety)
        ? savedSafety
        : null;
    // Ce qui est écrit, pour savoir si quelque chose a changé.
    String draft() => [
      for (final controller in [
        code,
        name,
        description,
        partner,
        donorCode,
        mohCode,
        responsibleName,
        responsibleContact,
        adminFirstName,
        adminLastName,
        adminEmail,
        adminPhone,
        adminUsername,
        adminPassword,
      ])
        controller.text,
      missionId,
      startsOn,
      endsOn,
      status,
      orderPeriodMonths,
      deliveryLeadTimeMonths,
      safetyStockMonths,
      (selectedDonors.toList()..sort()).join(','),
      (selectedPrograms.toList()..sort()).join(','),
    ].join('|');
    final initialDraft = draft();
    // Le message montré près des boutons quand l'envoi est refusé.
    String? formProblem;
    final result = await showAppFormSheet<String>(
      context: context,
      title: editing ? 'Modifier le projet' : 'Nouveau projet',
      description: 'Le projet reste limité au périmètre de votre organisation.',
      builder: (sheetContext) => StatefulBuilder(
        // La garde demande avant de perdre la saisie.
        builder: (_, setSheetState) => AppFormSheetGuard(
          isDirty: () => draft() != initialDraft,
          isBusy: saving,
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(20),
            child: Form(
              key: key,
              child: Column(
                children: [
                  if (_coordinationMode)
                    TextFormField(
                      initialValue: '${_missions.first['name']}',
                      readOnly: true,
                      decoration: const InputDecoration(
                        labelText: 'Coordination pays',
                        prefixIcon: Icon(Icons.lock_outline_rounded),
                      ),
                    )
                  else
                    AppSelectField<String>(
                      initialValue: missionId,
                      decoration: const InputDecoration(labelText: 'Mission *'),
                      items: _missions
                          .map(
                            (item) => DropdownMenuItem(
                              value: '${item['id']}',
                              child: Text('${item['name']}'),
                            ),
                          )
                          .toList(),
                      onChanged: (value) => missionId = value ?? missionId,
                    ),
                  const SizedBox(height: 14),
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
                  const SizedBox(height: 14),
                  AppSelectField<String>(
                    initialValue: partner.text,
                    decoration: InputDecoration(
                      labelText: tr(
                        'Organisation / programme de mise en œuvre',
                      ),
                    ),
                    items: choicesWithOldValue(partners, startPartner),
                    onChanged: saving
                        ? null
                        : (value) =>
                              setSheetState(() => partner.text = value ?? ''),
                  ),
                  const SizedBox(height: 14),
                  FundingCodeField(
                    label: 'Code bailleur',
                    link: donorLink,
                    enabled: !saving,
                    onChanged: () => setSheetState(() {}),
                  ),
                  const SizedBox(height: 14),
                  FundingCodeField(
                    label: 'Code programme du Ministère de la Santé',
                    link: programLink,
                    enabled: !saving,
                    onChanged: () => setSheetState(() {}),
                  ),
                  const SizedBox(height: 14),
                  TextFormField(
                    controller: responsibleName,
                    decoration: const InputDecoration(
                      labelText: 'Responsable du projet',
                    ),
                  ),
                  const SizedBox(height: 14),
                  TextFormField(
                    controller: responsibleContact,
                    decoration: const InputDecoration(
                      labelText: 'Contact du responsable',
                      hintText: 'E-mail ou téléphone',
                    ),
                  ),
                  const SizedBox(height: 14),
                  TextFormField(
                    controller: description,
                    decoration: const InputDecoration(labelText: 'Description'),
                    maxLines: 3,
                  ),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      Expanded(
                        child: _DateField(
                          label: 'Date de début',
                          value: startsOn,
                          onChanged: (value) =>
                              setSheetState(() => startsOn = value),
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: _DateField(
                          label: 'Date de fin',
                          value: endsOn,
                          firstDate: startsOn,
                          onChanged: (value) =>
                              setSheetState(() => endsOn = value),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  AppSelectField<String>(
                    initialValue: _projectStatuses.containsKey(status)
                        ? status
                        : 'active',
                    decoration: const InputDecoration(labelText: 'Statut *'),
                    items: _projectStatuses.entries
                        .map(
                          (entry) => DropdownMenuItem(
                            value: entry.key,
                            child: Text(entry.value),
                          ),
                        )
                        .toList(),
                    onChanged: saving
                        ? null
                        : (value) =>
                              setSheetState(() => status = value ?? status),
                  ),
                  if (editing) ...[
                    const Divider(height: 28),
                    const Align(
                      alignment: Alignment.centerLeft,
                      child: Text(
                        'Paramètres d’approvisionnement',
                        style: TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                    ),
                    const SizedBox(height: 12),
                    AppSelectField<int>(
                      initialValue: orderPeriodMonths,
                      decoration: const InputDecoration(
                        labelText: 'Périodicité de commande',
                      ),
                      items: _monthOptions,
                      validator: (value) => status == 'active' && value == null
                          ? tr('Obligatoire pour un projet actif')
                          : null,
                      onChanged: saving
                          ? null
                          : (value) => orderPeriodMonths = value,
                    ),
                    const SizedBox(height: 12),
                    AppSelectField<int>(
                      initialValue: deliveryLeadTimeMonths,
                      decoration: const InputDecoration(
                        labelText: 'Délai de livraison',
                      ),
                      items: _monthOptions,
                      validator: (value) => status == 'active' && value == null
                          ? tr('Obligatoire pour un projet actif')
                          : null,
                      onChanged: saving
                          ? null
                          : (value) => deliveryLeadTimeMonths = value,
                    ),
                    const SizedBox(height: 12),
                    AppSelectField<double>(
                      initialValue: safetyStockMonths,
                      decoration: const InputDecoration(
                        labelText: 'Stock de sécurité',
                      ),
                      items: _safetyStockItems,
                      validator: (value) => status == 'active' && value == null
                          ? tr('Obligatoire pour un projet actif')
                          : null,
                      onChanged: saving
                          ? null
                          : (value) => safetyStockMonths = value,
                    ),
                  ],
                  if (!editing) ...[
                    const Divider(height: 28),
                    const Align(
                      alignment: Alignment.centerLeft,
                      child: Text(
                        'Paramètres d’approvisionnement',
                        style: TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                    ),
                    const SizedBox(height: 12),
                    AppSelectField<int>(
                      initialValue: orderPeriodMonths,
                      decoration: const InputDecoration(
                        labelText: 'Périodicité de commande',
                      ),
                      items: _monthOptions,
                      validator: (value) => status == 'active' && value == null
                          ? tr('Obligatoire pour un projet actif')
                          : null,
                      onChanged: saving
                          ? null
                          : (value) => orderPeriodMonths = value,
                    ),
                    const SizedBox(height: 12),
                    AppSelectField<int>(
                      initialValue: deliveryLeadTimeMonths,
                      decoration: const InputDecoration(
                        labelText: 'Délai de livraison',
                      ),
                      items: _monthOptions,
                      validator: (value) => status == 'active' && value == null
                          ? tr('Obligatoire pour un projet actif')
                          : null,
                      onChanged: saving
                          ? null
                          : (value) => deliveryLeadTimeMonths = value,
                    ),
                    const SizedBox(height: 12),
                    AppSelectField<double>(
                      initialValue: safetyStockMonths,
                      decoration: const InputDecoration(
                        labelText: 'Stock de sécurité',
                      ),
                      items: _safetyStockItems,
                      validator: (value) => status == 'active' && value == null
                          ? tr('Obligatoire pour un projet actif')
                          : null,
                      onChanged: saving
                          ? null
                          : (value) => safetyStockMonths = value,
                    ),
                  ],
                  const Divider(height: 28),
                  const Align(
                    alignment: Alignment.centerLeft,
                    child: Text(
                      'Bailleurs et programme',
                      style: TextStyle(
                        fontSize: 17,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                  if (donors.isEmpty)
                    const Align(
                      alignment: Alignment.centerLeft,
                      child: Text('Aucun bailleur actif disponible.'),
                    )
                  else
                    // Un projet par code bailleur : un seul à la fois.
                    FundingChoices(
                      link: donorLink,
                      enabled: !saving,
                      onChanged: () => setSheetState(() {}),
                    ),
                  if (programs.isNotEmpty) ...[
                    const Align(
                      alignment: Alignment.centerLeft,
                      child: Text(
                        'Programmes',
                        style: TextStyle(fontWeight: FontWeight.w700),
                      ),
                    ),
                    FundingChoices(
                      link: programLink,
                      enabled: !saving,
                      onChanged: () => setSheetState(() {}),
                    ),
                  ],
                  if (!editing) ...[
                    const Divider(height: 28),
                    const Align(
                      alignment: Alignment.centerLeft,
                      child: Text(
                        'Premier Admin Projet (facultatif)',
                        style: TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                    ),
                    const Align(
                      alignment: Alignment.centerLeft,
                      child: Text(
                        'Renseignez l’e-mail pour créer le compte maintenant. Le rôle Admin Projet est automatique ; le mot de passe devra être changé à la première connexion.',
                      ),
                    ),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: adminFirstName,
                      decoration: const InputDecoration(labelText: 'Prénom'),
                      validator: adminRequired,
                    ),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: adminLastName,
                      decoration: const InputDecoration(labelText: 'Nom'),
                      validator: adminRequired,
                    ),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: adminEmail,
                      keyboardType: TextInputType.emailAddress,
                      decoration: const InputDecoration(
                        labelText: 'Email de connexion',
                      ),
                      validator: (value) => adminEmail.text.trim().isEmpty
                          ? null
                          : AccountFields.email(value),
                    ),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: adminPhone,
                      keyboardType: TextInputType.phone,
                      decoration: const InputDecoration(
                        labelText: 'Téléphone',
                        helperText: AccountFields.phoneHelper,
                      ),
                      validator: (value) => adminEmail.text.trim().isEmpty
                          ? null
                          : AccountFields.phone(value),
                    ),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: adminUsername,
                      decoration: const InputDecoration(
                        labelText: 'Identifiant',
                      ),
                      validator: (value) => adminEmail.text.trim().isEmpty
                          ? null
                          : AccountFields.username(value, required: false),
                    ),
                    const SizedBox(height: 12),
                    if (!offline)
                      AppPasswordField(
                        label: 'Mot de passe',
                        controller: adminPassword,
                        helperText: PasswordPolicy.helperText,
                        validator: (value) => adminEmail.text.trim().isEmpty
                            ? null
                            : PasswordPolicy.validate(value),
                      ),
                    const SizedBox(height: 14),
                    Card(
                      color: AppTheme.orange.withValues(alpha: .06),
                      child: Padding(
                        padding: const EdgeInsets.all(14),
                        child: Row(
                          children: [
                            const Icon(Icons.info_outline_rounded),
                            const SizedBox(width: 10),
                            Expanded(
                              child: Text(
                                offline
                                    ? 'Sans internet : l’application fabriquera le mot de passe et vous le montrera une seule fois. Remettez-le en main propre.'
                                    : 'Le mot de passe part directement au serveur ; il n’est jamais gardé sur le téléphone.',
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ],
                  // Près des boutons : pourquoi l'envoi est refusé (les champs en
                  // rouge peuvent être loin plus haut ; vu au téléphone le 22/12/2026).
                  if (formProblem != null) ...[
                    const SizedBox(height: 14),
                    Text(
                      formProblem!,
                      style: TextStyle(
                        color: AppTheme.red,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ],
                  const SizedBox(height: 18),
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
                          label: editing ? 'Enregistrer' : 'Créer le projet',
                          loading: saving,
                          onPressed: saving
                              ? null
                              : () async {
                                  if (!(key.currentState?.validate() ??
                                      false)) {
                                    setSheetState(
                                      () => formProblem =
                                          'Des champs sont à corriger plus haut (en rouge). Remontez pour les voir.',
                                    );
                                    return;
                                  }
                                  setSheetState(() {
                                    saving = true;
                                    formProblem = null;
                                  });
                                  try {
                                    bool? synced;
                                    if (editing) {
                                      synced = await _service.updateProject(
                                        organizationId: _organizationId!,
                                        projectId: '${project['id']}',
                                        missionId: missionId,
                                        code: code.text.trim(),
                                        name: name.text.trim(),
                                        description: description.text.trim(),
                                        startsOn: startsOn,
                                        endsOn: endsOn,
                                        orderPeriodMonths: orderPeriodMonths,
                                        deliveryLeadTimeMonths:
                                            deliveryLeadTimeMonths,
                                        safetyStockMonths: safetyStockMonths,
                                        donorIds: selectedDonors.toList(),
                                        programIds: selectedPrograms.toList(),
                                        donorRecords: donors
                                            .where(
                                              (item) => selectedDonors.contains(
                                                '${item['id']}',
                                              ),
                                            )
                                            .toList(),
                                        programRecords: programs
                                            .where(
                                              (item) => selectedPrograms
                                                  .contains('${item['id']}'),
                                            )
                                            .toList(),
                                        isActive: status == 'active',
                                        identity: identity(),
                                      );
                                    } else {
                                      final creation = await _service
                                          .createConfiguredProject(
                                            organizationId: _organizationId!,
                                            missionId: missionId,
                                            code: code.text.trim(),
                                            name: name.text.trim(),
                                            description: description.text
                                                .trim(),
                                            startsOn: startsOn,
                                            endsOn: endsOn,
                                            donorIds: selectedDonors.toList(),
                                            programIds: selectedPrograms
                                                .toList(),
                                            adminFirstName: adminFirstName.text
                                                .trim(),
                                            adminLastName: adminLastName.text
                                                .trim(),
                                            adminEmail: adminEmail.text.trim(),
                                            adminPhone: adminPhone.text.trim(),
                                            adminUsername: adminUsername.text
                                                .trim(),
                                            adminPassword: adminPassword.text,
                                            orderPeriodMonths:
                                                orderPeriodMonths,
                                            deliveryLeadTimeMonths:
                                                deliveryLeadTimeMonths,
                                            safetyStockMonths:
                                                safetyStockMonths,
                                            identity: identity(),
                                          );
                                      synced = creation.synced;
                                      handedPassword = creation.handedPassword;
                                      handedName =
                                          '${adminFirstName.text.trim()} ${adminLastName.text.trim()}';
                                    }
                                    if (sheetContext.mounted) {
                                      Navigator.pop(
                                        sheetContext,
                                        synced == false ? 'pending' : 'saved',
                                      );
                                    }
                                  } on DioException catch (error) {
                                    if (!sheetContext.mounted) return;
                                    setSheetState(() => saving = false);
                                    ScaffoldMessenger.of(
                                      sheetContext,
                                    ).showSnackBar(
                                      SnackBar(
                                        content: Text(
                                          error.response?.statusCode == 403
                                              ? 'Action non autorisée.'
                                              // La vraie raison du serveur (e-mail déjà pris…).
                                              : formErrorMessage(
                                                  error,
                                                  fallback:
                                                      'Enregistrement impossible. Vérifiez les informations.',
                                                ),
                                        ),
                                      ),
                                    );
                                  } on OfflineActionException catch (error) {
                                    // Sans Internet avec un mot de passe tapé.
                                    if (!sheetContext.mounted) return;
                                    setSheetState(() => saving = false);
                                    ScaffoldMessenger.of(
                                      sheetContext,
                                    ).showSnackBar(
                                      SnackBar(content: Text(error.message)),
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
          ),
        ),
      ),
    );
    // Le pop termine la Future avant la fin visuelle de l'animation inverse.
    // Garder les dependances du formulaire vivantes jusqu'au retrait complet.
    await Future<void>.delayed(const Duration(milliseconds: 350));
    code.dispose();
    name.dispose();
    description.dispose();
    partner.dispose();
    donorCode.dispose();
    mohCode.dispose();
    responsibleName.dispose();
    responsibleContact.dispose();
    adminFirstName.dispose();
    adminLastName.dispose();
    adminEmail.dispose();
    adminPhone.dispose();
    adminUsername.dispose();
    adminPassword.dispose();
    if (result == null || !mounted) return;
    final password = handedPassword;
    if (password != null) {
      await showHandedPasswordDialog(
        context,
        personName: handedName,
        password: password,
        synced: result != 'pending',
      );
      if (!mounted) return;
    }
    await _load();
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          result == 'pending'
              ? 'Projet enregistré hors connexion. Synchronisation en attente.'
              : editing
              ? 'Projet modifié avec succès.'
              : 'Projet créé avec succès.',
        ),
      ),
    );
  }

  /// Les choix enregistrés, plus ceux que le projet a déjà (même en pause) :
  /// sinon ils seraient perdus de vue.
  static List<Map<String, dynamic>> _withOwn(Object? choices, Object? own) {
    final all = <String, Map<String, dynamic>>{};
    for (final item in [...?(choices as List?), ...?(own as List?)]) {
      all.putIfAbsent(
        '${(item as Map)['id']}',
        () => Map<String, dynamic>.from(item),
      );
    }
    return all.values.toList();
  }

  /// Rappelle qu'une case est obligatoire.
  String? _required(String? value) =>
      value?.trim().isEmpty == true ? tr('Champ obligatoire') : null;

  static const _projectStatuses = <String, String>{
    'draft': 'Brouillon',
    'active': 'Actif',
    'suspended': 'Suspendu',
    'closed': 'Clôturé',
  };

  /// Durées en mois (1 = 1 mois), de 1 à 12, comme sur le Web.
  /// Les seuls stocks de sécurité permis (décision D-06), en mois.
  static const _safetyStockOptions = [0.25, 0.5, 0.75, 1.0, 1.5, 2.0];

  /// Les choix du stock de sécurité, écrits à la française (« 0,25 mois »).
  static final _safetyStockItems = <DropdownMenuItem<double>>[
    for (final value in _safetyStockOptions)
      DropdownMenuItem(
        value: value,
        child: Text(
          '${value.toString().replaceAll(RegExp(r'\.0$'), '').replaceAll('.', ',')} mois',
        ),
      ),
  ];

  static final _monthOptions = <DropdownMenuItem<int>>[
    for (var month = 1; month <= 12; month++)
      DropdownMenuItem(value: month, child: Text('$month mois')),
  ];

  /// Archive ou ressort, après confirmation.
  Future<void> _changeArchiveState(Map<String, dynamic> project) async {
    final restoring = _archived;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(
          restoring ? 'Restaurer le projet ?' : 'Archiver le projet ?',
        ),
        content: Text(
          restoring
              ? 'Le projet réapparaîtra dans la liste active.'
              : 'Le projet et son historique seront conservés.',
        ),
        actions: [
          AppButton.cancel(
            onPressed: () => Navigator.pop(dialogContext, false),
          ),
          restoring
              ? AppButton.validate(
                  label: 'Restaurer',
                  onPressed: () => Navigator.pop(dialogContext, true),
                )
              : AppButton.archive(
                  onPressed: () => Navigator.pop(dialogContext, true),
                ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      final synced = restoring
          ? await _service.restoreProject(
              organizationId: _organizationId!,
              projectId: '${project['id']}',
            )
          : await _service.archiveProject(
              organizationId: _organizationId!,
              projectId: '${project['id']}',
            );
      await _load();
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            synced
                ? (restoring ? 'Projet restauré.' : 'Projet archivé.')
                : 'Action enregistrée hors connexion. Synchronisation en attente.',
          ),
        ),
      );
    } on DioException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            error.response?.statusCode == 403
                ? 'Vous n’avez pas la permission d’effectuer cette action.'
                : 'Impossible d’effectuer cette action pour le moment.',
          ),
        ),
      );
    }
  }

  /// Ouvre les choix médicaux du projet.
  Future<void> _openMedicalConfiguration(Map<String, dynamic> project) async {
    final saved = await showMedicalConfigurationEditor(
      context,
      service: _service,
      projectId: '${project['id']}',
      organizationId: _organizationId!,
      projectName: '${project['name']}',
    );
    if (saved == true && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Configuration médicale enregistrée.')),
      );
    }
  }

  /// Ouvre la fiche du projet.
  Future<void> _showProject(Map<String, dynamic> project) => showDialog<void>(
    context: context,
    builder: (dialogContext) => AlertDialog(
      title: Text('${project['name']}'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('Code : ${project['code'] ?? '\u2014'}'),
          const SizedBox(height: 8),
          Text(
            'Statut : ${_archived ? 'Archiv\u00e9' : (project['status_label'] ?? 'Actif')}',
          ),
          if ('${project['implementing_partner'] ?? ''}'.isNotEmpty)
            Text('Mise en œuvre : ${project['implementing_partner']}'),
          if ('${project['responsible_name'] ?? ''}'.isNotEmpty)
            Text(
              'Responsable : ${project['responsible_name']}'
              '${'${project['responsible_contact'] ?? ''}'.isEmpty ? '' : ' · ${project['responsible_contact']}'}',
            ),
          if ('${project['donor_reference_code'] ?? ''}'.isNotEmpty)
            Text('Code bailleur : ${project['donor_reference_code']}'),
          if ('${project['moh_program_code'] ?? ''}'.isNotEmpty)
            Text(
              'Code programme du Ministère de la Santé : ${project['moh_program_code']}',
            ),
          const SizedBox(height: 8),
          Text('Bailleur : ${_names(project['donors'])}'),
          Text('Programme(s) : ${_names(project['programs'])}'),
          Text(
            'Périodicité de commande : ${_months(project['order_period_months'])}',
          ),
          Text(
            'Délai de livraison : ${_months(project['delivery_lead_time_months'])}',
          ),
          Text(
            'Stock de sécurité : ${_months(project['safety_stock_months'])}',
          ),
          if ('${project['description'] ?? ''}'.trim().isNotEmpty) ...[
            const SizedBox(height: 8),
            Text('${project['description']}'),
          ],
        ],
      ),
      actions: [
        AppButton.text(
          label: 'Fermer',
          onPressed: () => Navigator.pop(dialogContext),
        ),
      ],
    ),
  );

  /// Écrit un nombre de mois.
  String _months(dynamic value) => value == null ? '—' : '$value mois';

  /// Écrit les noms, séparés par des virgules.
  String _names(dynamic values) {
    final names = (values as List? ?? const [])
        .whereType<Map>()
        .map((item) => '${item['name'] ?? ''}')
        .where((name) => name.isNotEmpty)
        .join(', ');
    return names.isEmpty ? '—' : names;
  }

  /// Le bouton « Créer un Admin Projet » se montre-t-il ? Pas pour les archives.
  /// Un projet créé sans internet l'a aussi : il partira avant le compte.
  bool get _mayCreateAdmin => _canCreateAdmin && !_archived;

  /// Qui est l'Admin Projet ? S'il n'y en a pas, le bouton pour le créer.
  List<Widget> _adminLines(Map<String, dynamic> project) {
    if (!_coordinationMode) return const [];
    final names = _names(project['administrators']);
    final none = names == '—';
    // Créé sans internet : on le dit, pour ne pas le créer deux fois.
    final waiting = none ? _waitingAdmins['${project['id']}'] : null;
    if (waiting != null) {
      return [
        Text('${tr('Admin Projet')} : $waiting'),
        Text(
          tr('En attente de synchronisation'),
          style: TextStyle(color: AppTheme.orange, fontSize: 12),
        ),
      ];
    }
    return [
      Text('${tr('Admin Projet')} : ${none ? tr('Non attribué') : names}'),
      if (none && _mayCreateAdmin)
        TextButton.icon(
          style: TextButton.styleFrom(padding: EdgeInsets.zero),
          onPressed: () => _createAdmin(project),
          icon: const Icon(Icons.person_add_alt_1_outlined, size: 18),
          label: Text(tr('Créer un Admin Projet')),
        ),
    ];
  }

  /// Ouvre la création du compte, avec ce projet déjà choisi.
  Future<void> _createAdmin(Map<String, dynamic> project) async {
    final created = await openCoordinationAccountSheet(
      context,
      organizationId: _organizationId!,
      missionId: '${project['mission_id'] ?? _missionId}',
      forProject: project,
    );
    if (!created || !mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text('Compte Admin Projet créé pour « ${project['name']} ».'),
      ),
    );
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final content = RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: EdgeInsets.fromLTRB(16, widget.embedded ? 10 : 16, 16, 96),
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      _projectMode ? 'Mon projet' : 'Projets',
                      style: const TextStyle(
                        fontSize: 23,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    Text(
                      _projectMode
                          ? 'Consultez les informations de votre projet.'
                          : 'Gérez les projets de votre coordination.',
                      style: TextStyle(color: AppTheme.muted),
                    ),
                  ],
                ),
              ),
              if (!_archived && _canManage) ...[
                const SizedBox(width: 10),
                AppButton.add(
                  label: 'Créer un projet',
                  compact: true,
                  onPressed: _loading ? null : _openForm,
                ),
              ],
            ],
          ),
          const SizedBox(height: 16),
          AppSearchField(
            controller: _search,
            hint: 'Rechercher un projet…',
            options: () => _projects.map((item) => '${item['name']}'),
            source: 'projects',
            onSubmitted: (_) => _load(),
          ),
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              ChoiceChip(
                label: const Text('Projets actifs'),
                selected: !_archived,
                onSelected: (_) {
                  setState(() => _archived = false);
                  _load();
                },
              ),
              ChoiceChip(
                label: const Text('Archives'),
                selected: _archived,
                onSelected: (_) {
                  setState(() => _archived = true);
                  _load();
                },
              ),
              if (!_archived)
                DropdownButton<String>(
                  value: _status,
                  items: const [
                    DropdownMenuItem(
                      value: '',
                      child: Text('Tous les statuts'),
                    ),
                    DropdownMenuItem(value: 'active', child: Text('Actifs')),
                    DropdownMenuItem(
                      value: 'inactive',
                      child: Text('Inactifs'),
                    ),
                  ],
                  onChanged: (value) {
                    setState(() => _status = value ?? '');
                    _load();
                  },
                ),
              if (_missions.isNotEmpty && !_coordinationMode)
                DropdownButton<String>(
                  value: _missionId,
                  items: [
                    const DropdownMenuItem(
                      value: '',
                      child: Text('Toutes les missions'),
                    ),
                    for (final item in _missions)
                      DropdownMenuItem(
                        value: '${item['id']}',
                        child: Text('${item['name']}'),
                      ),
                  ],
                  onChanged: (value) {
                    setState(() => _missionId = value ?? '');
                    _load();
                  },
                ),
            ],
          ),
          const SizedBox(height: 16),
          if (_loading)
            const Padding(
              padding: EdgeInsets.all(40),
              child: Center(child: CircularProgressIndicator()),
            )
          else if (_error != null)
            Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  children: [
                    Text(_error!),
                    AppButton.text(label: 'Réessayer', onPressed: _load),
                  ],
                ),
              ),
            )
          else if (_projects.isEmpty)
            AppEmptyState(
              icon: Icons.account_tree_outlined,
              collection: _archived ? 'projects.archived' : 'projects',
              title: _archived ? 'Aucun projet archivé' : 'Aucun projet',
              description: _archived
                  ? 'Les projets archivés apparaîtront ici.'
                  : 'Créez le premier projet depuis une mission autorisée.',
              action: !_archived && _canManage
                  ? AppButton.add(
                      label: 'Créer un projet',
                      onPressed: _openForm,
                    )
                  : null,
            )
          else
            ..._projects.map(
              (project) => Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: Card(
                  child: ListTile(
                    leading: CircleAvatar(
                      backgroundColor: AppTheme.green.withValues(alpha: .1),
                      child: Icon(
                        Icons.account_tree_outlined,
                        color: AppTheme.green,
                      ),
                    ),
                    title: Text(
                      '${project['name']}',
                      style: const TextStyle(fontWeight: FontWeight.w800),
                    ),
                    subtitle: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('${project['code']}'),
                        ..._adminLines(project),
                        if (project['_sync_status'] == 'pending')
                          Text(
                            'En attente de synchronisation',
                            style: TextStyle(
                              color: AppTheme.orange,
                              fontSize: 12,
                            ),
                          ),
                      ],
                    ),
                    trailing: PopupMenuButton<String>(
                      tooltip: tr('Actions'),
                      onSelected: (action) {
                        if (action == 'view') _showProject(project);
                        if (action == 'edit') _openForm(project);
                        if (action == 'admin') _createAdmin(project);
                        if (action == 'medical') {
                          _openMedicalConfiguration(project);
                        }
                        if (action == 'archive') _changeArchiveState(project);
                      },
                      itemBuilder: (_) => [
                        const PopupMenuItem(value: 'view', child: Text('Voir')),
                        if (!_archived && _canManage)
                          const PopupMenuItem(
                            value: 'edit',
                            child: Text('Modifier'),
                          ),
                        if (_mayCreateAdmin)
                          PopupMenuItem(
                            value: 'admin',
                            child: Text(tr('Créer un Admin Projet')),
                          ),
                        if (!_archived && _canManage)
                          const PopupMenuItem(
                            value: 'medical',
                            child: Text('Configuration médicale'),
                          ),
                        if (_canManage)
                          PopupMenuItem(
                            value: 'archive',
                            child: Text(_archived ? 'Restaurer' : 'Archiver'),
                          ),
                      ],
                    ),
                    onTap: () => _showProject(project),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
    if (widget.embedded) return content;
    return Scaffold(
      appBar: AppBar(
        title: Text(_projectMode ? 'Mon projet' : 'Configuration des projets'),
      ),
      floatingActionButton: _archived || !_canManage
          ? null
          : AppFab(
              onPressed: _loading ? null : _openForm,
              tooltip: tr('Ajouter un projet'),
            ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Text(
              _projectMode ? 'Mon projet' : 'Configuration des projets',
              style: TextStyle(fontSize: 23, fontWeight: FontWeight.w800),
            ),
            Text(
              'Gérez les projets de votre coordination.',
              style: TextStyle(color: AppTheme.muted),
            ),
            const SizedBox(height: 16),
            AppSearchField(
              controller: _search,
              hint: 'Rechercher un projet…',
              options: () => _projects.map((item) => '${item['name']}'),
              source: 'projects',
              onSubmitted: (_) => _load(),
            ),
            const SizedBox(height: 12),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                ChoiceChip(
                  label: const Text('Projets actifs'),
                  selected: !_archived,
                  onSelected: (_) {
                    setState(() => _archived = false);
                    _load();
                  },
                ),
                ChoiceChip(
                  label: const Text('Archives'),
                  selected: _archived,
                  onSelected: (_) {
                    setState(() => _archived = true);
                    _load();
                  },
                ),
                if (!_archived)
                  DropdownButton<String>(
                    value: _status,
                    items: const [
                      DropdownMenuItem(
                        value: '',
                        child: Text('Tous les statuts'),
                      ),
                      DropdownMenuItem(value: 'active', child: Text('Actifs')),
                      DropdownMenuItem(
                        value: 'inactive',
                        child: Text('Inactifs'),
                      ),
                    ],
                    onChanged: (value) {
                      setState(() => _status = value ?? '');
                      _load();
                    },
                  ),
                if (_missions.isNotEmpty && !_coordinationMode)
                  DropdownButton<String>(
                    value: _missionId,
                    items: [
                      const DropdownMenuItem(
                        value: '',
                        child: Text('Toutes les missions'),
                      ),
                      for (final item in _missions)
                        DropdownMenuItem(
                          value: '${item['id']}',
                          child: Text('${item['name']}'),
                        ),
                    ],
                    onChanged: (value) {
                      setState(() => _missionId = value ?? '');
                      _load();
                    },
                  ),
              ],
            ),
            const SizedBox(height: 16),
            if (_loading)
              const Padding(
                padding: EdgeInsets.all(40),
                child: Center(child: CircularProgressIndicator()),
              )
            else if (_error != null)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    children: [
                      Text(_error!),
                      AppButton.text(label: 'Réessayer', onPressed: _load),
                    ],
                  ),
                ),
              )
            else if (_projects.isEmpty)
              AppEmptyState(
                icon: Icons.account_tree_outlined,
                collection: _archived ? 'projects.archived' : 'projects',
                title: _archived ? 'Aucun projet archivé' : 'Aucun projet',
                description: _archived
                    ? 'Les projets archivés apparaîtront ici.'
                    : 'Créez le premier projet depuis une mission autorisée.',
                action: !_archived && _canManage
                    ? AppButton.add(
                        label: 'Créer un projet',
                        onPressed: _openForm,
                      )
                    : null,
              )
            else
              ..._projects.map(
                (project) => Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: Card(
                    child: ListTile(
                      leading: CircleAvatar(
                        backgroundColor: AppTheme.green.withValues(alpha: .1),
                        child: Icon(
                          Icons.account_tree_outlined,
                          color: AppTheme.green,
                        ),
                      ),
                      title: Text(
                        '${project['name']}',
                        style: const TextStyle(fontWeight: FontWeight.w800),
                      ),
                      subtitle: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text('${project['code']}'),
                          ..._adminLines(project),
                          if (project['_sync_status'] == 'pending')
                            Text(
                              'En attente de synchronisation',
                              style: TextStyle(
                                color: AppTheme.orange,
                                fontSize: 12,
                              ),
                            ),
                        ],
                      ),
                      trailing: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          AppIconAction(
                            icon: Icons.visibility_outlined,
                            tooltip: tr('Voir le projet'),
                            color: AppActionColor.green,
                            onPressed: () => _showProject(project),
                          ),
                          const SizedBox(width: 4),
                          if (!_archived && _canManage)
                            AppIconAction(
                              icon: Icons.edit_outlined,
                              tooltip: tr('Modifier le projet'),
                              color: AppActionColor.orange,
                              onPressed: () => _openForm(project),
                            ),
                          if (!_archived && _canManage) ...[
                            const SizedBox(width: 4),
                            AppIconAction(
                              icon: Icons.medical_services_outlined,
                              tooltip: tr('Configuration médicale'),
                              color: AppActionColor.green,
                              onPressed: () =>
                                  _openMedicalConfiguration(project),
                            ),
                          ],
                          const SizedBox(width: 4),
                          if (_canManage)
                            AppIconAction(
                              icon: _archived
                                  ? Icons.restore_rounded
                                  : Icons.archive_outlined,
                              tooltip: _archived
                                  ? tr('Restaurer le projet')
                                  : tr('Archiver le projet'),
                              color: _archived
                                  ? AppActionColor.green
                                  : AppActionColor.red,
                              onPressed: () => _changeArchiveState(project),
                            ),
                        ],
                      ),
                      onTap: _archived
                          ? () => _showProject(project)
                          : () => context.push(
                              '/organizations/$_organizationId/projects/${project['id']}/funding',
                              extra: '${project['name']}',
                            ),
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

/// La case où l'on choisit une date.
class _DateField extends StatelessWidget {
  const _DateField({
    required this.label,
    required this.value,
    required this.onChanged,
    this.firstDate,
  });

  final String label;
  final DateTime? value;
  final DateTime? firstDate;
  final ValueChanged<DateTime?> onChanged;

  @override
  Widget build(BuildContext context) => InkWell(
    borderRadius: BorderRadius.circular(12),
    onTap: () async {
      final selected = await showDatePicker(
        context: context,
        initialDate: value ?? firstDate ?? DateTime.now(),
        firstDate: firstDate ?? DateTime(2000),
        lastDate: DateTime(2100),
      );
      if (selected != null) onChanged(selected);
    },
    child: InputDecorator(
      decoration: InputDecoration(
        labelText: label,
        suffixIcon: value == null
            ? const Icon(Icons.calendar_today_outlined)
            : IconButton(
                tooltip: tr('Effacer'),
                onPressed: () => onChanged(null),
                icon: const Icon(Icons.close_rounded),
              ),
      ),
      child: Text(
        value == null
            ? 'Non renseignée'
            : '${value!.day.toString().padLeft(2, '0')}/'
                  '${value!.month.toString().padLeft(2, '0')}/${value!.year}',
      ),
    ),
  );
}
