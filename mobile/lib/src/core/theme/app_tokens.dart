import 'package:flutter/material.dart';

/// Source unique des constantes visuelles PharmaCare.
///
/// Charte graphique PharmaCare v1.0 (octobre 2026), la même que le site
/// (`backend/resources/css/design-system.css`). Les couleurs du logo :
/// - Bleu Soin #4872C9 : le menu, les liens, les informations.
/// - Orange Pharma #A46224 : les boutons principaux et les accents.
/// - Vert Forêt #3F6A40 : les boutons qui valident.
/// - Vert Vie #5A9D31 : les étapes d'un parcours (1, 2, 3…).
/// Les textes ont toujours au moins 4,5 pour 1 de contraste avec leur fond.
abstract final class AppColors {
  /// Vrai = l'application est en mode sombre. Changé seulement par AppAppearance.
  static bool dark = false;

  /// Deux couleurs par nom : la claire et la sombre. On donne la bonne.
  static Color _pick(int light, int night) => Color(dark ? night : light);

  // Marque. Ces couleurs sont les mêmes en clair et en sombre.
  static const primary = Color(0xFFA46224);
  static const primaryStrong = Color(0xFFA46224);
  static const primaryStrongPressed = Color(0xFF8A5220);

  /// Les couleurs du logo, à part.
  static const brandBlue = Color(0xFF4872C9);
  static const brandGreen = Color(0xFF5A9D31);
  static const brandForest = Color(0xFF3F6A40);

  /// Les étapes d'un parcours : Vert Vie, et son fond doux.
  static const step = brandGreen;
  static Color get stepSoft => _pick(0xFFEAF4E3, 0xFF22361A);

  /// Texte et icônes orange : foncé sur fond clair, clair sur fond foncé.
  static Color get primaryText => _pick(0xFFA46224, 0xFFE8A868);
  static Color get primarySoft => _pick(0xFFFDF8F3, 0xFF3A2A1B);

  // Neutres de la charte.
  static Color get background => _pick(0xFFF7F8F5, 0xFF111827);
  static Color get surface => _pick(0xFFFFFFFF, 0xFF1F2937);
  static Color get surfaceSubtle => _pick(0xFFFAFBF8, 0xFF273244);
  static Color get border => _pick(0xFFE5E7EB, 0xFF374151);
  static Color get controlBorder => _pick(0xFF8E9196, 0xFF7C8AA0);
  static Color get text => _pick(0xFF1F2937, 0xFFF3F4F6);
  static Color get textMuted => _pick(0xFF6B7280, 0xFFA3ACB9);
  static Color get disabledSurface => _pick(0xFFECEEEA, 0xFF2A3546);
  static Color get disabledText => _pick(0xFF8E9196, 0xFF8895A8);
  static const backdrop = Color(0x661F2937);

  // Cases à remplir : un peu plus foncées que la carte en mode sombre.
  static Color get field => _pick(0xFFFFFFFF, 0xFF172033);
  static Color get fieldBorder => _pick(0xFFD1D5DB, 0xFF6B7A90);
  static Color get placeholder => _pick(0xFF6B7280, 0xFF9CA3AF);

  // Menu : Bleu Soin et texte blanc ; la ligne choisie est blanche
  // (en sombre : bleu nuit, et la ligne choisie d'un bleu plus clair).
  static Color get sidebar => _pick(0xFF4872C9, 0xFF1A2C52);
  static Color get sidebarHover => _pick(0xFF3F66B6, 0xFF22396A);
  static Color get sidebarActive => _pick(0xFFFFFFFF, 0xFF2C4680);
  static const sidebarText = Color(0xFFFFFFFF);
  static Color get sidebarActiveText => _pick(0xFF335CB0, 0xFFFFFFFF);

  /// Vert clair, lisible sur le menu bleu (« En ligne » de la Coordination).
  static const sidebarSuccess = Color(0xFFC8F0B0);

  // États (texte / fond), toujours avec un libellé.
  static Color get successText => _pick(0xFF2E7D32, 0xFF8FD694);
  static Color get successSurface => _pick(0xFFEDF6EE, 0xFF1B3320);
  static Color get infoText => _pick(0xFF3A62B5, 0xFF8CB8F0);
  static Color get infoSurface => _pick(0xFFEBF1FB, 0xFF1B2C47);

  /// Le fond clair des panneaux d'un rapport (modèle du porteur).
  static Color get reportPanel => _pick(0xFFF2F5FA, 0xFF273244);

  /// Les titres d'un rapport : vert et bleu du modèle, plus clairs en sombre.
  static Color get reportHeading => _pick(0xFF3F6A40, 0xFF8FD694);
  static Color get reportPanelTitle => _pick(0xFF4872C9, 0xFF8CB8F0);
  static Color get warningText => _pick(0xFFB45309, 0xFFF5B661);
  static Color get warningSurface => _pick(0xFFFEF3E2, 0xFF3A2A12);
  static Color get dangerText => _pick(0xFFC62828, 0xFFFF9E9A);
  static Color get dangerSurface => _pick(0xFFFDECEA, 0xFF3B2426);
  static Color get neutralText => _pick(0xFF4B5563, 0xFFC7CFD8);
  static Color get neutralSurface => _pick(0xFFEEF0F2, 0xFF2A3546);

  // Autres noms des mêmes états.
  static Color get success => successText;
  static Color get danger => dangerText;
  static Color get info => infoText;
  static Color get warning => warningText;

  /// Les liens sont bleus (charte).
  static Color get link => infoText;
  static Color get purple => neutralText;

  /// Le fond plein d'un bouton qui porte un texte blanc : le même en clair
  /// et en sombre (Vert Forêt pour valider, rouge, bleu, orange).
  static Color fill(Color color) {
    if (color == primaryText) return primaryStrong;
    if (color == successText) return brandForest;
    if (color == dangerText) return const Color(0xFFC62828);
    if (color == infoText) return const Color(0xFF3F66B6);
    if (color == neutralText) return const Color(0xFF4B5563);
    if (color == text) return dark ? const Color(0xFF3A4A61) : color;
    return color;
  }
}

/// Les espaces entre les éléments.
abstract final class AppSpacing {
  static const xs = 4.0;
  static const sm = 8.0;
  static const md = 12.0;
  static const lg = 16.0;
  static const xl = 24.0;
  static const xxl = 32.0;
  static const xxxl = 48.0;
}

/// Les arrondis des coins.
abstract final class AppRadius {
  static const sm = 8.0;
  static const md = 12.0;
  static const lg = 14.0;
  static const sheet = 20.0;
  static const pill = 999.0;
}

/// Les tailles des boutons, des champs et des images.
abstract final class AppSizes {
  /// 44 px sur le téléphone (charte).
  static const buttonHeight = 44.0;
  static const inputHeightDesktop = 46.0;
  static const inputHeightMobile = 50.0;
  static const icon = 20.0;
  static const iconButton = 40.0;
  static const sidebarWidth = 260.0;
  static const sidebarCollapsedWidth = 78.0;
  static const topBarHeight = 64.0;
  static const pagePaddingDesktop = 32.0;
  static const pagePaddingTablet = 24.0;
  static const pagePaddingMobile = 16.0;
  static const formSheetMinWidth = 480.0;
  static const formSheetMaxWidth = 720.0;
  static const formSheetSmallWidth = 520.0;
  static const formSheetLargeWidth = 880.0;
}

/// Les écritures : taille et épaisseur des textes.
abstract final class AppTypography {
  /// Police de la charte, embarquée (assets/fonts).
  static const family = 'Inter';

  // Tailles de la charte (mobile) : titre de page 22, section 18,
  // carte 16, texte 14, tableaux et champs 13, badges 12. Jamais moins de 12.
  static const pageTitle = TextStyle(
    fontFamily: family,
    fontSize: 22,
    fontWeight: FontWeight.w600,
    height: 1.25,
  );
  static const sectionTitle = TextStyle(
    fontFamily: family,
    fontSize: 18,
    fontWeight: FontWeight.w600,
    height: 1.25,
  );
  static const title = TextStyle(
    fontFamily: family,
    fontSize: 16,
    fontWeight: FontWeight.w600,
    height: 1.3,
  );
  static const body = TextStyle(fontFamily: family, fontSize: 14, height: 1.5);
  static const secondary = TextStyle(
    fontFamily: family,
    fontSize: 13,
    height: 1.4,
  );
  static const caption = TextStyle(
    fontFamily: family,
    fontSize: 12,
    height: 1.35,
  );
  static const button = TextStyle(
    fontFamily: family,
    fontSize: 14,
    fontWeight: FontWeight.w600,
  );

  /// 15 px : évite le zoom automatique des champs (iOS).
  static const input = TextStyle(fontFamily: family, fontSize: 15);
  static const label = TextStyle(
    fontFamily: family,
    fontSize: 13,
    fontWeight: FontWeight.w600,
  );
}

/// À partir de quelle largeur on parle de tablette ou d'ordinateur.
abstract final class AppBreakpoints {
  static const mobile = 600.0;
  static const tablet = 900.0;
  static const desktop = 1200.0;
}
