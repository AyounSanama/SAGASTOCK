import '../localization/material.dart';

/// Montre en bas de l'écran pourquoi le serveur a refusé.
/// Ces phrases sont longues (« Stock bloqué : l'inventaire… ») : elles restent
/// 12 secondes, le temps de les lire, et une croix permet de les fermer.
void showRefusal(BuildContext context, String message) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(
      SnackBar(
        content: Text(message),
        duration: const Duration(seconds: 12),
        showCloseIcon: true,
        // La croix est posée sur un carré clair : sans cela, on ne la voit pas.
        closeIconColor: Theme.of(context).colorScheme.onSurface,
      ),
    );
}
