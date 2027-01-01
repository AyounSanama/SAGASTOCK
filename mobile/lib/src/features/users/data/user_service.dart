import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/config/app_config.dart';
import '../../../core/data/local_first_repository.dart';
import '../../../core/database/app_database.dart';
import '../../../core/network/api_client.dart';
import '../../../core/security/offline_password.dart';

/// Les comptes des personnes.
class UserService {
  UserService({
    ApiClient? client,
    FlutterSecureStorage? storage,
    AppDatabase? database,
  }) : _client = client ?? ApiClient(),
       _storage = storage ?? const FlutterSecureStorage(),
       _repository = LocalFirstRepository(
         client: client ?? ApiClient(),
         storage: storage ?? const FlutterSecureStorage(),
         database: database,
       );

  final ApiClient _client;
  final FlutterSecureStorage _storage;
  final LocalFirstRepository _repository;

  /// Les comptes.
  Future<List<Map<String, dynamic>>> users({
    String search = '',
    bool archived = false,
  }) => _repository.list(
    collection: archived ? 'users.archived' : 'users',
    endpoint: archived ? '/users/archived' : '/users',
    query: {if (search.isNotEmpty) 'search': search},
  );

  /// Les Admin Projet créés sans internet, pas encore envoyés :
  /// le numéro du projet, puis le nom de la personne.
  Future<Map<String, String>> waitingProjectAdmins() async => {
    for (final user in await _repository.localList(collection: 'users'))
      if (user['_sync_status'] == 'pending' && user['scope_type'] == 'project')
        '${user['scope_id']}': '${user['name']}',
  };

  /// Nombre de changements qui attendent l'envoi.
  Stream<int> pendingCount() => _repository.pendingCount();

  /// Les rôles que la personne peut donner.
  /// Gardés sur le téléphone : on peut créer un compte sans internet.
  Future<List<Map<String, dynamic>>> assignableRoles() async {
    final response = await _repository.document(
      collection: 'users.assignable_roles',
      endpoint: '/assignable-roles',
    );
    return (response['roles'] as List<dynamic>? ?? const [])
        .whereType<Map>()
        .map((item) => Map<String, dynamic>.from(item))
        .toList(growable: false);
  }

  /// Crée.
  Future<Map<String, dynamic>> create(Map<String, dynamic> data) async {
    final response = await _client.dio.post<Map<String, dynamic>>(
      '/users',
      data: data,
      // L'envoi de l'e-mail prend du temps : on attend plus que d'habitude.
      options: (await _authorized()).copyWith(
        receiveTimeout: AppConfig.mailTimeout,
      ),
    );
    return response.data ?? const {};
  }

  /// Crée un compte sans internet (règle H-2).
  ///
  /// Le mot de passe est fabriqué ici et rendu à l'écran, qui le montre une
  /// seule fois. Seule son empreinte part dans la file d'attente. Le compte
  /// apparaît tout de suite dans la liste, marqué « en attente ».
  Future<HandedAccount> createWithHandedPassword(
    Map<String, dynamic> data, {
    Map<String, dynamic>? preview,
  }) async {
    final password = OfflinePassword.generate();
    final fingerprint = await OfflinePassword.fingerprint(password);
    final clean = Map<String, dynamic>.from(data)
      ..remove('password')
      ..remove('password_confirmation');
    final synced = await _repository.mutate(
      collection: 'users',
      endpoint: '/users',
      method: 'POST',
      payload: {...clean, 'password_hash': fingerprint},
      // La fiche de la liste ne garde ni le mot de passe ni son empreinte.
      optimisticPayload: {...clean, ...?preview},
    );
    return HandedAccount(password: password, synced: synced);
  }

  /// Modifie. Sans internet, le changement attend la synchronisation (H-1)
  /// et la fiche du téléphone est mise à jour tout de suite.
  Future<bool> update(
    String userId,
    Map<String, dynamic> data, {
    Map<String, dynamic> current = const {},
  }) => _repository.mutate(
    collection: 'users',
    endpoint: '/users/$userId',
    method: 'PUT',
    payload: data,
    remoteId: userId,
    optimisticPayload: {...current, ...data},
  );

  /// Range aux archives. Sans internet, cela attend la synchronisation.
  Future<bool> archive(String userId) => _repository.mutateEntityState(
    collection: 'users',
    organizationId: null,
    remoteId: userId,
    endpoint: '/users/$userId',
    method: 'DELETE',
    deleted: true,
  );

  /// Ressort des archives. Sans internet, cela attend la synchronisation.
  Future<bool> restore(String userId) => _repository.mutateEntityState(
    collection: 'users.archived',
    organizationId: null,
    remoteId: userId,
    endpoint: '/users/archived/$userId/restore',
    // Le compte quitte la liste des archives du téléphone.
    deleted: true,
  );

  /// Réinitialise sans internet (règle H-2) : nouveau mot de passe fabriqué
  /// ici, montré une seule fois ; seule son empreinte attend l'envoi.
  Future<HandedAccount> resetPasswordWithHandedPassword(String userId) async {
    final password = OfflinePassword.generate();
    final fingerprint = await OfflinePassword.fingerprint(password);
    final synced = await _repository.mutate(
      collection: 'users.password_resets',
      endpoint: '/users/$userId/reset-password',
      method: 'POST',
      payload: {'password_hash': fingerprint},
      // Rien de secret n'est gardé dans la fiche du téléphone.
      optimisticPayload: {'user_id': userId},
    );
    return HandedAccount(password: password, synced: synced);
  }

  /// Réinitialise le mot de passe : la personne reçoit un e-mail pour
  /// choisir le sien (décision du porteur, 22/12/2026). Rend la phrase du
  /// serveur à montrer au responsable.
  Future<String?> resetPassword(String userId) async {
    final response = await _client.dio.post<Map<String, dynamic>>(
      '/users/$userId/reset-password',
      options: await _authorized(),
    );
    final message = response.data?['message'];
    return message is String && message.isNotEmpty ? message : null;
  }

  /// Joint la clé de la personne à la demande.
  Future<Options> _authorized() async => Options(
    headers: {
      'Authorization': 'Bearer ${await _storage.read(key: 'auth_token')}',
    },
  );
}

/// Un compte créé sans internet : le mot de passe à remettre en main propre,
/// et si le compte est déjà arrivé sur le serveur.
class HandedAccount {
  const HandedAccount({required this.password, required this.synced});

  final String password;
  final bool synced;
}
