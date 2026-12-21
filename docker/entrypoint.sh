#!/bin/sh
set -eu

# Hosting platforms may inject PORT; the process must listen on it.
PORT="${PORT:-80}"

sed -ri "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

if [ -n "${DB_HOST:-}" ]; then
    php -r 'require "config.php"; db()->exec(file_get_contents("deploy/bans.sql"));'
    php -r 'require "config.php"; db()->exec(file_get_contents("deploy/login-limits.sql"));'
    php -r 'require "config.php"; db()->exec(file_get_contents("deploy/photos.sql"));'
    php bin/upgrade-roles.php
    php bin/upgrade-homepage.php
fi
exec "$@"
