/// Les réglages de départ : l'adresse du serveur et les temps d'attente.
abstract final class AppConfig {
  /// L'environnement est choisi quand on fabrique l'application.
  /// API_BASE_URL passe toujours en premier : pratique si l'adresse du PC change.
  static const environment = String.fromEnvironment(
    'APP_ENV',
    defaultValue: 'development',
  );
  static const _overrideBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: '',
  );
  static const _developmentBaseUrl = String.fromEnvironment(
    'DEVELOPMENT_API_BASE_URL',
    // Point d'accès Windows « PC-SERGE » : le PC y a toujours l'adresse 192.168.137.1.
    defaultValue: 'http://192.168.137.1:8000/api/v1',
  );
  static const _stagingBaseUrl = String.fromEnvironment(
    'STAGING_API_BASE_URL',
    defaultValue: '',
  );
  static const _productionBaseUrl = String.fromEnvironment(
    'PRODUCTION_API_BASE_URL',
    defaultValue: '',
  );

  /// Validation clinique des ordonnances : masquée en V1, prévue en V4 (C-07).
  static const clinicalValidation = bool.fromEnvironment(
    'FEATURE_CLINICAL_VALIDATION',
  );

  /// TEMPORAIRE recette 22/12/2026 : à retirer après la recette.
  /// Construit avec `--dart-define=SKIP_PIN=true`, l'application d'essai ne
  /// demande plus le code PIN. Sans ce réglage, le PIN est toujours demandé.
  /// Jamais en production, même si le réglage est donné par erreur.
  static const skipPin =
      bool.fromEnvironment('SKIP_PIN') && environment != 'production';

  /// VERSION D'ESSAI SEULEMENT : la porte de l'ordinateur ouverte au Wi-Fi.
  /// 0 = l'application ne cherche pas l'ordinateur. Toujours 0 en production.
  static const localServerPort = environment == 'production'
      ? 0
      : int.fromEnvironment('LOCAL_SERVER_PORT');

  /// Délais réseau. Production : 5 s (connexion) / 12 s (réponse).
  /// Versions de test : 10 s / 60 s, car le serveur de démonstration sur le PC
  /// peut mettre près de 50 s à répondre au premier appel quand le PC est chargé.
  static Duration get connectTimeout => connectTimeoutFor(environment);

  /// Combien de temps on attend la réponse.
  static Duration get receiveTimeout => receiveTimeoutFor(environment);

  /// Combien de temps on essaie de joindre le serveur.
  static Duration connectTimeoutFor(String environment) =>
      Duration(seconds: environment == 'production' ? 5 : 10);

  /// Combien de temps on attend la réponse.
  static Duration receiveTimeoutFor(String environment) =>
      Duration(seconds: environment == 'production' ? 12 : 60);

  /// Le temps donné au serveur quand il crée un compte et envoie son e-mail.
  /// Couper trop tôt ferait croire que le compte n'existe pas.
  static const mailTimeout = Duration(seconds: 60);

  /// L'adresse du serveur, choisie seulement au moment de fabriquer l'application.
  static String get apiBaseUrl {
    final configured = (_overrideBaseUrl.isNotEmpty
        ? _overrideBaseUrl
        : switch (environment) {
            'development' => _developmentBaseUrl,
            'staging' => _stagingBaseUrl,
            'production' => _productionBaseUrl,
            _ => throw StateError('Environnement API inconnu : $environment'),
          });
    return validateBaseUrl(configured, environment: environment);
  }

  /// Vérifie et normalise une adresse d'API pour un environnement donné.
  static String validateBaseUrl(
    String configured, {
    required String environment,
  }) {
    if (configured.isEmpty) {
      throw StateError(
        'URL API absente pour l’environnement $environment. '
        'Fournissez API_BASE_URL avec --dart-define.',
      );
    }
    final uri = Uri.tryParse(configured);
    if (uri == null || !uri.hasScheme || !uri.hasAuthority) {
      throw StateError('URL API invalide : $configured');
    }
    // S-06 : HTTPS obligatoire en production (HTTP réservé aux versions de test).
    if (environment == 'production' && uri.scheme != 'https') {
      throw StateError('HTTPS obligatoire en production : $configured');
    }
    return configured.endsWith('/')
        ? configured.substring(0, configured.length - 1)
        : configured;
  }
}
