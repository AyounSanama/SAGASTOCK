import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';
import 'package:go_router/go_router.dart';
import '../../../core/data/never_loaded.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/app_pagination.dart';
import '../../../core/widgets/dashboard_parts.dart' show dashboardStamp;
import '../data/notification_service.dart';

/// La page des messages.
class NotificationsPage extends StatefulWidget {
  const NotificationsPage({this.service, super.key});

  /// Pour les tests.
  final NotificationService? service;
  @override
  State<NotificationsPage> createState() => _NotificationsPageState();
}

/// Ce que « NotificationsPage » retient pendant qu'on s'en sert.
class _NotificationsPageState extends State<NotificationsPage> {
  late final _service = widget.service ?? NotificationService();
  List<Map<String, dynamic>> _items = [];
  bool _loading = true, _offline = false;
  String? _error;
  @override
  void initState() {
    super.initState();
    _load();
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load() async {
    if (mounted) setState(() => _loading = true);
    var offline = false;
    String? problem;
    try {
      _items = await _service.list(onOffline: () => offline = true);
    } on DioException {
      // Le serveur a répondu « non » : on montre ce que le téléphone a gardé.
      problem = 'Le serveur ne répond pas correctement. Réessayez plus tard.';
      _items = await _service.localList();
    } finally {
      _offline = offline;
      _error = problem;
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Marque un message comme lu.
  Future<void> _read(Map<String, dynamic> item) async {
    if (item['read'] != true) {
      final online = await _send(() => _service.markRead('${item['id']}'));
      if (online == null || !mounted) return;
      setState(() => item['read'] = true);
      await _service.save(_items);
      if (!mounted) return;
      if (!online) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Lecture enregistrée hors connexion.')),
        );
      }
    }
    final path = '${item['action_path'] ?? ''}';
    // « go » ferme l'ancien accueil : il montrera des données neuves au retour.
    if (path.startsWith('/') && mounted) context.go(path);
  }

  /// Marque tous les messages comme lus.
  Future<void> _readAll() async {
    if (await _send(_service.markAllRead) == null || !mounted) return;
    setState(() {
      for (final item in _items) {
        item['read'] = true;
      }
    });
    await _service.save(_items);
  }

  /// Envoie l'action. Rend `null`, et le dit, si le serveur a refusé.
  Future<bool?> _send(Future<bool> Function() action) async {
    try {
      return await action();
    } on DioException {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Action refusée par le serveur. Réessayez.'),
          ),
        );
      }
      return null;
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const Text('Notifications'),
      actions: [
        TextButton(
          onPressed: _items.any((e) => e['read'] != true) ? _readAll : null,
          child: const Text('Tout lire'),
        ),
      ],
    ),
    body: RefreshIndicator(
      onRefresh: _load,
      child: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (_offline)
                  const ListTile(
                    leading: Icon(Icons.cloud_off_rounded),
                    title: Text('Hors ligne'),
                    subtitle: Text(
                      'Voici les messages gardés dans le téléphone. Les nouveaux arriveront au retour du réseau.',
                    ),
                  ),
                if (_error != null)
                  ListTile(
                    leading: const Icon(Icons.error_outline_rounded),
                    title: Text(_error!),
                  ),
                if (_items.isEmpty)
                  Padding(
                    padding: EdgeInsets.only(top: 80),
                    child: Column(
                      children: [
                        Icon(
                          Icons.notifications_none_rounded,
                          size: 48,
                          color: AppTheme.muted,
                        ),
                        SizedBox(height: 12),
                        Text(
                          NeverLoaded.text(
                            'notifications',
                            'Aucune notification',
                          ),
                          textAlign: TextAlign.center,
                        ),
                      ],
                    ),
                  ),
                AppPagedList(
                  name: 'notifications',
                  items: _items,
                  builder: (item) => Card(
                    // Un peu d'air entre deux cartes.
                    margin: const EdgeInsets.only(bottom: 10),
                    color: item['read'] == true
                        ? null
                        : AppTheme.orange.withValues(alpha: .06),
                    child: ListTile(
                      leading: Icon(
                        item['read'] == true
                            ? Icons.notifications_none
                            : Icons.notifications_active_outlined,
                        color: AppTheme.orange,
                      ),
                      title: Text(
                        '${item['title'] ?? 'Notification'}',
                        style: const TextStyle(fontWeight: FontWeight.w800),
                      ),
                      subtitle: Text(
                        '${item['message'] ?? ''}\n'
                        '${dashboardStamp(item['created_at'])}',
                      ),
                      trailing: '${item['action_path'] ?? ''}'.startsWith('/')
                          ? const Icon(Icons.chevron_right_rounded)
                          : null,
                      onTap: () => _read(item),
                    ),
                  ),
                ),
              ],
            ),
    ),
  );
}
