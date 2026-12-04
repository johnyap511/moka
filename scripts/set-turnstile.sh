#!/bin/bash
# Switch the "I am human" box (Cloudflare Turnstile) on or off for sign-in, register,
# forgot password and the refund form.
#
#   on :  printf '%s\n%s\n' SITE_KEY SECRET_KEY | sudo bash scripts/set-turnstile.sh
#   off:  sudo bash scripts/set-turnstile.sh off
#
# The keys come in on standard input so they never appear in a command line or a log.
# The secret is checked with Cloudflare before it is saved: a wrong secret would refuse
# every sign-in. The settings file as it was is copied to the backups folder first.
set -euo pipefail
ENV_FILE="${MOKA_ENV:-/var/www/moka/.env}"
BACKUPS="${MOKA_BACKUPS:-/var/backups/moka}"
[ -f "$ENV_FILE" ] || { echo "STOPPED: settings file not found. Nothing changed."; exit 1; }

write_env() {   # $1 = lines to add (may be empty); keeps the file's owner and permissions
    local tmp; tmp=$(mktemp); chmod 600 "$tmp"
    grep -v -E '^MOKA_TURNSTILE_(SITE|SECRET)=' "$ENV_FILE" > "$tmp" || true
    [ -n "$(tail -c1 "$tmp")" ] && echo >> "$tmp"
    [ -n "$1" ] && printf '%s\n' "$1" >> "$tmp"
    if [ -d "$BACKUPS" ]; then cp -p "$ENV_FILE" "$BACKUPS/env-before-turnstile-$(date +%Y%m%d-%H%M%S)"; fi
    cat "$tmp" > "$ENV_FILE"; rm -f "$tmp"
}

if [ "${1:-}" = "off" ]; then
    write_env ""
    echo "OFF: the box is switched off. Forms work as before."
    exit 0
fi

read -r SITE || true
read -r SECRET || true
PREFIX='0x'; [ -n "${MOKA_ENV:-}" ] && PREFIX='[0-9]x'   # Cloudflare's test keys (1x, 2x, 3x) only in a test
[[ "$SITE" =~ ^${PREFIX}[A-Za-z0-9_-]{15,}$ ]] || { echo "STOPPED: the site key does not look right. Nothing changed."; exit 1; }
[[ "$SECRET" =~ ^${PREFIX}[A-Za-z0-9_-]{20,}$ ]] || { echo "STOPPED: the secret key does not look right. Nothing changed."; exit 1; }
[ "$SITE" != "$SECRET" ] || { echo "STOPPED: the same key was pasted twice. Nothing changed."; exit 1; }

REPLY_JSON=$(curl -s -m 10 --data-urlencode "secret=$SECRET" --data-urlencode "response=check" https://challenges.cloudflare.com/turnstile/v0/siteverify || true)
if echo "$REPLY_JSON" | grep -q 'invalid-input-secret'; then echo "STOPPED: Cloudflare does not recognise this secret key. Nothing changed."; exit 1; fi
if ! echo "$REPLY_JSON" | grep -q '"success"'; then echo "STOPPED: could not reach Cloudflare to check the secret. Nothing changed."; exit 1; fi

write_env "MOKA_TURNSTILE_SITE=$SITE
MOKA_TURNSTILE_SECRET=$SECRET"
echo "ON: the box is switched on."
