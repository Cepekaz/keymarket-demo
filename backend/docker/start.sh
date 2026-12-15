#!/bin/sh
# Container start: bring the database schema up to date, load demo data into an
# empty database (does nothing when data exists), then start the web server.
set -e

php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
php bin/console app:seed --no-interaction

# The two commands above ran as root and may have written cache files; Apache's
# PHP workers run as www-data and must be able to write there too.
chown -R www-data:www-data var

exec apache2-foreground
