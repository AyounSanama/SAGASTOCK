import 'dart:async';
import 'dart:convert';
import 'package:dio/dio.dart';
import '../../../core/widgets/app_tab.dart';
import '../../../core/localization/material.dart';

import '../../../core/data/never_loaded.dart';
import '../../../core/security/form_fields.dart';
import '../../../core/security/account_fields.dart';
import '../../../core/config/app_config.dart';
import 'package:image_picker/image_picker.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import 'dart:typed_data';
import '../../../core/files/photo_vault.dart';
import '../../../core/access/application_access.dart';
import '../../../core/access/session_scope.dart';
import '../../../core/sync/refresh_after_sync.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_pagination.dart';
import '../../../core/widgets/refusal_message.dart';
import '../../../core/widgets/app_date_field.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../../core/widgets/app_navigation_drawer.dart';
import '../data/clinical_supply_service.dart';
import '../data/dispensation_draft.dart';
import '../data/dispensation_return.dart';
import '../data/patient_identity.dart';
import 'dispensation_return_form.dart';
import 'patient_identity_fields.dart';
import 'prescription_photo_page.dart';
import '../../stocks/presentation/stocks_page.dart' show frenchQuantity;
import '../../auth/data/auth_service.dart';
import '../../../core/widgets/app_select_field.dart';
import '../../../core/localization/app_texts.dart';

/// La page des patients, ordonnances et remises.
class ClinicalSupplyPage extends StatefulWidget {
  const ClinicalSupplyPage({super.key, this.initialTab = 0, this.service});
  final int initialTab;

  /// Un faux service pour les tests ; sinon, le vrai.
  final ClinicalSupplyService? service;
  @override
  State<ClinicalSupplyPage> createState() => _ClinicalSupplyPageState();
}

/// Ce que « ClinicalSupplyPage » retient pendant qu'on s'en sert.
class _ClinicalSupplyPageState extends State<ClinicalSupplyPage>
    with SingleTickerProviderStateMixin, RefreshAfterSync {
  late final service = widget.service ?? ClinicalSupplyService();
  late final TabController tabs;
  List<Map<String, dynamic>> patients = [],
      prescriptions = [],
      dispensations = [];
  String? organizationId;

  /// La personne connectée (pour savoir ce qu'elle a le droit de créer).
  Map<String, dynamic>? user;
  bool loading = true;
  String? error;
  int pending = 0;
  @override
  void initState() {
    super.initState();
    tabs = TabController(
      length: 3,
      vsync: this,
      initialIndex: widget.initialTab,
    );
    // Le bouton « Ajouter » change selon l'onglet : on redessine.
    tabs.addListener(() {
      if (!tabs.indexIsChanging && mounted) setState(() {});
    });
    // Ce qui attendait est parti : la page se met à jour, sans roue qui tourne.
    refreshAfterSync(service.waiting(), () => _load(spinner: false));
    _init();
  }

  @override
  void dispose() {
    tabs.dispose();
    super.dispose();
  }

  /// Prépare l'écran.
  Future<void> _init() async {
    try {
      user = await AuthService().cachedUser();
      organizationId = SessionScope.organizationId(user);
      if (organizationId!.isEmpty) {
        throw StateError('missing organization scope');
      }
      await _load();
      // Une remise était en cours quand Android a fermé l'application
      // (pendant la photo) : on la rouvre tout de suite.
      final draft = await DispensationDraft().read();
      if (draft != null &&
          draft['organization_id'] == organizationId &&
          _canAdd(2)) {
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (mounted) addDispensationFlow();
        });
      } else if (draft != null) {
        // Remise d'une autre organisation, ou sans le droit : on l'oublie,
        // sinon l'accueil renverrait ici à chaque fois.
        await DispensationDraft().clear();
      }
    } catch (_) {
      error = 'Chargement impossible.';
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load({bool spinner = true}) async {
    if (organizationId == null) return;
    if (mounted && spinner) setState(() => loading = true);
    try {
      final v = await Future.wait([
        service.patients(organizationId!),
        service.prescriptions(organizationId!),
        service.dispensations(organizationId!),
        service.pendingCount(),
      ]);
      patients = v[0] as List<Map<String, dynamic>>;
      prescriptions = v[1] as List<Map<String, dynamic>>;
      dispensations = v[2] as List<Map<String, dynamic>>;
      pending = v[3] as int;
      error = null;
    } on DioException catch (e) {
      error = e.response?.statusCode == 403
          ? 'Accès non autorisé.'
          : 'Mode hors connexion : données locales affichées.';
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  /// Montre un petit message.
  void message(String text) {
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text)));
    }
  }

  /// Une phrase simple pour cette erreur.
  String apiError(DioException e) => apiErrorText(e);

  /// Fait l'action, ou la met en attente.
  Future<void> execute(
    Future<Object?> Function() action,
    String success,
  ) async {
    try {
      final result = await action();
      message(
        result == false
            ? 'Action conservée hors connexion et à synchroniser.'
            : success,
      );
      await _load();
    } on DioException catch (e) {
      message(apiError(e));
    }
  }

  /// Ouvre la validation d'une ordonnance.
  Future<void> validateClinical(Map<String, dynamic> prescription) async {
    final data = await showAppFormSheet<Map<String, dynamic>>(
      context: context,
      title: 'Validation clinique',
      description:
          'Contrôlez le protocole, la posologie, les allergies et les contre-indications.',
      builder: (_) => const ClinicalValidationForm(),
    );
    if (data != null && organizationId != null) {
      await execute(
        () => service.validatePrescription(
          organizationId!,
          '${prescription['id']}',
          data,
        ),
        data['decision'] == 'reject'
            ? 'Ordonnance rejetée.'
            : 'Ordonnance validée cliniquement.',
      );
    }
  }

  /// Dit si la personne peut créer ce que montre cet onglet.
  bool _canAdd(int tab) => ApplicationAccess.allows(user, switch (tab) {
    0 => 'patients.manage',
    1 => 'prescriptions.manage',
    _ => 'dispensations.manage',
  });

  /// Ouvre le formulaire d'un patient.
  Future<void> addPatient() async {
    if (organizationId == null) return;
    Map<String, dynamic>? previous;
    String? serverError;
    // On rouvre le formulaire tant que le serveur refuse, avec la saisie et son
    // message : avant, tout était perdu sans explication (vu le 22/12/2026).
    while (true) {
      if (!mounted) return;
      final typed = previous, errorText = serverError;
      final data = await showAppFormSheet<Map<String, dynamic>>(
        context: context,
        title: 'Nouveau patient',
        description: 'Créez un dossier patient rattaché à cette organisation.',
        builder: (_) => PatientForm(initial: typed, serverError: errorText),
      );
      if (data == null) return;
      final form = jsonCopy(data);
      try {
        final synced = await service.createPatient(organizationId!, data);
        message(
          synced == false
              ? 'Action conservée hors connexion et à synchroniser.'
              : 'Patient enregistré.',
        );
        await _load();
        return;
      } on DioException catch (e) {
        previous = form;
        serverError = apiErrorText(e);
      } catch (_) {
        previous = form;
        serverError = 'Enregistrement impossible. Réessayez.';
      }
    }
  }

  /// Reprend des boîtes remises. Refusé par le serveur : le formulaire se
  /// rouvre avec la saisie et la raison.
  Future<void> returnBoxes(Map<String, dynamic> dispensation) async {
    Map<String, dynamic>? previous;
    String? serverError;
    while (true) {
      if (!mounted || organizationId == null) return;
      final typed = previous, errorText = serverError;
      final data = await showAppFormSheet<Map<String, dynamic>>(
        context: context,
        title: 'Retour de médicaments',
        description: '${dispensation['reference']}',
        builder: (_) => DispensationReturnForm(
          dispensation: dispensation,
          initial: typed,
          serverError: errorText,
        ),
      );
      if (data == null) return;
      try {
        final synced = await service.returnDispensation(
          organizationId!,
          '${dispensation['id']}',
          data,
        );
        message(
          !synced
              ? 'Action conservée hors connexion et à synchroniser.'
              : (data['items'] as List).first['condition'] == 'doubtful'
              ? 'Retour enregistré. Les boîtes sont en quarantaine.'
              : 'Retour enregistré. Les boîtes reviennent dans le stock.',
        );
        await _load();
        return;
      } on DioException catch (e) {
        previous = data;
        serverError = apiErrorText(e);
      } catch (_) {
        previous = data;
        serverError = 'Enregistrement impossible. Réessayez.';
      }
    }
  }

  /// Complète une ancienne fiche : le sexe et l'âge qui manquent.
  Future<void> completePatient(Map<String, dynamic> patient) async {
    Map<String, dynamic>? previous;
    String? serverError;
    while (true) {
      if (!mounted || organizationId == null) return;
      final typed = previous, errorText = serverError;
      final data = await showAppFormSheet<Map<String, dynamic>>(
        context: context,
        title: 'Compléter une fiche',
        description: '${patient['last_name']} ${patient['first_name']}',
        builder: (_) => CompletePatientForm(
          patient: patient,
          initial: typed,
          serverError: errorText,
        ),
      );
      if (data == null) return;
      try {
        final synced = await service.completePatient(
          organizationId!,
          '${patient['id']}',
          data,
        );
        message(
          synced
              ? 'Fiche du patient complétée.'
              : 'Action conservée hors connexion et à synchroniser.',
        );
        await _load();
        return;
      } on DioException catch (e) {
        previous = data;
        serverError = apiErrorText(e);
      }
    }
  }

  /// La deuxième ligne d'un patient : son sexe, son âge et son code.
  String patientLine(Map<String, dynamic> p) {
    final incomplete = PatientIdentity.isIncomplete(p);
    final sex = switch (p['sex']) {
      'female' => 'Féminin',
      'male' => 'Masculin',
      _ => 'Autre',
    };
    return [
      '${p['code']}',
      if (incomplete)
        tr('À compléter')
      else
        '${tr(sex)}, ${tr(PatientIdentity.ageText(p['date_of_birth']))}'
            '${p['date_of_birth_estimated'] == true ? ' ${tr('(environ)')}' : ''}',
      if (p['offline_pending'] == true)
        tr('En attente d’envoi')
      else
        '${p['phone'] ?? tr('Sans téléphone')}',
    ].join(' · ');
  }

  /// Ouvre le formulaire d'une ordonnance.
  Future<void> addPrescription() async {
    if (organizationId == null) return;
    try {
      final options = await service.options(organizationId!);
      Map<String, dynamic>? previous;
      String? serverError;
      // Comme pour le patient : si le serveur refuse, on rouvre la fenêtre avec
      // la saisie et son message, au lieu de tout perdre.
      while (true) {
        if (!mounted) return;
        final typed = previous, errorText = serverError;
        final data = await showAppFormSheet<Map<String, dynamic>>(
          context: context,
          title: 'Nouvelle ordonnance',
          description:
              'Renseignez le patient, le prescripteur et le traitement.',
          builder: (_) => PrescriptionForm(
            options: options,
            initial: typed,
            serverError: errorText,
          ),
        );
        if (data == null) return;
        final form = jsonCopy(data);
        try {
          final synced = await service.createPrescription(
            organizationId!,
            data,
          );
          message(
            synced == false
                ? 'Action conservée hors connexion et à synchroniser.'
                : 'Ordonnance enregistrée.',
          );
          await _load();
          return;
        } on DioException catch (e) {
          previous = form;
          serverError = apiErrorText(e);
        }
      }
    } on DioException catch (e) {
      message(apiError(e));
    }
  }

  /// Ouvre la remise de médicaments.
  Future<void> addDispensationFlow() async {
    if (organizationId == null) return;
    final completed = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => NewDispensationFlowPage(
          organizationId: organizationId!,
          service: service,
        ),
      ),
    );
    if (completed == true) await _load();
  }

  @override
  Widget build(BuildContext c) => Scaffold(
    drawer: AppNavigationDrawer.forPage(context),
    appBar: AppBar(
      title: const Text('Patients et dispensation'),
      bottom: TabBar(
        controller: tabs,
        tabs: const [
          AppTab('Patients'),
          AppTab('Ordonnances'),
          AppTab('Dispensations'),
        ],
      ),
    ),
    // « Ajouter » n'apparaît que si la personne a le droit de créer ce que
    // montre l'onglet (ex. : l'Utilisateur du Site ne crée pas de patient).
    floatingActionButton: !_canAdd(tabs.index)
        ? null
        : AppFab(
            tooltip: tr('Ajouter'),
            onPressed: organizationId == null
                ? null
                : () => switch (tabs.index) {
                    0 => addPatient(),
                    1 => addPrescription(),
                    _ => addDispensationFlow(),
                  },
          ),
    body: Column(
      children: [
        if (pending > 0)
          Container(
            margin: const EdgeInsets.symmetric(horizontal: 16),
            padding: const EdgeInsets.all(10),
            decoration: BoxDecoration(
              color: AppTheme.orangeSoft,
              borderRadius: BorderRadius.circular(12),
            ),
            child: Text(
              // Patients, ordonnances ou remises : on parle d'« action(s) ».
              '$pending action(s) en attente de synchronisation',
            ),
          ),
        if (error != null)
          Padding(
            padding: const EdgeInsets.all(8),
            child: Text(error!, style: TextStyle(color: AppTheme.red)),
          ),
        Expanded(
          child: loading
              ? const Center(child: CircularProgressIndicator())
              : TabBarView(
                  controller: tabs,
                  children: [
                    listPatients(),
                    listPrescriptions(),
                    listDispensations(),
                  ],
                ),
        ),
      ],
    ),
  );

  /// Ce qu'on montre quand il n'y a rien.
  Widget empty(String text, String collection, IconData icon) => ListView(
    children: [
      const SizedBox(height: 80),
      Icon(icon, size: 52, color: AppTheme.muted),
      const SizedBox(height: 12),
      Padding(
        padding: const EdgeInsets.symmetric(horizontal: 24),
        child: Text(
          NeverLoaded.text(collection, text),
          textAlign: TextAlign.center,
        ),
      ),
    ],
  );

  /// La liste des patients.
  Widget listPatients() => patients.isEmpty
      ? empty(
          'Aucun patient',
          'offline_patients_$organizationId',
          Icons.people_outline,
        )
      : RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              AppPagedList(
                name: 'patients-$organizationId',
                items: patients,
                builder: (p) {
                  return Card(
                    // Un peu d'air entre deux cartes.
                    margin: const EdgeInsets.only(bottom: 10),
                    child: ListTile(
                      leading: CircleAvatar(
                        backgroundColor: AppTheme.orangeSoft,
                        child: Icon(
                          Icons.person_outline,
                          color: AppTheme.orange,
                        ),
                      ),
                      title: Text(
                        '${p['last_name']} ${p['first_name']}',
                        style: const TextStyle(fontWeight: FontWeight.w800),
                      ),
                      subtitle: Text(patientLine(p)),
                      trailing: PatientIdentity.isIncomplete(p) && _canAdd(0)
                          ? AppButton.text(
                              label: 'Compléter',
                              onPressed: () => completePatient(p),
                            )
                          : null,
                    ),
                  );
                },
              ),
            ],
          ),
        );

  /// La liste des ordonnances.
  Widget listPrescriptions() => prescriptions.isEmpty
      ? empty(
          'Aucune ordonnance',
          'offline_prescriptions_$organizationId',
          Icons.description_outlined,
        )
      : RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              AppPagedList(
                name: 'prescriptions-$organizationId',
                items: prescriptions,
                builder: (p) {
                  final draft = p['status'] == 'draft';
                  final photo = _photoButton(p, given: false);
                  return Card(
                    // Un peu d'air entre deux cartes.
                    margin: const EdgeInsets.only(bottom: 10),
                    child: Padding(
                      padding: const EdgeInsets.all(14),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          // L'état passe dessous quand la place manque.
                          Wrap(
                            alignment: WrapAlignment.spaceBetween,
                            crossAxisAlignment: WrapCrossAlignment.center,
                            spacing: 8,
                            runSpacing: 4,
                            children: [
                              Text(
                                '${p['reference']}',
                                style: const TextStyle(
                                  fontWeight: FontWeight.w900,
                                ),
                              ),
                              Status('${p['status']}'),
                            ],
                          ),
                          Text(
                            '${p['patient']?['last_name'] ?? ''} ${p['patient']?['first_name'] ?? ''}',
                          ),
                          Text(
                            '${(p['items'] as List? ?? []).length} produit(s) · ${p['prescriber_name']}',
                            style: TextStyle(color: AppTheme.muted),
                          ),
                          if (photo != null) ...[
                            const SizedBox(height: 10),
                            photo,
                          ],
                          if (draft && AppConfig.clinicalValidation) ...[
                            const SizedBox(height: 10),
                            AppButton.validate(
                              label: 'Valider l’ordonnance',
                              expanded: true,
                              compact: true,
                              onPressed: () => validateClinical(p),
                            ),
                          ],
                        ],
                      ),
                    ),
                  );
                },
              ),
            ],
          ),
        );

  /// Le bouton « Voir l'ordonnance », ou rien : pas de photo, ou pas le droit.
  Widget? _photoButton(Map<String, dynamic>? paper, {required bool given}) {
    final start = given ? 'prescription_attachment_' : 'attachment_';
    final kind = given ? 'dispensations' : 'prescriptions';
    final type = paper?['${start}mime_type'];
    // Comme sur le serveur : seulement les personnes de la FOSA.
    if (type == null ||
        !['site_admin', 'site_user'].contains(user?['role']) ||
        !ApplicationAccess.allows(user, '$kind.view')) {
      return null;
    }
    final patient = paper!['patient'] as Map?;
    final taken = DateTime.tryParse('${paper['${start}captured_at']}');
    return AppButton.view(
      label: 'Voir l’ordonnance',
      compact: true,
      onPressed: () => Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => PrescriptionPhotoPage(
            reference: '${paper['reference']}',
            info: [
              if (patient != null)
                '${patient['last_name'] ?? ''} ${patient['first_name'] ?? ''}'
                    .trim(),
              if (taken != null) frenchDateText(taken),
            ].join(' · '),
            isPdf: type == 'application/pdf',
            load: () => service.photo(organizationId!, kind, '${paper['id']}'),
          ),
        ),
      ),
    );
  }

  /// La liste des remises.
  Widget listDispensations() => dispensations.isEmpty
      ? empty(
          'Aucune dispensation',
          'offline_dispensations_$organizationId',
          Icons.local_pharmacy_outlined,
        )
      : RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            // De la place en bas : le bouton « + » ne cache pas la dernière carte.
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
            children: [
              AppPagedList(
                name: 'dispensations-$organizationId',
                items: dispensations,
                builder: (d) {
                  final (state, color, surface) = dispensationState(
                    d['status'],
                  );
                  // La photo de la remise, sinon celle de son ordonnance.
                  final linked = d['prescription'] as Map?;
                  final photo =
                      _photoButton(d, given: true) ??
                      _photoButton(
                        linked == null
                            ? null
                            : {...linked, 'patient': d['patient']},
                        given: false,
                      );
                  return Card(
                    // Un peu d'air entre deux cartes.
                    margin: const EdgeInsets.only(bottom: 10),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        ListTile(
                          leading: CircleAvatar(
                            backgroundColor: surface,
                            child: Icon(
                              Icons.medication_outlined,
                              color: color,
                            ),
                          ),
                          title: Text(
                            '${d['reference']}',
                            style: const TextStyle(fontWeight: FontWeight.w800),
                          ),
                          subtitle: Text(
                            '${d['patient']?['last_name'] ?? ''} · ${(d['items'] as List? ?? []).length} lot(s)',
                          ),
                          // Une couleur et un mot par état, au lieu d'une coche partout.
                          trailing: Text(
                            state,
                            style: TextStyle(
                              color: color,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                        if (d['offline_pending'] == true)
                          Padding(
                            padding: const EdgeInsets.only(
                              left: 72,
                              bottom: 10,
                            ),
                            child: Text(
                              'En attente de synchronisation',
                              style: TextStyle(color: AppColors.infoText),
                            ),
                          ),
                        if (photo != null)
                          Padding(
                            padding: const EdgeInsets.only(
                              left: 72,
                              bottom: 10,
                            ),
                            child: photo,
                          ),
                        // Plus rien à rendre, ou pas le droit : pas de bouton.
                        if (_canAdd(2) && returnableItems(d).isNotEmpty)
                          Align(
                            // À gauche : le bouton « + » est à droite.
                            alignment: Alignment.centerLeft,
                            child: Padding(
                              padding: const EdgeInsets.only(left: 60),
                              child: AppButton.text(
                                label: 'Retour de boîtes',
                                onPressed: () => returnBoxes(d),
                              ),
                            ),
                          ),
                      ],
                    ),
                  );
                },
              ),
            ],
          ),
        );
}

/// L'état d'une remise : son nom, sa couleur et son fond.
(String, Color, Color) dispensationState(Object? status) => switch ('$status') {
  'partial' => ('Partielle', AppColors.infoText, AppColors.infoSurface),
  'stockout' => ('Rupture', AppColors.dangerText, AppColors.dangerSurface),
  'returned' => ('Retournée', AppColors.textMuted, AppColors.disabledSurface),
  'partially_returned' => (
    'Retour partiel',
    AppColors.textMuted,
    AppColors.disabledSurface,
  ),
  _ => ('Délivrée', AppColors.successText, AppColors.successSurface),
};

/// Remettre des médicaments, étape par étape.
class NewDispensationFlowPage extends StatefulWidget {
  const NewDispensationFlowPage({
    super.key,
    required this.organizationId,
    required this.service,
    this.picker,
    this.vault,
  });

  final String organizationId;
  final ClinicalSupplyService service;

  /// Seulement pour les tests : un faux appareil photo et un faux rangement.
  final ImagePicker? picker;
  final PhotoVault? vault;

  @override
  State<NewDispensationFlowPage> createState() =>
      _NewDispensationFlowPageState();
}

/// Ce que « NewDispensationFlowPage » retient pendant qu'on s'en sert.
class _NewDispensationFlowPageState extends State<NewDispensationFlowPage> {
  /// Le poids le plus grand que le serveur accepte : 5 Mo.
  static const _maxPhotoBytes = 5 * 1024 * 1024;

  final _pages = PageController();
  late final _picker = widget.picker ?? ImagePicker();
  late final _vault = widget.vault ?? PhotoVault();

  /// La remise gardée pendant la photo (voir « DispensationDraft »).
  final _draft = DispensationDraft();
  final _quantity = TextEditingController();
  Map<String, List<Map<String, dynamic>>> _options = const {};
  final List<Map<String, dynamic>> _items = [];
  int _step = 0;
  bool _loading = true;
  bool _submitting = false;
  String? _patientId;
  String? _siteId;
  String? _productId;

  /// Le numéro de la photo, rangée dans la base chiffrée.
  String? _photoId;

  /// Vrai quand la remise est partie ou mise en attente : la photo lui
  /// appartient, on n'y touche plus.
  bool _photoUsed = false;
  Uint8List? _attachmentPreview;

  /// Vrai si la photo vient de la galerie : on rappelle d'effacer l'original.
  bool _photoImported = false;

  /// Vrai si la personne peut créer un patient (pas l'Utilisateur du Site).
  bool _canCreatePatient = false;

  @override
  void initState() {
    super.initState();
    _load();
    AuthService().cachedUser().then((user) {
      if (mounted) {
        setState(
          () => _canCreatePatient = ApplicationAccess.allows(
            user,
            'patients.manage',
          ),
        );
      }
    });
  }

  @override
  void dispose() {
    // Remise abandonnée : sa photo ne reste pas sur le téléphone.
    final photo = _photoId;
    if (photo != null && !_photoUsed) unawaited(_vault.forget(photo));
    _pages.dispose();
    _quantity.dispose();
    super.dispose();
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load() async {
    try {
      final options = await widget.service.options(widget.organizationId);
      if (!mounted) return;
      setState(() {
        _options = options;
        if (options['sites']?.length == 1) {
          _siteId = '${options['sites']!.first['id']}';
        }
      });
      await _resumeAfterRestart();
    } catch (_) {
      _notice('Impossible de charger les données de la formation sanitaire.');
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Un message d'information.
  void _notice(String message) {
    if (!mounted) return;
    ScaffoldMessenger.of(
      context,
    ).showSnackBar(SnackBar(content: Text(message)));
  }

  /// Dit si l'étape est finie.
  bool _stepComplete(int step) => switch (step) {
    0 => _patientId != null && _siteId != null,
    1 => _photoId != null,
    2 => _items.isNotEmpty,
    _ => true,
  };

  /// Change d'étape.
  Future<void> _go(int target) async {
    final firstIncomplete = target > _step
        ? [
            for (var step = _step; step < target; step++) step,
          ].where((step) => !_stepComplete(step)).firstOrNull
        : null;
    if (firstIncomplete != null) {
      _notice(switch (firstIncomplete) {
        0 => 'Sélectionnez un patient et une formation sanitaire.',
        1 => 'Photographiez ou importez l’ordonnance.',
        _ => 'Ajoutez au moins un produit à dispenser.',
      });
      await _pages.animateToPage(
        firstIncomplete,
        duration: const Duration(milliseconds: 220),
        curve: Curves.easeOut,
      );
      if (mounted) setState(() => _step = firstIncomplete);
      return;
    }
    setState(() => _step = target);
    await _pages.animateToPage(
      target,
      duration: const Duration(milliseconds: 240),
      curve: Curves.easeOutCubic,
    );
  }

  /// Reprend la remise si Android a fermé PharmaCare pendant la photo :
  /// on remet le patient et le site, on récupère la photo, et on revient à
  /// l'étape « Ordonnance ».
  Future<void> _resumeAfterRestart() async {
    final draft = await _draft.read();
    if (draft == null || draft['organization_id'] != widget.organizationId) {
      return;
    }
    await _draft.clear();
    XFile? photo;
    try {
      final lost = await _picker.retrieveLostData();
      photo = lost.file;
    } catch (_) {
      // Pas de photo à récupérer (ou téléphone qui ne le permet pas).
    }
    String? known(String list, Object? id) =>
        (_options[list] ?? const []).any((row) => '${row['id']}' == '$id')
        ? '$id'
        : null;
    final preview = photo == null ? null : await photo.readAsBytes();
    final photoId = photo == null ? null : await _vault.keep(photo);
    if (!mounted) return;
    setState(() {
      _siteId = known('sites', draft['site_id']) ?? _siteId;
      _patientId = known('patients', draft['patient_id']) ?? _patientId;
      if (photoId != null) {
        _photoId = photoId;
        _attachmentPreview = preview;
        _photoImported = draft['imported'] == true;
      }
    });
    if (_patientId == null || _siteId == null) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted || !_pages.hasClients) return;
      _pages.jumpToPage(1);
      setState(() => _step = 1);
    });
    _notice(
      photoId != null
          ? 'Photo récupérée : la remise reprend où elle en était.'
          : 'La remise reprend : reprenez la photo de l’ordonnance.',
    );
  }

  /// Prend une photo de l'ordonnance, ou en importe une de la galerie.
  Future<void> _choosePhoto(ImageSource source) async {
    final imported = source == ImageSource.gallery;
    // Android peut fermer PharmaCare pendant la photo : on garde d'abord
    // la remise en cours pour pouvoir la reprendre.
    await _draft.save(
      organizationId: widget.organizationId,
      siteId: _siteId,
      patientId: _patientId,
      imported: imported,
    );
    try {
      // 1 600 points et qualité 70 % : lisible, et environ trois fois plus
      // légère qu'avant.
      final selected = await _picker.pickImage(
        source: source,
        imageQuality: 70,
        maxWidth: 1600,
      );
      await _draft.clear();
      if (selected == null) return;
      final preview = await selected.readAsBytes();
      // Une image importée peut ne pas convenir : on le dit tout de suite,
      // sinon le serveur la refuserait bien plus tard.
      final problem = preview.length > _maxPhotoBytes
          ? 'Cette photo est trop lourde : 5 Mo au plus.'
          : _isJpegOrPng(preview)
          ? null
          : 'Cette image ne peut pas être lue. Choisissez une photo JPG ou PNG.';
      if (problem != null) {
        await _vault.discard(selected);
        _notice(problem);
        return;
      }
      final photoId = await _vault.keep(selected);
      if (!mounted) {
        await _vault.forget(photoId);
        return;
      }
      final previous = _photoId;
      setState(() {
        _photoId = photoId;
        _attachmentPreview = preview;
        _photoImported = imported;
      });
      if (previous != null) await _vault.forget(previous);
    } catch (_) {
      await _draft.clear();
      _notice(
        imported
            ? 'La photo n’a pas pu être importée. Réessayez.'
            : 'La photo n’a pas pu être prise. Réessayez.',
      );
    }
  }

  /// Une photo JPG commence par FF D8, une image PNG par 89 50.
  bool _isJpegOrPng(Uint8List bytes) =>
      bytes.length > 2 &&
      ((bytes[0] == 0xFF && bytes[1] == 0xD8) ||
          (bytes[0] == 0x89 && bytes[1] == 0x50));

  /// Crée un patient sans quitter la remise.
  Future<void> _createPatient() async {
    Map<String, dynamic>? previous;
    String? serverError;
    late Map<String, dynamic> data;
    late bool saved;
    // On rouvre le formulaire tant que le serveur refuse (ex. : code déjà pris),
    // avec ce que la personne avait écrit et le message du serveur.
    while (true) {
      if (!mounted) return;
      final typed = previous, errorText = serverError;
      final answer = await showAppFormSheet<Map<String, dynamic>>(
        context: context,
        title: 'Nouveau patient',
        description: 'Créez le dossier dans votre formation sanitaire.',
        builder: (_) => PatientForm(initial: typed, serverError: errorText),
      );
      if (answer == null) return;
      data = answer;
      // Copie gardée avant l'envoi (l'envoi ajoute un identifiant).
      final form = Map<String, dynamic>.from(data);
      data['site_id'] = _siteId;
      try {
        saved = await widget.service.createPatient(widget.organizationId, data);
        break;
      } on DioException catch (e) {
        previous = form;
        serverError = apiErrorText(e);
      }
    }
    if (!mounted) return;
    if (!saved) {
      final localPatient = Map<String, dynamic>.from(data)
        ..['is_active'] = true
        ..['offline_pending'] = true;
      setState(() {
        _options = {
          ..._options,
          'patients': [...?_options['patients'], localPatient],
        };
        _patientId = '${data['id']}';
      });
      _notice(
        'Patient conservé hors connexion. Vous pouvez poursuivre la dispensation.',
      );
      return;
    }
    await _load();
    final match = _options['patients']?.where(
      (patient) => patient['client_reference'] == data['client_reference'],
    );
    if (match != null && match.isNotEmpty && mounted) {
      setState(() => _patientId = '${match.first['id']}');
    }
  }

  /// Ajoute un produit.
  void _addProduct() {
    final problem = _productId == null
        ? 'Sélectionnez un produit.'
        : FormFields.number(_quantity.text);
    if (problem != null) {
      _notice(problem);
      return;
    }
    final quantity = FormFields.parse(_quantity.text)!;
    final product = _options['products']!.firstWhere(
      (value) => '${value['id']}' == _productId,
    );
    setState(() {
      _items.add({
        'product_id': _productId,
        'quantity': quantity,
        'name': product['name'],
      });
      _productId = null;
      _quantity.clear();
    });
  }

  /// Ajoute un produit avec la caméra.
  Future<void> _scanProduct() async {
    final code = await Navigator.of(context).push<String>(
      MaterialPageRoute(builder: (_) => const _ProductBarcodeScannerPage()),
    );
    if (code == null || !mounted) return;

    final products = _options['products'] ?? const [];
    Map<String, dynamic>? matched;
    for (final product in products) {
      final primaryCode = '${product['code'] ?? ''}'.trim();
      final codes = (product['codes'] as List<dynamic>? ?? const [])
          .whereType<Map>()
          .map((value) => '${value['value'] ?? ''}'.trim());
      if (primaryCode == code || codes.contains(code)) {
        matched = product;
        break;
      }
    }

    if (matched == null) {
      _notice(
        'Ce code-barres ne correspond à aucun produit autorisé pour ce projet.',
      );
      return;
    }
    setState(() => _productId = '${matched!['id']}');
    _notice('${matched['name']} sélectionné.');
  }

  /// Vérifie, puis envoie.
  Future<void> _submit() async {
    if (!_stepComplete(2) || _submitting) return;
    setState(() => _submitting = true);
    try {
      final online = await widget.service.dispense(widget.organizationId, {
        'reference': 'DIS-${DateTime.now().millisecondsSinceEpoch}',
        'patient_id': _patientId,
        'site_id': _siteId,
        'dispensed_at': DateTime.now().toUtc().toIso8601String(),
        'allow_partial': false,
        '_attachment_id': _photoId,
        '_attachment_name': 'ordonnance.jpg',
        'items': _items
            .map(
              (item) => {
                'product_id': item['product_id'],
                'quantity': item['quantity'],
              },
            )
            .toList(),
      });
      _photoUsed = true;
      if (!mounted) return;
      _notice(
        online
            ? 'Dispensation enregistrée avec succès.'
            : 'Dispensation sécurisée hors connexion, en attente de synchronisation.',
      );
      Navigator.pop(context, true);
    } on DioException catch (error) {
      final response = error.response?.data;
      if (mounted) {
        showRefusal(
          context,
          response is Map && response['message'] != null
              ? '${response['message']}'
              : 'La dispensation n’a pas pu être enregistrée.',
        );
      }
    } catch (_) {
      // Autre souci (ex. : photo illisible) : on le dit au lieu de ne rien
      // faire.
      _notice('La dispensation n’a pas pu être enregistrée. Réessayez.');
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Nouvelle dispensation')),
    body: _loading
        ? const Center(child: CircularProgressIndicator())
        : Column(
            children: [
              _WorkflowSteps(step: _step, onTap: _go),
              Expanded(
                child: PageView(
                  controller: _pages,
                  onPageChanged: (target) {
                    if (target > _step && !_stepComplete(_step)) {
                      _go(_step);
                    } else {
                      setState(() => _step = target);
                    }
                  },
                  children: [
                    _patientStep(),
                    _prescriptionStep(),
                    _productsStep(),
                    _summaryStep(),
                  ],
                ),
              ),
              SafeArea(
                top: false,
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Row(
                    children: [
                      if (_step > 0)
                        Expanded(
                          child: AppButton.secondary(
                            label: 'Précédent',
                            icon: Icons.arrow_back_rounded,
                            onPressed: () => _go(_step - 1),
                          ),
                        ),
                      if (_step > 0) const SizedBox(width: 12),
                      Expanded(
                        child: _step == 3
                            ? AppButton.validate(
                                label: 'Valider la dispensation',
                                loading: _submitting,
                                onPressed: _submit,
                              )
                            : AppButton.primary(
                                label: 'Continuer',
                                trailingIcon: true,
                                icon: Icons.arrow_forward_rounded,
                                onPressed: () => _go(_step + 1),
                              ),
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ),
  );

  /// L'étape « Patient ».
  Widget _patientStep() => _stepBody(
    'Patient',
    'Recherchez un patient existant ou créez un nouveau dossier.',
    [
      AppSelectField<String>(
        initialValue: _siteId,
        decoration: const InputDecoration(labelText: 'Formation sanitaire'),
        items: (_options['sites'] ?? const [])
            .map(
              (site) => DropdownMenuItem(
                value: '${site['id']}',
                child: Text(
                  '${site['health_facility']?['name'] ?? site['name']}',
                ),
              ),
            )
            .toList(),
        onChanged: (value) => setState(() => _siteId = value),
      ),
      const SizedBox(height: 14),
      AppSelectField<String>(
        initialValue: _patientId,
        decoration: const InputDecoration(labelText: 'Patient'),
        items: (_options['patients'] ?? const [])
            .map(
              (patient) => DropdownMenuItem(
                value: '${patient['id']}',
                child: Text(
                  '${patient['code']} · ${patient['last_name']} ${patient['first_name']}',
                ),
              ),
            )
            .toList(),
        onChanged: (value) => setState(() => _patientId = value),
      ),
      if (_canCreatePatient) ...[
        const SizedBox(height: 14),
        AppButton.add(
          label: 'Nouveau patient',
          expanded: true,
          onPressed: _siteId == null ? null : _createPatient,
        ),
      ],
    ],
  );

  /// L'étape « Ordonnance ».
  Widget _prescriptionStep() => _stepBody(
    'Photo de l’ordonnance',
    'La photo est chiffrée sur ce téléphone, puis effacée après son envoi.',
    [
      Container(
        // Petit tant qu'il est vide : les deux boutons restent visibles.
        height: _attachmentPreview == null ? 170 : 280,
        width: double.infinity,
        decoration: BoxDecoration(
          color: AppTheme.surface,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: AppTheme.border),
        ),
        clipBehavior: Clip.antiAlias,
        child: _attachmentPreview == null
            ? Center(
                child: Icon(
                  Icons.document_scanner_outlined,
                  size: 72,
                  color: AppTheme.muted,
                ),
              )
            : Image.memory(_attachmentPreview!, fit: BoxFit.contain),
      ),
      const SizedBox(height: 14),
      // PharmaCare n'efface que sa copie, jamais la galerie.
      if (_photoId != null && _photoImported)
        const Padding(
          padding: EdgeInsets.only(bottom: 14),
          child: Text(
            'L’original reste dans votre galerie. Pensez à l’effacer.',
          ),
        ),
      if (_photoId == null)
        AppButton.primary(
          label: 'Prendre la photo',
          icon: Icons.camera_alt_outlined,
          expanded: true,
          onPressed: () => _choosePhoto(ImageSource.camera),
        )
      else
        AppButton.secondary(
          label: 'Reprendre la photo',
          icon: Icons.camera_alt_outlined,
          expanded: true,
          onPressed: () => _choosePhoto(ImageSource.camera),
        ),
      const SizedBox(height: 10),
      AppButton.secondary(
        label: _photoId == null
            ? 'Importer une photo'
            : 'Importer une autre photo',
        icon: Icons.photo_library_outlined,
        expanded: true,
        onPressed: () => _choosePhoto(ImageSource.gallery),
      ),
    ],
  );

  /// L'étape « Produits ».
  Widget _productsStep() => _stepBody(
    'Produits à dispenser',
    'Les lots sont choisis tout seuls : le plus proche de sa date sort d’abord.',
    [
      AppButton.secondary(
        label: 'Scanner un code-barres',
        icon: Icons.qr_code_scanner_rounded,
        expanded: true,
        onPressed: _scanProduct,
      ),
      const SizedBox(height: 12),
      AppSelectField<String>(
        initialValue: _productId,
        decoration: const InputDecoration(labelText: 'Produit'),
        items: (_options['products'] ?? const [])
            .map(
              (product) => DropdownMenuItem(
                value: '${product['id']}',
                child: Text('${product['code']} · ${product['name']}'),
              ),
            )
            .toList(),
        onChanged: (value) => setState(() => _productId = value),
      ),
      const SizedBox(height: 12),
      TextField(
        controller: _quantity,
        keyboardType: const TextInputType.numberWithOptions(decimal: true),
        decoration: const InputDecoration(labelText: 'Quantité'),
      ),
      const SizedBox(height: 12),
      AppButton.add(
        label: 'Ajouter le produit',
        expanded: true,
        onPressed: _addProduct,
      ),
      const SizedBox(height: 16),
      ..._items.asMap().entries.map(
        (entry) => Card(
          // Un peu d'air entre deux cartes.
          margin: const EdgeInsets.only(bottom: 10),
          child: ListTile(
            title: Text('${entry.value['name']}'),
            subtitle: Text(
              'Quantité : ${frenchQuantity(entry.value['quantity'] as num)}',
            ),
            trailing: IconButton(
              icon: Icon(Icons.delete_outline, color: AppTheme.red),
              onPressed: () => setState(() => _items.removeAt(entry.key)),
            ),
          ),
        ),
      ),
    ],
  );

  /// L'étape « Résumé ».
  Widget _summaryStep() {
    final patient = (_options['patients'] ?? const []).where(
      (value) => '${value['id']}' == _patientId,
    );
    return _stepBody('Résumé', 'Vérifiez les informations avant validation.', [
      ListTile(
        leading: const Icon(Icons.person_outline),
        title: const Text('Patient'),
        subtitle: Text(
          patient.isEmpty
              ? '—'
              : '${patient.first['last_name']} ${patient.first['first_name']}',
        ),
      ),
      ListTile(
        leading: const Icon(Icons.description_outlined),
        title: const Text('Ordonnance'),
        subtitle: const Text('Photo enregistrée'),
      ),
      ListTile(
        leading: const Icon(Icons.medication_outlined),
        title: const Text('Produits'),
        subtitle: Text(
          '${_items.length} produit(s) · ${frenchQuantity(_items.fold<double>(0, (sum, item) => sum + (item['quantity'] as num).toDouble()))} unité(s)',
        ),
      ),
      Card(
        child: Padding(
          padding: EdgeInsets.all(14),
          child: Row(
            children: [
              Icon(Icons.verified_user_outlined, color: AppTheme.blue),
              SizedBox(width: 10),
              Expanded(
                child: Text('Le lot le plus proche de sa date sort d’abord.'),
              ),
            ],
          ),
        ),
      ),
    ]);
  }

  /// Le contenu de l'étape.
  Widget _stepBody(String title, String subtitle, List<Widget> children) =>
      ListView(
        padding: const EdgeInsets.all(20),
        children: [
          Text(
            title,
            style: Theme.of(
              context,
            ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w900),
          ),
          const SizedBox(height: 6),
          Text(subtitle, style: TextStyle(color: AppTheme.muted)),
          const SizedBox(height: 20),
          ...children,
        ],
      );
}

/// Les ronds qui montrent l'étape.
class _WorkflowSteps extends StatelessWidget {
  const _WorkflowSteps({required this.step, required this.onTap});
  final int step;
  final ValueChanged<int> onTap;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(12, 12, 12, 4),
    child: Row(
      children: List.generate(4, (index) {
        final active = index == step;
        final done = index < step;
        return Expanded(
          child: InkWell(
            onTap: () => onTap(index),
            borderRadius: BorderRadius.circular(12),
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: 8),
              child: Column(
                children: [
                  // Étapes en Vert Vie (charte), comme sur le site : faite =
                  // rond vert et coche ; en cours = fond vert doux, contour vert.
                  Container(
                    width: 30,
                    height: 30,
                    alignment: Alignment.center,
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      color: done
                          ? AppColors.step
                          : active
                          ? AppColors.stepSoft
                          : AppColors.surface,
                      border: Border.all(
                        color: done || active
                            ? AppColors.step
                            : AppColors.border,
                        width: active ? 2 : 1,
                      ),
                    ),
                    child: done
                        ? const Icon(Icons.check, color: Colors.white, size: 17)
                        : Text(
                            '${index + 1}',
                            style: TextStyle(
                              color: active ? AppColors.text : AppTheme.muted,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                  ),
                  const SizedBox(height: 5),
                  // Le nom de l'étape reste entier, même en grands textes.
                  FittedBox(
                    fit: BoxFit.scaleDown,
                    child: Text(
                      const [
                        'Patient',
                        'Ordonnance',
                        'Dispensation',
                        'Résumé',
                      ][index],
                      maxLines: 1,
                      // 12 au moins (charte).
                      style: TextStyle(
                        fontSize: 12,
                        color: active ? AppColors.text : AppTheme.muted,
                        fontWeight: active ? FontWeight.w600 : FontWeight.w500,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
      }),
    ),
  );
}

/// Lit un code-barres avec la caméra.
class _ProductBarcodeScannerPage extends StatefulWidget {
  const _ProductBarcodeScannerPage();

  @override
  State<_ProductBarcodeScannerPage> createState() =>
      _ProductBarcodeScannerPageState();
}

/// Ce que « _ProductBarcodeScannerPage » retient pendant qu'on s'en sert.
class _ProductBarcodeScannerPageState
    extends State<_ProductBarcodeScannerPage> {
  bool _handled = false;

  /// Appelé quand la caméra lit un code.
  void _onDetect(BarcodeCapture capture) {
    if (_handled) return;
    final value = capture.barcodes
        .map((barcode) => barcode.rawValue?.trim())
        .whereType<String>()
        .where((code) => code.isNotEmpty)
        .firstOrNull;
    if (value == null) return;
    _handled = true;
    Navigator.of(context).pop(value);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Scanner un produit')),
    body: Stack(
      fit: StackFit.expand,
      children: [
        MobileScanner(onDetect: _onDetect),
        Center(
          child: Container(
            width: 270,
            height: 170,
            decoration: BoxDecoration(
              border: Border.all(color: AppTheme.primary, width: 3),
              borderRadius: BorderRadius.circular(16),
            ),
          ),
        ),
        const SafeArea(
          child: Align(
            alignment: Alignment.bottomCenter,
            child: Padding(
              padding: EdgeInsets.all(24),
              child: Card(
                child: Padding(
                  padding: EdgeInsets.symmetric(horizontal: 18, vertical: 12),
                  child: Text(
                    'Placez le code-barres du produit dans le cadre.',
                    textAlign: TextAlign.center,
                  ),
                ),
              ),
            ),
          ),
        ),
      ],
    ),
  );
}

/// L'état, écrit dans une pastille.
class Status extends StatelessWidget {
  const Status(this.value, {super.key});
  final String value;

  /// Libellé et couleur d'état ; « validation non requise (V1) » n'est pas
  /// une validation pharmaceutique (statut neutre).
  static (String, Color, Color) describe(String value) => switch (value) {
    'draft' => (
      'En attente de validation',
      AppColors.infoSurface,
      AppColors.infoText,
    ),
    'validation_not_required' => (
      'Validation non requise (V1)',
      AppColors.neutralSurface,
      AppColors.neutralText,
    ),
    'validated' => ('Validée', AppColors.successSurface, AppColors.successText),
    'rejected' => ('Refusée', AppColors.dangerSurface, AppColors.dangerText),
    'partially_dispensed' => (
      'Partiellement dispensée',
      AppColors.infoSurface,
      AppColors.infoText,
    ),
    'waiting_stock' => (
      'En attente de stock',
      AppColors.infoSurface,
      AppColors.infoText,
    ),
    'dispensed' => (
      'Dispensée',
      AppColors.successSurface,
      AppColors.successText,
    ),
    _ => (value, AppColors.neutralSurface, AppColors.neutralText),
  };

  @override
  Widget build(BuildContext c) {
    final (label, surface, text) = describe(value);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
      decoration: BoxDecoration(
        color: surface,
        borderRadius: BorderRadius.circular(99),
      ),
      child: Text(
        label,
        style: TextStyle(
          color: text,
          fontSize: 12,
          fontWeight: FontWeight.w800,
        ),
      ),
    );
  }
}

/// Le formulaire d'un patient.
class PatientForm extends StatefulWidget {
  const PatientForm({super.key, this.initial, this.serverError});

  /// Ce que la personne avait déjà écrit (pour ne pas tout retaper).
  final Map<String, dynamic>? initial;

  /// Le message du serveur à montrer en rouge (ex. : code déjà pris).
  final String? serverError;
  @override
  State<PatientForm> createState() => _PatientFormState();
}

/// Ce que « PatientForm » retient pendant qu'on s'en sert.
class _PatientFormState extends State<PatientForm> {
  late final Map<String, dynamic> _start = widget.initial ?? const {};
  late final key = GlobalKey<FormState>(),
      code = TextEditingController(
        text: _text('code') ?? 'PAT-${DateTime.now().millisecondsSinceEpoch}',
      ),
      first = TextEditingController(text: _text('first_name')),
      last = TextEditingController(text: _text('last_name')),
      phone = TextEditingController(text: _text('phone')),
      allergies = TextEditingController(text: _text('allergies'));
  late final identity = PatientIdentityAnswer(_start);

  /// Lit une valeur déjà écrite, ou rien.
  String? _text(String name) => _start[name] == null ? null : '${_start[name]}';

  @override
  Widget build(BuildContext c) => FormBody(
    keyForm: key,
    message: widget.serverError,
    onSave: () {
      if (key.currentState!.validate()) {
        Navigator.pop(c, {
          'code': AccountFields.tidy(code.text),
          'first_name': AccountFields.tidy(first.text),
          'last_name': AccountFields.tidy(last.text),
          'phone': ?AccountFields.tidyOrNull(phone.text),
          ...identity.toJson(),
          'allergies': ?AccountFields.tidyOrNull(allergies.text),
        });
      }
    },
    children: [
      field(code, 'Code patient', check: FormFields.code),
      field(last, 'Nom', check: _personName),
      field(first, 'Prénom', check: _personName),
      PatientIdentityFields(answer: identity),
      field(
        phone,
        'Téléphone',
        helper: AccountFields.phoneHelper,
        keyboard: TextInputType.phone,
        check: AccountFields.phone,
      ),
      field(allergies, 'Allergies connues', required: false),
    ],
  );
}

/// Compléter une ancienne fiche : seulement le sexe et l'âge.
class CompletePatientForm extends StatefulWidget {
  const CompletePatientForm({
    required this.patient,
    this.initial,
    this.serverError,
    super.key,
  });

  final Map<String, dynamic> patient;

  /// Ce que la personne avait déjà écrit.
  final Map<String, dynamic>? initial;
  final String? serverError;

  @override
  State<CompletePatientForm> createState() => _CompletePatientFormState();
}

/// Ce que « CompletePatientForm » retient pendant qu'on s'en sert.
class _CompletePatientFormState extends State<CompletePatientForm> {
  final _key = GlobalKey<FormState>();
  late final _identity = PatientIdentityAnswer(
    widget.initial ?? widget.patient,
  );

  @override
  Widget build(BuildContext context) => FormBody(
    keyForm: _key,
    message: widget.serverError,
    onSave: () {
      if (_key.currentState!.validate()) {
        Navigator.pop(context, _identity.toJson());
      }
    },
    children: [PatientIdentityFields(answer: _identity)],
  );
}

/// Le formulaire d'une ordonnance.
class PrescriptionForm extends StatefulWidget {
  const PrescriptionForm({
    super.key,
    required this.options,
    this.initial,
    this.serverError,
  });
  final Map<String, List<Map<String, dynamic>>> options;

  /// Ce que la personne avait déjà écrit (pour ne pas tout retaper).
  final Map<String, dynamic>? initial;

  /// Le message du serveur à montrer en rouge.
  final String? serverError;
  @override
  State<PrescriptionForm> createState() => _PrescriptionFormState();
}

/// Ce que « PrescriptionForm » retient pendant qu'on s'en sert.
class _PrescriptionFormState extends State<PrescriptionForm> {
  late final Map<String, dynamic> _start = widget.initial ?? const {};

  /// La ligne de médicament déjà écrite, ou rien.
  late final Map<String, dynamic> _line =
      ((_start['items'] as List?)?.firstOrNull as Map?)
          ?.cast<String, dynamic>() ??
      const {};

  /// Lit une valeur déjà écrite, ou rien.
  String? _text(Map<String, dynamic> from, String name) =>
      from[name] == null ? null : '${from[name]}';

  late final key = GlobalKey<FormState>(),
      ref = TextEditingController(
        text:
            _text(_start, 'reference') ??
            'ORD-${DateTime.now().millisecondsSinceEpoch}',
      ),
      doctor = TextEditingController(text: _text(_start, 'prescriber_name')),
      qty = TextEditingController(text: _text(_line, 'quantity_prescribed')),
      dosage = TextEditingController(text: _text(_line, 'dosage')),
      frequency = TextEditingController(text: _text(_line, 'frequency')),
      duration = TextEditingController(text: _text(_line, 'duration'));

  /// La date écrite sur l'ordonnance : aujourd'hui, ou un jour passé.
  late String written =
      _text(_start, 'prescribed_on') ?? isoDateText(DateTime.now());

  late String? patient = _text(_start, 'patient_id'),
      site = _text(_start, 'site_id'),
      product = _text(_line, 'product_id');
  @override
  Widget build(BuildContext c) => FormBody(
    keyForm: key,
    message: widget.serverError,
    onSave: () {
      if (key.currentState!.validate()) {
        Navigator.pop(c, {
          'patient_id': patient,
          'site_id': site,
          'reference': AccountFields.tidy(ref.text),
          'prescribed_on': written,
          'prescriber_name': AccountFields.tidy(doctor.text),
          'items': [
            {
              'product_id': product,
              // Le validateur a déjà vérifié que c'est un nombre > 0.
              'quantity_prescribed': parseQuantity(qty.text),
              'dosage': AccountFields.tidy(dosage.text),
              'frequency': AccountFields.tidy(frequency.text),
              'duration': AccountFields.tidy(duration.text),
            },
          ],
        });
      }
    },
    children: [
      drop(
        'Patient',
        widget.options['patients']!,
        patient,
        (v) => patient = v,
        (v) => '${v['last_name']} ${v['first_name']}',
      ),
      drop(
        'Site',
        widget.options['sites']!,
        site,
        (v) => site = v,
        (v) => '${v['name']}',
      ),
      field(ref, 'Référence', check: (v) => FormFields.label(v, max: 80)),
      AppDateField(
        label: 'Date de l’ordonnance',
        value: written,
        firstDate: DateTime(2000),
        lastDate: DateTime.now(),
        required: true,
        onChanged: (v) => setState(() => written = v),
      ),
      // Une vieille ordonnance est acceptée, mais on le fait remarquer.
      if (PatientIdentity.isOldPrescription(written))
        Text(
          tr('Attention : cette ordonnance a plus de 3 mois.'),
          key: const ValueKey('old-prescription'),
          style: TextStyle(
            color: AppColors.warningText,
            fontWeight: FontWeight.w600,
          ),
        ),
      field(
        doctor,
        'Prescripteur',
        check: (v) => AccountFields.name(v, max: 190),
      ),
      drop(
        'Médicament',
        widget.options['products']!,
        product,
        (v) => product = v,
        (v) => '${v['code']} · ${v['name']}',
      ),
      TextFormField(
        key: const ValueKey('prescription-quantity'),
        controller: qty,
        autovalidateMode: AutovalidateMode.onUserInteraction,
        keyboardType: const TextInputType.numberWithOptions(decimal: true),
        decoration: const InputDecoration(labelText: 'Quantité prescrite'),
        validator: positiveQuantity,
      ),
      // Le serveur exige la posologie : elle est donc obligatoire ici aussi
      // (avant, l'ordonnance était refusée sans explication ; vu le 22/12/2026).
      field(dosage, 'Posologie', check: _treatmentText),
      field(frequency, 'Fréquence', check: _treatmentText),
      field(duration, 'Durée du traitement', check: _treatmentText),
    ],
  );
}

/// Le formulaire pour dire oui ou non à une ordonnance.
class ClinicalValidationForm extends StatefulWidget {
  const ClinicalValidationForm({super.key});
  @override
  State<ClinicalValidationForm> createState() => _ClinicalValidationFormState();
}

/// Ce que « ClinicalValidationForm » retient pendant qu'on s'en sert.
class _ClinicalValidationFormState extends State<ClinicalValidationForm> {
  final key = GlobalKey<FormState>();
  final notes = TextEditingController();
  final reason = TextEditingController();
  String decision = 'approve';
  bool protocol = false, dosage = false, contraindications = false;

  /// Le message qui explique pourquoi on ne peut pas encore enregistrer (nul = rien à dire).
  String? _blockedMessage;

  @override
  Widget build(BuildContext context) => FormBody(
    keyForm: key,
    message: _blockedMessage,
    onSave: () {
      if (!key.currentState!.validate()) return;
      if (decision == 'approve' &&
          (!protocol || !dosage || !contraindications)) {
        // Écrit dans la fenêtre : un message en bas resterait caché derrière.
        setState(
          () => _blockedMessage = 'Confirmez les trois contrôles cliniques.',
        );
        return;
      }
      Navigator.pop(context, {
        'decision': decision,
        'protocol_confirmed': protocol,
        'dosage_confirmed': dosage,
        'contraindications_checked': contraindications,
        if (notes.text.trim().isNotEmpty)
          'clinical_validation_notes': notes.text.trim(),
        if (decision == 'reject') 'rejection_reason': reason.text.trim(),
      });
    },
    children: [
      AppSelectField<String>(
        initialValue: decision,
        decoration: const InputDecoration(labelText: 'Décision clinique'),
        items: const [
          DropdownMenuItem(value: 'approve', child: Text('Approuver')),
          DropdownMenuItem(value: 'reject', child: Text('Rejeter')),
        ],
        onChanged: (value) => setState(() {
          decision = value ?? 'approve';
          _blockedMessage = null;
        }),
      ),
      if (decision == 'approve') ...[
        CheckboxListTile(
          value: protocol,
          title: const Text('Protocole thérapeutique vérifié'),
          onChanged: (value) => setState(() {
            protocol = value ?? false;
            _blockedMessage = null;
          }),
        ),
        CheckboxListTile(
          value: dosage,
          title: const Text('Posologie et durée vérifiées'),
          onChanged: (value) => setState(() {
            dosage = value ?? false;
            _blockedMessage = null;
          }),
        ),
        CheckboxListTile(
          value: contraindications,
          title: const Text('Allergies et contre-indications vérifiées'),
          onChanged: (value) => setState(() {
            contraindications = value ?? false;
            _blockedMessage = null;
          }),
        ),
      ] else
        TextFormField(
          controller: reason,
          decoration: const InputDecoration(labelText: 'Motif du rejet'),
          minLines: 2,
          maxLines: 4,
          validator: FormFields.reason,
        ),
      TextFormField(
        controller: notes,
        decoration: const InputDecoration(labelText: 'Note clinique'),
        minLines: 2,
        maxLines: 4,
      ),
    ],
  );
}

/// La forme commune de ces formulaires.
class FormBody extends StatelessWidget {
  const FormBody({
    super.key,
    required this.keyForm,
    required this.children,
    required this.onSave,
    this.message,
  });
  final GlobalKey<FormState> keyForm;
  final List<Widget> children;
  final VoidCallback onSave;

  /// Un message rouge montré juste au-dessus des boutons (nul = rien).
  final String? message;
  @override
  Widget build(BuildContext c) => SingleChildScrollView(
    padding: const EdgeInsets.all(20),
    child: Form(
      key: keyForm,
      onChanged: AppChangesScope.onChanged(c),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final w in children) ...[w, const SizedBox(height: 12)],
          // Le message est dans la fenêtre, donc toujours visible.
          if (message != null) ...[
            Text(
              message!,
              key: const ValueKey('form-blocked-message'),
              style: TextStyle(
                color: AppTheme.red,
                fontWeight: FontWeight.w600,
              ),
            ),
            const SizedBox(height: 12),
          ],
          Row(
            children: [
              Expanded(
                child: AppButton.cancel(onPressed: () => Navigator.pop(c)),
              ),
              const SizedBox(width: 10),
              Expanded(child: AppButton.save(onPressed: onSave)),
            ],
          ),
        ],
      ),
    ),
  );
}

/// Une phrase simple pour une erreur du serveur (utilisable partout dans ce fichier).
String apiErrorText(DioException e) {
  final d = e.response?.data;
  if (d is Map && d['errors'] is Map && (d['errors'] as Map).isNotEmpty) {
    final value = (d['errors'] as Map).values.first;
    return value is List && value.isNotEmpty ? '${value.first}' : '$value';
  }
  return d is Map && d['message'] != null
      ? '${d['message']}'
      : 'Opération impossible.';
}

/// Lit un nombre écrit par la personne (la virgule est acceptée). Nul si ce n'est pas un nombre.
double? parseQuantity(String? text) => FormFields.parse(text);

/// Vérifie qu'une quantité est un nombre plus grand que zéro.
String? positiveQuantity(String? v) => FormFields.number(v);

/// Le nom ou le prénom d'un patient.
String? _personName(String? v) => AccountFields.name(v, max: 120);

/// Une posologie : « < 38° » y est permis.
String? _treatmentText(String? v) => FormFields.label(v, max: 190, tags: true);

/// Une case du formulaire. [check] est sa règle ; sans règle, la case
/// [required] doit juste être remplie.
Widget field(
  TextEditingController c,
  String label, {
  bool required = true,
  String? helper,
  TextInputType? keyboard,
  String? Function(String?)? check,
}) => TextFormField(
  controller: c,
  // Le message rouge s'efface dès qu'on corrige le champ (vu le 22/12/2026).
  autovalidateMode: AutovalidateMode.onUserInteraction,
  keyboardType: keyboard,
  decoration: InputDecoration(labelText: label, helperText: helper),
  validator:
      check ??
      (v) => required && (v == null || v.trim().isEmpty)
          ? tr('Champ obligatoire.')
          : null,
);

/// Une liste où l’on choisit une seule réponse.
Widget drop(
  String label,
  List<Map<String, dynamic>> values,
  String? value,
  ValueChanged<String?> changed,
  String Function(Map<String, dynamic>) labelOf,
) => AppSelectField<String>(
  initialValue: value,
  decoration: InputDecoration(labelText: label),
  items: values
      .map(
        (v) => DropdownMenuItem(
          value: '${v['id']}',
          child: Text(labelOf(v), overflow: TextOverflow.ellipsis),
        ),
      )
      .toList(),
  onChanged: changed,
  validator: (v) => v == null ? tr('Sélection obligatoire.') : null,
);

/// Une copie complète d'une saisie (listes comprises), gardée avant l'envoi
/// car l'envoi peut y ajouter un identifiant.
Map<String, dynamic> jsonCopy(Map<String, dynamic> data) =>
    (jsonDecode(jsonEncode(data)) as Map).cast<String, dynamic>();
