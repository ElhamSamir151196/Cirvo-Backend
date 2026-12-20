#!/bin/sh
# Creates the production .env from .env.production.example with fresh random secrets.
# Usage (from the backend folder): sh deploy/init-env.sh cirvo-api.duckdns.org cirvo-world.duckdns.org https://cirvo-puce.vercel.app
set -eu

API_DOMAIN="${1:?api domain, e.g. cirvo-api.duckdns.org}"
WORLD_DOMAIN="${2:?world domain, e.g. cirvo-world.duckdns.org}"
FRONTEND_URL="${3:?frontend url, e.g. https://cirvo-puce.vercel.app}"

cd "$(dirname "$0")/.."

if [ -e .env ]; then
  echo ".env already exists; nothing changed. Delete it first to start again." >&2
  exit 1
fi

hex() { openssl rand -hex 32; }

cp .env.production.example .env
chmod 600 .env

# Every placeholder gets its own random value.
while grep -q "__GENERATE_HEX__" .env; do sed -i "0,/__GENERATE_HEX__/s//$(hex)/" .env; done
sed -i "s|__GENERATE_APP_KEY__|base64:$(openssl rand -base64 32)|" .env
sed -i "s|__GENERATE_ID__|$(od -An -N3 -tu4 /dev/urandom | tr -d ' ')|" .env
sed -i "s|__GENERATE_KEY__|$(openssl rand -hex 16)|" .env
sed -i "s|__API_DOMAIN__|$API_DOMAIN|g; s|__WORLD_DOMAIN__|$WORLD_DOMAIN|g; s|__FRONTEND_URL__|$FRONTEND_URL|g" .env

# docker compose reads deploy/.env for ${...} values: point it at the same file.
ln -sf ../.env deploy/.env

echo "Created .env (secrets generated). Now fill in Gmail, Contact inbox, super admin and LiveKit: nano .env"
