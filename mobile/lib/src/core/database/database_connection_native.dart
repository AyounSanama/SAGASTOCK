import 'dart:io';

import 'package:drift/drift.dart';
import 'package:drift/native.dart';
import 'package:path/path.dart' as path;
import 'package:path_provider/path_provider.dart';

/// Ouvre la base du téléphone.
QueryExecutor openPharmaCareDatabase() {
  return LazyDatabase(() async {
    final directory = await getApplicationSupportDirectory();
    final file = File(path.join(directory.path, 'pharmacare.sqlite'));
    return NativeDatabase.createInBackground(file);
  });
}
