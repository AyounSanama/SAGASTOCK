#!/bin/sh
# LE RÉVEIL DU CERVEAU : on range les réglages et les pages en mémoire, puis PHP travaille.
set -eu

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs

# Tout est préparé une fois : les pages s'ouvrent plus vite.
php artisan optimize

# PHP prend la place de ce script.
exec php-fpm
