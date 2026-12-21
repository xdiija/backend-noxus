#!/usr/bin/env bash
#
# demo-crud.sh — demonstra o CRUD de Animais na API em execução, passo a passo,
# mostrando o método, a rota, o código HTTP e um trecho da resposta.
#
#   ./scripts/demo-crud.sh            # usa juliana@example.com (seed)
#   PAUSE=1 ./scripts/demo-crud.sh    # espera ENTER entre os passos (apresentação)
#
# Funciona tanto no ambiente de desenvolvimento quanto no de carga.

set -euo pipefail

API=${API:-http://localhost:8989/api}
EMAIL=${EMAIL:-juliana@example.com}
PASSWORD=${PASSWORD:-123456}
BODY=$(mktemp)
trap 'rm -f "$BODY"' EXIT

bold() { printf '\n\033[1m%s\033[0m\n' "$*"; }
pause() { if [ "${PAUSE:-0}" = 1 ]; then read -r -p "   [ENTER] " _; fi; }

# step "descrição" EXPECTED METHOD PATH [curl args...]
step() {
    local label=$1 expected=$2 method=$3 path=$4
    shift 4
    bold "$label"
    local code
    code=$(curl -s -o "$BODY" -w '%{http_code}' -X "$method" "$API$path" "$@")
    local mark='✔'
    [ "$code" = "$expected" ] || mark="✘ (esperado $expected)"
    printf '   %-6s %-28s → HTTP %s %s\n' "$method" "$path" "$code" "$mark"
    if [ -s "$BODY" ]; then
        python3 -c 'import json,sys
try:
    d=json.load(open(sys.argv[1]))
except Exception:
    sys.exit()
s=json.dumps(d, ensure_ascii=False)
print("   " + (s[:220] + "…" if len(s) > 220 else s))' "$BODY"
    fi
    pause
}

bold "Login como $EMAIL (o JWT vem no cookie HttpOnly 'token')"
TOKEN=$(curl -s -D - -o /dev/null -X POST "$API/auth/login" -H 'Content-Type: application/json' \
    -d "{\"email\":\"$EMAIL\",\"password\":\"$PASSWORD\"}" |
    grep -i '^set-cookie: token=' | sed -E 's/^[Ss]et-[Cc]ookie: token=([^;]+).*/\1/')
[ -n "$TOKEN" ] || { echo "   login falhou — a API está no ar? (docker compose up -d)"; exit 1; }
echo "   token: ${TOKEN:0:25}…"
pause

AUTH=(-H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json')

# Ids válidos de espécie/porte/status para o cadastro.
read -r SPECIES SIZE STATUS STATUS2 < <(curl -s "$API/animals/form-options" "${AUTH[@]}" | python3 -c '
import json,sys; d=json.load(sys.stdin)["data"]
print(d["species"][0]["id"], d["sizes"][0]["id"], d["statuses"][0]["id"], d["statuses"][-1]["id"])')

PAYLOAD="{\"name\":\"Rex (demo)\",\"species_id\":$SPECIES,\"size_id\":$SIZE,\"status_id\":$STATUS,\"sex\":\"M\",\"birth_date_is_estimated\":false,\"neutered\":false}"

step "1. Sem token → 401"                         401 GET    /animals
step "2. Listar (paginado)"                       200 GET    "/animals?per_page=3" "${AUTH[@]}"
step "3. Criar com dados inválidos → 422"         422 POST   /animals "${AUTH[@]}" -d '{"name":"R"}'
step "4. Criar"                                   201 POST   /animals "${AUTH[@]}" -d "$PAYLOAD"
ID=$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["data"]["id"])' "$BODY")
step "5. Consultar o animal criado"               200 GET    "/animals/$ID" "${AUTH[@]}"
UPDATE="{\"name\":\"Rex (editado)\",\"species_id\":$SPECIES,\"size_id\":$SIZE,\"status_id\":$STATUS2,\"sex\":\"M\",\"birth_date_is_estimated\":false,\"neutered\":true,\"neuter_date\":\"2025-01-15\"}"
step "6. Atualizar (nome, castrado, novo status)" 200 PUT    "/animals/$ID" "${AUTH[@]}" -d "$UPDATE"
step "7. Excluir"                                 204 DELETE "/animals/$ID" "${AUTH[@]}"
step "8. Consultar o animal excluído → 404"       404 GET    "/animals/$ID" "${AUTH[@]}"

bold "Fim da demonstração."
