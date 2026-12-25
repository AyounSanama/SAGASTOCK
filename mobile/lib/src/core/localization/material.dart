import 'package:flutter/material.dart' as flutter;

import 'app_texts.dart';

// Les outils d'écran de Flutter, avec trois outils à nous à la place des leurs :
// ce qu'ils montrent passe tout seul dans la langue choisie.
export 'package:flutter/material.dart' hide InputDecoration, Tab, Text;

/// Un texte à l'écran. On écrit en français, il s'affiche dans la langue choisie.
class Text extends flutter.StatelessWidget {
  const Text(
    this.data, {
    super.key,
    this.style,
    this.textAlign,
    this.softWrap,
    this.overflow,
    this.maxLines,
    this.semanticsLabel,
  });

  final String data;
  final flutter.TextStyle? style;
  final flutter.TextAlign? textAlign;
  final bool? softWrap;
  final flutter.TextOverflow? overflow;
  final int? maxLines;
  final String? semanticsLabel;

  /// Un texte en plusieurs morceaux (un mot en gras, par exemple).
  /// Ses morceaux se traduisent un par un avec `tr`.
  static flutter.Text rich(
    flutter.InlineSpan span, {
    flutter.TextStyle? style,
    int? maxLines,
    flutter.TextOverflow? overflow,
    String? semanticsLabel,
  }) => flutter.Text.rich(
    span,
    style: style,
    maxLines: maxLines,
    overflow: overflow,
    semanticsLabel: semanticsLabel,
  );

  @override
  flutter.Widget build(flutter.BuildContext context) {
    // Le texte se redessine dès que la langue change.
    flutter.Localizations.maybeLocaleOf(context);
    return flutter.Text(
      tr(data),
      style: style,
      textAlign: textAlign,
      softWrap: softWrap,
      overflow: overflow,
      maxLines: maxLines,
      semanticsLabel: semanticsLabel == null ? null : tr(semanticsLabel!),
    );
  }
}

/// Un onglet : son titre suit la langue.
class Tab extends flutter.Tab {
  const Tab({super.key, super.text, super.icon, super.child, super.height});

  @override
  String? get text => super.text == null ? null : tr(super.text!);
}

/// L'habillage d'une case : son nom, son exemple et son aide suivent la langue.
class InputDecoration extends flutter.InputDecoration {
  const InputDecoration({
    super.labelText,
    super.hintText,
    super.helperText,
    super.helperMaxLines,
    super.errorText,
    super.errorMaxLines,
    super.counterText,
    super.prefixIcon,
    super.suffixIcon,
    super.border,
    super.isDense,
    super.contentPadding,
    super.alignLabelWithHint,
    super.filled,
    super.fillColor,
    super.enabled,
    super.floatingLabelBehavior,
  });

  static String? _tr(String? text) => text == null ? null : tr(text);

  @override
  String? get labelText => _tr(super.labelText);
  @override
  String? get hintText => _tr(super.hintText);
  @override
  String? get helperText => _tr(super.helperText);
  @override
  String? get errorText => _tr(super.errorText);
}
