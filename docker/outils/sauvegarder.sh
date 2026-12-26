#!/bin/sh
# LE GARDIEN DES SAUVEGARDES : il regarde toutes les 10 minutes si une copie est due.

# Les copies ne sont pas lisibles par les inconnus.
umask 027

# On recommence sans fin, tant que PharmaCare tourne.
while true; do
    # Une copie est faite seulement si la dernière a plus de 4 heures.
    # Si elle échoue, le gardien ne s'arrête pas : il réessaie au tour suivant.
    php artisan pharmacare:sauvegarder --si-besoin || true
    # On attend 10 minutes. « wait » laisse Docker nous arrêter tout de suite.
    sleep 600 &
    wait $!
done
