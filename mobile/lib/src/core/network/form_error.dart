import 'package:dio/dio.dart';

/// Le premier message du serveur (« Ce code est déjà utilisé… »), sinon une phrase simple.
String formErrorMessage(
  DioException error, {
  required String fallback,
  String offline = 'Connexion requise pour enregistrer.',
}) {
  final data = error.response?.data;
  if (data is Map && data['errors'] is Map) {
    for (final value in (data['errors'] as Map).values) {
      if (value is List && value.isNotEmpty) return '${value.first}';
    }
  }
  if (error.response == null) return offline;
  // Le chef a coupé ce droit : le serveur l'explique, on le répète tel quel.
  if (error.response?.statusCode == 403 &&
      data is Map &&
      '${data['message']}'.startsWith('Votre responsable a désactivé')) {
    return '${data['message']}';
  }
  return error.response?.statusCode == 403
      ? 'Action réservée à la Coordination.'
      : fallback;
}
