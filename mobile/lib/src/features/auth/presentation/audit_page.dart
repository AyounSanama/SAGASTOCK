import 'dart:async';

import '../../../core/localization/material.dart';

import '../../../core/localization/app_texts.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/account_actions_menu.dart';
import '../../../core/widgets/app_badge.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_empty_state.dart';
import '../../../core/widgets/app_navigation_drawer.dart';
import '../data/auth_service.dart';
import '../../../core/widgets/app_search_field.dart';

/// Les trois vues du journal.
enum _View { all, suspicious, blocked }

/// Le journal d'audit de l'Admin Sago : qui a fait quoi, les activités
/// suspectes et les comptes bloqués.
class AuditPage extends StatefulWidget {
  const AuditPage({this.auth, super.key});

  /// Donné seulement par les tests.
  final AuthService? auth;

  @override
  State<AuditPage> createState() => _AuditPageState();
}

/// Ce que « AuditPage » retient pendant qu'on s'en sert.
class _AuditPageState extends State<AuditPage> {
  late final AuthService _auth = widget.auth ?? AuthService();
  final List<Map<String, dynamic>> _logs = [];
  List<Map<String, dynamic>> _alerts = [];
  List<Map<String, dynamic>> _blocked = [];
  _View _view = _View.all;
  String _search = '';
  int _page = 0;
  int _lastPage = 1;
  bool _loading = true;
  bool _failed = false;

  /// Un numéro par demande : une vieille réponse en retard est ignorée.
  int _request = 0;

  /// La petite pause pendant qu'on écrit.
  Timer? _pause;

  @override
  void initState() {
    super.initState();
    _load(reset: true);
  }

  @override
  void dispose() {
    _pause?.cancel();
    super.dispose();
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load({bool reset = false}) async {
    final request = ++_request;
    setState(() {
      _loading = true;
      _failed = false;
      if (reset) {
        _logs.clear();
        _page = 0;
      }
    });
    try {
      // Les alertes et les comptes bloqués se lisent avec la première page.
      if (reset) {
        final security = await _auth.securityAlerts();
        if (!mounted || request != _request) return;
        _alerts = _rows(security['alerts']);
        _blocked = _rows(security['blocked']);
      }
      final data = await _auth.auditLogs(
        page: _page + 1,
        search: _search,
        suspicious: _view == _View.suspicious,
      );
      if (!mounted || request != _request) return;
      _page = (data['current_page'] as num?)?.toInt() ?? 1;
      _lastPage = (data['last_page'] as num?)?.toInt() ?? 1;
      _logs.addAll(
        (data['data'] as List<dynamic>? ?? const []).map(
          (log) => Map<String, dynamic>.from(log as Map),
        ),
      );
    } catch (_) {
      if (request == _request) _failed = true;
    } finally {
      if (mounted && request == _request) setState(() => _loading = false);
    }
  }

  /// Range la réponse du serveur en lignes.
  static List<Map<String, dynamic>> _rows(Object? value) => [
    for (final row in value as List<dynamic>? ?? const [])
      Map<String, dynamic>.from(row as Map),
  ];

  /// Fait l'action choisie, puis recharge.
  Future<void> _act(Map<String, dynamic> account, AccountAction action) async {
    var message = tr('Action enregistrée.');
    try {
      final online = await _auth.accountAction('${account['id']}', action.path);
      // Sans Internet : l'action attend et partira au retour du réseau.
      if (!online) {
        message = tr('Action enregistrée, en attente de synchronisation.');
      }
    } catch (_) {
      message = tr('Action refusée par le serveur.');
    }
    if (!mounted) return;
    ScaffoldMessenger.of(
      context,
    ).showSnackBar(SnackBar(content: Text(message)));
    await _load(reset: true);
  }

  /// Comme partout : la recherche commence à la première lettre. Une petite
  /// pause évite de demander au serveur à chaque lettre.
  void _onSearch(String value) {
    _pause?.cancel();
    _pause = Timer(const Duration(milliseconds: 400), () {
      final next = value.trim();
      if (next == _search) return;
      _search = next;
      _load(reset: true);
    });
  }

  /// Écrit une date facile à lire.
  String _when(Object? value) {
    final date = DateTime.tryParse('$value')?.toLocal();
    if (date == null) return '';
    String two(int number) => '$number'.padLeft(2, '0');
    return '${two(date.day)}/${two(date.month)}/${date.year} ${two(date.hour)}:${two(date.minute)}';
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    drawer: AppNavigationDrawer.forPage(context),
    appBar: AppBar(title: Text(tr('Journal d’audit'))),
    body: RefreshIndicator(
      onRefresh: () => _load(reset: true),
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 4,
            children: [
              _choice(_View.all, tr('Toutes les actions')),
              _choice(
                _View.suspicious,
                '${tr('Activités suspectes')} (${_alerts.length})',
              ),
              _choice(
                _View.blocked,
                '${tr('Bloqués ou désactivés')} (${_blocked.length})',
              ),
            ],
          ),
          const SizedBox(height: 12),
          if (_view == _View.suspicious && !_loading)
            for (final alert in _alerts) _alert(alert),
          if (_view == _View.blocked && !_loading) ...[
            for (final account in _blocked) _blockedAccount(account),
            if (_blocked.isEmpty && !_failed)
              AppEmptyState(
                icon: Icons.lock_open_rounded,
                title: tr('Aucun compte bloqué'),
              ),
          ],
          if (_view != _View.blocked)
            AppSearchField(
              hint: 'Rechercher',
              options: () => _blocked.map((account) => '${account['name']}'),
              source: 'users',
              onChanged: _onSearch,
            ),
          const SizedBox(height: 12),
          if (_view != _View.blocked)
            for (final log in _logs) _line(log),
          if (_loading)
            const Padding(
              padding: EdgeInsets.all(24),
              child: Center(child: CircularProgressIndicator()),
            )
          else if (_failed) ...[
            Text(
              tr(
                'Le journal se lit avec le réseau. Vérifiez la connexion puis réessayez.',
              ),
              style: TextStyle(color: AppColors.dangerText),
            ),
            const SizedBox(height: 12),
            AppButton.text(label: 'Réessayer', onPressed: _load),
          ] else if (_view == _View.blocked)
            const SizedBox.shrink()
          else if (_logs.isEmpty)
            AppEmptyState(
              icon: Icons.history_rounded,
              title: tr('Aucune action trouvée.'),
            )
          else if (_page < _lastPage)
            AppButton.text(label: 'Voir plus', onPressed: _load),
        ],
      ),
    ),
  );

  /// Un bouton de choix.
  Widget _choice(_View view, String label) => ChoiceChip(
    label: Text(label),
    selected: _view == view,
    onSelected: (_) {
      if (_view == view) return;
      _view = view;
      _load(reset: true);
    },
  );

  /// Une ligne avec ses trois points, si l'Admin Sago peut agir sur ce compte.
  Widget _withMenu({
    required IconData icon,
    required bool danger,
    required String title,
    required List<String> lines,
    Map<String, dynamic>? account,
  }) => Card(
    margin: const EdgeInsets.only(bottom: 10),
    child: ListTile(
      leading: Icon(
        icon,
        color: danger ? AppColors.dangerText : AppColors.infoText,
      ),
      title: Text(title, style: const TextStyle(fontWeight: FontWeight.w700)),
      subtitle: Text(lines.join('\n')),
      trailing: account != null && account['can_act'] == true
          ? AccountActionsMenu(
              account: account,
              onSelected: (action) => _act(account, action),
            )
          : null,
    ),
  );

  /// La carte d'une alerte.
  Widget _alert(Map<String, dynamic> alert) {
    final account = alert['account'] is Map
        ? Map<String, dynamic>.from(alert['account'] as Map)
        : null;
    final danger = alert['level'] == 'danger';
    return _withMenu(
      icon: danger ? Icons.gpp_maybe_outlined : Icons.info_outline_rounded,
      danger: danger,
      title: tr('${alert['title']}'),
      lines: [
        '${account?['name'] ?? alert['ip'] ?? ''}',
        '${alert['detail']} · ${_when(alert['at'])}',
      ],
      account: account,
    );
  }

  /// La carte d'un compte bloqué.
  Widget _blockedAccount(Map<String, dynamic> account) => _withMenu(
    icon: Icons.lock_outline_rounded,
    danger: true,
    title: '${account['name']}',
    lines: [
      '${account['role'] ?? ''}',
      if (account['is_locked'] == true)
        account['locked_since'] == null
            ? tr('Bloqué')
            : '${tr('Bloqué depuis le')} ${_when(account['locked_since'])}',
      if (account['is_active'] != true) tr('Désactivé'),
    ],
    account: account,
  );

  /// Une ligne.
  Widget _line(Map<String, dynamic> log) {
    final user = log['user'];
    final who = user is Map ? '${user['name'] ?? ''}' : '';
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              '${log['label'] ?? log['event'] ?? ''}',
              style: const TextStyle(fontWeight: FontWeight.w700),
            ),
            const SizedBox(height: 4),
            Text(
              [if (who.isNotEmpty) who, _when(log['created_at'])].join(' · '),
              style: AppTypography.secondary,
            ),
            if (log['sensitive'] == true) ...[
              const SizedBox(height: 8),
              AppBadge(
                label: tr('Action sensible'),
                variant: AppBadgeVariant.danger,
              ),
            ],
          ],
        ),
      ),
    );
  }
}
