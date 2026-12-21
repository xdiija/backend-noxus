#!/usr/bin/env bash
#
# share-ngrok.sh — expose the local Noxus stack through a single ngrok tunnel.
#
# Only the Quasar dev server (8080) is tunneled; it proxies /api to Laravel
# (8989) and /<bucket> to MinIO (9000), so everything the visitor's browser
# fetches is same-origin. See docs/playbooks/expose-with-ngrok.md.
#
#   ./scripts/share-ngrok.sh up      # patch .env for the live tunnel + verify
#   ./scripts/share-ngrok.sh status  # show what is configured/running
#   ./scripts/share-ngrok.sh down    # restore .env (run when the demo is over)
#
# This script does NOT start docker, the dev server or ngrok — start those
# first (the playbook lists the three commands), then run `up`.

set -euo pipefail

cd "$(dirname "$0")/.."

ENV_FILE=.env
BACKUP_FILE=.env.backup
FRONT_PORT=8080
BACK_PORT=8989
MINIO_PORT=9000
NGROK_API=http://localhost:4040/api/tunnels

red()   { printf '\033[31m%s\033[0m\n' "$*"; }
green() { printf '\033[32m%s\033[0m\n' "$*"; }
warn()  { printf '\033[33m%s\033[0m\n' "$*"; }
bold()  { printf '\033[1m%s\033[0m\n' "$*"; }

env_value() { grep -E "^$1=" "$ENV_FILE" | tail -1 | cut -d= -f2-; }

set_env() { # set_env KEY VALUE
    if grep -qE "^$1=" "$ENV_FILE"; then
        sed -i -E "s|^$1=.*|$1=$2|" "$ENV_FILE"
    else
        printf '%s=%s\n' "$1" "$2" >>"$ENV_FILE"
    fi
}

listening() { ss -ltn | grep -qE "[:.]$1\b"; }

# Public https URL of the tunnel pointing at the frontend port, or empty.
# TUNNEL_URL overrides the lookup — used to rehearse the whole flow against
# http://localhost:8080 without opening a tunnel.
tunnel_url() {
    if [[ -n ${TUNNEL_URL:-} ]]; then echo "$TUNNEL_URL"; return; fi
    curl -s --max-time 3 "$NGROK_API" 2>/dev/null | python3 -c "
import json, sys
try:
    tunnels = json.load(sys.stdin)['tunnels']
except Exception:
    sys.exit(0)
for t in tunnels:
    if t['proto'] == 'https' and '$FRONT_PORT' in t['config']['addr']:
        print(t['public_url']); break
" || true
}

# probe LABEL EXPECTED_CODES URL [curl args...]
# `Accept: application/json` matters: without it Laravel answers an unauthenticated
# API call with a 302 to the login route instead of a 401.
probe() {
    local label=$1 expected=$2 url=$3
    shift 3
    local code accept=${ACCEPT:-application/json}
    code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 15 \
        -H "Accept: $accept" -H 'ngrok-skip-browser-warning: true' \
        "$@" "$url" || echo 000)
    if [[ " $expected " == *" $code "* ]]; then
        green "  ok   $label → $code"
    else
        red   "  FAIL $label → $code (expected one of: $expected)"
        FAILED=1
    fi
}

# End-to-end check of the fragile part: a real presigned MinIO URL, signed for
# the tunnel host, fetched back through the tunnel. Uses the s3_public disk, so
# it reads whatever AWS_ENDPOINT_PUBLIC was just written.
probe_presigned_object() {
    local key=share-ngrok-probe.txt presigned
    presigned=$(docker compose exec -T app php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Storage::disk("s3")->put("'"$key"'", "ok");
echo Illuminate\Support\Facades\Storage::disk("s3_public")->temporaryUrl("'"$key"'", now()->addMinutes(5));
' 2>/dev/null | tr -d '\r')

    if [[ $presigned != http* ]]; then
        warn "  skip presigned object probe (could not reach the app container)"
        return
    fi
    probe "tunnel presigned MinIO object (photos)" "200" "$presigned"
    docker compose exec -T app php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Storage::disk("s3")->delete("'"$key"'");
' >/dev/null 2>&1 || true
}

preflight() {
    command -v ngrok >/dev/null || { red "ngrok is not installed."; exit 1; }
    if ! grep -q authtoken "${NGROK_CONFIG:-$HOME/.config/ngrok/ngrok.yml}" 2>/dev/null; then
        warn "No authtoken in the ngrok config — run: ngrok config add-authtoken <token>"
    fi
    listening "$BACK_PORT"  || warn "Nothing on $BACK_PORT — start the backend: docker compose up -d"
    listening "$MINIO_PORT" || warn "Nothing on $MINIO_PORT — MinIO is down, photos will not load"
    listening "$FRONT_PORT" || warn "Nothing on $FRONT_PORT — start the frontend: (cd ../frontend-noxus && npm run dev)"
}

cmd_up() {
    preflight

    local url
    url=$(tunnel_url)
    if [[ -z $url ]]; then
        red "No ngrok https tunnel found for port $FRONT_PORT."
        echo "Start one in another terminal, then re-run this script:"
        echo "    ngrok http $FRONT_PORT"
        echo "Only the frontend port is ever tunneled — never the backend."
        exit 1
    fi

    if [[ -e $BACKUP_FILE ]]; then
        warn "$BACKUP_FILE already exists — reusing it as the restore point."
    else
        cp "$ENV_FILE" "$BACKUP_FILE"
        echo "Saved current .env to $BACKUP_FILE"
    fi

    # Presigned MinIO URLs must be signed for the tunnel host, or the browser
    # would be sent to http://localhost:9000 — i.e. the visitor's own machine.
    set_env AWS_ENDPOINT_PUBLIC "$url"
    # Debug pages leak paths and env vars to whoever holds the link.
    set_env APP_DEBUG false
    # Config is not cached in this setup, so .env is picked up on the next request.

    bold "Patched .env:"
    echo "  AWS_ENDPOINT_PUBLIC=$(env_value AWS_ENDPOINT_PUBLIC)"
    echo "  APP_DEBUG=$(env_value APP_DEBUG)"

    local bucket
    bucket=$(env_value AWS_BUCKET)

    FAILED=0
    bold "Verifying, layer by layer:"
    probe "backend direct   (401 = Laravel up)"  "401" "http://localhost:$BACK_PORT/api/users"
    probe "dev server proxy (401 via /api)"      "401" "http://localhost:$FRONT_PORT/api/users"
    probe "minio proxy      (403 = MinIO up)"    "403" "http://localhost:$FRONT_PORT/$bucket/"
    probe "tunnel GET /api"                      "401" "$url/api/users"
    probe "tunnel POST /api/auth/login"          "401 422" "$url/api/auth/login" \
        -X POST -H 'Content-Type: application/json' -d '{"email":"probe@example.com","password":"wrong"}'
    ACCEPT='text/html' probe "tunnel GET / (SPA)" "200" "$url/"
    probe "tunnel MinIO path      (403 = reached)" "403" "$url/$bucket/"
    probe_presigned_object

    echo
    if [[ $FAILED -eq 0 ]]; then
        green "All layers answered as expected."
    else
        red "Some layers failed — fix those before sharing the link."
    fi

    bold "Share this link:"
    echo "  $url"
    echo
    echo "First visit shows ngrok's warning page: the visitor must click \"Visit Site\""
    echo "once, otherwise the first fetch gets HTML instead of JSON."
    echo "Restrict access with:  ngrok http $FRONT_PORT --basic-auth \"user:senha\""
    echo "When the demo is over: Ctrl+C on ngrok, then ./scripts/share-ngrok.sh down"
}

cmd_down() {
    if [[ ! -e $BACKUP_FILE ]]; then
        warn "No $BACKUP_FILE to restore — .env left untouched."
        exit 0
    fi
    mv "$BACKUP_FILE" "$ENV_FILE"
    green "Restored .env from $BACKUP_FILE"
    echo "  AWS_ENDPOINT_PUBLIC=$(env_value AWS_ENDPOINT_PUBLIC)"
    echo "  APP_DEBUG=$(env_value APP_DEBUG)"
    if [[ -n $(tunnel_url) ]]; then
        warn "An ngrok tunnel is still running — Ctrl+C it so the app stops being public."
    fi
}

cmd_status() {
    bold "Ports:"
    for p in "$BACK_PORT" "$FRONT_PORT" "$MINIO_PORT"; do
        if listening "$p"; then green "  $p listening"; else warn "  $p down"; fi
    done
    bold ".env:"
    echo "  AWS_ENDPOINT_PUBLIC=$(env_value AWS_ENDPOINT_PUBLIC)"
    echo "  APP_DEBUG=$(env_value APP_DEBUG)"
    [[ -e $BACKUP_FILE ]] && warn "  $BACKUP_FILE present — .env is in 'shared' state"
    bold "Tunnel:"
    local url
    url=$(tunnel_url)
    if [[ -n $url ]]; then green "  $url"; else echo "  none"; fi
}

case "${1:-up}" in
    up)     cmd_up ;;
    down|restore) cmd_down ;;
    status) cmd_status ;;
    *)      echo "usage: $0 [up|status|down]" >&2; exit 2 ;;
esac
