#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
command -v docker >/dev/null || { echo "Install Docker and Docker Compose first." >&2; exit 1; }
docker compose version >/dev/null
if [[ ! -f .env ]]; then
    bash setup.sh
fi
docker compose config --quiet
docker compose up -d --build
echo "Started. Configure HTTPS reverse proxy and register the Telegram webhook as described in README.md."
