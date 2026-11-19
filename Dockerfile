# Imagen de Centrodrogas (doc 11). Una sola imagen para los cuatro papeles:
# migrar, web, worker y scheduler (docker/arrancar.sh). PHP 8.2, el mismo de
# desarrollo y del CI (ADR-01; su soporte de seguridad termina el 31 de
# diciembre de 2026: pendiente en doc 11).

# --- Dependencias de PHP, sin las de desarrollo ------------------------------
FROM composer:2 AS dependencias
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# --- Estilos y scripts (Vite) -------------------------------------------------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# --- La imagen final ----------------------------------------------------------
FROM php:8.2-fpm-alpine

RUN apk add --no-cache nginx supervisor su-exec icu-libs libzip \
    && apk add --no-cache --virtual .compilar $PHPIZE_DEPS icu-dev libzip-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql intl bcmath zip opcache pcntl \
    && apk del .compilar \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-centrodrogas.ini"
# zzz-: se carga después de zz-docker.conf de la imagen, que escucha en todas las interfaces.
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zzz-centrodrogas.conf
COPY docker/nginx.conf /etc/nginx/http.d/default.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/arrancar.sh /usr/local/bin/arrancar
RUN chmod +x /usr/local/bin/arrancar

WORKDIR /var/www/html
# El código es de root y solo se lee: un error que permita escribir archivos no
# deja un PHP nuevo ni cambia uno existente. www-data solo escribe en storage
# y bootstrap/cache.
COPY . .
COPY --from=dependencias /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

# Nunca un .env dentro de la imagen: la configuración llega por el entorno (Dokploy).
RUN rm -f .env .env.* \
    && mkdir -p bootstrap/cache storage/app/private/invima storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data bootstrap/cache storage

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD wget -q -O /dev/null http://127.0.0.1:8080/up || exit 1

ENTRYPOINT ["arrancar"]
CMD ["web"]
