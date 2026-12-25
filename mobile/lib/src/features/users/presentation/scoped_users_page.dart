import 'dart:convert';
import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';

import '../../../core/access/application_access.dart';
import '../../../core/network/form_error.dart';
import '../../../core/security/account_fields.dart';
import '../../../core/security/password_policy.dart';
import 'handed_password_dialog.dart';
import '../../../core/sync/sync_bootstrap.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_empty_state.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../auth/data/auth_service.dart';
import '../../organizations/data/organization_service.dart';
import '../../structures/data/structure_service.dart';
import '../../structures/presentation/facilities_page.dart';
import '../data/user_service.dart';
import '../../../core/widgets/app_select_field.dart';
import '../../../core/widgets/app_search_field.dart';
import '../../../core/localization/app_texts.dart';

/// Les sites de cette FOSA.
@visibleForTesting
List<Map<String, dynamic>> sitesForFacility(
  Iterable<Map<String, dynamic>> sites,
  String facilityId,
) {
  final unique = <String, Map<String, dynamic>>{};
  for (final site in sites.where(
    (site) => '${site['health_facility_id']}' == facilityId,
  )) {
    final id = '${site['id'] ?? ''}';
    if (id.isNotEmpty) unique[id] = site;
  }
  return unique.values.toList(growable: false);
}

/// Dit si l'endroit existe déjà sur le serveur.
@visibleForTesting
bool isPersistedScopeId(Object? value) => RegExp(
  r'^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-8][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}$',
).hasMatch('$value');

/// Les sites de cette FOSA déjà sur le serveur.
List<Map<String, dynamic>> persistedSitesForFacility(
  Iterable<Map<String, dynamic>> sites,
  String facilityId,
) => sitesForFacility(
  sites,
  facilityId,
).where((site) => isPersistedScopeId(site['id'])).toList(growable: false);

/// La page des comptes que la personne peut voir.
class ScopedUsersPage extends StatefulWidget {
  const ScopedUsersPage({this.embedded = false, super.key});

  /// Vrai quand la page est un onglet de « Projet & FOSA ».
  final bool embedded;
  @override
  State<ScopedUsersPage> createState() => _ScopedUsersPageState();
}

/// Ce que « ScopedUsersPage » retient pendant qu'on s'en sert.
class _ScopedUsersPageState extends State<ScopedUsersPage> {
  final _service = UserService();
  final _organizations = OrganizationService();
  final _structures = StructureService();
  final _search = TextEditingController();
  List<Map<String, dynamic>> _users = [],
      _roles = [],
      _projects = [],
      _facilities = [],
      _sites = [];
  String? _organizationId, _currentUserId, _error;

  /// Vrai si la personne peut créer un compte.
  bool _canCreate = false;
  bool _loading = true, _archived = false, _offline = false;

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
      final current = await AuthService().cachedUser() ?? {};
      final organization = current['organization'] as Map?;
      _currentUserId = '${current['id'] ?? ''}';
      _canCreate =
          ApplicationAccess.allows(current, 'users.manage') ||
          ApplicationAccess.allows(current, 'users.create_site_admin');
      _organizationId =
          '${current['organization_id'] ?? organization?['id'] ?? ''}';
      if (_organizationId!.isEmpty) throw StateError('missing scope');
      final users = await _service.users(
        search: _search.text.trim(),
        archived: _archived,
      );
      var roles = <Map<String, dynamic>>[];
      var projects = <Map<String, dynamic>>[];
      var facilities = <Map<String, dynamic>>[];
      var sites = <Map<String, dynamic>>[];
      var offline = false;
      try {
        final values = await Future.wait([
          _service.assignableRoles(),
          _organizations.projects(organizationId: _organizationId!),
          _structures.list(_organizationId!),
        ]);
        roles = _deduplicateById(values[0] as List<Map<String, dynamic>>);
        projects = values[1] as List<Map<String, dynamic>>;
        final structures = values[2] as Map<String, dynamic>;
        final facilityPagination =
            structures['facilities'] as Map<String, dynamic>? ?? const {};
        facilities = _deduplicateById(
          (facilityPagination['data'] as List<dynamic>? ?? const [])
              .whereType<Map>()
              .map((item) => Map<String, dynamic>.from(item))
              .toList(),
        );
        sites = _deduplicateById(
          (structures['sites'] as List<dynamic>? ?? const [])
              .whereType<Map>()
              .map((item) => Map<String, dynamic>.from(item))
              .toList(),
        );
        offline = structures['offline'] == true;
      } on DioException catch (error) {
        if (error.response != null) rethrow;
        offline = true;
      }
      if (!mounted) return;
      setState(() {
        _users = users;
        _roles = roles;
        _projects = projects;
        _facilities = facilities;
        _sites = sites;
        _offline = offline;
      });
    } on DioException catch (error) {
      if (mounted) {
        setState(
          () => _error = error.response?.statusCode == 403
              ? 'Vous n’avez pas accès aux utilisateurs.'
              : 'Impossible de charger les utilisateurs.',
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
    }
  }

  /// Ouvre le formulaire.
  Future<void> _openForm([Map<String, dynamic>? user]) async {
    if (_roles.isEmpty) {
      _message(
        'Aucun rôle ne peut être attribué par votre compte.',
        error: true,
      );
      return;
    }
    final editing = user != null;
    final key = GlobalKey<FormState>();
    // Un compte ancien n'a qu'un nom complet (« Responsable FOSA ») : le premier
    // mot devient le prénom, le reste le nom. Sinon le Prénom restait vide et
    // « Enregistrer » refusait (vu au téléphone le 22/12/2026).
    final (savedFirst, savedLast) = splitPersonName(user);
    final firstName = TextEditingController(text: savedFirst);
    final lastName = TextEditingController(text: savedLast);
    final username = TextEditingController(text: '${user?['username'] ?? ''}');
    final email = TextEditingController(text: '${user?['email'] ?? ''}');
    final phone = TextEditingController(text: '${user?['phone'] ?? ''}');
    final address = TextEditingController(text: '${user?['address'] ?? ''}');
    final password = TextEditingController();
    final confirmation = TextEditingController();
    final currentRole = (user?['roles'] as List<dynamic>? ?? const [])
        .whereType<Map>()
        .firstOrNull;
    int roleId =
        int.tryParse('${currentRole?['id'] ?? _roles.first['id']}') ??
        _roles.first['id'] as int;
    String roleCode =
        '${_roles.firstWhere((item) => item['id'] == roleId, orElse: () => _roles.first)['code']}';
    String scopeId = _initialScopeId(user, roleCode);
    String facilityId = _facilityIdForSite(scopeId);
    bool active = user?['is_active'] != false,
        obscure = true,
        saving = false,
        synchronizing = false;
    String draft() => jsonEncode([
      firstName.text,
      lastName.text,
      username.text,
      email.text,
      phone.text,
      address.text,
      password.text,
      confirmation.text,
      roleId,
      scopeId,
      facilityId,
      active,
    ]);
    String? initialDraft;
    final result = await showAppFormSheet<Map<String, dynamic>>(
      context: context,
      title: editing ? 'Modifier l’utilisateur' : 'Créer un utilisateur',
      description: 'Attribuez uniquement un rôle et un périmètre autorisés.',
      builder: (sheetContext) => StatefulBuilder(
        builder: (_, setSheetState) {
          final scopes = roleCode == 'project_admin' ? _projects : _sites;
          if (!scopes.any((item) => '${item['id']}' == scopeId)) {
            scopeId = scopes.isEmpty ? '' : '${scopes.first['id']}';
          }
          // Règle H-2 : sans internet, ou pour un lieu pas encore envoyé,
          // l'application fabrique le mot de passe et le montre une fois.
          final handed = !editing && (_offline || !isPersistedScopeId(scopeId));
          if (roleCode != 'project_admin') {
            if (!_facilities.any((item) => '${item['id']}' == facilityId)) {
              facilityId = _facilities.isEmpty
                  ? ''
                  : '${_facilities.first['id']}';
            }
            final filteredSites = persistedSitesForFacility(_sites, facilityId);
            if (!filteredSites.any((item) => '${item['id']}' == scopeId)) {
              scopeId = filteredSites.isEmpty
                  ? ''
                  : '${filteredSites.first['id']}';
            }
          }
          initialDraft ??= draft();
          return AppFormSheetGuard(
            isDirty: () => draft() != initialDraft,
            isBusy: saving || synchronizing,
            child: Form(
              key: key,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Flexible(
                    child: SingleChildScrollView(
                      padding: const EdgeInsets.all(24),
                      child: Column(
                        children: [
                          Row(
                            children: [
                              Expanded(
                                child: TextFormField(
                                  controller: firstName,
                                  decoration: const InputDecoration(
                                    labelText: 'Prénom *',
                                  ),
                                  validator: AccountFields.name,
                                ),
                              ),
                              const SizedBox(width: 10),
                              Expanded(
                                child: TextFormField(
                                  controller: lastName,
                                  decoration: const InputDecoration(
                                    labelText: 'Nom *',
                                  ),
                                  validator: AccountFields.name,
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 14),
                          TextFormField(
                            controller: email,
                            keyboardType: TextInputType.emailAddress,
                            decoration: const InputDecoration(
                              labelText: 'Email *',
                              prefixIcon: Icon(Icons.email_outlined),
                            ),
                            validator: AccountFields.email,
                          ),
                          const SizedBox(height: 14),
                          TextFormField(
                            controller: username,
                            decoration: const InputDecoration(
                              labelText: 'Identifiant',
                            ),
                            validator: (value) =>
                                AccountFields.username(value, required: false),
                          ),
                          const SizedBox(height: 14),
                          TextFormField(
                            controller: phone,
                            keyboardType: TextInputType.phone,
                            decoration: const InputDecoration(
                              labelText: 'Téléphone',
                              helperText: AccountFields.phoneHelper,
                            ),
                            validator: (value) => AccountFields.phone(
                              value,
                              initial: '${user?['phone'] ?? ''}',
                            ),
                          ),
                          const SizedBox(height: 14),
                          TextFormField(
                            controller: address,
                            keyboardType: TextInputType.streetAddress,
                            decoration: const InputDecoration(
                              labelText: 'Adresse',
                            ),
                            validator: AccountFields.address,
                          ),
                          const SizedBox(height: 14),
                          if (editing)
                            InputDecorator(
                              decoration: const InputDecoration(
                                labelText: 'Rôle',
                              ),
                              child: Text(
                                '${currentRole?['name'] ?? 'Rôle actuel'}',
                              ),
                            )
                          else
                            AppSelectField<int>(
                              initialValue: roleId,
                              decoration: const InputDecoration(
                                labelText: 'Rôle *',
                              ),
                              items: _roles
                                  .map(
                                    (role) => DropdownMenuItem(
                                      value: role['id'] as int,
                                      child: Text('${role['name']}'),
                                    ),
                                  )
                                  .toList(),
                              onChanged: (value) => setSheetState(() {
                                roleId = value ?? roleId;
                                roleCode =
                                    '${_roles.firstWhere((item) => item['id'] == roleId)['code']}';
                                scopeId = '';
                                facilityId = _facilities.isEmpty
                                    ? ''
                                    : '${_facilities.first['id']}';
                              }),
                            ),
                          const SizedBox(height: 14),
                          if (editing)
                            InputDecorator(
                              decoration: const InputDecoration(
                                labelText: 'Périmètre actuel',
                              ),
                              child: Text(_currentScopeLabel(user, roleCode)),
                            )
                          else if (roleCode == 'project_admin')
                            AppSelectField<String>(
                              initialValue: scopeId.isEmpty ? null : scopeId,
                              decoration: InputDecoration(
                                labelText: 'Projet *',
                              ),
                              items: scopes
                                  .map(
                                    (scope) => DropdownMenuItem(
                                      value: '${scope['id']}',
                                      child: Text(_scopeLabel(scope, roleCode)),
                                    ),
                                  )
                                  .toList(),
                              onChanged: (value) => scopeId = value ?? scopeId,
                              validator: (value) =>
                                  value == null || value.isEmpty
                                  ? tr('Périmètre obligatoire')
                                  : null,
                            ),
                          if (!editing && roleCode != 'project_admin') ...[
                            AppSelectField<String>(
                              key: ValueKey('facility-$facilityId'),
                              initialValue: facilityId.isEmpty
                                  ? null
                                  : facilityId,
                              decoration: const InputDecoration(
                                labelText: 'Formation sanitaire *',
                              ),
                              items: _facilities
                                  .map(
                                    (facility) => DropdownMenuItem(
                                      value: '${facility['id']}',
                                      child: Text('${facility['name']}'),
                                    ),
                                  )
                                  .toList(),
                              onChanged: (value) => setSheetState(() {
                                facilityId = value ?? '';
                                scopeId = '';
                              }),
                              validator: (value) =>
                                  value == null || value.isEmpty
                                  ? tr('Formation sanitaire obligatoire')
                                  : null,
                            ),
                            const SizedBox(height: 14),
                            AppSelectField<String>(
                              key: ValueKey('site-$facilityId-$scopeId'),
                              initialValue: scopeId.isEmpty ? null : scopeId,
                              decoration: const InputDecoration(
                                labelText: 'Point de dispensation *',
                              ),
                              items: sitesForFacility(_sites, facilityId)
                                  .where(
                                    (site) => isPersistedScopeId(site['id']),
                                  )
                                  .map(
                                    (site) => DropdownMenuItem(
                                      value: '${site['id']}',
                                      child: Text('${site['name']}'),
                                    ),
                                  )
                                  .toList(),
                              onChanged: (value) => scopeId = value ?? '',
                              validator: (value) =>
                                  value == null || value.isEmpty
                                  ? tr('Point de dispensation obligatoire')
                                  : null,
                            ),
                          ],
                          if (roleCode != 'project_admin' &&
                              persistedSitesForFacility(
                                _sites,
                                facilityId,
                              ).isEmpty) ...[
                            const SizedBox(height: 8),
                            Align(
                              alignment: Alignment.centerLeft,
                              child: Text(
                                facilityId.isEmpty
                                    ? 'Aucune formation sanitaire accessible.'
                                    : sitesForFacility(
                                        _sites,
                                        facilityId,
                                      ).isNotEmpty
                                    ? 'Le point de dispensation est en attente de synchronisation. Synchronisez les données avant de créer son utilisateur.'
                                    : 'Aucun point de dispensation n’est encore configuré pour cette formation sanitaire.',
                              ),
                            ),
                            Align(
                              alignment: Alignment.centerLeft,
                              child: TextButton.icon(
                                onPressed: facilityId.isEmpty || synchronizing
                                    ? null
                                    : () async {
                                        // Relit les points de dispensation et choisit le dernier.
                                        Future<void> refreshSites() async {
                                          final structures = await _structures
                                              .list(_organizationId!);
                                          final refreshedSites =
                                              _deduplicateById(
                                                (structures['sites']
                                                            as List<dynamic>? ??
                                                        const [])
                                                    .whereType<Map>()
                                                    .map(
                                                      (item) =>
                                                          Map<
                                                            String,
                                                            dynamic
                                                          >.from(item),
                                                    )
                                                    .toList(),
                                              );
                                          if (!sheetContext.mounted) return;
                                          setState(
                                            () => _sites = refreshedSites,
                                          );
                                          setSheetState(() {
                                            final available =
                                                persistedSitesForFacility(
                                                  refreshedSites,
                                                  facilityId,
                                                );
                                            scopeId = available.isEmpty
                                                ? ''
                                                : '${available.last['id']}';
                                          });
                                        }

                                        // Petit message dans la fenêtre.
                                        void notify(String text) {
                                          if (!sheetContext.mounted) return;
                                          ScaffoldMessenger.of(
                                            sheetContext,
                                          ).showSnackBar(
                                            SnackBar(content: Text(text)),
                                          );
                                        }

                                        if (sitesForFacility(
                                          _sites,
                                          facilityId,
                                        ).isNotEmpty) {
                                          setSheetState(
                                            () => synchronizing = true,
                                          );
                                          // « finally » remet toujours le bouton,
                                          // même si l'envoi ou la relecture échoue.
                                          try {
                                            final report =
                                                await SyncBootstrap.syncNow();
                                            await refreshSites();
                                            if (report.failed > 0) {
                                              notify(
                                                'La synchronisation a échoué. La donnée reste conservée pour une nouvelle tentative.',
                                              );
                                            }
                                          } catch (_) {
                                            notify(
                                              'La synchronisation n’a pas pu se faire. Vérifiez la connexion puis réessayez.',
                                            );
                                          } finally {
                                            if (sheetContext.mounted) {
                                              setSheetState(
                                                () => synchronizing = false,
                                              );
                                            }
                                          }
                                          return;
                                        }
                                        final facility = _facilities.firstWhere(
                                          (item) =>
                                              '${item['id']}' == facilityId,
                                        );
                                        final saved =
                                            await showDispensingSiteFormSheet(
                                              context: sheetContext,
                                              organizationId: _organizationId!,
                                              facility: facility,
                                              service: _structures,
                                            );
                                        if (saved == null) return;
                                        try {
                                          await refreshSites();
                                        } catch (_) {
                                          notify(
                                            'Le point de dispensation est enregistré, mais la liste n’a pas pu être relue. Réessayez.',
                                          );
                                        }
                                      },
                                icon: Icon(
                                  sitesForFacility(
                                        _sites,
                                        facilityId,
                                      ).isNotEmpty
                                      ? Icons.sync
                                      : Icons.add_business_outlined,
                                ),
                                label: Text(
                                  synchronizing
                                      ? 'Synchronisation…'
                                      : sitesForFacility(
                                          _sites,
                                          facilityId,
                                        ).isNotEmpty
                                      ? 'Synchroniser maintenant'
                                      : 'Créer un point de dispensation',
                                ),
                              ),
                            ),
                          ],
                          if (handed) ...[
                            const SizedBox(height: 14),
                            const _HandedPasswordNotice(),
                          ],
                          if (!editing && !handed) ...[
                            const SizedBox(height: 14),
                            TextFormField(
                              controller: password,
                              obscureText: obscure,
                              decoration: InputDecoration(
                                labelText: 'Mot de passe',
                                helperText:
                                    'Laissez vide pour générer un mot de passe temporaire.',
                                suffixIcon: IconButton(
                                  onPressed: () =>
                                      setSheetState(() => obscure = !obscure),
                                  icon: Icon(
                                    obscure
                                        ? Icons.visibility_outlined
                                        : Icons.visibility_off_outlined,
                                  ),
                                ),
                              ),
                              validator: (value) => (value ?? '').isEmpty
                                  ? null
                                  : PasswordPolicy.validate(value),
                            ),
                            const SizedBox(height: 14),
                            TextFormField(
                              controller: confirmation,
                              obscureText: obscure,
                              decoration: const InputDecoration(
                                labelText: 'Confirmation',
                              ),
                              validator: (value) =>
                                  password.text.isNotEmpty &&
                                      value != password.text
                                  ? tr('Les mots de passe diffèrent')
                                  : null,
                            ),
                          ],
                          SwitchListTile.adaptive(
                            contentPadding: EdgeInsets.zero,
                            title: const Text('Compte actif'),
                            value: active,
                            onChanged: saving
                                ? null
                                : (value) =>
                                      setSheetState(() => active = value),
                          ),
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
                            onPressed: saving
                                ? null
                                : () => Navigator.pop(sheetContext),
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: AppButton.save(
                            label: editing
                                ? 'Enregistrer'
                                : 'Créer l’utilisateur',
                            loading: saving,
                            onPressed: saving
                                ? null
                                : () async {
                                    if (!(key.currentState?.validate() ??
                                        false)) {
                                      return;
                                    }
                                    setSheetState(() => saving = true);
                                    final payload = <String, dynamic>{
                                      'name':
                                          '${AccountFields.tidy(firstName.text)} ${AccountFields.tidy(lastName.text)}'
                                              .trim(),
                                      'first_name': AccountFields.tidy(
                                        firstName.text,
                                      ),
                                      'last_name': AccountFields.tidy(
                                        lastName.text,
                                      ),
                                      'username': username.text.trim().isEmpty
                                          ? null
                                          : AccountFields.tidyLower(
                                              username.text,
                                            ),
                                      'email': AccountFields.tidyLower(
                                        email.text,
                                      ),
                                      'phone': AccountFields.tidyOrNull(
                                        phone.text,
                                      ),
                                      'address': AccountFields.tidyOrNull(
                                        address.text,
                                      ),
                                      'is_active': active,
                                      if (!editing) 'role_id': roleId,
                                      if (!editing)
                                        'scope_type':
                                            roleCode == 'project_admin'
                                            ? 'project'
                                            : 'site',
                                      if (!editing) 'scope_id': scopeId,
                                      if (!editing && password.text.isNotEmpty)
                                        'password': password.text,
                                      if (!editing && password.text.isNotEmpty)
                                        'password_confirmation':
                                            confirmation.text,
                                    };
                                    // Petit message d'erreur dans la fenêtre.
                                    void fail(String text) {
                                      if (!sheetContext.mounted) return;
                                      setSheetState(() => saving = false);
                                      ScaffoldMessenger.of(
                                        sheetContext,
                                      ).showSnackBar(
                                        SnackBar(content: Text(text)),
                                      );
                                    }

                                    // Règle H-2 : le mot de passe est fabriqué ici
                                    // et montré une fois ; seule l'empreinte part.
                                    Future<void> createHanded() async {
                                      try {
                                        final account = await _service
                                            .createWithHandedPassword(
                                              payload,
                                              preview: {
                                                'roles': [
                                                  _roles.firstWhere(
                                                    (item) =>
                                                        item['id'] == roleId,
                                                  ),
                                                ],
                                              },
                                            );
                                        if (sheetContext.mounted) {
                                          Navigator.pop(sheetContext, {
                                            '_handed_password':
                                                account.password,
                                            '_synced': account.synced,
                                            'name': payload['name'],
                                          });
                                        }
                                      } on DioException catch (error) {
                                        // Refus du serveur (adresse déjà prise…) quand internet est revenu.
                                        fail(_userCreationError(error));
                                      } catch (_) {
                                        fail(
                                          'Impossible de créer l’utilisateur. Veuillez réessayer.',
                                        );
                                      }
                                    }

                                    if (handed) {
                                      await createHanded();
                                      return;
                                    }
                                    try {
                                      final response = editing
                                          ? {
                                              '_synced': await _service.update(
                                                '${user['id']}',
                                                payload,
                                                current: user,
                                              ),
                                            }
                                          : await _service.create(payload);
                                      if (sheetContext.mounted) {
                                        Navigator.pop(sheetContext, response);
                                      }
                                    } on DioException catch (error) {
                                      // Serveur injoignable alors que le téléphone
                                      // se croit en ligne : création H-2.
                                      if (!editing &&
                                          error.response == null &&
                                          isPersistedScopeId(scopeId)) {
                                        await createHanded();
                                        return;
                                      }
                                      fail(
                                        error.response?.statusCode == 403
                                            ? 'Rôle ou périmètre non autorisé.'
                                            : _userCreationError(error),
                                      );
                                    } catch (_) {
                                      // Toute autre panne : le bouton revient.
                                      fail(
                                        'Impossible d’enregistrer. Veuillez réessayer.',
                                      );
                                    }
                                  },
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
    firstName.dispose();
    lastName.dispose();
    username.dispose();
    email.dispose();
    phone.dispose();
    address.dispose();
    password.dispose();
    confirmation.dispose();
    if (result == null || !mounted) return;
    final handedPassword = result['_handed_password'];
    if (handedPassword is String) {
      await showHandedPasswordDialog(
        context,
        personName: '${result['name']}',
        password: handedPassword,
        synced: result['_synced'] == true,
      );
      if (!mounted) return;
      await _load();
      return;
    }
    await _load();
    if (!mounted) return;
    _message(
      result['_synced'] == false
          ? 'Enregistré sur le téléphone. Envoi à la prochaine synchronisation.'
          : editing
          ? 'Utilisateur modifié.'
          : 'Compte créé avec succès. L’utilisateur devra modifier son mot de passe lors de sa première connexion.',
    );
  }

  /// Une phrase simple pour cette erreur.
  String _userCreationError(DioException error) {
    final data = error.response?.data;
    if (data is Map) {
      final errors = data['errors'];
      if (errors is Map) {
        for (final value in errors.values) {
          if (value is List && value.isNotEmpty) return '${value.first}';
          if (value is String && value.isNotEmpty) return value;
        }
      }
      final message = data['message'];
      if (message is String && message.isNotEmpty) return message;
    }
    return 'Impossible de créer l’utilisateur. Veuillez réessayer.';
  }

  /// Le nom de l'endroit.
  String _scopeLabel(Map<String, dynamic> scope, String roleCode) {
    if (roleCode == 'project_admin') return '${scope['name']}';
    final facility = scope['health_facility'] as Map?;
    final facilityName = '${facility?['name'] ?? 'Formation sanitaire'}';
    final code = '${facility?['code'] ?? ''}';
    final locality = '${facility?['locality'] ?? ''}';
    final details = [
      code,
      locality,
    ].where((value) => value.isNotEmpty).join(' · ');
    return '$facilityName — ${scope['name']}${details.isEmpty ? '' : ' ($details)'}';
  }

  /// Le nom de l'endroit actuel.
  String _currentScopeLabel(Map<String, dynamic>? user, String roleCode) {
    final id = _initialScopeId(user, roleCode);
    final source = roleCode == 'project_admin' ? _projects : _sites;
    final match = source.where((item) => '${item['id']}' == id).firstOrNull;
    return match == null
        ? 'Périmètre actuel conservé'
        : _scopeLabel(match, roleCode);
  }

  /// Enlève les doublons.
  static List<Map<String, dynamic>> _deduplicateById(
    List<Map<String, dynamic>> values,
  ) {
    final unique = <String, Map<String, dynamic>>{};
    for (final value in values) {
      final id = '${value['id'] ?? ''}';
      if (id.isNotEmpty) unique[id] = value;
    }
    return unique.values.toList(growable: false);
  }

  /// L'endroit choisi au départ.
  String _initialScopeId(Map<String, dynamic>? user, String roleCode) {
    final roles = user?['roles'] as List<dynamic>? ?? const [];
    final role = roles.whereType<Map>().firstOrNull;
    final pivot = role?['pivot'] as Map?;
    return '${pivot?['scope_id'] ?? (roleCode == 'project_admin' ? (_projects.firstOrNull?['id'] ?? '') : (_sites.firstOrNull?['id'] ?? ''))}';
  }

  /// La FOSA de ce site.
  String _facilityIdForSite(String siteId) {
    final site = _sites.where((item) => '${item['id']}' == siteId).firstOrNull;
    return '${site?['health_facility_id'] ?? (_facilities.firstOrNull?['id'] ?? '')}';
  }

  /// Archive ou ressort, après confirmation.
  Future<void> _archiveOrRestore(Map<String, dynamic> user) async {
    if ('${user['id']}' == _currentUserId) {
      _message('Vous ne pouvez pas archiver votre propre compte.', error: true);
      return;
    }
    final restoring = _archived;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(
          restoring ? 'Restaurer l’utilisateur ?' : 'Archiver l’utilisateur ?',
        ),
        content: const Text(
          'Les données, rôles et historiques seront conservés.',
        ),
        actions: [
          AppButton.cancel(onPressed: () => Navigator.pop(context, false)),
          restoring
              ? AppButton.validate(
                  label: 'Restaurer',
                  onPressed: () => Navigator.pop(context, true),
                )
              : AppButton.archive(
                  onPressed: () => Navigator.pop(context, true),
                ),
        ],
      ),
    );
    if (confirmed != true) return;
    // Un refus du serveur ou une panne : on le dit, au lieu de ne rien faire.
    final bool synced;
    try {
      synced = restoring
          ? await _service.restore('${user['id']}')
          : await _service.archive('${user['id']}');
    } on DioException catch (error) {
      _message(
        formErrorMessage(error, fallback: 'Action impossible pour ce compte.'),
        error: true,
      );
      return;
    } catch (_) {
      _message('Action impossible pour ce compte. Réessayez.', error: true);
      return;
    }
    await _load();
    _message(
      !synced
          ? 'Enregistré sur le téléphone. Envoi à la prochaine synchronisation.'
          : restoring
          ? 'Utilisateur restauré.'
          : 'Utilisateur archivé.',
    );
  }

  /// Réinitialise le mot de passe, après confirmation. En ligne, la personne
  /// reçoit un e-mail pour choisir le sien ; sans Internet, règle H-2.
  Future<void> _resetPassword(Map<String, dynamic> user) async {
    // Toujours demander d'abord : l'ancien mot de passe ne marchera plus
    // (défaut vu au téléphone le 22/12/2026 : le changement partait tout de suite).
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Réinitialiser le mot de passe ?'),
        content: Text(
          _offline
              ? 'Un nouveau mot de passe va être fabriqué ici. Vous le remettrez en main propre à ${user['name']}.'
              : '${user['name']} ne pourra plus se connecter avec son mot de passe actuel. '
                    'Il recevra un e-mail pour choisir lui-même son nouveau mot de passe.',
        ),
        actions: [
          AppButton.cancel(onPressed: () => Navigator.pop(context, false)),
          AppButton.validate(
            label: 'Réinitialiser',
            onPressed: () => Navigator.pop(context, true),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    if (_offline) {
      // Règle H-2 : nouveau mot de passe fabriqué ici, remis en main propre.
      final account = await _service.resetPasswordWithHandedPassword(
        '${user['id']}',
      );
      if (!mounted) return;
      await showHandedPasswordDialog(
        context,
        personName: '${user['name']}',
        password: account.password,
        synced: account.synced,
      );
      return;
    }
    String? done;
    try {
      done = await _service.resetPassword('${user['id']}');
    } on DioException catch (error) {
      _message(
        formErrorMessage(error, fallback: 'Réinitialisation impossible.'),
        error: true,
      );
      return;
    } catch (_) {
      _message('Réinitialisation impossible. Réessayez.', error: true);
      return;
    }
    if (!mounted) return;
    _message(
      done ??
          'Mot de passe réinitialisé. ${user['name']} a reçu un e-mail pour choisir son nouveau mot de passe.',
    );
  }

  /// Une phrase simple, ou un petit message.
  void _message(String text, {bool error = false}) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        backgroundColor: AppColors.fill(error ? AppTheme.red : AppTheme.green),
        content: Text(text),
      ),
    );
  }

  /// Le menu à trois points d'un compte. Le serveur dit ce qui est permis
  /// (champ « can ») ; hors ligne, rien n'est proposé pour protéger les comptes.
  Widget? _accountMenu(Map<String, dynamic> user) {
    final can = user['can'] is Map
        ? Map<String, dynamic>.from(user['can'] as Map)
        : const <String, dynamic>{};
    final actions = <(String, IconData, VoidCallback)>[
      if (!_archived && can['update'] == true)
        ('Modifier', Icons.edit_outlined, () => _openForm(user)),
      if (!_archived && can['reset_password'] == true)
        (
          'Réinitialiser le mot de passe',
          Icons.password_outlined,
          () => _resetPassword(user),
        ),
      if (!_archived && can['delete'] == true)
        ('Archiver', Icons.archive_outlined, () => _archiveOrRestore(user)),
      if (_archived && can['restore'] == true)
        ('Restaurer', Icons.restore_rounded, () => _archiveOrRestore(user)),
    ];
    if (actions.isEmpty) return null;
    return PopupMenuButton<int>(
      tooltip: tr('Actions'),
      icon: const Icon(Icons.more_vert),
      onSelected: (index) => actions[index].$3(),
      itemBuilder: (context) => [
        for (var index = 0; index < actions.length; index++)
          PopupMenuItem<int>(
            value: index,
            child: Row(
              children: [
                Icon(actions[index].$2, size: 20),
                const SizedBox(width: 12),
                Text(actions[index].$1),
              ],
            ),
          ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: widget.embedded
        ? null
        : AppBar(title: const Text('Comptes utilisateurs')),
    // Sans le droit de créer un compte, pas de bouton « + ».
    floatingActionButton: _archived || !_canCreate
        ? null
        : AppFab(
            onPressed: _loading ? null : _openForm,
            tooltip: tr('Créer un utilisateur'),
          ),
    body: RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        // En bas, 96 points de marge : le bouton « + » ne cache plus les
        // trois points de la dernière fiche (vu au téléphone le 22/12/2026).
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
        children: [
          // Le titre est déjà dans la barre du haut : une seule phrase d'aide ici.
          Text(
            'Les comptes autorisés, leurs rôles et leurs accès.',
            style: TextStyle(color: AppTheme.muted),
          ),
          if (_offline)
            Container(
              margin: const EdgeInsets.only(top: 12),
              padding: const EdgeInsets.all(10),
              color: AppTheme.blue.withValues(alpha: .08),
              child: Text(
                'Sans internet — vos changements sont gardés sur le téléphone et envoyés à la prochaine synchronisation.',
                style: TextStyle(color: AppTheme.blue),
              ),
            ),
          const SizedBox(height: 16),
          AppSearchField(
            controller: _search,
            hint: 'Rechercher un utilisateur…',
            options: () => _users.map((item) => '${item['name']}'),
            source: 'users',
            onSubmitted: (_) => _load(),
          ),
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            children: [
              ChoiceChip(
                label: const Text('Utilisateurs actifs'),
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
          else if (_users.isEmpty)
            AppEmptyState(
              collection: _archived ? 'users.archived' : 'users',
              icon: Icons.people_outline,
              title: _archived
                  ? 'Aucun utilisateur archivé'
                  : 'Aucun utilisateur',
              description: _archived
                  ? 'Les comptes archivés apparaîtront ici.'
                  : 'Créez le premier compte autorisé.',
            )
          else
            ..._users.map(
              (user) => Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: Card(
                  child: ListTile(
                    leading: CircleAvatar(
                      child: Text(
                        '${user['name'] ?? '?'}'.trim().isEmpty
                            ? '?'
                            : '${user['name']}'.trim()[0].toUpperCase(),
                      ),
                    ),
                    title: Text(
                      '${user['name']}',
                      style: const TextStyle(fontWeight: FontWeight.w800),
                    ),
                    subtitle: Text(
                      '${user['email']}\n${(user['roles'] as List<dynamic>? ?? const []).whereType<Map>().map((role) => role['name']).join(', ')}',
                    ),
                    isThreeLine: true,
                    // Un seul menu à trois points, avec seulement ce que le serveur permet.
                    trailing: _accountMenu(user),
                  ),
                ),
              ),
            ),
        ],
      ),
    ),
  );
}

/// Explique la règle H-2 dans le formulaire, à la place du mot de passe.
class _HandedPasswordNotice extends StatelessWidget {
  const _HandedPasswordNotice();

  @override
  Widget build(BuildContext context) => Card(
    color: AppTheme.orange.withValues(alpha: .06),
    child: const Padding(
      padding: EdgeInsets.all(14),
      child: Row(
        children: [
          Icon(Icons.key_rounded),
          SizedBox(width: 10),
          Expanded(
            child: Text(
              'Sans internet : l’application fabriquera le mot de passe et vous le montrera une seule fois. Remettez-le en main propre.',
            ),
          ),
        ],
      ),
    ),
  );
}

/// Le prénom et le nom d'un compte. Sans prénom ni nom enregistrés, on coupe le
/// nom complet : premier mot = prénom, le reste = nom (un seul mot : le nom).
(String, String) splitPersonName(Map<String, dynamic>? user) {
  final first = '${user?['first_name'] ?? ''}'.trim();
  final last = '${user?['last_name'] ?? ''}'.trim();
  if (first.isNotEmpty || last.isNotEmpty) return (first, last);
  final words = '${user?['name'] ?? ''}'.trim().split(RegExp(r'\s+'))
    ..removeWhere((word) => word.isEmpty);
  if (words.length < 2) return ('', words.join());
  return (words.first, words.skip(1).join(' '));
}
