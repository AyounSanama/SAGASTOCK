// Va chercher les analyses du stock sur le serveur, et en garde une copie sur
// le téléphone. Le serveur fait tous les calculs : le téléphone montre
// exactement les mêmes chiffres que le site.
import '../../../core/access/application_access.dart';
import '../../../core/access/session_scope.dart';
import '../../../core/data/local_first_repository.dart';
import '../../auth/data/auth_service.dart';

/// Les états d'un produit, du plus grave au plus calme (comme sur le site).
const analysisStatuses = <String, String>{
  'stockout': 'Rupture',
  'low': 'Pré-rupture',
  'empty': 'Stock vide',
  'overstock': 'Surstock',
  'dormant': 'Dormant',
  'waiting': 'Moyenne pas encore connue',
  'unused': 'Aucune remise',
  'ok': 'En stock',
};

/// Les analyses reçues pour une période, et de quoi les filtrer.
class StockAnalysis {
  StockAnalysis(this.data, {this.offline = false});

  final Map<String, dynamic> data;

  /// Vrai si Internet manquait : c'est la copie gardée.
  final bool offline;

  /// Prend une liste dans la réponse. Vide si elle manque.
  List<Map<String, dynamic>> _list(String key) => (data[key] as List? ?? [])
      .whereType<Map>()
      .map((item) => item.cast<String, dynamic>())
      .toList(growable: false);

  late final projects = _list('projects');
  late final sites = _list('sites');
  late final products = _list('products');
  late final lots = _list('lots');

  /// Les origines (ONG/Bailleur) des boîtes.
  late final origins = _list('origins');

  /// Les produits, avec toutes les boîtes ou seulement celles d'une origine.
  List<Map<String, dynamic>> productsOf(String? originId) {
    final rows = (data['products_by_origin'] as Map?)?[originId];
    // Une seule origine : le serveur n'envoie pas deux fois les mêmes chiffres.
    if (rows is! List) return products;
    return rows
        .whereType<Map>()
        .map((item) => item.cast<String, dynamic>())
        .toList(growable: false);
  }

  /// Les mois finis qui ont servi à la moyenne (« 2026-11 »).
  List<String> get months =>
      (data['months'] as List? ?? []).map((month) => '$month').toList();

  /// Le moment du calcul sur le serveur, à l'heure du téléphone.
  DateTime? get generatedAt =>
      DateTime.tryParse('${data['generated_at'] ?? ''}')?.toLocal();

  /// Les FOSA d'un projet, ou une seule, ou toutes.
  List<Map<String, dynamic>> sitesOf({String? projectId, String? siteId}) => [
    for (final site in sites)
      if ((projectId == null ||
              (site['project_ids'] as List? ?? []).contains(projectId)) &&
          (siteId == null || site['site_id'] == siteId))
        site,
  ];

  /// Additionne un chiffre sur plusieurs FOSA (« stockouts », « low »…).
  static int total(Iterable<Map<String, dynamic>> sites, String key) =>
      sites.fold(0, (sum, site) => sum + ((site[key] as num?)?.toInt() ?? 0));

  /// Une ligne de livraison par FOSA : les retards en haut, puis les fiches
  /// à compléter.
  static List<Map<String, dynamic>> deliveries(
    Iterable<Map<String, dynamic>> sites,
  ) {
    final seen = <Object?>{};
    final rows = [
      for (final site in sites)
        if (site['plan'] is Map &&
            seen.add(site['facility_id'] ?? site['site_id']))
          {
            'site': site['site'],
            ...(site['plan'] as Map).cast<String, dynamic>(),
          },
    ];
    int days(Map<String, dynamic> row, String key) =>
        (row[key] as num?)?.toInt() ?? 0;
    int missing(Map<String, dynamic> row) =>
        (row['missing'] as List? ?? []).length;
    return rows..sort((a, b) {
      for (final order in [
        days(b, 'late_days') - days(a, 'late_days'),
        days(b, 'order_overdue_days') - days(a, 'order_overdue_days'),
        missing(b) - missing(a),
      ]) {
        if (order != 0) return order;
      }
      return '${a['site']}'.toLowerCase().compareTo(
        '${b['site']}'.toLowerCase(),
      );
    });
  }
}

/// Demande les analyses et garde leur copie.
class StockAnalysisService {
  StockAnalysisService({LocalFirstRepository? repository})
    : _repository = repository;

  LocalFirstRepository? _repository;

  /// La réserve locale (créée seulement quand on en a besoin).
  LocalFirstRepository get repository => _repository ??= LocalFirstRepository();

  /// Le nom de la copie gardée sur le téléphone.
  static const collection = 'stock-analysis';

  /// Les périodes de la moyenne, en mois finis (comme sur le site).
  static const periods = [1, 3, 6, 12];

  /// La période habituelle, et celle des accueils.
  static const usual = 3;

  /// La personne connectée peut-elle voir les analyses ?
  Future<bool> allowed() async => ApplicationAccess.allows(
    await AuthService().cachedUser(),
    'reports.view',
  );

  /// Charge les analyses d'une période. Sans Internet, rend la copie gardée,
  /// ou rien si elle n'est jamais arrivée sur ce téléphone.
  Future<StockAnalysis?> load({int months = usual}) async {
    final user = await AuthService().cachedUser();
    return fetch(repository, SessionScope.organizationId(user), months);
  }

  /// Demande une période au serveur avec cette réserve locale.
  static Future<StockAnalysis?> fetch(
    LocalFirstRepository repository,
    String organizationId,
    int months,
  ) async {
    var offline = false;
    final body = await repository.document(
      collection: collection,
      organizationId: organizationId.isEmpty ? null : organizationId,
      endpoint: '/stock-analysis',
      query: {'months': months},
      onOffline: () => offline = true,
    );
    final data = body['data'];
    return data is Map && data.isNotEmpty
        ? StockAnalysis(data.cast<String, dynamic>(), offline: offline)
        : null;
  }

  /// La dernière préparation de chaque période, par personne.
  static final Map<String, DateTime> _prepared = {};

  /// Après une synchronisation : garde les quatre périodes, sans rien montrer.
  /// La période habituelle tous les quarts d'heure, les autres toutes les
  /// trois heures, pour ménager les données du téléphone.
  static Future<void> prefetch(
    Map<String, dynamic>? user,
    LocalFirstRepository repository, {
    DateTime? now,
  }) async {
    final role = '${user?['role'] ?? ''}'.toLowerCase();
    if (role == 'sago_admin' ||
        !ApplicationAccess.allows(user, 'reports.view')) {
      return;
    }
    final today = now ?? DateTime.now();
    for (final months in [usual, ...periods.where((item) => item != usual)]) {
      final key = '${user?['id']}|$months';
      final pause = Duration(minutes: months == usual ? 15 : 180);
      final last = _prepared[key];
      if (last != null && today.difference(last) < pause) continue;
      try {
        final result = await fetch(
          repository,
          SessionScope.organizationId(user),
          months,
        );
        // Internet vient de partir : on recommencera la prochaine fois.
        if (result == null || result.offline) return;
        _prepared[key] = today;
      } catch (_) {
        // Le serveur a refusé : l'écran le dira quand on l'ouvrira.
        return;
      }
    }
  }
}
