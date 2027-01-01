// Les règles d'un retour de médicaments : ce qu'on peut encore rendre, et ce
// qui attend le réseau.

/// Lit un nombre, ou zéro.
double _number(Object? value) => double.tryParse('$value') ?? 0;

/// Ce que le patient peut encore rendre sur cette ligne.
double returnable(Map<String, dynamic> item) {
  final left = _number(item['quantity']) - _number(item['quantity_returned']);
  return left > 0 ? left : 0;
}

/// Les lignes d'une remise.
List<Map<String, dynamic>> dispensedItems(Map<String, dynamic> dispensation) =>
    (dispensation['items'] as List? ?? const []).cast<Map<String, dynamic>>();

/// Les lignes où il reste quelque chose à rendre.
List<Map<String, dynamic>> returnableItems(Map<String, dynamic> dispensation) =>
    [
      for (final item in dispensedItems(dispensation))
        if (returnable(item) > 0) item,
    ];

/// La remise, avec les retours faits sans Internet déjà comptés.
Map<String, dynamic> withWaitingReturns(
  Map<String, dynamic> dispensation,
  List<Map<String, dynamic>> waiting,
) {
  if (waiting.isEmpty) return dispensation;
  final given = <String, double>{};
  for (final row in waiting.expand((data) => data['items'] as List? ?? [])) {
    final id = '${row['dispensation_item_id']}';
    given[id] = (given[id] ?? 0) + _number(row['quantity']);
  }
  final items = [
    for (final item in dispensedItems(dispensation))
      {
        ...item,
        'quantity_returned':
            _number(item['quantity_returned']) + (given['${item['id']}'] ?? 0),
      },
  ];
  return {
    ...dispensation,
    'items': items,
    'status': items.every((item) => returnable(item) == 0)
        ? 'returned'
        : 'partially_returned',
    'offline_pending': true,
  };
}
