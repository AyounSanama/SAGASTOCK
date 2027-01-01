import '../localization/material.dart';
import '../theme/app_tokens.dart';

/// Dit comment la personne recevra son mot de passe. Personne ne le choisit :
/// avec internet, le serveur le fabrique et l'envoie par e-mail ; sans
/// internet, le téléphone le fabrique et le montre une seule fois (règle H-2).
class PasswordNotice extends StatelessWidget {
  const PasswordNotice({required this.mailed, super.key});

  /// Vrai si le mot de passe part par e-mail.
  final bool mailed;

  @override
  Widget build(BuildContext context) => Card(
    color: AppColors.primarySoft,
    child: ListTile(
      leading: Icon(
        mailed ? Icons.mark_email_read_outlined : Icons.key_rounded,
      ),
      title: const Text('Mot de passe généré automatiquement'),
      subtitle: Text(
        mailed
            ? 'La personne reçoit son identifiant et son mot de passe par e-mail. Elle le change à sa première connexion.'
            : 'Sans internet : l’application fabriquera le mot de passe et vous le montrera une seule fois. Remettez-le en main propre.',
      ),
    ),
  );
}
