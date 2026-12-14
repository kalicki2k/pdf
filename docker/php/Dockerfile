ARG PHP_VERSION=8.4
FROM php:${PHP_VERSION}-cli-alpine

ARG APP_UID=1000
ARG APP_GID=1000

RUN apk add --no-cache unzip

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

COPY docker/php/conf.d/99-dev.ini /usr/local/etc/php/conf.d/99-dev.ini

RUN addgroup -g "${APP_GID}" app && adduser -D -u "${APP_UID}" -G app app

WORKDIR /app

USER app
