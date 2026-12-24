# Contrôle général de PharmaCare (lot V1, 24/12/2026)

Contrôle seulement : aucun code n'a été modifié.

**Comment** : les pages du menu et leurs sous-pages ont été ouvertes sur le site avec les cinq comptes (copie d'essai), en largeur ordinateur et téléphone. Trois agents ont lu le code (écarts site/téléphone, rapports, doublons).

**Marques** : ✔ = vérifié à l'écran ou dans le code par le responsable du contrôle. ○ = trouvé par un agent en lisant le code, à revérifier au moment de corriger.

**Bon** : aucune page ne déborde en largeur de téléphone, aucune erreur de script.

## A. Priorités (ce qui ne marche pas ou trompe)

| N° | Compte | Où | Défaut | Lot |
|---|---|---|---|---|
| A1 ✔ | FOSA, Agent | Site | « Synchronisation » ouvre une page vide « Module en cours de développement » | V4 |
| A2 ✔ | Coordination, Projet | Site et téléphone | « Échec de synchro » ne s'affiche plus : le serveur ne garde plus la trace des envois refusés. Erreur venue de notre dernier envoi Git (387e91f1) | V4 |
| A3 ✔ | Agent | Téléphone | « Valider et créditer le stock » visible sans le droit (le serveur refuse, le stock est protégé) | V2 |
| A4 ✔ | Projet, Coordination, Agent | Site | Un inventaire en comptage montre la saisie sans vérifier le droit | V2 |
| A5 ✔ | FOSA | Site et téléphone | Un inventaire refusé ne peut pas être corrigé : il faut en refaire un | Décision |
| A6 ✔ | FOSA | Téléphone | Le retour de médicaments n'a pas de bouton (il existe sur le site) | Décision |
| A7 ✔ | Projet | Téléphone | « Créer un utilisateur » et « Ajouter une FOSA » visibles même si la Coordination a coupé le droit | V2 |
| A8 ✔ | FOSA et autres | Partout | Une réception validée ne prévient que la personne qui l'a saisie ; un ajout à la main ne prévient personne | V5 |
| A9 ✔ | Tous | Site | Une page ouverte ne se met pas à jour seule (le téléphone relit toutes les 2 minutes) | V5 |
| A10 ✔ | Utilisateurs | Site | Dans la gestion des comptes, les erreurs s'affichent en vert, comme une réussite | V2 |

## B. Retouche visuelle (V2)

| N° | Où | Défaut |
|---|---|---|
| B1 ✔ | Site : catalogue (Lots, Listes, Kits), Bailleurs, Programmes, FOSA du Projet | Cartes de chiffres collées au bloc suivant (0 pixel). C'est l'exemple « Lots produits » / « Produits médicaux » / « Médicaments » |
| B2 ✔ | Site : Stocks, Dispensation, Inventaires, Entrées en stock, Rapports, Comptes | Titres et descriptions qui touchent le tableau ou le bloc du dessous |
| B3 ✔ | Site : Entrées en stock | Mots collés : « Pharmacie Essai CamerounCentre de santé », « 15/12/20262 ligne(s) » |
| B4 ✔ | Site : Lots | « Créer le lot » collé au formulaire et au tableau ; titre décalé dans un bandeau blanc |
| B5 ✔ | Site : Inventaires | Case du motif toujours visible à côté de « Rejeter » : fenêtre au milieu à la place |
| B6 ✔ | Site : Stocks et Dispensation | Même défaut : motif ouvert sur chaque ligne (« Compenser », « Retour ») |
| B7 ✔ | Téléphone : Stocks | Cartes collées, titre coupé « Gestion du stock d… », deux cartes de hauteurs différentes |
| B8 ✔ | Site : menu | « Stocks » ne s'allume pas quand on est dessus ; « Assistance aux organisations » est coupé chez Sago |
| B9 ✔ | Site : tableaux de bord Projet et Coordination, « Ma Coordination » | Marges différentes des autres pages |
| B10 ✔ | Téléphone : refus d'inventaire | Le « Refuser » final a la couleur d'une validation |
| B11 ○ | Site : fiches utilisateur | Le lien « Retour » est caché |
| B12 ○ | Site : comptage sur petit écran | Chiffres sans nom de colonne |
| B13 ○ | Site et téléphone | « Annuler », « Valider », « Restaurer » n'ont pas partout la même couleur |

## C. Rapports (V3)

| N° | Où | Défaut |
|---|---|---|
| C1 ✔ | Site, impression, Word, Excel, PDF | Titre et période sous le logo, puis répétés en bas |
| C2 ✔ | Tous sauf CSV | « Période » dit deux choses : « Décembre 2026 » et « Mensuel » |
| C3 ✔ | Rapport de réception | Ni logo, ni auteur, ni date d'édition ; l'état « Brouillon / Validée » disparaît à l'impression |
| C4 ✔ | Export d'inventaire | Pas de FOSA, ni date, ni état ; accents peut-être abîmés dans Excel |
| C5 ✔ | PDF du téléphone | Textes longs coupés par « … » |
| C6 ○ | Rapport journalier | La même date jusqu'à cinq fois |
| C7 ○ | Tous | Panneau et chiffre du même nom (« Réceptions / Réceptions ») ; titres inégaux |
| C8 ○ | Téléphone | Pas de logo sur l'écran du rapport ; taille du logo un peu différente selon le fichier |

## D. Épuration (V6)

| N° | Où | Défaut |
|---|---|---|
| D1 ✔ | Site, presque partout | Le nom de la page est écrit trois fois (barre, chemin, titre) |
| D2 ✔ | Site : catalogue | Numéros « 4. Lots produits », « 5. Kits », « 6. Listes standards versionnées » ; cartes de produits sur des pages sans rapport |
| D3 ✔ | Site : accueil FOSA | « Auth login » en anglais ; « 57 455,00 » pour des unités |
| D4 ✔ | Site : Dispensation | Parle de « validation clinique », alors qu'elle est désactivée |
| D5 ✔ | Site | Mots difficiles : « Registre pharmaceutique immuable », « FEFO », « historique longitudinal » |
| D6 ✔ | Projet, Coordination | Sections vides « Disponible avec les analyses de base » (les « 0 » choisis par le porteur restent) |
| D7 ✔ | Sago | Mêmes chiffres dans les cartes et le graphique ; « Voir les détails » cinq fois |
| D8 ✔ | Coordination | « Bailleurs & Programmes » en double avec les onglets |
| D9 ✔ | Refus d'accès | « version de test actuelle de PharmaCare » |
| D10 ✔ | Site et téléphone | Noms différents : « Rejeter / Refuser », « Entrées en stock / Réceptions », « Admin Site de Dispensation / Admin FOSA » |
| D11 ✔ | Téléphone : Dispensation | Même coche verte pour toutes les dispensations |
| D12 ○ | Site : Stocks | « Transferts entre sites » affiché, alors qu'aucun compte ne peut en faire |

## E. Écarts entre le site et le téléphone (à décider)

| N° | Compte | Seulement sur le site | Seulement sur le téléphone |
|---|---|---|---|
| E1 ○ | FOSA | Dispensation : ordonnance enregistrée, destination, date, remise partielle, notes | Dispensation : plusieurs produits à la fois |
| E2 ○ | FOSA | Fiche patient (allergies), destruction, filtres du stock | Recherche et filtre des lots |
| E3 ○ | FOSA, Agent | Recherche des réceptions, rapport de réception, export d'inventaire | Produits et Référentiel (masqués sur le site) |
| E4 ○ | Tous | Détail d'un inventaire terminé, modification du profil | |
| E5 ○ | Coordination | Journal des actions, kits, import et export des produits, filtres des FOSA | |
| E6 ○ | Projet | Fiche d'un utilisateur | |
| E7 ○ | Sago | Filtres de l'audit, restauration d'une Coordination, réglages généraux | |

## Ce que la page Synchronisation peut montrer

Le serveur connaît le dernier contact de chaque FOSA et les envois réussis. Il ne connaît pas ce qui attend encore dans un téléphone. Une simple connexion au site compte aussi comme un « contact ».

## Pas encore contrôlé

- Les écrans du téléphone des cinq comptes, en direct : le téléphone était repris par le porteur. Seules des photos des essais du 23 et du 24/12 ont servi.
- Le mode sombre et l'anglais.
- Les fenêtres et formulaires ouverts, un par un.
- Les commandes, et quelques pages peu utilisées de Sago.
