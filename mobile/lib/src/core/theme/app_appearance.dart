import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// L'apparence choisie : claire, sombre, ou comme le téléphone.
abstract final class AppAppearance {
  /// Les trois choix possibles, avec les mêmes noms que sur le site.
  static const choices = <String>['light', 'dark', 'system'];

  /// Le choix actuel. Quand il change, toute l'application se redessine.
  static final choice = ValueNotifier<String>('light');

  static const _key = 'pharmacare.theme_preference';
  static const _storage = FlutterSecureStorage();

  /// Vrai s'il faut dessiner en sombre.
  static bool isDark(Brightness phone) =>
      choice.value == 'dark' ||
      (choice.value == 'system' && phone == Brightness.dark);

  /// On applique un choix et on s'en souvient. Un mot inconnu donne « clair ».
  static void apply(String? value) {
    choice.value = choices.contains(value) ? value! : 'light';
    unawaited(
      _storage.write(key: _key, value: choice.value).catchError((_) {}),
    );
  }

  /// Au démarrage, on relit le dernier choix pour l'écran de connexion.
  static Future<void> restore() async {
    try {
      final saved = await _storage.read(key: _key);
      if (choices.contains(saved)) choice.value = saved!;
    } catch (_) {
      // Rangement indisponible : on reste en clair.
    }
  }
}
