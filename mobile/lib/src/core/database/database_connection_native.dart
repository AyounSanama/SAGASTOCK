import 'dart:io';

import 'package:drift/drift.dart';
import 'package:drift/native.dart';
import 'package:flutter/foundation.dart';
import 'package:path/path.dart' as path;
import 'package:path_provider/path_provider.dart';

import 'database_vault.dart';
import 'local_database_key.dart';
import 'local_database_status.dart';

/// Ouvre la base du téléphone, toujours chiffrée.
QueryExecutor openPharmaCareDatabase() => LazyDatabase(() async {
  final directory = await getApplicationSupportDirectory();
  return openEncryptedDatabase(
    File(path.join(directory.path, 'pharmacare.sqlite')),
  );
});

/// Prépare puis ouvre une base chiffrée. Si la clé manque, l'application
/// montre un message et attend « Réessayer » : rien n'est effacé.
Future<QueryExecutor> openEncryptedDatabase(
  File file, {
  LocalDatabaseKey keys = const LocalDatabaseKey(),
}) async {
  while (true) {
    try {
      final key = await prepareDatabase(file, keys: keys);
      return NativeDatabase.createInBackground(file, setup: _unlockWith(key));
    } catch (error) {
      // Jamais la clé ni une donnée dans ce message, seulement la sorte.
      debugPrint('Base du téléphone bloquée : ${error.runtimeType}');
      await LocalDatabaseStatus.waitForRetry();
    }
  }
}

/// Ce que la base fait dès son ouverture. Cette fonction est à part pour
/// n'emporter que la clé vers le travail en arrière-plan.
DatabaseSetup _unlockWith(String? key) =>
    (database) => unlockDatabase(database, key);
