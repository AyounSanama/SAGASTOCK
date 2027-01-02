import '../localization/app_texts.dart';
import '../localization/material.dart';

import '../theme/app_tokens.dart';
import 'whole_word.dart';

/// Les couleurs possibles d'un chiffre.
enum AppKpiTone { orange, green, red, blue }

/// Une carte avec un grand chiffre.
class AppKpiCard extends StatelessWidget {
  const AppKpiCard({
    super.key,
    required this.label,
    required this.value,
    required this.icon,
    this.caption,
    this.onTap,
    this.tone = AppKpiTone.orange,
  });

  final String label;
  final String value;
  final IconData icon;
  final String? caption;
  final VoidCallback? onTap;
  final AppKpiTone tone;

  /// La hauteur de la carte : plus haute avec les « grands textes ».
  static double heightFor(BuildContext context) =>
      34 + MediaQuery.textScalerOf(context).scale(94);

  /// Choisit la couleur.
  Color get _color => switch (tone) {
    AppKpiTone.orange => AppColors.primaryText,
    AppKpiTone.green => AppColors.success,
    AppKpiTone.red => AppColors.danger,
    AppKpiTone.blue => AppColors.infoText,
  };

  @override
  Widget build(BuildContext context) {
    final color = _color;
    // « Grands textes » : l'image laisse plus de place aux mots.
    final bigText = MediaQuery.textScalerOf(context).scale(10) > 11.5;
    final iconBox = bigText ? 30.0 : 42.0;
    return Semantics(
      button: onTap != null,
      label: '${tr(label)} : ${tr(value)}',
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadius.lg),
        child: Ink(
          height: heightFor(context),
          padding: const EdgeInsets.all(AppSpacing.lg),
          decoration: BoxDecoration(
            color: AppColors.surface,
            border: Border.all(color: AppColors.border),
            borderRadius: BorderRadius.circular(AppRadius.lg),
            boxShadow: const [
              BoxShadow(
                color: Color(0x0D1C1F23),
                blurRadius: 18,
                offset: Offset(0, 6),
              ),
            ],
          ),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: iconBox,
                height: iconBox,
                decoration: BoxDecoration(
                  color: color.withValues(alpha: .10),
                  borderRadius: BorderRadius.circular(AppRadius.md),
                ),
                child: Icon(icon, color: color, size: AppSizes.icon),
              ),
              SizedBox(width: bigText ? AppSpacing.sm : AppSpacing.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    WholeWord(
                      text: tr(label),
                      child: Text(
                        label,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: AppTypography.label.copyWith(
                          color: AppColors.textMuted,
                        ),
                      ),
                    ),
                    const Spacer(),
                    Text(
                      value,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppTypography.pageTitle.copyWith(
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    if (caption?.isNotEmpty == true)
                      Text(
                        caption!,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: AppTypography.caption.copyWith(
                          color: AppColors.textMuted,
                        ),
                      ),
                  ],
                ),
              ),
              if (onTap != null)
                Icon(Icons.arrow_outward, size: 18, color: AppColors.textMuted),
            ],
          ),
        ),
      ),
    );
  }
}
