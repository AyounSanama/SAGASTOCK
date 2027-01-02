import '../localization/material.dart';

import '../theme/app_tokens.dart';

/// Un chiffre du tableau de bord. « — » veut dire : pas encore disponible.
class DashboardKpi extends StatelessWidget {
  const DashboardKpi({
    required this.label,
    required this.value,
    required this.note,
    this.onTap,
    this.alert = false,
    super.key,
  });
  final String label;
  final String value;
  final String note;

  /// Un toucher ouvre la liste qui correspond (facultatif).
  final VoidCallback? onTap;

  /// Vrai : le chiffre est en rouge, il faut agir.
  final bool alert;

  @override
  Widget build(BuildContext context) {
    final unavailable = value == '—';
    final card = Padding(
      padding: const EdgeInsets.all(12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(color: AppColors.textMuted, fontSize: 13),
          ),
          const SizedBox(height: 6),
          Text(
            value,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              fontSize: 24,
              fontWeight: FontWeight.w700,
              color: unavailable
                  ? AppColors.textMuted
                  : alert
                  ? AppColors.dangerText
                  : AppColors.text,
            ),
          ),
          Text(
            note,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(color: AppColors.textMuted, fontSize: 12),
          ),
        ],
      ),
    );
    return Material(
      color: AppColors.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(AppRadius.lg),
        side: BorderSide(color: AppColors.border),
      ),
      clipBehavior: Clip.antiAlias,
      child: onTap == null ? card : InkWell(onTap: onTap, child: card),
    );
  }
}

/// Un cadre blanc avec un titre.
class DashboardPanel extends StatelessWidget {
  const DashboardPanel({
    required this.title,
    required this.children,
    this.action,
    super.key,
  });
  final String title;
  final List<Widget> children;

  /// Un bouton à droite du titre (facultatif).
  final Widget? action;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(14),
    decoration: BoxDecoration(
      color: AppColors.surface,
      borderRadius: BorderRadius.circular(AppRadius.lg),
      border: Border.all(color: AppColors.border),
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                title,
                style: const TextStyle(
                  fontSize: 16,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
            ?action,
          ],
        ),
        const SizedBox(height: 4),
        ...children,
      ],
    ),
  );
}

/// La grille des chiffres : deux par ligne sur téléphone, quatre sur tablette.
class DashboardKpiGrid extends StatelessWidget {
  const DashboardKpiGrid({required this.children, super.key});
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, constraints) => GridView(
      gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
        crossAxisCount: constraints.maxWidth >= 700 ? 4 : 2,
        mainAxisSpacing: 10,
        crossAxisSpacing: 10,
        // Plus haut quand le téléphone est réglé sur « grands textes ».
        mainAxisExtent: 30 + MediaQuery.textScalerOf(context).scale(116),
      ),
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      children: children,
    ),
  );
}

/// Écrit « aujourd'hui », « il y a 3 j » ou « jamais ».
String dashboardAgo(Object? days) => switch (days) {
  null => 'jamais synchronisée',
  0 => 'aujourd’hui',
  1 => 'il y a 1 j',
  _ => 'il y a $days j',
};

/// La petite ligne d'une FOSA : ce qu'elle est, puis son dernier contact.
/// Jamais synchronisée : l'étiquette à droite le dit déjà.
String dashboardContact(Object? about, Object? days) => [
  if ('${about ?? ''}'.isNotEmpty) '$about',
  if (days != null) dashboardAgo(days),
].join(' · ');

/// Écrit la date et l'heure, par exemple 22/12 08:15.
String dashboardStamp(Object? value) {
  final date = DateTime.tryParse('${value ?? ''}')?.toLocal();
  if (date == null) return '—';
  String two(int n) => n.toString().padLeft(2, '0');
  return '${two(date.day)}/${two(date.month)} ${two(date.hour)}:${two(date.minute)}';
}
