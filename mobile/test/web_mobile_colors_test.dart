import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/theme/app_tokens.dart';

/// Le site et le téléphone sont la même application : ils ont les mêmes couleurs.
/// Ce test lit le fichier de couleurs du site et le compare à celui du téléphone.
void main() {
  final css = File(
    '../backend/resources/css/design-system.css',
  ).readAsStringSync().replaceAll('\r\n', '\n');

  /// Lit les couleurs écrites dans un bloc du fichier (le clair ou le sombre).
  Map<String, Color> read(String blockStart) {
    final start = css.indexOf(blockStart);
    if (start < 0) throw StateError('Bloc introuvable : $blockStart');
    final block = css.substring(start, css.indexOf('\n}', start));
    return {
      for (final match in RegExp(
        r'--([a-z-]+):#([0-9A-Fa-f]{6})\b',
      ).allMatches(block))
        match.group(1)!: Color(int.parse('FF${match.group(2)}', radix: 16)),
    };
  }

  final light = read(':root {');
  // En sombre, une couleur non redéfinie garde sa valeur claire.
  final night = {...light, ...read(':root[data-theme="dark"] {')};

  for (final dark in [false, true]) {
    test(
      'mêmes couleurs sur le site et le téléphone (${dark ? 'sombre' : 'clair'})',
      () {
        AppColors.dark = dark;
        addTearDown(() => AppColors.dark = false);
        final web = dark ? night : light;
        final phone = <String, Color>{
          'pc-color-primary': AppColors.primary,
          'pc-color-primary-strong': AppColors.primaryStrong,
          'pc-color-primary-strong-hover': AppColors.primaryStrongPressed,
          'pc-color-primary-text': AppColors.primaryText,
          'pc-color-primary-soft': AppColors.primarySoft,
          'pc-color-background': AppColors.background,
          'pc-color-surface': AppColors.surface,
          'pc-color-surface-subtle': AppColors.surfaceSubtle,
          'pc-color-text': AppColors.text,
          'pc-color-text-muted': AppColors.textMuted,
          'pc-color-border': AppColors.border,
          'pc-color-control-border': AppColors.controlBorder,
          'pc-color-sidebar': AppColors.sidebar,
          'pc-color-sidebar-hover': AppColors.sidebarHover,
          'pc-color-sidebar-active': AppColors.sidebarActive,
          'pc-color-sidebar-text': AppColors.sidebarText,
          'pc-status-success-text': AppColors.successText,
          'pc-status-success-bg': AppColors.successSurface,
          'pc-status-info-text': AppColors.infoText,
          'pc-status-info-bg': AppColors.infoSurface,
          'pc-status-danger-text': AppColors.dangerText,
          'pc-status-danger-bg': AppColors.dangerSurface,
          'pc-status-neutral-text': AppColors.neutralText,
          'pc-status-neutral-bg': AppColors.neutralSurface,
          // Les fonds pleins des boutons à texte blanc.
          'pc-status-success-solid': AppColors.fill(AppColors.successText),
          'pc-status-info-solid': AppColors.fill(AppColors.infoText),
          'pc-status-danger-solid': AppColors.fill(AppColors.dangerText),
          // Boutons grisés, cases à remplir et fond foncé sous texte blanc
          // (alignés sur le téléphone le 22/12/2026).
          'pc-color-disabled-surface': AppColors.disabledSurface,
          'pc-color-disabled-text': AppColors.disabledText,
          'pc-color-field': AppColors.field,
          'pc-color-field-border': AppColors.fieldBorder,
          'pc-color-placeholder': AppColors.placeholder,
          'pc-color-text-solid': AppColors.fill(AppColors.text),
          // Charte graphique v1.0 (22/12/2026) : couleurs du logo, étapes,
          // menu bleu et état « attention ».
          'pc-color-brand-blue': AppColors.brandBlue,
          'pc-color-brand-green': AppColors.brandGreen,
          'pc-color-brand-forest': AppColors.brandForest,
          'pc-color-step': AppColors.step,
          'pc-color-step-soft': AppColors.stepSoft,
          'pc-color-sidebar-active-text': AppColors.sidebarActiveText,
          'pc-status-warning-text': AppColors.warningText,
          'pc-status-warning-bg': AppColors.warningSurface,
          'pc-status-neutral-solid': AppColors.fill(AppColors.neutralText),
        };
        phone.forEach((name, color) => expect(color, web[name], reason: name));

        // Une couleur ajoutée sur le site doit aussi être ajoutée au téléphone.
        final forgotten = web.keys
            .where((name) => name.startsWith('pc-') && !phone.containsKey(name))
            .toSet();
        expect(forgotten, isEmpty);
      },
    );
  }

  test('le téléphone n’écrit aucune couleur à la main dans ses écrans', () {
    // Seules les ombres et les voiles transparents (qui ne commencent pas par FF) sont permis.
    final forbidden = RegExp(
      r'Color\(0x[Ff]{2}|(?<![A-Za-z])Colors\.(?!white|black|transparent)[a-z]+',
    );
    final faults = <String>[];
    for (final file in Directory(
      'lib',
    ).listSync(recursive: true).whereType<File>()) {
      final path = file.path.replaceAll('\\', '/');
      if (!path.endsWith('.dart') || path.contains('core/theme/')) continue;
      final lines = file.readAsLinesSync();
      for (var i = 0; i < lines.length; i++) {
        if (forbidden.hasMatch(lines[i])) faults.add('$path:${i + 1}');
      }
    }
    expect(faults, isEmpty);
  });

  test('le site n’utilise plus les anciennes couleurs hors charte', () {
    final old = RegExp(
      r'#(2563EB|7C3AED|8B5CF6|9333EA|22A447|16A34A|EF4444|E53935|14B8A6)\b'
      r'|rgba\((37, ?99, ?235|22, ?163, ?74|124, ?58, ?237|239, ?68, ?68)',
      caseSensitive: false,
    );
    final faults = <String>[];
    for (final folder in [
      '../backend/resources/css',
      '../backend/resources/views',
      '../backend/public/css',
    ]) {
      for (final file in Directory(
        folder,
      ).listSync(recursive: true).whereType<File>()) {
        if (!file.path.endsWith('.css') && !file.path.endsWith('.php')) {
          continue;
        }
        if (old.hasMatch(file.readAsStringSync())) faults.add(file.path);
      }
    }
    expect(faults, isEmpty);
  });
}
