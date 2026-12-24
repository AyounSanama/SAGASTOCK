# Rapports par période et leurs fichiers

*Ajouté le 22/12/2026.*

## Ce que fait le module

Le module **Rapports** fait des rapports **journaliers**, **hebdomadaires**, **mensuels** ou **annuels**. Il y a sept rapports :

| Code | Titre | Contenu |
|---|---|---|
| `activity` | Rapport d’activité | La synthèse de tous les modules, puis la consommation par produit. |
| `stock` | Stock et consommation | Pour chaque produit : stock initial, entrées, sorties, ajustements et stock final. Ensuite, les lots en stock. |
| `dispensations` | Dispensations | La consommation par produit, puis le détail. Le patient apparaît **par son code seulement**. |
| `receipts` | Réceptions | Les réceptions, les quantités reçues et refusées, et la valeur. |
| `inventories` | Inventaires | Les inventaires, les lots avec un écart et l’écart valorisé. |
| `orders` | Commandes | Les commandes avec les quantités demandées, approuvées et préparées. |
| `expiries` | Péremptions et ruptures | Les lots qui périment dans les 90 jours, et les produits en rupture. |

Les **dates** fixent la période :
- un **jour** va de minuit à minuit ;
- une **semaine** va du lundi au dimanche ;
- un **mois** va du 1er au dernier jour ;
- une **année** va du 1er janvier au 31 décembre.

Le **périmètre** est celui de la personne :
- l’Admin Site et l’Utilisateur du Site voient leur site ;
- l’Admin Projet voit les FOSA de son projet, la Coordination toutes celles de sa coordination (décision du porteur, 23/12/2026). Avec plusieurs FOSA, une liste « FOSA » permet d’en choisir une seule ;
- les autres rôles voient les sites qui leur sont attribués.

## Les formats

| Format | Site Web | Téléphone, en ligne | Téléphone, hors ligne |
|---|---|---|---|
| Excel `.xlsx` | oui | oui | oui |
| Word `.docx` | oui | oui | oui |
| CSV `.csv` (`;`, UTF-8, virgule décimale) | oui | oui | oui |
| PDF | « Imprimer / PDF » du navigateur | oui | oui |

**Qui peut télécharger ?** Il faut le droit `reports.export`. L’Admin Site a la variante `reports.export_local`, limitée à son site. L’Admin Projet et la Coordination téléchargent aussi. **L’Utilisateur du Site** et **la Coordination en lecture seule** peuvent lire les rapports, mais pas les télécharger.

## Le modèle (donné par le porteur le 22/12/2026)

Le même modèle partout : site, impression PDF, Word, Excel, et les fichiers faits par le téléphone.

1. **Logo** en haut à gauche, **identique à la page de connexion** : le dessin du logo, puis « Pharma » en Orange (#A46224) et « Care » en vert (#2E7D32), en Inter très gras. Rien à droite, pas de filet.
2. À gauche : le **titre** (Poppins gras, Encre #1F2937) et, dessous, la **période** en Orange gras (« Novembre 2026 », « Semaine 47 · du … au … »).
3. À droite, une petite **fiche** : Organisation, Structure, Type (Journalier, Hebdomadaire, Mensuel ou Annuel), Édité par, Édité le. Les noms sont en gris, les valeurs en gras.
4. Les **chiffres clés** en **panneaux** côte à côte, sur fond clair (#F2F5FA), sans bordure :
   - le titre du groupe centré en Bleu Soin (« Activité », « Stock (en unités) ») ;
   - chaque chiffre en grand, et son nom en petit gris dessous.
5. Les **titres de section** en Vert Forêt (#3F6A40).
6. Les **tableaux** :
   - en-tête bleu (#4872C9), texte blanc ;
   - un trait fin gris entre les lignes, aucun trait vertical ;
   - nombres alignés à droite ;
   - ligne **Total** en gras sur le fond clair.
7. Une section vide montre un **bandeau clair** : « Aucun mouvement de stock en novembre 2026. »
8. Le **pied** en texte gris simple : « PharmaCare » à gauche, « Page x / y » à droite. Le titre et la période sont déjà en haut, on ne les répète pas (lot V3, 24/12/2026). Pas de bandeau vert, et pas de pied à l'écran.

Le logo fait 30 points de haut (40 pixels) partout.

**Pas de répétition** : dans un rapport journalier, la colonne « Date » disparaît (le jour est sous le titre). Avec une seule FOSA, la colonne « FOSA » disparaît aussi. Un chiffre clé ne porte pas le même nom que son panneau (« Réceptions : 3 enregistrées »).

**Une réception, un inventaire** : le rapport d'une réception et le fichier CSV d'un inventaire suivent le même modèle (`SingleReportService`). Leur référence remplace la période, et la fiche dit en plus le site, le fournisseur, la date, l'état et qui a validé.

Sur le site, la feuille fait au plus 920 pixels de large, au centre (choix du porteur, 23/12/2026). L'impression et les fichiers restent en A4 paysage.

Les tailles suivent la charte : titre 24 px, section 18 px, texte 14 px, tableaux 13 px, jamais moins de 12 px. Les nombres sont écrits à la française : « 12 500 », « 2,5 », « 22/12/2026 ».

Le même logo (identique à la connexion) est aussi en haut de la barre latérale du site et du menu du téléphone, sur un bandeau clair pour que l'orange et le vert restent lisibles.

## La forme commune (JSON)

Le serveur fabrique **une seule forme** (`App\Services\Reports\PeriodicReportService`). Les fichiers du site et ceux du téléphone partent de cette même forme.

```json
{
  "type": "dispensations",
  "title": "Dispensations",
  "period": {"kind": "month", "kind_label": "Mensuel", "label": "Décembre 2026", "start": "2026-12-01", "end": "2026-12-31"},
  "generated_at": "2026-12-22T16:30:00+00:00",
  "generated_by": "Nom de la personne",
  "scope": {"organization": "…", "sites": ["…"], "label": "CS Ndogbong", "available_sites": [{"id": "…", "name": "…"}]},
  "summary": [{"label": "Dispensations", "value": 12}, {"label": "Unités délivrées", "value": 340, "unit": "unités"}],
  "sections": [{
    "title": "Consommation par produit",
    "columns": [{"key": "product", "label": "Produit", "type": "text"}, {"key": "quantity", "label": "Quantité", "type": "quantity"}],
    "rows": [{"product": "Paracétamol 500 mg", "quantity": 120}],
    "totals": {"product": "Total", "quantity": 120},
    "empty": "Aucune dispensation."
  }]
}
```

Une colonne a l’un de ces types : `text`, `date` (AAAA-MM-JJ), `quantity`, `number` ou `money` (FCFA). Un résumé peut porter une `unit` : `unités` ou `money`.

## Les adresses

- API, rapport en données : `GET /api/v1/organizations/{id}/reports?type=…&period=day|week|month|year&date=AAAA-MM-JJ[&site_id=…]` → `{"data": …}`.
- API, fichier : `GET /api/v1/organizations/{id}/reports/export?…&format=xlsx|docx|csv`.
- Site, page : `/reports?type=…&period=…&date=…`.
- Site, téléchargement : `/reports/export?…&format=…`.
- Site, aperçu à imprimer ou en PDF : `/reports/print?…`.

## Sans Internet (téléphone)

À chaque synchronisation, le téléphone garde les rapports du **jour**, de la **semaine**, du **mois** et de **l’année en cours**. Sans Internet, il fabrique lui-même les fichiers à partir de ces rapports gardés. La ligne « Édité le » du fichier indique alors « JJ/MM/AAAA à HH:MM (sans Internet) ». Pour une autre période jamais ouverte en ligne, le téléphone dit qu’il faut Internet une fois. La copie automatique porte sur « Toutes mes FOSA », et, avec plusieurs FOSA, sur le **mois en cours de chaque FOSA** (toutes les trois heures au plus). Pour une seule FOSA, une autre période doit avoir été ouverte une fois avec Internet.
