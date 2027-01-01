// La Liste standard d'une FOSA : celle du projet, moins les articles que la
// Coordination a retirés pour elle.
import '../../auth/data/rights_service.dart';

/// Les fiches d'une liste reçue du serveur.
List<Map<String, dynamic>> _maps(Object? value) => RightsService.maps(value);

/// Les produits de la liste publiée du projet, par ordre alphabétique.
List<Map<String, dynamic>> publishedProducts(Map<String, dynamic> data) {
  final published = _maps(
    (data['list'] as Map?)?['versions'],
  ).where((version) => '${version['status']}' == 'published').firstOrNull;
  return _maps(published?['products'])
    ..sort((a, b) => '${a['name']}'.compareTo('${b['name']}'));
}

/// Les FOSA du projet que cette personne voit.
List<Map<String, dynamic>> listFacilities(Map<String, dynamic> data) =>
    _maps(data['facilities']);

/// Les articles retirés pour cette FOSA.
List<Map<String, dynamic>> removedItems(Map<String, dynamic> facility) =>
    _maps(facility['removed']);

/// Ce qui reste en stock de cet article dans la FOSA.
num stockLeft(Map<String, dynamic> facility, Object? productId) {
  final stock = facility['stock'];
  final left = stock is Map ? stock['$productId'] : null;
  return left is num ? left : 0;
}

/// La fiche du projet, comme si [change] était déjà enregistré pour cette FOSA.
Map<String, dynamic> withFacilityChange(
  Map<String, dynamic> data,
  String facilityId,
  Map<String, dynamic> change, {
  bool pending = false,
}) {
  final products = {
    for (final product in publishedProducts(data)) '${product['id']}': product,
  };
  final restore = {...?change['restore'] as List?};
  return {
    ...data,
    'facilities': [
      for (final facility in listFacilities(data))
        if ('${facility['id']}' != facilityId)
          facility
        else
          {
            ...facility,
            if (pending) 'pending': true,
            'removed': [
              for (final item in removedItems(facility))
                if (!restore.contains(item['product_id'])) item,
              for (final id in [...?change['remove'] as List?])
                // Déjà retiré : on ne l'écrit pas deux fois.
                if (!removedItems(facility).any((i) => i['product_id'] == id))
                  {
                    'product_id': id,
                    'name': [
                      products['$id']?['name'],
                      products['$id']?['strength'],
                    ].whereType<String>().join(' '),
                    'code': products['$id']?['code'],
                    'reason': change['reason'],
                  },
            ],
          },
    ],
  };
}
