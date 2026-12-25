import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';
import '../../../core/access/application_access.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_password_field.dart';
import '../../../core/security/password_policy.dart';
import 'package:go_router/go_router.dart';
import '../data/auth_service.dart';

/// La page pour changer son mot de passe.
class ChangePasswordPage extends StatefulWidget {
  const ChangePasswordPage({super.key});
  @override
  State<ChangePasswordPage> createState() => _ChangePasswordPageState();
}

/// Ce que « ChangePasswordPage » retient pendant qu'on s'en sert.
class _ChangePasswordPageState extends State<ChangePasswordPage> {
  final _current = TextEditingController(),
      _password = TextEditingController(),
      _confirmation = TextEditingController();
  bool _loading = false;
  String? _error;
  @override
  void dispose() {
    _current.dispose();
    _password.dispose();
    _confirmation.dispose();
    super.dispose();
  }

  /// Vérifie, puis envoie.
  Future<void> _submit() async {
    // On dit exactement ce qui ne va pas (trop court, trop connu…).
    final problem =
        PasswordPolicy.validate(_password.text) ??
        (_password.text == _confirmation.text
            ? null
            : 'Les deux mots de passe sont différents.');
    if (problem != null) {
      setState(() => _error = problem);
      return;
    }
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final auth = AuthService();
      await auth.changePassword(
        currentPassword: _current.text,
        password: _password.text,
      );
      // La page d'accueil dépend du rôle (Admin SAGO, autres comptes…).
      final user = await auth.cachedUser();
      if (mounted) {
        context.go(ApplicationAccess.landingPath(user));
      }
    } catch (error) {
      if (mounted) {
        setState(() => _error = changePasswordErrorMessage(error));
      }
    } finally {
      if (mounted) {
        setState(() => _loading = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Changer le mot de passe')),
    body: ListView(
      padding: const EdgeInsets.all(24),
      children: [
        Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 440),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Text(
                  'Pour prot\u00e9ger votre compte, remplacez le mot de passe temporaire avant de continuer.',
                ),
                const SizedBox(height: 20),
                AppPasswordField(
                  controller: _current,
                  label: 'Mot de passe actuel',
                ),
                const SizedBox(height: 14),
                AppPasswordField(
                  controller: _password,
                  label: 'Nouveau mot de passe',
                ),
                const SizedBox(height: 14),
                AppPasswordField(
                  controller: _confirmation,
                  label: 'Confirmer le mot de passe',
                ),
                if (_error != null)
                  Padding(
                    padding: const EdgeInsets.only(top: 12),
                    child: Text(
                      _error!,
                      style: TextStyle(
                        color: Theme.of(context).colorScheme.error,
                      ),
                    ),
                  ),
                const SizedBox(height: 18),
                AppButton.save(
                  label: 'Enregistrer le nouveau mot de passe',
                  icon: Icons.lock_reset_rounded,
                  loading: _loading,
                  expanded: true,
                  onPressed: _submit,
                ),
              ],
            ),
          ),
        ),
      ],
    ),
  );
}

/// La bonne phrase quand le changement de mot de passe échoue.
/// Sans réseau, on ne dit pas que le mot de passe est faux.
String changePasswordErrorMessage(Object error) {
  if (error is DioException) {
    final status = error.response?.statusCode;
    if (error.response == null) {
      return 'Pas de connexion au serveur. Le mot de passe ne peut être changé qu’avec internet. Réessayez quand le réseau revient.';
    }
    if (status == 422) {
      final data = error.response?.data;
      if (data is Map) {
        final errors = data['errors'];
        if (errors is Map) {
          for (final value in errors.values) {
            if (value is List && value.isNotEmpty) return '${value.first}';
            if (value is String && value.trim().isNotEmpty) return value;
          }
        }
        final message = data['message'];
        if (message is String && message.trim().isNotEmpty) return message;
      }
      return 'Mot de passe actuel incorrect ou nouveau mot de passe invalide.';
    }
  }
  return AuthService.messageFor(error);
}
