import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:go_router/go_router.dart';

import 'core/database/local_database_gate.dart';
import 'core/localization/app_locale.dart';
import 'core/security/app_lock_gate.dart';
import 'core/theme/app_appearance.dart';
import 'core/theme/app_theme.dart';
import 'core/theme/app_tokens.dart';

/// Toute l'application : ses couleurs, sa langue et ses pages.
class SagaStockApp extends StatefulWidget {
  const SagaStockApp({required this.router, super.key});

  final GoRouter router;

  @override
  State<SagaStockApp> createState() => _SagaStockAppState();
}

/// Ce que « SagaStockApp » retient pendant qu'on s'en sert.
class _SagaStockAppState extends State<SagaStockApp>
    with WidgetsBindingObserver {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    // On écoute les changements d'apparence et de langue.
    AppAppearance.choice.addListener(_redraw);
    AppLocale.current.addListener(_redraw);
    _choosePalette();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    AppAppearance.choice.removeListener(_redraw);
    AppLocale.current.removeListener(_redraw);
    super.dispose();
  }

  /// Le téléphone passe en sombre le soir : l'application suit si on l'a choisi.
  @override
  void didChangePlatformBrightness() => _redraw();

  /// Choisit les couleurs claires ou sombres.
  void _choosePalette() => AppColors.dark = AppAppearance.isDark(
    WidgetsBinding.instance.platformDispatcher.platformBrightness,
  );

  /// Les couleurs et les textes sont lus au moment du dessin :
  /// on redessine donc tous les écrans ouverts, sans rien perdre de la saisie.
  void _redraw() {
    if (!mounted) return;
    _choosePalette();
    setState(() {});
    void mark(Element element) {
      element.markNeedsBuild();
      element.visitChildren(mark);
    }

    (context as Element).visitChildren(mark);
  }

  /// Dit à Android qui s'occupe du geste « Retour ».
  /// Quand un petit menu se ferme, une page peut encore être ouverte dessous :
  /// sans ce contrôle, « Retour » fermait PharmaCare et la saisie était perdue.
  bool _onNavigation(NavigationNotification notification) {
    SystemNavigator.setFrameworkHandlesBack(
      notification.canHandlePop || widget.router.canPop(),
    );
    return true;
  }

  @override
  Widget build(BuildContext context) => MaterialApp.router(
    title: 'PharmaCare',
    debugShowCheckedModeBanner: false,
    locale: AppLocale.current.value,
    supportedLocales: AppLocale.supported.map(Locale.new),
    localizationsDelegates: const [
      GlobalMaterialLocalizations.delegate,
      GlobalWidgetsLocalizations.delegate,
      GlobalCupertinoLocalizations.delegate,
    ],
    theme: AppColors.dark ? AppTheme.dark : AppTheme.light,
    routerConfig: widget.router,
    onNavigationNotification: _onNavigation,
    // S-03 : verrouillage par PIN et reconnexion sans perte de données.
    // Lot C1 : un message clair si la base chiffrée ne peut pas s'ouvrir.
    builder: (context, child) => LocalDatabaseGate(
      child: AppLockGate(
        router: widget.router,
        child: child ?? const SizedBox(),
      ),
    ),
  );
}
