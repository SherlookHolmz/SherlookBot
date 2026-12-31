#!/bin/sh
set -eu
if [ "${1:-}" = "apache2-foreground" ]; then
    cp -a /opt/sherlock-vpnbot/Default/. /var/www/html/vpnbot/Default/
    cp -a /opt/sherlock-vpnbot/update/. /var/www/html/vpnbot/update/
    cp -a /opt/sherlock-vpnbot/index.php /var/www/html/vpnbot/index.php
    if [ -n "${TRUSTED_PROXY_CIDR:-}" ]; then
        case "$TRUSTED_PROXY_CIDR" in
            *[!0-9a-fA-F:./]*) echo "Invalid TRUSTED_PROXY_CIDR" >&2; exit 1 ;;
        esac
        printf 'RemoteIPHeader X-Forwarded-For\nRemoteIPTrustedProxy %s\n' "$TRUSTED_PROXY_CIDR" > /etc/apache2/conf-enabled/sherlock-proxy.conf
    fi
    php /var/www/html/docker/init.php
fi
exec docker-php-entrypoint "$@"
