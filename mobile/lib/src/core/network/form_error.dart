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
  return error.response?.statusCode == 403
      ? 'Action réservée à la Coordination.'
      : fallback;
}
