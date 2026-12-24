# État fonctionnel du projet — Web et mobile

**Date de l’inventaire : 15 décembre 2026**  
**Périmètre examiné :** routes et vues Laravel (Web), routes et écrans Flutter (mobile), permissions / menus, services, API, documentation produit et feuille de route V1.

## Comment lire cet état

- **En place dans le code** : écran et/ou endpoint métier existent. Cela ne signifie pas à lui seul que le parcours est validé sur téléphone ou prêt pour la production.
- **Partiel / à recetter** : une partie du parcours existe, ou le document de référence indique que la recette, une règle ou un écran reste à finaliser.
- **À faire** : fonctionnalité absente, provisoire, ou explicitement planifiée mais pas encore réceptionnée.
- **Hors V1** : prévu dans une version ultérieure selon le cadrage actuel.

Les rôles métier identifiés sont : **Admin Sago**, **Admin Coordination**, **Admin Projet**, **Admin Site** et **Utilisateur Site**. L’autorisation réelle doit toujours respecter le rôle, la permission et le périmètre de données.

> Ce document est un état de l’implémentation observée, pas une attestation de recette. La feuille de route `docs/feuille-de-route-v1.md` est le document de pilotage le plus récent repéré ; elle indique encore plusieurs niveaux V1 à faire. Des audits plus anciens (`docs/14`, `docs/19`) décrivent un état antérieur et ne doivent pas être pris comme photographie actuelle.

## Synthèse générale

| Domaine | Web | Mobile | État global |
|---|---|---|---|
| Connexion, profil, changement / récupération de mot de passe | Présent | Présent | En place ; recette complète multi-appareils à confirmer |
| Gouvernance des 5 rôles et scopes | Middleware, permissions, politiques et menus | Filtrage d’accès et routes protégées, données de rôle | En place dans le socle ; tests de cloisonnement finaux encore prévus |
| Configuration de la plateforme et des organisations | Présent | Présent | En place pour l’administration Sago et la configuration Coordination |
| Configuration projet et référentiels médicaux | Présent | Présent | En place ; certains ajustements de maquettes et listes restent au niveau 6 |
| FOSA, équipes, comptes et supervision Coordination | Présent | Présent | Parcours substantiels ; conformité finale aux maquettes / recette mobile encore à terminer |
| Stocks, réceptions, lots, inventaires, commandes | Présent | Présent | Parcours métier présents ; règles V1 et recettes terrain restent à fermer |
| Patients, ordonnances et dispensation | Présent | Présent | Parcours présents ; capture téléphone, règles de validation et cadrage V1 incomplets |
| Rapports et notifications | Présent | Présent | Rapports opérationnels / notifications présents ; analyses de base V1 restent planifiées |
| Mode hors ligne et synchronisation | États locaux, opérations différées et synchronisation | Base Drift et file locale présentes | Partiel : conflits, supervision, chiffrement et scénarios complets restent au niveau 10 |
| Formation, mises à jour applicatives | — | — | Hors V1, prévus en V4 dans l’audit fonctionnel |

## État par rôle

### 1. Admin Sago (propriétaire de la plateforme)

**Périmètre attendu :** plateforme et référentiels communs. Pas d’accès aux données de santé opérationnelles des FOSA.

| Fonction | Web | Mobile | Reste à faire / remarque |
|---|---|---|---|
| Tableau de bord Sago | En place | En place (accueil Sago) | Vérifier les indicateurs et la recette par rapport aux maquettes ; aucun accès aux stocks ou dossiers patients ne doit être ouvert. |
| Organisations : liste, création et gestion des accès initiaux | En place | En place | Recette fonctionnelle et règles d’activation / suspension à confirmer. |
| Journal d’audit, activités suspectes, déblocage et désactivation des comptes Coordination | En place | En place | Séance 13. Seuils des alertes à valider. |
| Désarchiver une organisation ou une coordination | En place | Organisation seulement | Séance 13. |
| Standards de plateforme, affectation aux organisations et historique | En place | En place | Parcours documenté et historique présents ; vérifier l’import/export et la restauration sur les cas réels. |
| Assistance de configuration aux organisations | En place | En place | Vérifier le traitement des erreurs et les droits de lecture/écriture dans la recette. |
| Profil, langue, sécurité de session | En place | En place | Finaliser la recette complète sécurité / appareils. |
| Formation en ligne et diffusion des mises à jour | À faire | À faire | Hors V1 (V4). |
| Consultation transversale des FOSA | Partiel | Partiel | À cadrer en consultation seulement ; la validation des FOSA revient à l’Admin Coordination. |

**Menu mobile attendu :** Tableau de bord, Configuration, Organisations, Standards & Référentiels, Assistance, Historique, Profil (filtrés par permissions).

### 2. Admin Coordination

**Périmètre attendu :** son organisation / coordination, ses missions et projets, les FOSA associées et leur gouvernance. C’est le rôle responsable de valider ou refuser les nouvelles FOSA dans le cadrage courant.

| Fonction | Web | Mobile | Reste à faire / remarque |
|---|---|---|---|
| Tableau de bord Coordination | En place | En place | Les indicateurs d’analyse de stock sont explicitement reportés au niveau 9 ; afficher « disponible avec les analyses de base » plutôt que des chiffres incomplets. |
| Ma Coordination : projets/programmes, FOSA à valider, FOSA/comptes, comptes Coordination, journal | En place | En place | Les écrans et API sont présents ; feuille de route niveau 3 encore « en cours » et recette de conformité aux maquettes à terminer. |
| Valider / refuser une FOSA, avec motif | En place | En place | Recetter les statuts, notifications, retour en attente après correction et journal d’audit. |
| Débloquer un compte après 5 erreurs, activités suspectes de sa mission | En place (onglet Journal) | Déblocage en place, alertes à faire | Séance 13. |
| Suspendre / réactiver FOSA et comptes | En place | En place | Vérifier les règles de révocation de session et le traitement des opérations hors ligne antérieures à la suspension. |
| Gérer missions, projets, bailleurs et programmes | En place | En place | Le niveau 2 signale encore la simplification du parcours projet/programme et la suppression de doublons de navigation. |
| Configuration médicale projet (niveaux, populations, pathologies) | En place | En place | Vérifier le référentiel « Programme Laboratoire », les choix niveau × population et la conformité aux maquettes. |
| Listes standard et référentiels | En place | En place | Fait : produits, codes-barres, import Excel (site). Reste au niveau 6 : décocher un article par FOSA et cas hors liste. |
| Analyse transversale (CMM, ruptures, péremption, surstock) | À faire / partiel | À faire / partiel | Développement des analyses V1 au niveau 9, filtres projet/période/ONG-bailleur et résultats mobiles hors ligne. |
| Profil et paramètres | En place | En place | Mode clair/sombre prévu au niveau 4. |

**Menu cible selon la feuille de route :** Tableau de bord, Ma Coordination, Référentiels, Liste Standard, Profil. L’entrée Analyses ne doit être activée qu’une fois le module réellement livré.

### 3. Admin Projet

**Périmètre attendu :** un projet, ses FOSA et équipes ; lecture des paramètres/configurations décidés par la Coordination, gestion de ses FOSA et comptes après validation.

| Fonction | Web | Mobile | Reste à faire / remarque |
|---|---|---|---|
| Tableau de bord projet | En place | En place | Compléter par les indicateurs fiables du niveau 9 ; éviter les chiffres provisoires. |
| Mon projet : identité, bailleurs/programmes, configuration médicale, approvisionnement | En place | En place | Vérifier l’écran final de supervision et l’accès hors ligne avec date de dernière synchronisation. |
| FOSA du projet : consultation, création et gestion | En place | En place | Les écrans spécifiques Admin Projet sont planifiés au niveau 5, encore à faire selon la feuille de route. Vérifier statuts, champs et maquettes. |
| Validation Coordination avant activation de la FOSA | En place côté règles | En place côté règles | Recetter l’impossibilité de créer/utiliser les comptes avant validation et le circuit refus → correction → nouvelle validation. |
| Comptes Admin Site et Utilisateur Site | En place / partiel | En place / partiel | Confirmer création des deux types, limites de modification, suspension/archivage et journaux. |
| Liste standard et configuration visible | En place | En place | Ajustements V1 du niveau 6 restent à livrer. |
| Stocks et transactions opérationnelles | Accès limité par le contrat V1 | Accès limité par le contrat V1 | Le menu V1 Admin Projet ne doit pas exposer les transactions opérationnelles si la feuille de route ne l’autorise pas. |
| Journal, paramètres projet, supervision avancée | Partiel | Partiel | Certaines routes de journal / paramètres renvoient encore vers des vues provisoires ; finaliser selon les droits du scope. |

**Menu cible V1 :** Tableau de bord, Projet & FOSA, Liste Standard, Profil. L’équipe FOSA et les écrans FOSA peuvent apparaître comme onglets / sous-sections du projet plutôt que comme entrées du menu.

### 4. Admin Site

**Périmètre attendu :** un site de dispensation ; gestion de l’équipe opérationnelle et des opérations autorisées sur ce site.

| Fonction | Web | Mobile | Reste à faire / remarque |
|---|---|---|---|
| Tableau de bord site | En place | En place | Vérifier les agrégats strictement limités au site et compléter les analyses V1. |
| Stock, lots, mouvements, ajustements / transferts selon permissions | En place | En place | Recette des règles FEFO, stock non négatif, lots périmés, provenance ONG/bailleur et rôles opérationnels. |
| Réceptions et entrées en stock | En place | En place | Le champ obligatoire « origine ONG/Bailleur » fait partie du niveau 7 à livrer/recetter. |
| Dispensation et patients / ordonnances | En place | En place | Règles V1 à finaliser : destinations, date d’ordonnance, champs requis, pas de dispensation au-delà du stock, validation clinique masquée. |
| Inventaires et commandes | En place | En place | Workflows présents ; achever les tests d’isolation, validation, écarts et approbations. |
| Comptes Utilisateur Site | En place / partiel | En place / partiel | Vérifier délégation limitée aux seules permissions opérationnelles et traçabilité. |
| Capture photo d’ordonnance et scan code-barres | Partiel / à faire | À faire | Niveau 8 : caméra uniquement, compression/chiffrement, scan Android/iOS réel et tests code inconnu. |
| Synchronisation hors ligne | Partiel | Partiel | Niveau 10 : gestion des conflits et erreurs, chiffrement local, reprise sur coupure et statut de suspension. |
| Rapports opérationnels | En place | En place | Les rapports de base existent ; analyses CMM et vues complètes sont au niveau 9. |

### 5. Utilisateur Site

**Périmètre attendu :** un site ; opérations explicitement déléguées par l’Admin Site. Pas d’administration de comptes ni de configuration.

| Fonction | Web | Mobile | Reste à faire / remarque |
|---|---|---|---|
| Tableau de bord et consultation des listes utiles | En place | En place | Confirmer le menu effectif et le filtrage par site pour chaque endpoint. |
| Saisie des entrées en stock et inventaires | Partiel / à recetter | Partiel / à recetter | Décision fonctionnelle validée dans le dossier ; appliquer/recetter les permissions exactes, car les politiques actuelles peuvent encore réserver ces actions à l’Admin Site. |
| Dispensation / patients | Selon permission | Selon permission | Le droit est délégué au cas par cas ; confirmer les actions précises autorisées et les limites côté serveur. |
| Commandes, rapports et notifications | Selon permission | Selon permission | Vérifier que les vues respectent la permission attribuée, sans exposer les fonctions d’administration. |
| Gestion utilisateurs, rôles, configuration | Non autorisé | Non autorisé | À conserver comme interdiction serveur, même si une route est appelée directement. |
| Hors ligne et synchronisation | Partiel | Partiel | Même prérequis que l’Admin Site : niveau 10 et recette réelle Android/iOS. |

## Fonctions transversales : état et reste à faire

| Chantier | Déjà présent dans le code | Reste à faire pour le considérer terminé |
|---|---|---|
| Authentification / sécurité | Login Web et mobile, récupération de mot de passe, changement de mot de passe, politique unifiée, appareils / révocation, middleware et permissions | Recette sécurité finale, expiration/rotation des sessions selon le contrat retenu, tests de toutes les matrices de rôle et périmètre. |
| Configuration | Assistant de configuration Web, centre de contrôle, configuration organisation/mission/projet et API de configuration | Parcours mobile de l’assistant et achèvement réellement lié à la validation des données ; simplification du parcours projet/programme selon niveau 2. |
| Catalogue / listes standard | Référentiels, produits, versions de listes, import/export et génération depuis la configuration médicale | Compléments du niveau 6 : Programme Laboratoire, ajustement par FOSA, import Excel cible, lien code-barres et règle des produits reçus hors liste. |
| Stocks | Ledger de mouvements, lots, réceptions, FEFO, transferts, quarantaines / blocages et ajustements compensatoires | Règles complètes d’origine ONG/bailleur, validations métier V1, scénarios multi-utilisateurs et cohérence hors ligne. |
| Dispensation | Patients, ordonnances, lignes, délivrance, suggestion FEFO et retour | Finir le cadrage et la recette des règles du niveau 7 ; la capture téléphone est séparée au niveau 8. La validation clinique est masquée en V1. |
| Inventaire / commandes | API, vues Web et écrans mobiles pour les workflows de comptage / validation et commande / approbation / préparation | Tests de bout en bout, permissions de l’Utilisateur Site, gestion des écarts et intégration fiable au stock. |
| Rapports / analyses | API et écran mobile de rapports opérationnels | Analyses de base définies (CMM, jours de rupture, pré-rupture, risque de péremption, surstock, dormants, pré-périmés), filtres et dates de fraîcheur : niveau 9. |
| Notifications | Centre Web et écran mobile ; API | Vérifier couverture des événements, préférences, lecture/non-lu, et absence de doublons après synchronisation. |
| Offline-first | Base locale Drift, repository local-first, file d’opérations différées, services de synchronisation et tests associés | Chiffrement de la base et des pièces jointes, conflits, opérations en échec, reprise après coupure, suspension, historique et supervision : niveau 10. |
| Interface et accessibilité | Design system commun, composants Web/mobile, charte couleur et typographie | Mode clair/sombre prévu au niveau 4 ; recette tablette/téléphone, accessibilité, tailles tactiles et conformité aux maquettes. |
| Exploitation / déploiement | Configuration Android/iOS et pipeline Codemagic | Niveau 12 : serveur HTTPS, sauvegardes/restauration testées, surveillance, documentation utilisateur, formation et pilote FOSA. |

## Priorités restantes recommandées

L’ordre ci-dessous reprend la feuille de route V1 et rend visible la dépendance des chantiers :

1. **Fermer le niveau 1** : traiter les points ouverts, les scénarios hors ligne déjà prévus et les éléments de compilation mobile.
2. **Terminer structure et conformité (niveau 2)** : supprimer les doublons de navigation, confirmer les menus par rôle et garder les endpoints refusés côté serveur.
3. **Réceptionner la Coordination (niveau 3)** : maquettes Web/mobile, validation/refus, suspension, comptes, journaux et cas hors ligne.
4. **Livrer le mode clair/sombre et les écrans Admin Projet (niveaux 4–5).**
5. **Finaliser listes standard et règles opérationnelles des FOSA (niveaux 6–7).**
6. **Terminer capture caméra / code-barres (niveau 8), puis analyses réelles (niveau 9).**
7. **Achever chiffrement et synchronisation robuste (niveau 10) avant les données réelles en FOSA.**
8. **Exécuter recette V1 complète sur les cinq rôles, Web, Android et iOS (niveau 11), puis préparer le déploiement (niveau 12).**

## Points à vérifier pendant la recette

- Le même compte ne peut ni changer son rôle, ni élargir son scope ; tout endpoint refuse les ressources hors périmètre.
- Pour chaque permission opérationnelle déléguée, vérifier précisément l’action autorisée de l’Utilisateur Site (notamment entrées en stock et inventaires).
- Les FOSA existantes restent validées lors de la migration ; une nouvelle FOSA suit le workflow en attente → validation/refus.
- L’Admin Sago ne voit aucune donnée opérationnelle de santé ; l’Admin Projet n’obtient que la supervision du projet autorisée.
- Les opérations hors ligne ne sont ni perdues ni dupliquées ; les conflits sont visibles et une suspension applique les règles convenues.
- Les chiffres du tableau de bord proviennent de données réelles du bon scope et sont accompagnés d’une date de fraîcheur lorsqu’ils sont issus du cache.
- Vérifier les parcours sur Web, Android et iOS et sur les largeurs téléphone / tablette ; la présence d’un écran Flutter seule ne vaut pas recette.

## Sources de référence

- `docs/feuille-de-route-v1.md` — ordre des travaux et états des niveaux V1.
- `docs/04-roles-permissions.md` — rôles et matrice fonctionnelle de référence (à maintenir alignée avec les décisions plus récentes).
- `docs/ameliorations/07-audit-cahier-des-charges.md` — règles détaillées, décisions et fonctions par rôle.
- `docs/ameliorations/02-registre-ameliorations-realisees.md` — livraisons historiques et changements de périmètre.
- `backend/config/pharmacare_v1.php`, `backend/routes/web.php`, `backend/routes/api.php` — disponibilité, routes et contrôles serveur.
- `mobile/lib/src/core/routing/app_router.dart`, `mobile/lib/src/core/access/application_access.dart` — écrans et accès mobiles.

