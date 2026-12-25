import '../../../core/localization/material.dart';

import '../../../core/theme/app_theme.dart';

/// Règle H-2 : montre une seule fois le mot de passe d'un compte créé sans
/// internet. Le responsable le remet aussitôt, en main propre, à la personne.
/// Une fois la fenêtre fermée, le mot de passe n'existe plus nulle part sur
/// le téléphone.
Future<void> showHandedPasswordDialog(
  BuildContext context, {
  required String personName,
  required String password,
  required bool synced,
}) {
  return showDialog<void>(
    context: context,
    barrierDismissible: false,
    builder: (dialogContext) => AlertDialog(
      icon: const Icon(Icons.key_rounded),
      title: const Text('Mot de passe à remettre'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text('Donnez ce mot de passe à $personName, en main propre.'),
          const SizedBox(height: 14),
          // Gros caractères faciles à lire et à recopier sur papier.
          Container(
            padding: const EdgeInsets.symmetric(vertical: 16, horizontal: 12),
            decoration: BoxDecoration(
              color: AppTheme.orange.withValues(alpha: .08),
              borderRadius: BorderRadius.circular(12),
            ),
            child: SelectableText(
              password,
              key: const ValueKey('handed-password'),
              textAlign: TextAlign.center,
              style: const TextStyle(
                fontSize: 26,
                fontWeight: FontWeight.w700,
                letterSpacing: 2,
                fontFamily: 'monospace',
              ),
            ),
          ),
          const SizedBox(height: 14),
          const Text(
            'Il ne sera plus jamais affiché. La personne devra le changer à sa première connexion.',
          ),
          const SizedBox(height: 8),
          Text(
            synced
                ? 'Le compte est déjà actif sur le serveur.'
                : 'Le compte sera actif dès votre prochaine synchronisation.',
            style: const TextStyle(fontWeight: FontWeight.w600),
          ),
        ],
      ),
      actions: [
        FilledButton(
          onPressed: () => Navigator.of(dialogContext).pop(),
          child: const Text('C’est remis'),
        ),
      ],
    ),
  );
}
