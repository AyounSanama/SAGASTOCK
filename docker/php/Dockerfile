# RECETTE de la pièce PHP. On la lit de haut en bas, comme un gâteau.

# On prend Composer, l'outil qui va chercher les bibliothèques PHP.
FROM composer:2 AS composer

# On part de l'image officielle de PHP 8.4.
FROM php:8.4-fpm-bookworm

# On ajoute ce qui manque à PHP (calculs exacts pour les stocks, images, fichiers Excel, mémoire rapide).
# 1. On met à jour la liste des paquets, 2. on installe, 3. on nettoie.
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libpng-dev libjpeg62-turbo-dev libzip-dev \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" bcmath gd zip opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

# On pose Composer dans notre pièce.
COPY --from=composer /usr/bin/composer /usr/bin/composer

# On pose nos réglages PHP.
COPY php/pharmacare.ini /usr/local/etc/php/conf.d/zz-pharmacare.ini

# On crée les placards et on les donne à l'utilisateur simple "www-data".
RUN mkdir -p /data /var/www/html/vendor \
    && chown -R www-data:www-data /data /var/www/html

# Composer range ses téléchargements ici.
ENV COMPOSER_HOME=/tmp/composer

# Le dossier de travail.
WORKDIR /var/www/html
