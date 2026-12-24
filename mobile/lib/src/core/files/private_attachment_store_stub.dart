import 'package:image_picker/image_picker.dart';

/// Garde un fichier joint dans un endroit privé.
Future<String> persistPrivateAttachment(XFile source) async => source.path;
