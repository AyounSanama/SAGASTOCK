import '../localization/material.dart';

import '../theme/app_tokens.dart';
import 'app_button.dart';
import '../localization/app_texts.dart';

/// Les boutons « page précédente » et « page suivante ».
class AppPagination extends StatelessWidget {
  const AppPagination({
    super.key,
    required this.currentPage,
    required this.totalPages,
    required this.onPageChanged,
  });

  final int currentPage;
  final int totalPages;
  final ValueChanged<int> onPageChanged;

  @override
  Widget build(BuildContext context) => Semantics(
    label: tr('Pagination, page $currentPage sur $totalPages'),
    child: Row(
      // Au milieu : à droite, le bouton « + » de la page cacherait la flèche.
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        AppIconButton(
          icon: Icons.chevron_left,
          tooltip: tr('Page précédente'),
          onPressed: currentPage > 1
              ? () => onPageChanged(currentPage - 1)
              : null,
        ),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md),
          child: Text(
            'Page $currentPage sur $totalPages',
            style: AppTypography.secondary.copyWith(color: AppColors.textMuted),
          ),
        ),
        AppIconButton(
          icon: Icons.chevron_right,
          tooltip: tr('Page suivante'),
          onPressed: currentPage < totalPages
              ? () => onPageChanged(currentPage + 1)
              : null,
        ),
      ],
    ),
  );
}

/// Une longue liste, coupée en pages de 20 lignes comme sur le site.
/// Jusqu'à 25 lignes, tout se voit et il n'y a pas de boutons.
class AppPagedList<T> extends StatefulWidget {
  const AppPagedList({
    super.key,
    required this.name,
    required this.items,
    required this.builder,
  });

  /// Le nom de la liste avec sa recherche et ses filtres. Un nouveau nom
  /// repart à la première page ; le même nom revient à la page d'avant.
  final String name;
  final List<T> items;

  /// Dessine une ligne.
  final Widget Function(T item) builder;

  /// Le nombre de lignes par page.
  static const size = 20;

  /// Au-delà de ce nombre de lignes, on coupe.
  static const uncut = 25;

  @override
  State<AppPagedList<T>> createState() => _AppPagedListState<T>();
}

/// Retient la page ouverte.
class _AppPagedListState<T> extends State<AppPagedList<T>> {
  int _page = 1;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _page = _saved();
  }

  @override
  void didUpdateWidget(AppPagedList<T> oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.name != widget.name) _page = _saved();
  }

  /// La page où l'on était : elle survit à une actualisation de la liste.
  int _saved() =>
      PageStorage.maybeOf(context)?.readState(context, identifier: widget.name)
          as int? ??
      1;

  /// Ouvre une page et remonte au début de la liste.
  void _open(int page) {
    setState(() => _page = page);
    PageStorage.maybeOf(
      context,
    )?.writeState(context, page, identifier: widget.name);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) Scrollable.ensureVisible(context);
    });
  }

  @override
  Widget build(BuildContext context) {
    final items = widget.items;
    final cut = items.length > AppPagedList.uncut;
    final last = cut ? (items.length / AppPagedList.size).ceil() : 1;
    // Des lignes ont pu partir : on montre alors la dernière page.
    final page = _page.clamp(1, last);
    final shown = cut
        ? items.skip((page - 1) * AppPagedList.size).take(AppPagedList.size)
        : items;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final item in shown) widget.builder(item),
        if (cut)
          AppPagination(
            currentPage: page,
            totalPages: last,
            onPageChanged: _open,
          ),
      ],
    );
  }
}
