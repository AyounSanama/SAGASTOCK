import 'package:flutter/widgets.dart';

/// Garde la page au milieu, sans la laisser s'étirer.
///
/// Sur téléphone, rien ne change. Sur tablette, les lignes et les boutons
/// restent faciles à lire au lieu de prendre tout l'écran.
class AppCentered extends StatelessWidget {
  const AppCentered({required this.child, this.maxWidth = 720, super.key});

  final Widget child;
  final double maxWidth;

  @override
  Widget build(BuildContext context) => Align(
    alignment: Alignment.topCenter,
    child: ConstrainedBox(
      constraints: BoxConstraints(maxWidth: maxWidth),
      child: child,
    ),
  );
}
