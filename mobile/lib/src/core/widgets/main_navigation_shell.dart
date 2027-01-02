import '../localization/material.dart';
import 'package:go_router/go_router.dart';

import '../../features/auth/data/auth_service.dart';
import '../access/application_access.dart';
import '../localization/app_texts.dart';
import '../theme/app_theme.dart';
import '../theme/app_tokens.dart';
import 'app_choice_menu.dart';
import 'app_navigation_drawer.dart';
import 'pending_changes_bar.dart';

/// Les entrées du bas sont choisies parmi les pages déjà autorisées.
List<ApplicationNavigationItem> mobilePrimaryNavigation(
  String role,
  List<ApplicationNavigationItem> items,
) {
  final keys = switch (role) {
    'sago_admin' => const ['dashboard', 'organizations', 'history', 'profile'],
    // M-03 : Accueil, Coordination, Liste, Profil (« Analyses » au niveau 9).
    'coordination_admin' => const [
      'dashboard',
      'missions',
      'standard-lists',
      'profile',
    ],
    // AM-161 — maquette 05 : Accueil, FOSA, Liste, Profil ; plus
    // Inventaires (validation par l'Admin Projet, porteur, 22/12/2026).
    'project_admin' => const [
      'dashboard',
      'facilities',
      'inventories',
      'standard-lists',
      'profile',
    ],
    _ => const ['dashboard', 'stocks', 'receipts', 'dispensing', 'profile'],
  };
  return [
    for (final key in keys)
      for (final item in items)
        if (item.key == key) item,
  ];
}

/// Layout authentifié unique. Son contenu varie uniquement avec les permissions.
class MainLayout extends StatefulWidget {
  const MainLayout({required this.location, required this.child, super.key});

  final String location;
  final Widget child;

  @override
  State<MainLayout> createState() => _MainLayoutState();
}

/// Ce que « MainLayout » retient pendant qu'on s'en sert.
class _MainLayoutState extends State<MainLayout> {
  bool _collapsed = false;

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<Map<String, dynamic>?>(
      future: AuthService().cachedUser(),
      builder: (context, snapshot) {
        final items = ApplicationAccess.navigation(snapshot.data);
        final role = '${snapshot.data?['role'] ?? ''}'.toLowerCase();
        final isSago =
            role == 'sago_admin' ||
            items.any((item) => item.key == 'standards');
        final operational =
            !isSago &&
            role != 'coordination_admin' &&
            role != 'project_admin' &&
            items.any((item) => item.key == 'stocks');
        final compactItems = mobilePrimaryNavigation(role, items);
        final width = MediaQuery.sizeOf(context).width;
        final wide = width >= AppBreakpoints.tablet;
        final compact = _collapsed || width < AppBreakpoints.desktop;

        return Scaffold(
          drawer: const AppNavigationDrawer(),
          body: Row(
            children: [
              if (wide)
                SizedBox(
                  width: compact
                      ? AppSizes.sidebarCollapsedWidth
                      : AppSizes.sidebarWidth,
                  child: AppNavigationDrawer(
                    compact: compact,
                    onToggle: width < AppBreakpoints.desktop
                        ? null
                        : () => setState(() => _collapsed = !_collapsed),
                    persistent: true,
                  ),
                ),
              Expanded(child: widget.child),
            ],
          ),
          // Le bandeau des changements en attente (H-6), juste au-dessus du
          // menu du bas ; seul en bas de l'écran sur tablette.
          bottomNavigationBar: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const PendingChangesBar(),
              if (!wide && compactItems.isNotEmpty)
                operational
                    ? _OperationalNavigation(
                        items: items,
                        location: widget.location,
                      )
                    : _BottomNavigation(
                        items: compactItems,
                        location: widget.location,
                      ),
            ],
          ),
        );
      },
    );
  }
}

/// Le menu de côté, sur tablette et grand écran.
class _OperationalNavigation extends StatelessWidget {
  const _OperationalNavigation({required this.items, required this.location});
  final List<ApplicationNavigationItem> items;
  final String location;

  @override
  Widget build(BuildContext context) {
    final primary = items
        .where((item) => {'dashboard', 'stocks', 'reports'}.contains(item.key))
        .toList();
    final actions = items
        .where(
          (item) => {
            'receipts',
            'dispensing',
            'dispensations',
            'inventory-orders',
            'orders',
          }.contains(item.key),
        )
        .toList();
    return SafeArea(
      child: Material(
        color: AppColors.surface,
        child: SizedBox(
          height: 72,
          child: Row(
            children: [
              for (final item in primary.where((item) => item.key != 'reports'))
                Expanded(
                  child: _NavigationItem(
                    item: item,
                    selected: location == item.path,
                  ),
                ),
              if (actions.isNotEmpty)
                Expanded(
                  child: Builder(
                    builder: (context) => IconButton.filled(
                      tooltip: tr('Actions disponibles'),
                      icon: const Icon(Icons.add),
                      onPressed: () async {
                        final chosen = await showAppChoiceMenu<String>(
                          context: context,
                          showCheck: false,
                          choices: [
                            for (final item in actions)
                              DropdownMenuItem(
                                value: item.path,
                                child: Row(
                                  children: [
                                    Icon(item.icon, color: AppTheme.gray),
                                    const SizedBox(width: 12),
                                    Flexible(child: Text(tr(item.label))),
                                  ],
                                ),
                              ),
                          ],
                        );
                        if (chosen != null && context.mounted) {
                          context.go(chosen.value!);
                        }
                      },
                    ),
                  ),
                ),
              for (final item in primary.where((item) => item.key == 'reports'))
                Expanded(
                  child: _NavigationItem(
                    item: item,
                    selected: location == item.path,
                  ),
                ),
              Expanded(
                child: Builder(
                  builder: (context) => InkWell(
                    onTap: () => Scaffold.of(context).openDrawer(),
                    // Même gris que les autres onglets du bas.
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Icon(Icons.menu, color: AppTheme.gray),
                        const SizedBox(height: 4),
                        Text(
                          'Menu',
                          style: TextStyle(fontSize: 12, color: AppTheme.gray),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Le menu du bas, sur téléphone.
class _BottomNavigation extends StatelessWidget {
  const _BottomNavigation({required this.items, required this.location});

  final List<ApplicationNavigationItem> items;
  final String location;

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      minimum: const EdgeInsets.fromLTRB(10, 0, 10, 8),
      child: Container(
        height: 68,
        padding: const EdgeInsets.symmetric(
          horizontal: AppSpacing.xs,
          vertical: AppSpacing.sm,
        ),
        decoration: BoxDecoration(
          color: AppColors.surface,
          borderRadius: BorderRadius.circular(AppRadius.lg),
          border: Border.all(color: AppTheme.border),
          boxShadow: const [
            BoxShadow(
              color: Color(0x1A1C1F23),
              blurRadius: 22,
              offset: Offset(0, 7),
            ),
          ],
        ),
        child: Row(
          children: [
            for (final item in items)
              Expanded(
                child: _NavigationItem(
                  item: item,
                  selected:
                      location == item.path ||
                      location.startsWith('${item.path}/'),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// Une ligne ou une image du menu.
class _NavigationItem extends StatelessWidget {
  const _NavigationItem({required this.item, required this.selected});

  final ApplicationNavigationItem item;
  final bool selected;

  @override
  Widget build(BuildContext context) {
    // L'onglet choisi est bleu, comme le menu du site (Bleu Soin, charte).
    final color = selected ? AppColors.infoText : AppTheme.gray;
    return Material(
      color: selected ? AppColors.infoSurface : Colors.transparent,
      borderRadius: BorderRadius.circular(AppRadius.md),
      child: InkWell(
        onTap: () => context.go(item.path),
        borderRadius: BorderRadius.circular(AppRadius.md),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Icon(item.icon, size: 22, color: color),
            const SizedBox(height: 4),
            // Le nom reste entier : il rapetisse un peu s'il manque de place.
            FittedBox(
              fit: BoxFit.scaleDown,
              child: Text(
                tr(_compactLabel(item)),
                maxLines: 1,
                style: TextStyle(
                  color: color,
                  fontSize: 12, // 12 au moins (charte).
                  fontWeight: selected ? FontWeight.w800 : FontWeight.w600,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// Un nom plus court pour les petits écrans.
  String _compactLabel(ApplicationNavigationItem item) => switch (item.key) {
    'dashboard' => 'Accueil',
    'projects' => item.label == 'Mon projet' ? 'Mon projet' : 'Projets',
    // Libellés courts des maquettes (barre basse).
    'missions' => 'Coordination',
    'standard-lists' => 'Liste',
    'facilities' => 'FOSA',
    'profile' => 'Profil',
    _ => item.label,
  };
}
