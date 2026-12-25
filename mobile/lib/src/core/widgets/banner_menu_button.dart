import 'package:flutter/material.dart';

import '../theme/app_tokens.dart';
import '../localization/app_texts.dart';

/// Le bouton « Menu principal », en blanc sur la bande bleue du haut.
///
/// Il ouvre le menu de côté de la page. Sur tablette, ce menu est toujours
/// visible : le bouton ne sert à rien, alors on ne le montre pas.
class BannerMenuButton extends StatelessWidget {
  const BannerMenuButton({super.key});

  @override
  Widget build(BuildContext context) {
    if (MediaQuery.sizeOf(context).width >= AppBreakpoints.tablet) {
      return const SizedBox.shrink();
    }
    return Padding(
      padding: const EdgeInsets.only(right: 12),
      child: IconButton(
        tooltip: tr('Menu principal'),
        onPressed: Scaffold.of(context).openDrawer,
        // Même taille et même forme que sur l'accueil de la FOSA.
        style: IconButton.styleFrom(
          minimumSize: const Size.square(44),
          fixedSize: const Size.square(44),
          foregroundColor: Colors.white,
          backgroundColor: Colors.white.withValues(alpha: .14),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(13),
          ),
        ),
        icon: const Icon(Icons.menu_rounded, size: 24),
      ),
    );
  }
}
