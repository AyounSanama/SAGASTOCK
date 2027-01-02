# Journal de travail — PharmaCare / SAGASTOCK

Ce fichier note **tout** ce que nous faisons : demandes, vérifications, propositions, décisions et modifications.

## Règles de travail (demandées par le porteur le 21/12/2026)

1. **Le porteur valide tout.** Claude constate et propose. Rien n'est modifié ni marqué « validé » sans son accord.
2. **Tout est noté ici**, en détail.
3. **Le vocabulaire de l'application est celui du document du porteur.** Tout écart est signalé, puis corrigé après accord.
4. **On part du métier (Domain-Driven Design)** : d'abord les mots et les règles, ensuite le code.
5. **On travaille avec Docker.**
6. **Le code est commenté en détail, ligne par ligne, avec des mots très simples.**
7. **Les recherches proposent des suggestions dès 3 caractères.**
8. À chaque sujet, on vérifie : règles métier, rôles, sécurité, fonctionnalités.

### Statuts utilisés

| Statut | Sens |
|---|---|
| CONSTAT | Vérifié dans le code, rien n'est changé |
| À VALIDER | Proposition qui attend la réponse du porteur |
| VALIDÉ | Accord du porteur, avec la date |
| FAIT | Modifié et testé |
| REFUSÉ | Proposition écartée par le porteur |

---

## 21/12/2026 — Séance 1 : état des lieux

**Demande :** vérifier la configuration d'une mission (module Admin Coordination), le vocabulaire, les règles métier, les rôles, la sécurité, les recherches, Docker et les commentaires.

**Méthode :** lecture du code et de la documentation. **Aucun code modifié.** Seul ce journal a été créé.

**Limite :** les tests n'ont pas pu être lancés, car le backend n'est pas installé sur ce PC (voir C-02). Aucun écran n'a été ouvert.

### Parcours actuel de configuration (portail Web)

| Étape | Qui | Ce qui est demandé |
|---|---|---|
| 1. Mission | Refusé à l'Admin Coordination | Pays, code, nom, dates, adresse, responsable, contacts |
| 2. Projet : informations générales | Admin Coordination | Code, nom, organisation de mise en œuvre, statut, code bailleur, code programme MoH, responsable, dates, description |
| 3. Projet : bailleur et programmes | Admin Coordination | Un seul bailleur, un ou plusieurs programmes |
| 4. Projet : approvisionnement | Admin Coordination | Périodicité de commande, délai de livraison, stock de sécurité |
| 5. Premier Admin Projet (facultatif) | Admin Coordination | Identité et accès |
| 6. Configuration médicale | Admin Coordination | Niveaux de soins, populations cibles, pathologies par population |
| 7. Liste Standard | Admin Coordination | Recommandations, puis choix des produits |

Après l'étape 5, l'application ouvre automatiquement l'étape 6.

### Constats

| N° | Sujet | Constat | Preuve | Statut |
|---|---|---|---|---|
| C-01 | Docker | Docker est installé sur le PC (29.9.3) mais il n'est pas démarré. Le projet ne contient aucun fichier Docker. | Recherche dans le dépôt | CONSTAT |
| C-02 | Installation locale | Le backend n'a ni `vendor` ni `.env` : il ne peut pas démarrer ici. | Dossier `backend/` | CONSTAT |
| C-03 | Base de données | Aucune base trouvée dans `backend/database`, ni la sauvegarde `D:/Sauvegardes/PharmaCare` citée dans le registre. Elles sont peut-être sur un autre PC. | Recherche de fichiers | À VALIDER : où est la base réelle ? |
| C-04 | Stock de sécurité du projet | La décision C-05 du 01/10 prévoit 0,25 / 0,5 / 0,75 / 1 / 1,5 / 2 mois pour les projets **et** les FOSA. C'est fait pour la FOSA. Le projet accepte encore des mois entiers : 1 à 12 à l'écran, 1 à 24 côté serveur. | `SaveProjectRequest.php:76`, `scope.blade.php:65`, `SaveHealthFacilityRequest.php:84` | À VALIDER |
| C-05 | Périodicité de commande | Décision : 1 à 12 mois. L'écran respecte la règle, mais le serveur accepte jusqu'à 24. | `SaveProjectRequest.php` | À VALIDER |
| C-06 | Recherches | Aucune suggestion à la frappe trouvée, ni sur le Web ni sur mobile. | Recherche dans `resources` et `mobile/lib` | À VALIDER |
| C-07 | Commentaires | Environ 350 lignes de commentaire sur 13 159 dans `backend/app`, et 206 sur 27 321 dans `mobile/lib`. | Comptage | À VALIDER |
| C-08 | Vocabulaire | « Formation sanitaire » et « FOSA » sont utilisés tous les deux, comme « Mission » et « Coordination ». Le glossaire ne définit aucun de ces mots. | `13-glossaire-terminologique-pharmacare.md` | À VALIDER avec le document du porteur |

### Sécurité du backend

**Déjà présent dans le code :** mots de passe contrôlés, connexion limitée à 6 essais par minute, compte vérifié à chaque requête, changement du mot de passe temporaire imposé, droits par rôle et par périmètre, comptes en lecture seule, en-têtes de protection.

**À renforcer (propositions, rien n'est fait) :**

| N° | Proposition | Priorité |
|---|---|---|
| S-A | Double authentification pour les administrateurs | Haute |
| S-B | Chiffrement des photos d'ordonnances sur le serveur (point S-12 de l'audit) | Haute |
| S-C | Réglages de production : HTTPS, cookies sécurisés, sessions chiffrées, démarrage refusé si le mode débogage est actif (S-08, S-13) | Haute |
| S-D | Limite du nombre de requêtes sur toute l'API, pas seulement sur la connexion | Moyenne |
| S-E | En-tête Content-Security-Policy | Moyenne |
| S-F | Policies pour les patients, ordonnances, dispensations, stocks et listes (S-10) | Moyenne, au fil des modules |
| S-G | Sauvegardes chiffrées, avec test de restauration | Haute, avant le pilote |

### En attente du porteur

- Le document décrivant les étapes de configuration d'une mission.
- L'emplacement de la base réelle (C-03).
- L'accord pour préparer Docker.

### Modifications de code

Aucune.

---

## 21/12/2026 — Séance 2 : document « CONFIGURATION MISSION APP SAGO » comparé à l'application

**Source :** `CONFIGURATION MISSION APP SAGO.docx`, fourni par le porteur. Deux rubriques : **Créer un projet** et **Compte**.

**Méthode :** lecture du code Web, serveur et mobile. Aucun écran ouvert, aucun test lancé (backend non installé sur ce PC). **Aucun code modifié.**

### Comparaison étape par étape

| N° | Document | Application aujourd'hui | Résultat | Statut |
|---|---|---|---|---|
| E-01 | Mission : liste déroulante de tous les pays | Pays de la coordination affiché, non modifiable. La mission est fixée avant, hors du formulaire de projet. | Différent | À VALIDER |
| E-02 | Organisation : nom de l'organisation ou du programme | Organisation affichée, plus un champ « Organisation / programme de mise en œuvre » | Conforme | À VALIDER |
| E-03 | Un projet pour chaque bailleur | Deux bailleurs sont refusés, mais **aucun bailleur est accepté**, même pour un projet actif | Partiel | À VALIDER |
| E-04 | Code bailleur / programme MoH (GFFO5, FH4, PNLT) | Deux champs présents, avec ces exemples, mais facultatifs. S'y ajoutent « Code projet » et le choix du bailleur : le même code peut être saisi plusieurs fois. | Partiel | À VALIDER |
| E-05 | Intitulé du projet | Libellé « Nom / titre du projet » (Web) et « Nom » (mobile) | Mot différent | À VALIDER |
| E-06 | Niveaux de soins en flèche déroulante | Arbre de cases à cocher, toujours ouvert | Différent | À VALIDER |
| E-07 | 6 niveaux : primaire, secondaire, PEC HIV, Paludisme, Malnutrition, Tuberculose | Les 6 existent. Les 4 programmes sont rangés sous le primaire **et** sous le secondaire, donc affichés deux fois (hiérarchie à 3 niveaux, DEC-01). | Partiel | À VALIDER |
| E-08 | Bouton d'ajout de service | « Ajouter un service » présent ; il ouvre une autre page | Conforme | À VALIDER |
| E-09 | Pour **chaque niveau** : adultes, femmes enceintes, enfants < 5 ans | Les 3 populations existent, mais sont choisies une seule fois pour tout le projet | Différent | À VALIDER |
| E-10 | Pathologies selon la population | Tableau pathologie × population. Toutes les pathologies sont proposées partout, et **aucune n'est fournie au départ**. | Partiel | À VALIDER |
| E-11 | La Liste Standard apparaît après la validation | Elle s'ouvre à part : il faut choisir une catégorie de formation sanitaire (absente du document), puis « Générer les produits » | Différent | À VALIDER |
| E-12 | Tableau de type Excel, produits cochés ou non | Lignes simples : case, nom, dosage, unité. Pas de vrai tableau. | Partiel | À VALIDER |
| E-13 | Ajuster la liste des produits | On peut décocher. **On ne peut pas ajouter** un produit non proposé. Après une nouvelle génération, tout est recoché. | Partiel | À VALIDER |
| E-14 | Seule la Coordination ajoute ou retire un produit | Contrôlé par le serveur (`ProjectPolicy::configure`) | Conforme | À VALIDER |
| E-15 | Périodicité de commande : 1 mois = 1 | Liste de 1 à 12 à l'écran, le serveur accepte jusqu'à 24 | Partiel | À VALIDER |
| E-16 | Délai de livraison : 1 mois = 1 | Idem | Partiel | À VALIDER |
| E-17 | Stock de sécurité : 1 mois = 1 | Mois entiers : conforme au document, mais contraire à la décision du 01/10 (0,25 à 2 mois), déjà appliquée aux FOSA | Contradiction | À VALIDER |
| E-18 | Compte : informations personnelles, identifiant et sécurité | Présents | Conforme | À VALIDER |
| E-19 | Rôle « formation sanitaire » retiré | Retiré | Conforme | À VALIDER |
| E-20 | Rôles possibles : Admin Projet ou autre Admin Coordination sans modification | Les deux, avec lecture seule contrôlée par le serveur | Conforme | À VALIDER |
| E-21 | Projet choisi dans une liste déroulante | Présent sur le Web et le mobile | Conforme | À VALIDER |

### Problèmes trouvés pendant la vérification

| N° | Problème | Preuve | Statut |
|---|---|---|---|
| P-01 | **La Liste Standard proposée risque d'être vide.** L'application propose un produit seulement s'il est relié à un niveau de soins (et, au besoin, à une population et une pathologie). Aucun écran, ni Web ni mobile, ne permet de créer ce lien : il n'existe qu'une route d'API que rien n'appelle. | `StandardListGenerationService.php:36`, `routes/api.php:258` | À VALIDER |
| P-02 | Sur le Web, enregistrer ou valider une Liste Standard **ne laisse aucune trace** dans le journal d'audit. L'API, elle, l'enregistre. | `Web/ProjectStandardListController.php` | À VALIDER |
| P-03 | Le choix « Projet bailleur / Programme national » existe côté serveur, mais je ne l'ai pas trouvé dans les formulaires de projet. | `Project.php:22`, `scope.blade.php` | À VALIDER |

### Vocabulaire

| Document | Application | Proposition |
|---|---|---|
| Intitulé du projet | Nom / titre du projet, Nom | Intitulé du projet |
| Mission | Coordination / Pays, Coordination pays | Mission (pays) |
| Admin coordination sans modification | Admin Coordination (lecture seule) / Coordination (lecture seule) | Admin Coordination (lecture seule), partout |
| Programme PEC HIV | Programme PEC VIH | Garder VIH (français) |
| MoH programs | Code programme du Ministère de la Santé | Garder le français |
| Pregnant Women, Children < 5 | Femmes enceintes, Enfants < 5 ans | Garder le français |
| Standard list | Liste standard / Liste Standard | Liste Standard, partout |

### Questions posées au porteur

Q1 pays de la mission · Q2 stock de sécurité · Q3 populations par niveau · Q4 programmes affichés deux fois · Q5 catégorie de formation sanitaire · Q6 qui relie les produits aux pathologies.

### Modifications de code

Aucune.

---

## 21/12/2026 — Séance 3 : outils, base de données et méthode

### Décisions du porteur

| N° | Décision | Statut |
|---|---|---|
| D-01 | Appliquer les propositions de sécurité S-A à S-G (séance 1) | VALIDÉ le 21/12/2026 ; les outils restent à valider |
| D-02 | Avancer **une fonctionnalité à la fois** | VALIDÉ le 21/12/2026 |
| D-03 | Pour chaque fonctionnalité, indiquer : l'API, le fichier où elle est réglée, la page Web et la page Android | VALIDÉ le 21/12/2026 |
| D-04 | Claude teste tout avant de dire que c'est bon ; le porteur teste ensuite lui-même | VALIDÉ le 21/12/2026 |

Les 6 questions de la séance 2 n'ont pas encore de réponse.

### Bases de données (À VALIDER)

- **Serveur : PostgreSQL.** C'est déjà la base prévue par l'architecture.
- **Téléphone : SQLite chiffrée** (Drift + SQLite3 Multiple Ciphers, décision du 02/10). PostgreSQL est un serveur : il n'est pas fait pour tourner dans une application mobile.
- **Lien entre les deux :** l'API Laravel. Le téléphone ne se connecte jamais directement à PostgreSQL.

### Outils proposés (À VALIDER)

| Besoin | Outil |
|---|---|
| Environnement | Docker Compose : PHP / Laravel, Nginx, PostgreSQL, Redis, Mailpit |
| Double authentification (S-A) | Codes TOTP, bibliothèque `pragmarx/google2fa` |
| Photos chiffrées (S-B) | Chiffrement de Laravel (AES-256), clé dédiée |
| Production (S-C) | HTTPS Let's Encrypt, contrôle des réglages au démarrage |
| Limite de requêtes (S-D) | RateLimiter de Laravel + Redis |
| Content-Security-Policy (S-E) | `spatie/laravel-csp` |
| Droits (S-F) | Policies de Laravel |
| Sauvegardes (S-G) | `pg_dump` + `restic` |
| Contrôles | PHPUnit, `flutter test`, `composer audit`, `npm audit`, `gitleaks` |
| Tests de l'API | Postman |

### Constats de cette séance

| N° | Constat | Preuve | Statut |
|---|---|---|---|
| C-09 | **Les recherches changeront avec PostgreSQL.** Le code utilise `like` 38 fois. SQLite ignore majuscules et minuscules (lettres sans accent), PostgreSQL non : « paracetamol » ne trouverait pas « Paracetamol ». À corriger avant le passage à PostgreSQL. | Recherche dans `backend/app` | À VALIDER |
| C-10 | Les tests du serveur utilisent SQLite en mémoire. Il faut aussi les lancer sur PostgreSQL. | `backend/phpunit.xml` | À VALIDER |
| C-11 | Mot de passe : 6 caractères minimum. Proposition : 12 pour les administrateurs. | `backend/app/Support/PasswordPolicy.php` | À VALIDER |
| C-12 | Les connexions, réussies ou échouées, ne sont pas inscrites au journal d'audit. | `AuthController` Web et API | À VALIDER |

### Fiche F-01 — Connexion

| Élément | Où |
|---|---|
| API | `POST /api/v1/auth/login`, `GET /api/v1/auth/me`, `POST /api/v1/auth/logout` |
| Route API | `backend/routes/api.php` |
| Code API | `backend/app/Http/Controllers/Api/V1/AuthController.php` |
| Route Web | `GET` et `POST /login` dans `backend/routes/web.php` |
| Code Web | `backend/app/Http/Controllers/Web/AuthController.php` |
| Page Web | `backend/resources/views/auth/login.blade.php` |
| Page Android | `mobile/lib/src/features/auth/presentation/login_page.dart` |
| Appel depuis Android | `mobile/lib/src/features/auth/data/auth_service.dart` |
| Adresse du serveur | `mobile/lib/src/core/config/app_config.dart` |
| Mot de passe | `backend/app/Support/PasswordPolicy.php` |
| Tests | `AuthenticationTest`, `AuthSessionTest`, `SessionSecurityTest`, `SecurityHardeningTest` ; mobile : `auth_network_error_test` |

| Test à faire | Résultat attendu |
|---|---|
| Bon identifiant et bon mot de passe | Ouverture du tableau de bord du rôle |
| Mauvais mot de passe | « Identifiants incorrects. » |
| 5 mauvais mots de passe sur un compte | Compte verrouillé 15 minutes |
| Plus de 6 essais en une minute | Refus (erreur 429) |
| Compte désactivé, bon mot de passe | « Ce compte est désactivé. » |
| Compte neuf avec mot de passe temporaire | Changement du mot de passe imposé |

**État des tests : non lancés** (backend non installé sur ce PC). La fiche vient de la lecture du code.

### Modifications de code

Aucune.

---

## 21/12/2026 — Séance 4 : socle Docker, agents et contrôle de sécurité

### Décisions du porteur

| N° | Décision | Statut |
|---|---|---|
| D-05 | On garde **SQLite** partout. PostgreSQL est abandonné : C-09 et C-10 ne s'appliquent plus. | VALIDÉ |
| D-06 | Q1 pays fixé · Q2 stock de sécurité de 0,25 à 2 mois · Q3 populations pour chaque niveau de soins · Q4 programmes PEC affichés une seule fois · Q5 catégorie de FOSA retirée de l'étape Liste Standard | VALIDÉ |
| D-07 | Q6 : l'Admin Coordination relie les produits aux pathologies | VALIDÉ |
| D-08 | Créer l'environnement Docker « PharmaCare » (Docker impose les minuscules : `pharmacare`) | VALIDÉ |
| D-09 | Répartir le travail entre plusieurs agents | VALIDÉ |

### Fichiers créés

| Fichier | À quoi il sert |
|---|---|
| `compose.yaml` | Le plan : quels services démarrent, et comment |
| `docker/php/Dockerfile`, `docker/php/pharmacare.ini` | Fabriquer et régler PHP 8.4 |
| `docker/nginx/pharmacare.conf` | L'entrée du site ; bloque les fichiers secrets |
| `docker/outils/preparer.sh` | Installe les bibliothèques ; crée la base **seulement si elle n'existe pas** |
| `docker/outils/env.modele` | Le modèle des réglages |
| `.gitattributes` | Garde les scripts lisibles par Linux |
| `backend/.env` | Les réglages et secrets de ce PC (jamais dans Git) |

Le code de l'application n'a pas été modifié. La base Docker est **neuve** : elle ne contient pas les anciennes données (voir C-03).

- Site : http://localhost:8090 — e-mails d'essai : http://localhost:8026
- Les tests n'ont pas accès au coffre de la base (`donnees`).

### Vérifié par de vraies requêtes

Site et API répondent ; connexion Web et API réussies ; changement du mot de passe temporaire imposé ; `/.env` et les autres fichiers PHP refusés (404) ; accès limité à cet ordinateur.

### Failles prouvées dans un laboratoire jetable (données inventées)

| N° | Gravité | Ce qui se passe | Preuve | Statut |
|---|---|---|---|---|
| E1 | Élevée | La page `/dispensations` montre les patients de **toute l'organisation**. Un Utilisateur Site a vu le patient d'une FOSA d'un autre pays. | `Web/DispensationController.php:31` | À VALIDER |
| E2 | Élevée | Les modules masqués en V1 **s'ouvrent quand même**, sur le Web et par l'API : dispensations, commandes, inventaires, utilisateurs, patients. Les permissions du rôle restent appliquées. La barrière du rôle Sago est placée au même endroit. | `bootstrap/app.php:27-28` | À VALIDER |
| M3 | Moyenne | Une Coordination change un Admin Projet en Admin Coordination **avec tous les droits**, au lieu de la lecture seule | `Web/UserController.php:169` | À VALIDER |

**Cause de E2 :** ces barrières passent avant que Laravel sache qui est connecté. Les tests automatiques ne le voient pas, car ils préparent l'utilisateur d'avance. Le registre du 01/10 annonçait ce point corrigé pour l'API : ce n'est pas le cas.

### Autres points signalés par l'agent Sécurité (lus dans le code, non rejoués)

M1 liste standard d'un autre projet modifiable · M2 liens de produits partagés et non journalisés · M4 anciennes sessions encore ouvertes après changement de mot de passe · M5 copies de réponses avec données patients · M6 version Android signée avec la clé de développement · F1 restauration d'une FOSA hors projet · F2 formules dans les exports Excel · F3 compteur du code PIN · F4 ancien mot de passe valable hors ligne · F5 comptes devinables · F6 identifiant d'appareil · F7 ajout de pays par la Coordination · F8 permission à préciser.

**Injection SQL :** 13 usages de SQL brut examinés, aucun ne contient de saisie d'utilisateur. Aucune faille trouvée.

### Plan proposé par l'agent Lecture (À VALIDER)

| Lot | Contenu |
|---|---|
| 0 | Sécurité : E1, E2, M3, puis M1 à M6 |
| 1 | Stock de sécurité, périodicité et délai (1 à 12), vocabulaire |
| 2 | Liste Standard sans catégorie de FOSA, avec trace dans le journal d'audit |
| 3 | Six niveaux de soins au même rang |
| 4 | Populations et pathologies pour chaque niveau |
| 5 | Relier les produits : écran, puis import Excel |
| 6 | Tableau type Excel, ajout de produit, suggestions dès 3 caractères |

Questions : **Q7** une FOSA peut-elle avoir plusieurs niveaux de soins ? **Q8** les liens produits sont-ils communs à tous les pays de l'organisation ? **Q9** qui crée les produits du catalogue ?

---

## 21/12/2026 — Séance 5 : connexion, mot de passe jamais visible

### Décisions du porteur

| N° | Décision | Statut |
|---|---|---|
| D-10 | Lire les documents avant chaque fonctionnalité, corriger les incohérences, puis faire le bilan | VALIDÉ |
| D-11 | À la connexion, le mot de passe ne doit pas être visible | FAIT |

### Documents lus

Audit des utilisateurs (09), workflow officiel (15), audit technique V1 (05), audit de sécurité (09), registre (02), état fonctionnel par rôle. **Aucun ne demande de bouton pour afficher le mot de passe à la connexion.**

### Modifications

| Fichier | Changement |
|---|---|
| `backend/resources/views/auth/login.blade.php` | Bouton « œil » et son script retirés ; œil automatique d'Edge masqué ; page commentée ligne par ligne |
| `mobile/lib/src/core/widgets/app_password_field.dart` | Nouveau réglage `revealable` : une page peut interdire le bouton « œil » |
| `mobile/lib/src/features/auth/presentation/login_page.dart` | Bouton « œil » interdit à la connexion |
| `backend/tests/Feature/AuthSessionTest.php` | 2 tests ajoutés |
| `mobile/test/widget_test.dart` | L'ancien test exigeait le bouton « œil » : remplacé par 2 tests |
| `docker/php/Dockerfile` | Ajout de `bcmath` : sans lui, les calculs de stock échouaient |
| `compose.yaml` | Laboratoire : code Android visible en lecture seule, pas de premier compte automatique |
| `docker/nginx/pharmacare.conf` | Le site ne tombe plus en erreur 502 quand on refabrique le service `application` |

Les pages « changer », « réinitialiser » le mot de passe et « créer un compte » gardent leur bouton « œil ».

### Tests réellement lancés

- Serveur : **307 réussis sur 307** (71 fichiers).
- Android : **109 réussis sur 109** ; analyse du code de connexion sans erreur.
- Page Web ouverte dans un navigateur : le mot de passe apparaît en points, aucun bouton « œil ».
- **Non testé :** sur un vrai téléphone Android, et dans Microsoft Edge.

### Nouveau constat

| N° | Constat | Statut |
|---|---|---|
| C-13 | `composer audit` : 91 alertes connues sur 16 bibliothèques PHP, dont 17 élevées (Laravel, Symfony, PhpSpreadsheet, Guzzle). Exploitabilité dans PharmaCare non vérifiée. Correction : mises à jour. | À VALIDER |
| C-14 | `pubspec.lock` ne correspond pas à la version de Flutter de ce PC (3.47.7) | À VALIDER |
| C-15 | L'outil Flutter modifie seul `mobile/analysis_options.yaml` ; changement annulé | CONSTAT |

---

## 21/12/2026 — Séance 6 : correction des failles E1, E2 et M3

**Accord du porteur : « Oui, corrige-les ».** Règle suivie : `docs/04-roles-permissions.md` (« une ressource hors scope doit être refusée côté serveur »).

| N° | Correction | Où | Statut |
|---|---|---|---|
| E1 | Chacun ne voit que les patients de ses sites. Une seule règle pour le Web et l'API | `UserScopeService::patients()` | FAIT |
| E2 | Les deux barrières (modules masqués, Admin Sago) passent après la connexion : elles savent enfin qui demande | `bootstrap/app.php` | FAIT |
| M3 | Une Coordination qui en nomme une autre la met toujours en lecture seule. Modifier une fiche ne change pas les droits existants | `GovernanceService::readOnlyAfterRoleChange()` | FAIT |

### Accès utiles gardés ouverts

Une fois actives, les barrières auraient bloqué des actions normales. Ajouts dans `config/pharmacare_v1.php` :

- Coordination : bailleurs et programmes (Web).
- Admin Projet : création et modification de ses FOSA (Web).
- Coordination et Admin Projet : notifications et réglages lus par Android (API).

Le bouton « Voir et configurer » d'un projet n'est plus montré à ceux qui n'ont pas le droit de voir les bailleurs.

### Tests réellement lancés

- Serveur : **316 réussis sur 316**, dont 9 nouveaux dans `SecurityIsolationTest.php`.
- Contre-épreuve : avec l'ancien code, 5 des nouveaux tests échouent. Ils détectent donc les failles.
- Parcours du site avec les 5 rôles, et attaques de la séance 4 rejouées : refusées.
- Deux anciens tests visaient des adresses inexistantes (`/api/v1/missions`, `/stocks`) : remplacées par de vraies adresses.
- Android : code non modifié dans cette séance, tests non relancés.

### Nouveaux constats

| N° | Constat | Statut |
|---|---|---|
| C-16 | Le document 04 dit que l'Admin Projet peut « voir/affecter » les bailleurs ; le code lui a retiré ce droit. Rien changé | À VALIDER |
| C-17 | Des liens visibles mènent à un refus : export des produits (Coordination, Admin Projet), Organisations et Sécurité (page Utilisateurs), Produits, Utilisateurs et Structures (FOSA), Missions (Admin Sago) | À VALIDER |
| C-18 | La page Liste Standard contient des formulaires de références (15) refusés à la Coordination et à l'Admin Projet. À traiter avec le lien produits–pathologies | À VALIDER |
| C-19 | Sur la base réelle, vérifier si une Coordination a déjà été nommée avec tous les droits par une autre : la correction ne change pas les comptes existants | À VALIDER |

---

## 21/12/2026 — Séance 7 : failles moyennes M1, M2, M4, M5 et M6

**Accord du porteur : « Oui, continue ».**

| N° | Problème | Correction | Où | Statut |
|---|---|---|---|---|
| M1 | Une Coordination pouvait modifier la liste standard d'un autre pays | Refus (« introuvable ») pour lire, créer, modifier, publier, archiver, restaurer hors de ses projets | `UserScopeService::ownsStandardList()` et les deux `CatalogController` | FAIT |
| M2 | Changer les liens d'un produit ne laissait aucune trace | Journal d'audit : qui, quel produit, quel projet, liens avant et après. Enregistrement et publication d'une liste sur le Web : tracés aussi | `ProjectStandardListController` (Web et API) | FAIT, sauf le partage entre pays (Q8) |
| M4 | Les anciennes sessions restaient ouvertes après un changement de mot de passe | Web : autres sessions fermées. Téléphone : autres téléphones déconnectés, celui utilisé reste connecté | `CloseOldSessions.php`, `PasswordController.php` | FAIT |
| M5 | Copies de réponses avec noms de patients lisibles dans la base | Copies chiffrées ; copies périmées (30 jours) supprimées à chaque nouvel envoi | `ApiIdempotencyKey.php`, `EnsureIdempotentApiRequest.php` | FAIT |
| M6 | Version Android finale signée avec la clé d'essai | Production refusée sans la vraie clé | `mobile/android/app/build.gradle.kts`, guide `docs/24-signature-android.md` | Code FAIT ; clé à créer par le porteur |

### À savoir

- M5 : les copies écrites avant cette correction restent lisibles dans la base jusqu'à leur date de fin (30 jours au plus). La clé `APP_KEY` ne doit pas être changée sans préparation.
- Règle M1 : une liste pour toute l'organisation ne peut plus être créée par une Coordination. Elle ne pouvait déjà plus la voir.

### Tests réellement lancés

- Serveur : **322 réussis sur 322**. Avant correction, les nouveaux tests de M1, M2, M4 (Web et téléphone) et M5 échouaient.
- Anciens tests adaptés : une liste d'organisation remplacée par une liste de projet ; session fermée quand le test change de personne.

### Nouveaux constats

| N° | Constat | Statut |
|---|---|---|
| C-20 | **L'application Android ne se fabrique plus** : `gradle-wrapper.properties`, modifié le 14/12 et non commité, demande Gradle 9.7.1, incompatible avec le plugin Android 8.11.1. La version de Git (8.14) démarre avec le Java 21 déjà réglé dans Flutter. Fichier non modifié par moi | À VALIDER |
| C-21 | La page Profil lit la liste des sessions dans la base, mais le Docker les range dans Redis : cette liste y est donc vide | À VALIDER |

### Essai de la signature Android (sur une copie du projet, Gradle 8.14, Java 21, clé jetable)

| Cas | Résultat |
|---|---|
| Production sans la clé | Refusée, avec le message prévu |
| Essai sans la clé | Acceptée |
| Production avec la clé | Acceptée, signée par la clé fournie |

Essai à blanc (`--dry-run`) : aucun APK n'a été fabriqué ni installé.

---

## 21/12/2026 — Séance 8 : comptes d'essai, réponses Q7 à Q9

### Réponses

| N° | Réponse | Source | Statut |
|---|---|---|---|
| Q7 | Oui : une FOSA peut avoir plusieurs niveaux de soins | Porteur, 21/12 | VALIDÉ |
| Q8 | Une organisation ne voit et ne consulte **jamais** les données d'une autre | Porteur, 21/12 ; `docs/02-architecture.md` ligne 86 | VALIDÉ |
| Q8 bis | Dans une **même** ONG, les liens produits sont communs à ses pays : la codification est « propre à l'ONG » | Audit du cahier des charges (`docs/ameliorations/07`, ligne 74), déduction | VALIDÉ par le porteur le 21/12/2026 |
| Q9 | L'Admin Coordination crée les produits, à la main ou par import Excel ; l'Admin Projet non | `docs/ameliorations/07` lignes 74 et 113 ; `docs/feuille-de-route-v1.md` ligne 86 | Réponse du cahier des charges ; écran pas encore ouvert |

Le cahier des charges d'origine n'a pas été trouvé dans le projet : réponses tirées de son audit.

### Comptes d'essai

- Créés par `backend/database/seeders/TestAccountsSeeder.php` (deux ONG inventées, 9 comptes). Interdits hors du poste de développement.
- Mot de passe commun : ligne `SAGASTOCK_TEST_PASSWORD` de `backend/.env` (hors Git).
- Base sauvegardée avant : `/data/avant-comptes-essai-20261221-093846.sqlite` (volume Docker).
- Essais réels : les 9 comptes se connectent sur le Web et par l'API. Chaque agent ne voit que le patient de son site.
- 3 nouveaux tests dans `TestAccountsSeederTest.php`.
- Attaque croisée réelle : avec les comptes `agent`, `agent.vie` et `coord.vie`, patients, produits, listes et missions de l'autre ONG sont tous refusés (404 ou 403).

| N° | Constat | Statut |
|---|---|---|
| C-22 | L'API `/organizations` répond 403 aux trois comptes d'ONG essayés (permission absente), alors que le code Android contient cet appel. Effet sur le téléphone non vérifié | À VALIDER |

---

## 21/12/2026 — Séance 9 : Gradle 9.7.1, nettoyage du code

### Demande du porteur

Enlever le code inutile et les doublons ; passer à Gradle 9.7.1 ; installer l'application sur le téléphone ; donner les identifiants d'essai.

### Gradle

| Élément | Avant | Maintenant |
|---|---|---|
| Gradle | 8.14 dans Git (9.7.1 déjà demandé sur le PC, fabrication cassée) | 9.7.1 |
| Outil Android (AGP) | 8.11.1 | 9.2.1, dernière famille connue de Flutter 3.47.7 |
| Kotlin | 2.2.20 | 2.4.0 |

Flutter prévient que `image_picker` et `mobile_scanner` devront passer au Kotlin intégré dans une future version (C-23, à surveiller).

### Code retiré

- Serveur : `SetupController` et sa page, page d'accueil de Laravel, un formulaire de standards jamais affiché, 9 fonctions jamais appelées, 45 lignes d'import inutiles.
- Android : ancien formulaire de liste standard, ancien formulaire de dispensation, ancien formulaire d'organisation mis en commentaire, page « bientôt disponible », ancienne barre de navigation, 3 appels d'API jamais utilisés, durées jamais utilisées, bibliothèque `cupertino_icons`.

### Doublons réunis

12 règles copiées dans plusieurs contrôleurs sont maintenant écrites une seule fois, dans `backend/app/Http/Controllers/Concerns/` (accès à l'organisation, sites, stock, catalogue, références médicales, périmètre d'un compte, réglages plateforme, motif, projet, Admin Sago, mission).

### Gardé exprès

- `revokeDevice`, `returnDispensation`, `decide` (Android) : jamais appelés, mais liés à des fonctions prévues dans la feuille de route ou aux commandes.
- 6 composants d'écran Android (tableau, pagination, filtres, fil d'Ariane, barre du haut, structure de page) : utilisés seulement par les tests, utiles au lot « tableau et recherche ».
- Commandes de réparation et `backend/tools/` : ils servent à la base réelle.
- 5 anciennes captures d'écran dans `mobile/` : supprimées le 21/12/2026 avec l'accord du porteur (encore dans l'historique Git).

### Tests

- Serveur : 325 sur 325. Android : 109 sur 109, analyse sans erreur.

### Installation sur le téléphone (Samsung A15, Android 16)

- Mise à jour par-dessus la version du 12/10/2026, sans désinstaller : données conservées.
- Fabriquer avec `--split-per-abi` : la version installée porte le numéro 2001, une version simple (numéro 1) est refusée.
- `kotlin.incremental=false` : obligatoire car le projet est sur `G:` et les bibliothèques Flutter sur `C:`.
- Le téléphone joint le serveur du PC par le câble : `adb reverse tcp:8090 tcp:8090`, à refaire après chaque débranchement.
- Essai réel avec le compte `agent` : connexion acceptée (200), tableau de bord reçu (200), écran « Créez votre code PIN » affiché. Les écrans suivants ne sont pas encore essayés : le code PIN est choisi par le porteur.

| N° | Constat | Statut |
|---|---|---|
| C-24 | Après la connexion, le téléphone envoie `configuration/effective/acknowledge` et reçoit 422. La connexion n'est pas bloquée. Cause à étudier | À CORRIGER |

---

## 21/12/2026 — Séance 10 : démarrage de l'application Android

| N° | Cause | Correction | Statut |
|---|---|---|---|
| C-24 | Aucune configuration publiée : le téléphone envoyait une confirmation vide, refusée (422) | Le téléphone n'envoie rien quand il n'y a rien à confirmer | CORRIGÉ |
| C-25 | Admin Site et Utilisateur Site : le téléphone demandait la fiche du projet sans en avoir le droit (403). Ce refus arrêtait la suite : la Liste Standard n'était pas gardée à l'avance pour le travail sans Internet | On demande seulement ce que l'utilisateur a le droit de voir, et un refus n'arrête plus la fiche suivante | CORRIGÉ |
| C-26 | Une fois C-25 corrigé, le serveur répondait 404 aux FOSA : l'écran Liste Standard d'Android leur était fermé, alors que la règle écrite prévoit la consultation (`docs/ameliorations/07`, ligne 128) | Une FOSA lit la version **publiée** de la liste de **son** projet. Ni brouillon, ni réglages, ni liste d'un autre projet, ni modification | CORRIGÉ |

Fichiers : `effective_configuration_service.dart`, `sync_bootstrap.dart`, `ProjectPolicy.php`, `GovernanceService.php`, `ProjectStandardListController.php` (API). Tests ajoutés : 4 pour Android, 1 pour le serveur. Résultats : serveur 326 sur 326, Android 113 sur 113. Sur le Samsung A15 avec le compte `agent`, les demandes du démarrage reçoivent toutes 200. L'écran Liste Standard et le mode sans Internet restent à essayer sur le téléphone, après la création du code PIN.

---

## 21/12/2026 — Séance 11 : Paramètres, mode sombre, langue, double authentification, journal d'audit

### Demande du porteur

Journal d'audit pour l'administrateur ; « Paramètres » dans la liste du nom ; mode clair et sombre ; double authentification ; langue en liste FR / EN ; retirer le voyant « en ligne » ; retirer « Paramètres serveur » de la connexion du téléphone.

### Ce qui est fait

| Sujet | Site | Téléphone |
|---|---|---|
| Paramètres | Menu du nom, puis « Paramètres » (`/profile/settings`) | Menu et Profil, puis « Paramètres » |
| Apparence | Bouton lune / soleil et choix Clair, Sombre, Comme l'appareil | Choix Clair, Sombre, Système |
| Langue | Liste FR / EN dans la barre | Liste FR / EN dans Paramètres |
| Double authentification | QR code ou clé, puis 8 codes de secours | Clé à copier, puis codes de secours ; code demandé à la connexion |
| Journal d'audit | Admin Sago : `/sago/audit`, filtres par personne, action et dates | Admin Sago : `/audit`, recherche dès 3 lettres |
| Réglages de toute l'application | Admin Sago seulement : langue et apparence de départ, double authentification obligatoire | Pas sur le téléphone |
| Voyant « en ligne » | Retiré de la barre | L'état du réseau reste sur l'accueil (utile pour le travail sans Internet) |
| « Paramètres serveur » | Sans objet | Retiré, avec sa page. L'adresse est fixée à la fabrication de l'application |

### Règles de sécurité

- Le code change toutes les 30 secondes (norme RFC 6238) et ne sert qu'une fois. La clé est chiffrée dans la base, les codes de secours y sont gardés sous forme d'empreintes.
- 5 mots de passe ou codes faux bloquent la connexion 15 minutes.
- Activer demande le mot de passe. Éteindre demande le mot de passe **et** un code.
- Téléphone perdu : un responsable du compte retire la protection depuis la fiche de l'utilisateur. Dernier recours sur le serveur : `php artisan pharmacare:retirer-double-authentification {identifiant}`.
- « Obligatoire pour tous » est **éteint**. C'est au porteur de l'allumer, après l'avoir activée sur son propre compte.
- Le journal ne montre aucune donnée de santé. Chaque compte ne voit que son périmètre ; seul l'Admin Sago voit tout.
- Sans Internet, le téléphone ne peut pas demander le code : il garde les règles de connexion hors ligne déjà en place.

### Couleurs du mode sombre

La règle écrite (AM-177) prévoyait une page de comparaison à valider avant. Le porteur a demandé directement le mode sombre : les couleurs sont en place. **Il les a validées le 21/12/2026.**

Contraste mesuré sur les pages ouvertes par les comptes `sago`, `coord`, `projet`, `fosa` et `agent`, dans les deux modes : aucun texte sous 4,5 pour 1 après correction. Le texte orange en clair passe de `#B85D00` à `#A85400`, plus lisible sur fond crème. Les boutons ne changent pas.

### Défauts trouvés et corrigés

| N° | Défaut | Statut |
|---|---|---|
| C-27 | Tous les boutons du site étaient orange plein, même « Annuler » et « Désactiver » | CORRIGÉ |
| C-28 | En-tête des messages peint en orange sur les pages Utilisateurs | CORRIGÉ |

### Limites connues

- Anglais : menus, boutons et réglages sont traduits. Le contenu de plusieurs pages reste en français, sur le site comme sur le téléphone.
- Mise à jour de la base : sauvegarde faite avant dans `/data/avant-parametres-20261221-104238.sqlite`.

### Tests

- Serveur : 343 sur 343.
- Android : 119 sur 119, analyse sans erreur.
- Site ouvert dans un navigateur sur une copie d'essai : activation, code faux refusé, connexion avec code, accès refusé sans code, anglais, sombre, écran étroit.
- Samsung A15 : mise à jour installée, connexion affichée sans « Paramètres serveur ». Paramètres et journal d'audit ont été dessinés sur le PC en clair et en sombre, mais pas encore ouverts sur le téléphone : il faut d'abord que le porteur crée son code PIN.

---

## 21/12/2026 — Séance 12 : cases avec icône, commentaires en français

- C-29, CORRIGÉ : dans « Mon profil », le texte était écrit sur l'icône (identifiant, e-mail, téléphone, mots de passe). Une règle générale de `shell-compat.css` effaçait la place de l'icône. Même défaut corrigé dans Paramètres et dans la recherche des projets.
- Commentaires anglais du code traduits : réglages Laravel, tests, formulaires, Android, `pubspec.yaml`. Les fichiers fabriqués par Flutter pour iOS, Windows, Linux, macOS et le Web n'ont pas été touchés.

---

## 21/12/2026 — Séance 13 : débloquer un compte, activités suspectes, menus à trois points

### Demandé par le porteur

Débloquer et désactiver un compte depuis le journal, options « Activités suspectes » et « Désarchiver », actions sous trois points, retrait de « Voir les missions » chez l'Admin Sago, trois défauts d'affichage.

### Qui peut débloquer, désactiver ou réactiver qui

| Rôle | Comptes concernés | Où |
|---|---|---|
| Admin Sago | Comptes Coordination, de toutes les organisations | Journal d'audit |
| Admin Coordination | Admin Projet, Coordination en lecture seule, Admin Site, Utilisateur Site de sa mission | Ma Coordination : onglets FOSA et comptes, Comptes, Journal |
| Coordination en lecture seule | Aucun : elle voit les alertes, sans bouton | Ma Coordination, onglet Journal |
| Admin Projet, Admin Site, Utilisateur Site | Aucun | — |

- Jamais son propre compte. Un compte d'une autre mission ou d'une autre organisation répond « introuvable ».
- La règle est écrite une seule fois : `UserPolicy::setActive`. Débloquer remet le compteur d'erreurs à zéro et s'inscrit au journal.
- L'Admin Sago voit les comptes bloqués des autres rôles, sans pouvoir agir dessus.

### Activités suspectes (7 derniers jours)

| Alerte | Quand |
|---|---|
| Plusieurs erreurs de connexion | 3 erreurs ou plus sur un compte |
| Compte bloqué | 5 erreurs de suite |
| Connexion réussie après plusieurs erreurs | Entrée dans l'heure qui suit au moins 3 erreurs |
| Une même adresse essaie plusieurs comptes | 3 comptes différents ou plus |
| Identifiants qui n'existent pas | 5 essais ou plus depuis une même adresse |

Ces seuils ont été choisis par l'équipe technique : **à valider par le porteur**. Un identifiant inconnu est compté sans recopier ce qui a été tapé, car c'est parfois un mot de passe.

### Désarchivage

- Page Organisations, bloc « Archives » : l'Admin Sago fait revenir une organisation ou une coordination.
- L'Admin Sago reste sans accès aux missions. « Voir les missions » le menait à une page « Accès refusé ». Le désarchivage est sa seule action sur une coordination (`/sago/coordinations/{mission}/restore`).

### Défauts trouvés et corrigés

| N° | Défaut | Statut |
|---|---|---|
| C-30 | Création d'un utilisateur : l'œil recouvrait la fin du mot de passe | CORRIGÉ |
| C-31 | Onglet Comptes de Ma Coordination trop large sur un petit écran | CORRIGÉ |
| C-32 | Utilisateurs archivés : page trop large sur un petit écran | CORRIGÉ |
| C-33 | Icônes des compteurs mal centrées dans leur carré | CORRIGÉ |
| C-34 | Liste des utilisateurs : un compte de FOSA affichait « Plateforme » comme périmètre | CORRIGÉ |

### Android

- Journal d'audit : trois vues (toutes, suspectes, bloqués ou désactivés) et trois points sur les comptes.
- Ma Coordination : trois points avec Débloquer, Désactiver, Réactiver.
- Organisations : boutons vers les missions et les FOSA retirés, vue « Archives » avec « Désarchiver ».
- Le désarchivage d'une coordination seule, et les alertes pour l'Admin Coordination, existent sur le site seulement.

### Tests

- Serveur : 354 sur 354, dont 11 nouveaux (`AccountUnlockAndAlertsTest`).
- Android : 121 sur 121, analyse sans erreur. Installée sur le téléphone à la séance 14.
- Site ouvert dans un navigateur sur une copie d'essai : déblocage par `sago` et par `coord`, archivage puis désarchivage d'une organisation, menus en clair et en sombre, écran étroit. Recherche des défauts d'affichage refaite avec les cinq rôles, en 1360 et 390 pixels (`sago` en 390 seulement).

## Séance 14 — Mêmes couleurs sur le site et le téléphone, reste à faire de la version 1 (21/12/2026)

### Couleurs

Règle : le site est la référence (`backend/resources/css/design-system.css`), le téléphone le suit (`mobile/lib/src/core/theme/app_tokens.dart`).

| N° | Écart trouvé | Statut |
|---|---|---|
| C-35 | Menu blanc sur le téléphone, foncé sur le site | CORRIGÉ : foncé partout |
| C-36 | Téléphone : « Enregistrer » noir, « Annuler » rouge, « Voir » vert, liens noirs | CORRIGÉ : comme le site (orange, gris, gris, orange) |
| C-37 | Mode sombre : fond du menu et des cases à remplir différents | CORRIGÉ |
| C-38 | Site : anciens bleu, violet et vert vifs, hors charte (tableaux de bord, réceptions, historique, case active) | CORRIGÉ |
| C-39 | Téléphone : l'effet de toucher du menu était caché | CORRIGÉ |

Contrôle automatique : `mobile/test/web_mobile_colors_test.dart` lit les couleurs du site et les compare à celles du téléphone, en clair et en sombre. Il échoue si une couleur change d'un seul côté, si un écran Android écrit une couleur à la main, ou si une ancienne couleur revient sur le site. Le menu a son test : `navigation_drawer_test.dart`.

Non fait : la couleur violette prévue pour les péremptions. Elle viendra avec les analyses (niveau 9).

### Tests

- Serveur : 354 sur 354. Android : 127 sur 127, analyse sans erreur. Version installée sur le téléphone.
- Vu sur le téléphone : la page de connexion. Le menu et les boutons ont été contrôlés sur des images fabriquées par les tests, pas sur le téléphone.

### Version 1

Le reste à faire, vérifié dans le code, est écrit dans `feuille-de-route-v1.md`.

## Séance 15 — Pays d'une organisation, niveaux de soins (niveau 6, première partie) (21/12/2026)

### Écarts corrigés

| N° | Écart trouvé | Statut |
|---|---|---|
| C-40 | « Archivez d'abord les coordinations… » en modifiant une organisation. La fiche avait oublié les pays où une coordination travaille déjà : le formulaire les montrait vides et le serveur croyait qu'on les retirait. | CORRIGÉ : ces pays sont cochés d'avance, « Multipays » est choisi s'il y en a plusieurs, et le message nomme le pays concerné |
| C-41 | Passer de « Multipays » à « Unipays » cochait le premier pays de l'alphabet | CORRIGÉ : garde un pays déjà coché |
| C-42 | Site : après avoir déclaré une FOSA, l'Admin Projet arrivait sur « accès refusé » alors que la FOSA était créée | CORRIGÉ : retour à sa liste, avec le message de réussite |
| C-43 | Téléphone : « Modifier » une FOSA repartait de populations et pathologies vides | CORRIGÉ : la liste envoyée contient les choix |
| C-44 | Messages de réussite et d'erreur sans couleur sur deux pages du site | CORRIGÉ |

### Niveaux de soins

Suite des décisions déjà validées (programmes une seule fois au même rang, populations par niveau, plusieurs niveaux par FOSA, catégorie retirée de la Liste Standard).

- Sept niveaux au même rang : Primaire, Secondaire, PEC VIH, Paludisme, Malnutrition, Tuberculose, et **Programme Laboratoire**. Les anciens doublons sont éteints, pas supprimés.
- Configuration médicale d'un projet : chaque niveau a ses populations, et chaque population ses pathologies.
- Une FOSA coche un ou plusieurs niveaux. Elle ne voit que les populations et pathologies permises pour eux. Le serveur vérifie la même chose.
- Liste Standard : rien à ressaisir. Un produit est proposé seulement si son niveau, sa population ET sa pathologie vont ensemble. La catégorie de FOSA n'est plus demandée.
- « Liste à régénérer » apparaît aussi quand seul un niveau de soins change. Une version garde une photo de ses réglages.
- Changement à connaître : cocher « Primaire » ne prend plus les programmes, et cocher un programme ne prend plus les produits du Primaire. Il faut cocher chaque niveau voulu.
- Anciens téléphones : acceptés tant que tous les niveaux d'un projet ont les mêmes choix ; sinon, message « Mettez à jour l'application ».

### Base locale

Migration `2026_12_21_110000`. Sauvegarde vérifiée avant : `/data/avant-niveaux-20261221-150202.sqlite`. Aucun projet n'avait encore de configuration médicale : aucun choix à déplacer.

### Tests

- Serveur : 362 sur 362. Android : 132 sur 132, analyse sans erreur. Version installée sur le téléphone.
- Vu sur le site (copie d'essai) : ajout d'un pays par `sago`, configuration et Liste Standard par `coord`, déclaration d'une FOSA à deux niveaux par `projet`, écran étroit.
- Non vu à la main sur le téléphone : les nouveaux écrans. Ils sont contrôlés par `project_medical_configuration_test.dart`.

## Séance 16 — Produits de la Coordination, propositions dès 3 lettres, commentaires (niveau 6, deuxième partie) (21/12/2026)

### Produits

- Décision Q9 appliquée : le droit « gérer les produits » passe de l'Admin Projet à l'Admin Coordination. L'Admin Projet peut seulement voir.
- Site, « Configuration des projets » > « Produits » : créer, modifier, archiver, ressortir. Un produit peut avoir plusieurs codes-barres et plusieurs lignes « À quoi sert ce produit ? » (niveau de soins, population, pathologie).
- Import Excel (site) : modèle à télécharger, aperçu, puis confirmation. Tout ou rien : une seule ligne fausse et rien n'est enregistré. Une case vide n'efface rien, un produit absent du fichier n'est pas supprimé, les formules sont refusées, 2 000 lignes au plus.
- Téléphone : même fiche produit. L'import Excel reste sur le site.
- **VALIDÉ par le porteur le 21/12/2026 (Q8 bis)** : les produits et leurs liens sont communs à toutes les coordinations d'une même ONG. Si le Cameroun change un lien, le Tchad le voit aussi.

### Propositions

- Dès 3 lettres, sur le site et le téléphone, dans toutes les barres de recherche. Le serveur propose seulement ce que la personne a le droit de voir.
- Les longues listes (plus de 8 choix : pays, fuseaux horaires, produits…) ont une case où écrire.

### Écarts corrigés

| N° | Écart trouvé | Statut |
|---|---|---|
| C-45 | Un code-barres pris par une ONG était interdit à toutes les autres | CORRIGÉ : unique dans chaque organisation |
| C-46 | Téléphone : seule la première page des listes était gardée (30 produits) ; le reste manquait, aussi hors ligne | CORRIGÉ : toutes les pages |
| C-47 | Téléphone : hors ligne, chercher un mot jamais cherché avant ne donnait rien | CORRIGÉ : cherche dans la liste gardée |
| C-48 | Téléphone : 4 fuseaux horaires seulement, contre plus de 400 sur le site | CORRIGÉ : même liste |
| C-49 | Téléphone : modifier un produit effaçait ses autres codes | CORRIGÉ |
| C-50 | Site, aide aux organisations : bouton coupé, barre de défilement inutile, « Annuler » de la même couleur que « Continuer » | CORRIGÉ |
| C-51 | L'ancien import de produits (fermé en version 1) saute les lignes fausses sans le dire | OUVERT : à retirer si la V2 garde le nouveau |

### Commentaires

Chaque fichier PHP, page, script, migration, écran Android et test commence par une phrase qui dit à quoi il sert. Chaque fonction PHP de `app/` et chaque fonction Android a aussi la sienne. Exceptions voulues : les quatre fonctions imposées par Flutter, les mêmes partout (`build` dessine l'écran, `initState` le prépare, `dispose` range tout en partant, `createState` crée sa mémoire), et les noms de couleurs.

### Base locale

- Migration `2026_12_21_120000`.
- **Erreur de ma part** : la sauvegarde faite juste avant était vide (mauvais chemin), et le contrôle ne l'a pas vu. Vérifié ensuite : base intègre, aucune ligne perdue par rapport à la sauvegarde de la séance 15. Une vraie sauvegarde a été faite après : `/data/apres-produits-20261221-143802.sqlite`.
- Règle ajoutée : une sauvegarde n'est bonne que si elle contient des tables et des comptes.

### Tests

- Serveur : 371 sur 371. Android : 141 sur 141, analyse sans erreur.
- Version Android installée sur le téléphone : elle s'ouvre sans erreur. Les nouveaux écrans n'y ont pas encore été parcourus à la main.
- Vu sur le site (copie d'essai) : page et fiche produit, import Excel d'un fichier d'essai, proposition choisie au clavier, fuseau horaire, écran étroit en sombre, largeur tablette pour l'aide aux organisations.
- Hors ligne (listes gardées, recherche) et tailles tablette des nouveaux champs : contrôlés par `search_and_products_test.dart`, pas à la main sur le téléphone.
- iPhone : le projet est prévu pour iPhone et iPad, mais **jamais essayé**. Il faut un Mac et un compte Apple.
- Reste pour un vrai travail hors ligne complet : conflits et chiffrement de la base du téléphone (niveau 10).

## Séance 17 — Page Produits du téléphone réparée, informations en double retirées (21/12/2026)

Signalé par le porteur, avec une capture : la page ne chargeait pas, il n'y avait ni bouton d'ajout ni fiche, les boutons étaient mal rangés et l'organisation, la coordination et le pays étaient répétés partout.

**Erreur de ma part** : en séance 16, cet écran avait été livré sans avoir été ouvert avec un vrai serveur. Règle ajoutée : un écran du téléphone n'est « fait » qu'après un essai contre un vrai serveur (copie jetable), en allant jusqu'à enregistrer.

| N° | Écart trouvé | Statut |
|---|---|---|
| C-52 | Téléphone : la page Produits demandait la liste de toutes les organisations, refusée à la Coordination (403). Rien ne chargeait, donc pas de bouton. Même demande dans Stocks, Commandes, Réceptions, Inventaires et Remises | CORRIGÉ : le téléphone prend l'organisation reçue à la connexion |
| C-53 | Téléphone : en refermant une fiche, l'écran pouvait planter (cases jetées pendant la fermeture). Fenêtre commune à toute l'application | CORRIGÉ dans la fenêtre commune |
| C-54 | Un compte rattaché seulement par sa coordination ne recevait pas d'organisation sur le téléphone | CORRIGÉ |
| C-55 | « amoxi 500 » ne trouvait pas « Amoxicilline 500 mg » : la recherche voulait le texte exact | CORRIGÉ : chaque mot est cherché, sur le site, le téléphone et hors ligne |

- Page Produits du téléphone : trois onglets entiers, recherche, État et Type côte à côte, bouton « Ajouter un produit » bien visible, cartes avec un menu à trois points, « Réessayer » après une panne. La fiche montre l'essentiel ; le reste est sous « Plus de détails ».
- Informations en double : sur le site, l'organisation et la coordination sont écrites une seule fois, en haut (sur petit écran, dans le menu). Sur le téléphone, la coordination est écrite une fois, dans le bandeau. Le pays n'est plus répété (la maquette 05 le montrait : retiré à la demande du porteur). La colonne « Coordination » des projets ne revient que s'il y en a plusieurs.
- Une liste sans aucun choix (catégorie, forme…) n'est plus montrée dans la fiche produit.
- Tests : serveur 372 sur 372, Android 145 sur 145, analyse sans erreur. Essai réel contre un serveur jetable en Admin Coordination : page ouverte, fiche remplie, produit enregistré et visible.

## Séance 18 — Admin Projet : nouvelle présentation (21-22/12/2026)

Signalé par le porteur : l'Admin Projet garde l'ancienne interface. Demandes ajoutées le 22/12 : tout faire hors ligne pour tous les rôles ; Admin Site et autres comptes à jour partout ; paramètres de la Coordination et de l'Admin Sago à jour.

**Fait — site (Admin Projet)**
- Tableau de bord propre au projet (`dashboard/project.blade.php`, `ProjectDashboardService`) : FOSA validées, synchronisation, comptes actifs, Liste standard, « À traiter », approvisionnement. Le calcul de synchronisation des FOSA est partagé avec la Coordination (`CoordinationService::syncRows`), pas recopié.
- « Mon projet » devient une fiche (`projects/mine.blade.php`) : informations, bailleurs et programmes, approvisionnement, FOSA, configuration médicale.
- Pages FOSA et Comptes utilisateurs passées dans le cadre commun (`layouts.portal`) : fin de l'ancien bandeau orange (« Organisations, Rôles et sécurité »), colonne « Mission / pays » remplacée par « Niveaux de soins », indicateurs Validées / En attente.
- Liste standard : la liste du projet, en lecture ; une ligne par projet pour la Coordination.
- Styles des tableaux de bord rangés dans `dashboard/partials/styles.blade.php`.

**Fait — téléphone (Admin Projet)**
- Accueil = tableau de bord du projet (`project_dashboard_page.dart`), gardé sur le téléphone pour le hors ligne (adresse `GET /projects/{id}/dashboard`).
- « Projet & FOSA » à trois onglets Projet / FOSA / Comptes (`project_space_page.dart`), comme sur le site, sous une bande sombre commune (`app_banner_bar.dart`).
- Liste standard sous la même bande ; un brouillon n'est plus montré comme s'il était en vigueur.
- Morceaux communs des tableaux de bord (`dashboard_parts.dart`), aussi utilisés par la Coordination.

**Constats corrigés**
- C-56 : l'onglet FOSA de l'Admin Projet ne pouvait pas s'afficher sur le téléphone (lecture des coordinations refusée par le serveur, 403). Cette lecture est maintenant facultative.
- C-57 : les boutons « Modifier » et « Archiver » d'un compte menaient à « Accès refusé ». Le site ne les montre plus sans le droit ; l'API envoie pour chaque compte ce qui est permis (champ `can`) et le téléphone n'affiche que ces actions, dans un menu à trois points.
- C-58 : doublons retirés (nom du projet répété sous la bande, « Projet : … » sur chaque carte FOSA).

**Contrôles** : serveur 374/374 ; téléphone 148/148 ; `dart analyze` sans erreur ; pages vues à l'écran sur la copie d'essai (compte Admin Projet) ; écrans du téléphone essayés contre la copie d'essai avec de vraies données ; APK installé sur le téléphone.

**Reste à faire**
- Hors ligne pour tous les rôles : règles soumises au porteur, rien codé (voir ci-dessous).
- Admin Site (site) : titre du haut « PharmaCare » sur Stocks, Entrées, Dispensation ; organisation répétée ; « validation clinique » encore affichée alors qu'elle est cachée en V1. Utilisateur Site, Admin Sago et Coordination (pages Paramètres) : à revoir de la même façon.
- Pages « voir », « modifier » et « archivés » d'un compte : encore dans l'ancien cadre.

**Hors ligne — état constaté (22/12)** : déjà possible hors ligne : produits, références, FOSA et sites, modification d'un projet, archivage. Exige internet : création d'un projet avec son premier admin (le mot de passe ne doit jamais rester sur le téléphone), création ou modification d'un compte, organisation (avec logo), bailleurs et programmes, configuration médicale, Liste standard (calcul fait par le serveur), décisions de la Coordination (valider, refuser, suspendre).

**Règles du hors ligne — décision du porteur (22/12/2026)** : H-1, H-3, H-4, H-5 et H-6 VALIDÉES. H-2 VALIDÉE dans sa version « remis en main propre » (ci-dessous). Contexte rappelé : l'application sert dans des zones sans internet ; les responsables vont de temps en temps au réseau pour synchroniser ; tout ce qui marche en ligne doit marcher sans internet.
- H-1 : tout ce qu'un rôle peut faire en ligne, il peut le préparer hors ligne ; c'est gardé sur le téléphone et envoyé seul au retour d'internet, dans l'ordre où ce a été fait.
- H-2 (VALIDÉE, version finale) : quand un compte (ou le premier Admin Projet d'un projet) est créé sans internet, l'application fabrique un mot de passe solide et l'affiche une seule fois ; le responsable le remet aussitôt en main propre. Le téléphone ne garde jamais le mot de passe, seulement une empreinte brouillée qui ne permet pas de le retrouver. À la synchronisation, le serveur enregistre cette empreinte et le compte fonctionne ; changement de mot de passe obligatoire à la première connexion. Autres façons étudiées et écartées : montré à la synchronisation, e-mail, SMS, réinitialisation plus tard.
  - H-2, longueur (décision du porteur du 22/12/2026) : le mot de passe fabriqué fait 8 signes, SANS aucun tiret (ex. « Kp7m#Rx4 ») : une majuscule, une minuscule, un chiffre et un seul symbole facile à dicter (# ou @), jamais 0/O ni 1/l/I. Remplace l'ancien format de 14 signes « Kp7m-Rx4t-Wq9z ».
- H-3 : si un code est déjà pris quand l'envoi arrive (projet, FOSA, produit…), rien n'est perdu : la fiche reste sur le téléphone marquée « À corriger », la personne change le code et renvoie.
- H-4 : décisions de la Coordination prises hors ligne (valider, refuser, suspendre) : envoyées au retour d'internet ; si quelqu'un a décidé avant, la première décision arrivée compte et l'autre personne voit « déjà traité ».
- H-5 : Liste standard hors ligne : la Coordination coche ou décoche à partir de la dernière copie ; la proposition automatique (calculée par le serveur) et la publication se font au retour d'internet.
- H-6 : un bandeau indique toujours combien de changements attendent l'envoi, et un écran les liste avec leur état (en attente, envoyé, à corriger).

## Séance 19 — Travail sans internet, début (22/12/2026)

Décision du porteur : H-1 à H-6 validées ; H-2 dans sa version « remis en main propre ». Contexte : zones sans internet, les responsables vont au réseau de temps en temps pour synchroniser.

**Fait — serveur**
- `App\Support\OfflinePasswordHash` : accepte une empreinte bcrypt (coût 10 à 12), la range telle quelle, sans la brouiller une seconde fois.
- Création d'un compte (`POST /users`), du premier Admin Projet d'un projet (`admin.password_hash`) et réinitialisation (`POST /users/{id}/reset-password`) : champ `password_hash` accepté à la place du mot de passe. Mot de passe et empreinte ensemble : refusés. Changement obligatoire à la première connexion.
- Tests `OfflineAccountCreationTest` (4) : projet + admin, compte, réinitialisation avec vraie connexion, empreinte fausse refusée.

**Fait — téléphone**
- `core/security/offline_password.dart` : mot de passe « Kp7m-Rx4t-Wq9z » (lettres et chiffres sans 0/O/1/l/I), empreinte bcrypt calculée à part (outil `bcrypt` ajouté).
- Fenêtre « Mot de passe à remettre » montrée une seule fois (`handed_password_dialog.dart`).
- Sans internet, maintenant possible : créer un projet avec son premier Admin Projet (ce qui bloquait le porteur), créer un compte (page Comptes et « Ma Coordination »), modifier, archiver, restaurer un compte, réinitialiser un mot de passe. Un compte peut être rattaché à un point de dispensation pas encore envoyé : il part après lui.
- Écran « Synchronisation » réel (il était vide) : en attente / à corriger, « Synchroniser maintenant », et pour une fiche refusée « Corriger » (code, e-mail… jamais un mot de passe), « Renvoyer », « Abandonner » (avec ce qui en dépend).
- Bandeau sur tous les écrans : « 3 changements attendent l'envoi · 1 à corriger », appui → Synchronisation.

**Constats corrigés** : C-59 la page Synchronisation du téléphone était une page vide. C-60 la fenêtre « Corriger » libérait ses cases trop tôt (trouvé par le test).

**Contrôles** : serveur 378/378 ; téléphone 154/154 (6 nouveaux) ; `dart analyze` sans erreur ; essai réel sur la copie d'essai : empreinte fabriquée par le code du téléphone → projet + admin créés (201) → connexion avec le mot de passe remis (200, changement demandé) → mauvais mot de passe refusé ; APK installé.

**Question ouverte pour le porteur** : en ligne, « Réinitialiser le mot de passe » fabrique un mot de passe provisoire que personne ne voit (ni affiché, ni envoyé). Appliquer aussi H-2 en ligne (affiché une fois au responsable) ?

**Reste du hors ligne (prochaines étapes)** : bailleurs et programmes, configuration médicale, Liste standard (H-5), décisions de la Coordination (H-4 : valider, refuser, suspendre), organisation avec logo, stock et réceptions encore en ligne. Puis Admin Site / Utilisateur Site / Paramètres.

## Séance 20 — Mots de passe, pages FOSA, mouvement de stock (22/12/2026)

Demandes du porteur : mots de passe à 8 caractères minimum partout ; pages Admin Projet, Admin Site, Utilisateur Site dans l'interface commune, espacement des options du menu ; « Nouveau mouvement de stock » : impossible de choisir le médicament et le lot.

**Décision du porteur** : mot de passe personnalisé = 8 caractères minimum (majuscule, minuscule, chiffre, symbole), partout. Appliqué : serveur (`PasswordPolicy::MIN_LENGTH`), téléphone, textes du site (dont « au moins 12 » sur la page Comptes, « 6 » sur Profil et création de compte, `minlength="10"` du formulaire d'organisation), traduction anglaise, document 09.

**Fait**
- C-61 (bug) : le choix « Médicament / produit médical et lot » ne proposait que des lots déjà connus ; sur une FOSA qui démarre, il n'y en a aucun, la liste était vide. Désormais (site et téléphone) : nature du mouvement → médicament → ses lots seulement → ou « Nouveau lot » (numéro + date d'expiration), seulement pour une entrée (stock initial, réception, autre entrée, retour entrant, ajustement positif). Même lot avec une autre date : refusé. Lot d'un autre médicament : refusé. Service commun `StockBatchResolver` ; l'ancien envoi (lot seul) marche toujours.
- Pages FOSA passées dans le cadre commun (`layouts.portal`, en-tête commun, barre du haut avec le vrai titre) : Stock, Nouveau mouvement, Entrées en stock (liste et rapport), Dispensation, Inventaires. Elles chargeaient encore l'ancien menu (`app-sidebar`) et leur propre bandeau. Organisation répétée retirée (descriptions, choix d'organisation caché s'il n'y en a qu'une). Formulaires du stock sur deux colonnes ; filtres du stock alignés ; message de confirmation en haut ; type de mouvement en français (« Stock initial » au lieu de « opening »).
- C-62 : options du menu inégales (certaines sur deux lignes). Noms raccourcis, site et téléphone : « Listes standards », « Dispensation », « Inventaires & commandes » ; une option = une ligne, même hauteur (42 px), vérifié pour Utilisateur Site, Admin Site et Coordination.

**Contrôles** : serveur, tous les tests passent (dont 4 nouveaux `StockMovementFormTest`) ; téléphone 156/156 (2 nouveaux `stock_movement_form_test`) ; `dart analyze` sans erreur ; vrai mouvement « Stock initial » saisi à l'écran sur la copie d'essai (120 unités, nouveau lot, visible dans FEFO et sur le tableau de bord de l'Utilisateur Site) ; APK installé.

**Questions ouvertes** : le mot de passe fabriqué sans internet (H-2) fait 14 signes (« Kp7m-Rx4t-Wq9z ») : le raccourcir à 9 (« Kp7m-Rx4t ») ? Liste des médicaments du mouvement : tous les médicaments de l'organisation, ou seulement ceux de la Liste standard de la FOSA ?

- **Ensuite** : règles de la Liste Standard à soumettre (choix gardés après une nouvelle génération, décocher par FOSA, article hors liste). Rien n'est codé.

## Séance 21 — Mot de passe H-2 à 8 signes, PIN coupé pour la recette (22/12/2026)

**Décisions du porteur (22/12/2026)** : (1) H-2 : mot de passe remis en main propre = 8 signes, sans tiret (réponse à la question ouverte de la séance 20). (2) Code PIN coupé TEMPORAIREMENT, seulement dans l'application d'essai, le temps de la recette.

**Fait**
- `core/security/offline_password.dart` : 8 signes (« Kp7m#Rx4 »), un symbole # ou @, plus de tiret ; toujours conforme à la règle (8 minimum, majuscule, minuscule, chiffre, symbole).
- PIN : réglage de compilation `SKIP_PIN` (`AppConfig.skipPin`, `AppLock.skipPin`), actif seulement avec `--dart-define=SKIP_PIN=true` et jamais en production. Sans ce réglage, rien ne change. TEMPORAIRE : à retirer après la recette.
- Tests : `offline_accounts_and_sync_test` (8 signes, sans tiret, règle respectée), `app_lock_test` (PIN demandé sans le réglage, pas de PIN avec), `OfflineAccountCreationTest` (exemple de mot de passe à 8 signes).

**Suite de la séance 21 — recette bouton par bouton sur le téléphone (22/12/2026)**
- Décision du porteur T-4 : l'Admin Projet gère les Utilisateurs du Site de son projet (modifier, archiver, restaurer, réinitialiser). Serveur : `UserPolicy`, champ `can`, route de restauration ; test `ProjectAdminManagesSiteUsersTest`. Site web inchangé (l'Admin Projet n'y gère aucun compte).
- Serveur : `lang/fr/validation.php` et `lang/fr/pagination.php` créés. Avant, les erreurs standard arrivaient en clé brute (« validation.unique »). Test `FrenchValidationMessagesTest`.
- Téléphone : nouvelle case de date commune `AppDateField` (calendrier, JJ/MM/AAAA) pour la naissance du patient et la date d'inventaire ; patient et ordonnance refusés par le serveur → fenêtre rouverte avec la saisie et le message ; posologie obligatoire (comme le serveur) ; états, dates, quantités et types de mouvement en français (inventaires, stocks, lots) ; patient créé sans Internet visible tout de suite « En attente d'envoi » ; page Synchronisation « Création — Patient » ; « Déconnexion » au-dessus des boutons d'Android ; boutons de création cachés sans le droit (Utilisateur du Site) ; page Inventaires de l'Utilisateur du Site de nouveau lisible.
- Détail de chaque point : `docs/recette-boutons-2026-12-22.md` (T-4 à T-21).

**Contrôles** : serveur 401 tests passés ; téléphone 198 tests passés, `dart analyze` sans erreur ; essais à la main sur le téléphone (copie d'essai) avec Coordination, Admin Projet, Admin Site, Utilisateur du Site et Sago ; site : création d'une FOSA en 4 étapes.

**Questions ouvertes** : commandes de l'Admin Site (le menu dit « commandes » mais n'y mène pas) ; réceptions limitées à la Liste standard ? ; mot de passe réinitialisé en ligne que personne ne voit ; la dispensation complète demande une photo d'ordonnance (appareil photo, par le porteur).
- Dispensation essayée de bout en bout sur le téléphone (photo d'ordonnance prise par le porteur) : DIS-1797944967924 enregistrée avec la photo, 4 unités sorties du lot LOT-R1 (98 → 94). Deux défauts trouvés et corrigés en route : T-22 (Android ferme PharmaCare pendant la photo → la remise reprend, `DispensationDraft`) et T-23 (tout envoi avec photo refusé : « false » illisible pour le serveur, vrai/faux envoyés en 1/0). Téléphone 200 tests passés.
- **Défaut bloquant à décider (T-24)** : un inventaire soumis gèle le stock, et personne ne peut le valider (Admin Projet sans le droit alors que le document 04 dit « Validation projet » ; Coordination avec le droit mais module fermé en V1 ; aucun écran). Validé à la main sur la copie d'essai uniquement.
- **Décisions du porteur (22/12/2026)** : (1) menu « Inventaires & commandes » renommé « Inventaires » ; (2) réception limitée à la Liste standard : un médicament absent doit d'abord y être ajouté (serveur, site, téléphone) ; (3) réinitialisation en ligne : la personne choisit elle-même son mot de passe (ancien bloqué, e-mail français « Choisir mon mot de passe », `ManagedPasswordReset`, `ChoosePasswordNotification`) ; sans Internet, H-2 reste. Puis contrôle site ↔ téléphone (affichage et couleurs) par deux agents. Fenêtres de formulaire : demande avant de perdre une saisie (`AppChangesScope`). Détails : recette T-25 à T-29. Contrôles : serveur 411 tests, téléphone 202 tests, essais téléphone et site sur la copie.
- **Validation des inventaires par l'Admin Projet (décision du porteur, 22/12/2026)** : l'Admin Projet lit, valide ou refuse les inventaires de ses FOSA ; il ne les crée pas et ne les compte pas (le serveur refuse : 403).
  - Serveur : `config/pharmacare_v1.php` (Inventaires ouvert à l'Admin Projet), droit `inventories.validate` dans la matrice et la migration `2026_12_22_150000_project_admin_validates_inventories`, garde dans `EnforceV1ModuleAvailability`, ligne « X inventaire(s) à valider » en tête de « À traiter » (`ProjectDashboardService`).
  - Site : `canManage` calculé dans `Web/InventoryController` (pas de création pour l'Admin Projet) ; texte vide adapté.
  - Téléphone : onglet « Inventaires » dans la barre du bas de l'Admin Projet, écart lot par lot, « Valider » (confirmation) et « Refuser » (motif ≥ 5 signes, envoi différé sans réseau), `InventoryService.decide`.
  - Tests : serveur 3 nouveaux + 3 tests de menu mis à jour ; téléphone `inventory_validation_test.dart` (3). Essayé à la main sur la copie (téléphone et site) : voir T-24 de la recette.
- **Séparateur des milliers (décision du porteur, 22/12/2026) : « 12 500 »**, avec une espace insécable (jamais coupée en fin de ligne), pareil sur le site et sur le téléphone.
  - Téléphone : `frenchQuantity` (et le nouveau `frenchNumberText` pour les chiffres de l'accueil). Site : `Display::quantity`, le nouveau `Display::number` et `Display::THOUSANDS` dans toutes les vues ; les compteurs qui s'écrivaient à l'anglaise (« 12,500 ») sont corrigés. Les exports CSV ne changent pas.
  - Au passage : « First Expired, First Out » du site remplacé par « Premier expiré, premier sorti », comme sur le téléphone.
  - Tests : `french_number_test.dart` (2), `WebMobileParityTest` (3 vérifications de plus). Vu à l'écran sur la copie avec un stock de 12 500 : accueil et Stocks du téléphone, page Stock du site.

## Séance 22 — Rapports par période exportables, modèle du porteur, logo identique partout (22-23/12/2026)

**Demande du porteur** : exporter les rapports journaliers, hebdomadaires, mensuels et annuels (activité, stock, dispensations, réceptions, inventaires, commandes, péremptions) en Excel, Word, CSV et PDF, en ligne et sans Internet, selon la charte ; puis un calendrier pour choisir la date, le rapport journalier, une présentation plus soignée, et enfin **son propre modèle** (« Voilà un model »), à suivre partout. Ensuite : **le logo de la page de connexion partout, identique** (rapports, barre latérale du site, menu du téléphone).

- Serveur :
  - `Services/Reports/PeriodicReportService` (les 7 rapports, les 4 périodes, chiffres clés rangés en groupes pour les panneaux, phrases « Aucun … en novembre 2026 ») ;
  - `Services/Reports/ReportFileExporter` (xlsx avec PhpSpreadsheet, docx écrit à la main, csv avec BOM et « ; ») ;
  - `Api/V1/PeriodicReportController` (`GET /organizations/{id}/reports` et `/reports/export`) ;
  - page web `reports/index` réécrite (choix du rapport, Journalier / Hebdomadaire / Mensuel / Annuel, flèches, calendrier, boutons Excel / Word / CSV / PDF) ; `reports/_document` (le rapport à l'écran) ; `reports/print` (impression A4 paysage, « Page x / y »).
  - Téléchargement : droit `reports.export` ou `reports.export_local` (Admin Site). L'Utilisateur du Site lit mais ne télécharge pas (403).
- Modèle du porteur appliqué au site, à l'impression, à Word et à Excel (serveur et téléphone) : logo et nom en haut à gauche, titre et période à gauche, fiche Organisation / Structure / Période / Édité par / Édité le à droite, panneaux de chiffres clés sur fond #F2F5FA, tableaux à en-tête bleu sans traits verticaux, Total sur fond clair, pied gris « Page x / y ». Détail : `docs/rapports-modele.md`.
- Logo identique à la page de connexion (« Pharma » orange #A46224, « Care » vert #2E7D32, Inter très gras) : dans les rapports, en haut de la barre latérale du site et du menu du téléphone. Sur le bleu, ces couleurs se liraient mal : le logo est posé sur un bandeau clair (couleur des cartes, aussi en mode sombre). Le nom du téléphone (`PharmaCareWordmark`) prend maintenant les mêmes couleurs que le site.
- Téléphone (en partie par un agent) : `features/reports` (catalogue, service avec cache local, page Rapports avec puces de période, calendrier, bouton « Télécharger » réservé à qui a le droit) ; fichiers xlsx / docx / csv / pdf fabriqués sur le téléphone, donc **aussi sans Internet** à partir des rapports gardés (le fichier dit alors « Données du … ») ; enregistrement dans Téléchargements/PharmaCare et bouton « Ouvrir » (`MainActivity.kt`, `ReportFileProvider.kt`). À chaque synchronisation, le téléphone garde les rapports en cours (au plus toutes les 15 minutes).
- Contrôle des fichiers : chaque fichier (serveur et téléphone) ouvert dans Word et Excel sans erreur, puis regardé en PDF.
- Tests : `PeriodicReportsTest` (7, mis à jour pour le modèle et le logo), `WebMobileParityGapsTest` ; téléphone `report_export_test.dart`, `reports_page_test.dart`.
- **Suite (23/12/2026)** :
  - Période en liste déroulante (demande du porteur), sur le site et le téléphone.
  - Largeur du rapport sur le site : 920 pixels, au centre (choix du porteur, « plus étroit encore »). L'impression garde toute la page.
  - Dates en double retirées : une seule date dans la barre de période du site (icône calendrier), « Lots en stock à ce jour », et une seule date dans les fichiers faits sans Internet (« Édité le … (sans Internet) »).
  - Aperçu du téléphone refait selon le modèle (fiche, panneaux, tableaux sans lignes alternées).
  - Défauts trouvés pendant les essais et corrigés : message « Rapport enregistré » qui ne partait jamais et cachait le choix PDF ; « ###### » dans l'Excel et montants coupés dans le PDF (largeurs mesurées sur le contenu) ; tableaux Word plus larges que la page ; CSV hors ligne sans la mention « (sans Internet) ».
  - La copie d'essai a été perdue au redémarrage de Docker (elle est jetable) : recréée avec les mêmes données fictives. La vraie base n'a pas été touchée.

### Suite (23/12/2026) — L'heure du Cameroun

**Le problème.** Le serveur comptait en temps universel (UTC), une heure de moins que le Cameroun. Le site affichait une heure de retard, et entre minuit et 1 h « aujourd'hui » était encore la veille.

**Le choix.** La base continue de garder les heures en UTC, et le téléphone les envoie toujours ainsi : aucune donnée n'a été modifiée. On passe à l'heure du pays seulement quand une personne lit ou écrit une date.

- `app/Support/LocalTime.php` : aujourd'hui, les bornes d'un jour, l'heure tapée sur le site.
- `$date->local()` : la même heure, dite à l'heure du pays (toutes les vues du site).
- `config/app.php` : `local_timezone`, « Africa/Douala » par défaut (réglable avec `APP_LOCAL_TIMEZONE`).
- Corrigés : les rapports et leurs périodes, les filtres du journal d'audit et de l'historique, « avant / après aujourd'hui » (réceptions, commandes, inventaires, ordonnances), les lots périmés, l'heure de dispensation tapée sur le site.

**Vérifié.** Suite serveur : 433 tests réussis sur 434 ; le seul échec était une erreur dans un test neuf, corrigée puis relancée avec succès. Site d'essai : 7 comptes, toutes les pages liées suivies (110 au plus par compte), aucune erreur ; heures bonnes.

**Reste à voir.**
- Essai sur le téléphone, copie d'essai : compte FOSA complet (rapport du jour, ordonnance, sortie de stock enregistrée à la bonne heure) ; comptes Agent et Admin Projet : connexion et accueil bons. La dispensation a été envoyée avec la demande de l'application, sans passer par l'écran (photo obligatoire).
- Essayés ensuite sur le téléphone : Coordination, Coordination lecture et Sago (accueil, onglets ou menu, journal d'audit) : heures exactes. La déconnexion de l'Admin Projet marche : elle est dans le menu de la page Profil, l'accueil n'a pas de bouton de menu.
- Incident : la déconnexion du compte Admin Projet a échoué, et la suite automatique a touché l'écran hors de PharmaCare (Contacts, Galerie, accueil). Arrêtée ; copie des textes lus effacée. Le script d'essai refuse maintenant tout geste hors de PharmaCare.
- Le Tchad a la même heure que le Cameroun. Un pays avec une autre heure demanderait un réglage par pays.
- Tableau de bord FOSA et Agent : la carte « Produits autorisés » menait à `/products`, refusé (403). Corrigé, voir ci-dessous.
- Rapports du 22 et 23/12 : 247 tests téléphone réussis ; 4 formats enregistrés sur le téléphone, avec et sans serveur.

### Suite (23/12/2026) — Carte « Produits autorisés » sans lien (site)

Décision du porteur : enlever le lien. La page « Produits » du site est fermée exprès à la FOSA (P-07) ; la carte garde son chiffre, sans lien ni flèche, pour les comptes FOSA et Agent.

- La règle est écrite une seule fois : `EnforceV1ModuleAvailability::hidesProductsPage()`, utilisée par le blocage et par `dashboard/home.blade.php`.
- Le téléphone n'a pas changé : il reçoit toujours l'adresse `/products`.
- Nouveau test : chaque lien des cartes du tableau de bord s'ouvre pour la FOSA et l'Agent.
- Vérifié : 435 tests serveur réussis ; site d'essai parcouru avec 7 comptes, plus aucune page refusée.

### Suite (23/12/2026) — Bouton de menu sur l'accueil Admin Projet et Coordination (téléphone)

L'accueil de ces deux comptes n'avait pas de bouton de menu : pour se déconnecter, il fallait passer par Profil.

- Nouveau `core/widgets/banner_menu_button.dart` : bouton blanc sur la bande bleue, caché sur tablette (le menu y est toujours visible). Utilisé par `project_dashboard_page.dart` et `coordination_dashboard_page.dart`.
- `AppBannerBar` accepte un bouton à gauche du titre (`leading`).
- Vérifié : 249 tests téléphone réussis, analyse sans remarque, nouvelle version installée.
- Essai sur le téléphone terminé (copie d'essai) avec Admin Projet, Coordination et Coordination lecture : bouton visible, chaque ligne du menu ouvre la bonne page, menu ouvert sans serveur, fermeture en touchant à côté, déconnexion depuis l'accueil. Tablette : vérifié par les tests seulement.
- Liaison USB : après une coupure, adb voyait le téléphone « offline ». Remède : redémarrer le service adb avec `ADB_LIBUSB=0`. Le téléphone n'était pas en cause.

### Suite (23/12/2026) — Rapports ouverts à l'Admin Projet et à la Coordination

Décision du porteur (« Oui, ouvre-les ») :

- **Admin Projet** : les rapports des FOSA de son projet, avec téléchargement.
- **Coordination** : ceux de toute sa coordination, avec téléchargement.
- **Coordination en lecture seule** : lecture, sans téléchargement (refusé aussi par le serveur).

**Ce qui a changé.**

- `config/pharmacare_v1.php` : page, menu et adresses des rapports ouverts à ces deux rôles. L'ancien rapport opérationnel reste fermé.
- `PeriodicReportService` : la ligne « Structure » dit « Projet … (2 FOSA) » ou « Mission … (2 FOSA) ». Les tableaux écrivent le nom de la FOSA : les sites s'appellent tous « Pharmacie principale », on ne pouvait pas les distinguer (défaut trouvé par les tests).
- Téléphone : ligne « Rapports » dans le menu, bouton de menu sur la page, liste « FOSA » comme sur le site.
- Menu du téléphone : « Paramètres » et « Déconnexion » restent fixes en bas. La nouvelle ligne poussait « Déconnexion » hors de l'écran (vu pendant l'essai).

**Vérifié.** 436 tests serveur et 253 tests téléphone réussis. Site d'essai : 7 comptes parcourus sans page en erreur ; 28 téléchargements par compte (7 rapports × Excel, Word, CSV, impression), refusés pour la Coordination lecture, l'Agent et Sago. Téléphone : Admin Projet, Coordination, Coordination lecture, Coordination Tchad, FOSA et Agent, avec et sans serveur ; 4 formats enregistrés avec l'Admin Projet, avec et sans serveur.

**Limite.** Sans Internet, « Toutes mes FOSA » est toujours prêt (jour, semaine, mois, année en cours). Une FOSA choisie seule doit avoir été ouverte une fois avec Internet.

### Suite (23/12/2026) — Le mois de chaque FOSA prêt sans Internet

Décision du porteur (« Oui, prépare-les ») : la limite ci-dessus est levée pour le mois en cours.

- `PeriodicReportService` (téléphone) : après les 28 rapports de « Toutes mes FOSA », on garde les 7 rapports du mois en cours de chaque FOSA. Seulement s'il y en a plusieurs.
- Au plus une fois toutes les trois heures (tant que l'application reste ouverte), pour ménager les données. Si Internet part en route, on reprend à la synchronisation suivante. Une FOSA refusée n'arrête pas les autres.
- Vérifié : 254 tests téléphone réussis. Téléphone, copie d'essai, sans avoir ouvert un seul rapport avant de couper le serveur : 42 demandes pour 2 FOSA ; Admin Projet, Coordination et Coordination lecture ouvrent chaque FOSA ; PDF enregistré.
- Reste : le jour, la semaine et l'année d'une FOSA seule demandent une ouverture avec Internet.

### Suite (23/12/2026) — Notifications, lot 1 : la bonne personne

Validé par le porteur (« JE VALIDE LE LOT 1 »). Avant, un message partait à la personne qui venait d'agir, jamais à celle qui devait répondre.

| Événement | Qui est prévenu | Page ouverte |
|---|---|---|
| Inventaire envoyé | Admins Projet actifs de la FOSA (tous) | Inventaires |
| Inventaire validé ou refusé | Celui qui l'a créé et celui qui l'a envoyé | Inventaires |
| FOSA déclarée, ou corrigée après un refus | Admins Coordination de la FOSA, sauf lecture seule | Ma Coordination, « À valider » |
| FOSA validée ou refusée (motif dans le message) | L'Admin Projet qui l'a déclarée | Formations sanitaires |
| Réception validée | Celui qui l'a saisie | Réceptions |

- `app/Services/OperationalNotifier.php` (nouveau) : le seul endroit qui choisit les destinataires. Les droits des boutons « Valider » servent de règle. Un message raté n'annule jamais le travail enregistré.
- Quand une personne a répondu, la demande passe en « lu » chez les autres.
- Aucun message ne contient un patient ou un médicament (sauf si quelqu'un l'écrit dans un motif de refus de FOSA).
- Site : `/missions?tab=pending` garde l'onglet demandé.
- Téléphone : `notification_bell.dart` (nouveau), cloche et nombre de messages non lus sur les trois accueils (rôles FOSA et Agent, Admin Projet, Coordination). La page des messages dit « Hors ligne », montre la date, garde les lectures faites sans Internet et explique une erreur du serveur.
- Vérifié : 439 tests serveur, 259 tests téléphone, analyse sans remarque. Site d'essai : 9 comptes, inventaire refusé puis validé, FOSA déclarée, refusée, corrigée, validée ; les autres comptes ne reçoivent rien.
- Essai sur le téléphone fait (copie d'essai, 9 comptes) : refus d'une FOSA avec motif, validation d'un inventaire, « Tout lire », message lu sans serveur puis envoyé au retour, FOSA validée sans serveur puis Admin Projet prévenu. Les comptes non concernés n'ont aucun message.
- Défaut trouvé pendant l'essai et corrigé : après avoir suivi un message, l'accueil gardait l'ancien nombre et d'anciennes données. La cloche recompte maintenant dès qu'un message est lu (`NotificationService.changes`), et l'accueil est rechargé. 260 tests téléphone réussis.
- Limite vue : sans Internet, la page Inventaires dit « Aucun inventaire » si elle n'a jamais été ouverte avec Internet.

**À décider.**

- La vraie base n'a pas reçu deux mises à jour du 22/12 : `2026_12_22_100000_project_safety_stock_in_quarter_months` et `2026_12_22_150000_project_admin_validates_inventories`. Sans la seconde, l'Admin Projet n'a pas le droit de valider un inventaire, donc il n'est pas prévenu.
- « Proposition de commande soumise » part toujours à son auteur : dans la V1, personne ne peut ouvrir la page pour décider.

### Suite (23/12/2026) — Vraie base : deux mises à jour appliquées

Décision du porteur (« Oui, applique-les »). Sauvegarde : `/data/avant-maj-20261223-125502.sqlite` (coffre Docker `pharmacare_donnees`), identique à la base au moment de la copie.

- Essai d'abord sur une copie, puis sur la vraie base. 76 tables comparées avant et après : seuls changent le droit ajouté à l'Admin Projet (`inventories.validate`) et la liste des mises à jour. Base saine, aucun lien cassé.
- Le point « À décider » sur la vraie base, plus haut, est donc réglé.

### Suite (23/12/2026) — Formulaires, lot F1 : bibliothèques à jour

Validé par le porteur (« JE VALIDE LE LOT F1 »).

- Serveur : 64 bibliothèques mises à jour, 2 ajoutées par dépendance. Laravel 12.69.1 → 12.78.0, Excel 5.9.0 → 5.13.0. Alertes connues : 92 → 0. Symfony reste en 7.4 : la version 8 est un grand saut, inutile ici.
- Pour une prochaine mise à jour, garder ces limites avec `--with 'symfony/…:^7.4'` (clock, css-selector, event-dispatcher, string, translation, yaml).
- Scripts du site : axios 1.23.0, vite 7.3.8 et trois outils. Alertes : 6 → 0.
- Téléphone : versions compatibles les plus récentes (drift 2.36.0, mobile_scanner 7.5.1…). `app_database.g.dart` régénéré. Aucune fonction de l'application n'a changé.
- Méthode : essai dans un espace séparé, puis passage du vrai site.
- Vérifié : 439 tests serveur, 260 tests téléphone. Site d'essai : 7 comptes parcourus sans erreur, 28 fichiers de rapport par compte autorisé (refusés pour Agent, Sago et Coordination lecture), FOSA refusée, corrigée, validée. Téléphone : session et données gardées après la mise à jour, compte FOSA parcouru sans serveur, FOSA validée sans serveur puis envoyée, rapport Excel enregistré, 6 comptes ouverts.
- **Pas essayé** : la caméra (scan, photo d'ordonnance), alors que ses deux bibliothèques ont changé. Ni la tablette, ni l'iPhone.
- Reste : `flutter_secure_storage` 11, `flutter_riverpod` 3 et `go_router` 18 sont de grands sauts, non faits. `sqlite3_flutter_libs` est en fin de vie.

### Suite (23/12/2026) — Formulaires, lot F2 : les comptes (essais téléphone faits)

Validé par le porteur (« JE VALIDE LE LOT F2, oui aux trois ») : téléphone et adresse facultatifs, liste de mots de passe connus dans l'application, indicatif du pays ajouté.

**Règles, écrites une seule fois** (`AccountFields.php` au serveur, `account_fields.dart` au téléphone)
- Saisie mise au propre : espaces en trop, signes invisibles, e-mail et identifiant en minuscules.
- E-mail complet exigé (« a@b » refusé). Le même e-mail en majuscules est le même compte ; la connexion ignore les majuscules.
- Téléphone : « 699 11 22 33 » devient « +237 699112233 » (`PhoneNumber.php`, `config/phone_codes.php`). Le pays vient du lieu du compte. Sans pays connu (Admin Sago), l'indicatif est demandé. Un ancien numéro non modifié ne bloque pas la fiche.
- Mot de passe : 72 caractères au maximum, et pas un mot trop connu même décoré (`KnownPasswords.php`, 142 mots ; même liste au téléphone, comparée par un test).
- Un mot de passe choisi par quelqu'un d'autre est toujours changé à la première connexion : la case à cocher est remplacée par une phrase.
- Double envoi : un seul compte, une phrase au lieu d'une erreur 500. Au plus 20 comptes par minute et 200 par heure pour une personne ; un refus « trop de demandes » n'est plus gardé en mémoire 30 jours, donc le téléphone peut réessayer.

**Vérifié** : 452 tests serveur, 264 tests téléphone. Copie du site : attaques rejouées, double-clic dans un vrai navigateur, première connexion, profil des 9 comptes, comptes créés par Admin Projet, Coordination (2) et Sago (organisation).

**Reste avant de dire « bon »**
- ~~Vraie base : ajouter la case « adresse »~~ Fait le 23/12/2026, accord du porteur (« Oui, ajoute-la »). Sauvegarde : `/data/avant-adresse-20261223-145526.sqlite`. 79 tables comparées : aucune donnée changée, base saine.
- Téléphone : version installée, formulaires pas encore essayés. Le porteur se servait de l'application (compte fosa) : essais arrêtés. Pendant environ un quart d'heure, le téléphone a été tourné vers la copie d'essai ; rien n'y a été enregistré par lui.
- Pour F3 : la recherche « % » rend toute la liste ; projet avec premier Admin à essayer à l'écran.

### Lot F2, essais sur le téléphone (23/12/2026, sur la copie)

Le porteur confirme : le scan et la photo d'ordonnance marchent (lot F1).

Réussi :
- Admin Projet : saisies fausses refusées, compte créé avec deux touches rapides (un seul compte), compte modifié, e-mail déjà pris refusé.
- Admin Projet et Coordination : compte créé sans serveur, arrivé au serveur après le retour.
- Première connexion : mot de passe trop connu et confirmation différente refusés, bon mot de passe accepté. Profil juste, avec l'adresse.

Deux défauts trouvés et corrigés :
- Les phrases d'erreur étaient coupées par « … » : elles tiennent sur 3 lignes (`app_theme.dart`).
- Le refus du serveur passait DERRIÈRE la fenêtre : il passe devant (`app_form_sheet.dart`, essai `form_sheet_messages_test.dart`). Pour un projet, la vraie raison du serveur est écrite (`scoped_projects_page.dart`), vu à l'écran.

265 essais du téléphone réussis, analyse propre, application réinstallée.

Derniers essais, réussis :
- Coordination : projet avec son premier Admin (saisies fausses, e-mail déjà pris, puis création).
- Sago : organisation avec son premier Admin (sans pays, saisies fausses, e-mail déjà pris, puis création).

Troisième défaut trouvé et corrigé : le refus disait « admin.email ». Il dit « Cette adresse e-mail est déjà utilisée. » (`lang/fr/validation.php`, essai dans `FrenchValidationMessagesTest.php`). 453 essais du serveur réussis.

Non essayé : projet et organisation sans Internet avec leur premier Admin, tablette, iPhone.

### Suite (23/12/2026) — Formulaires, lot F3 : patients, ordonnances, FOSA, stock, fichiers joints

Validé par le porteur (« JE VALIDE LE LOT F3 »).

**Règles, écrites une seule fois** (`FormFields.php` au serveur, `form_fields.dart` au téléphone)
- Toutes les saisies sont mises au propre avant d'être vérifiées (`CleanFormInput.php`, `TextCleaner.php`). Un mot de passe n'est jamais touché. Les notes gardent leurs lignes.
- Quantités et prix : nombre simple, 4 chiffres après la virgule, 999 999 999 au plus. Avant, 1e300 entrait dans le stock et 0,00001 créait un mouvement de zéro.
- Noms : une vraie lettre, sans < ni >. Références et numéros de lot : sans < ni >. Une posologie ou une note peut contenir « < 38 ».
- Dates : naissance depuis 1900 ; ordonnance, réception, inventaire depuis 2000 ; péremption avant 2100.
- Perte, casse, correction, refus : une explication avec des mots (« ..... » refusé).
- Téléphone et e-mail : comme au lot F2, pour patients, FOSA et fournisseurs. Une ancienne valeur non modifiée ne bloque pas.
- Limites : 100 lignes par ordonnance ou dispensation, 200 par réception, 5000 par comptage.
- Fichier joint : image lisible, 12 000 points de côté au plus ; PDF avec un programme refusé.
- Recherche : « % » et « _ » sont de simples lettres (`whereContains`, dans `AppServiceProvider.php`), partout dans l'application. « search[]= » et une référence en liste ne font plus d'erreur 500.

**Vérifié** : 462 essais serveur (dont `FormFieldsTest.php`), 268 essais téléphone (dont `form_fields_test.dart`). Copie : attaques rejouées par l'API et dans les formulaires du site (FOSA, ordonnance avec fichier, dispensation, mouvement, réception, inventaire). Vraie base lue sans rien changer : aucune fiche actuelle n'a de nom ou de quantité que les règles refuseraient.

**Essais sur le téléphone (23/12/2026, sur la copie), version installée**
- Agent : ordonnance fausse refusée, bonne enregistrée.
- Admin FOSA : patient, perte (sans serveur puis envoyée), nouveau lot, réception (brouillon), inventaire (quantité « 1e2 » et raison « ..... » refusées, puis soumis).
- Admin Projet : FOSA créée sans serveur puis envoyée, FOSA modifiée, pharmacie ajoutée, inventaire refusé avec un motif.
- Coordination : FOSA validées sans serveur. Sago : organisation créée sans serveur.

**Trois défauts trouvés et corrigés**
- « Corriger et renvoyer » ne marchait jamais : le serveur gardait le refus et rejetait l'envoi corrigé. Il ne garde plus que les réussites, donc toujours pas de doublon (`EnsureIdempotentApiRequest.php`, essai dans `IdempotencyTest.php`).
- « Voir » (envois en attente) ramenait à l'accueil pour Sago, la Coordination et l'Admin Projet. La page s'ouvre pour chacun, avec ses seuls envois (`application_access.dart`, essai dans `application_access_test.dart`).
- Comptage d'inventaire : le refus ne disait pas quel lot. Il le nomme (`inventories_page.dart`, essai dans `inventory_validation_test.dart`).

463 essais serveur et 270 essais téléphone réussis, analyse propre. Vrai site remis sur le téléphone, copie arrêtée.

**Non essayé sur le téléphone** : quantité d'une dispensation (il faut une photo de l'ordonnance), compensation d'un mouvement et fiche de lot (aucun compte d'essai n'a ce droit), tablette, iPhone.

**Corrigé ensuite (24/12/2026)** : la flèche « Retour » du bandeau bleu était blanche sur fond clair. Elle a le même fond que le bouton Menu (`app_banner_bar.dart`, essai `app_banner_bar_test.dart`). 271 essais téléphone réussis, vue et touchée sur le téléphone.

**Vu, pas corrigé** : le résumé d'une nouvelle FOSA montre les doubles espaces tapés (le serveur reçoit le bon nom).

**Vu, hors du lot** : les commandes (`SupplyOrderController.php`) n'ont pas encore les limites de quantité ni de référence ; téléphones et e-mails des organisations, coordinations et bailleurs non plus. Une image PNG avec du texte ajouté à la fin est acceptée : elle est rangée dans un dossier privé, sous un nom choisi par le serveur, jamais exécutée.

### Suite (24/12/2026) — Lot F4 : protections du navigateur et réglages de production

Validé par le porteur (« JE VALIDE LE LOT F4 »).

**Règle CSP** (`AddSecurityHeaders.php`)
- Le navigateur ne lance que nos scripts : nos fichiers, et ceux qui portent un mot secret nouveau à chaque page (« nonce »).
- Plus aucun code dans les boutons : 90 gestes environ (« Archiver ? », envoi d'un filtre, impression…) sont devenus des marques « data-… », lues par `resources/js/page-actions.js`.
- Les styles écrits dans les pages restent permis (32 pages en ont) ; les polices Google aussi.
- Un essai refuse toute nouvelle page avec du code dans un bouton ou un script sans mot secret.

**CORS** (`config/cors.php`) : aucun autre site ne peut lire l'API depuis un navigateur (avant : tous). Liste possible dans `CORS_ALLOWED_ORIGINS`. Le téléphone n'est pas concerné.

**Production**
- Détail des erreurs toujours caché, cookie en HTTPS seulement, même si on oublie de le régler (`config/app.php`, `config/session.php`).
- Le site ne répond qu'à son vrai nom (`APP_URL`) ; un proxy n'est cru que si son adresse est dans `TRUSTED_PROXIES`.
- Contrôle : `php artisan pharmacare:production:check` (ne change rien, ne montre aucun secret). Modèle : `backend/.env.production.example`.

**Vérifié** : 470 essais serveur (dont `BrowserProtectionTest.php`). Navigateur, sur la copie : 126 pages ouvertes avec 7 comptes, aucun blocage ; chaque bouton changé essayé avec « Non » puis « Oui », zéro échec ; une attaque faite exprès est bloquée. Mode production essayé sur un serveur jetable : faux nom refusé, page 500 sans détail.

**Non essayé** : l'application du téléphone (son code n'a pas changé ; ses appels ont été rejoués depuis l'ordinateur), un vrai serveur en HTTPS, Firefox et Safari.

**Droits sur les lots (à décider)** : `docs/04` dit que l'Admin Site (Admin FOSA) gère « réceptions, lots, stocks ». Mais `DatabaseSeeder.php` ne lui donne ni `batches.manage` ni `stocks.adjust` dans la matrice finale : aucun rôle ne les a.

## Suite (24/12/2026) — L'Admin FOSA gère les lots et compense un mouvement

Décision du porteur (« Oui, donne-le »), selon le document 04 (« Réceptions/lots/stocks : G » pour l'Admin Site). Avant, aucun rôle n'avait ces droits.

- Droits `batches.manage` et `stocks.adjust` donnés à `site_admin` seulement (`DatabaseSeeder`, migration `2026_12_24_100000_site_admin_manages_batches`).
- Garde-fous (`BatchGuardService`) : pas de changement d'un lot utilisé par une autre FOSA ; pas d'archive avec du stock ou une quarantaine en cours ; un lot déjà utilisé garde son médicament.
- Un mouvement né d'une dispensation ne se compense pas : on utilise son « retour » (sinon le stock serait compté deux fois).
- Un lot archivé reste lisible dans l'historique. Un numéro qui dort aux archives ne se recrée pas.
- Site : « Archiver » et « Restaurer » un lot demandaient aussi `catalog.manage` (toujours refusé) : corrigé. Un refus du stock s'affiche en phrase simple, plus de page d'erreur anglaise. Boutons cachés à ceux qui n'ont pas le droit. Mention « Compensé ».
- Téléphone : « Compenser » caché si c'est déjà fait ou si c'est une dispensation.

**Essais** : 482 serveur et 271 téléphone réussis. Site (copie) : créer, archiver (Non/Oui), restaurer, quarantaine, libérer, compenser, refus. Téléphone (copie) : compenser, créer, modifier, archiver, restaurer, deux refus, modification et compensation hors ligne puis envoi unique, compte Agent sans bouton.

**Vraie base** : sauvegarde `/data/avant-lots-20261224-074400.sqlite` (79 tables, saine). Seules `migrations` (+1) et `permission_role` (+2) ont changé.

**Restent** : pas de bouton « Modifier » un lot sur le site ; pas de quarantaine sur le téléphone .

## Suite (24/12/2026) — Écart d'inventaire bloqué, fiche FOSA « Pharmacies (0) » corrigée

**Écart d'inventaire** : décision du porteur (« Non, bloque-le »). La FOSA ne peut plus compenser un écart validé par l'Admin Projet : pas de bouton (site, téléphone), et le serveur refuse avec une phrase claire. Pour corriger : refaire un inventaire. Code : `StockMovement::NOT_COMPENSABLE`, `StockLedgerService`, `stocks_page.dart`.

**Fiche FOSA (téléphone)** : `structure_service.dart`, `facilities_page.dart`.
- Cause : les pharmacies et départements ajoutés sans Internet n'étaient pas relus, seulement les sites.
- Corrigé aussi : sans Internet, l'ancienne liste écrasait un changement ou un archivage en attente ; une recherche remplaçait la liste gardée ; la fiche ne se rechargeait pas après l'envoi.
- Ajouté : « En attente de synchronisation » sous l'élément concerné.

**Essais** : 483 serveur, 276 téléphone (dont `facility_children_offline_test.dart`). Sur le téléphone (copie) : ajout avec et sans Internet, modification et archivage sans Internet, fiche mise à jour toute seule après l'envoi automatique.

## Suite (24/12/2026) — Le téléphone montre toutes les FOSA, pas seulement 20

Accord du porteur (« Oui, corrige-la »).

- Cause : le serveur envoie par pages de 20 et le téléphone ne lisait que la première. Il lit maintenant toutes les pages (`local_first_repository.dart` : `pagedKey`, `responsePages` ; `structure_service.dart`).
- Même limite trouvée et corrigée dans « Assistance aux organisations » de l'Admin Sago (`platform_configuration_service.dart`).
- Réseau coupé au milieu : la liste déjà gardée reste entière.
- Serveur : ordre fixe (nom, puis identifiant) pour ne sauter personne entre deux pages.

**Essais** : 483 serveur, 281 téléphone (dont `all_pages_test.dart`). Téléphone (copie) : 45 FOSA affichées avec et sans Internet, recherche de la dernière sans Internet, 27 organisations sur 27.

**Reste** : « Historique » de l'Admin Sago montre seulement les 20 derniers changements.

## Suite (24/12/2026) — « Modifier un lot » (site), quarantaine (téléphone), « Voir plus » (Historique)

Demande du porteur (« Modifier un lot (site). Corrige aussi ceci »).

- **Modifier un lot, site** : bouton « Modifier » dans Stocks → « Gérer les lots » (`catalog/partials/batch-edit.blade.php`). Un refus rouvre la fenêtre avec la saisie. Le journal d'audit garde l'ancienne et la nouvelle fiche. Un fournisseur archivé reste sur le lot. « Créer le lot » propose tous les produits, plus seulement les 20 premiers.
- **Quarantaine, téléphone** : page Stocks, bouton bouclier « Mettre en quarantaine », liste « Quarantaines et destructions », « Libérer » (`quarantines.dart`, `stock_service.dart`). Droit `stocks.adjust`. Marche aussi sans Internet. La page se recharge après l'envoi (`refresh_after_sync.dart`, commun avec la fiche FOSA).
- **Défaut trouvé et corrigé** : on pouvait « Compenser » une quarantaine et aussi la « Libérer » ; les boîtes revenaient deux fois. Une quarantaine suivie se termine seulement par « Libérer » (`StockLedgerService::belongsToHold`).
- **Historique de l'Admin Sago, téléphone** : bouton « Voir plus », 20 par 20 ; ce qui a été vu reste lisible sans Internet.

**Essais** : 486 serveur, 287 téléphone (dont `quarantine_and_history_test.dart`). Site (copie) : modifier, refus, annuler, petit écran, quarantaine puis libération.

**Téléphone (copie), testé ensuite** : quarantaine et libération avec et sans Internet (envoi automatique, une seule fois, stock exact), refus, Agent sans bouton, « Voir plus » 20 par 20 jusqu'aux 45 changements, relus hors ligne. Corrigé pendant l'essai : la page Stocks ne remonte plus en haut quand elle se recharge.

## Suite (24/12/2026) — « Nouveau mouvement » → « Mise en quarantaine » entre dans la liste

Accord du porteur (« Oui, inscris-les »).

- Le mouvement et sa ligne « Quarantaines et destructions » sont écrits ensemble, site et téléphone (`StockLedgerService::hold`, `recordFromForm`). On peut donc la « Libérer ».
- « Sortie de quarantaine » par « Nouveau mouvement » est refusée si le lot a une quarantaine en cours : sinon les boîtes reviendraient deux fois.
- Téléphone : la ligne se voit tout de suite, même sans Internet (`stocks_page.dart`).
- Vraie base : aucune ancienne quarantaine, rien à rattraper.

**Essais** : 487 serveur, 288 téléphone. Site (copie) : quarantaine de 8, refus de la sortie directe, libération, stock exact.

**Téléphone (copie), testé ensuite** : quarantaine par « Nouveau mouvement » avec et sans Internet, sortie directe refusée, libération, envoi automatique une seule fois, stock exact.

## Suite (24/12/2026) — Kits et listes standards du site : plus de produit perdu

Accord du porteur (« Oui, corrige-les »).

**Ce qui n'allait pas**

- Le choix ne montrait que 20 produits : modifier un kit enlevait les autres.
- Une seule case « Quantité » pour tout le kit : à chaque modification, les autres produits repassaient à 1.
- Une nouvelle version de liste repartait de zéro, et perdait les quantités mini / maxi, les notes et le contexte (niveau de soins, pathologies…).
- Les boutons de modification se voyaient sans le droit (le serveur refusait déjà).

**Ce qui est fait**

- Une fenêtre avec tous les produits, une recherche, une case à cocher et une quantité pour chacun (`catalog/partials/product-picker.blade.php`, `kits-and-lists.blade.php`).
- Une quantité oubliée est refusée. Un produit archivé reste dans le kit. Après un refus, rien n'est à ressaisir.
- Nouvelle version : les produits de la dernière sont déjà cochés, ses réglages sont gardés.
- Sans le droit `catalog.manage` : lecture seule, aucun bouton.

**Essais** : 493 serveur, aucun échec. Site (copie) : créer, modifier, archiver, restaurer un kit ; nouvelle version et nouvelle liste ; refus ; petit écran ; compte sans le droit.
Téléphone : pas de page Kits, `mobile/` n'a pas changé.

**Décidé ensuite** : la Coordination gère les kits (voir plus bas).

## Suite (24/12/2026) — Droits par boutons, lot D1 (la base), et kits à la Coordination

Demande du porteur : chaque chef active ou désactive, dans ses Paramètres, les droits du niveau juste en dessous. Lot D1 validé (« Je valide D1 »).

**Décisions du porteur**

- Les kits vont directement à la Coordination. Sago n'est pas concerné : pas de bouton pour les kits.
- Un bouton agit sur tout un endroit (Coordination, projet, FOSA). Pour l'Agent : compte par compte.
- Au départ, tout reste comme avant.
- Droit coupé pendant qu'un téléphone est sans Internet : ce qui a été fait avant la coupure est accepté, le reste est refusé. À faire au lot D4 (premiers boutons de la FOSA) ; la date de chaque changement est déjà gardée.

**Ce qui est fait (serveur, sans écran)**

- Table `delegated_rights` : vide = rien ne change.
- `App\Support\DelegableRights` : la liste des boutons. `DelegatedRightsService` : le seul endroit qui calcule les vrais droits, et qui vérifie qui peut toucher un bouton.
- Seul le chef direct, chez lui, et pas en lecture seule. Chaque changement est au journal (`delegated_right.changed`).
- Un droit coupé pour une FOSA l'est aussi pour ses Agents.
- Nouveau droit `kits.manage` : il n'ouvre ni les fournisseurs, ni les référentiels. Accès par le bouton « Kits » de la page Liste standard.
- Les kits appartiennent à l'organisation : toutes ses Coordinations voient et modifient les mêmes.

**Vraie base** : sauvegarde `/data/avant-droits-20261224-101853.sqlite` (79 tables, saine). Seuls changements : `permissions` (+1), `permission_role` (+1), `migrations` (+2), table `delegated_rights` vide.

**Erreur de ma part** : le code lisait la nouvelle table avant qu'elle existe dans la vraie base. Pendant quelques minutes, les pages du site ont pu afficher une erreur. Règle ajoutée : créer la table d'abord, écrire le code qui la lit ensuite.

**Essais** : 501 serveur, aucun échec (dont `DelegatedRightsTest.php`, chaque bouton essayé). Site (copie) : la Coordination crée, modifie, archive et restaure un kit ; fournisseurs et référentiels refusés ; FOSA avec les lots coupés : refusée. Téléphone : `mobile/` n'a pas changé, rien d'essayé dessus.

**À voir au lot D4** : le lien « Gérer les lots » reste visible quand le droit est coupé (le serveur refuse).

**Suite** : D2 (Paramètres de Sago), D3 (Coordination), D4 (Admin Projet), D5 (Admin FOSA), D6 (téléphone). Chacun attend sa validation.

## Suite (24/12/2026) — Droits par boutons, lot D2 : les Paramètres de Sago (site)

Lot validé par le porteur (« Je valide D2 »). Aucune nouvelle table.

- **Paramètres de Sago → « Droits des Coordinations »** : on choisit une Coordination, puis on touche ses six boutons (produits, listes standards et configuration médicale, projets, bailleurs et programmes, comptes, téléchargement des rapports). Éteindre demande une confirmation. On voit qui a changé quoi, et quand. Pas de bouton pour les kits (décision du porteur).
- **Journal d'audit** : « Droits · Activation » ou « Droits · Désactivation », avec le nom du droit et de la Coordination.
- **Deux trous fermés**. « Gérer les comptes » coupé, la Coordination pouvait encore : 1) suspendre, réactiver ou débloquer un compte ; 2) créer un Admin Projet en même temps qu'un projet. Le serveur refuse maintenant, et les boutons sont cachés. Le projet seul reste possible.
- Le nom du bouton des listes dit aussi « configuration médicale », car il coupe les deux.

**Essais** : 504 serveur, aucun échec. Site (copie) : les six boutons éteints puis rallumés à la main ; Coordination coupée : boutons cachés, actions refusées, lecture des rapports et kits gardés ; autre Coordination inchangée ; chaque bouton ne coupe que son droit. Rallumés : bailleur, projet, compte, produit et liste enregistrés, compte suspendu puis réactivé, rapport téléchargé. Petit écran, mode sombre et anglais vus.

**Non essayé** : le téléphone. `mobile/` n'a pas changé : il peut encore montrer un bouton que le serveur refusera (lot D6).

**Suite** : D3 (Paramètres de la Coordination → Admin Projet), après validation.

## Suite (24/12/2026) — Droits par boutons, lot D3 : les Paramètres de la Coordination (site)

Lot validé par le porteur (« Je valide D3 »). Aucune nouvelle table.

- **Paramètres de la Coordination → « Droits des Admin Projet »** : on choisit un projet, puis on touche ses quatre boutons (gérer les FOSA, gérer les comptes des FOSA, valider les inventaires, télécharger les rapports). Un bouton vaut pour tous les Admin Projet du projet. La Coordination ne voit que ses projets. Un compte en lecture seule ne voit pas ces boutons.
- La page est la même que celle de Sago (lot D2) : une seule vue, un seul service.
- Les changements sont aussi écrits dans « Journal des actions » de la Coordination.
- Accueil de l'Admin Projet : « Gérer les FOSA » devient « Voir les FOSA » quand le droit est coupé.
- **Avertissement sur « Valider les inventaires »** : la Coordination a ce droit, mais sa page Inventaires est fermée (403). Si le droit est coupé, personne ne peut valider : l'inventaire reste en attente et la FOSA ne peut pas en ouvrir un autre. La question de confirmation le dit. À décider par le porteur : ouvrir ou non cette page à la Coordination.

**Essais** : 507 serveur, aucun échec. Site (copie) : les quatre boutons éteints puis rallumés à la main. Droits coupés : boutons cachés, actions refusées, lecture gardée. Droits rallumés : FOSA et compte créés, inventaire fait par la FOSA puis validé, rapports Excel, Word et impression ouverts. Petit écran, mode sombre et anglais vus.

**Non essayé** : le téléphone (lot D6). `mobile/` n'a pas changé.

**Suite** : D4 (Paramètres de l'Admin Projet → FOSA), après validation.

## Suite (24/12/2026) — Droits par boutons, lot D4 : les Paramètres de l'Admin Projet

Lot validé par le porteur (« Je valide D4 »). Aucune nouvelle table.

- **Paramètres de l'Admin Projet → « Droits des FOSA »** : on choisit une FOSA, puis on touche ses neuf boutons (lots, mouvements de stock, corrections et quarantaine, entrées, dispensation, patients, inventaires, commandes, téléchargement des rapports). Un droit coupé l'est aussi pour les Agents de la FOSA.
- **Travail fait hors ligne avant la coupure** : accepté, et noté au journal d'audit (« Travail hors ligne accepté »). Le téléphone envoie l'âge de l'action en secondes (`X-Offline-Age`), pas l'heure : une horloge mal réglée ne gêne pas. Limite : 30 jours. Fait après la coupure, ou sans âge : refusé.
- **Limite à connaître** : l'âge est donné par le téléphone. Une personne qui trafiquerait son téléphone pourrait mentir sur l'âge. Elle ne peut utiliser qu'un droit de son propre rôle, coupé depuis moins de 30 jours, et chaque cas est noté.
- **Message clair partout** : « Votre responsable a désactivé ce droit. Demandez-lui de le réactiver. » Écrit à un seul endroit, il sert aussi aux boutons de Sago et de la Coordination.
- Le lien « Gérer les lots » disparaît quand le droit est coupé.

**Essais** : 513 serveur et 290 téléphone, aucun échec. Site (copie) : les neuf boutons éteints puis rallumés à la main ; chaque bouton ne coupe que son droit ; coupés : boutons cachés, actions refusées, lecture gardée ; rallumés : lot, mouvement, quarantaine, entrée validée, patient, dispensation, inventaire, commande et rapport réussis. Petit écran, mode sombre et anglais vus. Le vrai code d'envoi du téléphone, lancé sur l'ordinateur contre la copie : patient créé avant la coupure accepté, patient créé après refusé avec le message.

**Non essayé** : la nouvelle version sur le vrai téléphone. Elle est fabriquée, pas installée : le porteur se servait du téléphone. Tant qu'elle n'est pas installée, un travail fait avant la coupure est refusé, mais il reste gardé dans le téléphone.

**Suite** : essai sur le téléphone, puis D5 (Paramètres de l'Admin FOSA → Agent) après validation.

## Suite (24/12/2026) — D4 essayé sur le téléphone ; la Coordination valide les inventaires

**D4 sur le vrai téléphone (relié à la copie)** : deux pertes notées hors ligne. Celle d'avant la coupure du droit est acceptée et notée au journal d'audit. Celle d'après est refusée avec la phrase claire ; elle reste dans « À corriger ». Droit rallumé : « Renvoyer » l'envoie.

**Décision du porteur : la Coordination peut valider les inventaires.** Elle avait déjà le droit dans la base ; seules ses pages étaient fermées. Aucun changement de base.

- Menu « Inventaires » ouvert à la Coordination, sur le site et sur le téléphone, pour ses FOSA seulement.
- Elle lit, valide, refuse avec un motif et exporte. Créer, démarrer, compter et soumettre restent à la FOSA. En lecture seule : elle regarde seulement.
- La cloche prévient la Coordination seulement si aucun Admin Projet ne peut valider.
- La phrase de confirmation du bouton « Valider les inventaires » (Paramètres de la Coordination) dit maintenant que seule la Coordination pourra encore valider.

**Décision du porteur** : les « 0 » de l'accueil de la Coordination, à la place de « — », viennent de lui. On les garde.

**Essais** : 516 serveur et 291 téléphone réussis. Un essai de sécurité disait encore que la page était fermée : mis à jour, puis relancé avec succès. À la main : inventaire validé sur le téléphone (stock corrigé de -3), un autre refusé sur le site ; Coordination du Tchad : ne voit rien.

**Défaut trouvé (corrigé ensuite, voir plus bas)** : hors ligne, « Nouveau mouvement » a des listes vides tant qu'on ne l'a pas ouvert une première fois avec Internet. Il existait avant D4.

**Suite** : D5 (Paramètres de l'Admin FOSA → Agent), après validation.

## Suite (24/12/2026) — Téléphone : les formulaires ont leurs listes sans Internet

Demandé par le porteur (« Corrige d'abord »). Le serveur n'a pas changé.

**Cause** : une liste (sites, médicaments, lots…) n'était gardée que si on avait déjà ouvert le formulaire avec Internet.

**Correction** : après chaque synchronisation, au plus une fois par quart d'heure, le téléphone garde les listes des formulaires, selon le rôle et les droits (`offline_form_data.dart`). FOSA : mouvements, stock, lots, dispensation, patients, entrées, inventaires, commandes. Admin Projet : FOSA et comptes. Coordination : projets et comptes. Internet coupé en route : on recommence à la synchronisation suivante. Les fiches en attente d'envoi ne sont pas effacées. Si rien n'a encore été gardé, « Nouveau mouvement » l'explique au lieu d'ouvrir un formulaire vide.

**Essais** : 297 téléphone, aucun échec. Sur le vrai téléphone (relié à la copie), connexion puis coupure sans rien ouvrir avant : mouvement enregistré hors ligne puis reçu une seule fois par le serveur ; formulaires inventaire, réception, dispensation, FOSA, compte et projet ouverts avec leurs listes.

**Non essayé sur le téléphone** : les formulaires des lots et des commandes, le compte Agent. Ils sont couverts par les essais automatiques.

**Trouvé, non corrigé** :
- Les listes des pages jamais ouvertes avec Internet disent « Aucune réception », « Aucun inventaire », « Aucune dispensation » ou « Aucun projet » : c'est faux, elles ne sont pas encore chargées.
- « Synchroniser maintenant » respecte l'attente entre deux essais (jusqu'à 5 minutes). Rien n'est perdu, mais le bouton semble ne rien faire.
- Pour un projet précis, la configuration médicale et les bailleurs ne sont pas préparés d'avance pour la Coordination.

## Suite (24/12/2026) — Téléphone : « Aucun… » trompeurs et « Synchroniser maintenant »

Demandé par le porteur (« Corrige les deux »). Le serveur n'a pas changé.

**Listes** : le téléphone retient maintenant qu'une liste est déjà arrivée, même vide. Sans Internet, une liste jamais reçue dit « Cette liste n'est pas encore sur ce téléphone. Connectez-vous à Internet une première fois. » (`never_loaded.dart`). Une liste reçue vide dit toujours « Aucun… ». Les compteurs des réceptions et du stock montrent « — » au lieu de 0. Pages : réceptions, inventaires, dispensation, commandes, stock, lots, FOSA, sites, projets, bailleurs, coordinations, organisations, comptes, notifications.

**Bouton** : il envoie tout de suite, sans attendre l'heure prévue du prochain essai. Ces essais ne comptent pas dans la limite des dix. Si un envoi est déjà en cours, le bouton attend sa fin : jamais de doublon. Serveur muet : « le reste repartira tout seul, rien n'est perdu » au lieu de « à corriger ».

**Corrigé en passant** : la recherche d'un lot sans Internet ne trouvait jamais rien.

**Essais** : 302 téléphone, aucun échec. Sur le vrai téléphone (relié à la copie) : messages vus pour réceptions, inventaires, ordonnances, dispensations et projets ; deux envois ratés, puis envoi réussi à la première touche après le retour d'Internet, reçu une seule fois.

**Non essayé à la main** : une liste vraiment vide, les autres pages, l'anglais, la recherche d'un lot hors ligne (essais automatiques pour la liste vide et la recherche).

**Reste** : la page Catalogue garde son message « Rien à montrer pour le moment. ».

## Suite (24/12/2026) — Lot D5 : l'Admin FOSA règle les droits de chaque Agent

Validé par le porteur (« Je valide D5 »). Site et serveur seulement ; aucune nouvelle table.

**Fait**
- Paramètres de l'Admin FOSA : panneau « Droits des Agents ». On choisit un Agent, puis on touche un bouton. Le réglage vaut pour ce compte seulement.
- Six boutons. Allumés au départ : dispenser, enregistrer les ordonnances. Éteints au départ : entrées en stock, inventaires, commandes, mouvements de stock.
- Si l'Admin Projet a coupé un droit pour la FOSA, le bouton de l'Agent est bloqué, avec la raison. Quand il le rend, l'ancien réglage de l'Agent revient tel quel.
- Chaque changement est noté au journal de sécurité (qui, pour qui, quel droit).

**Corrigé pendant les essais** : un Agent sans le droit de dispenser qui envoyait quand même le formulaire lisait une demande de photo. Le serveur dit maintenant que le droit est désactivé. Rien n'était enregistré avant non plus.

**Trouvé** : les anciennes cases « Autorisations opérationnelles du site » (fiche d'un compte) ne sont pas accessibles à l'Admin FOSA. Pas de double réglage pour lui ; ce code n'a pas été touché. Si un ancien réglage existe, le bouton le lit et peut le couper.

**Essais** : 521 serveur, aucun échec. À la main sur la copie : les six droits donnés, puis un vrai enregistrement avec chacun ; les six coupés, boutons disparus et envois refusés ; blocage par l'Admin Projet puis retour ; sombre, anglais, petit écran.

**Non essayé à la main** : un deuxième Agent et une autre FOSA (essais automatiques seulement) ; l'Agent sur le vrai téléphone (il était utilisé).

**À savoir** : la page « Commandes » n'est pas dans le menu de la FOSA ni de l'Agent. L'Agent qui a ce droit y va par son adresse.

**Suite** : D6 (mêmes boutons sur le téléphone), après validation.

## Suite (24/12/2026) — Lot D6 : les boutons de droits sur le téléphone

Validé par le porteur (« Je valide D6 »). Aucune nouvelle table.

**Fait**
- Paramètres du téléphone : la même carte que sur le site, pour Sago, la Coordination, l'Admin Projet et l'Admin FOSA. Rien pour l'Agent ni pour un compte en lecture seule.
- Mêmes règles que le site : le serveur a un seul endroit qui décide (`DelegatedRightsService`). Nouvelles adresses : `GET /api/v1/profile/rights` et `PUT /api/v1/profile/rights/{type}/{endroit}/{droit}`.
- Éteindre demande une confirmation. Un droit coupé pour toute la FOSA est bloqué, avec la raison.
- Sans Internet : on voit la dernière copie ; un bouton touché est marqué « En attente d'envoi » et part à la synchronisation.
- Un bouton touché sans Internet n'écrase pas un changement plus récent : le serveur le refuse et dit qui a changé le droit. Le journal garde aussi l'heure du geste.

**Corrigé pendant les essais**
- Après l'envoi, le bouton restait marqué « en attente ». Le serveur rend maintenant le bouton touché.
- Deux gestes faits dans la même seconde pouvaient partir dans le désordre. Ils partent dans l'ordre (toute la file d'attente en profite).

**Essais** : 523 serveur et 309 téléphone, aucun échec. Le vrai code du téléphone, lancé depuis l'ordinateur contre la copie du serveur : les 25 boutons des quatre chefs éteints et rallumés, puis trois gestes sans Internet envoyés dans l'ordre pour chaque chef. Le panneau du site marche toujours (Coordination regardée à la main).

**Sur le vrai téléphone (relié à la copie)** : FAIT.
- Sago, Coordination (avec son avertissement), Admin Projet et Admin FOSA : tous leurs boutons s'affichent. 9 boutons touchés sur les 25, « Annuler » compris. Les autres sont testés par le même code depuis l'ordinateur.
- Agent : gagne « Nouvelle réception », « Nouvel inventaire » et « Nouveau mouvement » (vrai mouvement de -2 reçu par le serveur), perd l'ajout de dispensation quand le droit est coupé, le retrouve ensuite. Pas de carte de droits pour lui.
- Droit coupé par l'Admin Projet : bouton bloqué chez l'Admin FOSA, avec la raison.
- Sans Internet, sans avoir ouvert la page avant : boutons lisibles, trois touchés, « En attente d'envoi ». Au retour : deux reçus, le troisième refusé car changé entre-temps sur le site, avec la phrase claire ; puis abandonné.

**Non essayé sur le vrai téléphone** : l'anglais et le mode sombre de cette carte (anglais couvert par un essai automatique).

**Suite** : les six lots D1 à D6 sont faits.

## 24/12/2026 : lot V1, contrôle général (sans modification)

**Demande du porteur** : avant tout envoi sur Git, contrôler tous les comptes, le site et le téléphone. Lots validés un par un : V1 contrôle, V2 retouche visuelle, V3 rapports, V4 Synchronisation du site, V5 stock et notifications, V6 épuration.

**Fait** : les pages du menu et leurs sous-pages ouvertes sur la copie avec les cinq comptes, espaces mesurés, code lu par trois agents puis vérifié. Le résultat est dans [audit-general-2026-12-24.md](audit-general-2026-12-24.md).

**À retenir** : l'« Échec de synchro » des tableaux de bord ne marche plus depuis l'envoi 387e91f1 (on ne garde que les envois réussis). À réparer en V4.

**Pas fait** : les écrans du téléphone en direct, le mode sombre, l'anglais, les fenêtres ouvertes.


## 24/12/2026 : lot V2, retouche visuelle (site et téléphone testés)

**Validation** : « Je valide V2 ».

**Fait sur le site**
- Espaces : une seule règle commune dans `design-system.css` (20 px entre deux blocs, 16 px entre un titre et ce qu'il annonce). Page « Produits médicaux », lots, kits, référentiels, organisations, entrées en stock, comptes.
- Motifs : nouvelle fenêtre `components/reason-sheet.blade.php`, au centre. Elle sert à « Refuser » un inventaire, « Compenser », « Libérer », « Retour ». Plus aucune case de motif visible dans une page.
- Boutons trompeurs cachés : comptage d'un inventaire, modification des produits, des référentiels et des fournisseurs.
- « Annuler » n'est plus rouge ; une erreur n'est plus verte ; « Refuser » et « Refusé(e) » partout.
- Menu : la bonne ligne reste allumée, un nom long passe à la ligne. Lien « Retour » visible dans les fiches de compte.
- Petit écran : chaque case du comptage a son nom.

**Fait sur le téléphone**
- Espace entre les cartes, titre « Stocks », deux cartes de même hauteur, « Dispensation » entier.
- « Refuser » rouge, « Restaurer » vert.
- Cachés sans le droit : valider une réception, ajouter ou modifier une FOSA et ses pharmacies, créer un compte.

**Essais** : serveur 525 réussis ; téléphone 311 réussis, 0 avertissement. Sur la copie du site, à la main : quarantaine, libération, compensation, retour, inventaire créé, compté, soumis puis refusé avec son motif (sans motif, rien ne part).

**Vrai téléphone (accord « Oui, il est libre »), sur la copie d'essai, les cinq comptes**
- Agent : « Valider » absent sans le droit, présent avec. FOSA : lot restauré, réception validée (stock 57 455 → 61 355). Admin Projet et Coordination : un inventaire refusé chacun, motif obligatoire. Admin Projet sans le droit : aucun bouton sur les FOSA, leur fiche et les comptes. Sago : accueil et organisations ouverts.
- Trouvé et corrigé pendant l'essai : cartes d'inventaire collées, et aussi quarantaines, lignes de réception, produits, comptage ; cartes de l'accueil de hauteurs différentes. Nouvel essai `card_spacing_test.dart`. Suite du téléphone : 312 réussis.
- Mode sombre regardé (site et téléphone), anglais regardé sur une page du site.

**Constats pour la suite (pas corrigés, hors du lot V2)**
- Le téléphone ne relit les droits qu'à la connexion : un droit donné ou coupé ne change les boutons qu'après s'être reconnecté. Le serveur, lui, refuse tout de suite. Proposé pour V4.
- Réception refusée parce qu'un inventaire gèle le stock : le téléphone dit seulement « Le serveur a refusé la validation », sans la vraie raison. Proposé pour V4.
- Cartes de chiffres sans rapport sur Lots, Kits, Référentiels : V6.

## 24/12/2026 : lot V3, les rapports (site et téléphone testés)

Validé par le porteur : « Je valide V3 », puis « tu peux faire la compilation et tests dans le téléphone je valide ».

**Fait, site et téléphone**
- Bas de page : « PharmaCare » et « Page x / y ». Le titre et la période ne sont plus répétés.
- « Période : Mensuel » devient « Type : Mensuel ».
- Rapport journalier : la date n'est plus écrite à chaque ligne, ni dans « Aucune dispensation ce jour ».
- « Réceptions / Réceptions » devient « Réceptions / Enregistrées ». Pareil pour inventaires et commandes.
- Logo de la même taille partout, et présent sur l'écran Rapports du téléphone.
- CSV : la fiche complète, le groupe de chaque chiffre, et une virgule décimale (Excel lisait « 2.5 » comme le 2 mai).

**Fait, site**
- Le rapport d'une réception utilise la même feuille que les autres : logo, auteur, date, état, imprimable avec numéro de page. Les justifications ont leur tableau.
- Le CSV d'un inventaire : accents justes, FOSA, date, état, auteur.
- Vrai défaut corrigé : « 2,50 » s'écrivait « 2 50 » sur le site et dans Word.
- Mode sombre : le logo du menu a des coins arrondis au lieu d'un carré blanc.

**Fait, téléphone**
- PDF : un texte long passe à la ligne, il n'est plus coupé par « … ».

**Essais** : site 529 réussis. Fichiers du site ouverts dans Word et Excel. Rapports ouverts avec Admin FOSA et Admin Projet, sur la copie d'essai.

**Essais sur le vrai téléphone** (copie d'essai)
- FOSA : les 7 rapports du mois, le rapport d'activité du jour, téléchargement Excel, Word, CSV et PDF. Les fichiers copiés du téléphone ont été ouverts et regardés.
- Sans serveur (lien coupé) : rapports du mois et de l'année lus, date des données écrite, PDF créé.
- Agent : lit les rapports, sans bouton « Télécharger » (droit voulu).
- Admin Projet et Coordination : toutes les FOSA, puis une seule, et un téléchargement.
- Mode sombre regardé. Téléphone remis en « Clair », déconnecté, relié au vrai site.
- Site : 7 rapports du jour et du mois aussi ouverts en Coordination et en Agent.

**À savoir** : dans « Structure », la FOSA et l'Agent lisent le nom de leur pharmacie, le Projet et la Coordination lisent le nom de la FOSA. C'est la règle déjà codée ; à garder ou à changer par le porteur.

**Trouvé et corrigé pendant l'essai** : en mode sombre, les titres verts et bleus du rapport se lisaient mal sur le téléphone. Deux couleurs plus claires (`reportHeading`, `reportPanelTitle` dans `app_tokens.dart`), avec un contrôle automatique de lisibilité. Revu sur le téléphone. Tests du téléphone : 313 réussis.

## 24/12/2026 : lot V4, la synchronisation (site et téléphone testés)

Validé par le porteur : « Je valide V4 ».

**Réparé : « Échec de synchro »**
- Depuis l'envoi Git 387e91f1, le serveur ne gardait plus la trace d'un envoi refusé. L'alerte ne s'allumait donc plus.
- Il la garde de nouveau, mais seulement pour un travail fait sans Internet (le téléphone dit son âge). Une faute corrigée tout de suite, avec Internet, ne compte pas.
- On garde la raison du refus et le code de la fiche, chiffrés. Jamais le nom d'un patient.
- La trace part quand l'envoi repasse, ou quand la personne touche « Abandonner » (adresse `DELETE /api/v1/auth/refused/{clé}` ; sans Internet, cela attend et part seul).

**Fait : la page Synchronisation du site** (FOSA et Agent)
- État, dernier contact du téléphone, envois à corriger, envois reçus sur 7 jours.
- Ce qui est refusé et pourquoi, les téléphones de l'équipe (Admin FOSA seulement), les 10 derniers envois reçus.
- L'Agent ne voit que ses envois. Le Projet et la Coordination gardent le tableau de leur accueil ; cette page leur reste fermée.

**Téléphone** : « Abandonner » prévient le serveur ; titres plus justes (« Comptage — Inventaire » au lieu de « Modification »).

**Essais**
- Vrai échec depuis le téléphone (copie d'essai) : deux patients inventés créés sans serveur, codes pris entre-temps. Refus vus sur le téléphone, la page FOSA et les accueils du Projet et de la Coordination. Renvoyer : toujours refusé, une seule trace. Corriger : enregistré une fois. Abandonner sans Internet, puis retour du réseau : alerte éteinte partout.
- Page ouverte à 1366 et 390 px, en clair et en sombre. Tests automatiques : site 535, téléphone 314.

**À savoir**
- Une connexion sur le site compte aussi comme contact pour l'état « À jour » (règle déjà en place).
- Un refus compte 7 jours dans les alertes (règle déjà en place) ; sur le téléphone, il reste jusqu'à ce qu'on s'en occupe.
- Pour V6 : sur le téléphone, l'accueil Coordination écrit « — · aujourd'hui » quand la FOSA n'a pas de catégorie ; le texte de « Tout est envoyé » n'est pas centré.

## 24/12/2026 : lot V5, le stock et les notifications (site et téléphone testés)

Validé par le porteur : « Je valide V5 ».

**Messages « Nouveau produit disponible »**
- Quand ? Une réception est validée, ou du stock est ajouté à la main (stock initial, réception, autre entrée). Pas pour une sortie, un retour ou une correction, ni pour une réception toute refusée.
- Pour qui ? L'Admin FOSA, les Agents de cette FOSA et son Admin Projet. La personne qui a fait l'ajout n'en reçoit pas ; celle qui a saisi la réception garde « Réception validée ».
- Plusieurs ajouts à la main le même jour font un seul message, qui compte (« 2 ajouts au stock aujourd'hui »), tant qu'il n'est pas lu.
- Le message donne la FOSA et le nombre de produits, jamais le nom du médicament (règle déjà en place pour la cloche).
- L'Admin Projet n'a pas la page Stock (choix de la V1) : son message ouvre ses rapports.

**Le stock se met à jour seul**
- Le serveur donne un numéro qui change à chaque entrée ou sortie visible par la personne (`StockWatchService`, adresse `notifications/news`).
- Site : la page ouverte demande ce numéro toutes les 30 secondes et se recharge s'il a changé (accueil, stock, réceptions, lots, dispensation, rapports). Si la personne écrit, un bandeau « Le stock a changé » lui laisse le choix. Sans geste pendant 15 minutes, la page arrête de demander : la déconnexion automatique marche toujours.
- Téléphone : même question à chaque synchronisation (2 minutes). Si le stock a bougé, les écrans ouverts et les listes gardées hors ligne sont repris.
- Réparé : tirer l'accueil FOSA vers le bas rechargeait les chiffres sans les montrer.

**Essais**
- Site, copie d'essai : FOSA ajoute du stock, les pages de l'Agent et du Projet se mettent à jour en 24 secondes ; l'Agent écrit, rien n'est perdu ; réception REC-V5 validée, la Coordination voit ses chiffres bouger sans message ; Sago n'est pas concerné. Ordinateur, 390 px et mode sombre.
- Vrai téléphone, copie d'essai : l'accueil puis l'écran Stock de l'Agent se mettent à jour seuls ; tirer vers le bas marche ; la cloche et son lien s'ouvrent (Agent : Stocks, Projet : Rapports). La FOSA ajoute 8 boîtes sans Internet : un seul envoi au retour du réseau, stock 57 540, Agent et Projet prévenus. Lots, Réceptions et accueil Coordination ouverts.
- Tests automatiques : site 539, téléphone 316.

**À savoir**
- Les transferts entre sites n'envoient pas de message : aucun rôle n'a ce droit aujourd'hui.
- Sur le téléphone, une entrée faite sans Internet n'est ajoutée au total affiché qu'après son envoi (comme avant). Au retour du réseau, l'envoi peut attendre le passage suivant, 2 minutes au plus ; « Synchroniser maintenant » l'envoie tout de suite.

## 24/12/2026 : lot V6, la liste avant l’épuration

Validé par le porteur : « Je valide V6 ». Première étape seulement : la liste est dans `docs/epuration-v6-liste.md`. Rien n’est enlevé avant son accord. Trouvé en plus : la FOSA et l’Agent ne voient leur liste standard ni sur le site, ni sur le téléphone (R1). Sago n’a pas été relu sur le téléphone, repris par le porteur.

### Lot V6 : l'épuration, faite le 24/12/2026

Accord du porteur : « Oui, toute la liste ». Les 37 points de `docs/epuration-v6-liste.md` sont codés.

- **R1** : la FOSA et l'Agent lisent la liste publiée de leur projet (site et téléphone). Jamais un brouillon, jamais un autre projet. Avec deux projets, ils choisissent d'abord.
- **R2, A8, B7** : `AuditTrailService::recentFor()` donne les activités de l'accueil, sans les connexions. Le nom français part du serveur : le téléphone l'affiche tel quel. Le journal d'audit garde tout.
- **R3, C7** : migration `2026_12_24_130000` : seulement des noms affichés. Les codes et les droits ne changent pas.
- **A7** : la colonne « Validation » part aussi quand la validation clinique est fermée ; elle revient avec elle.
- **A17** : « Référentiel global » disparaît ; ce que la Coordination ajoute porte « Ajouté par vous », sinon on ne saurait plus les distinguer.

**Vraie base** : sauvegarde `/data/avant-noms-20261224-210929.sqlite` (80 tables, saine, identique). Seuls changements : `roles` et `permissions` (des noms), `migrations` (+1).

**Essais** : 546 serveur et 322 téléphone, aucun échec. Site (copie) : toutes les pages des cinq comptes relues (89 pages) ; vrais enregistrements d'un bailleur, de son association, d'un mouvement de stock ; filtre des comptes ; pages retouchées à 390 px.

**Essais sur le vrai téléphone** (copie d'essai, version finale installée)
- FOSA : accueil, liste standard (aussi sans serveur), stocks, entrées, dispensation avec ses états, profil. Agent : accueil et liste standard.
- Projet : accueil, FOSA, comptes, liste, profil. Coordination : accueil, Ma Coordination, liste, profil.
- Sago : accueil, organisations, configuration, standards, assistance, historique, journal d'audit, profil.
- Vrai enregistrement : une FOSA modifiée par le Projet, retrouvée dans la base d'essai.

**Défaut trouvé et corrigé** : dans Projet > FOSA, un grand bloc gris cachait « Modifier » et « Archiver ». Il venait de ma retouche des compteurs (un `Expanded` dans un `Wrap`), et aucun essai automatique ne le voyait. Les compteurs sont devenus `FacilityCounts`, avec un essai. Les pastilles d'état ne sont plus lues deux fois par un lecteur d'écran. Téléphone : 324 essais, aucun échec.

**Erreur de ma part** : le volet des notifications s'est ouvert pendant une lecture, et l'outil a lu des notifications personnelles. Le relevé est effacé, rien n'est recopié ici. L'outil efface et s'arrête maintenant dès qu'un écran ne vient pas de PharmaCare.

**Non essayé sur le téléphone** : le détail d'une réception, une remise partielle réelle (les états ont été posés dans la base d'essai), le mode sombre et l'anglais de ces retouches.

## 24/12/2026 : contrôle général avant Git

Le porteur a dit « Je valide V6 ». Contrôle refait sur la copie d'essai. Aucun code changé.

- **Tests automatiques** : site 546, téléphone 324, aucun échec. Analyse Flutter : aucun problème.
- **Pages du site** : 89 pages, cinq comptes, relues en grand, puis à 390 px en mode sombre. Rien ne déborde, aucun texte trop pâle.
- **Vrais enregistrements par les boutons**
  - FOSA : mouvement et annulation, quarantaine et sortie, lot, réception et validation, patient, ordonnance, dispensation avec photo, retour, inventaire (créer, démarrer, compter, soumettre), profil.
  - Agent : ordonnance, dispensation avec photo, profil.
  - Projet : FOSA, compte Agent, modification d'un compte, refus d'inventaire avec motif, profil.
  - Coordination : bailleur, programme, pathologie, produit, projet et son Admin ; suspendre et réactiver un compte et une FOSA ; valider une FOSA ; profil.
  - Sago : organisation et son compte Coordination, profil.
- **Refus vérifiés** : dispensation sans photo, écart de réception sans motif, projet actif sans délais, connexion d'un compte suspendu.
- **Rapports** : les 7 rapports, au mois et au jour, pour FOSA, Agent, Projet et Coordination.
- **Avant Git** : aucun secret, aucune adresse personnelle, aucune base, aucun gros fichier dans ce qui partirait.

**À décider** : le site accepte 6 connexions par minute pour une même adresse Internet, même réussies. Dans une FOSA qui partage une connexion, la 7e personne attend une minute.

**Non refait** : le téléphone à la main (le porteur s'en servait). Son code n'a pas changé depuis la version installée et essayée le même soir. Non essayés ici : archiver et restaurer, l'import Excel, « Détruire », les kits, le code par e-mail et la double sécurité.

## 24/12/2026 : lot C1, la base du téléphone est chiffrée

**Validation** : « Je valide C1 ». Méthode décidée le 02/10/2026 : SQLite3 Multiple Ciphers, format SQLCipher 4.

**Ce qui change**
- `pubspec.yaml` : `sqlite3_flutter_libs` (abandonné par ses auteurs) enlevé ; `sqlite3` demandé avec `source: sqlite3mc`. Trois fichiers pris sur le dépôt officiel, avec l'accord du porteur ; leur empreinte est vérifiée par l'outil.
- `local_database_key.dart` : clé de 256 bits au hasard, dans un coffre à part. Raison : le coffre ordinaire s'efface tout seul à la moindre erreur (`resetOnError`), et la clé serait partie avec.
- `database_vault.dart` : prépare la base. Une ancienne base est copiée, la copie est chiffrée, chaque ligne est comparée, puis la copie prend la place de l'ancienne d'un seul coup. L'ancienne n'est jamais touchée avant.
- `local_database_status.dart` et `local_database_gate.dart` : clé absente ou mauvaise, l'application montre un message et attend « Réessayer ». Rien n'est effacé.
- Un moteur sans chiffrement est refusé : il écrirait en clair sans le dire.

**Choix à connaître** : si la conversion échoue (téléphone plein), l'application continue avec l'ancienne base en clair, pour ne perdre aucun travail, et recommence au démarrage suivant.

**Pas dans ce lot** : les photos d'ordonnances (lot C2). Un rapport téléchargé reste un fichier ordinaire.

**Essais** : téléphone 334 (dont 10 nouveaux dans `database_vault_test.dart`), aucun échec, analyse sans problème. Ils vérifient : fichier illisible, mauvaise clé refusée, conversion sans perte, coupure à chacune des 5 étapes, téléphone plein, coffre en panne, clé perdue puis retrouvée. Le site n'a pas changé : ses essais n'ont pas été relancés.

**Taille** : 33,0 Mo (32,7 avant).

**Vitesse sur l'ordinateur** (20 000 fiches, 16 Mo) : conversion 2,1 s, une seule fois ; tout lire 120 ms au lieu de 45 ; 300 écritures 52 ms au lieu de 37. L'étude demandait moins de 15 % d'écart sur les listes : à mesurer sur le vrai téléphone.

**Essais sur le vrai téléphone (Galaxy A15, 25/12/2026, copie d'essai)**
- Ancienne version, sans Internet : perte de 3 enregistrée, en attente. Version chiffrée posée par-dessus : base de 18 Mo convertie en 4 secondes environ, ancien fichier disparu, aucun des mots cherchés n'est lisible.
- Synchronisé deux fois : un seul mouvement sur le serveur, stock de 57 455 à 57 452.
- Cinq comptes avec la version normale. FOSA : lecture. Agent : lecture hors ligne et thème envoyé. Projet : FOSA créée. Coordination : FOSA validée. Sago : organisation créée. Ces trois derniers travaux ont été faits sans Internet, application fermée puis rouverte, puis envoyés une seule fois.
- Vitesse (6 000 fiches, 24 Mo, valeur du milieu de 41 essais) : ouvrir 0,6 ms au lieu de 0,4 ; liste de 250 lignes à la première ouverture 12,7 ms au lieu de 7,0 ; la même liste ensuite 5,8 au lieu de 5,7 ; écrire 6,4 au lieu de 6,1.

**À savoir** : la première lecture dépasse les 15 % d'écart de l'étude (+81 %, soit 6 millièmes de seconde). Le reste, sauf l'ouverture, est sous 15 %. Au porteur de dire s'il l'accepte.

**Pas essayé** : la dispensation de l'Agent (photo obligatoire, l'appareil photo du porteur n'est pas ouvert) ; le message « clé introuvable » sur le téléphone (essayé sur l'ordinateur seulement) ; l'iPhone.

**Défaut vu, pas corrigé, hors du lot** : une FOSA créée sans Internet affiche « null » à la place de sa catégorie.

**Validation du porteur (25/12/2026)** : « Je valide la C1 ». L'écart de vitesse à la première lecture est accepté.

## 25/12/2026 : lot R1, retour en ligne automatique

**Demande du porteur** : sans le câble, l'application reste « Hors connexion » alors que le téléphone a Internet. « Je valide R1 », avec trois états et l'accès par le Wi-Fi.

**Deux causes** : le serveur est sur l'ordinateur et n'était joignable que par le câble ; le badge ne se recalculait qu'au chargement de l'accueil.

**Ce qui change**
- `server_status.dart` : un seul gardien demande au serveur s'il est là, au changement de réseau, à la réouverture, toutes les 15 s sans réponse et toutes les minutes sinon. Rien quand l'application est cachée.
- Trois états : « En ligne », « Serveur injoignable » (Internet sans serveur), « Hors connexion ». Dire « En ligne » sans serveur ferait croire que le travail est envoyé.
- Au retour du serveur, le travail en attente part tout de suite et les écrans se rechargent.
- **Défaut corrigé** : avec Internet mais sans serveur, dix essais ratés mettaient le travail dans « À corriger ». Un serveur introuvable ne compte plus.
- `local_server_finder.dart` : version d'essai seulement, retrouve l'ordinateur sur le Wi-Fi (son adresse change). Jamais sur le réseau 4G, éteint en production.
- `docker/nginx/pharmacare.conf` et `compose.yaml` : porte 8091 réservée à l'application (`/api/v1/` seulement, le site n'y est pas), fermée au Wi-Fi tant que `PHARMACARE_WIFI=0.0.0.0` n'est pas dans `.env`.

**Essais** : 340 tests du téléphone, aucun échec. Galaxy A15, copie d'essai, par le câble : perte du serveur vue en 7 à 20 s, retour en 4 à 16 s pour les cinq comptes, sans toucher l'écran. Une perte de 2 faite serveur coupé est partie seule en 4 s, une seule fois.

**Suite, essai par le Wi-Fi** : le porteur a accepté la règle du pare-feu « PharmaCare essais Wi-Fi (8091) » (réseau privé, appareils du même réseau). `.env` à la racine (jamais envoyé sur Git) ouvre la porte.
- Trouvé : hors du Wi-Fi, un formulaire mettait 14 s à s'ouvrir. Corrigé dans `api_client.dart` : serveur connu comme absent, une lecture prend tout de suite les données du téléphone. Résultat : 3 s.
- Aucun lien par le câble, copie d'essai : l'application retrouve seule l'ordinateur en 4 s. Une perte de 4 faite serveur coupé est partie seule en 16 s, une seule fois. Les cinq comptes perdent et retrouvent le serveur seuls (retour en 3 à 7 s ; sur un écran immobile, la coupure se voit en 57 s).
- 341 tests du téléphone, aucun échec. Vrai site : l'application le joint par le Wi-Fi ; pages du site « 404 » par cette porte, 8090 toujours fermé au réseau.

**Attention** : Docker a déjà une règle Windows pour les réseaux publics. Sur un Wi-Fi public, la porte 8091 pourrait donc être visible : la fermer avant. Échanges non chiffrés, fausses données seulement.

**Pas essayé** : le câble débranché pour de vrai (il sert à piloter le téléphone pendant l'essai), le mode avion, l'iPhone.

**Validation du porteur (25/12/2026)** : « Je valide R1 ».

## 25/12/2026 : lot C2, photos d'ordonnances

**Validation du porteur** : « Je valide C2 ».

**Ce qui change**
- `photo_vault.dart` (nouveau) : la photo est rangée dans la base chiffrée (tiroir « private_attachments », base version 2), relue pour vérification, puis les copies en clair sont effacées.
- `offline_request_data.dart` : au moment de l'envoi, la photo sort de la base en mémoire seulement. Le logo d'une organisation garde son ancien chemin.
- `app_database.dart` et `offline_operation_service.dart` : la photo quitte le téléphone seulement quand le serveur dit oui. Panne ou refus : elle reste. Travail abandonné : elle part avec lui.
- `clinical_supply_page.dart` : 1 600 points, qualité 70 % ; bouton « Galerie » retiré, reste « Prendre la photo ».
- Au démarrage, même sans personne connectée : une ancienne photo en attente passe dans la base, une photo déjà envoyée est effacée.
- `facilities_page.dart` : une FOSA sans type connu montre seulement son code, plus « null ».

**Essais sur l'ordinateur** : 348 tests du téléphone, aucun échec ; analyse du code sans défaut.

**Essais sur le vrai téléphone (Galaxy A15, copie d'essai)**
- Anciennes photos : 5 fichiers en clair dans le dossier des ordonnances, 0 après le premier lancement. Le contrôle a montré que 3 photos (2 du 22/12, 1 datée du 12/10) n'ont jamais été reçues par le serveur : copies gardées dans `app_flutter/essai_garde`, en clair, le temps que le porteur décide.
- Oubli trouvé et corrigé : l'ancienne « Galerie » laissait une copie en clair dans un sous-dossier du dossier temporaire.
- Première photo abandonnée (elle montrait un fichier de réglages avec des mots de passe) : jamais envoyée. La deuxième photo n'a pas fait grossir la base : la place de la première a été réutilisée.
- Deuxième photo (le clavier de l'ordinateur) : aucune copie en clair. Remise de 2 validée serveur coupé, application fermée puis rouverte, partie seule en 15 s, une seule fois (seconde synchronisation sans doublon). Photo reçue : 1 600 × 1 200, 69 Ko, petites lettres lisibles.
- FOSA créée sans serveur : « C2-FOSA », sans « null » ; après l'envoi « C2-FOSA • Centre de santé ».
- FOSA et Agent : écran photo sans « Galerie ». Projet, Coordination, Sago : écrans d'accueil lus, sans erreur.

**Pas essayé** : une ordonnance écrite à la main (lisibilité), une ancienne photo encore en attente et le logo d'une organisation sur le téléphone (essayés sur l'ordinateur seulement), Android qui ferme l'application pendant la photo, l'iPhone.

**Défaut vu, pas corrigé, hors du lot** : quand le serveur refuse une remise, il garde quand même la photo (`DispensationController::storeDispensation` range le fichier avant les contrôles de stock). Deux fichiers inutiles depuis le 25/12 à 2 h 33.

**Validation du porteur (25/12/2026)** : « Je valide C2 ». Les 3 photos jamais envoyées sont effacées de son téléphone, à sa demande (« Oui, efface-les ») : plus aucune image en clair dans l'espace de PharmaCare.

## 25/12/2026 : petit lot « photo refusée »

**Validation du porteur** : « Je valide ce lot ».

**Défaut** : le serveur rangeait la photo d'ordonnance avant de vérifier le stock. Une remise refusée laissait donc sa photo sur le serveur.

**Correction** : `DispensationController::saveWithPhoto` enregistre tout, ou rien. Refus ou panne : la photo est effacée aussi. Même règle pour une remise et pour une ordonnance créée à part. Le site et l'application passent par le même endroit.

**Essais** : 2 tests ajoutés dans `DispensationManagementTest.php`. Copie d'essai, par l'application (demandes envoyées comme elle) et par le site : quantité trop grande, refus « Stock insuffisant », aucune photo gardée ; bonne quantité, remise faite, une seule photo.

**Lot pas encore validé** : « Pas encore ». Les 18 fichiers sans remise ni ordonnance (3 vraies photos, 15 petits fichiers de moins de 1 Ko) sont effacés à la demande du porteur ; la photo de la remise du 23/12 est gardée.

## 25/12/2026 : check-up de la version 1

Demande du porteur. Contrôle seulement, aucun code modifié. Résultat : la version 1 n'est pas terminée. Détail dans `check-up-v1-2026-12-25.md`.

## 25/12/2026 : analyses, proposition

Le porteur choisit de commencer par les analyses. Proposition écrite dans `analyses-v1-proposition.md` : formules déjà validées le 01/10, sept précisions à décider, lots A1 à A6. Aucun code ; attente de sa réponse.

## 25/12/2026 : lot A1, page « Analyses » du site

Le porteur valide les sept conseils et le lancement de A1 (« Oui, lance A1 »).

- `backend/app/Services/StockAnalysisService.php` (nouveau) : le seul endroit du calcul. Moyenne des remises aux patients et aux services sur les 3 derniers mois finis, retours enlevés, stock ni périmé ni bloqué, mois de stock, jours de rupture.
- `backend/app/Http/Controllers/Web/StockAnalysisController.php` et `resources/views/analyses/index.blade.php` (nouveaux) : la page, avec filtres FOSA, état et produit.
- Menu et accès : FOSA, Agent, Projet, Coordination. Refusé à l'Admin Sago. Même droit que les rapports (`reports.view`), donc pas de changement dans la base. Le téléphone ne reçoit pas cette ligne avant le lot A5.
- Rapport « Péremptions et ruptures » et carte « Ruptures » de l'accueil FOSA : même règle que la page. Les produits vides sans consommation moyenne ont leur propre tableau dans le rapport.
- Le mois du premier mouvement d'une FOSA n'est compté que s'il commence le 1er : sinon la moyenne serait trop basse.
- Une remise compte à sa vraie date. Une entrée écrite en retard ne crée pas une fausse rupture.
- Le calcul se fait FOSA par FOSA, pour ne pas remplir la mémoire du serveur.

**À savoir** : un produit vide depuis plus de 3 mois n'a plus de consommation moyenne. Avec la règle du 01/10, il passe de « Rupture » à « Stock vide ». La question est posée au porteur.

**Tests** : `StockAnalysisTest` (11 tests, résultats calculés à la main) ; suite du serveur : 559 tests réussis, aucun échec. Copie d'essai : 9 comptes, clair, sombre, français, anglais, petit écran ; vrai enregistrement (stock vidé puis rempli), la rupture apparaît puis disparaît sur la page, le rapport et l'accueil.

**Lot validé par le porteur le 25/12/2026** (« Je valide A1 »). Rien n'est envoyé sur Git. Décision du porteur : un produit remis avant d'être vide reste en « Rupture » même après 3 mois (à faire en A2). Autre décision du porteur : on ne saute jamais une commande, elle reste attendue jusqu'à son arrivée, même en retard. Réglages de commande et alerte pendant un retard : conseils écrits dans `docs/analyses-v1-proposition.md`, chapitre 6, pas encore validés.

## 25/12/2026 : lot A2, manques, surplus et livraisons sur la page « Analyses »

Demande : « Oui, lance A2, et je valide ton conseil » (alerte et petite quantité de secours pendant un retard).

**Fait (site seulement)**

- `SupplyScheduleService` : dit quand arrive la prochaine livraison d'une FOSA. On ne saute jamais une commande. En route, en retard, arrivée, prévue ou date à renseigner.
- `StockAnalysisService` : états « Pré-rupture », « Surstock », « Dormant » ; commande exceptionnelle ; un produit qui servait encore quand il s'est vidé reste en « Rupture ».
- Page « Analyses » : tableau « Prochaines livraisons », cases à renseigner, lien vers les FOSA pour ceux qui ont le droit, part des dormants. L'état est placé juste après le produit.
- Le rapport « Péremptions et ruptures » et l'accueil FOSA suivent la même règle de rupture.
- Un produit remis ces 3 derniers mois mais sans moyenne n'est plus marqué « Aucune remise ».

**Limite** : un produit en rupture depuis plus de 3 mois n'a plus de moyenne, donc pas de quantité proposée (« — »).

**Tests** : `StockAnalysisTest`, 20 tests dont 9 nouveaux, résultats calculés à la main. Copie d'essai : 9 comptes, clair, sombre, français, anglais, petit écran. Vrai enregistrement par le Projet dans la fiche de la FOSA : 13 jours de retard, puis commande arrivée. 60 000 mouvements : 1 seconde.

**Lot validé par le porteur le 25/12/2026** (« Je valide A2 »). Rien n'est envoyé sur Git.

## 25/12/2026 : lot A3, onglet « Péremptions » des analyses

Demande : « Oui, lance A3 » (avec 90 jours pour « bientôt périmé »).

**Fait (site seulement)**

- `StockAnalysisService::expiringLots()` : lots bientôt périmés et quantité à risque par lot. Le lot qui périme en premier est utilisé en premier.
- Page « Analyses » en deux onglets : « Stock et livraisons » et « Péremptions » (`/analyses/peremptions`), avec filtres FOSA, lots à montrer et recherche par produit, code ou lot.
- Le délai de 90 jours est écrit à un seul endroit ; l'accueil et le rapport le lisent.
- Défaut corrigé dans le rapport « Péremptions et ruptures » : un lot qui périmait juste le dernier jour du délai était oublié.

**Tests** : suite du serveur 573 tests réussis, aucun échec ; 5 nouveaux, calculés à la main. Copie d'essai : 9 comptes, clair, sombre, français, anglais, petit écran, filtres. Vrai enregistrement (perte de 12 000 unités) : le risque passe de 12 252 à 252. 60 000 mouvements : 0,9 seconde.

**Lot validé par le porteur le 25/12/2026** (« Je valide A3 »). Rien n'est envoyé sur Git.

## 25/12/2026 : lot A4, vrais chiffres sur les accueils Projet et Coordination

Demande : « Oui, lance A4 » (90 jours partout, période de 1, 3, 6 ou 12 mois).

**Fait (site seulement)**

- Accueil Coordination : les « 0 » deviennent de vrais chiffres, au total et par projet.
- Accueil Projet : les mêmes chiffres au total, et un tableau « Stock par FOSA ».
- Un clic sur un chiffre ouvre la liste qui correspond.
- Page « Analyses », deux onglets : filtres « Projet » (si la personne en a plusieurs) et « Période de la moyenne ».
- `StockAnalysisService::summary()` donne les chiffres des accueils avec le même calcul que la page.
- Une moyenne ou une date de livraison qui manque est écrite à côté du chiffre.

**Tests** : suite du serveur 578 tests réussis, aucun échec ; 5 nouveaux. Copie d'essai : 9 comptes ; chaque chiffre des accueils comparé à la liste derrière son lien, aucun écart. Vrai enregistrement (perte de 1 200 unités) : ruptures de 1 à 2, pré-ruptures de 2 à 1. Clair, sombre, français, anglais, petit écran. 60 000 mouvements : 1,3 seconde.

**Pas fait** : le téléphone garde ses anciens chiffres jusqu'au lot A5. En anglais, quelques anciens textes des accueils restent en français (« FOSA validées », « À traiter »).

**Lot validé par le porteur le 25/12/2026** (« Je valide A4 »). Rien n'est envoyé sur Git.

## 25/12/2026 : lot A5, les analyses sur le téléphone

Demande : « Oui, lance A5 ».

**Fait**

- Serveur : nouvelle adresse `GET /api/v1/stock-analysis?months=N`, protégée par le droit « voir les rapports », refusée à Sago. Même calcul que le site.
- Téléphone : page « Analyses » dans le menu, avec les deux onglets, les mêmes filtres et la date du calcul.
- Accueils Coordination et Projet : vrais chiffres à la place de « Disponible avec les analyses de base », puis « Stock par projet » ou « Stock par FOSA ». Un toucher ouvre la bonne liste.
- Copie gardée : les quatre périodes sont préparées après chaque synchronisation (3 mois tous les quarts d'heure, les autres toutes les 3 heures).
- Les listes longues à choisir ont maintenant la même écriture que les listes courtes, dans toute l'application.

**Défauts de la nouvelle page, trouvés sur le téléphone et corrigés**

- Descendre puis remonter dans la page montrait un grand carré gris. Un test le vérifie maintenant.
- Téléphone couché : le bord droit passait sous les boutons d'Android. Un test le vérifie aussi.
- Les chiffres d'une même ligne n'étaient pas à la même hauteur.

**Tests** : serveur 579 réussis, téléphone 363 réussis, aucun échec. Vrai téléphone, copie d'essai : comptes projet, coord, fosa, agent et sago. Perte de 1 200 unités saisie sans Internet : chiffres inchangés, puis ruptures de 1 à 2 et pré-ruptures de 2 à 1, tout seul, quelques secondes après le retour en ligne. Clair, sombre, français, anglais.

**Pas essayé sur le vrai téléphone** : une livraison en retard (seulement par test automatique) et l'écran couché après correction (test automatique).

**À savoir** : en anglais, quelques anciens textes des accueils restent en français.

**Lot validé par le porteur le 25/12/2026** (« Je valide A5 »). Rien n'est envoyé sur Git.

## 25/12/2026 : lot A6, liste des origines inconnues

Demande : « Oui, lance A6 ». Comme décidé le 01/10 (C-11), la liste est donnée avant toute modification.

**CONSTAT** : trois lots sur trois ont un bailleur impossible à trouver, car le projet P-CM n'en a pas. Liste et quatre points À VALIDER : `docs/analyses-v1-proposition.md`, chapitre 10. Aucun code et aucune donnée modifiés.

**VALIDÉ le 25/12/2026** : le bailleur de P-CM est NGOSSO (« NGOSSO »). Pas encore écrit dans la base. Les trois règles sont acceptées (« D'accord pour les trois »).

## 25/12/2026 : lot A6, origine ONG/Bailleur sur le site et le téléphone

**Fait**

- Base : table `stock_origins` (ONG, bailleur) et `batches.origin_id`. Le numéro d'un lot est unique par produit **et par origine**.
- `StockOriginService` : une seule règle pour tous. ONG = organisation de mise en œuvre du projet, sinon nom de l'organisation. Programme national = « Ministère de la Santé ». Sans bailleur, l'entrée est refusée.
- Case « Origine (ONG/Bailleur) » obligatoire dans la réception, l'entrée d'un nouveau lot et la fiche d'un nouveau lot ; déjà mise s'il n'y a qu'un choix. Site et téléphone, aussi sans Internet.
- L'origine est écrite à côté du numéro du lot : stock, réceptions, lots, inventaires, dispensations, péremptions, rapports.
- Filtre « ONG/Bailleur » dans les deux onglets des analyses, site et téléphone.
- L'ancienne case « Fournisseur / origine » d'une réception s'appelle « Fournisseur ».

**Défauts corrigés en passant**

- Site : le message d'une réception refusée restait caché derrière la fenêtre.
- Téléphone : la liste des réceptions restait « En attente » après le retour d'Internet.

**Vraie base** : sauvegarde `/data/avant-origines-20261225-154705.sqlite` (80 tables, saine, identique). Seuls changements : `stock_origins` (+1), `batches` (3 lots complétés : « ONG Essai Santé / NGOSSO »), `project_donors` (+1, NGOSSO pour P-CM), `audit_logs` (+1), `migrations` (+1).

**Tests** : serveur 593 réussis, téléphone 371 réussis, aucun échec. Copie d'essai, 9 comptes sur le site et sur le vrai téléphone. Vrais enregistrements : réception et lot créés sans Internet puis envoyés, réception validée sans Internet, nouveau mouvement, même numéro de lot pour deux bailleurs. Clair, sombre, français, anglais.

**À savoir** : les projets sans bailleur ne peuvent plus recevoir de stock. Avec le filtre, un produit peut être en rupture pour un bailleur et disponible avec un autre. Le reste de la page des réceptions du site n'est pas traduit en anglais (ancien).

**Lot validé par le porteur le 25/12/2026** (« Je valide A6 »). Rien n'est envoyé sur Git.

## 25/12/2026 : lot S1, sauvegardes automatiques (règles proposées)

Demande : « Oui, lance-le ». Constat et règles À VALIDER : `docs/sauvegardes-proposition.md`. Aucun code, aucune donnée modifiée.

**Fin du contrôle de A6** : écrans regardés sur la copie d'essai, sans défaut : origine dans les inventaires, les dispensations et les rapports du site ; modification de l'origine d'un lot sur le vrai téléphone.

## 25/12/2026 : demande en quatre parties, reformulée (rien codé)

Demande : listes déroulantes et défilement dans le formulaire projet ; traduction FR/EN partout, surtout à la Coordination ; erreur 423 ; déroulé des rôles ; commentaires détaillés dans chaque API et code plus facile à lire, sans toucher à la sécurité.

**CONSTAT**
- 423 : l'inventaire `INV-1798036914792`, envoyé le 23/12, n'est ni validé ni refusé. Il bloque le stock. Le site montre la page technique au lieu du message.
- Traduction : environ 1 150 textes du site et 600 du téléphone n'ont pas d'anglais (comptage automatique, à préciser).
- 216 adresses d'API, 211 méthodes : toutes ont une phrase, aucune ne dit quel écran l'appelle. 60 fichiers sur 221 ont des lignes de plus de 200 caractères.
- « Organisation de mise en œuvre » sert aussi de nom d'ONG dans l'origine des boîtes (A6) : contenu de la liste À VALIDER.

**Fait** : `docs/presentation-parcours-complet.md`. **À VALIDER** : lots E1 (423), E2 (formulaire projet), E3 (traduction), E4 (commentaires et lisibilité). Le lot S1 (sauvegardes) attend aussi.

## 25/12/2026 : lot E1, « Stock bloqué » au lieu de l'erreur 423

Lancé par le porteur (« Oui, lance E1 »). **VALIDÉ le 25/12/2026.**

**DÉCISIONS**
- Le blocage du stock pendant un inventaire ne change pas. La phrase dit quel inventaire bloque et qui peut débloquer.
- Site : une seule règle dans `bootstrap/app.php` ramène au formulaire, saisie gardée (la photo est à remettre). Téléphone : même phrase, code 423.
- Réceptions : un refus de « Valider » s'affiche sur la page ; la fenêtre « Nouvelle réception » ne s'ouvre plus par erreur.

**ESSAYÉ** : 595 tests du serveur, 372 du téléphone. Sur une copie, site : réception (liste et rapport), dispensation avec photo, mouvement, quarantaine, envoi de l'inventaire, validation par l'Admin Projet, puis réception acceptée. **Pas essayé** : l'écran du téléphone (version construite, pas installée).

**CONTRADICTION À DÉCIDER** : une dispensation faite sans Internet avant le comptage, mais envoyée après la validation de l'inventaire, peut être retirée deux fois du stock (les boîtes manquaient déjà au comptage).

**DEMANDES DU PORTEUR**
- E2 : liste « mise en œuvre » = son organisation, le Ministère de la Santé et les programmes. Accepté.
- Dépôt GitHub en privé : demandé, à faire (connexion GitHub nécessaire).
- Bouton « Refuser » pour une entrée en stock : il n'existe ni sur le site ni sur le téléphone. Règles à valider.

### E1, suite : téléphone essayé, et formulaire « Nouvelle réception pharmaceutique »

- Téléphone (A15, copie d'essai) : réception, mouvement, quarantaine, libération et compensation affichent la phrase ; après la réponse à l'inventaire, la réception passe (+5 boîtes). La phrase du bas reste 12 secondes au lieu de 4, avec une croix (`refusal_message.dart`). 373 tests réussis.
- **Pas essayé** : la dispensation sur le téléphone (elle demande une vraie photo).
- Incident : un remplacement automatique avait effacé une partie de `receipts_page.dart`. Rétabli à l'identique, comparé ligne par ligne.
- Demande du porteur : boutons mal alignés dans « Nouvelle réception pharmaceutique ». Cause : la fenêtre était hors du bloc `receipts-page`, donc sans ses styles (seule page concernée). Essayé sur la copie avec son accord (grand et petit écran, ligne ajoutée et retirée, erreur affichée avec la saisie gardée, brouillon enregistré), puis **mis sur le vrai site**. « Retirer » est devenu un bouton discret.

### Créer un Admin Projet pour un projet qui existe déjà (demande du porteur, VALIDÉ le 25/12/2026)

- La création existait, mais cachée dans « Ma Coordination », onglet des comptes. Le porteur ne la trouvait pas.
- Site, page des projets : bouton en haut, bouton sur la ligne d'un projet « Non affecté », et ligne dans le menu à trois points. Une seule fenêtre, le projet est déjà choisi. Elle passe par la même création sécurisée que les autres comptes (`users.store`) ; le mot de passe y est obligatoire.
- Téléphone, liste des projets : le nom de l'Admin Projet, le bouton s'il n'y en a pas, et la ligne dans le menu. Sans internet, le mot de passe est montré une seule fois (règle H-2).
- Droits inchangés : pas de bouton en lecture seule, ni si « Gérer les comptes » est coupé ; projet d'une autre coordination refusé.
- Essayé sur la copie du site avec l'accord du porteur : les trois boutons, erreur d'e-mail déjà pris, création, connexion du nouveau compte (mot de passe à changer, il ne voit que son projet), Coordination en lecture seule sans bouton.
- Corrigé pendant l'essai : la fenêtre demandait « Abandonner les modifications ? » sans saisie ; l'erreur était cachée derrière la fenêtre (aussi pour « Créer un projet » et « Modifier le projet ») ; bouton de la ligne rendu discret.
- 599 tests du serveur réussis. **En service sur le site.**
- Téléphone (A15, copie d'essai) : essayé avec le serveur (e-mail déjà pris refusé, puis création) et sans serveur (compte en attente, mot de passe montré une fois, parti seul en 15 à 18 s). Connexion d'un nouvel Admin Projet et changement de mot de passe, lecture seule sans bouton, menu à trois points, « Ma Coordination ». 376 tests réussis. **Version installée.**
- Corrigé pendant l'essai :
  - avec internet, le téléphone créait le compte avec un mot de passe que personne ne voyait (aussi depuis « Ma Coordination ») : on le demande maintenant, comme sur le site ;
  - un compte en attente s'affichait « Non attribué » : on voit maintenant le nom et « En attente de synchronisation », et la liste se recharge après l'envoi.
- **Pas essayé** : téléphone vraiment sans réseau (mode avion) ; seul le serveur a été coupé.

## 25/12/2026 : lot E2, les listes du formulaire projet

Lancé par le porteur (« Je valide E1, lance E2 »). **VALIDÉ le 25/12/2026, en service.**

**FAIT** (site et téléphone)
- « Code bailleur » et « Code programme du Ministère de la Santé » : listes des codes enregistrés de l'organisation, liées aux cases dans les deux sens (`funding-link.blade.php` sur le site, `project_funding.dart` sur le téléphone, mêmes règles). Plusieurs programmes : un seul code, le premier choisi reste.
- « Organisation / programme de mise en œuvre » : organisation, Ministère de la Santé, programmes.
- Cases du bailleur et des programmes dans une zone qui défile.
- Une valeur ancienne reste proposée avec « (ancienne valeur) ». Un bailleur en pause déjà choisi reste affiché : avant, le site le perdait en enregistrant.
- Téléphone : « Modifier le projet » montre enfin les bailleurs et les programmes.
- Le serveur accepte toujours un code hors liste : sinon les anciennes valeurs et les envois en attente seraient refusés.

**Tests** : 602 du serveur, 380 du téléphone. **Essais à l'écran** (accord du porteur, copie du site, compte Coordination) : création avec erreur puis enregistrement, lien dans les deux sens, ancienne valeur et bailleur en pause gardés, petit écran ; sur le téléphone : création et modification avec le serveur, puis sans (2 changements partis seuls en 9 s). **Pas essayé** : mode avion, anglais à l'écran.

**À SIGNALER** : deux anciens formulaires de modification (`missions/show`, `projects/index`) n'envoient pas les bailleurs ; le serveur les retire alors du projet. Rien changé.

## 25/12/2026 : lot E3, le français et l'anglais partout

Lancé par le porteur (« Oui, lance E3 »), avec la correction des deux anciennes pages projet. **Site : en service. Téléphone : installé et essayé. Validé par le porteur le 25/12/2026. Pas encore sur Git.**

**FAIT**
- Règle commune au site et au téléphone : on écrit le texte en français, il s'affiche dans la langue choisie. Ordre : le texte exact, puis les phrases à trous (« Page {} sur {} »), puis les textes en morceaux (« Comptes · Création », « Décembre 2026 »). Les noms saisis ne sont pas traduits.
- Site : dictionnaire dans `lang/en/pages.php`, `countries.php`, `ui.php` et `validation.php`. Il est envoyé par `/langue/en`, seulement aux personnes qui ont choisi l'anglais. Il ne contient aucune donnée privée.
- Téléphone : `core/localization/material.dart` remplace trois outils d'écran (texte, onglet, case) par les nôtres, qui traduisent tout seuls. Dictionnaire dans `english_texts.dart`, avec aussi les messages du serveur, les droits et les pays. Tout marche sans internet.
- Le téléphone dit sa langue au serveur (`X-Langue`) : les erreurs de saisie reviennent dans la bonne langue.
- Message « Stock bloqué… » traduit, avec le numéro de l'inventaire et le lieu.
- Deux anciennes pages projet : elles ne retirent plus les bailleurs et les programmes quand elles ne montrent pas ces cases.
- Test des oublis, sur le site et sur le téléphone : un texte français sans anglais fait échouer les tests.

**Tests** : 608 du serveur, 389 du téléphone, analyse du code sans remarque.

**Essais à l'écran du site** (accord du porteur, sur la copie, en anglais)
- Coordination, Sago, Projet, FOSA, Agent : tour des pages de chaque compte (17 à 32 pages). Il reste les noms saisis, les noms propres et une donnée technique du journal d'audit.
- Coordination : création d'un projet avec erreurs, puis enregistrement. FOSA : quarantaine, inventaire créé puis démarré, message « Stock bloqué » entier. Mauvais mot de passe à la connexion. Retour en français.
- Sago, Projet, Agent : pages lues, sans enregistrement en anglais.
- Corrigé pendant l'essai : la page apparaissait un instant en français ; « FOSA en attente », « 3 mois », « il y a 2 heures » et les messages du brouillon restaient en français ; la page « Accès refusé » aussi. Le test des oublis ne les voyait pas : il est plus strict, sur le site et sur le téléphone, et lit aussi les scripts.
- Vrai site : 39 fichiers posés ; page de connexion, dictionnaire et erreurs de l'API vérifiés par requête, pas de tour à l'écran.

**Essais sur le téléphone** (accord du porteur, relié à la copie, en anglais)
- Avec serveur : pages du menu de la Coordination, de Sago, du Projet, de la FOSA et de l'Agent. Changement de langue dans les Paramètres, puis retour en français.
- Coordination : projet « Phone English », erreurs puis enregistrement. FOSA : réception complète en brouillon, avec les erreurs de chaque étape ; quarantaine refusée par « Stock bloqué », en anglais. Sago : erreurs du formulaire d'organisation. Projet et Agent : pages lues, sans enregistrement.
- Sans serveur : FOSA, faux patient enregistré, page Synchronisation, puis envoyé une seule fois au retour du réseau. Quelques pages de la Coordination, de l'Agent, du Projet et de Sago.
- Rappel de la règle en place, non changée : après une déconnexion volontaire, il faut Internet pour entrer à nouveau.

**Corrigé pendant ces essais**
- Erreurs sous les cases (« Champ obligatoire. », « Expliquez avec des mots… ») restées en français : les règles communes traduisent maintenant leur message.
- « Nom » d'un projet s'affichait « Last name » : c'est « Name » (site et téléphone).
- « Produit 1 : choisissez le produit. » était traduit à moitié (site et téléphone, même règle) ; « F-CM • Centre de santé », « reçu 5 · accepté 5 », « Admin Projet, P-UN » et des bulles d'aide restaient en français.
- Ce que disent les lecteurs d'écran est aussi traduit.
- La phrase « Certaines pages restent en français » des Paramètres était devenue fausse : elle parle maintenant des e-mails et des rapports.
- Le test des oublis est plus strict, et un test provoque chaque erreur de saisie en anglais.
- Les corrections communes au site sont en service. Elles sont vérifiées par les tests et par calcul, pas à l'écran.

**RESTE EN FRANÇAIS, à décider** : les e-mails et les fichiers de rapport (Excel, Word, PDF et page à imprimer).
**LIMITE** : un nom saisi identique à un mot du dictionnaire (une FOSA nommée « Pharmacie ») serait affiché en anglais. La donnée enregistrée ne change pas.

## 25/12/2026 : lot E4, les API expliquées en français simple

Lancé par le porteur (« Oui, lance E4 »). **En service sur le serveur. Validé par le porteur le 25/12/2026. Pas encore sur Git.**

**FAIT**
- Au-dessus de chaque fonction d'API (212) : adresse, qui et quel droit, bouton du téléphone, page du site, ce que ça change, ce qui protège.
- `routes/api.php` : une explication générale (les protections communes, le sens des réponses) et un titre par groupe.
- Les lignes trop longues sont coupées, les blocs serrés sont aérés, quelques étapes sont expliquées dans les fonctions les plus longues.
- Fichiers : `app/Http/Controllers/Api/V1/` (tous), `SuggestionController.php`, les règles communes de `Concerns/`, `routes/api.php`.
- Rien d'autre n'est touché : ni la sécurité, ni le chiffrement, ni le site, ni le téléphone.

**PREUVES**
- Comparaison de la structure du code avant et après (sans espaces, commentaires ni imports) : 0 différence sur 86 fichiers et sur les routes. Le comparateur détecte bien un droit changé.
- Liste des adresses identique. 608 tests du serveur passent.
- Les rôles écrits viennent d'une mesure : chaque API demandée par 6 comptes d'essai sur la copie, tout annulé après. Seuls « mot de passe oublié », « connexion » et « réinitialiser un compte » sont écrits d'après le code.
- Après la pose : connexion et API répondent. Aucun essai à l'écran, ni site ni téléphone.

**TROUVÉ, NON CORRIGÉ (à décider)**
- Un Admin Projet peut ressortir des archives une FOSA d'un autre projet de la même organisation (vérifié sur la copie pour l'API ; le code du site ne fait pas non plus ce contrôle). Il ne peut pas la voir ensuite.
- L'Admin Projet reçoit la liste des projets archivés de toute son organisation (lu dans le code, pas essayé).
- `StructureController::facilityData()` n'est appelée nulle part.
- Des API sont prêtes sans aucun rôle : transferts, accord des commandes, missions (écrire), modules, rôles sur mesure, références et fournisseurs (écrire).

## 25/12/2026 : correction, les archives d'un autre projet

Demandé par le porteur (« Oui, corrige-la »). **En service sur le serveur. Validé par le porteur le 25/12/2026. Pas encore sur Git.**

**FAIT**
- Un Admin Projet ne peut plus ressortir des archives une FOSA d'un autre projet, ni sur le site ni par l'API : la réponse est « introuvable » (404). La règle existait déjà (`HealthFacilityPolicy`), ces deux fonctions ne l'appelaient pas.
- API des projets archivés : l'Admin Projet ne reçoit plus que les siens. Avant, il recevait ceux de toute l'organisation. Sur le site, cette page lui était déjà fermée. La règle est à un seul endroit : `UserScopeService::archivedProjects()`.
- Fichiers : `UserScopeService.php`, `ProjectController.php` et `StructureController.php` (site et API), `AccessPoliciesTest.php`.

**Tests** : deux tests écrits avant la correction. Ils échouaient, ils passent. 610 tests du serveur passent. Aucun essai à l'écran, ni site ni téléphone. Le code du téléphone n'a pas changé.

## 25/12/2026 : lot E5, refuser une entrée en stock

Lancé par le porteur (« Je valide E5 »). **Essayé à l'écran et en service le 26/12/2026. Validé par le porteur le 26/12/2026. Pas encore sur Git.**

**FAIT**
- Bouton « Refuser » à côté de « Valider », seulement sur un brouillon, pour l'Admin FOSA : site (liste et rapport) et téléphone.
- Motif obligatoire (5 signes au moins, avec des mots). Le stock ne bouge pas. Permis pendant un inventaire.
- La réception reste visible, « Refusée », avec le nom, la date et le motif. La personne qui l'a saisie est prévenue. Le message ne contient pas le motif.
- Sans Internet : le refus attend dans la file du téléphone, avec son motif. Comme pour « Valider », il faut que la réception soit déjà arrivée au serveur.
- Une réception ne reçoit qu'une seule réponse, même avec deux clics au même instant (`Receipt::leaveDraft`).
- Rapports : une réception refusée compte comme tout refusé, et sa valeur est zéro.
- Site : valider une réception déjà traitée ramène à la page avec une phrase, au lieu d'une page d'erreur 422. Un ancien test a été adapté.
- Base : trois cases en plus dans `receipts` (`refused_by`, `refused_at`, `refusal_reason`). À ajouter dans la vraie base, après une sauvegarde, au moment de la mise en service.

**Tests** : 617 du serveur, 393 du téléphone, analyse du code du téléphone sans remarque.

**Essais à l'écran du site** (accord du porteur, sur la copie) : Admin FOSA, refus sans motif et avec « 12345 » (bloqués), refus depuis la liste et depuis le rapport, pendant un inventaire en cours ; cloche, liste et rapport lus. Aucun mouvement de stock créé. Agent FOSA : il lit le refus et le motif, sans bouton. Petit écran vérifié. Corrigé : le message vert collait à la feuille du rapport.

**Essais sur le téléphone** (accord du porteur, sur la copie, Admin FOSA) : refus sans motif et avec « 12345 » bloqués ; refus avec Internet ; refus sans Internet (gardé, puis envoyé une seule fois au retour du lien). Stock inchangé. Pas essayé sur le téléphone : le compte Agent.

**Mise en service le 26/12/2026** : sauvegarde `/data/avant-refus-20261225-231651.sqlite` (81 tables, saine, identique), trois cases ajoutées à `receipts`, code posé, version installée sur le téléphone du porteur. Vérifié en lecture sur la vraie base : les deux Admin FOSA ont le bouton, les Agents non. **Validé par le porteur le 26/12/2026. Pas encore sur Git.**

**LIMITE** : si on refuse à cause d'une mauvaise date de péremption, le lot garde cette date. Il faut la corriger dans « Gérer les lots » avant de ressaisir le même numéro.

## 25/12/2026 : sauvegardes, choix du porteur

« La sauvegarde se fera sur GitHub ». Contradiction signalée : la base contient des noms de patients, et le dépôt était encore public ce jour. À préciser avec le porteur : le code seulement, ou aussi la base (alors chiffrée, dans un dépôt privé séparé). Rien n'est codé ni envoyé.

## 26/12/2026 : l'anglais mélangé avec du français

Demandé par le porteur, avec une image. **En service. Validé par le porteur le 26/12/2026. Pas encore sur Git.**

**CAUSE** : le site était en anglais, et le navigateur le retraduisait en français, même le nom caché des icônes (« deployed_code » devenait un mot). Les deux traductions se battaient.

**FAIT**
- Les 18 pages complètes disent au navigateur de ne pas traduire (`components/no-browser-translation.blade.php`, et `translate="no"` sur la page).
- Oublis du lot E3 corrigés : les petits mots après un nombre (« 1 pathologie », « 2 produits », « 12 heures »…), dans `lang/en/pages.php`.
- Deux nouveaux contrôles automatiques (`BrowserTranslationTest`, `EnglishTextsTest`).

**TESTS** : 620 du serveur. Pages lues en anglais avec 6 comptes de la copie. À l'écran : Coordination, liste standard et tableau de bord, en sombre.

**PAS TESTÉ** : la traduction automatique du navigateur du porteur, absente du navigateur d'essai.

## 26/12/2026 : les kits masqués pour le moment

Demandé par le porteur (« Non masque cela pour le moment »). **En service. Pas encore vu à l'écran. Pas validé. Pas sur Git.**

**POURQUOI** : un kit est un modèle (des produits et des quantités) que ni la Liste Standard, ni les commandes, ni le stock n'utilisent.

**FAIT**
- Un interrupteur `kits` dans `config/pharmacare_v1.php`, éteint. Le mettre à `true` pour tout revoir.
- Plus de bouton « Kits », plus d'onglet, plus de ligne « Gérer les kits » sur la fiche d'un compte. Les adresses des kits sont refusées, même tapées à la main.
- Rien n'est effacé : le kit enregistré et ses 2 produits restent. Le journal des actions garde les anciennes lignes sur les kits.

**TESTS** : 622 du serveur. Pages lues avec 6 comptes de la copie : plus aucun « kit », sauf dans le journal des actions de Sago.

**GITHUB** : le porteur laisse le dépôt public pour le moment. La base ne doit donc jamais y aller.

## 26/12/2026 : envoi sur GitHub

Demandé par le porteur. Lots C1, C2, R1, A1 à A6, E1 à E5, corrections de l’anglais et kits masqués : tout est dans le même envoi (les mentions « pas encore sur Git » plus haut datent d’avant). Vérifié avant : aucun mot de passe, aucune clé, aucune base, aucun vrai patient.

## 26/12/2026 : décisions du porteur pour la V1

- Commandes et transferts entre sites : **dans la V1**.
- Retirer un article pour une seule FOSA, et accepter un article hors liste : **oui**.
- Âge et sexe du patient : **obligatoires**. Ordonnance avec une date passée : **acceptée**.
- Corriger un inventaire refusé au lieu de le refaire : **oui**. Retour de médicaments sur le téléphone : **oui**.
- E-mails et rapports : ils **restent en français**.
- Connexion : autant de personnes d'une FOSA qu'on veut en même temps. Par compte, 5 essais ; au-delà le compte est bloqué, et l'Admin Coordination le débloque dans ses Paramètres.
- Copie 2 des sauvegardes : **OneDrive**.

Chaque décision sera un lot à part, lancé par le porteur.

## 26/12/2026 : lot S1, les sauvegardes automatiques

**En service. Validé par le porteur le 26/12/2026. Pas sur Git.** Il a écrit son mot de passe ; première vraie copie le 26/12/2026 à 01:33, rouverte sans erreur (14 comptes), identique dans les deux dossiers.

**FAIT**
- Une nouvelle pièce Docker, `sauvegarde` : elle regarde toutes les 10 minutes si la dernière copie a plus de 4 heures. Sinon elle vérifie que la copie 2 est bien là.
- Dans la copie : la base, les photos d'ordonnances et les logos, dans un seul fichier chiffré. Il est rouvert et contrôlé tout de suite.
- Copie 1 : `C:\Users\ayoun\PharmaCare-Sauvegardes`. Copie 2 : `C:\Users\ayoun\OneDrive\PharmaCare-Sauvegardes`.
- Rangement : tout 2 jours, une par jour 30 jours, une par mois 12 mois. Les copies « manuelle » et « avant-restauration » restent toujours, et la toute dernière aussi.
- Sago voit les deux dates et les alertes en rouge sur son tableau de bord.
- Trois commandes, à lancer dans le dossier du projet :
  - liste : `docker compose exec sauvegarde php artisan pharmacare:restaurer`
  - copie à la main : `docker compose exec sauvegarde php artisan pharmacare:sauvegarder --manuelle`
  - remise en place : `docker compose exec sauvegarde php artisan pharmacare:restaurer NOM-DU-FICHIER` (il faut écrire RESTAURER ; `--verifier` contrôle sans rien changer).

**TESTS** : 634 du serveur, dont 12 nouveaux. Essai réel sur une base d'essai : copie, dégâts volontaires, restauration ; la base revenue a la même empreinte qu'avant.

**PAS TESTÉ** : l'arrivée du fichier sur le site OneDrive (PharmaCare voit le dossier, pas l'envoi) ; la carte de Sago à l'écran.

**À SAVOIR**
- Une restauration efface du site ce qui a été saisi après la copie. Ce qu'un téléphone avait déjà envoyé après cette copie n'est pas renvoyé tout seul.
- Le mot de passe doit aussi être gardé ailleurs que sur cet ordinateur. Sans lui, OneDrive ne sert à rien.
- Une copie faite avec un ancien mot de passe s'ouvre avec l'ancien (`--autre-mot-de-passe`).

## 26/12/2026 : nouvelle présentation des listes standard

Maquettes acceptées par le porteur (« Oui, code les deux »). **En service. Validé par le porteur le 26/12/2026. Pas essayé à l'écran par Claude. Pas sur Git.**

**FAIT**
- Page de la Coordination : quatre compteurs qui filtrent, une recherche, un état clair par projet (brouillon à valider, à mettre à jour, sans liste, à jour) et un bouton qui dit l'action. Les projets à traiter passent en premier.
- Page d'un projet : l'état et les produits en vigueur d'abord, avec recherche et filtre par niveau de soins. La préparation s'ouvre par « Préparer une version ». Un brouillon montre les produits ajoutés et retirés avant la validation. L'origine et l'historique sont repliés.
- La FOSA et l'Agent voient seulement la liste publiée. Les droits et les règles de validation n'ont pas changé.
- Corrigé au passage : enregistrer sans cocher de produit menait à une page d'erreur ; on revient maintenant sur la page avec le message.

**TESTS** : 638 du serveur, dont 4 nouveaux. Vraies pages lues sans rien modifier, avec un compte Coordination qui prépare et un qui lit.

**PAS TESTÉ** : à l'écran (clics, recherche, mode sombre, petit écran, anglais). Demander l'accord du porteur avant.

**VALIDÉ** : les formulaires du site (« Les formulaires déjà sont bon je valide »).

**TABLEAU DE BORD DE LA COORDINATION** : maquette montrée le 26/12/2026, non retenue. Le porteur garde la page actuelle ; rien n'a été codé. Il n'a pas donné son accord pour un essai des listes standard à l'écran.

## 26/12/2026 : lot connexion, le compte bloqué après 5 erreurs

Lancé par le porteur (« Oui, lance-le »). **En service sur le site, installé sur le téléphone du porteur. Essayé à l'écran. Validé par le porteur le 26/12/2026. Pas sur Git.** Remplace l'ancienne règle « bloqué 15 minutes ».

**RÈGLES**
- 5 erreurs de mot de passe ou de code, sur le site ou le téléphone, bloquent le compte. Il ne se rouvre plus tout seul. Une bonne connexion remet le compteur à zéro.
- L'Admin Coordination voit ses comptes bloqués dans ses Paramètres et les débloque en éteignant l'interrupteur, après une confirmation. La lecture seule voit la liste, sans interrupteur.
- Un compte Coordination est débloqué par Sago (journal d'audit), ou par une autre Coordination de la même mission.
- Sago bloqué : `docker compose exec application php artisan pharmacare:debloquer IDENTIFIANT`. La commande marche pour tout compte et s'écrit au journal.
- Limite par réseau : 60 essais par minute au lieu de 6, pour le mot de passe et pour le code. « Mot de passe oublié » garde 6 par minute.

**FAIT**
- Le compteur est tenu par la base : deux essais au même instant comptent pour deux.
- Le message dit quoi faire, sans dire le rôle du compte.
- Téléphone : la même carte dans les Paramètres de la Coordination. Sans Internet, le déblocage attend le réseau.

**TESTS** : 646 du serveur (8 nouveaux), 399 du téléphone (6 nouveaux). Vraie page des Paramètres lue sans rien modifier.

**ESSAIS À L'ÉCRAN** (26/12/2026, avec l'accord du porteur, sur la copie d'essai)
- Site : 5 erreurs, bon mot de passe refusé, déblocage par la Coordination puis par Sago, lecture seule, anglais, sombre, petit écran.
- Téléphone : message de blocage, « Annuler », déblocage sans Internet (parti tout seul au retour du réseau), reconnexion de l'Agent, lecture seule.
- Trois défauts trouvés et corrigés : message affiché deux fois sur la page de connexion ; date collée au nom ; carte du téléphone qui restait sur « En attente d'envoi » après l'envoi.

**PAS TESTÉ À L'ÉCRAN** : carte du téléphone en anglais et en sombre ; blocage par un mauvais code à 6 chiffres (testé automatiquement).

**À SAVOIR** : une personne déjà connectée reste connectée si son compte est bloqué. Quelqu'un peut bloquer un collègue exprès, avec 5 mauvais mots de passe ; le journal garde l'heure.

## 26/12/2026 : lot patient et ordonnance, et deux demandes courtes

Lancé par le porteur (« Oui, lance-le »). **En service sur le site, installé sur le téléphone du porteur. Essayé à l'écran. Validé par le porteur le 26/12/2026. Pas sur Git.** Sauvegarde manuelle vérifiée avant de changer la base.

**DEMANDES COURTES**
- Message du compte bloqué, choisi par le porteur : « Compte bloqué après 5 tentatives. Veuillez contacter le Responsable de la Coordination ! » (deux fautes de frappe corrigées).
- Entrée en stock validée ou refusée : tous les Agents de la FOSA qui voient les réceptions sont prévenus, pas seulement celui qui a saisi. **Cause** : le 26/12 à 13:01, l'entrée refusée avait été saisie par le Responsable lui-même, donc l'Agent ne recevait rien. Un Agent reçoit « Réception validée » à la place de « Nouveau produit disponible », pas les deux.

**RÈGLES DU PATIENT** (proposées puis acceptées)
- Sexe obligatoire : Féminin ou Masculin. « Autre » et « Non précisé » ne sont plus proposés ; une ancienne fiche garde sa valeur.
- Date de naissance, ou âge en années (0 à 120), ou en mois (0 à 59). Un âge donne une date marquée « environ » (colonne `date_of_birth_estimated`).
- Une fiche déjà en attente sur un téléphone, sans âge ni sexe, est acceptée puis marquée « À compléter ». Le bouton « Compléter » remplit seulement ce qui manque.
- Ordonnance : la date se choisit aussi sur le téléphone (avant : toujours aujourd'hui). Passée : acceptée. Plus de 3 mois : avertissement. Future : refusée.

**TESTS** : 652 du serveur (6 nouveaux), 405 du téléphone (6 nouveaux). Vraie page « Dispensation » lue sans rien modifier : aucune fiche à compléter.

**ESSAIS À L'ÉCRAN** (26/12/2026, accord du porteur, copie d'essai)
- Site : refus sans sexe ou sans âge, âge de 8 mois, ancienne fiche complétée, ordonnance passée, de plus de 3 mois et future, entrée validée et refusée avec la cloche de l'Agent, anglais, sombre, petit écran.
- Téléphone : patient créé et ancienne fiche complétée sans Internet (arrivés en 20 secondes au retour du réseau), ordonnance du 15/08 avec l'avertissement, entrée validée et refusée, cloche de l'Agent.

**PAS TESTÉ À L'ÉCRAN** : le téléphone en anglais et en sombre ; une fiche créée avec l'ancienne version (testée automatiquement).

**DEMANDE NOTÉE** : le Responsable FOSA doit pouvoir modifier ou archiver dans « Stock de médicaments ». Règles à accepter avant de coder, car le registre des mouvements est immuable (docs 02, 03, 17 et 19).

## 26/12/2026 : lot stock, modifier, corriger et archiver ligne par ligne

Demandé deux fois par le porteur (« Il faut donner la possibilité au Responsable FOSA… », puis « c'est toujours la même chose »). **En service sur le site, installé sur le téléphone du porteur. Essayé à l'écran. Validé par le porteur le 26/12/2026. Pas sur Git.**

**RÈGLES** (proposées par Claude, à juger par le porteur)
- Dans « Stock de médicaments », un menu à trois points par ligne, pour le Responsable FOSA. L'Agent ne l'a pas.
- Modifier le lot : la même fenêtre et les mêmes protections que « Gérer les lots ». Un lot partagé avec une autre FOSA est refusé.
- Corriger la quantité : la bonne quantité et un motif. Un mouvement est ajouté pour la différence ; l'ancien reste (registre immuable). Refusé si la quantité a changé entre-temps, si des boîtes sont réservées, ou pendant un inventaire.
- Archiver : seulement un lot vide ; sinon le message dit combien il reste. Le lot quitte la liste et se restaure dans « Gérer les lots ».
- Téléphone : pareil. Sans Internet, la ligne change tout de suite, marquée « En attente d'envoi ».

**CORRIGÉ AU PASSAGE**
- Les lots archivés étaient cachés au Responsable FOSA dans « Gérer les lots » : il ne pouvait pas les restaurer sur le site.
- Téléphone, page Dispensation : « action(s) en attente » ne reste plus affiché après l'envoi.

**TESTS** : 658 du serveur (6 nouveaux), 409 du téléphone (4 nouveaux). Vraie page lue sans rien modifier : 3 lignes, 3 menus pour chaque Responsable, aucun pour l'Agent.

**ESSAIS À L'ÉCRAN, SITE** (26/12/2026, accord du porteur, copie d'essai) : quantité corrigée de 12 420 à 12 400, lot renommé, lot partagé refusé, lot plein refusé à l'archivage, lot vidé puis archivé et restauré, anglais, sombre, petit écran. Tout est bon.

**ESSAIS À L'ÉCRAN, TÉLÉPHONE** : lot plein refusé ; sans Internet, quantité corrigée, lot renommé et lot vide archivé (les trois arrivés en 20 secondes au retour du réseau) ; lot restauré ; Agent sans menu ; message « action(s) en attente » qui disparaît seul. Un défaut trouvé et corrigé : le texte de chaque ligne était écrasé par le menu, il prend maintenant toute la largeur.

**PAS TESTÉ À L'ÉCRAN** : le téléphone en anglais et en sombre.

## 26/12/2026 : le logo PharmaCare en icône

Demandé par le porteur. **En service sur le site. Validé le 26/12/2026. Pas sur Git.**

- Téléphone Android : l'icône était déjà le logo, sur fond blanc (charte). Rien à changer.
- Site : `favicon.ico` était vide et les pages n'annonçaient aucune icône. Le logo est maintenant sur l'onglet des 18 pages complètes (`components/app-icon.blade.php`), et sur l'écran d'accueil si on y range le site.
- iPhone : icônes refaites depuis le logo, sans les coins un peu roses. Pas essayé : il n'y a pas d'iPhone ici.
- Un contrôle automatique vérifie que chaque nouvelle page porte l'icône.

## 26/12/2026 : deuxième envoi sur GitHub

Demandé par le porteur (« envoie »). Sauvegardes (S1), listes standard, connexion, patient et ordonnance, notification aux Agents, stock ligne par ligne et icône : tout est dans le même envoi (les mentions « Pas sur Git » de ces lots datent d’avant). Vérifié avant : aucun mot de passe, aucune clé, aucune base, aucun vrai patient. 659 tests du serveur et 409 du téléphone réussis.

## 26/12/2026 : lot inventaire refusé, corriger au lieu de recommencer

Lancé par le porteur (« Oui, lance-le »). **En service sur le site, installé sur le téléphone du porteur. Essayé à l'écran. Validé par le porteur le 28/12/2026. Pas sur Git.** Sauvegarde manuelle vérifiée avant de changer la base.

**RÈGLES**
- La FOSA voit le motif et un bouton « Corriger ». Le comptage se rouvre avec les quantités déjà écrites, et le stock est de nouveau gelé.
- Un lot dont le stock a bougé depuis le refus, ou un nouveau lot, est marqué « À recompter » et vidé : on ne peut pas renvoyer sans le recompter. Un lot vide et archivé quitte la feuille.
- Chaque comptage refusé reste lisible : date, personne, motif, quantités. L'Admin Projet et la Coordination le voient aussi.
- Refusé si un autre inventaire est ouvert. Seul le dernier inventaire d'un site se corrige.
- Sans Internet : le téléphone rouvre tout de suite. S'il a compté sur un ancien chiffre, le serveur ne garde pas ce lot : il reste à recompter.
- Le message au valideur dit « a corrigé l'inventaire ».

**AUSSI** : un nouvel inventaire ne demande plus de compter les lots vides archivés. Sur le téléphone, la page se met à jour seule après l'envoi, et le message du bas ne cache plus « Suivant ».

**TESTS** : 665 du serveur (6 nouveaux), 415 du téléphone (6 nouveaux). Vraie page lue sans rien modifier : 1 inventaire, validé, donc pas de bouton « Corriger » aujourd'hui.

**ESSAIS À L'ÉCRAN, SITE** (accord du porteur, copie d'essai) : inventaire refusé, 10 boîtes sorties, « Corriger », un seul lot à recompter, renvoi impossible sans lui, message « a corrigé l'inventaire » reçu par l'Admin Projet, validation, stock juste (16 390 et 12 380). Agent sans bouton, anglais, sombre, petit écran. Un défaut trouvé et corrigé : les vieux inventaires refusés gardaient un bouton « Corriger ».

**ESSAIS À L'ÉCRAN, TÉLÉPHONE** (28/12/2026) : un lot à recompter, renvoi impossible sans lui, inventaire renvoyé. Sans Internet, pendant que 10 boîtes sortaient sur le serveur : les bons chiffres sont gardés, celui devenu faux est refusé, seul ce lot est à recompter. Agent sans bouton.
Trois défauts trouvés et corrigés : « 16385.0000 » s'écrit maintenant « 16385 » ; les lots à recompter passent en premier ; « 1 à corriger » disparaît quand l'inventaire est renvoyé.

**PAS TESTÉ À L'ÉCRAN** : le téléphone en anglais et en sombre.

## 28/12/2026 : lot retour de médicaments

**En service sur le site, installé sur le téléphone du porteur. Essayé à l'écran. Validé par le porteur le 29/12/2026. Pas sur Git.**

**CE QUI CHANGE** : le Responsable FOSA et l'Agent peuvent reprendre des boîtes depuis le téléphone (bouton « Retour de boîtes » sur la remise). Avant, c'était possible seulement sur le site.
**ÉTAT DES BOÎTES** (téléphone et site) : bon état, elles reviennent dans le stock ; abîmées ou douteuses, elles vont en quarantaine et le Responsable est prévenu. C'est lui qui décide ensuite.
**RÈGLES** : pas plus que ce qui a été remis, motif obligatoire, refusé pendant un inventaire. La même demande reçue deux fois ne compte qu'une fois.
**SANS INTERNET** : le retour attend le réseau et la remise l'affiche tout de suite.
**ANCIENNE VERSION DU TÉLÉPHONE** : elle ne dit pas l'état, donc les boîtes reviennent dans le stock, comme avant.
**NOM DU BOUTON** : pas « Retour » tout court, car ce mot veut déjà dire « revenir en arrière » dans l'application.
**BASE** : aucun changement.

**TESTS AUTOMATIQUES** : 670 du serveur (5 nouveaux), 419 du téléphone (4 nouveaux), tous réussis.
**ESSAIS À L'ÉCRAN** (29/12/2026, copie d'essai) :
- Site : 31 boîtes sur 30 refusé, état obligatoire, 3 en bon état (stock +3), 2 abîmées (stock inchangé, quarantaine), Responsable prévenu, libération (stock +2). Anglais, sombre et petit écran.
- Téléphone, Agent : cases vides, quantité trop grande, boîtes abîmées, refus pendant un inventaire avec la saisie gardée. Sans Internet : la remise passe à « Retour partiel » puis « Retournée », et tout arrive au serveur environ 10 secondes après le retour du réseau. Responsable : message et bouton. Anglais et sombre.

**DÉFAUTS TROUVÉS ET CORRIGÉS** : le bouton « + » cachait « Retour de boîtes » ; le numéro du lot était coupé (il est maintenant en premier, avec l'origine si deux lots ont le même numéro) ; l'état choisi était coupé (le texte est plus court, et la suite s'écrit sous la case) ; « En attente » n'était pas aligné ; la phrase du site était trop compliquée.

**PAS TESTÉ À L'ÉCRAN** : libérer la quarantaine depuis le téléphone après un retour ; un retour fait sans Internet que le serveur refuse ensuite.

## 29/12/2026 : lot article retiré pour une seule FOSA

**En service sur le site. Pas encore essayé à l'écran, pas installé sur le téléphone, pas validé. Pas sur Git.**

**CE QUI CHANGE** : dans la Liste standard d'un projet, partie « Par FOSA », la Coordination décoche les articles qu'une FOSA ne doit pas utiliser. Les autres FOSA ne changent pas.
**RÈGLES** : motif obligatoire, noté au journal d'audit. La FOSA ne reçoit plus l'article (réception et entrée de stock refusées, avec la raison). S'il en reste, elle le donne jusqu'à la dernière boîte. La Coordination peut le remettre. Le choix reste quand la liste du projet est refaite.
**QUI** : la Coordination change ; l'Admin Projet et la FOSA lisent. Le Responsable FOSA et l'Admin Projet reçoivent un message.
**SANS INTERNET** : le choix fait sur le téléphone attend le réseau et s'affiche tout de suite avec « En attente ».
**BASE** : une nouvelle table, facility_product_exclusions. Sauvegarde vérifiée juste avant (pharmacare-20261229-155120-manuelle).
**TESTS AUTOMATIQUES** : 676 du serveur (6 nouveaux), suite complète du téléphone (4 nouveaux), tous réussis.
**PAS TESTÉ À L'ÉCRAN** : tout le lot, site et téléphone.

## 29/12/2026 : demande du porteur, cinq points

1. Pagination, sur le site et le téléphone. 2. Mot de passe généré tout seul à la création d'un compte, à changer à la première connexion. 3. Boutons de la recherche des analyses à aligner (Coordination). 4. Prix d'achat et de vente gardés pour chaque achat (inflation). 5. Référence du bailleur dans une liste déroulante (« Associations au projet »).

**DÉCISION** : d'abord le site, points 1, 2, 3 et 5. **Le point 4 est laissé de côté.** Le téléphone viendra après.

## 29/12/2026 : demande du porteur, points 1, 2, 3 et 5 sur le site

**En service sur le site et essayés à l'écran (copie d'essai). Validés par le porteur le 29/12/2026. Pas sur Git. Le téléphone viendra après.**

1. **PAGES** : les longues listes sont coupées par 20 (« Page 1 sur 3 »), avec les mêmes flèches partout. Patients, ordonnances, remises, inventaires, commandes et mouvements : coupés par le serveur. Les autres listes : par la page elle-même, à partir de 26 lignes. Une recherche cherche dans toute la liste. Les mouvements de stock ne s'arrêtent plus aux 50 derniers. Un rapport reste entier.
2. **MOT DE PASSE** : le serveur le fabrique (12 signes) et l'envoie par e-mail avec l'identifiant. Celui qui crée le compte ne le voit jamais. La personne doit le changer à sa première connexion. Si l'e-mail ne part pas, le compte reste créé et le site dit d'utiliser « Mot de passe oublié ». Les cases « mot de passe » ont disparu des formulaires. Le choix « invitation » de SAGO aussi.
3. **ANALYSES** : cases de même taille, sur les mêmes lignes, bouton aligné.
5. **RÉFÉRENCE DU BAILLEUR** : liste des références du bailleur choisi (son code, celles déjà utilisées), plus « Autre référence… » pour en écrire une nouvelle.

**CORRIGÉ EN PASSANT** : le bas des e-mails était en anglais ; un compte Coordination en lecture était annoncé comme « administrateur projet ».
**TESTS AUTOMATIQUES** : 683 du serveur, tous réussis (7 nouveaux).
**ESSAIS À L'ÉCRAN** : 5 comptes créés (page des projets, création d'un projet, Ma Coordination, Projet, SAGO), 1 connexion complète avec le mot de passe reçu, changement obligatoire ; référence choisie dans la liste et nouvelle référence ; pages des bailleurs, patients et mouvements ; analyses ordinateur et petit écran ; anglais et sombre.
**ARTICLE RETIRÉ POUR UNE FOSA** : essayé aussi sur le site (retirer, avis à la FOSA, plus d'entrée en stock possible, toujours donnable, remettre). Reste le téléphone.
**PAS TESTÉ À L'ÉCRAN** : un vrai e-mail envoyé par Gmail ; l'ancien assistant de configuration ; les pages des commandes et des inventaires (pas assez de lignes).
**À SAVOIR** : le lien de l'e-mail ouvre l'adresse du site. Tant que le site n'est que sur cet ordinateur, il ne s'ouvre pas ailleurs.

## 29/12/2026 : nouvelle présentation des Listes standard (Coordination)

**Maquette acceptée par le porteur, codée, en service et essayée à l'écran sur la copie d'essai. Validée par le porteur le 29/12/2026. Pas sur Git.**

**POURQUOI** : les quatre blocs de tri étaient marron, avec un texte gris illisible. Une règle générale peint en marron tout bouton sans nom reconnu.
**CE QUI CHANGE** : une phrase dit combien de projets ont une liste ; la recherche et les petits filtres sont sur la même ligne ; les projets sont rangés par état (À revoir, Sans liste, À jour) ; seule l'action urgente a un bouton marron.
**CORRIGÉ AUSSI** : les filtres par niveau de soins, dans la page d'une liste, avaient le même défaut.
**RIEN NE CHANGE** : les pages ouvertes par les boutons et les droits. La FOSA de plusieurs projets voit les mêmes cartes, sans filtres.
**TESTS AUTOMATIQUES** : 684 du serveur, dont 1 nouveau. Un ancien test avait échoué (page sans projet) : corrigé, puis relancé avec succès.

## 29/12/2026 : chercher dès la première lettre

**Demande du porteur : chaque recherche montre un résultat dès la première lettre. En service sur le site, essayé sur la copie d'essai. Validé par le porteur le 29/12/2026 pour le site. Le téléphone reste à faire. Pas sur Git.**

**AVANT** : les propositions attendaient trois lettres.
**MAINTENANT** : une lettre suffit. Les noms qui commencent par cette lettre passent en premier, puis ceux dont un mot commence ainsi, puis les autres. Huit propositions au plus.
**OÙ** : les barres de recherche, et les listes à choisir de plus de huit lignes. Les listes plus courtes s'ouvrent en entier, comme avant.
**AJOUTÉ** : les deux recherches des Analyses proposent aussi des produits et des lots. Le droit de lire les Analyses suffit, car elles montrent déjà ces noms.
**CORRIGÉ** : la ligne vide « Choisir… » ne sort plus dans les résultats ; une erreur cachée sur la page d'un projet sans liste publiée.
**ESSAYÉ À L'ÉCRAN** : Coordination, Projet, FOSA et SAGO ; pour les Listes standard, aussi le mode sombre, l'anglais et le petit écran.
**LIMITE** : pour les propositions du serveur, « e » ne trouve pas « é ». C'était déjà ainsi.

## 29/12/2026 : commentaires vérifiés et code inutile enlevé

**Demande du porteur. Rien ne change à l'écran. Pas sur Git.**

**COMMENTAIRES** : contrôle du code pas encore sur Git, serveur et téléphone. Chaque classe et chaque fonction du serveur a sa phrase simple.
**ENLEVÉ DU SERVEUR** : une vieille page de création de FOSA (`structures/create`) que rien n'ouvrait, trois fonctions et une aide de test jamais appelées, 11 imports inutiles, 19 textes anglais dont la phrase française n'existe plus.
**ENLEVÉ DU TÉLÉPHONE** : un vieux fichier de vocabulaire, trois fonctions jamais appelées, sept couleurs ou tailles inutilisées.
**GARDÉ EXPRÈS** : les kits (masqués pour le moment), et `revokeDevice` sur le téléphone (couper un appareil) : c'est une fonction de sécurité sans bouton.
**TESTS** : 684 du serveur et 423 du téléphone, tous passés. La nouvelle application n'est pas installée sur le téléphone.

## 29/12/2026 : téléphone, recherche, longues listes et comptes

**Codé, tests automatiques passés. Partie serveur en service. Application fabriquée, PAS installée, PAS essayée sur le téléphone. Pas validé, pas sur Git.**

**RECHERCHE** : des résultats dès la première lettre, même sans réseau. Les noms qui commencent par cette lettre passent en premier. Le journal d'audit attend une petite pause avant de demander au serveur.
**LONGUES LISTES** : au-delà de 25 lignes, des pages de 20, comme sur le site (`AppPagedList`). Une autre recherche repart à la page 1. Ne sont pas coupés : les lignes d'un comptage et les cases à cocher d'une FOSA. Le journal d'audit garde « Voir plus ».
**COMPTES** : plus de mot de passe à écrire. Avec Internet, le serveur le fabrique et l'envoie par e-mail (compte, premier Admin Projet, organisation). Sans Internet, ou si le serveur ne répond pas, règle H-2 : fabriqué sur le téléphone, montré une seule fois. Une organisation créée sans Internet reçoit l'e-mail à la synchronisation.
**ANCIENNE APPLICATION** : si elle envoie un mot de passe tapé, il est toujours accepté.
**MESSAGERIE** : le serveur abandonne une connexion bloquée après 10 secondes au lieu d'attendre longtemps.
**BAILLEUR** : rien à coder. Le téléphone choisit déjà les codes du bailleur dans une liste, et il n'a pas le formulaire « Associations au projet ».
**ENLEVÉ** : le mode « Invitation », les cases de mot de passe, leurs messages et leurs textes anglais.
**TESTS** : 425 du téléphone ; serveur, toute la suite, un échec (phrases sans anglais) corrigé puis relancé avec succès. 4 nouveaux tests du serveur.
**RESTE** : maquette des Listes standard à accepter, puis essai sur le téléphone, avec « Article retiré pour une seule FOSA ».

## 29/12/2026 : téléphone, Listes standard rangées par état

**Maquette acceptée par le porteur, codée, tests automatiques passés. Partie serveur en service. Application fabriquée, PAS installée, PAS essayée sur le téléphone. Pas sur Git.**

**ÉCRAN** (Coordination, onglet « Listes ») : une phrase dit combien de projets ont une liste ; recherche, filtres (Tous, À revoir, Sans liste, À jour), puis les projets rangés par état. Le bouton dit l'action : Valider, Mettre à jour, Préparer, Configurer ou Ouvrir.
**VALIDER** : on voit d'abord les produits, et ce qui est ajouté ou retiré. Avant, « Publier » mettait en service tout de suite, sans rien montrer.
**GARDÉ** dans le menu à trois points : Par FOSA, Modifier, Archiver. « Listes archivées », en bas, permet de restaurer.
**ENLEVÉ** : « Ajouter une liste » (on prépare depuis le projet) et le filtre « Hors service » de cet onglet, que rien ne remplissait.
**SANS INTERNET** : l'écran s'ouvre s'il a été lu une fois. Une liste dont l'envoi attend le dit.
**SERVEUR** : nouvelle adresse en lecture seule `GET /api/v1/standard-lists`, ouverte à la Coordination et à l'Admin Projet, pour leurs projets seulement ; refusée aux FOSA. L'état est calculé une seule fois, dans `StandardListOverview`, pour le site et le téléphone.
**TESTS** : 429 du téléphone et 689 du serveur, tous passés.

### Essai sur le téléphone, le 29/12/2026 (copie d'essai, fausses données)

**LISTES STANDARD, essayé en Coordination** : filtres, recherche par nom et par code dès la première lettre, Ouvrir, Par FOSA, Modifier, Préparer, Configurer, Archiver, Restaurer, Valider (première version, puis version 2 avec le produit retiré affiché). Sans Internet : la validation attend, l'écran le dit, puis elle part seule 7 secondes après le retour du réseau. Vérifié aussi dans la base de la copie.
**« METTRE À JOUR »** : enregistré, le projet passe à « Brouillon à valider ». **Lecture seule** : seulement « Ouvrir » et « Par FOSA ».
**CORRIGÉ après l'essai** : le filtre et la recherche restent après un rechargement ; un message confirme le brouillon enregistré ; plus de titre « Examens de laboratoire » tout seul ; plus de « 0 produit » pour un brouillon jamais validé ; la case de recherche est lue à part par un lecteur d'écran. 429 tests repassés.

**RECHERCHE ET PAGES, essayé** : produits (47, trois pages), projets, patients, choix d'un projet dans un formulaire : résultats dès la première lettre. Corrigé : quatre recherches ne trouvaient pas un mot écrit sans accent (articles d'une FOSA, stocks, sites, pays). Seule la première a été revue sur le téléphone.
**COMPTES, essayé** : Coordination vers Admin Projet et Admin Projet vers Admin FOSA, avec et sans Internet. Sans Internet, un mot de passe s'affiche une fois, à remettre en main propre ; il ouvre bien le compte et doit être changé. Corrigé, pas revu sur le téléphone : un rôle s'affichait deux fois.
**ARTICLE RETIRÉ POUR UNE FOSA, essayé** : retrait avec motif obligatoire ; la FOSA voit l'article à part ; la réception ne le propose plus ; l'autre FOSA garde toute la liste ; article remis sans Internet, parti seul ensuite.
**PAS ESSAYÉ** : donner sur le téléphone le stock restant d'un article retiré (la photo de l'ordonnance est obligatoire, je n'ouvre pas l'appareil photo) ; la réception d'un vrai e-mail ; le changement de mot de passe à la première connexion depuis le téléphone.
**FIN** : 429 tests passés, version installée sur le téléphone, copie d'essai remise comme avant, porte du Wi-Fi rouverte.

**VALIDÉ par le porteur le 29/12/2026** : lots du téléphone (Listes standard, recherche, longues listes, comptes) et « Article retiré pour une seule FOSA ». Les trois points « pas essayé » restent à vérifier. Pas encore sur Git.

## 01/01/2027 : lot M1, préparer l'installation du serveur

**Demandé par le porteur (« Oui, lance M1 »). Fait et essayé dans une copie séparée, effacée ensuite. Rien n'est installé sur le VPS. Validé par le porteur le 01/01/2027. Pas encore sur Git.**

**FICHIERS** : dossier `docker/production` (recette, plan, portier HTTPS, réglages, préparatifs) et guide `docs/25-mise-en-ligne.md`. L'installation de l'ordinateur de travail ne change pas.
**CHOIX** : portier Caddy, qui obtient et renouvelle le HTTPS tout seul. Code mis dans les pièces et non modifiable par le site. Portes 80 et 443 seulement. Le portier ne voit jamais les photos d'ordonnances. La mémoire et les sauvegardes n'ont aucun accès à Internet.
**MISE À JOUR** : si la base doit changer, une sauvegarde est faite d'abord. Sans mot de passe de sauvegarde ou sans dossier ouvert, tout s'arrête avec une phrase claire.
**ESSAYÉ** : base neuve (un seul compte, aucune donnée), pages, HTTP envoyé vers HTTPS, connexion de l'Admin Sago, fichiers cachés refusés, redémarrage complet, mise à jour avec sauvegarde, vraie restauration (site fermé pendant l'échange). Contrôle de production : tout est bon, sauf une adresse d'essai en `.test`, normale dans la copie. 20 tests du serveur sur les textes et les sauvegardes, passés ; la suite complète n'a pas été relancée (seuls des textes ont changé).
**CORRIGÉ** : le code secret du lien « mot de passe oublié » n'est pas noté dans le journal des visites ; trois messages parlaient de `backend/.env`, ils disent « le fichier .env ».
**REMPLACÉ** : `backend/.env.production.example` par `docker/production/env.modele`.
**PAS ESSAYÉ** : le vrai certificat HTTPS, un vrai e-mail depuis le serveur, la vraie adresse Internet des visiteurs, l'installation sur Linux. Ce sera le lot M2.
**À DÉCIDER** : où garder la copie des sauvegardes hors du VPS. Les polices viennent de Google : à héberger avec le site si on veut éviter cet appel.
**DÉCISION DU PORTEUR (01/01/2027)** : le serveur reste en Inde (Mumbai), chez Hostinger. Paris était conseillé (plus rapide, règles européennes). À faire vérifier avant les vrais patients : la loi camerounaise permet-elle de garder ces données hors du pays ?

## 01/01/2027 : lot M2, le VPS (commencé, en attente)

**Lancé par le porteur (« Oui, lance M2 »).** PharmaCare n'est pas installé.

- Fait : clé SSH à part, `pharmacare_vps`, sur l'ordinateur du porteur, et ajoutée à `root` sur le VPS. Pare-feu Hostinger « pharmacare » écrit (portes 22, 80, 443), **pas encore activé**.
- Bloqué : le serveur reconnaît la clé, puis refuse `root`. Il n'acceptait déjà que les clés avant ce lot : il semble avoir été protégé par quelqu'un d'autre. Après plusieurs essais, la porte 22 ne répond plus.
- Docker a été installé depuis Hostinger le 01/01/2027 à 21 h 00 UTC, pas pendant ce lot.
- Attendu du porteur : qui a réglé le serveur, et avec quel nom d'utilisateur y entrer.

**SUITE (01/01/2027)** : le porteur a réglé lui-même la sécurité du VPS (clés seulement, `root` interdit, UFW, Fail2ban, mises à jour automatiques). Contrôlé, rien n'est défait. Entrée réussie avec son utilisateur et la clé `pharmacare_vps`. Pare-feu Hostinger « pharmacare » activé : 22, 80, 443. Docker 29 et Compose 5 présents. Serveur : 2 processeurs, 8 Go, 96 Go, Ubuntu 26.04.
**RESTE** : les droits d'administration pour installer (sudo demande un mot de passe), et l'envoi du code sur Git.

**ENVOI SUR GIT (01/01/2027, demandé par le porteur)** : tout le travail validé depuis le dernier envoi, avec le lot M1. Avant l'envoi : 689 tests du serveur passés, aucun secret, aucune base, aucun nom de patient. Le porteur installe PharmaCare lui-même avec `docs/25-mise-en-ligne.md`.

**EN LIGNE (01/01/2027, 22 h 20 UTC)** : le porteur a installé PharmaCare lui-même. Adresse : https://app.pharma-cares.com. Base neuve : un seul compte, aucun patient.
- Contrôlé et bon : pages, vrai certificat HTTPS (jusqu'au 01/04/2027, renouvelé tout seul), HTTP envoyé vers HTTPS, fichiers cachés refusés, portes fermées sauf 22, 80 et 443, les 13 réglages de production, première sauvegarde lisible et complète, connexion à la boîte e-mail, vraies adresses Internet des visiteurs.
- Pas encore essayé : la connexion d'un compte, un vrai e-mail reçu, chaque rôle, une restauration sur ce serveur, la copie des sauvegardes hors du VPS.
- À enlever à la fin du lot M2 : le droit d'administration temporaire.

## 02/01/2027 : erreurs vues sur le site en ligne

**Demandé par le porteur (« tu corriges tout »), avec une photo du tableau de bord Sago sur téléphone.**

- Cherché : journaux du serveur (aucune erreur), toutes les pages sans numéro ouvertes par l'Admin Sago en lecture seule (aucune ne plante), code du serveur comparé au dépôt (521 fichiers, aucune différence).
- Corrigé sur l'ordinateur, **pas encore en ligne** : carte « Sauvegardes », le texte touchait les bords ; logo de 950 Ko réduit à 114 Ko ; images gardées un jour par le navigateur.
- Pas un défaut : les messages rouges sur la copie 2. Ils disent vrai, aucune copie n'existe hors du VPS. À construire, avec l'accord du porteur.
- Vu : un vrai e-mail « mot de passe oublié » a servi à changer le mot de passe. L'envoi d'e-mails marche.

**EN LIGNE ET NOUVELLE ADRESSE (02/01/2027)** : les corrections (carte « Sauvegardes », logo, images gardées un jour) ont été mises en ligne par le porteur, version 372ecd20. Adresse choisie par le porteur : **https://medical.pharma-cares.com**. L'ancienne, `app`, ne mène plus nulle part. Contrôlé : site, certificat HTTPS (jusqu'au 02/04/2027, renouvelé tout seul), fichiers cachés refusés, réglages de production. Le guide donne la nouvelle adresse.

## 02/01/2027 : préparer la version 1, étape 1, la sécurité

**Demandé par le porteur** : vérifier toute l'application (sécurité, largeurs, formulaires, boutons sur téléphone, tablette et web), corriger, puis dire si la version 1 est prête. Reformulé en 6 étapes, accord : « Oui, commence ».

**Décidé par le porteur** : commandes, transferts et articles hors liste passent en **version 1.1**. Pas de tablette : essais sur écrans simulés. La sécurité peut être mise en ligne dès qu'elle est prête et testée.

**FAIT, sur l'ordinateur, pas encore en ligne** :
- **Livewire enlevé.** Une faille classée critique le touche. PharmaCare ne s'en servait pas. Ses 9 adresses publiques disparaissent.
- **4 bibliothèques mises à jour** : email-validator, commonmark, carbon, nette/utils. Plus aucune faille connue sur le site, ni dans les 126 bibliothèques du téléphone.
- **Pages réparées** : Livewire cachait une faute dans 4 pages (deux instructions collées). Elles auraient planté sans lui. Un test lit maintenant toutes les pages.
- **Ancien import de produits enlevé** (CSV et Excel) : il ne vérifiait pas les lignes. Le bouton mène à l'import sécurisé, qui existait déjà.
- **Fichiers téléchargés** : un nom qui commence par « = » ne devient plus une formule dans Excel.
- **Fichiers privés** : l'adresse `storage/…` du disque privé est fermée.
- **Nouveau test** : il frappe à toutes les adresses, sans connexion, puis avec les 4 rôles d'une autre organisation. Aucune ne s'ouvre.

## 02/01/2027 : préparer la version 1, étape 2, les petits menus du téléphone

**Demandé par le porteur** : le choix clair ou sombre et celui de la langue prenaient toute la largeur du téléphone. Maquette montrée, accord : « Oui, code-les ».

**FAIT, sur l'ordinateur, pas encore essayé sur le téléphone** :
- Paramètres : un petit bouton montre le choix actuel. Le menu s'ouvre dessous, avec une coche.
- Tous les choix courts (8 lignes ou moins) ouvrent le même petit menu : formulaires, filtres, bouton « + » du bas, format des rapports. Les longues listes gardent la fenêtre de recherche.
- Le menu s'ouvre au-dessus quand il n'y a pas de place dessous. Il attend que le clavier soit fermé.
- Un ancien test écrivait l'année 2026 en dur : il échouait depuis le 1er janvier. Corrigé.

## 02/01/2027 — Étape 3 : les écrans du téléphone et de la tablette

**Demande :** « Passe à l'étape 3 » : largeurs, formulaires, boutons et textes sur téléphone et tablette.

**Méthode :** un outil d'essai (non livré) ouvre l'application avec chacun des 5 rôles, sur la copie d'essai du serveur (données inventées). Il ouvre chaque page permise et plusieurs formulaires, aux tailles : petit téléphone, téléphone, grands textes, téléphone couché, clavier ouvert, tablette debout, tablette couchée. Il note chaque débordement, les boutons de moins de 44 points et les textes trop pâles. Les images ont été regardées. Passes : français clair et anglais sombre.

| Défaut trouvé | Correction | Statut |
|---|---|---|
| Onglet choisi orange sur bande bleue : illisible (Projet, Coordination) | Blanc, avec le trait blanc | FAIT |
| Chiffres de l'accueil, des analyses et de Sago coupés (petit écran, grands textes) | La carte grandit avec le texte | FAIT |
| Bande bleue trop basse en grands textes | Hauteur calculée avec le texte | FAIT |
| Cartes des réceptions qui débordent à droite | Le texte prend la place restante | FAIT |
| Mots coupés en deux (« Enregist-rer », « Dispensati ») : boutons, onglets, étapes, menu du bas | Un mot seul rapetisse un peu, il n'est plus coupé | FAIT |
| Tablette : deux boutons de menu | Un seul menu, celui de gauche | FAIT |
| Tablette : profil, paramètres, projet, rapports étirés | Largeur limitée (720 ; rapports 960), page centrée | FAIT |
| Sago sur tablette : cartes géantes | Quatre cartes par ligne, hauteur normale | FAIT |
| Menu : deux lignes allumées en même temps (Sago) | Seule l'adresse la plus précise s'allume | FAIT |
| Le bouton « + » pouvait cacher les boutons de la dernière carte (7 listes) | Place laissée en bas | FAIT |
| Accueil : « Aucune activité » affiché pendant le chargement | Une roue d'attente | FAIT |
| Anglais : nom d'un projet « Last name », état « On » | « Name », « Active » | FAIT |

**Tests :** 435 tests du téléphone réussis dans la copie, dont 5 nouveaux (`screen_widths_test.dart`) ; 14 tests ciblés relancés dans le vrai projet.

**Non testé :** rien sur un vrai téléphone ni une vraie tablette. Les étapes suivantes des longs formulaires (après « Suivant ») n'ont pas été ouvertes par l'outil.

**À savoir :** quelques petits textes de la charte ont un contraste de 4,2 à 4,4 (conseil : 4,5), par exemple « En ligne ». Ces couleurs sont communes au site : rien n'est changé sans accord.

## 02/01/2027 — Étape 4 : les pages du site

**Demande :** « Passe à l'étape 4 » : largeurs, cartes, tableaux, formulaires et boutons du site, sur ordinateur, tablette et téléphone.

**Méthode :** un outil d'essai (non livré) ouvre, sur la copie d'essai (données inventées), toutes les pages que chaque rôle atteint par ses liens, et les fenêtres de saisie. Tailles : 1440, 1024, 768 et 375 points. Il note ce qui dépasse, se chevauche, est coupé, trop petit ou trop pâle. Passes : français clair et anglais sombre. Les images ont été regardées.

| Défaut trouvé | Correction | Statut |
|---|---|---|
| Tableau de bord Sago : cinq cartes écrasées à droite sur grand écran | Une ligne de cinq cartes, blocs sur toute la largeur | FAIT |
| Sago : « 0 % » sans organisation ; deux messages rouges pour la copie 2 | « — » ; un seul message, la raison si on la connaît | FAIT |
| Tablette : onglets de la configuration des projets qui se chevauchent | Ils gardent leur largeur ; l'onglet choisi est toujours visible | FAIT |
| Tablette : listes standard, une lettre par ligne | La liste se range selon sa vraie place | FAIT |
| Rapports : page plus large que le téléphone ; choix poussés à droite et « Commandes » coupé sur tablette | Cases, date et chiffres rangés | FAIT |
| Journal d'audit : dates sous le bouton « Filtrer » à 1024 | Deux lignes | FAIT |
| Tablette : organisation, mission, projet coupés en haut | Seul le lieu le plus précis est montré | FAIT |
| « Annuler » plein, comme le bouton principal ; « Filtrer » et « Annuler » sans cadre (FOSA) | Bouton blanc avec un cadre | FAIT |
| Œil du mot de passe en carré orange (Paramètres) | Comme dans « Mon profil » | FAIT |
| Titres « Accès &amp; rôles » | Texte normal ; un test surveille | FAIT |
| Titres à ouvrir trop petits pour le doigt (« Comptages refusés »…) | 36 points de haut | FAIT |
| Déconnexion : deux dessins ; profil : cases décalées ; fiche d'un compte : textes collés | Corrigé | FAIT |
| Page « Accès refusé » : bouton de retour invisible (couleurs absentes) | Couleurs du site, clair et sombre | FAIT |
| Anglais : « projets bailleurs », « PDF / Imprimer » restés en français | Traduits | FAIT |

**Tests :** 694 tests du serveur lancés dans la copie : 693 réussis, 1 échec (trois phrases sans anglais). Corrigé, puis les tests touchés relancés : tous réussis. Un test de plus ensuite (page « Accès refusé »), réussi. La suite entière n'a pas été relancée après ces deux dernières corrections.

**Non testé :** Safari et Firefox. Les fenêtres ont été ouvertes, pas remplies ni envoyées. Les pages qu'aucun lien ne montre n'ont pas été ouvertes.

**À savoir :** les titres bleus dans la feuille des rapports ont un contraste de 4,2 (conseil : 4,5). C'est la couleur du modèle du porteur : rien n'est changé. Les interrupteurs des droits font 52 × 30, laissés comme validés.

**Reste :** il n'existe pas de page française pour « introuvable » (404), « page expirée » (419) et « erreur » (500) : c'est une page blanche en anglais. À faire à l'étape 5, si le porteur est d'accord.

**Essai sur le site local (02/01/2027, accord du porteur, rien enregistré) :** le porteur ouvre les comptes, l'assistant regarde les pages à 1440, 768 et 375.

- Sago : tableau de bord, organisations, standards, journal d'audit, paramètres, « Accès refusé ». Rien ne dépasse.
- Coordination : projets et onglets, listes standard, rapports, inventaires, Ma Coordination, paramètres. Rien ne dépasse.
- Projet : tableau de bord seulement ; ses autres pages ont été vues dans la copie d'essai, pas ici.
- Chaque page n'a pas été vue aux trois largeurs (Ma Coordination : tablette seulement). Analyses et Mon profil : pas ouverts ici. Pharmacie et Agent : pas essayés ici.
- Étape 4 validée par le porteur le 02/01/2027.

## 02/01/2027 — Étape 5, point 1 : les photos d'ordonnances fermées à clé sur le serveur

**Demande :** « Je valide l'étape 4 », puis suite de l'étape 5 acceptée le 02/01/2027.

- `PrescriptionPhotos` (nouveau) : chaque photo est chiffrée (outil de Laravel, AES-256) avant d'être rangée, relue pour vérifier, puis mise à sa place. Une panne n'efface jamais l'ancienne photo.
- `pharmacare:photos:chiffrer` (nouveau) : ferme les anciennes photos. On peut la relancer sans risque. Elle est lancée à chaque démarrage en ligne et après une restauration.
- Clé : `APP_KEY`, déjà dans les réglages. Pas de clé à part, pour ne pas ajouter un secret à garder. **Sans `APP_KEY`, les photos sont perdues, même avec une sauvegarde.** Guide mis à jour.
- Limite : quelqu'un qui prend à la fois les photos et le fichier de réglages du serveur peut les ouvrir.

**Tests :** 700 tests du serveur dans la copie, 700 réussis (dont 5 nouveaux). Sur le site local : sauvegarde faite et contrôlée avant, puis les 2 photos fermées ; rouvertes, elles sont identiques.

**Non testé :** envoi d'une nouvelle photo depuis le navigateur ou le téléphone ; serveur en ligne (rien n'y est installé).

**Constat :** aucun écran ne permet de revoir une photo d'ordonnance déjà envoyée, ni sur le site, ni sur le téléphone (point S-12 de l'audit). Décision du porteur (02/01/2027) : dans la V1, maquette d'abord. Maquette montrée le même jour, attend son accord ; rien n'est codé.

## 02/01/2027 — Étape 5, point 1 bis : revoir la photo d'une ordonnance

**Demande :** « donne moi la maquette et apret on implémente », puis « Oui, code-la ».

- **Site**, page Dispensation : bouton « Voir l'ordonnance » dans les ordonnances et dans l'historique. La photo s'ouvre dans une fenêtre : agrandir, réduire, tourner. Un PDF s'y lit aussi. Sans photo : « Sans photo ».
- **Téléphone** : même bouton dans « Ordonnances » et « Dispensations ». Deux doigts pour agrandir. Il faut du réseau : la photo n'est pas gardée. Un PDF se lit sur le site.
- Une remise sans photo montre celle de son ordonnance, si elle en a une.
- **Droits** : Admin FOSA et Agent FOSA, pour leur FOSA seulement. Sago, Coordination, Projet et une autre FOSA sont refusés.
- **Trace** : chaque ouverture est écrite dans le journal (qui, quand, quelle ordonnance), sans nom de patient. Le journal de Sago cache les lignes de santé (règle S-05) : ces ouvertures sont donc gardées dans la base, mais aucun écran ne les montre au Responsable.

**Tests :** serveur 704 réussis sur 704, puis 18 tests touchés relancés après la dernière retouche de la fenêtre. Téléphone 440 réussis sur 440. Dans la copie d'essai, avec Edge : photo, rotation, agrandissement, PDF, message de panne, à 1440, 768 et 375. Installé dans le projet local.

**Non testé :** sur le site local avec un compte FOSA ; sur le vrai téléphone ; mode sombre et anglais de la fenêtre ; PDF dans le navigateur d'un téléphone ; Chrome, Safari, Firefox.

## 02/01/2027 — Étape 5, point 1 ter : importer une photo d'ordonnance

**Demande :** « on doit avoir la possibiliter d'importer une photo aussi », puis, après la maquette, « Oui, code-la ».

**Règle changée par le porteur :** le lot C2 (25/12/2026) permettait seulement l'appareil photo. L'import depuis la galerie est de nouveau permis.

- **Téléphone** : bouton « Importer une photo » sous « Prendre la photo ». La photo importée suit le même chemin : allégée, chiffrée, effacée de PharmaCare après l'envoi. L'original reste dans la galerie : l'écran rappelle de l'effacer. Plus de 5 Mo, ou ni JPG ni PNG : refusée tout de suite avec un message. Les copies WebP et HEIC du dossier temporaire sont effacées aussi.
- **Site** : le champ « Photo de l'ordonnance » n'oblige plus l'appareil photo sur un téléphone. Son texte dit les deux choix.
- Un PDF s'importe seulement sur le site.

**Tests :** téléphone 441 réussis sur 441, serveur 704 sur 704 ; puis 35 tests touchés relancés après l'ajout du contrôle JPG ou PNG. Installé dans le projet local.

**Non testé :** sur le vrai téléphone (la galerie, le retour après un arrêt d'Android), sur iPhone, et le champ du site ouvert sur un téléphone.

## 02/01/2027 — Essai sur le vrai téléphone (Galaxy A15), compte Responsable FOSA

**Accord :** « vas y sur le téléphone reel il est connecter ». Connexion faite par le porteur. Aucune remise enregistrée.

| Essai | Résultat |
|---|---|
| « Voir l'ordonnance » : photo d'une remise | Bon |
| PDF : « Ce document est un PDF. Ouvrez-le sur le site. » | Bon |
| Câble coupé vers le serveur : la photo s'ouvre par le Wi-Fi | Bon |
| Journal : chaque ouverture écrite, sans nom de patient | Bon |
| Étape « Ordonnance » : deux boutons, refus sans photo | Bon |
| Petits menus (apparence, langue, « + ») ; sombre ; anglais | Bon |
| Accueil, menu, listes standards, stocks, entrées, inventaires, analyses, rapports | Bon |
| **Touche « Retour » après le choix d'un patient : PharmaCare se fermait, la remise était perdue** | **Défaut trouvé, corrigé, réessayé : bon** |

**Le défaut :** quand un petit menu se fermait, l'application disait à Android qu'il ne restait rien à fermer. Correction dans `app.dart` (`_onNavigation`), preuve dans `back_gesture_test.dart` : le test échoue sans la correction.

**Tests :** téléphone 442 réussis sur 442.

**À essayer par le porteur :** choisir une image avec « Importer une photo », prendre une photo, agrandir avec deux doigts (je n'ouvre ni sa galerie ni son appareil photo).
**Non testé :** le message « Pas de réseau » sur le vrai téléphone ; les autres rôles ; l'envoi réel d'une photo importée.

**Validation du porteur, 02/01/2027 :** « Je valide tout », après son essai : chiffrement des photos, « Voir l'ordonnance », import d'une photo, étapes 2 et 3 (téléphone).

## 02/01/2027 — Étape 5, point 2 : les pages d'erreur du site

**Accord :** maquette montrée, « Oui, code-les ».

- Cinq pages en français et en anglais : page introuvable (404), page expirée (419), trop d'essais (429), panne (500), mise à jour (503). « Accès refusé » (403) prend la même présentation (`components/error-page.blade.php`).
- Aucun détail technique affiché. Le bouton « Rouvrir » ou « Réessayer » ne mène jamais à un autre site.
- Panne et mise à jour : la page ne demande rien à la base. Clair ou sombre suit l'appareil.
- Le téléphone reçoit toujours ses réponses en JSON.
- La page de mise à jour s'affiche seulement si l'on met le site en pause (`php artisan down`). L'installation actuelle relance les conteneurs sans cette pause.

**Tests :** serveur, toute la suite réussie, dont 11 nouveaux. Base coupée pour de vrai dans la copie d'essai : les pages 500 et 404 s'affichent. Images regardées à 520 et 375 de large, clair et sombre. Installé en local : 404 et 419 vérifiées.

**Validation du porteur : attendue.**

**Validation du porteur, 02/01/2027 :** « Je valide » (pages d'erreur).

## 02/01/2027 — Étape 5, point 3 : la copie des sauvegardes hors du serveur

**Accord :** « ok je valide » (l'ordinateur va chercher les copies, le serveur n'a aucun accès à OneDrive).

- Serveur : compte `pharmacare-copie`, clé à part, lecture des sauvegardes seulement.
- Ordinateur : `docker/outils/copier-sauvegardes-en-ligne.ps1` et une tâche Windows. Chaque fichier est contrôlé par son empreinte.

**Tests :** 5 copies prises par la tâche Windows, empreinte de la dernière identique à celle du serveur, et cette copie s'ouvre (`--verifier`). Refusés : commande, autre fichier, chemin avec `..`, tunnel. Essayés : deuxième passage, serveur introuvable, fichier abîmé, tri de 400 jours de copies.

**Pas encore prouvé :** l'envoi par OneDrive chez Microsoft. Windows affiche « Synchronisation en attente » pour ces copies et pour celles de l'ordinateur.

**Validation du porteur : attendue.**
