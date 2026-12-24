import 'package:flutter/material.dart';

import '../theme/app_tokens.dart';

/// Le nom « PharmaCare », avec ses deux couleurs.
class PharmaCareWordmark extends StatelessWidget {
  const PharmaCareWordmark({
    super.key,
    this.fontSize = 24,
    this.textAlign = TextAlign.center,
    this.onDark = false,
  });

  final double fontSize;
  final TextAlign textAlign;

  /// Vrai sur le menu bleu : tout le nom est blanc (logo « négatif » de la
  /// charte), comme sur le site.
  final bool onDark;

  @override
  Widget build(BuildContext context) {
    return Text.rich(
      TextSpan(
        children: [
          TextSpan(
            text: 'Pharma',
            // Mêmes couleurs que la page de connexion du site.
            style: TextStyle(
              color: onDark ? Colors.white : AppColors.primaryText,
            ),
          ),
          TextSpan(
            text: 'Care',
            // « Care » vert #2E7D32, comme la page de connexion du site
            // (plus clair en mode sombre, là aussi comme le site).
            style: TextStyle(
              color: onDark ? Colors.white : AppColors.successText,
            ),
          ),
        ],
      ),
      maxLines: 1,
      textAlign: textAlign,
      style: TextStyle(
        fontSize: fontSize,
        // Même épaisseur et même resserrement que le site (800, -0,02 em).
        fontWeight: FontWeight.w800,
        letterSpacing: -.02 * fontSize,
      ),
    );
  }
}
