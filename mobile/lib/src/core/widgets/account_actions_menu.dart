import 'package:flutter/material.dart';

import '../localization/app_texts.dart';
import '../theme/app_tokens.dart';

/// Ce qu'un responsable peut faire sur un compte.
enum AccountAction {
  unlock('unlock', 'Débloquer', Icons.lock_open_rounded),
  suspend('suspend', 'Désactiver', Icons.block_rounded),
  reactivate('reactivate', 'Réactiver', Icons.check_circle_outline_rounded);

  const AccountAction(this.path, this.label, this.icon);

  /// Le mot attendu par le serveur.
  final String path;
  final String label;
  final IconData icon;
}

/// Les trois points à côté d'un compte : on touche, et les actions possibles s'affichent.
class AccountActionsMenu extends StatelessWidget {
  const AccountActionsMenu({
    required this.account,
    required this.onSelected,
    super.key,
  });

  final Map<String, dynamic> account;
  final ValueChanged<AccountAction> onSelected;

  /// Demande une confirmation, puis fait l'action.
  Future<void> _choose(BuildContext context, AccountAction action) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(tr('${action.label} ce compte ?')),
        content: Text('${account['name']} (${account['username']})'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: Text(tr('Annuler')),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: Text(tr(action.label)),
          ),
        ],
      ),
    );
    if (confirmed == true) onSelected(action);
  }

  @override
  Widget build(BuildContext context) {
    final actions = [
      if (account['is_locked'] == true) AccountAction.unlock,
      if (account['is_active'] == true)
        AccountAction.suspend
      else
        AccountAction.reactivate,
    ];
    return PopupMenuButton<AccountAction>(
      tooltip: tr('Actions'),
      icon: const Icon(Icons.more_vert_rounded),
      onSelected: (action) => _choose(context, action),
      itemBuilder: (_) => [
        for (final action in actions)
          PopupMenuItem(
            value: action,
            child: Row(
              children: [
                Icon(
                  action.icon,
                  size: 20,
                  color: action == AccountAction.suspend
                      ? AppColors.dangerText
                      : null,
                ),
                const SizedBox(width: 12),
                Text(
                  tr(action.label),
                  style: action == AccountAction.suspend
                      ? TextStyle(color: AppColors.dangerText)
                      : null,
                ),
              ],
            ),
          ),
      ],
    );
  }
}
