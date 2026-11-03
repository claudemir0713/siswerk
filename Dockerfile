# syntax=docker/dockerfile:1

# PHP 8.4 sobre Debian bookworm.
#
# Historico: o deploy de 09/2026 subiu de PHP 8.0 para 8.1 porque a imagem
# php:8.0 so existe em Debian bullseye, que saiu de suporte (DEPLOY.md 5.11).
# No upgrade para o Laravel 11+ o PHP foi para 8.4: o Laravel 11 exige 8.2, e
# o phpoffice/phpspreadsheet 1.30 aceita ate 8.4. O 8.4 tem correcao de
# seguranca ate 12/2028. O config.platform.php do composer.json acompanha.
#
# Versao exata, e nao so 8.4: com a tag flutuante o Coolify pode reaproveitar
# uma base antiga do cache. 8.4.27 e a release de 21/10/2026 que corrige as
# duas falhas criticas do PHP (CVSS 9.2). Para subir de versao, trocar aqui.
ARG PHP_VERSION=8.4.27

# ---------------------------------------------------------------------------
# Stage 1: dependencias PHP
# ---------------------------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY . .
RUN composer install \
        --no-dev \
        --no-scripts \
        --prefer-dist \
        --no-interaction \
        --no-progress \
        --optimize-autoloader \
        --ignore-platform-reqs

# ---------------------------------------------------------------------------
# Stage 2: runtime
# ---------------------------------------------------------------------------
FROM php:${PHP_VERSION}-apache-bookworm AS app

# Extensoes exigidas pelo composer.lock.
# Ja habilitadas na imagem base: ctype dom fileinfo iconv json libxml mbstring
# openssl pcre simplexml tokenizer xml xmlreader xmlwriter zlib.
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libzip-dev \
        libicu-dev \
        default-mysql-client \
        curl \
        unzip \
        qpdf \
    ; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" \
        pdo_mysql gd zip bcmath exif intl \
    ; \
    apt-get clean; \
    rm -rf /var/lib/apt/lists/*

RUN a2enmod rewrite headers expires
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/apache-security.conf /etc/apache2/conf-enabled/zz-security.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /var/www/html

COPY . .
COPY --from=vendor /app/vendor ./vendor

# Sobras do deploy antigo, onde o docroot era a raiz do projeto.
# Aqui o docroot e public/, entao esses arquivos so atrapalham.
RUN rm -f /var/www/html/index.php /var/www/html/server.php /var/www/html/.env

RUN set -eux; \
    mkdir -p storage/framework/cache/data storage/framework/sessions \
             storage/framework/views storage/logs storage/app/public; \
    chown -R www-data:www-data storage bootstrap/cache; \
    chmod -R 775 storage bootstrap/cache; \
    # O mpdf grava cache/fontes em vendor/mpdf/mpdf/tmp. O composer cria essa
    # pasta como root, e o Apache roda como www-data: sem isto, TODO PDF do
    # sistema falha com "mkdir(): Permission denied" (Mpdf\Cache.php:47).
    # No servidor Windows do escritorio o processo tem permissao de escrita e
    # o problema nao aparece.
    mkdir -p vendor/mpdf/mpdf/tmp/ttfontdata; \
    chown -R www-data:www-data vendor/mpdf/mpdf/tmp; \
    chmod -R 775 vendor/mpdf/mpdf/tmp

COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/entrypoint"]
CMD ["apache2-foreground"]
