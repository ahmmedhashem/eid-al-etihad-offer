#!/usr/bin/env bash
# Serves the landing page at https://alrasikhoon.ae/final-year-offers (the dashboard stays on the
# subdomain). Run on the server as root, after deploy.sh has brought in the matching code:
#
#   bash /home/alrasikhoon/eid-al-etihad-offer/setup-public-url.sh            # step 1: turn the new address on
#   bash /home/alrasikhoon/eid-al-etihad-offer/setup-public-url.sh --redirect # step 2: send the old address there (301)
#   bash /home/alrasikhoon/eid-al-etihad-offer/setup-public-url.sh --undo     # take it all back
#
# What it does: adds an nginx rule to alrasikhoon.ae that passes /final-year-offers to this app,
# with a secret header so the app knows the request came through that rule, and sets the matching
# LANDING_* values in .env. Running it again is safe; the secret is kept.
set -euo pipefail

MAIN_DOMAIN=alrasikhoon.ae
PUBLIC_PATH=/final-year-offers
APP=$(cd "$(dirname "$0")" && pwd)
U=$(stat -c %U "$APP")
PHP=/opt/cpanel/ea-php83/root/usr/bin/php
ENV_FILE=$APP/.env
as_user() { sudo -u "$U" bash -c "cd $APP && $*"; }

APP_HOST=$(grep -E '^APP_URL=' "$ENV_FILE" | head -1 | sed -E 's#^APP_URL=["]?https?://([^/"]+).*#\1#' || true)
case "$APP_HOST" in *.*) ;; *) APP_HOST=eid-al-etihad-offer.alrasikhoon.ae ;; esac
OWNER=$(/scripts/whoowns "$MAIN_DOMAIN" 2>/dev/null || true)
[ -n "$OWNER" ] || { echo "!! Could not find the cPanel account that owns $MAIN_DOMAIN" >&2; exit 1; }
NGINX_DIR=/etc/nginx/conf.d/users/$OWNER/$MAIN_DOMAIN
NGINX_CONF=$NGINX_DIR/landing-final-year-offers.conf

set_env() { # set_env KEY VALUE  (replace the line, or add it)
    if grep -qE "^$1=" "$ENV_FILE"; then
        as_user "sed -i 's#^$1=.*#$1=$2#' .env"
    else
        as_user "printf '\n%s=%s\n' '$1' '$2' >> .env"
    fi
}

if [ "${1:-}" = "--undo" ]; then
    rm -f "$NGINX_CONF"
    nginx -t && systemctl reload nginx
    set_env LANDING_PUBLIC_URL ""
    set_env LANDING_REDIRECT false
    as_user "$PHP artisan optimize"
    echo "Undone: the page is back on https://$APP_HOST only."
    exit 0
fi

if [ "${1:-}" = "--redirect" ]; then
    set_env LANDING_REDIRECT true
    as_user "$PHP artisan optimize"
    echo "Old address now redirects:"
    curl -s -o /dev/null -w "  https://$APP_HOST/?utm_source=check -> %{http_code} %{redirect_url}\n" "https://$APP_HOST/?utm_source=check"
    exit 0
fi

# Keep an existing secret so the nginx rule and .env always match.
KEY=$(grep -E '^LANDING_PROXY_KEY=' "$ENV_FILE" | head -1 | cut -d= -f2- | tr -d '"' || true)
[ -n "$KEY" ] || KEY=$(openssl rand -hex 24)

mkdir -p "$NGINX_DIR"
cat > "$NGINX_CONF" <<NGINX
# Landing page at https://$MAIN_DOMAIN$PUBLIC_PATH, served by the app on $APP_HOST
# (written by $APP/setup-public-url.sh).
location = $PUBLIC_PATH {
    proxy_pass https://$APP_HOST/;
    include $NGINX_DIR/landing-final-year-offers.proxy;
}
location ^~ $PUBLIC_PATH/ {
    proxy_pass https://$APP_HOST/;
    include $NGINX_DIR/landing-final-year-offers.proxy;
}
NGINX
cat > "$NGINX_DIR/landing-final-year-offers.proxy" <<NGINX
proxy_set_header Host $APP_HOST;
proxy_set_header X-LP-Proxy-Key "$KEY";
proxy_set_header X-LP-Client-IP \$remote_addr;
proxy_set_header X-Forwarded-For \$remote_addr;
proxy_set_header X-Forwarded-Proto https;
proxy_ssl_server_name on;
proxy_ssl_name $APP_HOST;
proxy_http_version 1.1;
proxy_set_header Connection "";
proxy_read_timeout 60s;
client_max_body_size 2m;
NGINX
chmod 640 "$NGINX_CONF" "$NGINX_DIR/landing-final-year-offers.proxy"

set_env LANDING_PUBLIC_URL "https://$MAIN_DOMAIN$PUBLIC_PATH"
set_env LANDING_PROXY_KEY "$KEY"
grep -qE '^LANDING_REDIRECT=' "$ENV_FILE" || set_env LANDING_REDIRECT false
as_user "$PHP artisan optimize"

if ! nginx -t; then
    echo "!! nginx rejected the rule; removing it so the main site is not affected." >&2
    rm -f "$NGINX_CONF" "$NGINX_DIR/landing-final-year-offers.proxy"
    exit 1
fi
systemctl reload nginx
sleep 1
if ! nginx -T 2>/dev/null | grep -q "landing-final-year-offers.conf"; then
    echo "!! nginx does not load $NGINX_DIR for $MAIN_DOMAIN. Send Claude the output of: ls /etc/nginx/conf.d/users/$OWNER/" >&2
    exit 1
fi

echo
echo "Checks:"
for url in "https://$MAIN_DOMAIN$PUBLIC_PATH" "https://$MAIN_DOMAIN$PUBLIC_PATH/en" "https://$MAIN_DOMAIN$PUBLIC_PATH/dashboard" "https://$MAIN_DOMAIN/"; do
    curl -s -o /dev/null -w "  %{http_code}  $url\n" "$url"
done
echo "Expected: 200, 200, 404 (dashboard is not reachable there), 200 (main site unchanged)."
echo "Open https://$MAIN_DOMAIN$PUBLIC_PATH in your browser. When it looks right, run this script with --redirect."
