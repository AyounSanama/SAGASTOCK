import '../../../core/localization/app_texts.dart';
import '../../../core/localization/material.dart';
import '../../../core/widgets/app_date_field.dart';
import '../../../core/widgets/app_select_field.dart';
import '../data/patient_identity.dart';

/// Ce que la personne a répondu : le sexe, et une date ou un âge.
class PatientIdentityAnswer {
  PatientIdentityAnswer(Map<String, dynamic> start)
    : sex = const ['female', 'male'].contains(start['sex'])
          ? '${start['sex']}'
          : null,
      kind = start['age'] == null ? 'date' : '${start['age_unit'] ?? 'years'}',
      birth = start['age'] == null ? '${start['date_of_birth'] ?? ''}' : '',
      age = TextEditingController(text: '${start['age'] ?? ''}');

  String? sex;

  /// Ce qu'on connaît : « date », « years » (années) ou « months » (mois).
  String kind;
  String birth;
  final TextEditingController age;

  /// Ce qu'on envoie au serveur. Un âge devient une date marquée « environ ».
  Map<String, dynamic> toJson() {
    if (kind == 'date') return {'sex': sex, 'date_of_birth': birth};
    final number = int.parse(age.text.trim());
    return {
      'sex': sex,
      'age': number,
      'age_unit': kind,
      'date_of_birth': PatientIdentity.dateFromAge(
        number,
        months: kind == 'months',
      ),
      'date_of_birth_estimated': true,
    };
  }
}

/// Le sexe et l'âge, obligatoires. Si la date de naissance n'est pas connue,
/// on écrit l'âge en années, ou en mois pour un petit enfant.
class PatientIdentityFields extends StatefulWidget {
  const PatientIdentityFields({required this.answer, super.key});

  final PatientIdentityAnswer answer;

  @override
  State<PatientIdentityFields> createState() => _PatientIdentityFieldsState();
}

/// Ce que « PatientIdentityFields » retient pendant qu'on s'en sert.
class _PatientIdentityFieldsState extends State<PatientIdentityFields> {
  PatientIdentityAnswer get _answer => widget.answer;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      AppSelectField<String>(
        initialValue: _answer.sex,
        decoration: const InputDecoration(labelText: 'Sexe'),
        items: const [
          DropdownMenuItem(value: 'female', child: Text('Féminin')),
          DropdownMenuItem(value: 'male', child: Text('Masculin')),
        ],
        validator: (value) =>
            value == null ? tr('Sélection obligatoire.') : null,
        onChanged: (value) => _answer.sex = value,
      ),
      const SizedBox(height: 14),
      AppSelectField<String>(
        initialValue: _answer.kind,
        decoration: const InputDecoration(labelText: 'Ce que vous connaissez'),
        items: const [
          DropdownMenuItem(value: 'date', child: Text('La date de naissance')),
          DropdownMenuItem(value: 'years', child: Text('L’âge en années')),
          DropdownMenuItem(
            value: 'months',
            child: Text('L’âge en mois (moins de 5 ans)'),
          ),
        ],
        onChanged: (value) => setState(() => _answer.kind = value ?? 'date'),
      ),
      const SizedBox(height: 14),
      if (_answer.kind == 'date')
        AppDateField(
          label: 'Date de naissance',
          value: _answer.birth,
          firstDate: DateTime(1900),
          lastDate: DateTime.now(),
          initialPickerDate: DateTime(DateTime.now().year - 30),
          required: true,
          onChanged: (value) => _answer.birth = value,
        )
      else
        TextFormField(
          key: const ValueKey('patient-age'),
          controller: _answer.age,
          autovalidateMode: AutovalidateMode.onUserInteraction,
          keyboardType: TextInputType.number,
          decoration: InputDecoration(
            labelText: _answer.kind == 'months'
                ? 'Âge en mois'
                : 'Âge en années',
          ),
          validator: (value) {
            final problem = PatientIdentity.checkAge(
              value,
              months: _answer.kind == 'months',
            );
            return problem == null ? null : tr(problem);
          },
        ),
    ],
  );
}
