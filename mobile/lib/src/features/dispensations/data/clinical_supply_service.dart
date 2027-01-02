import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:uuid/uuid.dart';
import '../../../core/data/session_organizations.dart';
import '../../../core/database/app_database.dart';
import '../../../core/network/api_client.dart';
import '../../../core/sync/offline_operation_service.dart';
import '../../../core/data/local_first_repository.dart';
import 'dispensation_return.dart';

/// Les patients, les ordonnances et les remises de médicaments.
class ClinicalSupplyService {
  ClinicalSupplyService({ApiClient? client, AppDatabase? database}) {
    _client = client ?? ApiClient();
    _operations = OfflineOperationService(client: _client, database: database);
    _repository = LocalFirstRepository(
      client: _client,
      storage: _storage,
      database: database,
    );
  }
  late final ApiClient _client;
  late final OfflineOperationService _operations;
  late final LocalFirstRepository _repository;
  final _storage = const FlutterSecureStorage();

  /// Les organisations de la personne.
  Future<List<Map<String, dynamic>>> organizations() => sessionOrganizations(
    _storage,
    () => _list('/organizations', 'offline_organizations'),
  );

  /// Les patients.
  /// Les patients créés sans Internet sont ajoutés en tête, marqués
  /// « offline_pending », tant qu'ils n'ont pas été envoyés.
  Future<List<Map<String, dynamic>>> patients(String id) async {
    final endpoint = '/organizations/$id/patients';
    final known = await _list(endpoint, 'offline_patients_$id');
    final waiting = await _operations.pendingPayloads(endpoint: endpoint);
    final knownCodes = {for (final p in known) '${p['code']}'};
    // Les fiches complétées sans Internet montrent déjà leur sexe et leur âge.
    final completed = {
      for (final row in await _operations.pendingPayloads(
        endpoint: '$endpoint/complete',
      ))
        '${row['patient_id']}': row,
    };
    Map<String, dynamic> withAnswer(Map<String, dynamic> p) {
      final answer = completed['${p['id']}'];
      if (answer == null) return p;
      return {
        ...p,
        'sex': answer['sex'],
        'date_of_birth': answer['date_of_birth'],
        'date_of_birth_estimated': answer['date_of_birth_estimated'] == true,
        'offline_pending': true,
      };
    }

    return [
      for (final p in waiting)
        if (!knownCodes.contains('${p['code']}'))
          withAnswer({...p, 'offline_pending': true, 'is_active': true}),
      for (final p in known) withAnswer(p),
    ];
  }

  /// Les ordonnances.
  Future<List<Map<String, dynamic>>> prescriptions(String id) =>
      _list('/organizations/$id/prescriptions', 'offline_prescriptions_$id');

  /// Les remises de médicaments.
  Future<List<Map<String, dynamic>>> dispensations(String id) async {
    await sync();
    final known = await _list(
      '/organizations/$id/dispensations',
      'offline_dispensations_$id',
    );
    // Un retour fait sans Internet se voit tout de suite sur la remise.
    return [
      for (final row in known)
        withWaitingReturns(
          row,
          await _operations.pendingPayloads(
            endpoint: _returnPath(id, '${row['id']}'),
          ),
        ),
    ];
  }

  /// La photo d'une ordonnance ou d'une remise, demandée au serveur.
  /// [kind] : « prescriptions » ou « dispensations ». Rien n'est gardé ici.
  Future<Uint8List> photo(String id, String kind, String paperId) async {
    final response = await _client.dio.get<List<int>>(
      '/organizations/$id/$kind/$paperId/photo',
      options: Options(
        responseType: ResponseType.bytes,
        headers: {
          'Authorization': 'Bearer ${await _storage.read(key: 'auth_token')}',
        },
      ),
    );
    return Uint8List.fromList(response.data!);
  }

  /// L'adresse où l'on rend les boîtes de cette remise.
  String _returnPath(String id, String dispensationId) =>
      '/organizations/$id/dispensations/$dispensationId/return';

  /// Les choix à proposer.
  Future<Map<String, List<Map<String, dynamic>>>> options(String id) async {
    final data = await _repository.document(
      collection: 'clinical.options',
      organizationId: id,
      endpoint: '/organizations/$id/dispensations/options',
    );
    return _optionMap(data);
  }

  /// Crée un patient.
  Future<bool> createPatient(String id, Map<String, dynamic> data) {
    data['id'] ??= const Uuid().v4();
    data['client_reference'] ??= data['id'];
    return _sendOrQueue('/organizations/$id/patients', data);
  }

  /// Complète une ancienne fiche : le sexe et l'âge.
  Future<bool> completePatient(
    String id,
    String patientId,
    Map<String, dynamic> data,
  ) => _sendOrQueue('/organizations/$id/patients/complete', {
    'patient_id': patientId,
    ...data,
  });

  /// Crée une ordonnance.
  Future<bool> createPrescription(String id, Map<String, dynamic> data) {
    data['client_reference'] ??= const Uuid().v4();
    return _sendOrQueue('/organizations/$id/prescriptions', data);
  }

  /// Dit oui à une ordonnance.
  Future<bool> validatePrescription(
    String id,
    String prescriptionId,
    Map<String, dynamic> clinicalValidation,
  ) => _sendOrQueue(
    '/organizations/$id/prescriptions/$prescriptionId/validate',
    clinicalValidation,
  );

  /// Reprend des médicaments remis.
  Future<bool> returnDispensation(
    String id,
    String dispensationId,
    Map<String, dynamic> data,
  ) => _sendOrQueue(_returnPath(id, dispensationId), data);

  /// Remet des médicaments.
  Future<bool> dispense(String id, Map<String, dynamic> data) async {
    data['offline_uuid'] ??= const Uuid().v4();
    return _sendOrQueue('/organizations/$id/dispensations', data);
  }

  /// Envoie, ou met en attente sans Internet.
  Future<bool> _sendOrQueue(String path, Map<String, dynamic> data) async {
    return _operations.execute(
      method: 'POST',
      endpoint: path,
      payload: Map<String, dynamic>.from(data),
      entityType: 'clinical',
      organizationId: RegExp(
        r'/organizations/([^/]+)',
      ).firstMatch(path)?.group(1),
    );
  }

  /// Suit ce qui attend l'envoi, pour recharger la page quand c'est parti.
  Stream<int> waiting() => _repository.pendingCount();

  /// Combien d'actions attendent d'être envoyées.
  Future<int> pendingCount() =>
      _operations.pendingCount(entityType: 'clinical');

  /// Envoie ce qui attend.
  Future<void> sync() => _operations.synchronize();

  /// Lit une liste.
  Future<List<Map<String, dynamic>>> _list(String path, String key) async {
    return _repository.list(
      collection: key,
      organizationId: RegExp(
        r'/organizations/([^/]+)',
      ).firstMatch(path)?.group(1),
      endpoint: path,
    );
  }

  /// Range les choix.
  Map<String, List<Map<String, dynamic>>> _optionMap(Map<String, dynamic> d) =>
      {
        for (final key in ['sites', 'patients', 'prescriptions', 'products'])
          key: (d[key] as List? ?? []).cast<Map<String, dynamic>>(),
      };
}
