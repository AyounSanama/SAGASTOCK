import '../localization/material.dart';

import '../localization/app_texts.dart';
import '../theme/app_tokens.dart';
import '../widgets/app_button.dart';
import 'local_database_status.dart';

/// Cache l'application quand la base du téléphone ne peut pas s'ouvrir.
/// Les pages restent en dessous : elles reprennent après « Réessayer ».
class LocalDatabaseGate extends StatelessWidget {
  const LocalDatabaseGate({required this.child, super.key});

  final Widget child;

  @override
  Widget build(BuildContext context) => ValueListenableBuilder<bool>(
    valueListenable: LocalDatabaseStatus.blocked,
    child: child,
    builder: (context, blocked, child) => Stack(
      children: [
        ExcludeSemantics(
          excluding: blocked,
          child: ExcludeFocus(excluding: blocked, child: child!),
        ),
        if (blocked) const Positioned.fill(child: _BlockedPage()),
      ],
    ),
  );
}

/// La page qui explique le blocage.
class _BlockedPage extends StatelessWidget {
  const _BlockedPage();

  @override
  Widget build(BuildContext context) => Material(
    color: AppColors.background,
    child: SafeArea(
      child: Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 360),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(
                  Icons.lock_outline,
                  size: 48,
                  color: AppColors.primaryText,
                ),
                const SizedBox(height: 16),
                Text(
                  tr('Les données de ce téléphone sont verrouillées'),
                  style: Theme.of(context).textTheme.titleLarge,
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: 8),
                Text(
                  tr(
                    'Rien n’a été effacé. Redémarrez le téléphone, puis touchez « Réessayer ».',
                  ),
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: 8),
                Text(
                  tr(
                    'Ne désinstallez pas PharmaCare : le travail pas encore envoyé serait perdu. Si ce message revient, appelez votre responsable.',
                  ),
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: 24),
                AppButton.primary(
                  label: tr('Réessayer'),
                  expanded: true,
                  onPressed: LocalDatabaseStatus.retry,
                ),
              ],
            ),
          ),
        ),
      ),
    ),
  );
}
