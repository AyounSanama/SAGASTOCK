import '../localization/material.dart';
import 'package:go_router/go_router.dart';

import '../../features/auth/data/auth_service.dart';
import '../access/application_access.dart';
import '../localization/app_texts.dart';
import '../theme/app_tokens.dart';
import 'pharmacare_wordmark.dart';

/// Sidebar unique, alimentée exclusivement par le manifeste de permissions.
class AppNavigationDrawer extends StatelessWidget {
  const AppNavigationDrawer({
    this.compact = false,
    this.onToggle,
    this.persistent = false,
    super.key,
  });
  final bool compact;
  final bool persistent;
  final VoidCallback? onToggle;

  /// Le menu caché d'une page. Sur tablette, le menu est déjà affiché à
  /// gauche : la page n'en a pas un deuxième, ni son bouton.
  static Widget? forPage(BuildContext context) =>
      MediaQuery.sizeOf(context).width >= AppBreakpoints.tablet
      ? null
      : const AppNavigationDrawer();

  /// La ligne du menu où l'on se trouve : l'adresse la plus précise gagne,
  /// pour ne jamais allumer deux lignes à la fois.
  static String? _currentPath(
    List<ApplicationNavigationItem> items,
    String location,
  ) {
    String? best;
    for (final ApplicationNavigationItem(:path) in items) {
      final here = location == path || location.startsWith('$path/');
      if (here && path.length > (best?.length ?? 0)) best = path;
    }
    return best;
  }

  @override
  Widget build(BuildContext context) {
    return NavigationDrawer(
      // Le même fond foncé que le menu du site.
      backgroundColor: AppColors.sidebar,
      // Toujours visibles en bas, même quand la liste est longue : avec la
      // ligne « Rapports », « Déconnexion » sortait de l'écran (23/12/2026).
      footer: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Divider(height: 1, color: AppColors.sidebarHover),
          if (compact)
            IconButton(
              tooltip: tr('Déconnexion'),
              style: _plainIcon,
              icon: const Icon(Icons.logout_outlined),
              onPressed: () async {
                final router = GoRouter.of(context);
                await AuthService().logout();
                router.go('/login');
              },
            )
          else ...[
            ListTile(
              iconColor: AppColors.sidebarText,
              textColor: AppColors.sidebarText,
              leading: const Icon(Icons.settings_outlined),
              title: Text(
                tr('Paramètres'),
                style: const TextStyle(fontWeight: FontWeight.w600),
              ),
              onTap: () {
                if (!persistent) Navigator.maybePop(context);
                context.go('/profile/settings');
              },
            ),
            ListTile(
              iconColor: AppColors.sidebarText,
              textColor: AppColors.sidebarText,
              leading: const Icon(Icons.logout_rounded),
              title: Text(
                tr('Déconnexion'),
                style: const TextStyle(fontWeight: FontWeight.w700),
              ),
              onTap: () async {
                // On garde le guide des pages AVANT de fermer le menu :
                // une fois le menu fermé, il n'est plus là pour nous envoyer
                // vers la page de connexion (défaut trouvé le 22/12/2026).
                final router = GoRouter.of(context);
                if (!persistent) Navigator.maybePop(context);
                await AuthService().logout();
                router.go('/login');
              },
            ),
          ],
          // On laisse la place des boutons d'Android en bas de l'écran : sans
          // ça, « Déconnexion » était caché dessous (vu le 22/12/2026).
          SizedBox(height: 8 + MediaQuery.paddingOf(context).bottom),
        ],
      ),
      children: [
        if (!compact) const _BrandHeader(),
        if (onToggle != null)
          Align(
            alignment: compact ? Alignment.center : Alignment.centerRight,
            child: IconButton(
              tooltip: compact
                  ? tr('Agrandir la barre latérale')
                  : tr('Réduire la barre latérale'),
              style: _plainIcon,
              onPressed: onToggle,
              icon: Icon(
                compact
                    ? Icons.keyboard_double_arrow_right
                    : Icons.keyboard_double_arrow_left,
              ),
            ),
          ),
        Divider(height: 1, color: AppColors.sidebarHover),
        if (!compact) const _DrawerSection('NAVIGATION'),
        FutureBuilder<Map<String, dynamic>?>(
          future: AuthService().cachedUser(),
          builder: (context, snapshot) {
            final items = ApplicationAccess.navigation(snapshot.data);
            final current = _currentPath(
              items,
              GoRouterState.of(context).uri.path,
            );
            return Column(
              children: [
                for (final item in items)
                  _NavigationTile(
                    item: item,
                    selected: item.path == current,
                    compact: compact,
                    persistent: persistent,
                  ),
              ],
            );
          },
        ),
      ],
    );
  }
}

/// Un bouton icône posé sur le menu foncé : pas de fond, dessin clair.
final _plainIcon = IconButton.styleFrom(
  foregroundColor: AppColors.sidebarText,
  backgroundColor: Colors.transparent,
);

/// Le haut du menu, avec le logo : identique à la page de connexion
/// (« Pharma » orange, « Care » vert), posé sur un bandeau de la couleur des
/// cartes pour que ces couleurs restent lisibles, comme sur le site.
class _BrandHeader extends StatelessWidget {
  const _BrandHeader();

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      decoration: BoxDecoration(
        color: AppColors.surface,
        border: Border(bottom: BorderSide(color: AppColors.border)),
      ),
      padding: EdgeInsets.fromLTRB(
        AppSpacing.lg,
        AppSpacing.lg,
        AppSpacing.lg,
        AppSpacing.md,
      ),
      child: Row(
        children: [
          Image.asset('assets/images/pharmacare-logo.png', width: 48),
          const SizedBox(width: AppSpacing.md),
          const Expanded(
            child: PharmaCareWordmark(fontSize: 19, textAlign: TextAlign.start),
          ),
        ],
      ),
    );
  }
}

/// Une ligne du menu.
class _NavigationTile extends StatelessWidget {
  const _NavigationTile({
    required this.item,
    required this.selected,
    required this.compact,
    required this.persistent,
  });

  final ApplicationNavigationItem item;
  final bool selected;
  final bool compact;
  final bool persistent;

  @override
  Widget build(BuildContext context) {
    if (compact) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: AppSpacing.xs),
        child: IconButton(
          tooltip: tr(item.label),
          isSelected: selected,
          style: IconButton.styleFrom(
            foregroundColor: selected
                ? AppColors.sidebarActiveText
                : AppColors.sidebarText,
            backgroundColor: selected
                ? AppColors.sidebarActive
                : Colors.transparent,
          ),
          onPressed: () => context.go(item.path),
          icon: Icon(item.icon),
        ),
      );
    }
    return Container(
      margin: const EdgeInsets.symmetric(
        horizontal: AppSpacing.sm,
        vertical: 2,
      ),
      decoration: BoxDecoration(
        color: selected ? AppColors.sidebarActive : Colors.transparent,
        borderRadius: BorderRadius.circular(AppRadius.sm),
        border: Border(
          left: BorderSide(
            // Le trait de la ligne choisie : blanc sur le menu bleu, comme sur le site.
            color: selected ? AppColors.sidebarText : Colors.transparent,
            width: 3,
          ),
        ),
      ),
      // Une couche transparente : on voit bien l'effet quand le doigt touche la ligne.
      child: Material(
        type: MaterialType.transparency,
        child: ListTile(
          contentPadding: const EdgeInsets.symmetric(horizontal: 14),
          minLeadingWidth: 28,
          selected: selected,
          selectedColor: AppColors.sidebarActiveText,
          iconColor: selected
              ? AppColors.sidebarActiveText
              : AppColors.sidebarText,
          textColor: selected
              ? AppColors.sidebarActiveText
              : AppColors.sidebarText,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(AppRadius.sm),
          ),
          leading: Icon(item.icon),
          title: Text(
            tr(item.label),
            style: const TextStyle(fontWeight: FontWeight.w600),
          ),
          onTap: () {
            if (!persistent) Navigator.maybePop(context);
            context.go(item.path);
          },
        ),
      ),
    );
  }
}

/// Un groupe de lignes du menu.
class _DrawerSection extends StatelessWidget {
  const _DrawerSection(this.label);

  final String label;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 22, 20, 7),
      child: Text(
        tr(label),
        style: const TextStyle(
          color: AppColors.sidebarText,
          fontSize: 12,
          fontWeight: FontWeight.w800,
          letterSpacing: 1.1,
        ),
      ),
    );
  }
}
