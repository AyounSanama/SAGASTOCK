import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/data/local_first_repository.dart';
import '../../../core/database/app_database.dart';
import '../../../core/network/api_client.dart';
import '../../../core/sync/offline_operation_service.dart';

/// Demande au serveur où en est la configuration. Sans Internet, on lit la
/// dernière copie gardée sur le téléphone et un nouveau parcours attend dans
/// la file d'attente.
class ConfigurationService {
  ConfigurationService({
    ApiClient? client,
    FlutterSecureStorage? storage,
    AppDatabase? database,
  }) {
    final api = client ?? ApiClient();
    final vault = storage ?? const FlutterSecureStorage();
    _repository = LocalFirstRepository(
      client: api,
      storage: vault,
      database: database,
    );
    _operations = OfflineOperationService(
      client: api,
      storage: vault,
      database: database,
    );
  }

  late final LocalFirstRepository _repository;
  late final OfflineOperationService _operations;

  /// Charge les informations (copie du téléphone sans réseau).
  Future<Map<String, dynamic>> load() => _repository.document(
    collection: 'configuration.workflows',
    endpoint: '/configuration/workflows',
  );

  /// Commence un parcours. Rend faux s'il attend le réseau.
  Future<bool> start(String flowType) => _operations.execute(
    method: 'POST',
    endpoint: '/configuration/workflows',
    payload: {'flow_type': flowType},
    entityType: 'configuration',
  );
}
