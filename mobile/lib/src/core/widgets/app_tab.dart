import '../localization/material.dart';

import '../localization/app_texts.dart';

/// Un onglet dont le nom n'est jamais coupé : il rapetisse un peu si l'écran
/// est étroit ou si les textes du téléphone sont très grands.
class AppTab extends StatelessWidget implements PreferredSizeWidget {
  const AppTab(this.label, {super.key});

  final String label;

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight - 10);

  @override
  Widget build(BuildContext context) => Tab(
    child: FittedBox(fit: BoxFit.scaleDown, child: Text(tr(label))),
  );
}
