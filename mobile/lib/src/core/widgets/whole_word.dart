import 'package:flutter/widgets.dart';

/// Un mot seul n'est jamais coupé en deux : s'il manque de la place, il
/// devient un peu plus petit. Plusieurs mots passent à la ligne normalement.
class WholeWord extends StatelessWidget {
  const WholeWord({required this.text, required this.child, super.key});

  final String text;
  final Widget child;

  @override
  Widget build(BuildContext context) => text.trim().contains(' ')
      ? child
      : FittedBox(
          fit: BoxFit.scaleDown,
          alignment: AlignmentDirectional.centerStart,
          child: child,
        );
}
