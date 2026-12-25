import 'dart:convert';
import 'dart:io';
import 'package:dio/dio.dart';
import 'package:crypto/crypto.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:uuid/uuid.dart';
import '../../../core/network/api_client.dart';
import '../../../core/database/app_database.dart';
import '../../../core/sync/offline_operation_service.dart';
import '../../../core/database/local_database_key.dart';
import '../../../core/sync/sync_bootstrap.dart';
import '../../configuration/data/effective_configuration_service.dart';

/// Tout ce qui touche au compte : connexion, déconnexion, mot de passe.
class AuthService {
  AuthService({
    ApiClient? client,
    FlutterSecureStorage? storage,
    AppDatabase? database,
  }) : _client = client ?? ApiClient(),
       _storage = storage ?? const FlutterSecureStorage(),
       _database = database;
  final ApiClient _client;
  final FlutterSecureStorage _storage;

  /// La base du téléphone (une base de test dans les tests).
  final AppDatabase? _database;
  static const _tokenKey = 'auth_token',
      _deviceKey = 'device_id',
      _userKey = 'cached_user',
      _authenticatedAtKey = 'authenticated_at',
      _offlineVerifierKey = 'offline_password_verifier';
  static const _pendingLocaleKey = 'pending_preferred_locale';

  /// Clé de chiffrement de la base locale (DEC-10, lot d) : liée à
  /// l'installation, jamais au compte ni au PIN.
  static const localDatabaseKeyName = LocalDatabaseKey.name;

  /// Valeurs conservées quand la session est fermée (déconnexion, PIN oublié,
  /// 5 codes faux, jeton expiré) : sans elles, les opérations en attente
  /// deviendraient illisibles ou orphelines.
  static const preservedStorageKeys = {_deviceKey, localDatabaseKeyName};
  static const _maximumOfflineSession = Duration(days: 30);

  /// Dit si quelqu'un est connecté.
  Future<bool> hasSession() async {
    final token = await _storage.read(key: _tokenKey);
    final user = await _storage.read(key: _userKey);
    return token != null && user != null;
  }

  /// La personne gardée sur le téléphone.
  Future<Map<String, dynamic>?> cachedUser() async {
    final value = await _storage.read(key: _userKey);
    return value == null ? null : jsonDecode(value) as Map<String, dynamic>;
  }

  /// Redemande les droits de la personne quand le serveur répond.
  /// Sans réseau, on garde la dernière identité connue pour continuer à travailler.
  Future<Map<String, dynamic>?> refreshedUser() async {
    try {
      final response = await _client.dio.get<Map<String, dynamic>>(
        '/auth/me',
        options: await _authorized(),
      );
      final user = response.data?['user'] as Map<String, dynamic>?;
      if (user != null) {
        await _storage.write(key: _userKey, value: jsonEncode(user));
        return user;
      }
    } catch (_) {
      // Sans réseau, les droits gardés dans le téléphone font foi.
    }
    return cachedUser();
  }

  /// Joint la clé de la personne à la demande.
  Future<Options> _authorized() async {
    final token = await _storage.read(key: _tokenKey);
    return Options(headers: {'Authorization': 'Bearer $token'});
  }

  /// Connecte la personne.
  Future<Map<String, dynamic>> login({
    required String email,
    required String password,
    // Le code de la double authentification, seulement si le serveur le demande.
    String? twoFactorCode,
  }) async {
    var deviceId = await _storage.read(key: _deviceKey);
    deviceId ??= const Uuid().v4();
    await _storage.write(key: _deviceKey, value: deviceId);
    // Android peut signaler « hors ligne » alors que le serveur local est
    // joignable. On tente donc toujours l'API avant le cache hors connexion.
    Response<Map<String, dynamic>> response;
    try {
      response = await _client.dio.post<Map<String, dynamic>>(
        '/auth/login',
        data: {
          'login': email,
          'password': password,
          'device_name': Platform.isIOS
              ? 'iPhone PharmaCare'
              : 'Android PharmaCare',
          'device_id': deviceId,
          'platform': Platform.isIOS ? 'ios' : 'android',
          'two_factor_code': ?twoFactorCode,
        },
      );
    } on DioException catch (error) {
      final data = error.response?.data;
      // Le mot de passe est bon, mais il manque le code du téléphone.
      if (data is Map && data['code'] == 'two_factor_required') {
        throw const TwoFactorRequiredException();
      }
      if (error.response != null) rethrow;
      if (await _hasOfflineCache()) {
        return _offlineLogin(
          login: email,
          password: password,
          deviceId: deviceId,
        );
      }
      throw ServerUnavailableException.fromDio(error);
    }
    final token = response.data?['token'] as String?;
    final user = response.data?['user'] as Map<String, dynamic>?;
    if (token == null || user == null) {
      throw StateError('R\u00e9ponse de connexion incompl\u00e8te.');
    }
    // Connexion réussie : on repart de zéro. Rien du compte d'avant ne doit rester.
    await clearAuthenticatedSession(revokeRemoteToken: false);
    await _storage.write(key: _tokenKey, value: token);
    await _storage.write(key: _userKey, value: jsonEncode(user));
    await _storage.write(
      key: _authenticatedAtKey,
      value: DateTime.now().toIso8601String(),
    );
    await _storage.write(
      key: _offlineVerifierKey,
      value: _passwordVerifier(
        deviceId: deviceId,
        login: email,
        password: password,
      ),
    );
    user['session_mode'] = 'online';
    await _storage.write(key: _userKey, value: jsonEncode(user));
    final pendingLocale = await _storage.read(key: _pendingLocaleKey);
    if (pendingLocale != null) {
      try {
        await updatePreferredLocale(pendingLocale);
      } catch (_) {
        // Un refus du serveur ne doit jamais empêcher la connexion.
      }
    }
    try {
      await EffectiveConfigurationService(
        client: _client,
        storage: _storage,
      ).refresh();
    } catch (_) {
      // Une configuration distante indisponible ne doit jamais empêcher la
      // première ouverture ni le fonctionnement Offline-First.
    }
    await SyncBootstrap.startForCachedSession();
    return user;
  }

  /// Connecte sans Internet, si la personne est déjà venue sur ce téléphone.
  Future<Map<String, dynamic>> _offlineLogin({
    required String login,
    required String password,
    required String deviceId,
  }) async {
    final user = await cachedUser();
    final token = await _storage.read(key: _tokenKey);
    final expected = await _storage.read(key: _offlineVerifierKey);
    final normalized = login.trim().toLowerCase();
    final cachedLogin = '${user?['email'] ?? ''}'.trim().toLowerCase();
    final cachedUsername = '${user?['username'] ?? ''}'.trim().toLowerCase();
    final actual = _passwordVerifier(
      deviceId: deviceId,
      login: login,
      password: password,
    );
    if (user == null ||
        token == null ||
        expected == null ||
        !await _offlineSessionIsValid() ||
        (normalized != cachedLogin && normalized != cachedUsername) ||
        actual != expected) {
      throw const OfflineAuthenticationException();
    }
    user['session_mode'] = 'offline';
    await _storage.write(key: _userKey, value: jsonEncode(user));
    return user;
  }

  /// Fabrique une empreinte du mot de passe. Le mot de passe n'est jamais gardé.
  String _passwordVerifier({
    required String deviceId,
    required String login,
    required String password,
  }) {
    final normalized = login.trim().toLowerCase();
    return sha256
        .convert(utf8.encode('$deviceId:$normalized:$password'))
        .toString();
  }

  /// Demande le lien par e-mail.
  Future<String> forgotPassword(String email) async {
    final response = await _client.dio.post<Map<String, dynamic>>(
      '/auth/forgot-password',
      data: {'email': email},
    );
    return response.data?['message'] as String? ??
        'Si ce compte existe, un lien a \u00e9t\u00e9 envoy\u00e9.';
  }

  /// Donne un nouveau mot de passe.
  Future<void> resetPassword({
    required String email,
    required String token,
    required String password,
  }) async {
    await _client.dio.post<void>(
      '/auth/reset-password',
      data: {
        'email': email,
        'token': token,
        'password': password,
        'password_confirmation': password,
      },
    );
  }

  /// Dit s'il y a des données gardées.
  Future<bool> _hasOfflineCache() async {
    final user = await cachedUser();
    final token = await _storage.read(key: _tokenKey);
    final expected = await _storage.read(key: _offlineVerifierKey);
    return user != null &&
        token != null &&
        expected != null &&
        await _offlineSessionIsValid();
  }

  /// Dit si l'on peut encore travailler sans Internet.
  Future<bool> _offlineSessionIsValid() async {
    final value = await _storage.read(key: _authenticatedAtKey);
    final authenticatedAt = value == null ? null : DateTime.tryParse(value);
    if (authenticatedAt == null) return false;
    return DateTime.now().toUtc().difference(authenticatedAt.toUtc()) <=
        _maximumOfflineSession;
  }

  /// Change le mot de passe.
  Future<void> changePassword({
    required String currentPassword,
    required String password,
  }) async {
    await _client.dio.put<void>(
      '/auth/password',
      data: {
        'current_password': currentPassword,
        'password': password,
        'password_confirmation': password,
      },
      options: await _authorized(),
    );
    final user = await cachedUser();
    if (user != null) {
      user['must_change_password'] = false;
      await _storage.write(key: _userKey, value: jsonEncode(user));
    }
  }

  /// L'apparence suit la personne : on la garde ici et sur le serveur.
  /// Sans réseau, le choix est actif tout de suite sur ce téléphone et part
  /// au serveur au retour d'Internet (file d'attente).
  Future<void> updateTheme(String theme) async {
    await _updateCachedUser({'theme_preference': theme});
    try {
      await _queue('PUT', '/auth/theme', {'theme_preference': theme});
    } catch (_) {
      // Refus du serveur : le choix reste actif sur ce téléphone.
    }
  }

  /// Envoie une demande, ou la garde dans la file d'attente sans Internet.
  /// Rend vrai si le serveur l'a reçue.
  Future<bool> _queue(
    String method,
    String endpoint,
    Map<String, dynamic> payload,
  ) =>
      OfflineOperationService(
        client: _client,
        storage: _storage,
        database: _database,
      ).execute(
        method: method,
        endpoint: endpoint,
        payload: payload,
        entityType: 'preferences',
      );

  /// Double authentification, étape 1 : le mot de passe, puis la clé secrète.
  Future<String> startTwoFactor(String password) async {
    final response = await _client.dio.post<Map<String, dynamic>>(
      '/auth/two-factor',
      data: {'current_password': password},
      options: await _authorized(),
    );
    return '${response.data?['secret'] ?? ''}';
  }

  /// Étape 2 : un premier code juste. On reçoit les codes de secours.
  Future<List<String>> confirmTwoFactor(String code) async {
    final response = await _client.dio.post<Map<String, dynamic>>(
      '/auth/two-factor/confirm',
      data: {'code': code},
      options: await _authorized(),
    );
    await _updateCachedUser({
      'two_factor_enabled': true,
      'two_factor_setup_required': false,
    });
    return (response.data?['recovery_codes'] as List<dynamic>? ?? const [])
        .map((code) => '$code')
        .toList();
  }

  /// Éteindre : il faut le mot de passe et un code.
  Future<void> disableTwoFactor(String password, String code) async {
    await _client.dio.delete<void>(
      '/auth/two-factor',
      data: {'current_password': password, 'code': code},
      options: await _authorized(),
    );
    await _updateCachedUser({'two_factor_enabled': false});
  }

  /// Le journal d'audit (Admin Sago), une page à la fois. Chaque page lue
  /// est gardée : sans Internet, on revoit la dernière copie.
  Future<Map<String, dynamic>> auditLogs({
    int page = 1,
    String search = '',
    bool suspicious = false,
  }) => _readKept('/security/audits', {
    'page': page,
    if (search.isNotEmpty) 'search': search,
    if (suspicious) 'suspicious': 1,
  });

  /// Les activités suspectes et les comptes bloqués en ce moment (Admin Sago),
  /// avec la dernière copie quand il n'y a pas de réseau.
  Future<Map<String, dynamic>> securityAlerts() =>
      _readKept('/security/alerts', const {});

  /// Lit sur le serveur et garde une copie dans le coffre du téléphone.
  /// Sans réseau, rend la copie (ou une fiche vide si on n'a jamais lu).
  Future<Map<String, dynamic>> _readKept(
    String path,
    Map<String, dynamic> query,
  ) async {
    final key = 'offline_read_$path${jsonEncode(query)}';
    try {
      final response = await _client.dio.get<Map<String, dynamic>>(
        path,
        queryParameters: query,
        options: await _authorized(),
      );
      final data = response.data ?? const <String, dynamic>{};
      await _storage.write(key: key, value: jsonEncode(data));
      return data;
    } on DioException catch (error) {
      if (error.response != null) rethrow;
      final kept = await _storage.read(key: key);
      return kept == null
          ? const <String, dynamic>{}
          : (jsonDecode(kept) as Map).cast<String, dynamic>();
    }
  }

  /// Débloquer, désactiver ou réactiver un compte Coordination (Admin Sago).
  /// Rend faux si l'action attend le réseau (gardée sur le téléphone).
  Future<bool> accountAction(String userId, String action) =>
      OfflineOperationService(
        client: _client,
        storage: _storage,
        database: _database,
      ).execute(
        method: 'POST',
        endpoint: '/security/accounts/$userId/$action',
        payload: const {},
        entityType: 'account',
      );

  /// On corrige quelques cases de la fiche gardée dans le téléphone.
  Future<void> _updateCachedUser(Map<String, dynamic> values) async {
    final user = await cachedUser();
    if (user == null) return;
    await _storage.write(
      key: _userKey,
      value: jsonEncode({...user, ...values}),
    );
  }

  /// Change la langue sur le serveur aussi.
  Future<void> updatePreferredLocale(String locale) async {
    if (!const ['fr', 'en'].contains(locale)) {
      throw ArgumentError.value(locale, 'locale', 'Langue non prise en charge');
    }
    final user = await cachedUser();
    if (user == null) throw StateError('Session locale absente.');
    user['preferred_locale'] = locale;
    await _storage.write(key: _userKey, value: jsonEncode(user));
    // Sans réseau, la langue part dans la file d'attente et sera envoyée
    // au serveur au retour d'Internet. Un refus du serveur remonte.
    await _queue('PUT', '/auth/locale', {'preferred_locale': locale});
    await _storage.delete(key: _pendingLocaleKey);
  }

  /// Les appareils reliés au compte.
  Future<List<Map<String, dynamic>>> devices() async {
    final response = await _client.dio.get<Map<String, dynamic>>(
      '/auth/devices',
      options: await _authorized(),
    );
    return (response.data?['devices'] as List<dynamic>? ?? [])
        .cast<Map<String, dynamic>>();
  }

  /// Coupe un appareil.
  Future<void> revokeDevice(String id) async {
    await _client.dio.delete<void>(
      '/auth/devices/$id',
      options: await _authorized(),
    );
  }

  /// Déconnecte la personne.
  Future<void> logout() async {
    final token = await _storage.read(key: _tokenKey);
    if (token != null) {
      try {
        // Termine d'abord les écritures autorisées encore en attente. En cas
        // d'absence réseau, elles restent dans Drift pour la prochaine
        // authentification du même utilisateur.
        await SyncBootstrap.syncNow();
        await _client.dio.post<void>(
          '/auth/logout',
          options: await _authorized(),
        );
      } catch (_) {}
    }
    // Une remise de médicaments en cours ne doit pas passer au collègue.
    await _storage.delete(key: 'dispensation_draft');
    await clearAuthenticatedSession(revokeRemoteToken: false);
  }

  /// Le seul endroit qui ferme la session, pour toute l'application.
  ///
  /// On garde le numéro de l'appareil : il désigne le téléphone, pas la personne.
  /// Tout le reste appartient à la personne : on l'efface.
  Future<void> clearAuthenticatedSession({
    bool revokeRemoteToken = false,
    bool clearLocalData = false,
  }) async {
    if (revokeRemoteToken) {
      final token = await _storage.read(key: _tokenKey);
      if (token != null) {
        try {
          await _client.dio.post<void>(
            '/auth/logout',
            options: await _authorized(),
          );
        } catch (_) {}
      }
    }

    final previousUser = await cachedUser();
    await SyncBootstrap.stop();
    if (clearLocalData && !kIsWeb && previousUser?['id'] != null) {
      await AppDatabase.shared.clearIdentityData('${previousUser!['id']}');
    }
    final values = await _storage.readAll();
    for (final key in values.keys.toList()) {
      if (!preservedStorageKeys.contains(key)) {
        await _storage.delete(key: key);
      }
    }
  }

  /// Une phrase simple pour chaque erreur.
  static String messageFor(Object error) {
    if (error is OfflineAuthenticationException) {
      return 'Connexion hors ligne indisponible pour ces identifiants. Connectez-vous une première fois au serveur sur cet appareil.';
    }
    if (error is ServerUnavailableException) {
      return switch (error.type) {
        DioExceptionType.connectionTimeout =>
          'Le serveur ne répond pas pour le moment. Vérifiez votre connexion Internet puis réessayez.',
        DioExceptionType.receiveTimeout || DioExceptionType.sendTimeout =>
          'La communication avec le serveur a expiré. Vérifiez la qualité du réseau puis réessayez.',
        DioExceptionType.badCertificate =>
          'Le certificat de sécurité du serveur n’est pas valide.',
        DioExceptionType.connectionError =>
          'Connexion au serveur impossible. Vérifiez votre connexion Internet puis réessayez.',
        _ =>
          'Impossible de contacter le serveur. Vérifiez votre connexion Internet puis réessayez.',
      };
    }
    if (error is DioException && error.response?.statusCode == 422) {
      final data = error.response?.data;
      if (data is Map) {
        final errors = data['errors'];
        if (errors is Map) {
          for (final value in errors.values) {
            if (value is List && value.isNotEmpty && value.first is String) {
              return value.first as String;
            }
            if (value is String && value.trim().isNotEmpty) {
              return value;
            }
          }
        }
        final message = data['message'];
        if (message is String && message.trim().isNotEmpty) {
          return message;
        }
      }
      return 'Adresse e-mail ou mot de passe incorrect.';
    }
    if (error is DioException && error.response?.statusCode == 429) {
      return 'Trop d’essais. Attendez une minute puis réessayez.';
    }
    return 'Connexion impossible. Vérifiez le serveur et réessayez.';
  }
}

/// L'erreur « impossible de se connecter sans Internet ».
class OfflineAuthenticationException implements Exception {
  const OfflineAuthenticationException();
}

/// L'erreur « le serveur ne répond pas ».
class ServerUnavailableException implements Exception {
  const ServerUnavailableException({
    required this.type,
    required this.host,
    this.cause,
  });

  factory ServerUnavailableException.fromDio(DioException error) {
    return ServerUnavailableException(
      type: error.type,
      host: error.requestOptions.uri.authority,
      cause: error.error,
    );
  }

  final DioExceptionType type;
  final String host;
  final Object? cause;
}

/// Le serveur demande le code de la double authentification.
class TwoFactorRequiredException implements Exception {
  const TwoFactorRequiredException();
}
