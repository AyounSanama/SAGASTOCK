import '../localization/material.dart';
import '../theme/app_tokens.dart';
import '../localization/app_texts.dart';

/// La fenêtre pour créer ou modifier, au centre de l'écran sur tous les appareils.
Future<T?> showAppFormSheet<T>({
  required BuildContext context,
  required String title,
  String? description,
  required WidgetBuilder builder,
  WidgetBuilder? footerBuilder,
  double maxWidth = AppSizes.formSheetMaxWidth,
}) => _open(
  context,
  _FormSheetRoute<T>(
    context: context,
    builder: (context) => _withMessages(
      (context) => PharmaCareCenteredFormSheet(
        title: Text(title),
        description: description,
        maxWidth: maxWidth,
        footer: footerBuilder?.call(context),
        // Retient si quelque chose a été saisi, pour demander avant de fermer.
        child: AppChangesScope(child: builder(context)),
      ),
    ),
  ),
);

/// Ouvre un ancien formulaire dans la nouvelle fenêtre, sans perdre sa saisie.
Future<T?> showAppDialogAsFormSheet<T>({
  required BuildContext context,
  required WidgetBuilder builder,
}) => _open(
  context,
  _FormSheetRoute<T>(
    context: context,
    builder: (context) => _withMessages((context) {
      final dialog = builder(context);
      if (dialog is! AlertDialog) return dialog;
      return PharmaCareCenteredFormSheet(
        title: dialog.title ?? const SizedBox.shrink(),
        footer: dialog.actions?.isNotEmpty == true
            ? OverflowBar(
                alignment: MainAxisAlignment.end,
                spacing: AppSpacing.sm,
                overflowSpacing: AppSpacing.sm,
                children: dialog.actions!,
              )
            : null,
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(AppSpacing.xl),
          child: dialog.content ?? const SizedBox.shrink(),
        ),
      );
    }),
  ),
);

/// Montre les petits messages DEVANT la fenêtre, juste au-dessus des boutons.
/// Avant, ils passaient derrière : un refus du serveur restait invisible
/// (défaut vu au téléphone le 23/12/2026).
Widget _withMessages(WidgetBuilder builder) => ScaffoldMessenger(
  child: Stack(
    children: [
      Positioned.fill(child: Builder(builder: builder)),
      // Cette couche ne sert qu'à montrer : les touches la traversent.
      const Positioned.fill(
        bottom: 150,
        child: IgnorePointer(
          child: Scaffold(backgroundColor: Colors.transparent),
        ),
      ),
    ],
  ),
);

/// Ouvre la fenêtre, et ne rend la main qu'une fois qu'elle a disparu.
/// Sinon ses cases seraient jetées pendant qu'elle se ferme, et l'écran planterait.
Future<T?> _open<T>(BuildContext context, _FormSheetRoute<T> route) async {
  final result = await Navigator.of(context, rootNavigator: true).push(route);
  await route.completed;
  return result;
}

/// La fenêtre où l'on remplit un formulaire.
class PharmaCareCenteredFormSheet extends StatelessWidget {
  const PharmaCareCenteredFormSheet({
    required this.title,
    required this.child,
    this.description,
    this.footer,
    this.maxWidth = AppSizes.formSheetMaxWidth,
    super.key,
  });
  final Widget title, child;
  final String? description;
  final Widget? footer;
  final double maxWidth;

  @override
  Widget build(BuildContext context) => Dialog(
    insetPadding: const EdgeInsets.all(AppSpacing.lg),
    clipBehavior: Clip.antiAlias,
    backgroundColor: AppColors.surface,
    shape: RoundedRectangleBorder(
      borderRadius: BorderRadius.circular(AppRadius.sheet),
    ),
    child: ConstrainedBox(
      constraints: BoxConstraints(
        maxWidth: maxWidth,
        maxHeight: MediaQuery.sizeOf(context).height * .88,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(24, 16, 12, 16),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      DefaultTextStyle(
                        style: Theme.of(context).textTheme.titleLarge!.copyWith(
                          fontWeight: FontWeight.w700,
                          color: AppColors.text,
                        ),
                        child: title,
                      ),
                      if (description != null) ...[
                        const SizedBox(height: AppSpacing.xs),
                        Text(description!, style: AppTypography.secondary),
                      ],
                    ],
                  ),
                ),
                IconButton(
                  tooltip: tr('Fermer'),
                  onPressed: () => Navigator.of(context).pop(),
                  icon: const Icon(Icons.close),
                ),
              ],
            ),
          ),
          const Divider(height: 1),
          Flexible(child: child),
          if (footer != null) ...[
            const Divider(height: 1),
            Padding(
              padding: const EdgeInsets.all(AppSpacing.lg),
              child: footer!,
            ),
          ],
        ],
      ),
    ),
  );
}

/// Retient si la personne a saisi quelque chose dans la fenêtre.
///
/// Chaque formulaire le signale (`Form(onChanged: AppChangesScope.onChanged(context))`).
/// Ensuite, fermer par la croix, Annuler, retour ou clic à côté demande
/// « Abandonner les modifications ? » au lieu de tout perdre sans prévenir
/// (défaut vu sur le téléphone le 22/12/2026 : réception, patient, ordonnance…).
class AppChangesScope extends StatefulWidget {
  const AppChangesScope({required this.child, super.key});
  final Widget child;

  /// Note qu'une saisie a eu lieu dans la fenêtre qui contient « context ».
  static void markChanged(BuildContext context) =>
      context.findAncestorStateOfType<_AppChangesScopeState>()?._changed = true;

  /// La même chose, prête à donner à `Form(onChanged: …)`.
  static VoidCallback onChanged(BuildContext context) =>
      () => markChanged(context);

  @override
  State<AppChangesScope> createState() => _AppChangesScopeState();
}

/// Ce que « AppChangesScope » retient pendant qu'on s'en sert.
class _AppChangesScopeState extends State<AppChangesScope> {
  bool _changed = false;

  @override
  Widget build(BuildContext context) =>
      AppFormSheetGuard(isDirty: () => _changed, child: widget.child);
}

/// Vérifie s'il y a une saisie ou un envoi en cours, quelle que soit la façon de fermer :
/// croix, Échap, retour, clic à côté ou Annuler.
class AppFormSheetGuard extends StatefulWidget {
  const AppFormSheetGuard({
    required this.isDirty,
    required this.child,
    this.isBusy = false,
    super.key,
  });
  final bool Function() isDirty;
  final bool isBusy;
  final Widget child;
  @override
  State<AppFormSheetGuard> createState() => _AppFormSheetGuardState();
}

/// Ce que « AppFormSheetGuard » retient pendant qu'on s'en sert.
class _AppFormSheetGuardState extends State<AppFormSheetGuard> {
  _FormSheetRoute<dynamic>? _route;
  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final route = ModalRoute.of(context);
    if (route is _FormSheetRoute) {
      _route = route;
      route.guards.add(this);
    }
  }

  @override
  void dispose() {
    _route?.guards.remove(this);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => widget.child;
}

/// La façon dont la fenêtre s'ouvre et se ferme.
class _FormSheetRoute<T> extends DialogRoute<T> {
  _FormSheetRoute({required super.context, required super.builder})
    : super(barrierColor: AppColors.backdrop, barrierDismissible: true);
  final guards = <_AppFormSheetGuardState>{};
  bool _confirming = false;
  bool _discard = false;

  /// La fenêtre se ferme.
  @override
  bool didPop(T? result) {
    if (result == null && !_discard) {
      if (guards.any((guard) => guard.widget.isBusy)) return false;
      if (guards.any((guard) => guard.widget.isDirty())) {
        if (!_confirming) _confirmDiscard();
        return false;
      }
    }
    return super.didPop(result);
  }

  /// Demande avant de perdre ce qui est écrit.
  Future<void> _confirmDiscard() async {
    _confirming = true;
    await Future<void>.delayed(Duration.zero);
    if (!isActive) {
      _confirming = false;
      return;
    }
    final navigatorState = navigator;
    if (navigatorState == null || !navigatorState.mounted) {
      _confirming = false;
      return;
    }
    final discard = await showDialog<bool>(
      context: navigatorState.context,
      builder: (context) => AlertDialog(
        title: const Text('Abandonner les modifications ?'),
        content: const Text(
          'Les informations saisies ne seront pas enregistrées.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Continuer la saisie'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Abandonner'),
          ),
        ],
      ),
    );
    _confirming = false;
    if (discard == true && isActive) {
      _discard = true;
      navigator!.pop();
    }
  }
}
