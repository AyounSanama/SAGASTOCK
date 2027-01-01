# RECETTE DE PHARMACARE POUR INTERNET.
# Ici, le code est mis DANS les pièces : le serveur n'a rien à installer de plus.

# On prend Composer, l'outil qui va chercher les bibliothèques PHP.
FROM composer:2 AS composer

# ---- Étape 1 : PHP avec ce qui lui manque (la même liste que docker/php/Dockerfile). ----
FROM php:8.4-fpm-bookworm AS php
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libpng-dev libjpeg62-turbo-dev libzip-dev \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" bcmath gd zip opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

# ---- Étape 2 : les bibliothèques PHP, sans les outils de test. ----
FROM php AS bibliotheques
COPY --from=composer /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /var/www/html
# D'abord la liste seule : si elle ne change pas, Docker va plus vite.
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress --prefer-dist
# Puis le code, et le carnet d'adresses des classes.
COPY backend/ ./
RUN mkdir -p bootstrap/cache storage/framework/views \
    && composer dump-autoload --no-dev --optimize --no-interaction \
    && rm -rf bootstrap/cache/* storage

# ---- Étape 3 : les couleurs et les boutons du site. ----
FROM node:24-alpine AS couleurs
WORKDIR /app
COPY backend/package.json backend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY --from=bibliotheques /var/www/html ./
RUN npm run build

# ---- Pièce finale 1 : LE CERVEAU (PHP). ----
FROM php AS application
COPY docker/production/php.ini /usr/local/etc/php/conf.d/zz-pharmacare.ini
COPY docker/production/php-fpm.conf /usr/local/etc/php-fpm.d/zz-pharmacare.conf
COPY docker/production/preparer.sh docker/production/demarrer.sh docker/outils/sauvegarder.sh /outils/
# Le code appartient au chef (root) : le site peut le lire, jamais le changer.
COPY --from=bibliotheques /var/www/html /var/www/html
COPY --from=couleurs /app/public/build /var/www/html/public/build
# Les seuls placards où le site a le droit d'écrire.
RUN mkdir -p /data /sauvegardes /var/www/html/storage/app/public /var/www/html/storage/app/private \
    && chown -R www-data:www-data /data /sauvegardes /var/www/html/storage /var/www/html/bootstrap/cache
WORKDIR /var/www/html
# Jamais avec le chef (root).
USER www-data
CMD ["sh", "/outils/demarrer.sh"]

# ---- Pièce finale 2 : LE PORTIER (HTTPS). Il ne reçoit que les fichiers publics. ----
FROM caddy:2-alpine AS portier
COPY docker/production/Caddyfile /etc/caddy/Caddyfile
COPY backend/public /srv
COPY --from=couleurs /app/public/build /srv/build
