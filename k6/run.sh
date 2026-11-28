#!/usr/bin/env bash
#
# run.sh — executa um teste do k6 e guarda os resultados em k6/results/.
#
#   ./k6/run.sh smoke            # ~1 min
#   ./k6/run.sh average-load     # ~13 min
#   ./k6/run.sh stress           # ~18 min
#   ./k6/run.sh smoke -e THINK_TIME=0   # argumentos extras vão para o `k6 run`
#
# Usa o k6 instalado na máquina, se houver; senão a imagem Docker oficial
# (mesma versão para toda a equipe). Antes: ./scripts/loadtest-env.sh up
#
# Saídas em k6/results/:
#   <teste>.txt / <teste>.json   resumo do k6 (handleSummary)
#   <teste>-report.html          relatório gráfico (web dashboard do k6)
# Durante a execução o painel ao vivo fica em http://localhost:5665

set -euo pipefail

K6_IMAGE=grafana/k6:1.0.0
cd "$(dirname "$0")"

TEST=${1:-}
[ -f "tests/$TEST.js" ] || {
    echo "uso: $0 {smoke|average-load|stress} [args do k6]"
    exit 1
}
shift

mkdir -p results

export K6_WEB_DASHBOARD=true
export K6_WEB_DASHBOARD_EXPORT="results/$TEST-report.html"

if command -v k6 >/dev/null 2>&1; then
    exec k6 run "$@" "tests/$TEST.js"
fi

# --network host: o container enxerga a API em localhost:8989.
exec docker run --rm -i --network host \
    -u "$(id -u):$(id -g)" \
    -v "$PWD:/work" -w /work \
    -e K6_WEB_DASHBOARD -e K6_WEB_DASHBOARD_EXPORT \
    -e BASE_URL -e K6_EMAIL -e K6_PASSWORD -e THINK_TIME \
    "$K6_IMAGE" run "$@" "tests/$TEST.js"
