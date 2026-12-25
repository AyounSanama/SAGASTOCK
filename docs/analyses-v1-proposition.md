# Analyses de la version 1 : formules, exemples et lots

Écrit le 25/12/2026. Les formules du chapitre 1 ont été validées par le porteur le 01/10/2026 (document `ameliorations/07-audit-cahier-des-charges.md`, parties 7.1 et 9). Les conseils du chapitre 2 ont été acceptés par le porteur le 25/12/2026. Les lots A1 à A4 sont validés par le porteur le 25/12/2026.

## 1. Formules déjà validées

Exemple suivi : le Paracétamol d'une FOSA. Livraison en 1 mois, commande tous les mois, stock de sécurité de 0,5 mois.

| Analyse | Règle | Exemple |
|---|---|---|
| Consommation moyenne par mois (CMM) | Remises aux patients et aux services des 3 derniers mois finis, divisées par 3 | 900 + 1 100 + 1 000 = 3 000 ; 3 000 ÷ 3 = **1 000 par mois** |
| Mois de stock | Stock ÷ CMM | 1 200 ÷ 1 000 = **1,2 mois** |
| Attente avant la livraison | Jours avant la prochaine commande ÷ 30, plus le délai de livraison | 15 ÷ 30 + 1 = **1,5 mois** |
| Pré-rupture | Mois de stock plus petit que l'attente | 1,2 < 1,5 : **alerte** |
| Commande exceptionnelle | CMM × (attente + stock de sécurité) − stock | 1 000 × (1,5 + 0,5) − 1 200 = **800** |
| Rupture | CMM au-dessus de 0 et stock à 0 | Stock 0 : **rupture** |
| Jours de rupture | Du passage à 0 jusqu'à la livraison suivante | Vide le 10, livré le 18 : **8 jours** |
| Surstock | Mois de stock plus grand que livraison + périodicité + sécurité | 4 000 ÷ 1 000 = 4 mois ; 4 > 1 + 1 + 0,5 : **surstock** |
| Dormant | Du stock, mais CMM à 0 | 300 en stock, aucune remise : **dormant** |
| Part des dormants | Dormants ÷ produits en stock × 100 | 2 sur 20 : **10 %** |
| Risque de péremption | Ce qui restera d'un lot à sa date, le premier périmé sortant en premier | Voir dessous |

Risque de péremption, avec une CMM de 1 000 :

- Lot A : 1 500 unités, périme dans 1 mois. On en utilise 1 000. **500 à risque.**
- Lot B : 3 000 unités, périme dans 3 mois. Le premier mois sert au lot A ; il reste 2 mois, donc 2 000 utilisées. **1 000 à risque.**

Les jours de rupture sont affichés à côté de la CMM. La CMM n'est pas corrigée.

## 2. Précisions acceptées le 25/12/2026

| N° | Question | Règle |
|---|---|---|
| Q1 | Une FOSA qui a moins de 3 mois finis : on divise par combien ? | Par ses mois finis, avec la note « calculé sur 1 mois ». Aucun mois fini : « Pas encore assez de données ». Diviser toujours par 3 donnerait une moyenne trop basse. |
| Q2 | Un patient rend des médicaments : on les enlève de la consommation ? | Oui. |
| Q3 | Les boîtes périmées encore sur l'étagère comptent-elles comme du stock ? | Non : elles ne peuvent pas être données. |
| Q4 | Une « Sortie » faite dans « Nouveau mouvement » compte-t-elle comme consommation ? | Non : la décision C-12 dit « Patient » et « Service » seulement. |
| Q5 | La date de la prochaine commande est passée ou vide ? | Passée : remplacé le 25/12/2026, voir le chapitre 6 (on ne saute jamais une commande). Vide : « Date de commande à renseigner », sans chiffre inventé. |
| Q6 | Un produit jamais remis mais reçu il y a peu est-il dormant ? | Non : seulement s'il est en stock depuis 3 mois. |
| Q7 | Qui voit les analyses ? | FOSA et Agent : leur FOSA. Projet et Coordination : leurs FOSA. Sago : non. |

Pour un Projet ou une Coordination, le calcul se fait **FOSA par FOSA**, puis on compte. Additionner les stocks cacherait la rupture d'une FOSA derrière le stock d'une autre.

Une remise faite hors ligne compte à sa vraie date, pas à la date d'envoi.

## 3. À savoir

- Trois projets sur six n'ont ni délai de livraison, ni périodicité, ni stock de sécurité. Sans eux, pas de pré-rupture ni de surstock : la page dira quoi remplir.
- Le rapport « Péremptions et ruptures » compte une rupture dès qu'un produit déjà eu est à 0, même s'il n'est plus utilisé. La règle validée demande aussi une CMM au-dessus de 0. Il faudra la même règle partout (lot A1).
- Le filtre ONG/Bailleur demande l'origine sur les entrées, décidée le 01/10 mais pas encore faite (lot A6).
- L'accueil de la Coordination garde ses « 0 » jusqu'au lot A4, qui y met les vrais chiffres.

## 4. Lots, un par un, chacun validé avant le suivant

| Lot | Contenu |
|---|---|
| A1 | Site : page « Analyses » avec CMM, mois de stock, ruptures et jours de rupture ; même règle de rupture dans le rapport |
| A2 | Site : pré-ruptures, commande exceptionnelle, surstock et dormants |
| A3 | Site : risque de péremption par lot et produits bientôt périmés |
| A4 | Vrais chiffres dans les accueils Projet et Coordination, filtres projet et période |
| A5 | Téléphone : même page pour tous les comptes concernés, lisible hors ligne avec la date du calcul |
| A6 | Origine ONG/Bailleur sur les entrées, puis filtre dans les analyses |

Chaque lot est essayé avec des chiffres calculés à la main.

## 5. Produit vide depuis plus de 3 mois (accepté le 25/12/2026)

Un produit remis aux patients avant d'être vide reste en « Rupture », même après 3 mois sans remise. « Remis avant » veut dire : dans le mois où il s'est vidé ou les 3 mois d'avant. Codé dans le lot A2, partout où la règle sert (page, rapport, accueil FOSA).

## 6. Réglages de commande

Ces chiffres sont un conseil de départ, pas une règle : le calcul lit ce qui est écrit dans la fiche de la FOSA. Le vrai délai est celui des dernières livraisons de la FOSA.

| Situation de la FOSA | Périodicité | Délai de livraison | Stock de sécurité |
|---|---|---|---|
| Accès facile, livrée depuis le pays | 1 mois | 1 mois | 0,5 mois |
| Accès difficile ou loin du dépôt | 3 mois | 2 mois | 1 mois |
| Produits importés pour elle | 6 mois | 4 mois | 2 mois |

Repère : stock de sécurité = moitié du délai de livraison, 2 mois au plus (dernière valeur de la liste).

Le calcul lira les réglages de la **FOSA**. Ceux du projet ne servent qu'à les préremplir.

### Prochaine livraison : règle du porteur (25/12/2026)

**On ne saute jamais une commande.** Une commande faite reste attendue jusqu'à son arrivée, même en retard. Cette règle remplace la réponse Q5 pour une date passée. Les pénalités du fournisseur se règlent hors de PharmaCare.

- Commande faite, pas arrivée : livraison prévue = date de commande + délai de livraison.
- Date prévue dépassée : « Livraison en retard de X jours ». La commande reste attendue.
- Commande arrivée (« Date de réception de commande » remplie, le jour de la commande ou après) : la commande suivante est prévue à la date de commande + périodicité.
- Date de commande vide : « Date de commande à renseigner ».

Exemple : commande du 22/12, délai 1 mois, livraison prévue le 22/01. Le 01/02, elle n'est pas arrivée : « en retard de 10 jours ».

**Règle acceptée le 25/12/2026 :** pendant un retard, on ne connaît plus la date d'arrivée. Alerter dès que le stock passe sous le stock de sécurité. Quantité de secours = CMM × stock de sécurité − stock. Exemple : 1 000 × 0,5 − 300 = 200. La commande en retard n'est pas redemandée.

## 7. Péremptions (lot A3)

- **Bientôt périmé** : dans les 90 jours, dernier jour compris (accepté le 25/12/2026). Même délai sur la page, l'accueil et le rapport.
- **Mois restants avant la péremption** = jours ÷ 30.
- **Produit dormant** : il ne sert pas, tout le lot est à risque.
- **Moyenne à 0, mais produit pas dormant** (livré il y a peu ou remis récemment) : risque « pas encore connu ».
- **Lot mis de côté** (bloqué, quarantaine) : montré s'il périme bientôt, mais sans quantité à risque.
- **Lot déjà périmé** : pas sur cette page ; il reste dans le rapport « Péremptions et ruptures ».

## 8. Accueils et filtres (lot A4)

- **90 jours partout** : la colonne « Péremption < 2 mois » devient « Péremption < 90 jours » (accepté le 25/12/2026).
- **Période de la moyenne** : 1, 3, 6 ou 12 mois finis ; 3 mois au départ. Le stock montré reste celui d'aujourd'hui.
- **La période change** : moyenne, mois de stock, jours de rupture, pré-rupture, surstock, commande exceptionnelle et quantité à risque.
- **La période ne change pas** : rupture, stock vide et dormant, qui gardent la règle des 3 mois.
- **Les accueils** utilisent toujours 3 mois.
- **FOSA de deux projets** : son stock n'est pas partagé entre les projets. Elle compte dans chaque projet, mais une seule fois au total de la Coordination.
- **Droit « voir les rapports » éteint** : les accueils ne montrent pas les chiffres du stock.

## 9. Téléphone (lot A5)

- **Le serveur calcule, le téléphone montre** : les chiffres sont toujours ceux du site.
- **Qui** : FOSA, Agent, Projet et Coordination, avec le droit « voir les rapports ». Pas Sago.
- **Sans Internet** : le téléphone garde les quatre périodes et écrit « Calculé le … à … ». Les filtres marchent.
- **Saisie faite sans Internet** : elle ne change les chiffres qu'après la synchronisation.
- **Premier usage** : le téléphone doit avoir reçu les chiffres une fois avec Internet.

## 10. Origine ONG/Bailleur (lot A6) : liste avant modification

Vraie base lue le 25/12/2026, sans rien modifier. Les trois lots sont dans « ONG Essai Santé » et dans une FOSA du projet P-CM (Projet Essai Cameroun), qui n'a ni bailleur ni organisation de mise en œuvre.

| Lot | Produit | Quantité | Origine trouvée |
|---|---|---|---|
| C-25 | Amoxicilline 250 mg | 110 en stock | ONG possible, bailleur inconnu |
| gdt5 | Paracétamol 500 mg | 56 en stock | ONG possible, bailleur inconnu |
| 023 | Paracétamol 500 mg | 1, entrée REC-1798161900490 en brouillon | ONG possible, bailleur inconnu |

**À VALIDER par le porteur**

1. Bailleur du projet P-CM : **NGOSSO** (réponse du porteur, 25/12/2026 ; pas encore écrit dans la base). Points 2 à 4 : **VALIDÉS** le 25/12/2026 (« D'accord pour les trois »).
2. ONG : « organisation de mise en œuvre » du projet ; si elle est vide, le nom de l'organisation.
3. Même numéro de lot donné par deux bailleurs : deux lignes de stock séparées.
4. Projet sans bailleur : nouvelle entrée refusée, avec un message qui demande de compléter le projet. Programme national : « Ministère de la Santé ».

À savoir : la fiche d'un lot a déjà une case « Origine » en texte libre, différente du couple ONG/Bailleur. Aujourd'hui, elle contient « stock_movement » pour deux lots.

**Fait le 25/12/2026** : les quatre points sont codés et la vraie base est à jour. Les trois lots portent « ONG Essai Santé / NGOSSO ». La case « Origine » en texte libre n'a pas été touchée. Détails dans le journal.
