import '../../../core/widgets/app_date_field.dart';

/// L'âge et le sexe d'un patient : la même règle que sur le serveur.
abstract final class PatientIdentity {
  /// L'âge le plus grand qu'on peut écrire, en années et en mois.
  static const maxYears = 120, maxMonths = 59;

  /// Vrai s'il manque le sexe ou l'âge (une ancienne fiche).
  static bool isIncomplete(Map<String, dynamic> patient) =>
      DateTime.tryParse('${patient['date_of_birth']}') == null ||
      const [null, '', 'unknown'].contains(patient['sex']);

  /// Une date calculée à partir de l'âge : le même jour, il y a tant d'années.
  static String dateFromAge(int age, {required bool months, DateTime? now}) {
    final today = now ?? DateTime.now();
    final year = months ? today.year : today.year - age;
    final month = months ? today.month - age : today.month;
    // Le 31 n'existe pas partout : on prend alors le dernier jour du mois.
    final lastDay = DateTime(year, month + 1, 0).day;
    return isoDateText(
      DateTime(year, month, today.day > lastDay ? lastDay : today.day),
    );
  }

  /// Vérifie l'âge écrit. Rend le message, ou rien si c'est bon.
  static String? checkAge(String? value, {required bool months}) {
    final age = int.tryParse((value ?? '').trim());
    if (age == null || age < 0) return 'Écrivez l’âge en chiffres.';
    if (months && age > maxMonths) {
      return 'À partir de 5 ans, choisissez les années.';
    }
    if (!months && age > maxYears) return 'L’âge ne peut pas dépasser 120 ans.';
    return null;
  }

  /// L'âge à montrer : en mois jusqu'à 5 ans, puis en années.
  static String ageText(Object? birth, {DateTime? now}) {
    final date = DateTime.tryParse('${birth ?? ''}');
    if (date == null) return '';
    final today = now ?? DateTime.now();
    var months = (today.year - date.year) * 12 + today.month - date.month;
    // Le mois n'est pas encore fini.
    final lastDay = DateTime(today.year, today.month + 1, 0).day;
    if (today.day < date.day && today.day < lastDay) months--;
    if (months < 0) months = 0;
    return months < 60 ? '$months mois' : '${months ~/ 12} ans';
  }

  /// Vrai si l'ordonnance a plus de 3 mois : on le fait remarquer, sans refuser.
  static bool isOldPrescription(String date, {DateTime? now}) {
    final written = DateTime.tryParse(date);
    if (written == null) return false;
    final limit = dateFromAge(3, months: true, now: now);
    return isoDateText(written).compareTo(limit) < 0;
  }
}
