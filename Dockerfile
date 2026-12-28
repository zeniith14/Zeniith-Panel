# Immagine PHP-FPM per il gestionale Zeniith Panel.
#
# Il codice dell'app NON viene copiato qui dentro: nel docker-compose.yml
# la cartella del progetto è montata come volume, così un "git pull" sulla
# VM basta per aggiornare, senza dover ricostruire l'immagine ogni volta
# (serve ricostruirla solo se cambiano le dipendenze PHP di sistema qui
# sotto, cosa rara).
FROM php:8.4-fpm

RUN apt-get update && apt-get install -y --no-install-recommends \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libzip-dev \
        libicu-dev \
        libonig-dev \
        libpq-dev \
        unzip \
        git \
        curl \
        iputils-ping \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql \
        pdo_pgsql \
        mbstring \
        bcmath \
        gd \
        zip \
        intl \
        exif \
        pcntl \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Composer, non il codice PHP dell'app (che arriva via volume).
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Alza il memory_limit di default (128M nell'immagine base) per tutti i
# worker PHP-FPM - vedi docker/php.ini per il motivo.
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-zeniith.ini

# Sistema i permessi di storage/, bootstrap/cache e del file sqlite ad ogni
# avvio (serve soprattutto su Docker Desktop per Windows, dove i bind mount
# arrivano con permessi troppo stretti) - poi lancia il comando originale
# dell'immagine base (php-fpm).
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
# Definire ENTRYPOINT azzera il CMD ereditato da php:8.4-fpm: senza
# ridichiararlo il container "app" esce subito (codice 0) e nginx dà 502.
CMD ["php-fpm"]

WORKDIR /var/www/html
