// Enregistre un fichier de rapport sur le téléphone, puis l'ouvre.
// Sur Android : dans « Téléchargements/PharmaCare » (le code Android est
// dans MainActivity.kt). Ailleurs (tests, iPhone) : dans les documents
// de l'application.
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';

import 'report_exporter.dart';

/// Un fichier enregistré : son nom et l'adresse pour l'ouvrir.
class SavedReportFile {
  const SavedReportFile({
    required this.name,
    required this.location,
    required this.mime,
  });

  /// Le nom du fichier.
  final String name;

  /// L'adresse du fichier (« content://… » sur Android, sinon un chemin).
  final String location;

  /// Le type du fichier.
  final String mime;
}

/// Range les fichiers de rapport et sait les ouvrir.
class ReportFileSaver {
  const ReportFileSaver();

  /// Le canal qui parle au code Android.
  static const _channel = MethodChannel('org.sagastock/report_files');

  /// Vrai sur un téléphone Android (pas dans les tests).
  bool get _android => !kIsWeb && Platform.isAndroid;

  /// Enregistre le fichier et rend où il est.
  Future<SavedReportFile> save(ReportFile file) async {
    if (_android) {
      final location = await _channel.invokeMethod<String>('saveToDownloads', {
        'name': file.name,
        'mime': file.mime,
        'bytes': file.bytes,
      });
      if (location == null || location.isEmpty) {
        throw StateError('Le fichier n’a pas pu être enregistré.');
      }
      return SavedReportFile(
        name: file.name,
        location: location,
        mime: file.mime,
      );
    }
    final folder = Directory(
      p.join((await getApplicationDocumentsDirectory()).path, 'PharmaCare'),
    );
    await folder.create(recursive: true);
    final target = File(p.join(folder.path, file.name));
    await target.writeAsBytes(file.bytes, flush: true);
    return SavedReportFile(
      name: file.name,
      location: target.path,
      mime: file.mime,
    );
  }

  /// Ouvre le fichier avec une application du téléphone.
  /// Rend `false` si aucune application ne sait l'ouvrir.
  Future<bool> open(SavedReportFile file) async {
    if (!_android) return false;
    try {
      return await _channel.invokeMethod<bool>('openFile', {
            'uri': file.location,
            'mime': file.mime,
          }) ??
          false;
    } on PlatformException {
      return false;
    }
  }
}
