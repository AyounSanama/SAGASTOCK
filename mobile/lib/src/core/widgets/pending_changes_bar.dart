import 'package:flutter/foundation.dart';
import '../localization/material.dart';
import 'package:go_router/go_router.dart';

import '../../features/auth/data/auth_service.dart';
import '../database/app_database.dart';
import '../sync/sync_bootstrap.dart';
import '../theme/app_theme.dart';

/// Règle H-6 : un bandeau, sur tous les écrans, dit combien de changements
/// attendent l'envoi et combien sont « À corriger ». Il disparaît quand
/// tout est envoyé. Un appui ouvre l'écran Synchronisation.
class PendingChangesBar extends StatefulWidget {
  const PendingChangesBar({super.key, this.database, this.ownerUserId});

  /// Pour les essais : une base et une personne données à l'avance.
  final AppDatabase? database;
  final String? ownerUserId;

  @override
  State<PendingChangesBar> createState() => _PendingChangesBarState();
}

/// Ce que le bandeau retient.
class _PendingChangesBarState extends State<PendingChangesBar> {
  String? _owner;

  @override
  void initState() {
    super.initState();
    _findOwner();
  }

  /// Retrouve la personne connectée.
  Future<void> _findOwner() async {
    final owner =
        widget.ownerUserId ??
        SyncBootstrap.ownerUserId ??
        '${(await AuthService().cachedUser())?['id'] ?? ''}';
    if (mounted) setState(() => _owner = owner);
  }

  @override
  Widget build(BuildContext context) {
    final owner = _owner;
    // Pas de file d'attente sur le site web, ni sans personne connectée.
    if (kIsWeb && widget.database == null) return const SizedBox.shrink();
    if (owner == null || owner.isEmpty) return const SizedBox.shrink();
    return StreamBuilder<List<OfflineOperation>>(
      stream: (widget.database ?? AppDatabase.shared).watchOperations(owner),
      builder: (context, snapshot) {
        final operations = snapshot.data ?? const <OfflineOperation>[];
        if (operations.isEmpty) return const SizedBox.shrink();
        final blocked = operations
            .where(
              (item) => item.status == 'failed' || item.status == 'conflict',
            )
            .length;
        final waiting = operations.length - blocked;
        final color = blocked > 0 ? AppTheme.danger : AppTheme.orange;
        final parts = [
          if (waiting > 0)
            waiting == 1
                ? '1 changement attend l’envoi'
                : '$waiting changements attendent l’envoi',
          if (blocked > 0) '$blocked à corriger',
        ];
        return Material(
          color: color.withValues(alpha: .1),
          child: InkWell(
            key: const ValueKey('pending-changes-bar'),
            onTap: () => context.push('/synchronization'),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
              child: Row(
                children: [
                  Icon(
                    blocked > 0
                        ? Icons.error_outline_rounded
                        : Icons.cloud_upload_outlined,
                    size: 18,
                    color: color,
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      parts.join(' · '),
                      style: TextStyle(
                        color: color,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                  Text(
                    'Voir',
                    style: TextStyle(color: color, fontWeight: FontWeight.w700),
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}
