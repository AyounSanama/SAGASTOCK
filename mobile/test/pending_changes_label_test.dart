import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/database/app_database.dart';
import 'package:sagastock_mobile/src/features/synchronization/presentation/pending_changes_page.dart';

/// Une action en attente d'envoi, pour le test.
OfflineOperation _operation(String endpoint) => OfflineOperation(
  operationId: 'op',
  idempotencyKey: 'key',
  ownerUserId: 'u1',
  entityType: 'clinical',
  method: 'POST',
  endpoint: endpoint,
  payloadJson: '{"code":"PAT-1"}',
  status: 'pending',
  attemptCount: 0,
  maxAttempts: 5,
  createdAt: DateTime(2026, 12, 22),
  updatedAt: DateTime(2026, 12, 22),
);

/// Le volet clinique dit en français ce qui attend (avant : « clinical »).
void main() {
  test('patient, ordonnance et remise ont chacun leur nom', () {
    expect(
      operationTitle(_operation('/organizations/o1/patients')),
      'Création — Patient',
    );
    expect(
      operationTitle(_operation('/organizations/o1/prescriptions')),
      'Création — Ordonnance',
    );
    expect(
      operationTitle(_operation('/organizations/o1/dispensations')),
      'Création — Dispensation',
    );
  });
}
