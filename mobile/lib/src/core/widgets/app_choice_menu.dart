import '../localization/material.dart';
import '../theme/app_tokens.dart';

/// Un petit menu qui s'ouvre juste à côté de ce qu'on vient de toucher.
///
/// Il prend seulement la place de ses mots, jamais toute la largeur de l'écran.
/// Le choix actuel porte une coche.
Future<DropdownMenuItem<T>?> showAppChoiceMenu<T>({
  required BuildContext context,
  required List<DropdownMenuItem<T>> choices,
  T? selected,
  bool showCheck = true,
  double itemHeight = 48,
}) async {
  final screen =
      Navigator.of(
            context,
            rootNavigator: true,
          ).overlay!.context.findRenderObject()!
          as RenderBox;
  await _closeKeyboard(context);
  if (!context.mounted) return null;
  // Où se trouve le bouton ou la case sur l'écran.
  final box = context.findRenderObject()! as RenderBox;
  final corner = box.localToGlobal(Offset.zero, ancestor: screen);
  final below = corner.dy + box.size.height + 4;
  // 16 : le petit vide en haut et en bas du menu.
  final height = choices.length * itemHeight + 16;
  final room = screen.size.height - MediaQuery.paddingOf(context).bottom - 8;
  // Dessous. S'il n'y a pas la place, au-dessus : la case reste visible.
  final top = below + height <= room || corner.dy < height
      ? below
      : corner.dy - height - 4;
  return showMenu<DropdownMenuItem<T>>(
    context: context,
    useRootNavigator: true,
    position: RelativeRect.fromLTRB(
      corner.dx,
      top,
      screen.size.width - corner.dx - box.size.width,
      0,
    ),
    constraints: const BoxConstraints(minWidth: 160, maxWidth: 300),
    items: [
      for (final item in choices)
        PopupMenuItem(
          value: item,
          enabled: item.enabled,
          height: itemHeight,
          child: Row(
            children: [
              Expanded(child: item.child),
              if (showCheck) ...[
                const SizedBox(width: 12),
                Icon(
                  Icons.check_rounded,
                  size: 20,
                  color: item.value == selected
                      ? AppColors.primaryText
                      : Colors.transparent,
                ),
              ],
            ],
          ),
        ),
    ],
  );
}

/// Ferme le clavier et attend qu'il soit parti : la page descend avec lui,
/// et le menu s'ouvrirait à l'ancienne place.
Future<void> _closeKeyboard(BuildContext context) async {
  final view = View.of(context);
  FocusManager.instance.primaryFocus?.unfocus();
  if (view.viewInsets.bottom == 0) return;
  for (var i = 0; i < 20 && view.viewInsets.bottom > 0; i++) {
    await Future<void>.delayed(const Duration(milliseconds: 25));
  }
  // La fenêtre finit de descendre.
  await Future<void>.delayed(const Duration(milliseconds: 150));
}
