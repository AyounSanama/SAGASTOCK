// La liste des rapports et le calcul des périodes (jour, semaine, mois, année).
// Les mêmes règles que sur le serveur (PeriodicReportService.php).

/// Un des sept rapports.
class ReportType {
  const ReportType(this.code, this.title, this.description);

  /// Le code envoyé au serveur (« dispensations »).
  final String code;

  /// Le titre, le même que sur le site.
  final String title;

  /// Une phrase pour dire ce qu'il y a dedans.
  final String description;
}

/// Les sept rapports, dans l'ordre du site.
const reportTypes = [
  ReportType(
    'activity',
    'Rapport d’activité',
    'La synthèse de tous les modules, puis la consommation par produit.',
  ),
  ReportType(
    'stock',
    'Stock et consommation',
    'Stock initial, entrées, sorties, ajustements et stock final.',
  ),
  ReportType(
    'dispensations',
    'Dispensations',
    'La consommation par produit, puis le détail.',
  ),
  ReportType(
    'receipts',
    'Réceptions',
    'Les quantités reçues et refusées, et la valeur.',
  ),
  ReportType(
    'inventories',
    'Inventaires',
    'Les inventaires, les écarts et leur valeur.',
  ),
  ReportType(
    'orders',
    'Commandes',
    'Les quantités demandées, approuvées et préparées.',
  ),
  ReportType(
    'expiries',
    'Péremptions et ruptures',
    'Les lots qui périment dans 90 jours et les ruptures.',
  ),
];

/// Les quatre sortes de période.
enum ReportPeriodKind {
  day('Journalier'),
  week('Hebdomadaire'),
  month('Mensuel'),
  year('Annuel');

  const ReportPeriodKind(this.label);

  /// Le nom montré à l'écran (« Mensuel »).
  final String label;
}

/// Les noms des jours (lundi = 1), comme sur le serveur.
const _weekdays = [
  'lundi',
  'mardi',
  'mercredi',
  'jeudi',
  'vendredi',
  'samedi',
  'dimanche',
];

/// Les noms des mois, comme sur le serveur.
const _months = [
  'janvier',
  'février',
  'mars',
  'avril',
  'mai',
  'juin',
  'juillet',
  'août',
  'septembre',
  'octobre',
  'novembre',
  'décembre',
];

/// Une période précise : « le jeudi 10/12/2026 », « la semaine du 21/12/2026 », « décembre 2026 »…
class ReportPeriod {
  const ReportPeriod._(this.kind, this.start, this.end);

  /// La période (de cette sorte) qui contient le jour [day].
  factory ReportPeriod.containing(ReportPeriodKind kind, DateTime day) {
    final date = DateTime(day.year, day.month, day.day);
    switch (kind) {
      case ReportPeriodKind.day:
        // Un jour commence et finit le même jour.
        return ReportPeriod._(kind, date, date);
      case ReportPeriodKind.week:
        // Une semaine va du lundi au dimanche.
        final monday = DateTime(
          date.year,
          date.month,
          date.day - (date.weekday - 1),
        );
        return ReportPeriod._(
          kind,
          monday,
          DateTime(monday.year, monday.month, monday.day + 6),
        );
      case ReportPeriodKind.month:
        return ReportPeriod._(
          kind,
          DateTime(date.year, date.month),
          DateTime(date.year, date.month + 1, 0),
        );
      case ReportPeriodKind.year:
        return ReportPeriod._(
          kind,
          DateTime(date.year),
          DateTime(date.year, 12, 31),
        );
    }
  }

  /// Semaine, mois ou année.
  final ReportPeriodKind kind;

  /// Le premier jour.
  final DateTime start;

  /// Le dernier jour.
  final DateTime end;

  /// La période d'avant.
  ReportPeriod get previous => ReportPeriod.containing(
    kind,
    DateTime(start.year, start.month, start.day - 1),
  );

  /// La période d'après.
  ReportPeriod get next =>
      ReportPeriod.containing(kind, DateTime(end.year, end.month, end.day + 1));

  /// Le premier jour écrit pour le serveur (« 2026-12-21 »).
  String get startKey => isoDate(start);

  /// Le nom de la période, comme le serveur :
  /// « Semaine 52 · du 21/12/2026 au 27/12/2026 », « Décembre 2026 », « Année 2026 ».
  String get label => switch (kind) {
    ReportPeriodKind.day =>
      '${_capitalize(_weekdays[start.weekday - 1])} ${frenchDate(start)}',
    ReportPeriodKind.week =>
      'Semaine ${isoWeek(start)} · du ${frenchDate(start)} au ${frenchDate(end)}',
    ReportPeriodKind.month =>
      '${_capitalize(_months[start.month - 1])} ${start.year}',
    ReportPeriodKind.year => 'Année ${start.year}',
  };

  /// Vrai si cette période contient aujourd'hui (ou est dans le futur).
  bool containsOrAfter(DateTime day) =>
      !end.isBefore(DateTime(day.year, day.month, day.day));

  @override
  bool operator ==(Object other) =>
      other is ReportPeriod && other.kind == kind && other.start == start;

  @override
  int get hashCode => Object.hash(kind, start);
}

/// Le numéro de la semaine (norme ISO : la semaine 1 contient le 4 janvier).
int isoWeek(DateTime day) {
  final date = DateTime.utc(day.year, day.month, day.day);
  // Le jeudi de la même semaine décide de l'année.
  final thursday = date.add(Duration(days: 4 - date.weekday));
  final firstDay = DateTime.utc(thursday.year);
  return thursday.difference(firstDay).inDays ~/ 7 + 1;
}

/// Deux chiffres : 5 devient « 05 ».
String _two(int value) => value.toString().padLeft(2, '0');

/// « 2026-12-21 ».
String isoDate(DateTime day) =>
    '${day.year}-${_two(day.month)}-${_two(day.day)}';

/// « 21/12/2026 ».
String frenchDate(DateTime day) =>
    '${_two(day.day)}/${_two(day.month)}/${day.year}';

/// Met une majuscule au début.
String _capitalize(String text) =>
    text.isEmpty ? text : text[0].toUpperCase() + text.substring(1);
