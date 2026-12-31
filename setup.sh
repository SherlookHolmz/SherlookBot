#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
if [[ -e .env ]]; then
    echo ".env already exists. Edit it directly to preserve your settings." >&2
    exit 1
fi
command -v openssl >/dev/null || { echo "Install openssl first." >&2; exit 1; }
read -r -s -p "Telegram bot token: " token; echo
read -r -p "Telegram administrator numeric ID: " admin
read -r -p "Public domain (without https://): " domain
read -r -p "Bot username (without @): " username
[[ "$token" =~ ^[0-9]+:[A-Za-z0-9_-]+$ && "$admin" =~ ^[0-9]+$ ]] || { echo "Invalid token or ID." >&2; exit 1; }
[[ "$domain" =~ ^[A-Za-z0-9][A-Za-z0-9.-]*\.[A-Za-z]{2,}$ && "$username" =~ ^[A-Za-z0-9_]+$ ]] || { echo "Invalid domain or username." >&2; exit 1; }
umask 077
{
    printf 'BOT_TOKEN=%s\nADMIN_ID=%s\nAPP_DOMAIN=%s\nBOT_USERNAME=%s\n' "$token" "$admin" "$domain" "$username"
    printf 'DB_PASSWORD=%s\nDB_ROOT_PASSWORD=%s\nPANEL_PASSWORD=%s\nHTTP_PORT=8080\n' "$(openssl rand -hex 24)" "$(openssl rand -hex 32)" "$(openssl rand -hex 24)"
} > .env
echo "Created .env. Web panel login is admin. Read PANEL_PASSWORD from .env."
