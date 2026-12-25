import 'dart:async';

import 'package:flutter/widgets.dart';

import '../connectivity/server_status.dart';
import 'stock_watch.dart';

/// Pour un écran qui montre une liste : quand tout ce qui attendait est
/// parti au serveur, l'écran se recharge tout seul.
mixin RefreshAfterSync<T extends StatefulWidget> on State<T> {
  StreamSubscription<int>? _pending;
  VoidCallback? _onStock;
  VoidCallback? _onServer;

  /// Commence à suivre la file d'attente. À appeler une fois, au début.
  void refreshAfterSync(
    Stream<int> pendingCount,
    Future<void> Function() load,
  ) {
    refreshWhenOnline(load);
    var waiting = 0;
    _pending = pendingCount.listen((count) async {
      final finished = waiting > 0 && count == 0;
      waiting = count;
      if (!finished || !mounted) return;
      try {
        await load();
      } catch (_) {
        // Le réseau est reparti : l'écran garde ce qu'il montrait.
      }
    }, onError: (Object _) {});
  }

  /// Pour un écran qui montre du stock : il se recharge quand le stock a
  /// bougé, même si c'est une autre personne qui l'a changé.
  void refreshWhenStockMoves(Future<void> Function() load) {
    _onStock = () async {
      if (!mounted) return;
      try {
        await load();
      } catch (_) {
        // Le réseau est reparti : l'écran garde ce qu'il montrait.
      }
    };
    StockWatch.changes.addListener(_onStock!);
  }

  /// L'écran suit le serveur : il se redessine quand l'état change, et se
  /// recharge quand le serveur revient.
  void refreshWhenOnline(Future<void> Function() load) {
    var before = ServerStatus.shared.isOnline;
    _onServer = () async {
      if (!mounted) return;
      final back = before == false && ServerStatus.shared.isOnline == true;
      before = ServerStatus.shared.isOnline;
      setState(() {});
      if (!back) return;
      try {
        await load();
      } catch (_) {
        // Le réseau est reparti : l'écran garde ce qu'il montrait.
      }
    };
    ServerStatus.shared.state.addListener(_onServer!);
  }

  @override
  void dispose() {
    if (_onServer != null) {
      ServerStatus.shared.state.removeListener(_onServer!);
    }
    if (_onStock != null) StockWatch.changes.removeListener(_onStock!);
    _pending?.cancel();
    super.dispose();
  }
}
