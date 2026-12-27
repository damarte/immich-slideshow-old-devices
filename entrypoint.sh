#!/usr/bin/env bash
set -u

if [ -z "${MANAGEMENT_USER:-}" ] && [ -z "${MANAGEMENT_PASSWORD:-}" ]; then
    echo "WARNING: Management authentication is disabled: MANAGEMENT_USER and MANAGEMENT_PASSWORD are not set." >&2
elif [ -z "${MANAGEMENT_USER:-}" ] || [ -z "${MANAGEMENT_PASSWORD:-}" ]; then
    echo "WARNING: Management authentication is misconfigured: set both MANAGEMENT_USER and MANAGEMENT_PASSWORD." >&2
fi

if [ "$(id -u)" = "0" ] && command -v su >/dev/null 2>&1 \
    && ! su -s /bin/sh www-data -c 'test -w /var/www/html' >/dev/null 2>&1; then
    echo "WARNING: /var/www/html is not writable by www-data; saving settings from the management UI will fail. With the development docker-compose bind mount, make ./public writable by www-data (see README) or use docker-compose.prod.yml." >&2
fi

nginx -g 'daemon off;' &
nginx_pid=$!

php-fpm -F &
php_fpm_pid=$!

shutdown() {
    trap - TERM INT
    kill -TERM "$nginx_pid" "$php_fpm_pid" 2>/dev/null || true
    wait "$nginx_pid" "$php_fpm_pid" 2>/dev/null || true
}

trap 'shutdown; exit 0' TERM INT

# Keep both processes supervised: if either one exits, stop the other and let
# Docker restart the container based on the exit status.
wait -n "$nginx_pid" "$php_fpm_pid"
status=$?

shutdown
exit "$status"
