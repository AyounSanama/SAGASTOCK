import 'dart:async';

import '../../../core/data/never_loaded.dart';
import '../../../core/localization/app_texts.dart';
import '../../../core/localization/material.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_card.dart';
import '../data/coordination_service.dart';

/// La carte des comptes bloqués après 5 erreurs, dans les Paramètres de la
/// Coordination. L'interrupteur est allumé tant que le compte est bloqué :
/// l'éteindre le débloque. Comme sur le site.
class BlockedAccountsCard extends StatefulWidget {
  const BlockedAccountsCard({required this.service, super.key});

  final CoordinationService service;

  @override
  State<BlockedAccountsCard> createState() => _BlockedAccountsCardState();
}

/// Ce que « BlockedAccountsCard » retient pendant qu'on s'en sert.
class _BlockedAccountsCardState extends State<BlockedAccountsCard> {
  /// Les comptes à montrer (nul = pas encore lus).
  List<Map<String, dynamic>>? _accounts;

  /// Vrai si la liste n'a pas pu être lue.
  bool _failed = false;

  /// Le compte en cours d'envoi : un seul à la fois.
  String? _busy;
  StreamSubscription<int>? _waiting;

  @override
  void initState() {
    super.initState();
    _load();
    _watch();
  }

  @override
  void dispose() {
    _waiting?.cancel();
    super.dispose();
  }

  /// Relit la liste quand la synchronisation a envoyé quelque chose.
  void _watch() {
    int? before;
    _waiting = widget.service.waiting().listen((count) {
      if (before != null && count < before!) _load();
      before = count;
    }, onError: (_) {});
  }

  /// Lit la liste. Sans Internet, c'est la dernière copie du téléphone.
  Future<void> _load() async {
    try {
      final overview = await widget.service.overview();
      if (!mounted) return;
      setState(() {
        final blocked = overview['blocked'];
        _failed = blocked is! List;
        _accounts = [
          for (final row in blocked is List ? blocked : const [])
            if (row is Map) Map<String, dynamic>.from(row),
        ];
      });
    } catch (_) {
      if (mounted) setState(() => _failed = true);
    }
  }

  /// Demande si on est sûr, puis débloque.
  Future<void> _unlock(Map<String, dynamic> account) async {
    final sure = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: Text(tr('Débloquer ce compte ?')),
        content: Text(
          '${account['name']}\n\n${tr('Vérifiez d’abord que c’est bien cette personne qui le demande.')}',
        ),
        actions: [
          AppButton.cancel(onPressed: () => Navigator.pop(dialog, false)),
          AppButton.primary(
            label: 'Débloquer',
            icon: Icons.lock_open_rounded,
            onPressed: () => Navigator.pop(dialog, true),
          ),
        ],
      ),
    );
    if (sure != true || !mounted) return;
    setState(() => _busy = '${account['id']}');
    String message;
    try {
      final sent = await widget.service.unlockAccount('${account['id']}');
      message = sent
          ? 'Compte débloqué. La personne peut se reconnecter.'
          : CoordinationService.queuedMessage;
    } on CoordinationActionException catch (error) {
      message = error.message;
    } catch (_) {
      message = 'Action refusée. Vérifiez la connexion puis réessayez.';
    }
    await _load();
    if (!mounted) return;
    setState(() => _busy = null);
    ScaffoldMessenger.of(
      context,
    ).showSnackBar(SnackBar(content: Text(tr(message))));
  }

  @override
  Widget build(BuildContext context) {
    final accounts = _accounts;
    return AppCard(
      title: tr('Comptes bloqués'),
      description: tr(
        'Après 5 erreurs de connexion, un compte reste bloqué. Désactivez le blocage pour que la personne puisse se reconnecter.',
      ),
      child: _failed
          ? _notReady()
          : accounts == null
          ? const Center(child: CircularProgressIndicator())
          : accounts.isEmpty
          ? Text(tr('Aucun compte bloqué'))
          : Column(children: [for (final account in accounts) _line(account)]),
    );
  }

  /// Une personne bloquée : son nom, son rôle, depuis quand, et l'interrupteur.
  Widget _line(Map<String, dynamic> account) {
    final waiting = account['_sync_status'] == 'pending';
    final since = DateTime.tryParse('${account['locked_since']}')?.toLocal();
    String two(int number) => '$number'.padLeft(2, '0');
    final lines = [
      '${tr('${account['role'] ?? ''}')} · ${account['username'] ?? ''}',
      if (waiting)
        tr('En attente d’envoi')
      else if (since != null)
        '${tr('Bloqué depuis le')} ${two(since.day)}/${two(since.month)}/${since.year} ${two(since.hour)}:${two(since.minute)}',
    ];
    final title = Text(
      '${account['name']}',
      style: const TextStyle(fontWeight: FontWeight.w600),
    );
    // La lecture seule voit la liste, sans interrupteur.
    if (account['can_act'] != true) {
      return ListTile(
        contentPadding: EdgeInsets.zero,
        title: title,
        subtitle: Text(lines.join('\n')),
      );
    }
    return SwitchListTile(
      contentPadding: EdgeInsets.zero,
      title: title,
      subtitle: Text(lines.join('\n')),
      value: !waiting,
      onChanged: waiting || _busy != null ? null : (_) => _unlock(account),
    );
  }

  /// En panne, ou jamais reçu sur ce téléphone.
  Widget _notReady() => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      Text(tr(NeverLoaded.message)),
      const SizedBox(height: 12),
      AppButton.text(
        label: 'Réessayer',
        icon: Icons.refresh_rounded,
        onPressed: _load,
      ),
    ],
  );
}
