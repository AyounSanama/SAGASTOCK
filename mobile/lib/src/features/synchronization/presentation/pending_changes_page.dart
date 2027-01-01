import 'dart:async';
import 'dart:convert';

import '../../../core/localization/material.dart';

import '../../../core/database/app_database.dart';
import '../../../core/sync/offline_operation_service.dart';
import '../../../core/sync/sync_bootstrap.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/app_banner_bar.dart';
import '../../auth/data/auth_service.dart';

/// Écran « Synchronisation » (règles H-3 et H-6, validées le 22/12/2026).
///
/// Montre tout ce qui a été fait sans internet et attend d'être envoyé :
/// en attente, en cours d'envoi, ou « À corriger » quand le serveur a refusé
/// (par exemple un code déjà pris). Rien n'est perdu : on corrige et on
/// renvoie, ou on abandonne volontairement.
class PendingChangesPage extends StatefulWidget {
  const PendingChangesPage({
    super.key,
    this.database,
    this.ownerUserId,
    this.tellServer,
  });

  /// Pour les essais : une base et une personne données à l'avance.
  final AppDatabase? database;
  final String? ownerUserId;

  /// Dit au serveur qu'un envoi refusé est abandonné (remplacé dans les essais).
  final Future<void> Function(OfflineOperation operation)? tellServer;

  @override
  State<PendingChangesPage> createState() => _PendingChangesPageState();
}

/// Ce que l'écran retient pendant qu'on s'en sert.
class _PendingChangesPageState extends State<PendingChangesPage> {
  late final AppDatabase _database = widget.database ?? AppDatabase.shared;
  String? _owner;
  bool _sending = false;

  @override
  void initState() {
    super.initState();
    _findOwner();
  }

  /// Retrouve la personne connectée : la file d'attente est la sienne.
  Future<void> _findOwner() async {
    final owner =
        widget.ownerUserId ??
        SyncBootstrap.ownerUserId ??
        '${(await AuthService().cachedUser())?['id'] ?? ''}';
    if (mounted) setState(() => _owner = owner);
  }

  /// Envoie tout de suite, puis dit simplement ce qui s'est passé.
  Future<void> _sendNow() async {
    setState(() => _sending = true);
    final report = await SyncBootstrap.syncNow(force: true);
    if (!mounted) return;
    setState(() => _sending = false);
    final text = report.processed == 0
        ? 'Rien n’est parti : pas d’internet, ou rien de prêt à envoyer.'
        : report.postponed > 0
        ? '${report.succeeded} envoyé(s). Le serveur ne répond pas : le reste repartira tout seul, rien n’est perdu.'
        : report.failed == 0
        ? '${report.succeeded} changement(s) envoyé(s).'
        : '${report.succeeded} envoyé(s), ${report.failed} à corriger.';
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text)));
  }

  @override
  Widget build(BuildContext context) {
    final owner = _owner;
    return Scaffold(
      appBar: const AppBannerBar(
        title: 'Synchronisation',
        subtitle: 'Ce qui attend d’être envoyé au serveur',
      ),
      body: owner == null || owner.isEmpty
          ? const Center(child: CircularProgressIndicator())
          : StreamBuilder<List<OfflineOperation>>(
              stream: _database.watchOperations(owner),
              builder: (context, snapshot) {
                final operations = snapshot.data ?? const <OfflineOperation>[];
                final blocked = operations.where(isBlocked).length;
                final waiting = operations.length - blocked;
                return ListView(
                  padding: const EdgeInsets.all(16),
                  children: [
                    _Summary(waiting: waiting, blocked: blocked),
                    const SizedBox(height: 12),
                    FilledButton.icon(
                      onPressed: _sending || operations.isEmpty
                          ? null
                          : _sendNow,
                      icon: const Icon(Icons.sync_rounded),
                      label: Text(
                        _sending ? 'Envoi…' : 'Synchroniser maintenant',
                      ),
                    ),
                    const SizedBox(height: 16),
                    if (operations.isEmpty)
                      const _AllSent()
                    else
                      for (final operation in operations)
                        _OperationCard(
                          operation: operation,
                          onFix: () => _fix(operation),
                          onRetry: () => _retry(operation),
                          onDiscard: () => _discard(operation),
                        ),
                  ],
                );
              },
            ),
    );
  }

  /// Renvoie sans rien changer (par exemple après un souci passager).
  Future<void> _retry(OfflineOperation operation) async {
    await _database.retryOperation(operation.operationId);
    await _sendNow();
  }

  /// H-3 : corrige les cases refusées par le serveur, puis renvoie.
  Future<void> _fix(OfflineOperation operation) async {
    final payload = (jsonDecode(operation.payloadJson) as Map)
        .cast<String, dynamic>();
    final fields = fixableFields(operation);
    final controllers = {
      for (final field in fields)
        field: TextEditingController(text: '${readField(payload, field)}'),
    };
    final saved = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Corriger et renvoyer'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final message in serverMessages(operation)) ...[
                Text(message, style: TextStyle(color: AppTheme.danger)),
                const SizedBox(height: 6),
              ],
              for (final field in fields) ...[
                const SizedBox(height: 10),
                TextField(
                  controller: controllers[field],
                  decoration: InputDecoration(labelText: fieldLabel(field)),
                ),
              ],
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: const Text('Annuler'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: const Text('Renvoyer'),
          ),
        ],
      ),
    );
    final values = {
      for (final entry in controllers.entries)
        entry.key: entry.value.text.trim(),
    };
    // La fenêtre s'efface encore un instant : on libère les cases après.
    Future<void>.delayed(const Duration(milliseconds: 400), () {
      for (final controller in controllers.values) {
        controller.dispose();
      }
    });
    if (saved != true) return;
    for (final entry in values.entries) {
      writeField(payload, entry.key, entry.value);
    }
    await _database.retryOperation(operation.operationId, payload: payload);
    await _sendNow();
  }

  /// Abandonne volontairement, après confirmation.
  Future<void> _discard(OfflineOperation operation) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Abandonner ce changement ?'),
        content: const Text(
          'Il ne sera jamais envoyé. Ce qui en dépend est abandonné aussi. Cette action ne peut pas être annulée.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: const Text('Garder'),
          ),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: AppTheme.danger),
            onPressed: () => Navigator.pop(dialogContext, true),
            child: const Text('Abandonner'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    final count = await _database.discardOperation(operation.operationId);
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text('$count changement(s) abandonné(s).')),
    );
    unawaited(
      (widget.tellServer ?? _tellServer)(operation).catchError((Object _) {}),
    );
  }

  /// Le serveur avait gardé ce refus : on lui dit de l'oublier. Sans cela, la
  /// Coordination verrait encore « Échec de synchro ». Sans Internet, cela
  /// attend et part tout seul.
  Future<void> _tellServer(OfflineOperation operation) async {
    await OfflineOperationService(database: _database).execute(
      method: 'DELETE',
      endpoint: '/auth/refused/${operation.idempotencyKey}',
      payload: const {},
      entityType: 'refused',
    );
  }
}

/// Refusée par le serveur : il faut que quelqu'un s'en occupe.
bool isBlocked(OfflineOperation operation) =>
    operation.status == 'failed' || operation.status == 'conflict';

/// Ce que l'action fait, en mots simples : « Création — Compte ».
String operationTitle(OfflineOperation operation) {
  final endpoint = operation.endpoint;
  if (operation.entityType == 'refused') return 'Abandon d’un envoi refusé';
  // Le dernier morceau de l'adresse dit souvent ce qu'on fait (« validate »…).
  final last = endpoint.split('/').last;
  final action = endpoint.contains('reset-password')
      ? 'Nouveau mot de passe'
      : endpoint.contains('/restore')
      ? 'Restauration'
      : switch (last) {
              'validate' => 'Validation',
              'refuse' => 'Refus',
              'suspend' => 'Suspension',
              'reactivate' => 'Réactivation',
              'unlock' => 'Déblocage',
              'publish' => 'Mise en service',
              'submit' => 'Envoi pour validation',
              'start' => 'Démarrage',
              'reopen' => 'Correction',
              'count' => 'Comptage',
              'return' => 'Retour de boîtes',
              'complete' => 'Complément',
              'decision' => 'Décision',
              'prepare' => 'Préparation',
              'release' => 'Libération',
              'compensate' => 'Annulation',
              _ => null,
            } ??
            switch (operation.method) {
              'POST' => 'Création',
              'PUT' || 'PATCH' => 'Modification',
              'DELETE' => 'Archivage',
              _ => 'Changement',
            };
  final thing = switch (operation.entityType.split('.').first) {
    'users' => 'Compte',
    'projects' => 'Projet',
    'facilities' || 'health_facilities' => 'Formation sanitaire',
    'sites' || 'dispensing_sites' => 'Point de dispensation',
    'products' => 'Produit',
    'missions' => 'Coordination',
    'donors' => 'Bailleur',
    'programs' => 'Programme',
    'receipts' => 'Réception',
    'inventories' => 'Inventaire',
    'orders' => 'Commande',
    'dispensations' => 'Dispensation',
    'prescriptions' => 'Ordonnance',
    'patients' => 'Patient',
    // Le volet clinique range patients, ordonnances et remises ensemble :
    // l'adresse d'envoi dit de quoi il s'agit (avant : « clinical »).
    'clinical' => switch (operation.endpoint.split('/').last) {
      'patients' || 'complete' => 'Patient',
      'prescriptions' => 'Ordonnance',
      _ => 'Dispensation',
    },
    'stocks' || 'stock_movements' => 'Stock',
    'catalog' => 'Catalogue',
    'organizations' => 'Organisation',
    'medical_configuration' => 'Configuration médicale',
    'configuration' => 'Parcours de configuration',
    'preferences' => 'Préférence',
    'rights' => 'Droit',
    'account' => 'Compte',
    'project' => 'Financement du projet',
    // Les décisions de la Coordination : une FOSA ou un compte.
    'coordination' =>
      operation.endpoint.contains('/accounts/') ? 'Compte' : 'FOSA',
    // Les lots gardés par filtre (« offline_batches_<organisation>_… »).
    final other when other.startsWith('offline_batches') => 'Lot',
    final other => other,
  };
  return '$action — $thing';
}

/// Le nom de la fiche, pour la reconnaître dans la liste.
String operationSubject(OfflineOperation operation) {
  final payload = jsonDecode(operation.payloadJson);
  if (payload is! Map) return '';
  final name = payload['name'] ?? payload['code'] ?? payload['email'];
  final code = payload['code'];
  if (name == null) return '';
  return code != null && code != name ? '$name · $code' : '$name';
}

/// Les messages du serveur, en phrases (jamais le JSON brut).
List<String> serverMessages(OfflineOperation operation) {
  final raw = operation.lastError;
  if (raw == null || raw.isEmpty) return const [];
  try {
    final data = jsonDecode(raw);
    if (data is Map) {
      final errors = data['errors'];
      if (errors is Map && errors.isNotEmpty) {
        return [
          for (final value in errors.values)
            if (value is List) ...value.map((item) => '$item') else '$value',
        ];
      }
      if (data['message'] != null) return ['${data['message']}'];
    }
  } on FormatException {
    // Pas du JSON : un message court suffit.
  }
  if (operation.status == 'conflict') {
    return const ['Déjà traité par quelqu’un d’autre.'];
  }
  return [raw.length > 140 ? '${raw.substring(0, 140)}…' : raw];
}

/// Les cases refusées que l'on peut corriger ici : du texte, jamais un mot
/// de passe ni son empreinte.
List<String> fixableFields(OfflineOperation operation) {
  final raw = operation.lastError;
  if (raw == null) return const [];
  try {
    final data = jsonDecode(raw);
    final errors = data is Map ? data['errors'] : null;
    if (errors is! Map) return const [];
    final payload = jsonDecode(operation.payloadJson);
    if (payload is! Map) return const [];
    return [
      for (final key in errors.keys.map((key) => '$key'))
        if (!key.contains('password') &&
            readField(payload.cast<String, dynamic>(), key) is String)
          key,
    ];
  } on FormatException {
    return const [];
  }
}

/// Lit une case, même rangée dans une autre (« admin.email »).
Object? readField(Map<String, dynamic> payload, String field) {
  Object? value = payload;
  for (final part in field.split('.')) {
    if (value is! Map) return null;
    value = value[part];
  }
  return value;
}

/// Écrit une case, même rangée dans une autre (« admin.email »).
void writeField(Map<String, dynamic> payload, String field, String value) {
  final parts = field.split('.');
  Map<dynamic, dynamic> target = payload;
  for (final part in parts.take(parts.length - 1)) {
    final next = target[part];
    if (next is! Map) return;
    target = next;
  }
  target[parts.last] = value;
}

/// Le nom d'une case, en français.
String fieldLabel(String field) => switch (field.split('.').last) {
  'code' => 'Code',
  'name' => 'Nom',
  'email' => 'Adresse e-mail',
  'username' => 'Identifiant',
  'phone' => 'Téléphone',
  'address' => 'Adresse',
  'first_name' => 'Prénom',
  'last_name' => 'Nom de famille',
  final other => other,
};

/// Les deux chiffres du haut : en attente, à corriger.
class _Summary extends StatelessWidget {
  const _Summary({required this.waiting, required this.blocked});

  final int waiting;
  final int blocked;

  @override
  Widget build(BuildContext context) => Row(
    children: [
      Expanded(
        child: _Count(
          label: 'En attente',
          value: waiting,
          color: AppTheme.blue,
        ),
      ),
      const SizedBox(width: 12),
      Expanded(
        child: _Count(
          label: 'À corriger',
          value: blocked,
          color: blocked == 0 ? AppTheme.gray : AppTheme.danger,
        ),
      ),
    ],
  );
}

/// Un chiffre dans une carte.
class _Count extends StatelessWidget {
  const _Count({required this.label, required this.value, required this.color});

  final String label;
  final int value;
  final Color color;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: TextStyle(color: AppTheme.muted)),
          const SizedBox(height: 6),
          Text(
            '$value',
            style: TextStyle(
              fontSize: 28,
              fontWeight: FontWeight.w800,
              color: color,
            ),
          ),
        ],
      ),
    ),
  );
}

/// Rien n'attend : tout est sur le serveur.
class _AllSent extends StatelessWidget {
  const _AllSent();

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        children: [
          Icon(Icons.cloud_done_outlined, size: 40, color: AppTheme.green),
          const SizedBox(height: 10),
          const Text(
            'Tout est envoyé',
            style: TextStyle(fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: 4),
          Text(
            'Aucun changement n’attend sur ce téléphone.',
            style: TextStyle(color: AppTheme.muted),
          ),
        ],
      ),
    ),
  );
}

/// Une action de la file : ce qu'elle fait, son état, et quoi faire.
class _OperationCard extends StatelessWidget {
  const _OperationCard({
    required this.operation,
    required this.onFix,
    required this.onRetry,
    required this.onDiscard,
  });

  final OfflineOperation operation;
  final VoidCallback onFix;
  final VoidCallback onRetry;
  final VoidCallback onDiscard;

  @override
  Widget build(BuildContext context) {
    final blocked = isBlocked(operation);
    final subject = operationSubject(operation);
    final (label, color) = switch (operation.status) {
      'syncing' => ('Envoi…', AppTheme.blue),
      'failed' || 'conflict' => ('À corriger', AppTheme.danger),
      _ =>
        operation.dependencyOperationId != null
            ? ('Attend une autre action', AppTheme.gray)
            : ('En attente', AppTheme.orange),
    };
    final created = operation.createdAt.toLocal();
    String two(int value) => value.toString().padLeft(2, '0');
    final when =
        '${two(created.day)}/${two(created.month)} à ${two(created.hour)}h${two(created.minute)}';
    final messages = blocked ? serverMessages(operation) : const <String>[];
    final canFix = blocked && fixableFields(operation).isNotEmpty;
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    operationTitle(operation),
                    style: const TextStyle(fontWeight: FontWeight.w700),
                  ),
                ),
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 10,
                    vertical: 4,
                  ),
                  decoration: BoxDecoration(
                    color: color.withValues(alpha: .1),
                    borderRadius: BorderRadius.circular(20),
                  ),
                  child: Text(
                    label,
                    style: TextStyle(
                      color: color,
                      fontWeight: FontWeight.w700,
                      fontSize: 12,
                    ),
                  ),
                ),
              ],
            ),
            if (subject.isNotEmpty) ...[
              const SizedBox(height: 4),
              Text(subject),
            ],
            const SizedBox(height: 4),
            Text(
              'Fait le $when',
              style: TextStyle(color: AppTheme.muted, fontSize: 12),
            ),
            for (final message in messages) ...[
              const SizedBox(height: 8),
              Text(message, style: TextStyle(color: AppTheme.danger)),
            ],
            if (blocked) ...[
              const SizedBox(height: 10),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  if (canFix)
                    FilledButton.tonal(
                      onPressed: onFix,
                      child: const Text('Corriger'),
                    ),
                  OutlinedButton(
                    onPressed: onRetry,
                    child: const Text('Renvoyer'),
                  ),
                  TextButton(
                    onPressed: onDiscard,
                    style: TextButton.styleFrom(
                      foregroundColor: AppTheme.danger,
                    ),
                    child: const Text('Abandonner'),
                  ),
                ],
              ),
            ],
          ],
        ),
      ),
    );
  }
}
