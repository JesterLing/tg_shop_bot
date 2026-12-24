#!/bin/sh
set -eu

cd /etc/nginx/shop
envsubst '${DOMAIN}' < http.conf > /etc/nginx/conf.d/default.conf

# Serve HTTP-01 before the first certificate exists. Certbot rotates the live symlink.
cert="/etc/letsencrypt/live/$DOMAIN/fullchain.pem"
https=/etc/nginx/conf.d/https.conf
current=$(readlink "$cert" || true)
if [ -n "$current" ]; then
    envsubst '${DOMAIN}' < nginx.conf > "$https"
else
    rm -f "$https"
fi

(
    while sleep 30; do
        next=$(readlink "$cert" || true)
        if [ -n "$next" ] && [ "$next" != "$current" ]; then
            envsubst '${DOMAIN}' < nginx.conf > "$https"
            if nginx -t && nginx -s reload; then
                current=$next
            fi
        fi
    done
) &
exec nginx -g 'daemon off;'
