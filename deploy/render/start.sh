#!/bin/sh
# Starts everything in one container (a Render or Railway web service): migrations and seeders, then the
# world server, the queue worker and the scheduler in the background, and the API in the foreground.
set -e
cd /app

export PORT="${PORT:-10000}"

# Render's generated secrets are base64 of 32 bytes: Laravel needs the "base64:" prefix for those.
case "${APP_KEY:-}" in
  base64:*) ;;
  ????????????????????????????????????????????=) export APP_KEY="base64:$APP_KEY" ;;
esac

# Addresses: Render sets RENDER_EXTERNAL_HOSTNAME and Railway sets RAILWAY_PUBLIC_DOMAIN.
PUBLIC_HOST="${RENDER_EXTERNAL_HOSTNAME:-${RAILWAY_PUBLIC_DOMAIN:-}}"
if [ -n "$PUBLIC_HOST" ]; then
  export APP_URL="${APP_URL:-https://$PUBLIC_HOST}"
  export WORLD_URL="${WORLD_URL:-wss://$PUBLIC_HOST/world}"
else
  export APP_URL="${APP_URL:-http://localhost:$PORT}"
  export WORLD_URL="${WORLD_URL:-ws://localhost:$PORT/world}"
fi

# One small container: no Redis and no Reverb (clients poll for new messages).
export QUEUE_CONNECTION="${QUEUE_CONNECTION:-database}"
export CACHE_STORE="${CACHE_STORE:-database}"
export SESSION_DRIVER="${SESSION_DRIVER:-database}"
export BROADCAST_CONNECTION="${BROADCAST_CONNECTION:-log}"
export LOG_CHANNEL="${LOG_CHANNEL:-stderr}"
export TRUSTED_PROXIES="${TRUSTED_PROXIES:-*}"

php artisan optimize --no-ansi
php artisan migrate --force --no-ansi
php artisan db:seed --force --no-ansi

# Keeps a background process running: restarts it a few seconds after it stops.
keep_running() {
  while true; do
    "$@" || true
    echo "[start] '$*' stopped; restarting in 3 seconds" >&2
    sleep 3
  done
}

keep_running env -C /world PORT=8090 API_URL="http://127.0.0.1:$PORT/api/v1" \
  ALLOWED_ORIGINS="${FRONTEND_URL:-}" node dist/index.js &
keep_running php artisan queue:work --tries=3 --max-time=3600 --sleep=3 --no-ansi &
keep_running php artisan schedule:work --no-ansi &

exec frankenphp run --config /etc/caddy/Caddyfile.render
