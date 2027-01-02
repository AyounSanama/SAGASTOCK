import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/features/dispensations/data/dispensation_draft.dart';

/// La remise gardée pendant la photo : on la relit après un redémarrage,
/// on l'efface, et un brouillon trop vieux est oublié.
void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  test('gardée, relue, puis effacée', () async {
    final draft = DispensationDraft();
    expect(await draft.read(), isNull);
    await draft.save(organizationId: 'o1', siteId: 's1', patientId: 'p1');
    final saved = await draft.read();
    expect(saved?['organization_id'], 'o1');
    expect(saved?['site_id'], 's1');
    expect(saved?['patient_id'], 'p1');
    expect(saved?['imported'], isFalse);
    await draft.clear();
    expect(await draft.read(), isNull);
  });

  test('un brouillon de plus d’un jour est oublié', () async {
    FlutterSecureStorage.setMockInitialValues({
      'dispensation_draft':
          '{"organization_id":"o1","saved_at":"2020-01-01T00:00:00"}',
    });
    expect(await DispensationDraft().read(), isNull);
  });
}
