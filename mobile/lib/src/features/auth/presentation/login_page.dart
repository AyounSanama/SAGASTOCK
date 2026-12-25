import '../../../core/localization/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/access/application_access.dart';
import '../../../core/localization/app_locale.dart';
import '../../../core/localization/app_texts.dart';
import '../../../core/theme/app_appearance.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/app_text_field.dart';
import '../../../core/widgets/app_password_field.dart';
import '../../../core/widgets/pharmacare_wordmark.dart';
import '../../../core/theme/app_tokens.dart';
import '../data/auth_service.dart';

/// La page de connexion.
class LoginPage extends StatefulWidget {
  const LoginPage({super.key});
  @override
  State<LoginPage> createState() => _LoginPageState();
}

/// Ce que « LoginPage » retient pendant qu'on s'en sert.
class _LoginPageState extends State<LoginPage> {
  final _formKey = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _code = TextEditingController();
  final _auth = AuthService();
  bool _loading = false;

  /// Vrai quand le serveur a demandé le code du téléphone.
  bool _needsCode = false;
  String? _error;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    _code.dispose();
    super.dispose();
  }

  /// Vérifie, puis envoie.
  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final user = await _auth.login(
        email: _email.text.trim(),
        password: _password.text,
        twoFactorCode: _needsCode ? _code.text.trim() : null,
      );
      if (mounted) {
        AppLocale.apply('${user['preferred_locale'] ?? 'fr'}');
        AppAppearance.apply(user['theme_preference'] as String?);
        context.go(ApplicationAccess.landingPath(user));
      }
    } on TwoFactorRequiredException {
      // Le mot de passe est bon : on montre la case du code.
      if (mounted) setState(() => _needsCode = true);
    } catch (error) {
      if (mounted) setState(() => _error = AuthService.messageFor(error));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(16),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: AppCard(
                padding: const EdgeInsets.all(AppSpacing.xl),
                child: Form(
                  key: _formKey,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      // L'image a un fond blanc : on arrondit ses coins pour le mode sombre.
                      Center(
                        child: ClipRRect(
                          borderRadius: BorderRadius.circular(12),
                          child: Image.asset(
                            'assets/images/pharmacare-logo.png',
                            height: 52,
                            fit: BoxFit.contain,
                            semanticLabel: tr('Logo PharmaCare'),
                          ),
                        ),
                      ),
                      const SizedBox(height: 2),
                      const PharmaCareWordmark(fontSize: 26),
                      ValueListenableBuilder<String>(
                        valueListenable: AppLocale.preferredCode,
                        builder: (context, _, _) => Text(
                          AppLocale.tagline,
                          textAlign: TextAlign.center,
                          style: TextStyle(color: AppColors.textMuted),
                        ),
                      ),
                      const SizedBox(height: 8),
                      AppTextField(
                        label: 'Adresse e-mail ou identifiant',
                        controller: _email,
                        keyboardType: TextInputType.emailAddress,
                        textInputAction: TextInputAction.next,
                        autofillHints: const [
                          AutofillHints.username,
                          AutofillHints.email,
                        ],
                        prefixIcon: Icons.mail_outline,
                        validator: (value) =>
                            value == null || value.trim().isEmpty
                            ? tr('Adresse e-mail ou identifiant requis')
                            : null,
                      ),
                      const SizedBox(height: 8),
                      AppPasswordField(
                        label: 'Mot de passe',
                        controller: _password,
                        // Caché au départ ; l'œil permet de voir ce qu'on écrit.
                        textInputAction: TextInputAction.done,
                        autofillHints: const [AutofillHints.password],
                        validator: (value) => value == null || value.isEmpty
                            ? tr('Mot de passe requis')
                            : null,
                        onSubmitted: (_) => _submit(),
                      ),
                      if (_needsCode) ...[
                        const SizedBox(height: 8),
                        Text(
                          tr(
                            'Écrivez le code affiché par votre application d’authentification, ou un code de secours.',
                          ),
                          style: AppTypography.secondary,
                        ),
                        const SizedBox(height: 8),
                        AppTextField(
                          label: 'Code à 6 chiffres',
                          controller: _code,
                          prefixIcon: Icons.shield_outlined,
                          autofillHints: const [AutofillHints.oneTimeCode],
                          validator: (value) =>
                              value == null || value.trim().isEmpty
                              ? tr('Code requis')
                              : null,
                          onSubmitted: (_) => _submit(),
                        ),
                      ],
                      if (_error != null)
                        Container(
                          margin: const EdgeInsets.only(top: AppSpacing.sm),
                          padding: const EdgeInsets.symmetric(
                            horizontal: AppSpacing.md,
                            vertical: AppSpacing.sm,
                          ),
                          decoration: BoxDecoration(
                            color: AppColors.danger.withValues(alpha: .08),
                            borderRadius: BorderRadius.circular(AppRadius.md),
                          ),
                          child: Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Icon(
                                Icons.error_outline,
                                size: 18,
                                color: AppColors.danger,
                              ),
                              const SizedBox(width: AppSpacing.sm),
                              Expanded(
                                child: Text(
                                  tr(_error!),
                                  style: AppTypography.secondary.copyWith(
                                    color: AppColors.danger,
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),
                      Align(
                        alignment: Alignment.centerRight,
                        child: AppButton.text(
                          compact: true,
                          label: 'Mot de passe oublié ?',
                          icon: Icons.help_outline_rounded,
                          onPressed: () => context.push('/forgot-password'),
                        ),
                      ),
                      const SizedBox(height: 4),
                      AppButton.primary(
                        label: 'Se connecter',
                        icon: Icons.login_rounded,
                        loading: _loading,
                        expanded: true,
                        onPressed: _submit,
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
