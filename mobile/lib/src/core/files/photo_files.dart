// Choisit la bonne façon de toucher aux fichiers selon l'appareil.
export 'photo_files_stub.dart' if (dart.library.io) 'photo_files_native.dart';
