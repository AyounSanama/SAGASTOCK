import '../../users/presentation/scoped_users_page.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../../core/widgets/app_button.dart';
import '../data/auth_service.dart';
import '../../../core/widgets/app_navigation_drawer.dart';
import '../../../core/localization/app_texts.dart';

/// « Mon profil ».
class ProfilePage extends StatefulWidget {
  const ProfilePage({super.key});
  @override
  State<ProfilePage> createState() => _ProfilePageState();
}

/// Ce que « ProfilePage » retient pendant qu'on s'en sert.
class _ProfilePageState extends State<ProfilePage> {
  final _auth = AuthService();
  Map<String, dynamic>? _user;

  /// Prénom et nom (coupés du nom complet si le compte n'a que celui-ci).
  (String, String) get _names => splitPersonName(_user);
  bool _loading = true;
  @override
  void initState() {
    super.initState();
    _load();
  }

  /// Une information : son nom et sa valeur.
  Widget _information(String label, Object? value, IconData icon) {
    final text = '${value ?? ''}'.trim();
    return ListTile(
      contentPadding: EdgeInsets.zero,
      leading: Icon(icon),
      title: Text(tr(label)),
      subtitle: Text(text.isEmpty ? tr('Non renseigné') : text),
    );
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load() async {
    final user = await _auth.cachedUser();
    if (mounted) {
      setState(() {
        _user = user;
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    drawer: const AppNavigationDrawer(),
    appBar: AppBar(title: Text(tr('Mon profil'))),
    body: _loading
        ? const Center(child: CircularProgressIndicator())
        : ListView(
            padding: const EdgeInsets.all(20),
            children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(18),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Row(
                        children: [
                          const CircleAvatar(
                            radius: 28,
                            child: Icon(Icons.person_outline_rounded),
                          ),
                          const SizedBox(width: 14),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  '${_user?['name'] ?? 'Utilisateur'}',
                                  style: Theme.of(context).textTheme.titleLarge
                                      ?.copyWith(fontWeight: FontWeight.w800),
                                ),
                                // Le rôle en français, jamais le code technique.
                                Text(roleDisplayName(_user?['role'])),
                              ],
                            ),
                          ),
                        ],
                      ),
                      const Divider(height: 28),
                      _information(
                        'Prénom',
                        _names.$1.isEmpty ? null : _names.$1,
                        Icons.badge_outlined,
                      ),
                      _information(
                        'Nom',
                        _names.$2.isEmpty ? null : _names.$2,
                        Icons.badge_outlined,
                      ),
                      _information(
                        'Adresse e-mail',
                        _user?['email'],
                        Icons.email_outlined,
                      ),
                      _information(
                        'Téléphone',
                        _user?['phone'],
                        Icons.phone_outlined,
                      ),
                      _information(
                        'Adresse',
                        _user?['address'],
                        Icons.home_outlined,
                      ),
                      _information(
                        'Identifiant',
                        _user?['username'],
                        Icons.account_circle_outlined,
                      ),
                      if (_user?['organization'] is Map)
                        _information(
                          'Organisation',
                          (_user!['organization'] as Map)['name'],
                          Icons.apartment_outlined,
                        ),
                      if (_user?['coordination'] is Map)
                        _information(
                          'Coordination',
                          (_user!['coordination'] as Map)['name'],
                          Icons.public_outlined,
                        ),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 16),
              // Langue, apparence et double authentification ont leur page.
              AppButton.view(
                expanded: true,
                label: 'Paramètres',
                icon: Icons.settings_outlined,
                onPressed: () => context.go('/profile/settings'),
              ),
              const SizedBox(height: 16),
              AppButton.edit(
                expanded: true,
                label: 'Changer mon mot de passe',
                icon: Icons.password_rounded,
                onPressed: () => context.push('/change-password'),
              ),
              const SizedBox(height: 20),
              AppButton.delete(
                expanded: true,
                label: 'Se déconnecter',
                icon: Icons.logout_rounded,
                onPressed: () async {
                  await _auth.logout();
                  if (context.mounted) context.go('/login');
                },
              ),
            ],
          ),
  );
}

/// Le nom français d'un rôle (« project_admin » → « Admin Projet »).
String roleDisplayName(Object? code) => switch ('${code ?? ''}') {
  'sago_admin' || 'owner' || 'platform_owner' => 'Admin Sago',
  'coordination_admin' => 'Admin Coordination',
  'project_admin' => 'Admin Projet',
  'site_admin' => 'Admin Site de Dispensation',
  'site_user' => 'Utilisateur du Site',
  final other => other,
};
