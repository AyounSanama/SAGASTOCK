import 'dart:async';

import '../../../core/localization/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/sync/stock_watch.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/theme/app_tokens.dart';
import '../data/notification_service.dart';
import '../../../core/localization/app_texts.dart';

/// La cloche des accueils, avec le nombre de messages pas encore lus.
///
/// Elle montre d'abord le nombre gardé dans le téléphone, puis demande au
/// serveur. Sans Internet, elle garde le nombre du téléphone.
class NotificationBell extends StatefulWidget {
  const NotificationBell({
    this.onBanner = false,
    this.countSaved,
    this.countNow,
    super.key,
  });

  /// Vrai sur la bande bleue du haut : la cloche est alors blanche.
  final bool onBanner;

  /// Pour les tests : le nombre gardé, puis le nombre à jour.
  final Future<int> Function()? countSaved;
  final Future<int> Function()? countNow;

  @override
  State<NotificationBell> createState() => _NotificationBellState();
}

/// Ce que la cloche retient pendant qu'on s'en sert.
class _NotificationBellState extends State<NotificationBell>
    with WidgetsBindingObserver {
  late final NotificationService _service = NotificationService();
  Timer? _timer;
  int _count = 0;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    NotificationService.changes.addListener(_recount);
    StockWatch.changes.addListener(_ask);
    unawaited(_start());
    // On regarde à nouveau toutes les deux minutes, comme la synchronisation.
    _timer = Timer.periodic(
      const Duration(minutes: 2),
      (_) => unawaited(_refresh()),
    );
  }

  @override
  void dispose() {
    _timer?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    NotificationService.changes.removeListener(_recount);
    StockWatch.changes.removeListener(_ask);
    super.dispose();
  }

  /// L'application revient à l'écran : on regarde s'il y a du nouveau.
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) unawaited(_refresh());
  }

  /// D'abord le nombre du téléphone (tout de suite), puis celui du serveur.
  Future<void> _start() async {
    await _show(widget.countSaved ?? () => _service.savedUnreadCount());
    await _refresh();
  }

  /// Des messages viennent d'être lus sur une autre page : on recompte.
  void _recount() =>
      unawaited(_show(widget.countSaved ?? () => _service.savedUnreadCount()));

  /// Du stock a bougé : il y a peut-être un nouveau message.
  void _ask() => unawaited(_refresh());

  /// Demande le nombre au serveur.
  Future<void> _refresh() =>
      _show(widget.countNow ?? () => _service.unreadCount());

  /// Montre ce nombre. Une cloche en panne ne doit jamais bloquer l'accueil.
  Future<void> _show(Future<int> Function() read) async {
    try {
      final count = await read();
      if (mounted) setState(() => _count = count);
    } catch (_) {
      // On garde le dernier nombre connu.
    }
  }

  /// Ouvre les messages, puis recompte au retour.
  Future<void> _open() async {
    await context.push('/notifications');
    if (mounted) await _start();
  }

  @override
  Widget build(BuildContext context) => IconButton(
    tooltip: _count == 0
        ? tr('Notifications')
        : tr('Notifications : $_count non lue${_count > 1 ? 's' : ''}'),
    onPressed: _open,
    // Même taille et même forme que le bouton du menu.
    style: IconButton.styleFrom(
      minimumSize: const Size.square(44),
      fixedSize: const Size.square(44),
      foregroundColor: widget.onBanner ? Colors.white : AppTheme.ink,
      backgroundColor: widget.onBanner
          ? Colors.white.withValues(alpha: .14)
          : AppTheme.ink.withValues(alpha: .08),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(13)),
    ),
    icon: Badge(
      isLabelVisible: _count > 0,
      backgroundColor: AppColors.danger,
      textColor: AppColors.dangerSurface,
      label: Text(_count > 99 ? '99+' : '$_count'),
      child: const Icon(Icons.notifications_none_rounded, size: 24),
    ),
  );
}
