import '../localization/material.dart';
import '../localization/app_texts.dart';

/// Écrit une date à la française : « 05/03/1990 ».
/// Accepte une date, ou un texte « 1990-03-05 » venu du serveur.
/// Rend « — » si la date est vide ou illisible.
String frenchDateText(Object? value) {
  final date = value is DateTime ? value : DateTime.tryParse('${value ?? ''}');
  if (date == null) return '—';
  final local = date.isUtc ? date.toLocal() : date;
  String two(int n) => n.toString().padLeft(2, '0');
  return '${two(local.day)}/${two(local.month)}/${local.year}';
}

/// Écrit une date pour le serveur : « 1990-03-05 ».
String isoDateText(DateTime date) =>
    '${date.year.toString().padLeft(4, '0')}-'
    '${date.month.toString().padLeft(2, '0')}-'
    '${date.day.toString().padLeft(2, '0')}';

/// Une case « date » commune à toute l'application.
///
/// On ne tape plus la date au clavier (« AAAA-MM-JJ » faisait des erreurs) :
/// on touche la case, un calendrier s'ouvre, et la date s'affiche en
/// JJ/MM/AAAA. La valeur gardée pour le serveur reste « AAAA-MM-JJ ».
class AppDateField extends StatelessWidget {
  const AppDateField({
    super.key,
    required this.label,
    required this.value,
    required this.onChanged,
    required this.firstDate,
    required this.lastDate,
    this.required = false,
    this.initialPickerDate,
  });

  /// Le nom de la case, par exemple « Date de naissance ».
  final String label;

  /// La date déjà choisie au départ, au format « AAAA-MM-JJ » (vide = rien).
  final String? value;

  /// Appelé avec la nouvelle date (« AAAA-MM-JJ »).
  final ValueChanged<String> onChanged;

  /// La plus ancienne et la plus récente date qu'on peut choisir.
  final DateTime firstDate, lastDate;

  /// Vrai si la date doit être remplie.
  final bool required;

  /// Le mois montré à l'ouverture quand rien n'est encore choisi.
  final DateTime? initialPickerDate;

  @override
  Widget build(BuildContext context) => FormField<String>(
    initialValue: value,
    validator: (v) =>
        required && (v == null || v.isEmpty) ? tr('Date obligatoire.') : null,
    builder: (field) {
      final chosen = DateTime.tryParse(field.value ?? '');
      return InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: () async {
          FocusManager.instance.primaryFocus?.unfocus();
          var start = chosen ?? initialPickerDate ?? lastDate;
          if (start.isBefore(firstDate)) start = firstDate;
          if (start.isAfter(lastDate)) start = lastDate;
          final picked = await showDatePicker(
            context: context,
            initialDate: start,
            firstDate: firstDate,
            lastDate: lastDate,
          );
          if (picked == null) return;
          final text = isoDateText(picked);
          field.didChange(text);
          onChanged(text);
        },
        child: InputDecorator(
          isEmpty: chosen == null,
          decoration: InputDecoration(
            labelText: label,
            hintText: 'JJ/MM/AAAA',
            prefixIcon: const Icon(Icons.event_outlined),
            errorText: field.errorText,
          ),
          child: Text(chosen == null ? '' : frenchDateText(chosen)),
        ),
      );
    },
  );
}
