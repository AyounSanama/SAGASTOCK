import 'package:dio/dio.dart';

import '../config/app_config.dart';
import '../connectivity/server_status.dart';
import '../localization/app_locale.dart';

/// Le facteur : il porte les demandes au serveur.
class ApiClient {
  ApiClient({Dio? dio})
    : dio =
          dio ??
          Dio(
            BaseOptions(
              baseUrl: AppConfig.apiBaseUrl,
              connectTimeout: AppConfig.connectTimeout,
              receiveTimeout: AppConfig.receiveTimeout,
              headers: const {'Accept': 'application/json'},
            ),
          ) {
    if (dio == null) this.dio.interceptors.add(_followServer());
  }

  final Dio dio;

  /// Chaque demande part vers l'adresse qui marche en ce moment, et sa
  /// réponse (ou son silence) dit si le serveur est là.
  static Interceptor _followServer() => InterceptorsWrapper(
    onRequest: (options, handler) {
      options.baseUrl = ServerStatus.shared.address;
      // Le serveur écrit ses messages d'erreur dans la langue choisie.
      options.headers['X-Langue'] = AppLocale.current.value.languageCode;
      // Serveur déjà connu comme absent : une lecture passe tout de suite aux
      // données du téléphone, et on revérifie le serveur en même temps.
      // Un envoi essaie quand même, mais n'attend pas longtemps.
      if (ServerStatus.shared.isOnline == false) {
        if (options.method.toUpperCase() == 'GET') {
          ServerStatus.shared.doubt();
          return handler.reject(
            DioException.connectionError(
              requestOptions: options,
              reason: 'Serveur injoignable',
            ),
          );
        }
        options.connectTimeout = const Duration(seconds: 3);
      }
      handler.next(options);
    },
    onResponse: (response, handler) {
      ServerStatus.shared.reached();
      handler.next(response);
    },
    onError: (error, handler) {
      if (error.response != null) {
        ServerStatus.shared.reached();
      } else if (error.type != DioExceptionType.cancel) {
        ServerStatus.shared.doubt();
      }
      handler.next(error);
    },
  );
}
