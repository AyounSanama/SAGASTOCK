import 'dart:async';

import 'package:flutter/foundation.dart';

/// Dit si la base du téléphone ne peut pas s'ouvrir.
/// Dans ce cas, l'application montre un message et n'efface rien.
abstract final class LocalDatabaseStatus {
  /// Vrai quand la base est bloquée.
  static final blocked = ValueNotifier<bool>(false);

  static Completer<void>? _retry;

  /// Bloque l'application jusqu'à ce que la personne touche « Réessayer ».
  static Future<void> waitForRetry() {
    blocked.value = true;
    return (_retry ??= Completer<void>()).future;
  }

  /// La personne a touché « Réessayer ».
  static void retry() {
    blocked.value = false;
    final waiting = _retry;
    _retry = null;
    waiting?.complete();
  }
}
