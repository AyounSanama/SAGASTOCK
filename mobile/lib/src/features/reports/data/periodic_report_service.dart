// Va chercher les rapports par période sur le serveur, et en garde une
// copie sur le téléphone pour pouvoir les montrer et les télécharger
// sans Internet.
import 'package:dio/dio.dart';

import '../../../core/access/application_access.dart';
import '../../../core/access/session_scope.dart';
import '../../../core/data/local_first_repository.dart';
import '../../auth/data/auth_service.dart';
import '../export/report_text.dart';
import 'report_catalog.dart';

/// Ce qu'on a obtenu en demandant un rapport.
class ReportLoad {
  const ReportLoad({required this.report, required this.offline});

  /// Le rapport, ou `null` s'il n'a jamais été gardé sur le téléphone.
  final Map<String, dynamic>? report;

  /// Vrai si Internet manquait : le rapport vient de la copie gardée.
  final bool offline;
}

/// Demande les rapports (jour, semaine, mois, année) et garde leur copie.
class PeriodicReportService {
  PeriodicReportService({LocalFirstRepository? repository})
    : _repository = repository;

  LocalFirstRepository? _repository;

  /// La réserve locale (créée seulement quand on en a besoin).
  LocalFirstRepository get repository => _repository ??= LocalFirstRepository();

  /// Le nom de la copie gardée sur le téléphone.
  static const collection = 'periodic-report';

  /// La personne connectée (ses droits et son organisation).
  Future<Map<String, dynamic>?> currentUser() => AuthService().cachedUser();

  /// Charge un rapport. Sans Internet, rend la copie gardée (ou rien).
  Future<ReportLoad> load({
    required String organizationId,
    required String type,
    required ReportPeriod period,
    String? siteId,
  }) => fetch(repository, organizationId, type, period, siteId: siteId);

  /// Demande un rapport au serveur avec cette réserve locale.
  static Future<ReportLoad> fetch(
    LocalFirstRepository repository,
    String organizationId,
    String type,
    ReportPeriod period, {
    String? siteId,
  }) async {
    var offline = false;
    final body = await repository.document(
      collection: collection,
      organizationId: organizationId,
      endpoint: '/organizations/$organizationId/reports',
      // On demande toujours le premier jour : la copie gardée est la même
      // quel que soit le jour choisi dans la période.
      query: {
        'type': type,
        'period': period.kind.name,
        'date': period.startKey,
        // Une seule FOSA, ou toutes si rien n'est choisi.
        'site_id': ?siteId,
      },
      onOffline: () => offline = true,
    );
    final data = body['data'];
    return ReportLoad(
      report: data is Map && data.isNotEmpty
          ? data.cast<String, dynamic>()
          : null,
      offline: offline,
    );
  }

  /// La dernière fois qu'on a préparé les rapports, par personne.
  static final Map<String, DateTime> _lastPrefetch = {};

  /// On ne recommence pas plus d'une fois tous les quarts d'heure
  /// (la synchronisation, elle, tourne toutes les deux minutes).
  static const prefetchPause = Duration(minutes: 15);

  /// La dernière fois qu'on a préparé chaque FOSA, par personne.
  static final Map<String, DateTime> _lastSitePrefetch = {};

  /// FOSA par FOSA, il y a plus de demandes : toutes les trois heures
  /// suffisent, pour ménager les données du téléphone.
  static const sitePrefetchPause = Duration(hours: 3);

  /// Après une synchronisation réussie : garde sur le téléphone les sept
  /// rapports du jour, de la semaine, du mois et de l'année en cours
  /// (28 petites demandes, en silence). Seulement si la personne peut voir les rapports.
  /// Avec plusieurs FOSA, on garde aussi le mois en cours de chacune.
  static Future<void> prefetchCurrent(
    Map<String, dynamic>? user,
    LocalFirstRepository repository, {
    DateTime? now,
    bool force = false,
  }) async {
    if (!ApplicationAccess.allows(user, 'reports.view')) return;
    final organizationId = SessionScope.organizationId(user);
    if (organizationId.isEmpty) return;
    final today = now ?? DateTime.now();
    final key = '${user?['id']}|$organizationId';
    final last = _lastPrefetch[key];
    if (!force && last != null && today.difference(last) < prefetchPause) {
      return;
    }
    _lastPrefetch[key] = today;
    var sites = const <({String id, String name})>[];
    for (final kind in ReportPeriodKind.values) {
      final period = ReportPeriod.containing(kind, today);
      for (final type in reportTypes) {
        try {
          final result = await fetch(
            repository,
            organizationId,
            type.code,
            period,
          );
          // Internet vient de partir : inutile d'essayer les suivants.
          if (result.offline) {
            _lastPrefetch.remove(key);
            return;
          }
          if (result.report != null) sites = reportSites(result.report!);
        } catch (_) {
          // Un rapport refusé n'empêche pas de garder les autres.
        }
      }
    }
    // Une seule FOSA : « toutes » et « une seule », c'est le même rapport.
    if (sites.length < 2) return;
    final lastSites = _lastSitePrefetch[key];
    if (!force &&
        lastSites != null &&
        today.difference(lastSites) < sitePrefetchPause) {
      return;
    }
    if (await _prefetchSites(repository, organizationId, sites, today)) {
      _lastSitePrefetch[key] = today;
    } else {
      _lastPrefetch.remove(key);
    }
  }

  /// Garde les sept rapports du mois de chaque FOSA. Rend « faux » si on a
  /// dû s'arrêter en route : on recommencera à la prochaine synchronisation.
  static Future<bool> _prefetchSites(
    LocalFirstRepository repository,
    String organizationId,
    List<({String id, String name})> sites,
    DateTime today,
  ) async {
    final month = ReportPeriod.containing(ReportPeriodKind.month, today);
    for (final site in sites) {
      for (final type in reportTypes) {
        try {
          final result = await fetch(
            repository,
            organizationId,
            type.code,
            month,
            siteId: site.id,
          );
          if (result.offline) return false;
        } on DioException catch (error) {
          // La personne s'est déconnectée : on arrête tout.
          final status = error.response?.statusCode;
          if (status == 401) return false;
          // Cette FOSA n'est plus à elle : on passe à la suivante.
          if (status == 403 || status == 404) break;
        } catch (_) {
          // Un rapport raté n'empêche pas de garder les autres.
        }
      }
    }
    return true;
  }
}
