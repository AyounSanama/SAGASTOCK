#!/bin/sh
# CRÉE LE FICHIER DE RÉGLAGES, avec des secrets neufs. Il n'affiche aucun secret.
# Exemple : sh creer-reglages.sh medical.pharma-cares.com moi@exemple.com
set -eu
cd "$(dirname "$0")"

[ $# -eq 2 ] || { echo "Écrivez : sh creer-reglages.sh ADRESSE-DU-SITE VOTRE-EMAIL"; exit 1; }
# On ne remplace jamais un fichier qui existe : sa clé serait perdue.
[ ! -e .env ] || { echo "Le fichier .env existe déjà : rien n'est changé."; exit 1; }
# Une adresse et un e-mail simples, sans « https:// » ni signe bizarre.
echo "$1" | grep -Eq '^[a-z0-9.-]+\.[a-z]{2,}$' || { echo "Adresse du site incorrecte."; exit 1; }
echo "$2" | grep -Eq '^[A-Za-z0-9._+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$' || { echo "E-mail incorrect."; exit 1; }

# Le fichier est lisible par son propriétaire seulement.
umask 077
CLE="base64:$(openssl rand -base64 32)"
MOT_DE_PASSE="Pc1!$(openssl rand -hex 12)"
sed -e "s|__ADRESSE__|$1|g" -e "s|__EMAIL__|$2|g" -e "s|__CLE__|$CLE|" -e "s|__MOT_DE_PASSE__|$MOT_DE_PASSE|" env.modele > .env
echo "Fichier .env créé. Remplissez maintenant les deux parties « À REMPLIR »."
