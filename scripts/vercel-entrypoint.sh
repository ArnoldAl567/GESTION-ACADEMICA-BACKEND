#!/bin/sh
set -eu
mkdir -p /tmp/academic-storage/app/private /tmp/academic-storage/framework/cache/data /tmp/academic-storage/framework/views /tmp/academic-storage/framework/sessions /tmp/academic-storage/logs
chown -R www-data:www-data /tmp/academic-storage
exec docker-php-entrypoint "$@"
