import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Une remise de médicaments commencée, gardée sur le téléphone pendant que
/// l'appareil photo ou la galerie est ouvert.
///
/// Pourquoi : sur un téléphone qui manque de mémoire, Android ferme PharmaCare
/// pendant la photo. Au retour, l'application redémarre et tout était perdu
/// (patient, site, photo) — vu sur le vrai téléphone le 22/12/2026.
/// Avec ce brouillon, l'application rouvre la remise là où elle en était.
class DispensationDraft {
  DispensationDraft({FlutterSecureStorage? storage})
    : _storage = storage ?? const FlutterSecureStorage();

  final FlutterSecureStorage _storage;

  /// Le nom de la case de rangement sur le téléphone.
  static const _key = 'dispensation_draft';

  /// Garde la remise en cours (organisation, site et patient choisis), et si
  /// la photo vient de la galerie.
  Future<void> save({
    required String organizationId,
    String? siteId,
    String? patientId,
    bool imported = false,
  }) => _storage.write(
    key: _key,
    value: jsonEncode({
      'organization_id': organizationId,
      'site_id': siteId,
      'patient_id': patientId,
      'imported': imported,
      'saved_at': DateTime.now().toIso8601String(),
    }),
  );

  /// Relit la remise en cours, ou rien. Un brouillon de plus d'un jour est
  /// oublié : il ne correspond plus au patient qui est devant la pharmacie.
  Future<Map<String, dynamic>?> read() async {
    final raw = await _storage.read(key: _key);
    if (raw == null) return null;
    try {
      final draft = (jsonDecode(raw) as Map).cast<String, dynamic>();
      final savedAt = DateTime.tryParse('${draft['saved_at']}');
      if (savedAt == null ||
          DateTime.now().difference(savedAt) > const Duration(days: 1)) {
        await clear();
        return null;
      }
      return draft;
    } catch (_) {
      await clear();
      return null;
    }
  }

  /// Efface la remise en cours (photo prise, abandon ou remise finie).
  Future<void> clear() => _storage.delete(key: _key);
}
