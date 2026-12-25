import '../localization/material.dart';

import '../security/form_fields.dart';
import 'app_button.dart';
import 'app_form_sheet.dart';

/// Le motif d'un refus (inventaire, réception). Rend la phrase écrite.
class RefusalForm extends StatefulWidget {
  const RefusalForm({super.key});

  @override
  State<RefusalForm> createState() => _RefusalFormState();
}

/// Ce que « RefusalForm » retient pendant qu'on s'en sert.
class _RefusalFormState extends State<RefusalForm> {
  final _key = GlobalKey<FormState>();
  final _reason = TextEditingController();

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => SingleChildScrollView(
    padding: const EdgeInsets.all(20),
    child: Form(
      key: _key,
      onChanged: AppChangesScope.onChanged(context),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          TextFormField(
            controller: _reason,
            maxLines: 3,
            autovalidateMode: AutovalidateMode.onUserInteraction,
            decoration: const InputDecoration(labelText: 'Motif du refus *'),
            validator: FormFields.reason,
          ),
          const SizedBox(height: 16),
          Row(
            children: [
              Expanded(
                child: AppButton.cancel(
                  onPressed: () => Navigator.pop(context),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: AppButton.delete(
                  label: 'Refuser',
                  icon: Icons.close_rounded,
                  onPressed: () {
                    if (_key.currentState!.validate()) {
                      Navigator.pop(context, _reason.text.trim());
                    }
                  },
                ),
              ),
            ],
          ),
        ],
      ),
    ),
  );
}
