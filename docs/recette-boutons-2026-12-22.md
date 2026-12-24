# Recette des boutons — 22/12/2026

Demande du porteur : vérifier toutes les touches (Suivant, Précédent, Annuler, Corriger, Valider…) de tous les comptes, étape par étape, **sur le téléphone**, avant de dire que c'est bon.

Méthode : 3 agents ont relu le code (site, téléphone « organisation », téléphone « opérations »). Chaque point est ensuite corrigé, puis essayé à la main sur le téléphone (copie d'essai, jamais la vraie base).

États : `À FAIRE` · `CORRIGÉ` (code changé, tests auto OK) · `ESSAYÉ TÉLÉPHONE` (vérifié à la main) · `ESSAYÉ SITE`.

## Trouvé pendant les essais à la main

| # | Où | Défaut | État |
|---|---|---|---|
| T-1 | Téléphone, menu → Déconnexion | La session se fermait mais l'écran restait affiché (le menu fermé perdait le lien vers la page de connexion) | ESSAYÉ TÉLÉPHONE |
| T-2 | Téléphone, FOSA → Nouvelle FOSA → Classification | « Suivant » ne faisait rien, sans message (4 choix exigés, avertissement caché en bas). Cause réelle sur la copie : projet sans configuration médicale | CORRIGÉ, encadré rouge vu au téléphone |
| T-3 | Téléphone, message de blocage | Le message de « Suivant » s'affichait derrière la fenêtre | CORRIGÉ (dans la fenêtre) |
| T-4 | Téléphone, Admin Projet → Comptes | L'Admin Projet crée un Utilisateur du Site mais n'a ensuite aucune action dessus (règle serveur : il ne gère que les Admins Site) | DÉCIDÉ (oui) puis ESSAYÉ TÉLÉPHONE : Modifier, Archiver, Restaurer, Réinitialiser sur Awa Essai, tous enregistrés sur le serveur |
| T-5 | Téléphone, Comptes | Le bouton « + » recouvre les trois points de la dernière fiche | ESSAYÉ TÉLÉPHONE |
| T-6 | Projet (site + téléphone + serveur) | Stock de sécurité du projet en mois entiers (1 à 24) alors que D-06 impose 0,25 / 0,5 / 0,75 / 1 / 1,5 / 2 | ESSAYÉ TÉLÉPHONE (0,25 à 2 mois ; serveur 3 / 1 / 0,5) |
| T-7 | Téléphone, Coordination → Projets | La fiche projet ne réagit pas au toucher ; la configuration médicale n'est que dans « Configuration des projets » | ESSAYÉ TÉLÉPHONE |
| T-8 | Téléphone, Coordination → Liste standard → Modifier | Erreur « Too many elements » : deux copies de la liste sur le téléphone | ESSAYÉ TÉLÉPHONE (brouillon v2 puis publié) |
| T-9 | Téléphone, Admin Projet → Comptes → Réinitialiser | Aucune confirmation : un seul toucher bloquait le compte | ESSAYÉ TÉLÉPHONE (confirmation, Annuler ne change rien) |
| T-10 | Téléphone, Réception | « Acceptée » restait à 2 quand on tapait 20 en « Livrée » | ESSAYÉ TÉLÉPHONE |
| T-11 | Téléphone, formulaires | Après un choix dans une liste, le clavier revenait et la page remontait | ESSAYÉ TÉLÉPHONE |
| T-12 | Téléphone, Dispensation → Nouveau patient | Refus du serveur (ex. code déjà pris) : fenêtre fermée, saisie perdue, aucun message | ESSAYÉ TÉLÉPHONE (fenêtre rouverte avec la saisie et le message) |
| T-13 | Téléphone, Nouveau patient / Nouvel inventaire | Date à taper en « AAAA-MM-JJ » | ESSAYÉ TÉLÉPHONE (calendrier, JJ/MM/AAAA, case commune `AppDateField`) |
| T-14 | Téléphone, Nouvelle ordonnance | Posologie facultative sur le téléphone mais exigée par le serveur : ordonnance refusée sans message | ESSAYÉ TÉLÉPHONE (posologie obligatoire, saisie gardée si refus) |
| T-15 | Téléphone, formulaires cliniques | « Champ obligatoire » restait affiché après avoir rempli le champ | ESSAYÉ TÉLÉPHONE |
| T-16 | Serveur, tous les formulaires | Messages d'erreur standard en clé brute (« validation.unique ») : pas de fichier français | ESSAYÉ TÉLÉPHONE (« Cette valeur du champ code est déjà utilisée. ») |
| T-17 | Téléphone, Inventaires, Stocks, Lots | États en anglais (« draft », « counting », « submitted », « available »), dates « 2027-12-22T00:00:00.000000Z », quantités « 100.0000 », type « opening » | ESSAYÉ TÉLÉPHONE |
| T-18 | Téléphone, hors ligne | Patient créé sans Internet absent de la liste ; bandeau « dispensation(s) » ; page Synchronisation « clinical » | ESSAYÉ TÉLÉPHONE (visible « En attente d’envoi », puis synchronisé) |
| T-19 | Téléphone, menu latéral | « Déconnexion » caché sous les boutons d'Android | ESSAYÉ TÉLÉPHONE |
| T-20 | Téléphone, Utilisateur du Site | Boutons proposés sans le droit (Nouveau patient, Nouveau mouvement, Nouvelle réception, Nouvel inventaire) ; page Inventaires « Accès impossible » et liste vide | ESSAYÉ TÉLÉPHONE (boutons cachés selon les droits, liste visible) |
| T-21 | Site, FOSA (Admin Projet) | Création en 4 étapes : Continuer à vide refusé, Précédent garde la saisie, enregistrement | ESSAYÉ SITE (CSI Web Essai créée) |
| T-22 | Téléphone, Dispensation → photo de l'ordonnance | Android ferme PharmaCare pendant la photo (téléphone qui manque de mémoire) : retour au tableau de bord, patient, étape et photo perdus | CORRIGÉ (`DispensationDraft` : la remise reprend à l'étape Ordonnance, photo récupérée ; effacée à la déconnexion) puis ESSAYÉ TÉLÉPHONE : Android a fermé PharmaCare à 14:05:51 caméra ouverte, la remise a repris à l'étape Ordonnance avec TESTEUR Recette |
| T-23 | Téléphone, tout envoi avec photo (dispensation) | « Valider la dispensation » ne faisait rien : le serveur refusait « false » (« doit être vrai ou faux »), et le message ne se voyait pas | CORRIGÉ (vrai/faux envoyés en 1/0 dans `offline_request_data.dart` ; message pour toute autre erreur) puis ESSAYÉ TÉLÉPHONE : DIS-1797944967924 enregistrée avec la photo, LOT-R1 98 → 94 (FEFO) |
| T-24 | Inventaire soumis (serveur, site, téléphone) | Avant : personne ne pouvait le valider, et le stock restait gelé. **DÉCIDÉ (porteur, 22/12/2026) : l'Admin Projet valide ou refuse.** Serveur : droit `inventories.validate` (matrice + migration), module Inventaires ouvert à l'Admin Projet en lecture et validation seulement (créer, démarrer, compter et soumettre restent à la FOSA, refus 403). Site : boutons « Valider et rapprocher » et « Rejeter » (motif obligatoire), pas de « + Nouvel inventaire ». Téléphone : onglet « Inventaires », ligne « À traiter » sur l'accueil, écart lot par lot, « Valider » (avec confirmation) et « Refuser » (motif de 5 signes au moins). Tests : `ProjectAdminValidatesInventoriesTest` (3), `inventory_validation_test.dart` (3). | **ESSAYÉ** sur la copie : fosa soumet (100 → compté 95) ; projet valide sur le téléphone → stock 95, plus gelé ; fosa en refait un (90), projet le rejette sur le site → fosa voit « Refusé » et le motif, stock reste 95. |
| T-25 | Menu Admin Site (site + téléphone) | « Inventaires & commandes » ne menait qu'aux inventaires | DÉCIDÉ (renommé « Inventaires ») puis ESSAYÉ TÉLÉPHONE |
| T-26 | Réceptions (site + téléphone + serveur) | Un médicament hors Liste standard pouvait être reçu | DÉCIDÉ (refusé, « ajoutez-le d’abord à la Liste standard ») puis ESSAYÉ TÉLÉPHONE : AMOX retiré de la Liste → refus avec message, saisie gardée ; liste proposée = PARA seul. Test `ReceiptStandardListTest` |
| T-27 | Réinitialiser le mot de passe en ligne (site + téléphone) | Mot de passe provisoire que personne ne voyait | DÉCIDÉ (la personne choisit elle-même) : l’ancien est bloqué et un e-mail français « Choisir mon mot de passe » part ; sans Internet, H-2 inchangé. ESSAYÉ TÉLÉPHONE (message « … a reçu un e-mail ») et SITE (lien → mot de passe choisi → connexion OK). Test `ManagedPasswordResetTest` ; e-mail « Mot de passe oublié » aussi en français |
| T-28 | Téléphone, fenêtres de formulaire (réception, patient, ordonnance, inventaire, mouvement, commande) | La croix ou « Annuler » fermait sans prévenir et perdait la saisie | CORRIGÉ (`AppChangesScope`, commun) puis ESSAYÉ TÉLÉPHONE (réception : croix ; patient : Annuler) |
| T-29 | Site ↔ téléphone | Écarts d’affichage (états anglais, « .0000 », dates sans année, « Nouvelle commande » sans le droit) et de couleurs (boutons grisés, cases en sombre, couleurs écrites en dur) | CORRIGÉ par deux agents (`Display.php`, CSS) ; test `WebMobileParityTest` et test des couleurs du téléphone élargi ; mode sombre regardé sur le site |

## Téléphone — organisation (agent 1)

| # | Où | Défaut | État |
|---|---|---|---|
| M-1 | facilities_page (Admin Projet) | « Suivant » muet à l'étape Classification ; bloqué si la Coordination n'a pas réglé populations/pathologies | CORRIGÉ (agent, tests auto OK) |
| M-2 | facilities_page hors ligne | Options vides = formulaire vide au lieu du message « connectez-vous une première fois » | CORRIGÉ (agent, tests auto OK) |
| M-3 | facilities_page (Coordination) | Passe en mode Admin Projet ; 404 sur les options ou 422 sans `project_ids` ; message faux | CORRIGÉ (agent, tests auto OK) |
| M-4 | coordination_account_sheet | Pas de défilement : clavier ouvert = bouton « Créer le compte » caché ; pas d'Annuler ni de garde-fou | À FAIRE |
| M-5 | coordination_account_sheet hors ligne | Rôles vides : la fenêtre se ferme sans rien dire | À FAIRE |
| M-6 | scoped_users_page | « Synchroniser maintenant » en erreur bloque la fenêtre pour toujours | À FAIRE |
| M-7 | facilities/projets/sites/users | Erreur non-Dio : bouton qui tourne sans fin | FOSA CORRIGÉ, reste À FAIRE |
| M-8 | facilities_page, scoped_sites_page | Archiver/Restaurer département/pharmacie/site sans message d'erreur ni de réussite | FOSA CORRIGÉ, sites en cours |
| M-9 | facilities_page | Choix V1 absents du brouillon : Annuler ne demande pas confirmation | CORRIGÉ (agent, tests auto OK) |
| M-10 | facilities_page | Résumé V1 faux (« Niveau : — », « Centre de santé ») | CORRIGÉ (agent, tests auto OK) |
| M-11 | projets, coordination, sites, bailleurs, config médicale | Annuler/croix sans confirmation | À FAIRE |
| M-12 | organization_creation_page | Annuler à l'étape 1 sans confirmation | À FAIRE |
| M-13 | Création d'organisation hors ligne | Impossible (appel direct) | À FAIRE (hors ligne) |
| M-14 | Actions Coordination hors ligne | Valider/refuser/suspendre FOSA, comptes, config médicale : impossibles | À FAIRE (hors ligne) |
| M-15 | coordination_page | Bouton « + » mal affiché après glissement d'onglet | À FAIRE |
| M-16 | facilities_page | Tirer pour actualiser ne recharge rien | CORRIGÉ (agent, tests auto OK) |
| M-17 | change_password_page | Message faux hors ligne ; mauvaise page d'accueil | À FAIRE |
| M-18 | création de compte | Serveur injoignable : ne bascule pas sur H-2 | À FAIRE |

## Téléphone — opérations (agent 2)

| # | Où | Défaut | État |
|---|---|---|---|
| O-1 | receipts_page | « Enregistrer la réception » ne fait rien (Form des étapes 1-2 détruits) | CORRIGÉ (agent, tests auto OK) |
| O-2 | catalog_page Liste standard | « Enregistrer » muet sans produit ; erreur serveur = bouton bloqué | CORRIGÉ (agent, tests auto OK) |
| O-3 | catalog_page | « Proposer les produits » / ouverture sans gestion d'erreur | CORRIGÉ (agent, tests auto OK) |
| O-4 | inventaires hors ligne | Création invisible, « Démarrer » en double, faux « Inventaire soumis » | À FAIRE (hors ligne) |
| O-5 | réceptions hors ligne | Validation impossible, file à part non visible | À FAIRE (hors ligne) |
| O-6 | orders_page | Quantité vide/virgule = 0, erreur avalée, pas d'Annuler | CORRIGÉ (agent, tests auto OK) |
| O-7 | batches_page | Archiver/Restaurer/Ajouter sans gestion d'erreur | CORRIGÉ (agent, tests auto OK) |
| O-8 | batches_page | Roue sans fin si le chargement échoue | CORRIGÉ (agent, tests auto OK) |
| O-9 | Nouvelle ordonnance | Quantité non numérique = plantage silencieux | CORRIGÉ (agent, tests auto OK) |
| O-10 | Dispensation, Nouveau patient | 422 non attrapé, saisie perdue | CORRIGÉ (agent, tests auto OK) |
| O-11 | catalog_page | Archiver/Restaurer avale les refus | CORRIGÉ (agent, tests auto OK) |
| O-12 | inventaire sans lot | « Suivant » bloqué pour toujours | CORRIGÉ (agent, tests auto OK) |
| O-13 | Compenser hors ligne | Message trompeur | À FAIRE |
| O-14 | mouvement, réception | Bouton bloqué sur certaines erreurs | CORRIGÉ (agent, tests auto OK) |
| O-15 | mouvement hors ligne | Faux « stock recalculé » | CORRIGÉ (agent, tests auto OK) |
| O-16 | Liste standard, Modifier | Repart de zéro ; plantage possible | CORRIGÉ (agent, tests auto OK) |
| O-17 | Modifier un lot (produit inactif) | Plantage | CORRIGÉ (agent, tests auto OK) |
| O-18 | mouvement | Changer la nature laisse « Nouveau lot » à moitié | CORRIGÉ (agent, tests auto OK) |
| O-19 | réception | Date à taper en AAAA-MM-JJ | CORRIGÉ (agent, tests auto OK) |
| O-20 | file hors ligne | 502/503 rejetés au lieu d'être mis en attente | À FAIRE |
| O-21 | Synchronisation | Cas limites (déjà en cours, abandon) | À FAIRE |
| O-22 | Liste standard Admin Projet | Roue sans fin sans utilisateur en cache | CORRIGÉ (agent, tests auto OK) |
| O-23 | dispensation, inventaires | Messages derrière le voile | CORRIGÉ (agent, tests auto OK) |
| O-24 | Réglages organisation hors ligne | Message trompeur | À FAIRE |

## Site (agent 3)

| # | Où | Défaut | État |
|---|---|---|---|
| W-1 | Configuration étape 11 | Formulaire dans un formulaire : « Charger ce compte » envoie le mauvais | À FAIRE |
| W-2 | Configuration étape 2 Mission | « Enregistrer et continuer » ne passe jamais à l'étape 3 (bouton désactivé avant l'envoi) | À FAIRE |
| W-3 | Comptes (Admin Projet) | Création d'un Utilisateur Site impossible (FOSA cachée mais exigée) | À FAIRE |
| W-4 | FOSA | Refus du serveur : la fenêtre revient à l'étape 1 sans message | À FAIRE |
| W-5 | Configuration étapes 4-10 | « Vérifiez les champs signalés » sans champ signalé | À FAIRE |
| W-6 | Organisations, Rôles | La fenêtre ne se rouvre pas après une erreur | À FAIRE |
| W-7 | Coordination « Ajouter un projet » | Ouvre une fenêtre puis quitte la page | À FAIRE |
| W-8 | Configuration Organisations | Bouton sans fenêtre pour certains rôles | À FAIRE |
| W-9 | Inventaires | « Soumettre » perd le comptage saisi | À FAIRE |
| W-10 | Réceptions | Après une erreur, lignes perdues | À FAIRE |
| W-11 | /users/create | Page ancienne, création impossible | À FAIRE |
| W-12 | /facilities/create | Page ancienne, création impossible | À FAIRE |
| W-13 | Dispensation | Fenêtres non rouvertes ; produit dispensé ≠ produit prescrit possible | À FAIRE |
| W-14 | Projets | Balise mal fermée ; mauvaise fenêtre rouverte | À FAIRE |
| W-15 | Configuration médicale | Niveau décoché envoie encore ses choix | À FAIRE |
| W-16 | configuration/steps/organization | Fichier inutilisé avec sélecteur faux | À FAIRE |
| W-17 | Assistant configuration | Compteur « sur 11 » au lieu de 12 | À FAIRE |

## Encore à faire ou à décider (22/12/2026)
- Dispensation : essayée de bout en bout le 22/12/2026 (photo prise par le porteur). Petit défaut : quantités affichées « 4.0 » au lieu de « 4 » dans la remise.
- Petits défauts notés, non corrigés : étapes du site FOSA toutes de la même couleur ; « Précédent » à droite à l'étape Résumé du site ; « Démarrer et geler le stock » et « Soumettre » sans confirmation ; « Retour » de la dispensation sans confirmation ; « Annuler » des formulaires cliniques sans confirmation ; « Champ obligatoire » qui reste affiché dans le formulaire Organisation (Sago) ; pages Synchronisation, Rapports, Historique sans bouton de menu en haut ; ancien code de réception en commentaire (`_ReceiptLineCard`) à supprimer.
- Site : la confirmation de « Réinitialiser » n'a pas pu être cliquée (aucun compte d'essai n'a ce droit sur la copie).

