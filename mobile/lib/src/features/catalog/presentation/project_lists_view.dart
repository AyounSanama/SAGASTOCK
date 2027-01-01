import '../../../core/localization/app_texts.dart';
import '../../../core/localization/material.dart';
import '../../../core/text/plain_text.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_badge.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_date_field.dart';
import '../../../core/widgets/app_empty_state.dart';
import '../../../core/widgets/app_pagination.dart';
import '../../../core/widgets/app_search_field.dart';

/// Ce qu'on peut faire sur la Liste standard d'un projet.
enum ProjectListAction {
  open,
  validate,
  prepare,
  configure,
  edit,
  facilities,
  archive,
}

/// Les projets rangés par état de leur Liste standard, comme sur le site :
/// ce qui demande une action passe en premier.
class ProjectListsView extends StatefulWidget {
  const ProjectListsView({
    required this.rows,
    required this.onAction,
    super.key,
  });

  /// Un projet par ligne, avec l'état donné par le serveur.
  final List<Map<String, dynamic>> rows;
  final void Function(ProjectListAction action, Map<String, dynamic> row)
  onAction;

  @override
  State<ProjectListsView> createState() => _ProjectListsViewState();
}

/// Retient la recherche et le filtre choisi.
class _ProjectListsViewState extends State<ProjectListsView> {
  final _search = TextEditingController();

  /// Le groupe montré. Vide = tous.
  String _group = '';

  static const _memory = 'project-lists';

  /// Retrouve la recherche et le filtre d'avant le rechargement de la page.
  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final kept = PageStorage.maybeOf(
      context,
    )?.readState(context, identifier: _memory);
    if (kept case (final String search, final String group)) {
      _search.text = search;
      _group = group;
    }
    _search
      ..removeListener(_keep)
      ..addListener(_keep);
  }

  /// Garde la recherche et le filtre, le temps que la page reste ouverte.
  void _keep() => PageStorage.maybeOf(
    context,
  )?.writeState(context, (_search.text, _group), identifier: _memory);

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  /// Les groupes, dans l'ordre : leur nom, leur image et leur couleur.
  static Map<String, (String, IconData, Color)> get _groups => {
    'todo': ('À revoir', Icons.sync_problem_rounded, AppColors.infoText),
    'none': ('Sans liste', Icons.playlist_add_rounded, AppColors.primaryText),
    'current': (
      'À jour',
      Icons.check_circle_outline_rounded,
      AppColors.successText,
    ),
  };

  @override
  Widget build(BuildContext context) {
    final rows = widget.rows;
    if (rows.isEmpty) {
      return const AppEmptyState(
        icon: Icons.format_list_bulleted_rounded,
        title: 'Aucun projet',
        description: 'Une liste standard appartient toujours à un projet.',
      );
    }
    final found = bestMatches(
      rows,
      _search.text,
      (row) => '${row['name']} ${row['code']}',
    );
    final shown = [
      for (final row in found)
        if (_group.isEmpty || row['group'] == _group) row,
    ];
    final ready = rows.where((row) => row['version_number'] != null).length;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          ready > 1
              ? '$ready projets sur ${rows.length} ont une liste en vigueur.'
              : '$ready projet sur ${rows.length} a une liste en vigueur.',
          style: TextStyle(color: AppColors.textMuted),
        ),
        const SizedBox(height: 12),
        AppSearchField(
          controller: _search,
          hint: 'Chercher un projet',
          options: () => rows.map((row) => '${row['name']}'),
          onChanged: (_) => setState(() {}),
          onSubmitted: (_) => setState(() {}),
        ),
        const SizedBox(height: 8),
        Wrap(
          spacing: 8,
          children: [
            _filter('', 'Tous', rows.length),
            for (final entry in _groups.entries)
              _filter(
                entry.key,
                entry.value.$1,
                rows.where((row) => row['group'] == entry.key).length,
              ),
          ],
        ),
        const SizedBox(height: 8),
        for (final entry in _groups.entries)
          if (shown.any((row) => row['group'] == entry.key))
            _section(entry.key, entry.value, [
              for (final row in shown)
                if (row['group'] == entry.key) row,
            ]),
        Text(
          shown.isEmpty
              ? 'Aucun projet dans cette partie.'
              : 'Projets affichés : ${shown.length}',
          style: TextStyle(color: AppColors.textMuted, fontSize: 13),
        ),
      ],
    );
  }

  /// Un petit bouton qui montre seulement ces projets.
  Widget _filter(String group, String label, int count) => ChoiceChip(
    label: Text('${tr(label)} $count'),
    selected: _group == group,
    onSelected: (_) {
      setState(() => _group = group);
      _keep();
    },
  );

  /// La carte d'un état, avec ses projets.
  Widget _section(
    String group,
    (String, IconData, Color) look,
    List<Map<String, dynamic>> rows,
  ) => Card(
    margin: const EdgeInsets.only(bottom: 12),
    clipBehavior: Clip.antiAlias,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ColoredBox(
          color: AppColors.surfaceSubtle,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
            child: Row(
              children: [
                Icon(look.$2, color: look.$3, size: 20),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    look.$1,
                    key: ValueKey('list-group-$group'),
                    style: const TextStyle(fontWeight: FontWeight.w700),
                  ),
                ),
              ],
            ),
          ),
        ),
        AppPagedList(
          name: 'project-lists-$group-$_group-${_search.text}',
          items: rows,
          builder: (row) => _ProjectRow(
            key: ValueKey(row['id']),
            row: row,
            onAction: (action) => widget.onAction(action, row),
          ),
        ),
      ],
    ),
  );
}

/// Un projet : son état, ses chiffres et l'action à faire.
class _ProjectRow extends StatelessWidget {
  const _ProjectRow({required this.row, required this.onAction, super.key});

  final Map<String, dynamic> row;
  final ValueChanged<ProjectListAction> onAction;

  /// L'action écrite sur le bouton. En lecture seule, ou si un envoi attend
  /// déjà le réseau, on peut seulement ouvrir.
  (String, ProjectListAction) get _main =>
      row['can_manage'] != true || row['waiting'] == true
      ? ('Ouvrir', ProjectListAction.open)
      : switch (row['state']) {
          'draft' => ('Valider', ProjectListAction.validate),
          'outdated' => ('Mettre à jour', ProjectListAction.prepare),
          'none' => ('Préparer', ProjectListAction.prepare),
          'unconfigured' => ('Configurer', ProjectListAction.configure),
          _ => ('Ouvrir', ProjectListAction.open),
        };

  /// La pastille de couleur. Les projets à jour n'en ont pas besoin.
  Widget? get _badge => row['waiting'] == true
      ? const AppBadge(
          label: 'En attente de synchronisation',
          variant: AppBadgeVariant.info,
        )
      : switch (row['state']) {
          'draft' => const AppBadge(
            label: 'Brouillon à valider',
            variant: AppBadgeVariant.warning,
          ),
          'outdated' => const AppBadge(
            label: 'À mettre à jour',
            variant: AppBadgeVariant.info,
          ),
          _ => null,
        };

  /// Ce qu'il faut savoir sur la version, en une phrase.
  String get _version {
    final version = row['version_number'];
    return switch (row['state']) {
      'draft' =>
        version == null
            ? 'Aucune version en vigueur'
            : 'Version $version en vigueur',
      'outdated' => 'La configuration du projet a changé',
      'unconfigured' => 'Projet pas encore configuré',
      'current' =>
        'Version $version, le ${frenchDateText(row['published_at'])}',
      _ => '',
    };
  }

  @override
  Widget build(BuildContext context) {
    final products = (row['products_count'] as num?)?.toInt() ?? 0;
    final (label, action) = _main;
    final manage = row['can_manage'] == true && row['waiting'] != true;
    // Le bouton plein est réservé à ce qui est urgent, comme sur le site.
    final urgent = manage && row['group'] == 'todo';
    final muted = TextStyle(color: AppColors.textMuted, fontSize: 13);
    void press() => onAction(action);
    return DecoratedBox(
      decoration: BoxDecoration(
        border: Border(top: BorderSide(color: AppColors.border)),
      ),
      child: Padding(
        padding: const EdgeInsets.fromLTRB(14, 6, 14, 14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    '${row['name']}',
                    style: const TextStyle(fontWeight: FontWeight.w700),
                  ),
                ),
                _menu(manage),
              ],
            ),
            if (_badge != null) ...[
              Align(alignment: Alignment.centerLeft, child: _badge),
              const SizedBox(height: 6),
            ],
            if (_version.isNotEmpty) Text(_version, style: muted),
            Text(
              [
                '${row['code']}',
                '${row['facilities_count'] ?? 0} FOSA',
                // Un brouillon jamais validé : ses produits se lisent avec « Valider ».
                if (row['state'] != 'draft' || row['version_number'] != null)
                  products > 1 ? '$products produits' : '$products produit',
              ].join(' · '),
              style: muted,
            ),
            const SizedBox(height: 10),
            urgent
                ? AppButton.primary(
                    label: label,
                    expanded: true,
                    onPressed: press,
                  )
                : AppButton.secondary(
                    label: label,
                    expanded: true,
                    onPressed: press,
                  ),
          ],
        ),
      ),
    );
  }

  /// Les autres actions, moins courantes. Rien à faire : pas de menu.
  Widget _menu(bool manage) {
    final hasList = row['list'] != null;
    if (!hasList) return const SizedBox(height: 40);
    return PopupMenuButton<ProjectListAction>(
      tooltip: tr('Actions'),
      onSelected: onAction,
      itemBuilder: (_) => [
        if (row['version_number'] != null)
          PopupMenuItem(
            value: ProjectListAction.facilities,
            child: Text(tr('Par FOSA')),
          ),
        PopupMenuItem(value: ProjectListAction.open, child: Text(tr('Ouvrir'))),
        if (manage) ...[
          PopupMenuItem(
            value: ProjectListAction.edit,
            child: Text(tr('Modifier')),
          ),
          PopupMenuItem(
            value: ProjectListAction.archive,
            child: Text(tr('Archiver')),
          ),
        ],
      ],
    );
  }
}
