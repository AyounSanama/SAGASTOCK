import 'dart:async';

import '../localization/material.dart';

import '../data/suggestion_service.dart';
import '../localization/app_texts.dart';
import '../text/plain_text.dart';
import '../theme/app_tokens.dart';

/// La barre de recherche de toute l'application.
///
/// Dès la première lettre, elle propose des noms : d'abord ceux que l'écran a déjà
/// ([options], donc aussi sans Internet), puis ceux du serveur ([source]).
class AppSearchField extends StatefulWidget {
  const AppSearchField({
    super.key,
    this.controller,
    this.hint = 'Rechercher...',
    this.onChanged,
    this.onSubmitted,
    this.source,
    this.options,
    this.suggestions,
  });

  final TextEditingController? controller;
  final String hint;
  final ValueChanged<String>? onChanged;
  final ValueChanged<String>? onSubmitted;

  /// Le nom de la liste sur le serveur : « products », « users »…
  final String? source;

  /// Les noms déjà présents sur le téléphone.
  final Iterable<String> Function()? options;

  /// Remplacé dans les tests.
  final SuggestionService? suggestions;

  @override
  State<AppSearchField> createState() => _AppSearchFieldState();
}

/// Ce que « AppSearchField » retient pendant qu'on s'en sert.
class _AppSearchFieldState extends State<AppSearchField> {
  static const _limit = 8;

  late final _controller = widget.controller ?? TextEditingController();
  late final _service = widget.suggestions ?? SuggestionService();
  final _focus = FocusNode();

  // Les noms déjà vus : une recherche réduit la liste de l'écran, pas la mémoire.
  final _known = <String>{};

  // La petite pause avant de demander au serveur.
  Timer? _timer;
  Completer<void>? _waiting;

  /// Attend un quart de seconde. Une nouvelle lettre remplace l'attente.
  Future<void> _pause() {
    _stopWaiting();
    final waiting = _waiting = Completer<void>();
    _timer = Timer(const Duration(milliseconds: 250), waiting.complete);
    return waiting.future;
  }

  /// Annule l'attente.
  void _stopWaiting() {
    _timer?.cancel();
    if (_waiting?.isCompleted == false) _waiting!.complete();
  }

  @override
  void dispose() {
    _stopWaiting();
    // On ne ferme que ce qui a été créé ici.
    if (widget.controller == null) _controller.dispose();
    _focus.dispose();
    super.dispose();
  }

  /// Cherche les noms à proposer.
  Future<Iterable<String>> _find(TextEditingValue value) async {
    final term = plainText(value.text);
    if (term.isEmpty) return const [];
    _known.addAll(
      (widget.options?.call() ?? const <String>[]).where(
        (name) => name.isNotEmpty && name != 'null',
      ),
    );
    final found = {...bestMatches(_known, term, (name) => name).take(_limit)};
    final source = widget.source;
    if (source != null && found.length < _limit) {
      // Une petite pause : on ne demande pas à chaque lettre.
      await _pause();
      if (!mounted || _controller.text != value.text) return found;
      found.addAll(await _service.search(source, value.text.trim()));
    }
    // Le nom est déjà écrit en entier : rien à proposer.
    if (found.length == 1 && plainText(found.single) == term) return const [];
    return found.take(_limit);
  }

  /// Donne à la page le nom choisi.
  void _submit(String value) {
    widget.onChanged?.call(value);
    widget.onSubmitted?.call(value);
  }

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, constraints) => RawAutocomplete<String>(
      textEditingController: _controller,
      focusNode: _focus,
      optionsBuilder: _find,
      onSelected: (value) {
        _focus.unfocus();
        _submit(value);
      },
      // À part des textes voisins, pour ceux qui écoutent l'écran.
      fieldViewBuilder: (context, controller, focusNode, _) => Semantics(
        container: true,
        child: TextField(
          controller: controller,
          focusNode: focusNode,
          textInputAction: TextInputAction.search,
          onChanged: widget.onChanged,
          onSubmitted: widget.onSubmitted,
          style: AppTypography.input,
          decoration: InputDecoration(
            hintText: tr(widget.hint),
            prefixIcon: const Icon(Icons.search_rounded, size: AppSizes.icon),
            suffixIcon: widget.onSubmitted == null
                ? null
                : IconButton(
                    tooltip: tr('Rechercher'),
                    // Sans fond : il cachait le bord de la case.
                    style: IconButton.styleFrom(
                      backgroundColor: Colors.transparent,
                    ),
                    onPressed: () => widget.onSubmitted!(controller.text),
                    icon: const Icon(
                      Icons.arrow_forward_rounded,
                      size: AppSizes.icon,
                    ),
                  ),
          ),
        ),
      ),
      optionsViewBuilder: (context, onSelected, options) => Align(
        alignment: Alignment.topLeft,
        child: Material(
          elevation: 6,
          color: AppColors.surface,
          borderRadius: BorderRadius.circular(AppRadius.lg),
          clipBehavior: Clip.antiAlias,
          child: ConstrainedBox(
            constraints: BoxConstraints(
              maxHeight: 280,
              maxWidth: constraints.maxWidth,
            ),
            child: ListView(
              padding: const EdgeInsets.symmetric(vertical: 4),
              shrinkWrap: true,
              children: [
                for (final option in options)
                  ListTile(
                    dense: true,
                    title: Text(option),
                    onTap: () => onSelected(option),
                  ),
              ],
            ),
          ),
        ),
      ),
    ),
  );
}
