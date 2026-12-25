import '../../features/analyses/presentation/analyses_page.dart';
import '../../features/organizations/presentation/project_space_page.dart';
import 'package:go_router/go_router.dart';
import 'package:flutter/material.dart';

import '../../features/synchronization/presentation/pending_changes_page.dart';
import '../../features/auth/presentation/change_password_page.dart';
import '../../features/auth/presentation/forgot_password_page.dart';
import '../../features/auth/presentation/login_page.dart';
import '../../features/auth/presentation/settings_page.dart';
import '../../features/auth/presentation/audit_page.dart';
import '../../features/auth/presentation/profile_page.dart';
import '../../features/auth/presentation/reset_password_page.dart';
import '../../features/configuration/presentation/configuration_page.dart';
import '../../features/configuration/presentation/platform_standards_page.dart';
import '../../features/configuration/presentation/organization_assistance_page.dart';
import '../../features/home/presentation/home_page.dart';
import '../../features/home/presentation/role_home_page.dart';
import '../../features/organizations/presentation/funding_page.dart';
import '../../features/organizations/presentation/scoped_funding_page.dart';
import '../../features/organizations/presentation/missions_page.dart';
import '../../features/organizations/presentation/organizations_page.dart';
import '../../features/organizations/presentation/projects_page.dart';
import '../../features/organizations/presentation/scoped_missions_page.dart';
import '../../features/organizations/presentation/project_configuration_page.dart';
import '../../features/receipts/presentation/receipts_page.dart';
import '../../features/dispensations/presentation/clinical_supply_page.dart';
import '../../features/inventories/presentation/inventories_page.dart';
import '../../features/notifications/presentation/notifications_page.dart';
import '../../features/reports/presentation/reports_page.dart';
import '../../features/orders/presentation/orders_page.dart';
import '../../features/stocks/presentation/stocks_page.dart';
import '../../features/stocks/presentation/batches_page.dart';
import '../../features/structures/presentation/facilities_page.dart';
import '../../features/structures/presentation/scoped_facilities_page.dart';
import '../../features/structures/presentation/scoped_sites_page.dart';
import '../../features/users/presentation/scoped_users_page.dart';
import '../widgets/main_navigation_shell.dart';
import '../widgets/authorized_module_page.dart';
import '../access/application_access.dart';
import '../../features/auth/data/auth_service.dart';
import '../../features/catalog/presentation/catalog_page.dart';
import '../../features/catalog/presentation/standard_list_entry_page.dart';

/// Toutes les pages et leur adresse.
GoRouter createAppRouter({required String initialLocation}) => GoRouter(
  initialLocation: initialLocation,
  redirect: (context, state) async {
    final public = const {
      '/login',
      '/forgot-password',
      '/reset-password',
    }.contains(state.uri.path);
    final auth = AuthService();
    final hasSession = await auth.hasSession();
    if (!hasSession && !public) return '/login';
    if (hasSession && state.uri.path == '/login') {
      return ApplicationAccess.landingPath(await auth.cachedUser());
    }
    if (!hasSession || public || state.uri.path == '/change-password') {
      return null;
    }
    final user = await auth.cachedUser();
    // Tant que la double authentification obligatoire manque, on reste sur les Paramètres.
    if (user?['two_factor_setup_required'] == true &&
        !state.uri.path.startsWith('/profile')) {
      return '/profile/settings';
    }
    if (!ApplicationAccess.moduleAvailable(user, state.uri.path)) {
      return '/home';
    }
    final required = ApplicationAccess.requiredPermission(state.uri.path);
    return ApplicationAccess.allows(user, required) ? null : '/home';
  },
  routes: [
    GoRoute(path: '/login', builder: (context, state) => const LoginPage()),
    GoRoute(
      path: '/forgot-password',
      builder: (context, state) => const ForgotPasswordPage(),
    ),
    GoRoute(
      path: '/reset-password',
      builder: (context, state) => const ResetPasswordPage(),
    ),
    GoRoute(
      path: '/change-password',
      builder: (context, state) => const ChangePasswordPage(),
    ),
    ShellRoute(
      builder: (context, state, child) =>
          MainLayout(location: state.uri.path, child: child),
      routes: [
        GoRoute(
          path: '/configuration',
          builder: (context, state) => const ConfigurationPage(),
        ),
        GoRoute(
          path: '/standards',
          builder: (context, state) => const PlatformStandardsPage(),
        ),
        GoRoute(
          path: '/standards/assistance',
          builder: (context, state) => const PlatformStandardsPage(
            section: PlatformStandardsSection.assistance,
          ),
        ),
        GoRoute(
          path: '/standards/history',
          builder: (context, state) => const PlatformStandardsPage(
            section: PlatformStandardsSection.history,
          ),
        ),
        GoRoute(
          path: '/standards/assistance/:organizationId',
          builder: (context, state) => OrganizationAssistancePage(
            organizationId: state.pathParameters['organizationId']!,
          ),
        ),
        GoRoute(
          path: '/home',
          builder: (context, state) => const RoleHomePage(),
        ),
        GoRoute(
          path: '/notifications',
          builder: (context, state) => const NotificationsPage(),
        ),
        GoRoute(
          path: '/sago/dashboard',
          builder: (context, state) => const HomePage(),
        ),
        GoRoute(
          path: '/stocks',
          builder: (context, state) => const StocksPage(),
        ),
        GoRoute(
          path: '/stocks/lots',
          builder: (context, state) => const BatchesPage(),
        ),
        GoRoute(
          path: '/prescriptions',
          builder: (context, state) => const ClinicalSupplyPage(initialTab: 1),
        ),
        GoRoute(
          path: '/dispensations',
          builder: (context, state) => const ClinicalSupplyPage(initialTab: 2),
        ),
        GoRoute(
          path: '/profile',
          builder: (context, state) => const ProfilePage(),
        ),
        GoRoute(
          path: '/profile/settings',
          builder: (context, state) => const SettingsPage(),
        ),
        GoRoute(path: '/audit', builder: (context, state) => const AuditPage()),
        GoRoute(
          path: '/receipts',
          builder: (context, state) => const ReceiptsPage(),
        ),
        GoRoute(
          path: '/inventories',
          builder: (context, state) => const InventoriesPage(),
        ),
        GoRoute(
          path: '/orders',
          builder: (context, state) => const OrdersPage(),
        ),
        GoRoute(
          path: '/analyses',
          builder: (context, state) {
            final asked = state.uri.queryParameters;
            return AnalysesPage(
              // Un autre chiffre touché sur l'accueil : la page repart de zéro.
              key: ValueKey('${state.uri}'),
              expiries: asked['tab'] == 'expiries',
              status: asked['status'],
              projectId: asked['project'],
              siteId: asked['site'],
            );
          },
        ),
        GoRoute(
          path: '/reports',
          builder: (context, state) => const ReportsPage(),
        ),
        GoRoute(
          path: '/organizations',
          builder: (context, state) => const OrganizationsPage(),
        ),
        GoRoute(
          path: '/missions',
          builder: (context, state) => ScopedMissionsPage(
            openPending: state.uri.queryParameters['tab'] == 'pending',
          ),
        ),
        GoRoute(
          path: '/projects',
          builder: (context, state) => ProjectConfigurationPage(
            openCreate: state.uri.queryParameters['create'] == '1',
          ),
        ),
        GoRoute(
          path: '/funding',
          builder: (context, state) => const ScopedFundingPage(),
        ),
        GoRoute(
          path: '/health-facilities',
          // L'Admin Projet retrouve ses FOSA dans « Projet & FOSA ».
          builder: (context, state) =>
              const ProjectAdminSwitch(tab: 1, other: ScopedFacilitiesPage()),
        ),
        GoRoute(
          path: '/dispensing-sites',
          builder: (context, state) => const ScopedSitesPage(),
        ),
        GoRoute(
          path: '/users',
          builder: (context, state) =>
              const ProjectAdminSwitch(tab: 2, other: ScopedUsersPage()),
        ),
        GoRoute(
          path: '/products',
          builder: (context, state) => const CatalogPage(initialTab: 0),
        ),
        GoRoute(
          path: '/synchronization',
          builder: (context, state) => const PendingChangesPage(),
        ),
        GoRoute(
          path: '/standard-lists',
          builder: (context, state) => const StandardListEntryPage(),
        ),
        for (final module in const <(String, String, IconData)>[
          ('/settings', 'Paramètres organisation', Icons.settings_outlined),
          ('/project-settings', 'Paramètres du projet', Icons.tune_outlined),
          ('/site-settings', 'Paramètres du site', Icons.tune_outlined),
          ('/activity-log', 'Journal des activités', Icons.history_outlined),
          ('/activity-log-local', 'Journal local', Icons.history_outlined),
        ])
          GoRoute(
            path: module.$1,
            builder: (context, state) =>
                AuthorizedModulePage(title: module.$2, icon: module.$3),
          ),
        GoRoute(
          path: '/organizations/:organizationId/facilities',
          builder: (context, state) => FacilitiesPage(
            organizationId: state.pathParameters['organizationId']!,
            organizationName: state.extra as String? ?? 'Organisation',
          ),
        ),
        GoRoute(
          path: '/organizations/:organizationId/missions',
          builder: (context, state) => MissionsPage(
            organizationId: state.pathParameters['organizationId']!,
            organizationName: state.extra as String? ?? 'Missions',
          ),
        ),
        GoRoute(
          path: '/organizations/:organizationId/missions/:missionId/projects',
          builder: (context, state) => ProjectsPage(
            organizationId: state.pathParameters['organizationId']!,
            missionId: state.pathParameters['missionId']!,
            missionName: state.extra as String? ?? 'Projets',
          ),
        ),
        GoRoute(
          path: '/organizations/:organizationId/projects/:projectId/funding',
          builder: (context, state) => FundingPage(
            organizationId: state.pathParameters['organizationId']!,
            projectId: state.pathParameters['projectId']!,
            projectName: state.extra as String? ?? 'Financements',
          ),
        ),
      ],
    ),
    GoRoute(path: '/medications', redirect: (context, state) => '/stocks'),
  ],
);
