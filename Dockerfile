# Production images for the Cirvo API. FrankenPHP (Caddy + PHP 8.3) serves public/.
#
#   target "app"    – the API alone. deploy/docker-compose.yml runs it as app, queue, scheduler and Reverb
#                     next to the world server, Postgres and Redis (one server, see DEPLOY.md).
#   target "render" – the API plus the world server, queue and scheduler in one container, for a single
#                     free Render web service with a Neon database (see DEPLOY-RENDER.md). Default target.

# ---------------------------------------------------------------- world server (render target only)
FROM node:24-bookworm-slim AS world
WORKDIR /world
# The source of the world repository's main branch. A remote ADD is checked on every build, so a new
# commit there is picked up by the next build (Render: Manual Deploy).
ADD https://codeload.github.com/ElhamSamir151196/Cirvo-World-Server/tar.gz/refs/heads/main /tmp/world.tar.gz
RUN tar -xzf /tmp/world.tar.gz --strip-components=1 \
    && npm ci \
    && npm run build \
    && npm prune --omit=dev

# ---------------------------------------------------------------- API
FROM dunglas/frankenphp:1-php8.3 AS app

RUN install-php-extensions pdo_pgsql redis intl bcmath pcntl zip opcache

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Dependencies first, so code changes do not reinstall them.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY . .
RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/private \
    && chown -R www-data:www-data storage bootstrap/cache

COPY deploy/php.ini $PHP_INI_DIR/conf.d/zz-cirvo.ini
COPY deploy/entrypoint.sh /usr/local/bin/cirvo-entrypoint
RUN chmod +x /usr/local/bin/cirvo-entrypoint

# Plain HTTP inside the network; the edge Caddy (deploy/Caddyfile) terminates HTTPS.
ENV SERVER_NAME=":80"
EXPOSE 80

ENTRYPOINT ["cirvo-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]

# ---------------------------------------------------------------- render: API + world in one container
FROM app AS render

COPY --from=world /usr/local/bin/node /usr/local/bin/node
COPY --from=world /world/dist /world/dist
COPY --from=world /world/node_modules /world/node_modules
COPY --from=world /world/package.json /world/package.json

COPY deploy/render/Caddyfile /etc/caddy/Caddyfile.render
COPY deploy/render/start.sh /usr/local/bin/cirvo-render
RUN chmod +x /usr/local/bin/cirvo-render

ENTRYPOINT []
CMD ["cirvo-render"]
