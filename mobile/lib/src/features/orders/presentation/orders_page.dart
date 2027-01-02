import 'package:dio/dio.dart';
import '../../../core/localization/material.dart';

import '../../../core/data/never_loaded.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_form_sheet.dart';
import '../data/order_service.dart';
import '../../../core/access/application_access.dart';
import '../../auth/data/auth_service.dart';
import '../../../core/widgets/app_pagination.dart';
import '../../../core/widgets/app_select_field.dart';
import '../../../core/localization/app_texts.dart';

/// La page des commandes.
class OrdersPage extends StatefulWidget {
  const OrdersPage({super.key});
  @override
  State<OrdersPage> createState() => _OrdersPageState();
}

/// Ce que « OrdersPage » retient pendant qu'on s'en sert.
class _OrdersPageState extends State<OrdersPage> {
  final service = OrderService();
  bool loading = true;

  /// Vrai si la personne a le droit de créer une commande (comme sur le site).
  bool canManage = false;
  String? organizationId;
  List<Map<String, dynamic>> organizations = [], orders = [];
  Map<String, dynamic> options = {};
  int pending = 0;
  @override
  void initState() {
    super.initState();
    _load();
  }

  /// Charge ce que l'écran doit montrer.
  Future<void> _load() async {
    setState(() => loading = true);
    try {
      canManage = ApplicationAccess.allows(
        await AuthService().cachedUser(),
        'orders.manage',
      );
      organizations = await service.organizations();
      organizationId ??= organizations.firstOrNull?['id']?.toString();
      if (organizationId != null) {
        final values = await Future.wait([
          service.orders(organizationId!),
          service.options(organizationId!),
          service.pendingCount(),
        ]);
        orders = values[0] as List<Map<String, dynamic>>;
        options = values[1] as Map<String, dynamic>;
        pending = values[2] as int;
      }
    } on DioException catch (error) {
      _message(
        orderErrorMessage(error, 'Chargement des commandes impossible.'),
      );
    } catch (_) {
      _message('Chargement des commandes impossible.');
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  /// Ouvre la création.
  Future<void> _create() async {
    final allSites = (options['sites'] as List? ?? [])
            .cast<Map<String, dynamic>>(),
        sites = (options['sites'] as List? ?? [])
            .cast<Map<String, dynamic>>()
            .where((site) => site['order_proposal_ready'] == true)
            .toList(),
        products = (options['products'] as List? ?? [])
            .cast<Map<String, dynamic>>();
    if (allSites.isEmpty || products.isEmpty) {
      _message('Ajoutez d’abord un point de dispensation et un produit actif.');
      return;
    }
    if (sites.isEmpty) {
      _message(
        'Clôturez et validez d’abord un inventaire pour ce point de dispensation.',
      );
      return;
    }
    final organization = organizationId;
    if (organization == null) return;
    // La fenêtre envoie elle-même : en cas d'erreur, la saisie reste à l'écran.
    final online = await showAppFormSheet<bool>(
      context: context,
      title: 'Nouvelle commande',
      description: 'Saisissez les besoins puis enregistrez le brouillon.',
      builder: (context) => OrderForm(
        sites: sites,
        products: products,
        onSubmit: (data) => service.create(organization, data),
      ),
    );
    if (online == null) return;
    _message(
      online ? 'Commande créée.' : 'Commande enregistrée hors connexion.',
    );
    await _load();
  }

  /// Envoie un brouillon pour validation, après confirmation.
  Future<void> _submit(Map<String, dynamic> order) async {
    final organization = organizationId;
    if (organization == null) return;
    final confirmed = await showAppDialogAsFormSheet<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Envoyer la commande ?'),
        content: Text(
          'La commande ${order['reference']} partira en approbation. '
          'Elle ne pourra plus être modifiée.',
        ),
        actions: [
          AppButton.cancel(
            compact: true,
            onPressed: () => Navigator.pop(context, false),
          ),
          AppButton.validate(
            compact: true,
            label: 'Envoyer',
            onPressed: () => Navigator.pop(context, true),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      final online = await service.submit(organization, '${order['id']}');
      _message(
        online
            ? 'Commande envoyée pour approbation.'
            : 'Envoi enregistré sur le téléphone, il partira au retour du réseau.',
      );
      await _load();
    } on DioException catch (error) {
      _message(orderErrorMessage(error, 'L’envoi de la commande a échoué.'));
    } catch (_) {
      _message('L’envoi de la commande a échoué.');
    }
  }

  /// Une phrase simple, ou un petit message.
  void _message(String text) {
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text)));
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const Text('Commandes'),
      actions: [IconButton(onPressed: _load, icon: const Icon(Icons.sync))],
    ),
    floatingActionButton: canManage
        ? FloatingActionButton(onPressed: _create, child: const Icon(Icons.add))
        : null,
    body: loading
        ? const Center(child: CircularProgressIndicator())
        : RefreshIndicator(
            onRefresh: _load,
            child: ListView(
              // En bas, la place du bouton « + » : il ne cache rien.
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
              children: [
                if (pending > 0)
                  Card(
                    color: AppColors.infoSurface,
                    child: ListTile(
                      leading: Icon(Icons.cloud_off, color: AppColors.infoText),
                      title: Text('$pending opération(s) en attente'),
                      subtitle: const Text(
                        'Synchronisation automatique au retour du réseau.',
                      ),
                    ),
                  ),
                // Une seule organisation : on ne la répète pas (règle du porteur).
                if (organizations.length > 1)
                  AppSelectField<String>(
                    initialValue: organizationId,
                    decoration: const InputDecoration(
                      labelText: 'Organisation',
                    ),
                    items: organizations
                        .map(
                          (o) => DropdownMenuItem(
                            value: o['id'].toString(),
                            child: Text('${o['name']}'),
                          ),
                        )
                        .toList(),
                    onChanged: (v) {
                      organizationId = v;
                      _load();
                    },
                  ),
                const SizedBox(height: 18),
                AppPagedList(
                  name: 'orders-$organizationId',
                  items: orders,
                  builder: (order) {
                    final status = '${order['status']}',
                        site = order['requesting_site'] as Map?;
                    return Card(
                      // Un peu d'air entre deux cartes.
                      margin: const EdgeInsets.only(bottom: 10),
                      child: ListTile(
                        leading: const CircleAvatar(
                          child: Icon(Icons.shopping_cart_outlined),
                        ),
                        title: Text('${order['reference']}'),
                        subtitle: Text(
                          '${site?['name'] ?? 'Site'} · ${_label(status)}',
                        ),
                        trailing: status == 'draft'
                            ? IconButton(
                                icon: const Icon(Icons.send_outlined),
                                tooltip: tr('Envoyer pour approbation'),
                                onPressed: () => _submit(order),
                              )
                            : null,
                      ),
                    );
                  },
                ),
                if (orders.isEmpty)
                  Padding(
                    padding: const EdgeInsets.all(40),
                    child: Center(
                      child: Text(
                        NeverLoaded.text(
                          'offline_orders_$organizationId',
                          'Aucune commande enregistrée.',
                        ),
                        textAlign: TextAlign.center,
                      ),
                    ),
                  ),
              ],
            ),
          ),
  );

  /// Le nom français.
  String _label(String s) =>
      const {
        'draft': 'Brouillon',
        'submitted': 'En approbation',
        'approved': 'Approuvée',
        'rejected': 'Refusée',
        'preparing': 'En préparation',
        'completed': 'Clôturée',
      }[s] ??
      s;
}

/// Lit une quantité écrite par la personne : « 12 », « 2,5 » ou « 2.5 ».
/// Rend null si ce n'est pas un nombre.
double? orderQuantity(String text) =>
    double.tryParse(text.trim().replaceAll(' ', '').replaceAll(',', '.'));

/// Trouve une phrase simple pour une erreur du serveur.
String orderErrorMessage(DioException error, String fallback) {
  final response = error.response;
  if (response == null) return 'Pas d’Internet. Réessayez plus tard.';
  if (response.statusCode == 403) {
    return 'Votre rôle ne permet pas cette action.';
  }
  final data = response.data;
  if (data is Map) {
    final errors = data['errors'];
    if (errors is Map && errors.isNotEmpty) {
      final first = errors.values.first;
      if (first is List && first.isNotEmpty) return '${first.first}';
      if (first is String && first.isNotEmpty) return first;
    }
    final message = data['message'];
    if (message is String && message.isNotEmpty) return message;
  }
  return fallback;
}

/// Ce que le formulaire envoie : rend vrai si c'est parti sur Internet,
/// faux si c'est gardé sur le téléphone.
typedef OrderSubmit = Future<bool> Function(Map<String, dynamic> data);

/// Le formulaire « Nouvelle commande ».
class OrderForm extends StatefulWidget {
  const OrderForm({
    super.key,
    required this.sites,
    required this.products,
    required this.onSubmit,
  });

  final List<Map<String, dynamic>> sites;
  final List<Map<String, dynamic>> products;
  final OrderSubmit onSubmit;

  @override
  State<OrderForm> createState() => _OrderFormState();
}

/// Ce que « OrderForm » retient pendant qu'on s'en sert.
class _OrderFormState extends State<OrderForm> {
  final _key = GlobalKey<FormState>();
  late final TextEditingController _reference;
  final _quantity = TextEditingController();
  String? _site;
  String? _product;
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _reference = TextEditingController(
      text: 'CMD-${DateTime.now().millisecondsSinceEpoch}',
    );
    _site = widget.sites.firstOrNull?['id']?.toString();
    _product = widget.products.firstOrNull?['id']?.toString();
  }

  @override
  void dispose() {
    _reference.dispose();
    _quantity.dispose();
    super.dispose();
  }

  /// Vérifie, puis enregistre. En cas d'erreur, la saisie reste.
  Future<void> _save() async {
    if (!(_key.currentState?.validate() ?? false)) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final online = await widget.onSubmit({
        'reference': _reference.text.trim(),
        'requesting_site_id': _site,
        'priority': 'normal',
        'required_approval_levels': 1,
        'lines': [
          {
            'product_id': _product,
            'requested_quantity': orderQuantity(_quantity.text),
          },
        ],
      });
      if (mounted) Navigator.pop(context, online);
    } on DioException catch (error) {
      if (mounted) {
        setState(
          () => _error = orderErrorMessage(
            error,
            'La commande n’a pas pu être enregistrée.',
          ),
        );
      }
    } catch (_) {
      if (mounted) {
        setState(() => _error = 'La commande n’a pas pu être enregistrée.');
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) => SingleChildScrollView(
    padding: EdgeInsets.fromLTRB(
      20,
      8,
      20,
      MediaQuery.viewInsetsOf(context).bottom + 24,
    ),
    child: Form(
      key: _key,
      onChanged: AppChangesScope.onChanged(context),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          TextFormField(
            controller: _reference,
            decoration: const InputDecoration(labelText: 'Référence'),
            validator: (value) => (value ?? '').trim().isEmpty
                ? tr('Indiquez une référence.')
                : null,
          ),
          const SizedBox(height: 12),
          AppSelectField<String>(
            initialValue: _site,
            decoration: const InputDecoration(labelText: 'Site demandeur'),
            items: widget.sites
                .map(
                  (s) => DropdownMenuItem(
                    value: s['id'].toString(),
                    child: Text('${s['name']}'),
                  ),
                )
                .toList(),
            onChanged: (v) => setState(() => _site = v),
            validator: (value) =>
                value == null ? tr('Choisissez le site demandeur.') : null,
          ),
          const SizedBox(height: 12),
          AppSelectField<String>(
            initialValue: _product,
            decoration: const InputDecoration(labelText: 'Produit'),
            items: widget.products
                .map(
                  (p) => DropdownMenuItem(
                    value: p['id'].toString(),
                    child: Text('${p['name']}'),
                  ),
                )
                .toList(),
            onChanged: (v) => setState(() => _product = v),
            validator: (value) =>
                value == null ? tr('Choisissez un produit.') : null,
          ),
          const SizedBox(height: 12),
          TextFormField(
            controller: _quantity,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            decoration: const InputDecoration(labelText: 'Quantité demandée'),
            validator: (value) {
              final number = orderQuantity(value ?? '');
              return number == null || number <= 0
                  ? tr('Saisissez une quantité supérieure à zéro.')
                  : null;
            },
          ),
          if (_error != null) ...[
            const SizedBox(height: 12),
            Text(
              _error!,
              style: TextStyle(color: Theme.of(context).colorScheme.error),
            ),
          ],
          const SizedBox(height: 18),
          Row(
            children: [
              Expanded(
                child: AppButton.cancel(
                  onPressed: _saving ? null : () => Navigator.pop(context),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: AppButton.save(
                  label: 'Enregistrer',
                  loading: _saving,
                  onPressed: _saving ? null : _save,
                ),
              ),
            ],
          ),
        ],
      ),
    ),
  );
}
