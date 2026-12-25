import 'dart:convert';
import 'dart:io';
import 'dart:isolate';

import 'package:crypto/crypto.dart';
import 'package:flutter/foundation.dart';
import 'package:sqlite3/sqlite3.dart';

import 'local_database_key.dart';

/// Ce que contient le fichier de la base.
enum DatabaseFileState {
  /// Pas encore de base.
  absent,

  /// Une ancienne base, lisible par tout le monde.
  plain,

  /// Une base chiffrée.
  encrypted,
}

/// La base est chiffrée, mais sa clé manque ou n'est pas la bonne.
class DatabaseLockedException implements Exception {
  const DatabaseLockedException(this.reason);
  final String reason;

  @override
  String toString() => 'DatabaseLockedException: $reason';
}

/// Regarde le début du fichier : une base en clair commence toujours
/// par les mots « SQLite format 3 ».
DatabaseFileState databaseFileState(File file) {
  if (!file.existsSync() || file.lengthSync() == 0) {
    return DatabaseFileState.absent;
  }
  final reader = file.openSync();
  try {
    final start = latin1.decode(reader.readSync(15));
    return start == 'SQLite format 3'
        ? DatabaseFileState.plain
        : DatabaseFileState.encrypted;
  } finally {
    reader.closeSync();
  }
}

/// Donne la clé à la base, juste après son ouverture.
/// Sans clé (`null`), la base est une ancienne base en clair.
void unlockDatabase(Database database, String? key) {
  // Les petits fichiers de travail restent en mémoire, jamais sur le disque.
  database.execute('PRAGMA temp_store = MEMORY');
  if (key == null) return;
  _chooseCipher(database);
  // « x'...' » : la clé est déjà faite de hasard, inutile de la transformer.
  database.execute("PRAGMA key = \"x'$key'\"");
}

/// Choisit le chiffrement (format SQLCipher 4, décision du 02/10/2026).
void _chooseCipher(Database database) {
  // Un moteur ordinaire ne répond rien ici. Il écrirait en clair sans le dire :
  // on refuse donc de continuer.
  if (database.select('PRAGMA cipher').isEmpty) {
    throw StateError('Ce moteur de base ne sait pas chiffrer.');
  }
  database
    ..execute("PRAGMA cipher = 'sqlcipher'")
    ..execute('PRAGMA legacy = 4');
}

/// Prépare la base avant de l'ouvrir et donne la clé à utiliser.
///
/// - Pas de base : on crée la clé, la base naîtra chiffrée.
/// - Base chiffrée : on lit la clé et on vérifie qu'elle ouvre.
/// - Ancienne base en clair : on la chiffre sans rien perdre.
///
/// Le résultat est `null` seulement si une ancienne base n'a pas pu être
/// chiffrée (téléphone plein, par exemple) : on continue avec elle, sans rien
/// perdre, et on réessaie au prochain démarrage.
Future<String?> prepareDatabase(
  File file, {
  LocalDatabaseKey keys = const LocalDatabaseKey(),
  Duration settle = const Duration(seconds: 2),
  @visibleForTesting void Function(String step)? onStep,
}) async {
  final state = databaseFileState(file);
  var key = await keys.read();

  if (state == DatabaseFileState.encrypted) {
    if (key == null) throw const DatabaseLockedException('clé absente');
    final known = key;
    final path = file.path;
    await Isolate.run(() => _checkOpens(path, known));
    // Un reste d'une conversion coupée juste à la fin.
    _discard(File(_nextPath(path)));
    return key;
  }

  try {
    if (key == null) {
      key = await keys.create();
      // Android écrit le coffre sur le disque un instant après. On attend
      // avant de chiffrer : si le téléphone s'éteint, la clé est déjà gardée.
      if (state == DatabaseFileState.plain) await Future<void>.delayed(settle);
    }
  } catch (_) {
    // Coffre en panne : on ne chiffre pas une base qu'on ne saurait plus ouvrir.
    if (state == DatabaseFileState.plain) return null;
    rethrow;
  }
  if (state == DatabaseFileState.absent) return key;

  final path = file.path;
  final known = key;
  try {
    if (onStep != null) {
      encryptDatabase(path, known, onStep: onStep);
    } else {
      await Isolate.run(() => encryptDatabase(path, known));
    }
    return key;
  } catch (error) {
    // Déjà remplacée ? Elle est complète et vérifiée. Sinon l'ancienne est
    // toujours là, intacte.
    if (databaseFileState(file) == DatabaseFileState.encrypted) return key;
    // Téléphone plein, par exemple : on rend la place prise par l'essai.
    try {
      _discard(File(_nextPath(path)));
    } catch (_) {
      // Ce sera fait au prochain démarrage.
    }
    debugPrint('Base pas encore chiffrée : ${error.runtimeType}');
    return null;
  }
}

/// Le nom de la base chiffrée pendant sa préparation.
String _nextPath(String path) => '$path.nouveau';

/// Chiffre une ancienne base. Elle n'est pas touchée avant la toute fin :
/// une coupure à n'importe quel moment ne fait rien perdre.
@visibleForTesting
void encryptDatabase(
  String path,
  String key, {
  void Function(String step)? onStep,
}) {
  final next = File(_nextPath(path));
  // Un essai coupé la dernière fois : on recommence du début.
  _discard(next);

  // 1. Ouvrir l'ancienne : si elle a été coupée, SQLite la répare ici.
  final before = _fingerprint(path, null);
  onStep?.call('lue');

  // 2. En faire une copie, et chiffrer seulement la copie.
  File(path).copySync(next.path);
  onStep?.call('copiee');
  final copy = sqlite3.open(next.path);
  try {
    unlockDatabase(copy, null);
    _chooseCipher(copy);
    copy.execute("PRAGMA rekey = \"x'$key'\"");
  } finally {
    copy.close();
  }
  onStep?.call('chiffree');

  // 3. Comparer chaque ligne de chaque tableau.
  if (databaseFileState(next) != DatabaseFileState.encrypted ||
      _fingerprint(next.path, key) != before) {
    _discard(next);
    throw StateError('La base chiffrée est différente de l’ancienne.');
  }
  onStep?.call('verifiee');

  // 4. Remplacer l'ancienne d'un seul coup.
  next.renameSync(path);
  onStep?.call('remplacee');
}

/// Résume tout le contenu d'une base : une seule lettre changée se voit.
String _fingerprint(String path, String? key) {
  final database = sqlite3.open(path);
  try {
    unlockDatabase(database, key);
    final health = database.select('PRAGMA integrity_check');
    if ('${health.first.values.first}' != 'ok') {
      throw StateError('Base abîmée.');
    }
    final result = <String>[
      'version ${database.select('PRAGMA user_version').first.values.first}',
    ];
    final plan = database.select(
      "SELECT type, name, sql FROM sqlite_master WHERE name NOT LIKE 'sqlite_%' ORDER BY name",
    );
    for (final item in plan) {
      result.add('${item['type']} ${item['name']} ${item['sql']}');
      if (item['type'] != 'table') continue;
      var count = 0;
      final sink = _LastDigest();
      final hash = sha256.startChunkedConversion(sink);
      final statement = database.prepare(
        'SELECT * FROM "${item['name']}" ORDER BY rowid',
      );
      try {
        final rows = statement.selectCursor();
        while (rows.moveNext()) {
          count++;
          hash.add(utf8.encode('${jsonEncode(rows.current.values)}\n'));
        }
      } finally {
        statement.close();
      }
      hash.close();
      result.add('$count lignes ${sink.value}');
    }
    return result.join('\n');
  } finally {
    database.close();
  }
}

/// Garde le résultat du calcul.
class _LastDigest implements Sink<Digest> {
  Digest? value;

  @override
  void add(Digest data) => value = data;

  @override
  void close() {}
}

/// Vérifie que la clé ouvre bien la base.
void _checkOpens(String path, String key) {
  final database = sqlite3.open(path);
  try {
    unlockDatabase(database, key);
    database.select('SELECT count(*) FROM sqlite_master');
  } on SqliteException catch (error) {
    // 26 : « ce n'est pas une base », donc mauvaise clé.
    if (error.resultCode == 26) {
      throw const DatabaseLockedException('mauvaise clé');
    }
    rethrow;
  } finally {
    database.close();
  }
}

/// Enlève une préparation inachevée et ses fichiers de travail.
void _discard(File next) {
  for (final suffix in const ['', '-journal', '-wal', '-shm']) {
    final file = File('${next.path}$suffix');
    if (file.existsSync()) file.deleteSync();
  }
}
