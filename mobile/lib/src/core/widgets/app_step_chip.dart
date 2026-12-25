import '../localization/app_texts.dart';
import '../localization/material.dart';

import '../theme/app_tokens.dart';

/// Une étape d'un parcours (« 1. Informations », « 2. Comptage »…), en
/// Vert Vie comme le veut la charte, et comme sur le site :
/// - étape faite : contour vert et une coche verte ;
/// - étape en cours : fond vert doux et contour vert épais ;
/// - étape à venir : contour gris, texte gris.
class AppStepChip extends StatelessWidget {
  const AppStepChip({
    required this.index,
    required this.label,
    required this.current,
    required this.onTap,
    super.key,
  });

  /// La place de l'étape, en partant de 0.
  final int index;

  /// Le nom de l'étape, sans son numéro.
  final String label;

  /// L'étape où l'on est maintenant.
  final int current;

  /// Ce qu'on fait quand on touche l'étape.
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final done = index < current;
    final active = index == current;
    return Semantics(
      button: true,
      selected: active,
      label: '${index + 1}. ${tr(label)}${done ? tr(', faite') : ''}',
      excludeSemantics: true,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadius.pill),
        child: Container(
          constraints: const BoxConstraints(minHeight: 40),
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
          decoration: BoxDecoration(
            color: active ? AppColors.stepSoft : AppColors.surface,
            borderRadius: BorderRadius.circular(AppRadius.pill),
            border: Border.all(
              color: done || active ? AppColors.step : AppColors.border,
              width: active ? 2 : 1,
            ),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (done) ...[
                const Icon(
                  Icons.check_rounded,
                  size: 16,
                  color: AppColors.step,
                ),
                const SizedBox(width: 4),
              ],
              Text(
                '${index + 1}. $label',
                style: TextStyle(
                  fontFamily: AppTypography.family,
                  fontSize: 13,
                  fontWeight: active ? FontWeight.w600 : FontWeight.w500,
                  color: done || active ? AppColors.text : AppColors.textMuted,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
