import 'package:flutter/material.dart';

import 'app_text_field.dart';
import '../localization/app_texts.dart';

/// La case où l'on écrit un mot de passe : on voit des points, pas les lettres.
class AppPasswordField extends StatefulWidget {
  const AppPasswordField({
    super.key,
    required this.label,
    this.controller,
    this.validator,
    this.textInputAction,
    this.onSubmitted,
    this.required = false,
    this.autofillHints,
    this.helperText,
    // Au départ, le bouton « œil » est là. Une page peut le retirer.
    this.revealable = true,
  });

  final String label;
  final TextEditingController? controller;
  final String? Function(String?)? validator;
  final TextInputAction? textInputAction;
  final ValueChanged<String>? onSubmitted;
  final bool required;
  final Iterable<String>? autofillHints;

  /// Une petite aide sous la case (la règle du mot de passe, par exemple).
  final String? helperText;

  /// Vrai : un bouton « œil » permet de montrer le mot de passe.
  /// Faux : le mot de passe reste toujours caché.
  /// Décision du porteur (22/12/2026) : l'œil est partout, connexion comprise.
  final bool revealable;

  @override
  State<AppPasswordField> createState() => _AppPasswordFieldState();
}

/// Ce que « AppPasswordField » retient pendant qu'on s'en sert.
class _AppPasswordFieldState extends State<AppPasswordField> {
  // Vrai = les lettres sont cachées. On commence toujours caché.
  bool _obscured = true;

  @override
  Widget build(BuildContext context) => AppTextField(
    label: widget.label,
    controller: widget.controller,
    required: widget.required,
    prefixIcon: Icons.lock_outline_rounded,
    helperText: widget.helperText,
    // Sans bouton « œil », on cache toujours, quoi qu'il arrive.
    obscureText: !widget.revealable || _obscured,
    textInputAction: widget.textInputAction,
    autofillHints: widget.autofillHints,
    validator: widget.validator,
    onSubmitted: widget.onSubmitted,
    // À droite de la case : le bouton « œil », seulement s'il est permis.
    suffixIcon: !widget.revealable
        // Pas permis : on ne met aucun bouton.
        ? null
        // Permis : on met le bouton.
        : IconButton(
            // Le petit texte qui explique le bouton.
            tooltip: _obscured
                ? tr('Afficher le mot de passe')
                : tr('Masquer le mot de passe'),
            // Le dessin : un œil ouvert ou un œil barré.
            icon: Icon(
              _obscured
                  ? Icons.visibility_outlined
                  : Icons.visibility_off_outlined,
            ),
            // Quand on appuie : caché devient visible, visible devient caché.
            onPressed: () => setState(() => _obscured = !_obscured),
          ),
  );
}
