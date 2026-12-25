import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'src/app.dart';
import 'src/core/routing/app_router.dart';
import 'src/core/access/application_access.dart';
import 'src/core/database/app_database.dart';
import 'src/features/auth/data/auth_service.dart';
import 'src/core/connectivity/server_status.dart';
import 'src/core/sync/sync_bootstrap.dart';
import 'src/core/localization/app_locale.dart';
import 'src/core/theme/app_appearance.dart';

/// Le tout début : l'application s'allume ici.
Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  // Android conserve l'écran natif tant que le premier frame Flutter n'est
  // pas rendu. Une lecture du stockage sécurisé ne doit donc jamais pouvoir
  // bloquer indéfiniment le lancement de l'application.
  final initialLocation = await _resolveInitialLocation().timeout(
    const Duration(seconds: 3),
    onTimeout: () => '/login',
  );
  final router = createAppRouter(initialLocation: initialLocation);
  runApp(ProviderScope(child: SagaStockApp(router: router)));
  if (!kIsWeb) unawaited(AppDatabase.shared.warmUp());
  // Lot R1 : le téléphone voit tout seul quand le serveur part ou revient.
  if (!kIsWeb) ServerStatus.shared.start();
  unawaited(SyncBootstrap.startForCachedSession());
}

/// Choisit la première page : connexion ou accueil.
Future<String> _resolveInitialLocation() async {
  await AppLocale.restore();
  await AppAppearance.restore();
  try {
    final service = AuthService();
    final hasSession = await service.hasSession();
    if (!hasSession) return '/login';
    final user = await service.cachedUser();
    AppLocale.apply('${user?['preferred_locale'] ?? 'fr'}');
    if (user?['theme_preference'] != null) {
      AppAppearance.apply('${user!['theme_preference']}');
    }
    return ApplicationAccess.landingPath(user);
  } catch (_) {
    return '/login';
  }
}
