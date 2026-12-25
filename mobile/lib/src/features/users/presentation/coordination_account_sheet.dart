import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';

import '../../../core/connectivity/connectivity_service.dart';
import '../../../core/connectivity/server_status.dart';
import '../../../core/localization/app_texts.dart';
import '../../../core/security/account_fields.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../../core/widgets/app_password_field.dart';
import '../../../core/security/password_policy.dart';
import '../../../core/network/form_error.dart';
import '../../organizations/data/organization_service.dart';
import '../data/user_service.dart';
import 'handed_password_dialog.dart';
import '../../../core/widgets/app_select_field.dart';

/// Configuration Mission, rubrique Comptes : depuis « Ma Coordination »,
/// l'Admin Coordination crée un Admin Projet (projet choisi dans la liste des
/// projets de la coordination) ou un Admin Coordination en lecture seule.
/// Même formulaire et mêmes règles que le Web : avec internet, on choisit le
/// mot de passe (sinon personne ne le connaîtrait). Sans internet, règle H-2 :
/// le mot de passe est fabriqué ici et montré une seule fois.
/// Avec [forProject] (bouton « Créer un Admin Projet » d'un projet), le rôle et
/// le projet sont déjà choisis.
Future<bool> openCoordinationAccountSheet(
  BuildContext context, {
  required String organizationId,
  required String missionId,
  Map<String, dynamic>? forProject,
  UserService? users,
  OrganizationService? organizations,
}) async {
  final userService = users ?? UserService();
  final organizationService = organizations ?? OrganizationService();
  final List<Map<String, dynamic>> roles;
  final List<Map<String, dynamic>> projects;
  try {
    roles = (await userService.assignableRoles())
        .where(
          (role) => forProject == null
              ? coordinationAccountRoleLabel('${role['code']}') != null
              : role['code'] == 'project_admin',
        )
        .toList();
    projects = forProject != null
        ? [forProject]
        : await organizationService.projects(
            organizationId: organizationId,
            missionId: missionId,
          );
  } on DioException {
    if (context.mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Connexion requise pour créer un compte.'),
        ),
      );
    }
    return false;
  }
  if (!context.mounted) return false;
  if (roles.isEmpty) {
    // Les rôles viennent du serveur (avec leur numéro) : sans eux, on ne peut
    // pas créer le compte. On le dit au lieu de fermer sans rien dire.
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(
        content: Text(
          'Les rôles ne sont pas encore sur ce téléphone. Connectez-vous une fois à internet, puis réessayez.',
        ),
      ),
    );
    return false;
  }

  // Avec internet, on demande le mot de passe ; sans, il sera fabriqué ici.
  final online =
      ServerStatus.shared.isOnline != false &&
      await ConnectivityService().hasNetwork;
  if (!context.mounted) return false;

  final formKey = GlobalKey<FormState>();
  final firstName = TextEditingController();
  final lastName = TextEditingController();
  final email = TextEditingController();
  final phone = TextEditingController();
  final address = TextEditingController();
  final username = TextEditingController();
  final password = TextEditingController();
  final confirmation = TextEditingController();
  var roleId = roles.firstWhere(
    (role) => role['code'] == 'project_admin',
    orElse: () => roles.first,
  )['id'];
  final givenProject = forProject == null ? null : '${forProject['id']}';
  String? projectId = givenProject;
  String? error;
  var saving = false;
  // Rempli seulement sans internet : le mot de passe à remettre en main propre.
  HandedAccount? handed;
  var handedName = '';

  /// Dit si quelque chose a été écrit ou choisi dans le formulaire.
  bool isDirty() =>
      [
        firstName,
        lastName,
        email,
        phone,
        address,
        username,
        password,
        confirmation,
      ].any((controller) => controller.text.trim().isNotEmpty) ||
      projectId != givenProject;

  /// Le rôle à donner.
  String roleCode() =>
      '${roles.firstWhere((role) => role['id'] == roleId)['code']}';

  final created = await showAppFormSheet<bool>(
    context: context,
    title: forProject == null ? 'Créer un compte' : tr('Créer un Admin Projet'),
    description:
        'L’utilisateur devra changer son mot de passe à la première connexion.',
    builder: (sheetContext) => StatefulBuilder(
      builder: (_, setSheetState) {
        final projectAdmin = roleCode() == 'project_admin';
        Future<void> submit() async {
          if (!formKey.currentState!.validate()) return;
          setSheetState(() {
            saving = true;
            error = null;
          });
          try {
            final data = <String, dynamic>{
              'name':
                  '${AccountFields.tidy(firstName.text)} ${AccountFields.tidy(lastName.text)}',
              'first_name': AccountFields.tidy(firstName.text),
              'last_name': AccountFields.tidy(lastName.text),
              'username': AccountFields.tidyLower(username.text),
              'email': AccountFields.tidyLower(email.text),
              'phone': ?AccountFields.tidyOrNull(phone.text),
              'address': ?AccountFields.tidyOrNull(address.text),
              'role_id': roleId,
              'scope_type': projectAdmin ? 'project' : 'mission',
              'scope_id': projectAdmin ? projectId : missionId,
              'must_change_password': true,
            };

            /// Règle H-2 : mot de passe fabriqué ici, remis en main propre.
            Future<void> createHanded() async {
              handedName = '${data['name']}';
              handed = await userService.createWithHandedPassword(
                data,
                preview: {
                  'roles': [roles.firstWhere((role) => role['id'] == roleId)],
                },
              );
            }

            // Pas de mot de passe choisi : on le fabrique, jamais de compte
            // avec un mot de passe que personne ne connaît.
            if (password.text.isNotEmpty &&
                await ConnectivityService().hasNetwork) {
              try {
                await userService.create({
                  ...data,
                  'password': password.text,
                  'password_confirmation': confirmation.text,
                });
              } on DioException catch (exception) {
                // Le téléphone se croit en ligne mais le serveur ne répond
                // pas : on fait comme sans internet (règle H-2).
                if (exception.response != null) rethrow;
                await createHanded();
              }
            } else {
              await createHanded();
            }
            if (sheetContext.mounted) Navigator.of(sheetContext).pop(true);
          } on DioException catch (exception) {
            if (!sheetContext.mounted) return;
            final data = exception.response?.data;
            setSheetState(() {
              saving = false;
              error = formErrorMessage(
                exception,
                fallback: data is Map && data['message'] != null
                    ? '${data['message']}'
                    : 'Le compte n’a pas pu être créé. Vérifiez la connexion.',
              );
            });
          } catch (_) {
            if (!sheetContext.mounted) return;
            setSheetState(() {
              saving = false;
              error = 'Le compte n’a pas pu être créé. Réessayez.';
            });
          }
        }

        // La garde demande avant de perdre la saisie (croix, retour, à côté).
        return AppFormSheetGuard(
          isDirty: isDirty,
          isBusy: saving,
          child: Form(
            key: formKey,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                // Les cases défilent : le clavier ne cache plus rien.
                Flexible(
                  child: SingleChildScrollView(
                    padding: const EdgeInsets.all(AppSpacing.xl),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(
                          'Informations personnelles',
                          style: AppTypography.label,
                        ),
                        const SizedBox(height: AppSpacing.sm),
                        _field(
                          firstName,
                          'Prénom *',
                          validator: AccountFields.name,
                        ),
                        _field(
                          lastName,
                          'Nom *',
                          validator: AccountFields.name,
                        ),
                        _field(
                          email,
                          'Adresse e-mail *',
                          validator: AccountFields.email,
                          keyboard: TextInputType.emailAddress,
                        ),
                        _field(
                          phone,
                          'Téléphone',
                          keyboard: TextInputType.phone,
                          helper: AccountFields.phoneHelper,
                          validator: AccountFields.phone,
                        ),
                        _field(
                          address,
                          'Adresse',
                          keyboard: TextInputType.streetAddress,
                          validator: AccountFields.address,
                        ),
                        const SizedBox(height: AppSpacing.sm),
                        Text(
                          'Identifiant et sécurité',
                          style: AppTypography.label,
                        ),
                        const SizedBox(height: AppSpacing.sm),
                        _field(
                          username,
                          'Identifiant *',
                          validator: AccountFields.username,
                        ),
                        if (online) ...[
                          AppPasswordField(
                            controller: password,
                            label: 'Mot de passe *',
                            validator: PasswordPolicy.validate,
                          ),
                          const SizedBox(height: AppSpacing.sm),
                          AppPasswordField(
                            controller: confirmation,
                            label: 'Confirmation *',
                            validator: (value) => value == password.text
                                ? null
                                : tr('Les mots de passe diffèrent'),
                          ),
                        ] else
                          Text(
                            'Sans internet, le mot de passe est fabriqué ici et montré une seule fois.',
                            style: AppTypography.caption.copyWith(
                              color: AppColors.textMuted,
                            ),
                          ),
                        const SizedBox(height: AppSpacing.sm),
                        Text(
                          'Rôle et niveau d’accès',
                          style: AppTypography.label,
                        ),
                        const SizedBox(height: AppSpacing.sm),
                        AppSelectField<Object?>(
                          initialValue: roleId,
                          decoration: const InputDecoration(
                            labelText: 'Rôle *',
                          ),
                          items: [
                            for (final role in roles)
                              DropdownMenuItem(
                                value: role['id'],
                                child: Text(
                                  coordinationAccountRoleLabel(
                                    '${role['code']}',
                                  )!,
                                ),
                              ),
                          ],
                          onChanged: saving
                              ? null
                              : (value) => setSheetState(() {
                                  roleId = value;
                                  projectId = givenProject;
                                }),
                        ),
                        if (!projectAdmin)
                          Padding(
                            padding: const EdgeInsets.only(top: AppSpacing.xs),
                            child: Text(
                              'Voit les mêmes informations que la coordination, sans pouvoir créer, modifier ni supprimer.',
                              style: AppTypography.caption.copyWith(
                                color: AppColors.textMuted,
                              ),
                            ),
                          ),
                        if (projectAdmin) ...[
                          const SizedBox(height: AppSpacing.md),
                          AppSelectField<String>(
                            initialValue: projectId,
                            decoration: const InputDecoration(
                              labelText: 'Projet *',
                            ),
                            items: [
                              for (final project in projects)
                                DropdownMenuItem(
                                  value: '${project['id']}',
                                  child: Text(
                                    '${project['name']} (${project['code']})',
                                  ),
                                ),
                            ],
                            validator: (value) => value == null
                                ? tr('Choisissez un projet de la coordination')
                                : null,
                            onChanged: saving
                                ? null
                                : (value) =>
                                      setSheetState(() => projectId = value),
                          ),
                        ],
                        if (error != null) ...[
                          const SizedBox(height: AppSpacing.md),
                          Text(
                            error!,
                            style: AppTypography.secondary.copyWith(
                              color: AppColors.dangerText,
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                ),
                const Divider(height: 1),
                Padding(
                  padding: const EdgeInsets.all(AppSpacing.lg),
                  child: Row(
                    children: [
                      Expanded(
                        child: AppButton.cancel(
                          onPressed: saving
                              ? null
                              : () => Navigator.of(sheetContext).pop(),
                        ),
                      ),
                      const SizedBox(width: AppSpacing.sm),
                      Expanded(
                        child: AppButton.save(
                          label: 'Créer le compte',
                          loading: saving,
                          onPressed: saving ? null : submit,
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
  for (final controller in [
    firstName,
    lastName,
    email,
    phone,
    address,
    username,
    password,
    confirmation,
  ]) {
    controller.dispose();
  }
  final account = handed;
  if (account != null && context.mounted) {
    await showHandedPasswordDialog(
      context,
      personName: handedName,
      password: account.password,
      synced: account.synced,
    );
  }
  return created ?? false;
}

/// Libellé des rôles proposés à la Coordination (null : rôle non proposé).
String? coordinationAccountRoleLabel(String code) => switch (code) {
  'project_admin' => tr('Admin Projet'),
  'coordination_admin' => tr('Admin Coordination (lecture seule)'),
  _ => null,
};

/// Une case du formulaire.
Widget _field(
  TextEditingController controller,
  String label, {
  required String? Function(String?) validator,
  TextInputType? keyboard,
  String? helper,
}) => Padding(
  padding: const EdgeInsets.only(bottom: AppSpacing.sm),
  child: TextFormField(
    controller: controller,
    keyboardType: keyboard,
    decoration: InputDecoration(labelText: label, helperText: helper),
    validator: validator,
  ),
);
