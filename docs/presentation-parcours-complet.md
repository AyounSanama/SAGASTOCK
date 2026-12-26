# PharmaCare : qui fait quoi, de Sago jusqu'à l'Agent

Texte écrit d'après le code au 25/12/2026, pour la présentation du soir.

## L'idée en trois phrases

PharmaCare suit chaque boîte de médicament, depuis son arrivée dans une FOSA jusqu'au patient.
Cinq rôles travaillent en cascade : chacun crée et règle le niveau juste en dessous.
Le site et le téléphone partagent la même base, et le téléphone continue sans Internet.

```
Admin Sago → Admin Coordination → Admin Projet → Admin FOSA → Agent
 plateforme      un pays            un projet      une FOSA    une FOSA
```

## Étape 1 : Admin Sago ouvre la plateforme

1. Il se connecte et arrive sur le tableau de bord Sago.
2. Il crée une **organisation** (l'ONG) : nom, code, logo, pays.
3. Une **Coordination** est créée pour chaque pays choisi.
4. Il crée le compte de l'**Admin Coordination**, qui changera son mot de passe à la première connexion.
5. Il prépare les **standards communs** et les affecte aux organisations.
6. Dans Paramètres, il règle par boutons ce que chaque Coordination peut faire : produits, listes standards, projets, bailleurs et programmes, comptes, téléchargement des rapports.
7. Il lit le journal des actions et débloque les comptes.

**Il ne voit jamais** les stocks, les patients ni les ordonnances.

## Étape 2 : Admin Coordination prépare le travail

1. Il enregistre les **bailleurs** et les **programmes**.
2. Il crée un **projet** : code, nom, organisation de mise en œuvre, responsable, dates, bailleur (un seul par projet), programmes.
3. Il fixe les trois réglages de commande : périodicité, délai de livraison, stock de sécurité. Ils sont obligatoires pour un projet actif.
4. Il crée l'**Admin Projet**, en même temps que le projet ou après.
5. Il fait la **configuration médicale** : niveaux de soins, populations, pathologies.
6. Il gère les **produits** et les **kits**.
7. Il génère la **Liste standard** du projet, la vérifie, puis la **publie**. Seuls ses médicaments pourront entrer en stock.
8. Dans Paramètres, il règle par boutons les droits de l'Admin Projet : FOSA, comptes des FOSA, validation des inventaires, téléchargement des rapports.
9. Il **valide ou refuse chaque FOSA** déclarée, avec un motif en cas de refus.
10. Il suit les analyses et les rapports de ses projets. Il peut aussi valider un inventaire.

S'il crée un autre compte Coordination, ce compte est en **lecture seule**.

## Étape 3 : Admin Projet ouvre les FOSA

1. Il voit son projet, mais ne change pas ce que la Coordination a décidé.
2. Il **déclare une FOSA** : identité, niveaux de soins, populations, pathologies, réglages de commande.
3. La FOSA reste « en attente ». La Coordination reçoit un message.
4. Refusée, il la corrige : elle repart en attente. Validée, il peut créer les comptes.
5. Il crée l'**Admin FOSA** et, s'il le veut, les Agents.
6. Dans Paramètres, il règle par boutons les droits de l'Admin FOSA : lots, mouvements, quarantaine, entrées, dispensation, patients, inventaires, commandes, rapports.
7. Il **valide ou refuse les inventaires** de ses FOSA.
8. Il suit les analyses : ruptures, pré-ruptures, livraisons en retard, péremptions.

## Étape 4 : Admin FOSA fait vivre la pharmacie

**Faire entrer les boîtes**
1. Il ouvre « Entrées en stock », puis « Nouvelle réception ».
2. Il choisit la pharmacie et l'**Origine (ONG/Bailleur)**, obligatoire.
3. Il écrit pour chaque produit : lot, péremption, quantités livrée, acceptée et rejetée.
4. La réception est un **brouillon** : le stock ne bouge pas.
5. Il **valide** : le stock monte, et les personnes concernées sont prévenues.

**Servir les patients**
1. Il enregistre le patient, puis l'ordonnance, avec une photo si besoin.
2. Il dispense. PharmaCare prend **d'abord le lot qui périme en premier**.
3. S'il manque des boîtes : remise partielle ou rupture, notée.
4. Un retour de médicament remet les boîtes en stock.

**Compter**
1. Il crée un inventaire et démarre le comptage. Le stock est **bloqué** : aucune entrée, aucune sortie.
2. Il écrit ce qu'il compte et explique chaque écart.
3. Il l'envoie. L'Admin Projet (ou la Coordination) valide ou refuse.
4. Validé : le stock est corrigé et débloqué. Refusé : le stock est débloqué sans correction, et il faut refaire un inventaire.

**Corriger** : un mouvement ne s'efface jamais. On écrit le mouvement contraire. Une boîte douteuse va en quarantaine.

**Son équipe** : il crée les Agents et règle par boutons ce que chacun peut faire.

## Étape 5 : l'Agent travaille au quotidien

1. D'office, il consulte les listes, le stock et les patients, enregistre les **ordonnances** et **dispense**.
2. Il ne crée pas de patient : c'est l'Admin FOSA.
3. L'Admin FOSA peut lui ajouter : entrées en stock, inventaires, commandes, mouvements.
4. Il ne gère ni comptes ni réglages.

## Un exemple complet à raconter

1. Sago crée l'ONG et la Coordination du Cameroun.
2. La Coordination enregistre le bailleur NGOSSO, crée le projet et publie sa Liste standard.
3. L'Admin Projet déclare le centre de santé. La Coordination le valide.
4. L'Admin Projet crée l'Admin FOSA, qui crée un Agent.
5. L'Admin FOSA reçoit 100 boîtes de paracétamol, origine « ONG / NGOSSO », et valide.
6. L'Agent remet 10 boîtes à un patient, sans Internet.
7. Internet revient : le téléphone envoie tout seul. Le stock passe à 90 partout.
8. En fin de mois, la FOSA compte et l'Admin Projet valide.
9. La Coordination voit la consommation, les ruptures et les péremptions.

## Comment c'est fait

- **Téléphone → API → règles → base.** L'application Android passe par les API (216 adresses).
- **Site → pages du serveur → mêmes règles → même base.** Le site n'appelle pas ces API : il a ses propres pages.
- **Sans Internet**, le téléphone garde une copie chiffrée et une file d'attente. Un numéro unique évite les doublons.

## La sécurité

- Le serveur vérifie à chaque demande : compte actif, rôle, droit, et bon endroit.
- Mots de passe brouillés, jamais lisibles. Compte bloqué après 5 erreurs, jusqu’à ce que la Coordination le débloque. Double authentification possible.
- Base et photos du téléphone chiffrées.
- Journal des actions importantes.

## À dire honnêtement si on te le demande

- C'est une version en essai sur un ordinateur, pas encore un serveur en ligne en HTTPS.
- Les photos d'ordonnances ne sont pas encore chiffrées sur le serveur.
- Les sauvegardes automatiques ne sont pas encore faites.
- La traduction anglaise est incomplète : présente en français.
- Les commandes existent, mais ne sont pas dans le menu de la FOSA. Les transferts sont fermés. L'iPhone n'a jamais été essayé.
