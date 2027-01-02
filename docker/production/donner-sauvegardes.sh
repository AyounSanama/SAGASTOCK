#!/bin/sh
# LA PETITE FENÊTRE DES SAUVEGARDES : elle montre la liste, ou donne un fichier. Rien d'autre.
# Le serveur la lance tout seul quand l'ordinateur de secours se connecte.
# Elle ne peut ni écrire, ni effacer, ni lancer une autre commande.
set -eu
export LC_ALL=C PATH=/usr/bin:/bin
cd /opt/pharmacare/docker/production/sauvegardes

# Le seul nom accepté : pharmacare-20270102-142836.sauvegarde (ou « -manuelle », « -avant-restauration »).
bon_nom() {
    printf '%s' "$1" | grep -Eqx 'pharmacare-[0-9]{8}-[0-9]{6}(-manuelle|-avant-restauration)?\.sauvegarde' \
        && [ "$(printf '%s' "$1" | wc -l)" -eq 0 ] && [ -f "$1" ] && [ ! -L "$1" ]
}

demande=${SSH_ORIGINAL_COMMAND:-}
case "$demande" in
    liste)
        # Une ligne par copie : son empreinte, puis son nom.
        for fichier in pharmacare-*.sauvegarde; do
            if bon_nom "$fichier"; then sha256sum "$fichier"; fi
        done
        ;;
    "prendre "*)
        nom=${demande#prendre }
        if ! bon_nom "$nom"; then echo "Nom refusé." >&2; exit 1; fi
        exec cat "$nom"
        ;;
    *)
        echo "Demande refusée." >&2
        exit 1
        ;;
esac
