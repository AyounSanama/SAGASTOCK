# Mettre PharmaCare en ligne

Ce guide installe PharmaCare sur un serveur VPS, avec le dossier `docker/production`.
Il ne touche pas à l'installation de l'ordinateur de travail.

**Jamais un mot de passe, une clé ou le fichier `.env` dans Git, un e-mail ou une conversation.**

## Ce qu'il faut

- Un VPS sous Linux (les commandes sont écrites pour Ubuntu 24.04), avec au moins 2 Go de mémoire et 20 Go de disque libre (conseillé : 4 Go).
- Docker et Docker Compose, installés avec le guide officiel : https://docs.docker.com/engine/install/ubuntu/
- Une adresse, par exemple `app.pharma-cares.com`.
- Une boîte e-mail qui peut envoyer (serveur, nom, mot de passe).

## Étape 1 : l'adresse

Chez le vendeur du nom de domaine, créer une ligne **A** : nom `app`, valeur = l'adresse IP du VPS.
Attendre que cette commande réponde l'adresse du VPS : `getent hosts app.pharma-cares.com`.
Sans cela, le HTTPS ne peut pas être créé.

## Étape 2 : protéger le VPS

À faire avant d'installer PharmaCare :

1. Entrer avec une clé SSH, puis interdire l'entrée par mot de passe.
2. Ouvrir seulement les portes 22 (SSH), 80 et 443.
3. Activer les mises à jour de sécurité automatiques.

**Garder une deuxième fenêtre SSH ouverte pendant ces réglages**, pour ne pas rester dehors.

## Étape 3 : prendre le code

    sudo git clone https://github.com/AyounSanama/SAGASTOCK.git /opt/pharmacare
    cd /opt/pharmacare/docker/production

Toutes les commandes suivantes se lancent dans ce dossier. Après une nouvelle connexion au serveur, refaire d'abord la ligne `cd`.

## Étape 4 : les réglages

Le dossier des copies, ouvert à PharmaCare (utilisateur 33) :

    sudo install -d -o 33 -g 33 -m 750 sauvegardes

Le fichier de réglages, avec des secrets neufs :

    sudo sh creer-reglages.sh app.pharma-cares.com votre-adresse@exemple.com

Puis ouvrir le fichier avec `sudo nano .env` et remplir les deux parties « À REMPLIR » : les e-mails et le mot de passe des sauvegardes. Écrire chaque valeur entre les apostrophes, sans apostrophe dedans.
Enregistrer : Ctrl+O, Entrée. Quitter : Ctrl+X.

**Garder hors du serveur, dans un endroit sûr : `APP_KEY` et `SAUVEGARDE_MOT_DE_PASSE`.**

## Étape 5 : démarrer

    sudo docker compose up -d --build
    sudo docker compose ps -a

Tout doit être « healthy » ou « Up » ; `preparer` a fini son travail (« Exited (0) »). Puis :

    sudo docker compose exec application php artisan pharmacare:production:check

Il ne doit rester aucune ligne « À CORRIGER ».

## Étape 6 : le premier compte

1. Ouvrir `https://app.pharma-cares.com`.
2. Entrer avec `SAGASTOCK_ADMIN_EMAIL` et `SAGASTOCK_ADMIN_PASSWORD`, écrits dans `.env`.
3. Activer la double authentification, puis changer le mot de passe.
4. Effacer la valeur de `SAGASTOCK_ADMIN_PASSWORD` dans `.env` : elle ne sert plus. Puis relancer `sudo docker compose up -d`.

## Étape 7 : vérifier

- Un vrai e-mail arrive (« mot de passe oublié »).
- Le journal d'audit montre la vraie adresse Internet des personnes, pas une adresse en `172.` : le blocage des abus en dépend.
- `sudo ls sauvegardes` montre une première copie.

## Mettre à jour

    sudo git pull
    sudo docker compose up -d --build

Si la base doit changer, une copie est faite d'abord, toute seule. Si cette copie échoue, la base n'est pas touchée. Le site est fermé quelques instants.

## Les sauvegardes

- Une copie chiffrée toutes les 4 heures dans `docker/production/sauvegardes`.
- **À régler : une copie hors du VPS.** Si le VPS disparaît, les copies qui sont dessus disparaissent aussi.

Voir la liste :

    sudo docker compose exec application php artisan pharmacare:restaurer

Vérifier une copie, sans rien changer :

    sudo docker compose exec application php artisan pharmacare:restaurer NOM --verifier

La remettre en place (le site se ferme, la base actuelle est gardée) :

    sudo docker compose exec application php artisan pharmacare:restaurer NOM

**Toujours dans la pièce `application`** : ailleurs, le site resterait ouvert pendant l'échange.

## En cas de problème

    sudo docker compose ps -a
    sudo docker compose logs --tail 50 application
    sudo docker compose logs --tail 50 portier

- **Le HTTPS ne marche pas** : vérifier l'étape 1 et les portes 80 et 443.
- **« ARRÊT : … »** dans `sudo docker compose logs preparer` : la phrase dit quoi corriger.
- **Arrêter le site** : `sudo docker compose down`. **Ne jamais ajouter `-v`** : cela efface la base, les photos et les logos.
