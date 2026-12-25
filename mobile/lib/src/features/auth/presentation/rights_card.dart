import 'dart:async';

import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';

import '../../../core/data/never_loaded.dart';
import '../../../core/localization/app_texts.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/app_select_field.dart';
import '../data/rights_service.dart';

/// La carte des droits : on choisit un endroit (ou un Agent), puis on allume
/// ou on éteint chaque droit. Comme sur le site.
class RightsCard extends StatefulWidget {
  const RightsCard({required this.service, super.key});

  final RightsService service;

  @override
  State<RightsCard> createState() => _RightsCardState();
}

/// Ce que « RightsCard » retient pendant qu'on s'en sert.
class _RightsCardState extends State<RightsCard> {
  Map<String, dynamic>? _panel;
  String? _selected;
  String? _error;

  /// Le bouton en cours d'envoi : un seul à la fois.
  String? _busy;
  StreamSubscription<int>? _waiting;

  @override
  void initState() {
    super.initState();
    _load();
    _watch();
  }

  @override
  void dispose() {
    _waiting?.cancel();
    super.dispose();
  }

  /// Relit les boutons quand la synchronisation a envoyé quelque chose.
  void _watch() {
    int? before;
    _waiting = widget.service.waiting().listen((count) {
      if (before != null && count < before!) _load();
      before = count;
    }, onError: (_) {});
  }

  /// Lit les endroits et leurs boutons.
  Future<void> _load() async {
    try {
      final panel = await widget.service.panel();
      if (!mounted) return;
      setState(() {
        _panel = panel;
        _error = null;
        final places = RightsService.maps(panel['places']);
        if (!places.any((place) => place['id'] == _selected)) {
          // Un seul endroit : inutile de le faire choisir.
          _selected = places.length == 1 ? '${places.first['id']}' : null;
        }
      });
    } catch (_) {
      if (mounted) {
        setState(() => _error = 'Les droits n’ont pas pu être chargés.');
      }
    }
  }

  /// Montre un petit message en bas.
  void _say(String text) => ScaffoldMessenger.of(
    context,
  ).showSnackBar(SnackBar(content: Text(tr(text))));

  /// Touche un bouton. Éteindre demande d'abord si on est sûr.
  Future<void> _press(
    Map<String, dynamic> place,
    Map<String, dynamic> button,
    bool enabled,
  ) async {
    if (!enabled && !await _sure(place, button)) return;
    if (!mounted) return;
    setState(() => _busy = '${button['key']}');
    String message;
    try {
      final sent = await widget.service.press(
        type: '${_panel!['type']}',
        place: place,
        button: button,
        enabled: enabled,
      );
      message = !sent
          ? 'Enregistré sur le téléphone. Envoi à la prochaine synchronisation.'
          : enabled
          ? 'Droit activé.'
          : 'Droit désactivé.';
    } on DioException catch (error) {
      message = RightsService.errorMessage(error);
    } catch (_) {
      message = 'Action refusée. Vérifiez la connexion puis réessayez.';
    }
    await _load();
    if (!mounted) return;
    setState(() => _busy = null);
    _say(message);
  }

  /// Demande si on est sûr, avec le nom du droit et de l'endroit.
  Future<bool> _sure(
    Map<String, dynamic> place,
    Map<String, dynamic> button,
  ) async =>
      await showDialog<bool>(
        context: context,
        builder: (dialog) => AlertDialog(
          title: Text(tr('Désactiver ce droit ?')),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  tr('${button['label']}'),
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
                Text('${place['name']}'),
                const SizedBox(height: 12),
                Text(
                  tr(
                    _panel!['type'] == 'user'
                        ? 'Cette personne perd ce droit tout de suite.'
                        : 'Tous ses comptes perdent ce droit tout de suite.',
                  ),
                ),
                if (button['warning'] != null) ...[
                  const SizedBox(height: 8),
                  Text(tr('${button['warning']}')),
                ],
                const SizedBox(height: 8),
                Text(
                  tr(
                    'Sans Internet, le changement attend la prochaine synchronisation.',
                  ),
                  style: AppTypography.secondary,
                ),
              ],
            ),
          ),
          actions: [
            AppButton.cancel(onPressed: () => Navigator.pop(dialog, false)),
            AppButton.delete(
              label: 'Désactiver',
              icon: Icons.block_rounded,
              onPressed: () => Navigator.pop(dialog, true),
            ),
          ],
        ),
      ) ??
      false;

  @override
  Widget build(BuildContext context) {
    final panel = _panel;
    if (panel == null || panel.isEmpty) {
      return AppCard(title: tr('Droits'), child: _notReady());
    }
    // Le serveur ne donne rien à régler à ce compte.
    if (panel['type'] == null) return const SizedBox.shrink();
    final places = RightsService.maps(panel['places']);
    final place = places.where((item) => item['id'] == _selected).firstOrNull;
    return AppCard(
      title: tr('${panel['title']}'),
      description: tr('${panel['help']}'),
      child: places.isEmpty
          ? Text(tr('${panel['empty']}'))
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                AppSelectField<String>(
                  initialValue: _selected,
                  decoration: InputDecoration(
                    labelText: tr('${panel['choice']}'),
                  ),
                  items: [
                    for (final item in places)
                      DropdownMenuItem(
                        value: '${item['id']}',
                        child: Text(
                          '${item['name']}',
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                  ],
                  onChanged: (value) => setState(() => _selected = value),
                ),
                const SizedBox(height: 12),
                if (place != null)
                  for (final button in RightsService.maps(
                    place['buttons'],
                  )) ...[const Divider(height: 1), _button(place, button)],
              ],
            ),
    );
  }

  /// Une ligne : le droit, son état, qui l'a changé, et l'interrupteur.
  Widget _button(Map<String, dynamic> place, Map<String, dynamic> button) {
    final on = button['on'] == true;
    final blocked = button['blocked'] == true;
    final state = [
      tr(on ? 'Activé' : 'Désactivé'),
      if (button['pending'] == true)
        tr('En attente d’envoi')
      else ...[
        if (button['changed_at'] != null) '${button['changed_at']}',
        if (button['changed_by'] != null) '${button['changed_by']}',
      ],
    ].join(' · ');
    return SwitchListTile(
      contentPadding: EdgeInsets.zero,
      title: Text(
        tr('${button['label']}'),
        style: const TextStyle(fontWeight: FontWeight.w600),
      ),
      subtitle: Text(
        blocked
            ? '$state\n${tr('L’Admin Projet a désactivé ce droit pour toute la FOSA.')}'
            : state,
      ),
      value: on,
      onChanged: blocked || _busy != null
          ? null
          : (value) => _press(place, button, value),
    );
  }

  /// En attente, en panne, ou jamais reçu sur ce téléphone.
  Widget _notReady() {
    if (_error == null && _panel == null) {
      return const Center(child: CircularProgressIndicator());
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(tr(_error ?? NeverLoaded.message)),
        const SizedBox(height: 12),
        AppButton.text(
          label: 'Réessayer',
          icon: Icons.refresh_rounded,
          onPressed: _load,
        ),
      ],
    );
  }
}
