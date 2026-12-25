// Les chiffres du stock sur les accueils Projet et Coordination.
// Un toucher ouvre la liste qui correspond, comme sur le site.
import '../../../core/localization/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/localization/app_texts.dart';
import '../../../core/theme/app_tokens.dart';
import '../../../core/widgets/dashboard_parts.dart';
import '../data/stock_analysis_service.dart';

/// L'adresse de la page « Analyses », déjà filtrée.
String analysesPath({
  required String status,
  bool expiries = false,
  String? projectId,
  String? siteId,
}) => Uri(
  path: '/analyses',
  queryParameters: {
    if (expiries) 'tab': 'expiries',
    'status': status,
    'project': ?projectId,
    'site': ?siteId,
  },
).toString();

/// Les trois cartes : ruptures, pré-ruptures, lots à risque.
List<Widget> stockFigureCards(
  BuildContext context,
  StockAnalysis? analysis, {
  String? projectId,
}) {
  if (analysis == null) {
    return [
      for (final label in const [
        'Produits en rupture',
        'Produits en pré-rupture',
        'Lots à risque de péremption',
      ])
        DashboardKpi(
          label: tr(label),
          value: '—',
          note: tr('Pas encore reçu sur ce téléphone'),
        ),
    ];
  }
  final sites = analysis.sitesOf(projectId: projectId);
  int count(String key) => StockAnalysis.total(sites, key);
  final waiting = count('waiting') > 0
      ? '${tr('Moyenne pas encore connue :')} ${count('waiting')}'
      : null;
  // Une carte : un titre, un chiffre, une note.
  Widget card(String label, String key, String note, {bool expiries = false}) =>
      DashboardKpi(
        label: tr(label),
        value: '${count(key)}',
        note: note,
        alert: count(key) > 0,
        onTap: () => context.go(
          analysesPath(
            status: switch (key) {
              'stockouts' => 'stockout',
              _ => key,
            },
            expiries: expiries,
            projectId: projectId,
          ),
        ),
      );
  return [
    card(
      'Produits en rupture',
      'stockouts',
      waiting ?? tr('Produits remis, plus rien en stock'),
    ),
    card(
      'Produits en pré-rupture',
      'low',
      waiting ??
          (count('unplanned') > 0
              ? '${tr('FOSA sans date de livraison :')} ${count('unplanned')}'
              : tr('Le stock finira avant la livraison')),
    ),
    card(
      'Lots à risque de péremption',
      'risk',
      '${tr('Périment dans les 90 jours :')} ${count('soon')}',
      expiries: true,
    ),
  ];
}

/// Une ligne du cadre « Stock par FOSA » ou « Stock par projet ».
class StockFigureRow extends StatelessWidget {
  const StockFigureRow({
    required this.name,
    required this.sites,
    this.projectId,
    this.siteId,
    super.key,
  });

  final String name;

  /// Les FOSA à additionner (une seule pour une ligne de FOSA).
  final List<Map<String, dynamic>> sites;
  final String? projectId;
  final String? siteId;

  @override
  Widget build(BuildContext context) {
    int count(String key) => StockAnalysis.total(sites, key);
    // Un petit bouton par chiffre : assez grand pour le doigt.
    Widget figure(String label, String key, {bool expiries = false}) {
      final value = count(key);
      return Expanded(
        child: InkWell(
          borderRadius: BorderRadius.circular(AppRadius.sm),
          onTap: () => context.go(
            analysesPath(
              status: key == 'stockouts' ? 'stockout' : key,
              expiries: expiries,
              projectId: projectId,
              siteId: siteId,
            ),
          ),
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 48),
            child: Column(
              // Les chiffres restent alignés, même si un mot prend deux lignes.
              children: [
                Text(
                  '$value',
                  style: TextStyle(
                    fontSize: 17,
                    fontWeight: FontWeight.w700,
                    color: value > 0 && key != 'soon'
                        ? AppColors.dangerText
                        : AppColors.text,
                  ),
                ),
                Text(
                  tr(label),
                  textAlign: TextAlign.center,
                  style: TextStyle(fontSize: 12, color: AppColors.textMuted),
                ),
              ],
            ),
          ),
        ),
      );
    }

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(name, style: const TextStyle(fontWeight: FontWeight.w600)),
          if (count('waiting') > 0)
            Text(
              '${tr('Moyenne pas encore connue :')} ${count('waiting')}',
              style: TextStyle(fontSize: 13, color: AppColors.textMuted),
            ),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              figure('Ruptures', 'stockouts'),
              figure('Pré-ruptures', 'low'),
              figure('Lots à risque', 'risk', expiries: true),
              figure('Sous 90 jours', 'soon', expiries: true),
            ],
          ),
        ],
      ),
    );
  }
}
