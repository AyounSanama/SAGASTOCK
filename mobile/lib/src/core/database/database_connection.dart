// Choisit la bonne façon d'ouvrir la base selon l'appareil.
import 'package:drift/drift.dart';

import 'database_connection_stub.dart'
    if (dart.library.io) 'database_connection_native.dart'
    as implementation;

/// Ouvre la base du téléphone.
QueryExecutor openPharmaCareDatabase() =>
    implementation.openPharmaCareDatabase();
