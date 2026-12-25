import 'dart:math';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// La clé secrète qui ouvre la base du téléphone.
///
/// Elle est tirée au hasard par le téléphone et rangée dans son coffre.
/// Elle n'est jamais affichée, ni notée ailleurs, ni envoyée au serveur.
class LocalDatabaseKey {
  const LocalDatabaseKey({FlutterSecureStorage storage = _vault})
    : _storage = storage;

  final FlutterSecureStorage _storage;

  /// Le nom de la case de la clé.
  static const name = 'local_database_key';

  /// Un coffre à part, seulement pour cette clé.
  ///
  /// `resetOnError: false` est très important : le coffre ordinaire s'efface
  /// tout seul à la moindre erreur. Ici, cela rendrait la base illisible.
  static const _vault = FlutterSecureStorage(
    aOptions: AndroidOptions(
      resetOnError: false,
      storageNamespace: 'pharmacare_base',
    ),
    // iPhone : la clé reste sur cet appareil, jamais dans une sauvegarde.
    iOptions: IOSOptions(
      accountName: 'pharmacare_base',
      accessibility: KeychainAccessibility.first_unlock_this_device,
    ),
  );

  /// Lit la clé, ou rien s'il n'y en a pas encore.
  Future<String?> read() async {
    final value = await _storage.read(key: name);
    if (value == null) return null;
    if (!isValid(value)) throw StateError('Clé de la base abîmée.');
    return value;
  }

  /// Crée la clé, puis la relit pour être sûr qu'elle est bien rangée.
  Future<String> create() async {
    final random = Random.secure();
    final value = [
      for (var i = 0; i < 32; i++)
        random.nextInt(256).toRadixString(16).padLeft(2, '0'),
    ].join();
    await _storage.write(key: name, value: value);
    if (await read() != value) throw StateError('Clé de la base non gardée.');
    return value;
  }

  /// Une bonne clé : 64 signes, de 0 à 9 et de a à f (256 bits).
  static bool isValid(String value) =>
      RegExp(r'^[0-9a-f]{64}$').hasMatch(value);
}
