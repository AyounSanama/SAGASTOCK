#!/bin/sh
# LES PRÉPARATIFS : ce script range la maison avant l'ouverture.

# Si une étape échoue, on s'arrête tout de suite.
set -eu

# Les nouveaux fichiers ne sont pas lisibles par les inconnus.
umask 027

# Le chemin de la base de données, dans le coffre.
BASE=/data/pharmacare.sqlite

# Si le fichier de réglages n'existe pas encore...
if [ ! -f .env ]; then
    # ...on le dit...
    echo "Création du fichier de réglages .env"
    # ...on invente une clé secrète très longue...
    CLE="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
    # ...on invente un mot de passe solide pour le premier compte...
    MOT_DE_PASSE="Pc1!$(php -r 'echo bin2hex(random_bytes(10));')"
    # ...et on remplit le modèle avec ces deux secrets.
    sed -e "s|__CLE__|$CLE|" -e "s|__MOT_DE_PASSE__|$MOT_DE_PASSE|" /outils/env.modele > .env
fi

# On crée les dossiers de brouillon de Laravel. Git ne les garde pas, donc ils
# manquent sur un ordinateur neuf, et Laravel refuse de démarrer sans eux.
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/framework/testing storage/logs bootstrap/cache

# On télécharge les bibliothèques PHP exactes notées dans composer.lock.
composer install --no-interaction --no-progress --prefer-dist

# Si la base n'existe pas encore...
if [ ! -f "$BASE" ]; then
    # ...on prépare une base brouillon, à côté de la vraie place.
    BROUILLON="$BASE.brouillon"
    # On enlève un ancien brouillon raté, s'il y en a un.
    rm -f "$BROUILLON"
    # On crée un fichier vide.
    touch "$BROUILLON"
    # On crée les tableaux, puis les rôles, les pays et le premier compte.
    DB_DATABASE="$BROUILLON" php artisan migrate --seed --force
    # Tout a marché : le brouillon devient la vraie base.
    mv "$BROUILLON" "$BASE"
    # On active un mode qui permet de lire et d'écrire en même temps.
    php -r '$b = new PDO("sqlite:/data/pharmacare.sqlite"); $b->exec("PRAGMA journal_mode=WAL");'
    # On prévient que c'est fini.
    echo "Base de données créée."
else
    # La base existe déjà : on n'y touche pas.
    echo "La base existe déjà : elle n'est pas modifiée."
fi
