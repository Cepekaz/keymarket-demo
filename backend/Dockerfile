# Production image for the API: PHP 8.4 + Apache, built and run by Render.
#
# Stage 1 installs the PHP libraries with Composer; stage 2 is the small runtime
# image that only contains PHP, Apache, our code and those libraries.

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative

FROM php:8.4-apache

# PHP extensions: PostgreSQL driver, intl (text normalization for search), opcache (speed).
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql intl opcache

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/mpm.conf /etc/apache2/conf-enabled/zz-mpm.conf

# Render tells the app which port to listen on through $PORT.
ENV PORT=8080 APP_ENV=prod APP_DEBUG=0
RUN sed -i 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf \
    && a2enmod rewrite headers

WORKDIR /var/www/app
COPY --from=vendor /app ./
RUN php bin/console cache:warmup \
    && chown -R www-data:www-data var

COPY docker/start.sh /usr/local/bin/start
RUN chmod +x /usr/local/bin/start

EXPOSE 8080
CMD ["start"]
