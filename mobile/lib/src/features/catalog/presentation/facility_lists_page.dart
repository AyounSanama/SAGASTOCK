// « Par FOSA » : la Coordination retire un article de la Liste standard pour
// une seule FOSA. Les autres FOSA du projet ne changent pas.
import 'dart:async';

import 'package:dio/dio.dart';

import '../../../core/localization/app_texts.dart';
import '../../../core/localization/material.dart';
import '../../../core/network/form_error.dart';
import '../../../core/security/account_fields.dart';
import '../../../core/security/form_fields.dart';
import '../../../core/sync/pending_sync_message.dart';
import '../../../core/sync/refresh_after_sync.dart';
import '../../../core/text/plain_text.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_badge.dart';
import '../../../core/widgets/app_banner_bar.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../../../core/widgets/app_search_field.dart';
import '../../dispensations/presentation/clinical_supply_page.dart'
    show FormBody;
import '../../stocks/presentation/stocks_page.dart' show frenchQuantity;
import '../data/catalog_service.dart';
import '../data/facility_list.dart';

/// Les FOSA d'un projet, et combien d'articles sont retirés pour chacune.
class FacilityListsPage extends StatefulWidget {
  const FacilityListsPage({
    super.key,
    required this.service,
    required this.projectId,
    required this.canManage,
    this.organizationId,
  });

  final CatalogService service;
  final String projectId;
  final String? organizationId;

  /// Seule la Coordination change la liste. Les autres la lisent.
  final bool canManage;

  @override
  State<FacilityListsPage> createState() => _FacilityListsPageState();
}

/// Ce que « FacilityListsPage » retient pendant qu'on s'en sert.
class _FacilityListsPageState extends State<FacilityListsPage>
    with RefreshAfterSync {
  Map<String, dynamic>? _data;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    refreshAfterSync(widget.service.waiting(), _load);
    unawaited(_load());
  }

  /// Charge ce que l'écran doit montrer. Sans Internet : la dernière copie.
  Future<void> _load() async {
    try {
      final data = await widget.service.projectStandardList(
        widget.projectId,
        organizationId: widget.organizationId,
      );
      if (mounted) {
        setState(() {
          _data = data;
          _failed = false;
        });
      }
    } catch (_) {
      if (mounted) setState(() => _failed = _data == null);
    }
  }

  /// Ouvre la liste d'une FOSA.
  Future<void> _open(Map<String, dynamic> facility) async {
    await Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => FacilityListPage(
          service: widget.service,
          projectId: widget.projectId,
          organizationId: widget.organizationId,
          canManage: widget.canManage,
          facility: facility,
          products: publishedProducts(_data!),
        ),
      ),
    );
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final data = _data;
    final facilities = data == null
        ? const <Map<String, dynamic>>[]
        : listFacilities(data);
    final empty = data != null && publishedProducts(data).isEmpty;
    return Scaffold(
      appBar: AppBannerBar(
        overline: '${(data?['project'] as Map?)?['name'] ?? ''}',
        title: 'Liste standard par FOSA',
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            if (_failed) ...[
              const Text('Impossible de charger les données.'),
              TextButton(onPressed: _load, child: const Text('Réessayer')),
            ] else if (data == null)
              const Center(child: CircularProgressIndicator())
            else if (empty)
              const Text(
                'Aucune liste standard n’est encore publiée pour ce projet.',
              )
            else if (facilities.isEmpty)
              const Text('Aucune FOSA dans ce projet.')
            else ...[
              Text(
                'Chaque FOSA utilise la liste du projet. Un article peut être retiré pour une seule FOSA.',
                style: TextStyle(color: AppColors.textMuted),
              ),
              const SizedBox(height: 12),
              for (final facility in facilities)
                Card(
                  margin: const EdgeInsets.only(bottom: 10),
                  clipBehavior: Clip.antiAlias,
                  child: ListTile(
                    onTap: () => _open(facility),
                    title: Text(
                      '${facility['name']}',
                      style: const TextStyle(fontWeight: FontWeight.w700),
                    ),
                    subtitle: Padding(
                      padding: const EdgeInsets.only(top: 6),
                      child: Wrap(
                        spacing: 8,
                        runSpacing: 6,
                        children: [
                          if (removedItems(facility).isEmpty)
                            const Text('Toute la liste')
                          else
                            AppBadge(
                              label:
                                  '${removedItems(facility).length} article(s) retiré(s)',
                              variant: AppBadgeVariant.warning,
                            ),
                          if (facility['pending'] == true)
                            const AppBadge(label: 'En attente'),
                        ],
                      ),
                    ),
                    trailing: const Icon(Icons.chevron_right),
                  ),
                ),
            ],
          ],
        ),
      ),
    );
  }
}

/// La liste d'une FOSA : on décoche ce qu'elle ne doit pas utiliser.
class FacilityListPage extends StatefulWidget {
  const FacilityListPage({
    super.key,
    required this.service,
    required this.projectId,
    required this.canManage,
    required this.facility,
    required this.products,
    this.organizationId,
  });

  final CatalogService service;
  final String projectId;
  final String? organizationId;
  final bool canManage;
  final Map<String, dynamic> facility;
  final List<Map<String, dynamic>> products;

  @override
  State<FacilityListPage> createState() => _FacilityListPageState();
}

/// Ce que « FacilityListPage » retient pendant qu'on s'en sert.
class _FacilityListPageState extends State<FacilityListPage> {
  final _search = TextEditingController();
  late final _before = {
    for (final item in removedItems(widget.facility))
      '${item['product_id']}': item,
  };

  /// Les articles décochés en ce moment.
  late final _off = {..._before.keys};
  var _done = false;

  List<String> get _remove =>
      _off.where((id) => !_before.containsKey(id)).toList();
  List<String> get _restore =>
      _before.keys.where((id) => !_off.contains(id)).toList();
  bool get _dirty => !_done && (_remove.isNotEmpty || _restore.isNotEmpty);

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  /// Les produits cherchés, avec ou sans accents, les plus proches en premier.
  List<Map<String, dynamic>> get _shown => bestMatches(
    widget.products,
    _search.text,
    (product) =>
        '${product['name']} ${product['strength'] ?? ''} ${product['code'] ?? ''}',
  );

  /// Demande le motif, enregistre, puis revient aux FOSA.
  Future<void> _save() async {
    final sent = await showAppFormSheet<bool>(
      context: context,
      title: 'Enregistrer la liste',
      description:
          '${_remove.length} article(s) à retirer, ${_restore.length} à remettre.',
      builder: (_) => _ReasonForm(
        send: (reason) => widget.service.adjustFacility(
          projectId: widget.projectId,
          organizationId: widget.organizationId,
          facility: widget.facility,
          remove: _remove,
          restore: _restore,
          reason: reason,
        ),
      ),
    );
    if (sent == null || !mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          sent ? 'Liste de la FOSA enregistrée.' : pendingSyncMessage,
        ),
      ),
    );
    _close();
  }

  /// Demande avant de perdre les cases changées.
  Future<void> _askToLeave() async {
    final leave = await showDialog<bool>(
      context: context,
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
    if (leave == true) _close();
  }

  /// Revient aux FOSA, une fois la garde levée.
  void _close() {
    if (!mounted) return;
    setState(() => _done = true);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) Navigator.of(context).pop();
    });
  }

  /// Une ligne : la case, le nom, le motif s'il est retiré, le reste en stock.
  Widget _row(Map<String, dynamic> product) {
    final id = '${product['id']}';
    final left = stockLeft(widget.facility, id);
    final notes = [
      if ('${product['code'] ?? ''}'.isNotEmpty) '${product['code']}',
      if (_before[id] != null) tr('Motif : ${_before[id]!['reason']}'),
      if (left > 0) tr('En stock : ${frenchQuantity(left)}'),
    ];
    return CheckboxListTile(
      key: ValueKey('facility-product-$id'),
      value: !_off.contains(id),
      controlAffinity: ListTileControlAffinity.leading,
      title: Text(
        [product['name'], product['strength']].whereType<String>().join(' '),
        style: const TextStyle(fontWeight: FontWeight.w600),
      ),
      subtitle: notes.isEmpty ? null : Text(notes.join('\n')),
      onChanged: widget.canManage
          ? (checked) =>
                setState(() => checked == true ? _off.remove(id) : _off.add(id))
          : null,
    );
  }

  @override
  Widget build(BuildContext context) {
    final shown = _shown;
    return PopScope(
      canPop: !_dirty,
      onPopInvokedWithResult: (left, _) => left ? null : _askToLeave(),
      child: Scaffold(
        appBar: AppBannerBar(
          overline: 'Liste standard',
          title: '${widget.facility['name']}',
        ),
        body: ListView.builder(
          padding: const EdgeInsets.symmetric(vertical: 12),
          itemCount: shown.length + 1,
          itemBuilder: (_, index) => index > 0
              ? _row(shown[index - 1])
              : Padding(
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      if (widget.canManage) ...[
                        Text(
                          'Décochez ce que cette FOSA ne doit pas utiliser. Ce qui reste en stock peut encore être donné, mais elle n’en reçoit plus.',
                          style: TextStyle(color: AppColors.textMuted),
                        ),
                        const SizedBox(height: 12),
                      ],
                      AppSearchField(
                        controller: _search,
                        hint: 'Nom ou code',
                        options: () =>
                            widget.products.map((p) => '${p['name']}'),
                        onChanged: (_) => setState(() {}),
                        onSubmitted: (_) => setState(() {}),
                      ),
                      if (shown.isEmpty)
                        const Padding(
                          padding: EdgeInsets.only(top: 16),
                          child: Text('Aucun résultat pour cette recherche.'),
                        ),
                    ],
                  ),
                ),
        ),
        bottomNavigationBar: !widget.canManage
            ? null
            : SafeArea(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Text(
                        '${_remove.length} article(s) à retirer, ${_restore.length} à remettre.',
                        textAlign: TextAlign.center,
                      ),
                      const SizedBox(height: 8),
                      AppButton.save(onPressed: _dirty ? _save : null),
                    ],
                  ),
                ),
              ),
      ),
    );
  }
}

/// Le motif, obligatoire. L'envoi se fait ici : un refus garde la phrase écrite.
class _ReasonForm extends StatefulWidget {
  const _ReasonForm({required this.send});
  final Future<bool> Function(String reason) send;

  @override
  State<_ReasonForm> createState() => _ReasonFormState();
}

/// Ce que « _ReasonForm » retient pendant qu'on s'en sert.
class _ReasonFormState extends State<_ReasonForm> {
  final _key = GlobalKey<FormState>();
  final _reason = TextEditingController();
  String? _error;
  var _sending = false;

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  /// Envoie une seule fois, même si on touche deux fois le bouton.
  Future<void> _submit() async {
    if (_sending || !_key.currentState!.validate()) return;
    _sending = true;
    try {
      final sent = await widget.send(AccountFields.tidy(_reason.text));
      if (mounted) Navigator.pop(context, sent);
    } on DioException catch (error) {
      if (mounted) {
        setState(
          () => _error = formErrorMessage(
            error,
            fallback: 'Enregistrement impossible. Vérifiez les informations.',
          ),
        );
      }
    } finally {
      _sending = false;
    }
  }

  @override
  Widget build(BuildContext context) => FormBody(
    keyForm: _key,
    message: _error,
    onSave: _submit,
    children: [
      TextFormField(
        key: const ValueKey('facility-reason'),
        controller: _reason,
        minLines: 2,
        maxLines: 4,
        decoration: const InputDecoration(
          labelText: 'Motif *',
          prefixIcon: Icon(Icons.notes),
        ),
        validator: FormFields.reason,
      ),
    ],
  );
}

/// Les articles retirés pour une FOSA, à lire seulement.
class RemovedItemsCard extends StatelessWidget {
  const RemovedItemsCard({super.key, required this.facility});
  final Map<String, dynamic> facility;

  @override
  Widget build(BuildContext context) => Card(
    margin: const EdgeInsets.only(bottom: 16),
    child: Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Articles retirés pour cette FOSA',
            style: Theme.of(context).textTheme.titleMedium,
          ),
          Text('${facility['name']}'),
          const SizedBox(height: 4),
          Text(
            'La Coordination les a retirés. Ce qui reste en stock peut être donné, mais la FOSA n’en reçoit plus.',
            style: TextStyle(color: AppColors.textMuted),
          ),
          for (final item in removedItems(facility)) ...[
            const Divider(height: 24),
            Text(
              '${item['name']}',
              style: const TextStyle(fontWeight: FontWeight.w700),
            ),
            Text('Motif : ${item['reason']}'),
            if (stockLeft(facility, item['product_id']) > 0)
              Text(
                'En stock : ${frenchQuantity(stockLeft(facility, item['product_id']))}',
              ),
          ],
        ],
      ),
    ),
  );
}
