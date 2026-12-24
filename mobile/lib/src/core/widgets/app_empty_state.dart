import 'package:flutter/material.dart';

import '../data/never_loaded.dart';
import '../localization/app_texts.dart';
import '../theme/app_tokens.dart';

/// Ce qu'on montre quand il n'y a rien.
class AppEmptyState extends StatelessWidget {
  const AppEmptyState({
    super.key,
    required this.title,
    this.description,
    this.icon = Icons.inbox_outlined,
    this.action,
    this.collection,
  });

  final String title;
  final String? description;
  final IconData icon;
  final Widget? action;

  /// Le nom de la liste gardée : si le téléphone ne l'a jamais reçue, on le
  /// dit, au lieu d'annoncer qu'il n'y a rien.
  final String? collection;

  @override
  Widget build(BuildContext context) {
    final missing = NeverLoaded.has(collection);
    return _content(
      missing ? Icons.cloud_off_outlined : icon,
      missing ? tr(NeverLoaded.title) : title,
      missing ? tr(NeverLoaded.message) : description,
    );
  }

  /// Le dessin, le titre et la phrase, au milieu.
  Widget _content(IconData icon, String title, String? description) => Padding(
    padding: const EdgeInsets.all(AppSpacing.xxl),
    child: Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 36, color: AppColors.primaryText),
        const SizedBox(height: AppSpacing.md),
        Text(title, style: AppTypography.title, textAlign: TextAlign.center),
        if (description != null) ...[
          const SizedBox(height: AppSpacing.xs),
          Text(
            description,
            style: AppTypography.secondary.copyWith(color: AppColors.textMuted),
            textAlign: TextAlign.center,
          ),
        ],
        if (action != null) ...[const SizedBox(height: AppSpacing.lg), action!],
      ],
    ),
  );
}
