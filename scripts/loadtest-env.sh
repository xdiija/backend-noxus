#!/usr/bin/env bash
#
# loadtest-env.sh — liga/desliga o ambiente usado nos testes de carga (k6).
#
#   ./scripts/loadtest-env.sh up       # .env sem debug/limite + massa de dados + caches + verificação
#   ./scripts/loadtest-env.sh status   # mostra o que está configurado
#   ./scripts/loadtest-env.sh down     # restaura o .env de desenvolvimento e limpa os caches
#
# O que o `up` faz (e por quê) está em docs/testes/ambiente-de-carga.md.
# Pré-requisito: containers no ar (docker compose up -d) e banco com o
# DatabaseSeeder já aplicado.
#
# IMPORTANTE: com o ambiente ligado a config fica em cache e os testes do
# PHPUnit se recusam a rodar (protegem o banco de dev). Rode `down` antes.

set -euo pipefail

cd "$(dirname "$0")/.."

ENV_FILE=.env
BACKUP_FILE=.env.loadtest-backup
# NÃO usar "production": com APP_ENV=X o Laravel carrega .env.X se existir, e o
# .env.production do projeto aponta para o banco/Redis de produção.
LOADTEST_APP_ENV=loadtest
API=http://localhost:8989/api
LOADTEST_EMAIL=${LOADTEST_EMAIL:-k6@noxus.local}
LOADTEST_PASSWORD=${LOADTEST_PASSWORD:-k6-carga-123}
LOADTEST_ANIMALS=${LOADTEST_ANIMALS:-2000}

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

artisan() { docker compose exec -T app php artisan "$@"; }

# Mesmo caminho que o k6 usa: login, JWT lido do cookie `token`.
login_token() {
    curl -s -D - -o /dev/null --max-time 15 -X POST "$API/auth/login" \
        -H 'Content-Type: application/json' \
        -d "{\"email\":\"$LOADTEST_EMAIL\",\"password\":\"$LOADTEST_PASSWORD\"}" |
        grep -i '^set-cookie: token=' | sed -E 's/^[Ss]et-[Cc]ookie: token=([^;]+).*/\1/'
}

check() { # check LABEL CONDITION_RESULT(0/1) DETAIL
    if [ "$2" = 0 ]; then green "  ✔ $1"; else red "  ✘ $1 — $3"; FAILED=1; fi
}

verify() {
    bold "Verificando a API em $API…"
    FAILED=0

    local token
    token=$(login_token || true)
    check "login do usuário de carga ($LOADTEST_EMAIL)" "$([ -n "$token" ] && echo 0 || echo 1)" \
        "sem cookie token; o LoadTestSeeder rodou?"
    [ -z "$token" ] && return 1

    local headers body total
    headers=$(curl -s -D - -o /tmp/loadtest-body.$$ --max-time 15 "$API/animals?per_page=1" \
        -H "Authorization: Bearer $token")
    body=$(cat /tmp/loadtest-body.$$); rm -f /tmp/loadtest-body.$$
    total=$(printf '%s' "$body" | python3 -c 'import sys,json;print(json.load(sys.stdin)["meta"]["total"])' 2>/dev/null || echo "?")

    check "GET /animals responde 200" "$(printf '%s' "$headers" | head -1 | grep -q ' 200' && echo 0 || echo 1)" \
        "$(printf '%s' "$headers" | head -1)"
    check "massa de dados: $total animais (esperado ≥ $LOADTEST_ANIMALS)" \
        "$([ "$total" != "?" ] && [ "$total" -ge "$LOADTEST_ANIMALS" ] && echo 0 || echo 1)" "rode o LoadTestSeeder"
    check "rate limit desligado (sem cabeçalho X-RateLimit-Limit)" \
        "$(printf '%s' "$headers" | grep -qi '^x-ratelimit-limit' && echo 1 || echo 0)" "API_RATE_LIMIT não é 0 na config"

    local notfound
    notfound=$(curl -s --max-time 15 "$API/animals/0" -H "Authorization: Bearer $token")
    check "APP_DEBUG desligado (404 sem stack trace)" \
        "$(printf '%s' "$notfound" | grep -q '"exception"' && echo 1 || echo 0)" "a resposta ainda expõe a exceção"

    [ "$FAILED" = 0 ] && green "Ambiente de carga pronto." || { red "Há verificações falhando."; return 1; }
}

cmd_up() {
    [ -f "$ENV_FILE" ] || { red "$ENV_FILE não encontrado."; exit 1; }
    if [ -f ".env.$LOADTEST_APP_ENV" ]; then
        red ".env.$LOADTEST_APP_ENV existe e seria carregado pelo Laravel no lugar do .env — abortando."
        exit 1
    fi

    if [ -f "$BACKUP_FILE" ]; then
        warn "Já ligado ($BACKUP_FILE existe). Reaplicando massa de dados e caches."
    else
        cp "$ENV_FILE" "$BACKUP_FILE"
        green "Backup do .env de desenvolvimento: $BACKUP_FILE"
    fi

    # A massa é gerada antes do config:cache: o seeder lê LOADTEST_* via env().
    bold "Gerando a massa de dados ($LOADTEST_ANIMALS animais)…"
    artisan config:clear >/dev/null
    docker compose exec -T \
        -e LOADTEST_ANIMALS="$LOADTEST_ANIMALS" \
        -e LOADTEST_EMAIL="$LOADTEST_EMAIL" \
        -e LOADTEST_PASSWORD="$LOADTEST_PASSWORD" \
        app php artisan db:seed --class=LoadTestSeeder --force

    bold "Aplicando configuração de carga no .env (sem debug, sem rate limit)…"
    set_env APP_ENV "$LOADTEST_APP_ENV"
    set_env APP_DEBUG false
    set_env LOG_LEVEL warning
    set_env API_RATE_LIMIT 0

    bold "Gerando caches de config/rotas/eventos…"
    artisan config:cache >/dev/null
    artisan route:cache >/dev/null
    artisan event:cache >/dev/null

    # Defesa extra: o cache tem de apontar para o MESMO banco do .env.
    local cached_host
    cached_host=$(docker compose exec -T app php -r \
        'echo (require "bootstrap/cache/config.php")["database"]["connections"]["mysql"]["host"];')
    if [ "$cached_host" != "$(env_value DB_HOST)" ]; then
        red "Config em cache aponta para outro banco ('$cached_host' ≠ '$(env_value DB_HOST)') — desfazendo."
        cmd_down
        exit 1
    fi
    green "  ✔ config em cache usa o banco do .env ($cached_host)"

    verify
    echo
    warn "Lembrete: rode './scripts/loadtest-env.sh down' ao terminar (os testes do PHPUnit ficam bloqueados enquanto isso)."
}

cmd_down() {
    if [ -f "$BACKUP_FILE" ]; then
        mv "$BACKUP_FILE" "$ENV_FILE"
        green ".env de desenvolvimento restaurado."
    else
        warn "Nenhum backup ($BACKUP_FILE) — o .env não foi alterado."
    fi

    artisan optimize:clear >/dev/null
    artisan event:clear >/dev/null
    green "Caches de config/rotas/eventos limpos."
    cmd_status
}

cmd_status() {
    bold "Ambiente atual (.env):"
    for key in APP_ENV APP_DEBUG LOG_LEVEL API_RATE_LIMIT; do
        printf '  %-15s %s\n' "$key" "$(env_value "$key" || echo '(não definido)')"
    done
    if [ -f "$BACKUP_FILE" ]; then warn "  ambiente de carga LIGADO ($BACKUP_FILE existe)"; else echo "  ambiente de carga desligado"; fi
    if docker compose exec -T app test -f bootstrap/cache/config.php; then
        warn "  config em cache (testes do PHPUnit bloqueados)"
    else
        echo "  config sem cache"
    fi
}

case "${1:-}" in
    up) cmd_up ;;
    down) cmd_down ;;
    status) cmd_status ;;
    verify) verify ;;
    *) echo "uso: $0 {up|status|verify|down}"; exit 1 ;;
esac
