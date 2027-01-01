import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../features/catalog/data/catalog_service.dart';
import '../../features/coordination/data/coordination_service.dart';
import '../../features/auth/data/rights_service.dart';
import '../../features/dispensations/data/clinical_supply_service.dart';
import '../../features/inventories/data/inventory_service.dart';
import '../../features/orders/data/order_service.dart';
import '../../features/organizations/data/organization_service.dart';
import '../../features/receipts/data/receipt_service.dart';
import '../../features/stocks/data/stock_service.dart';
import '../../features/structures/data/structure_service.dart';
import '../../features/users/data/user_service.dart';
import '../access/application_access.dart';
import '../access/session_scope.dart';
import '../database/app_database.dart';
import '../network/api_client.dart';

/// Prépare à l'avance les listes des formulaires (sites, médicaments, lots…).
///
/// Avant, une liste n'était gardée que si on avait déjà ouvert le formulaire
/// avec Internet. Sinon, il était vide sans réseau (24/12/2026).
abstract final class OfflineFormData {
  /// La dernière fois qu'on a tout préparé, par personne.
  static final Map<String, DateTime> _last = {};

  /// La synchronisation tourne toutes les deux minutes : on ne reprend les
  /// listes que tous les quarts d'heure, pour ménager le forfait.
  static const pause = Duration(minutes: 15);

  /// Le stock a bougé : la prochaine préparation n'attend pas le quart d'heure.
  static void renew() => _last.clear();

  /// Garde les listes dont cette personne a besoin. Rien ne s'affiche.
  static Future<void> prefetch(
    Map<String, dynamic> user, {
    ApiClient? client,
    FlutterSecureStorage? storage,
    AppDatabase? database,
    DateTime? now,
  }) async {
    final organizationId = SessionScope.organizationId(user);
    // Sago n'a pas d'organisation, mais il a des droits à régler.
    if (organizationId.isEmpty && !RightsService.concerns(user)) return;
    final key = '${user['id']}|$organizationId';
    final moment = now ?? DateTime.now();
    final last = _last[key];
    if (last != null && moment.difference(last) < pause) return;
    _last[key] = moment;

    // On s'arrête si Internet part, ou si la personne n'est plus connectée.
    var stopped = false;
    final api = client ?? ApiClient();
    final watcher = InterceptorsWrapper(
      onError: (error, handler) {
        final status = error.response?.statusCode;
        if (status == null || status == 401) stopped = true;
        handler.next(error);
      },
    );
    api.dio.interceptors.add(watcher);
    try {
      for (final load in [
        if (organizationId.isNotEmpty)
          ..._loads(user, organizationId, api, storage, database),
        // Les boutons de droits, pour les chefs seulement.
        if (RightsService.concerns(user))
          () => RightsService(
            client: api,
            storage: storage,
            database: database,
          ).panel(),
      ]) {
        try {
          await load();
        } catch (_) {
          // Une liste refusée n'empêche pas de garder les autres.
        }
        if (stopped) {
          // Rien n'est fini : on recommencera à la prochaine synchronisation.
          _last.remove(key);
          return;
        }
      }
    } finally {
      api.dio.interceptors.remove(watcher);
    }
  }

  /// Les listes à garder, selon le rôle et les droits. On passe par les mêmes
  /// services que les écrans : ils retrouvent donc exactement ces copies.
  static List<Future<Object?> Function()> _loads(
    Map<String, dynamic> user,
    String organizationId,
    ApiClient client,
    FlutterSecureStorage? storage,
    AppDatabase? database,
  ) {
    bool can(String permission) => ApplicationAccess.allows(user, permission);
    switch ('${user['role'] ?? ''}'.toLowerCase()) {
      case 'site_admin' || 'site_user':
        final stock = StockService(client: client, database: database);
        final clinical = ClinicalSupplyService(
          client: client,
          database: database,
        );
        return [
          if (can('stocks.manage')) () => stock.movementOptions(organizationId),
          if (can('stocks.view')) () => stock.keepBalances(organizationId),
          if (can('batches.manage')) ...[
            () => stock.batchOptions(organizationId),
            () => stock.batchOrigins(organizationId),
          ],
          if (can('dispensations.manage'))
            () => clinical.options(organizationId),
          if (can('patients.view')) () => clinical.patients(organizationId),
          if (can('receipts.manage'))
            () => ReceiptService(
              client: client,
              storage: storage,
              database: database,
            ).options(organizationId),
          if (can('inventories.manage'))
            () => InventoryService(
              client: client,
              database: database,
            ).sites(organizationId),
          if (can('orders.manage'))
            () => OrderService(
              client: client,
              database: database,
            ).options(organizationId),
        ];
      case 'project_admin':
        final structures = StructureService(
          client: client,
          storage: storage,
          database: database,
        );
        return [
          if (can('health_facilities.view'))
            () => structures.list(organizationId),
          if (can('health_facilities.manage'))
            () => structures.facilityOptions(
              organizationId,
              projectId: SessionScope.projectId(user),
            ),
          if (can('users.create_site_admin'))
            () => UserService(
              client: client,
              storage: storage,
              database: database,
            ).assignableRoles(),
        ];
      case 'coordination_admin':
        return [
          if (can('standard_lists.view'))
            () => CatalogService(
              client: client,
              storage: storage,
              database: database,
            ).keepProjectLists(organizationId),
          if (can('missions.view'))
            () => CoordinationService(
              client: client,
              storage: storage,
              database: database,
            ).overview(),
          if (can('projects.manage'))
            () => OrganizationService(
              client: client,
              storage: storage,
              database: database,
            ).projectSetup(organizationId),
          if (can('users.manage'))
            () => UserService(
              client: client,
              storage: storage,
              database: database,
            ).assignableRoles(),
        ];
    }
    return const [];
  }
}
