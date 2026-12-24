import 'dart:async';

import 'package:flutter/widgets.dart';

/// Pour un écran qui montre une liste : quand tout ce qui attendait est
/// parti au serveur, l'écran se recharge tout seul.
mixin RefreshAfterSync<T extends StatefulWidget> on State<T> {
  StreamSubscription<int>? _pending;

  /// Commence à suivre la file d'attente. À appeler une fois, au début.
  void refreshAfterSync(
    Stream<int> pendingCount,
    Future<void> Function() load,
  ) {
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

  @override
  void dispose() {
    _pending?.cancel();
    super.dispose();
  }
}
