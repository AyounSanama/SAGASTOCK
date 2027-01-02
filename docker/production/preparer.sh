#!/bin/sh
# LES PRÉPARATIFS SUR INTERNET : la base est créée, ou mise à jour après une sauvegarde.

# Une erreur arrête tout : le site ne démarre pas à moitié.
set -eu
umask 027

BASE=/data/pharmacare.sqlite

# Sans mot de passe de sauvegarde, pas de copie possible : on s'arrête tout de suite.
if [ "${#SAUVEGARDE_MOT_DE_PASSE}" -lt 12 ]; then
    echo "ARRÊT : écrivez SAUVEGARDE_MOT_DE_PASSE dans le fichier .env (12 caractères au moins)."
    exit 1
fi

# Le dossier des copies doit être ouvert à PharmaCare (utilisateur 33).
if [ ! -w /sauvegardes ]; then
    echo "ARRÊT : PharmaCare ne peut pas écrire dans le dossier « sauvegardes » (voir le guide, étape 4)."
    exit 1
fi

# Les placards de travail sont vides à chaque démarrage.
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs

if [ ! -f "$BASE" ]; then
    # Première fois : on remplit un brouillon. Il prend son vrai nom seulement s'il est complet.
    BROUILLON="$BASE.brouillon"
    rm -f "$BROUILLON"
    touch "$BROUILLON"
    DB_DATABASE="$BROUILLON" php artisan migrate --seed --force
    mv "$BROUILLON" "$BASE"
    # On peut lire la base pendant qu'un autre écrit.
    php -r '$b = new PDO("sqlite:/data/pharmacare.sqlite"); $b->exec("PRAGMA journal_mode=WAL");'
    echo "Base de données créée."
elif php artisan migrate:status --pending | grep -q Pending; then
    # Une nouvelle version change la base : on garde d'abord une copie.
    php artisan pharmacare:sauvegarder --manuelle
    php artisan migrate --force
    echo "Base de données mise à jour."
else
    echo "La base est déjà à jour."
fi

# Les anciennes photos d'ordonnances sont fermées à clé, si elles ne le sont pas encore.
php artisan pharmacare:photos:chiffrer
