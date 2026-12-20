#!/bin/sh
# Caches config, routes and views from the container environment, then runs the given command.
set -e
cd /app
php artisan optimize --no-ansi >/dev/null
exec "$@"
