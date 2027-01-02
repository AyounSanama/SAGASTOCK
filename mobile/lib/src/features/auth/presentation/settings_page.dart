import 'package:dio/dio.dart';
import '../../../core/widgets/app_centered.dart';
import '../../../core/localization/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';

import '../../../core/localization/app_locale.dart';
import '../../../core/localization/app_texts.dart';
import '../../../core/theme/app_appearance.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_badge.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/app_navigation_drawer.dart';
import '../../../core/widgets/app_password_field.dart';
import '../../../core/widgets/app_select_field.dart';
import '../../../core/widgets/app_text_field.dart';
import '../data/auth_service.dart';
import '../data/rights_service.dart';
import '../../coordination/data/coordination_service.dart';
import '../../coordination/presentation/blocked_accounts_card.dart';
import 'rights_card.dart';

/// Les réglages de la personne : apparence, langue, double authentification,
/// et les droits du niveau juste en dessous.
class SettingsPage extends StatefulWidget {
  const SettingsPage({this.auth, this.rights, this.coordination, super.key});

  /// Donnés seulement par les tests.
  final AuthService? auth;
  final RightsService? rights;
  final CoordinationService? coordination;

  @override
  State<SettingsPage> createState() => _SettingsPageState();
}

/// Ce que « SettingsPage » retient pendant qu'on s'en sert.
class _SettingsPageState extends State<SettingsPage> {
  late final AuthService _auth = widget.auth ?? AuthService();
  final _password = TextEditingController();
  final _code = TextEditingController();

  late final RightsService _rights = widget.rights ?? RightsService();

  late final CoordinationService _coordination =
      widget.coordination ?? CoordinationService();

  /// Vrai pour la Coordination : elle débloque les comptes.
  bool _isCoordination = false;

  /// Vrai si la personne a des droits à régler chez le niveau du dessous.
  bool _isChief = false;
  bool _enabled = false;
  bool _required = false;
  bool _busy = false;

  /// Vrai quand la personne a touché « Désactiver ».
  bool _disabling = false;

  /// La clé à recopier, pendant l'activation seulement.
  String? _secret;

  /// Les codes de secours, montrés une seule fois.
  List<String> _recovery = const [];
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _password.dispose();
    _code.dispose();
    super.dispose();
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load() async {
    final user = await _auth.cachedUser();
    if (!mounted) return;
    setState(() {
      _enabled = user?['two_factor_enabled'] == true;
      _required = user?['two_factor_setup_required'] == true;
      _isChief = RightsService.concerns(user);
      _isCoordination =
          '${user?['role'] ?? ''}'.toLowerCase() == 'coordination_admin';
    });
  }

  /// Montre un petit message en bas.
  void _say(String text) => ScaffoldMessenger.of(
    context,
  ).showSnackBar(SnackBar(content: Text(tr(text))));

  /// Change le mode clair ou sombre.
  Future<void> _setTheme(String value) async {
    AppAppearance.apply(value);
    await _auth.updateTheme(value);
  }

  /// Change la langue.
  Future<void> _setLanguage(String? value) async {
    if (value == null) return;
    AppLocale.apply(value);
    try {
      await _auth.updatePreferredLocale(value);
    } catch (_) {
      if (mounted) {
        _say(
          'Langue gardée sur ce téléphone seulement : le serveur l’a refusée.',
        );
      }
    }
  }

  /// Fait une demande au serveur, avec un seul endroit pour les erreurs.
  Future<void> _ask(Future<void> Function() action) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await action();
    } on DioException catch (error) {
      _error = _messageOf(error);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  /// Une phrase simple pour cette erreur.
  String _messageOf(DioException error) {
    // La double authentification se règle avec le serveur : pas de file.
    if (error.response == null) {
      return 'Pas d’Internet : la double authentification se règle avec le serveur. Réessayez une fois connecté.';
    }
    if (error.response!.statusCode == 429) {
      return 'Trop d’essais. Attendez une minute puis réessayez.';
    }
    final data = error.response!.data;
    if (data is Map) {
      final errors = data['errors'];
      if (errors is Map && errors.isNotEmpty) {
        final first = errors.values.first;
        if (first is List && first.isNotEmpty) return '${first.first}';
      }
      if (data['message'] != null) return '${data['message']}';
    }
    return 'Action refusée par le serveur.';
  }

  /// Commence.
  Future<void> _start() => _ask(() async {
    _secret = await _auth.startTwoFactor(_password.text);
    _password.clear();
  });

  /// Demande si on est sûr.
  Future<void> _confirm() => _ask(() async {
    _recovery = await _auth.confirmTwoFactor(_code.text.trim());
    _secret = null;
    _code.clear();
    _enabled = true;
    _required = false;
  });

  /// Éteint le code à six chiffres.
  Future<void> _disable() => _ask(() async {
    await _auth.disableTwoFactor(_password.text, _code.text.trim());
    _password.clear();
    _code.clear();
    _enabled = false;
    _disabling = false;
  });

  @override
  Widget build(BuildContext context) => Scaffold(
    drawer: AppNavigationDrawer.forPage(context),
    appBar: AppBar(title: Text(tr('Paramètres'))),
    body: AppCentered(
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_required) ...[
            Text(
              tr(
                'La double authentification est obligatoire. Activez-la pour continuer.',
              ),
              style: TextStyle(
                color: AppColors.dangerText,
                fontWeight: FontWeight.w600,
              ),
            ),
            const SizedBox(height: 16),
          ],
          AppCard(
            title: tr('Apparence'),
            description: tr('« Système » suit le réglage de votre téléphone.'),
            child: Align(
              alignment: Alignment.centerLeft,
              child: AppChoiceButton<String>(
                icon: switch (AppAppearance.choice.value) {
                  'light' => Icons.light_mode_outlined,
                  'dark' => Icons.dark_mode_outlined,
                  _ => Icons.smartphone_outlined,
                },
                choices: [
                  DropdownMenuItem(value: 'light', child: Text(tr('Clair'))),
                  DropdownMenuItem(value: 'dark', child: Text(tr('Sombre'))),
                  DropdownMenuItem(value: 'system', child: Text(tr('Système'))),
                ],
                selected: AppAppearance.choice.value,
                onChanged: (value) => _setTheme(value!),
              ),
            ),
          ),
          const SizedBox(height: 16),
          AppCard(
            title: tr('Langue'),
            description: tr(
              'Toute l’application suit ce choix. Les e-mails et les rapports téléchargés restent en français.',
            ),
            child: Align(
              alignment: Alignment.centerLeft,
              child: AppChoiceButton<String>(
                icon: Icons.language_outlined,
                choices: const [
                  DropdownMenuItem(value: 'fr', child: Text('FR (Français)')),
                  DropdownMenuItem(value: 'en', child: Text('EN (English)')),
                ],
                selected: AppLocale.preferredCode.value,
                onChanged: _setLanguage,
              ),
            ),
          ),
          const SizedBox(height: 16),
          AppCard(
            title: tr('Double authentification'),
            description: tr(
              'En plus du mot de passe, un code de votre téléphone est demandé à chaque connexion.',
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: _twoFactor(),
            ),
          ),
          // Tant que la double authentification manque, le serveur refuse le reste.
          if (_isCoordination && !_required) ...[
            const SizedBox(height: 16),
            BlockedAccountsCard(service: _coordination),
          ],
          if (_isChief && !_required) ...[
            const SizedBox(height: 16),
            RightsCard(service: _rights),
          ],
        ],
      ),
    ),
  );

  /// La partie « code à six chiffres ».
  List<Widget> _twoFactor() => [
    Align(
      alignment: Alignment.centerLeft,
      child: AppBadge(
        label: tr(_enabled ? 'Active' : 'Inactive'),
        variant: _enabled ? AppBadgeVariant.success : AppBadgeVariant.neutral,
      ),
    ),
    const SizedBox(height: 14),
    if (_recovery.isNotEmpty)
      ..._recoveryCodes()
    else if (_secret != null)
      ..._activation(_secret!)
    else if (_enabled && !_disabling)
      AppButton.cancel(
        label: 'Désactiver',
        onPressed: () => setState(() => _disabling = true),
      )
    else ...[
      AppPasswordField(label: 'Mot de passe actuel', controller: _password),
      const SizedBox(height: 12),
      if (_enabled) ...[_codeField(), const SizedBox(height: 12)],
      _enabled
          ? AppButton.delete(
              label: 'Désactiver',
              icon: Icons.lock_open_rounded,
              loading: _busy,
              onPressed: _disable,
            )
          : AppButton.save(
              label: 'Activer',
              icon: Icons.shield_outlined,
              loading: _busy,
              onPressed: _start,
            ),
    ],
    if (_error != null) ...[
      const SizedBox(height: 12),
      Text(tr(_error!), style: TextStyle(color: AppColors.dangerText)),
    ],
  ];

  /// La case du code.
  Widget _codeField() => AppTextField(
    label: 'Code à 6 chiffres',
    controller: _code,
    prefixIcon: Icons.shield_outlined,
    autofillHints: const [AutofillHints.oneTimeCode],
  );

  /// Les étapes pour allumer le code à six chiffres.
  List<Widget> _activation(String secret) => [
    Text(
      tr(
        '1. Ouvrez votre application d’authentification et ajoutez un compte avec cette clé.',
      ),
    ),
    const SizedBox(height: 8),
    SelectableText(
      // Par groupes de quatre lettres : plus facile à recopier.
      secret.replaceAllMapped(RegExp('.{4}'), (part) => '${part[0]} ').trim(),
      style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700),
    ),
    const SizedBox(height: 8),
    AppButton.text(
      label: 'Copier la clé',
      icon: Icons.copy_rounded,
      onPressed: () async {
        await Clipboard.setData(ClipboardData(text: secret));
        if (mounted) _say('Clé copiée.');
      },
    ),
    const SizedBox(height: 8),
    Text(tr('2. Écrivez ici le code à 6 chiffres qu’elle affiche.')),
    const SizedBox(height: 8),
    _codeField(),
    const SizedBox(height: 12),
    AppButton.validate(label: 'Valider', loading: _busy, onPressed: _confirm),
  ];

  /// Les codes de secours, montrés une seule fois.
  List<Widget> _recoveryCodes() => [
    Text(
      tr('Codes de secours'),
      style: const TextStyle(fontWeight: FontWeight.w700),
    ),
    const SizedBox(height: 6),
    Text(
      tr(
        'Notez ces codes sur papier. Chacun sert une seule fois si vous perdez votre téléphone. Ils ne seront plus affichés.',
      ),
    ),
    const SizedBox(height: 10),
    for (final code in _recovery)
      Padding(
        padding: const EdgeInsets.symmetric(vertical: 3),
        child: Text(
          code,
          style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w700),
        ),
      ),
    const SizedBox(height: 12),
    AppButton.validate(
      label: 'J’ai noté mes codes',
      onPressed: () {
        setState(() => _recovery = const []);
        // Le routeur emmène vers la bonne page d'accueil.
        context.go('/home');
      },
    ),
  ];
}
