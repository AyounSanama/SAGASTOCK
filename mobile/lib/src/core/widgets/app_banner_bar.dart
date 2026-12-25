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

  @override
  Size get preferredSize => Size.fromHeight(
    (overline == null ? 58 : 78) +
        (subtitle == null ? 0 : 22) +
        (tabs == null ? 0 : 50),
  );

  @override
  Widget build(BuildContext context) {
    // Une flèche de retour seulement si on peut revenir en arrière.
    final canPop = Navigator.of(context).canPop();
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
                  tabBarTheme: const TabBarThemeData(
                    labelColor: AppColors.primary,
                    unselectedLabelColor: AppColors.sidebarText,
                    indicatorColor: AppColors.primary,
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
