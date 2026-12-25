import '../../../core/localization/material.dart';

import '../../../core/widgets/app_banner_bar.dart';
import '../../auth/data/auth_service.dart';
import '../../structures/presentation/scoped_facilities_page.dart';
import '../../users/presentation/scoped_users_page.dart';
import 'my_project_page.dart';

/// « Projet & FOSA » de l'Admin Projet, comme sur le site : trois onglets
/// Projet, FOSA et Comptes, sous la même bande sombre.
class ProjectSpacePage extends StatefulWidget {
  const ProjectSpacePage({this.initialTab = 0, super.key});

  /// 0 = Projet, 1 = FOSA, 2 = Comptes.
  final int initialTab;

  @override
  State<ProjectSpacePage> createState() => _ProjectSpacePageState();
}

/// Ce que « ProjectSpacePage » retient pendant qu'on s'en sert.
class _ProjectSpacePageState extends State<ProjectSpacePage>
    with SingleTickerProviderStateMixin {
  late final TabController _tabs = TabController(
    length: 3,
    vsync: this,
    initialIndex: widget.initialTab,
  );
  String _projectName = 'Projet & FOSA';

  @override
  void initState() {
    super.initState();
    _readProjectName();
  }

  /// Le nom du projet, gardé sur le téléphone depuis la connexion.
  Future<void> _readProjectName() async {
    final user = await AuthService().cachedUser();
    final project = user?['project'];
    if (mounted && project is Map && '${project['name'] ?? ''}'.isNotEmpty) {
      setState(() => _projectName = '${project['name']}');
    }
  }

  @override
  void dispose() {
    _tabs.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBannerBar(
      overline: 'Admin Projet',
      title: _projectName,
      tabs: TabBar(
        controller: _tabs,
        isScrollable: true,
        tabs: const [
          Tab(text: 'Projet'),
          Tab(text: 'FOSA'),
          Tab(text: 'Comptes'),
        ],
      ),
    ),
    body: TabBarView(
      controller: _tabs,
      children: const [
        MyProjectPage(embedded: true),
        ScopedFacilitiesPage(embedded: true),
        ScopedUsersPage(embedded: true),
      ],
    ),
  );
}

/// Ouvre « Projet & FOSA » pour l'Admin Projet, sinon l'écran habituel.
class ProjectAdminSwitch extends StatelessWidget {
  const ProjectAdminSwitch({required this.tab, required this.other, super.key});

  /// L'onglet à ouvrir pour l'Admin Projet.
  final int tab;

  /// L'écran des autres rôles.
  final Widget other;

  @override
  Widget build(BuildContext context) => FutureBuilder<Map<String, dynamic>?>(
    future: AuthService().cachedUser(),
    builder: (context, snapshot) {
      if (snapshot.connectionState != ConnectionState.done) {
        return const Scaffold(body: Center(child: CircularProgressIndicator()));
      }
      return '${snapshot.data?['role'] ?? ''}'.toLowerCase() == 'project_admin'
          ? ProjectSpacePage(initialTab: tab)
          : other;
    },
  );
}
