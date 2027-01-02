import '../localization/material.dart';

import '../theme/app_tokens.dart';

/// La bande sombre en haut des écrans d'administration, comme sur la
/// Coordination : le rôle en petit, le titre en grand, des onglets dessous.
class AppBannerBar extends StatelessWidget implements PreferredSizeWidget {
  const AppBannerBar({
    required this.title,
    this.overline,
    this.subtitle,
    this.tabs,
    this.actions = const [],
    this.leading,
    super.key,
  });

  final String title;
  final String? overline;
  final String? subtitle;

  /// Des onglets sous le titre (facultatif).
  final TabBar? tabs;
  final List<Widget> actions;

  /// Un bouton à gauche du titre, par exemple le menu (facultatif).
  final Widget? leading;

  /// Au-delà, le titre ne grandit plus : il ne tiendrait plus sur sa ligne.
  static const _largestText = 1.34;

  /// La hauteur en plus quand le téléphone est réglé sur « grands textes ».
  static double get _extraHeight {
    final scale = WidgetsBinding.instance.platformDispatcher.textScaleFactor;
    return 66 * (scale.clamp(1, _largestText) - 1);
  }

  @override
  Size get preferredSize => Size.fromHeight(
    (overline == null ? 58 : 78) +
        _extraHeight +
        (subtitle == null ? 0 : 22) +
        (tabs == null ? 0 : 50),
  );

  @override
  Widget build(BuildContext context) {
    // Une flèche de retour seulement si on peut revenir en arrière.
    final canPop = Navigator.of(context).canPop();
    return MediaQuery.withClampedTextScaling(
      maxScaleFactor: _largestText,
      child: _band(context, canPop),
    );
  }

  /// La bande elle-même.
  Widget _band(BuildContext context, bool canPop) {
    return Material(
      color: AppColors.sidebar,
      child: SafeArea(
        bottom: false,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Padding(
              padding: EdgeInsets.fromLTRB(
                canPop ? 4 : 16,
                12,
                8,
                tabs == null ? 12 : 2,
              ),
              child: Row(
                children: [
                  // Flèche blanche sur le même fond que le bouton Menu : on la voit bien.
                  if (canPop)
                    BackButton(
                      style: IconButton.styleFrom(
                        foregroundColor: Colors.white,
                        backgroundColor: Colors.white.withValues(alpha: .14),
                      ),
                    ),
                  if (canPop) const SizedBox(width: 8),
                  ?leading,
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        if (overline != null)
                          Text(
                            overline!,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              color: AppColors.sidebarText,
                              fontSize: 13,
                            ),
                          ),
                        Text(
                          title,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 20,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        if (subtitle != null)
                          Text(
                            subtitle!,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              color: AppColors.sidebarText,
                              fontSize: 13,
                            ),
                          ),
                      ],
                    ),
                  ),
                  // Les boutons à droite, en blanc sur la bande sombre.
                  IconTheme(
                    data: const IconThemeData(color: Colors.white),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: actions,
                    ),
                  ),
                ],
              ),
            ),
            if (tabs != null)
              Theme(
                data: Theme.of(context).copyWith(
                  // Blanc sur bleu : l'orange ne se lisait pas.
                  tabBarTheme: Theme.of(context).tabBarTheme.copyWith(
                    labelColor: Colors.white,
                    unselectedLabelColor: AppColors.sidebarText,
                    indicatorColor: Colors.white,
                    labelPadding: const EdgeInsets.symmetric(horizontal: 16),
                    dividerColor: Colors.transparent,
                    tabAlignment: TabAlignment.start,
                  ),
                ),
                child: tabs!,
              ),
          ],
        ),
      ),
    );
  }
}
