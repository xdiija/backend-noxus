// Configuração compartilhada pelos três testes. Tudo pode ser sobrescrito por
// variável de ambiente: k6 run -e BASE_URL=http://outro-host/api tests/smoke.js

export const BASE_URL = __ENV.BASE_URL || 'http://localhost:8989/api';

// Usuário criado pelo LoadTestSeeder (scripts/loadtest-env.sh up).
export const CREDENTIALS = {
    email: __ENV.K6_EMAIL || 'k6@noxus.local',
    password: __ENV.K6_PASSWORD || 'k6-carga-123',
};

// Pausa (segundos) entre as ações de um usuário virtual — o "tempo de
// leitura" de quem usa o sistema. Cada teste define o seu; THINK_TIME força.
export function thinkTime(defaultSeconds) {
    return __ENV.THINK_TIME !== undefined ? Number(__ENV.THINK_TIME) : defaultSeconds;
}

// Endpoints avaliados (valor da tag `name` em lib/api.js).
export const READ_ENDPOINTS = ['GET /animals', 'GET /animals?filter', 'GET /animals/{id}'];
export const WRITE_ENDPOINTS = ['POST /animals', 'PUT /animals/{id}', 'DELETE /animals/{id}'];

/**
 * Thresholds de tempo de resposta (p95) por tipo de operação e por endpoint.
 * Os limites por endpoint também fazem o k6 exibir/exportar as métricas de
 * cada rota separadamente, o que a análise usa para achar o gargalo.
 */
export function latencyThresholds(readP95, writeP95) {
    const thresholds = {
        'http_req_duration{op:read}': [`p(95)<${readP95}`],
        'http_req_duration{op:write}': [`p(95)<${writeP95}`],
    };
    READ_ENDPOINTS.forEach((n) => (thresholds[`http_req_duration{name:${n}}`] = [`p(95)<${readP95}`]));
    WRITE_ENDPOINTS.forEach((n) => (thresholds[`http_req_duration{name:${n}}`] = [`p(95)<${writeP95}`]));
    return thresholds;
}

// Critérios de aceitação de uso normal (smoke e average load). O stress test
// usa limites próprios, mais folgados: lá o objetivo é observar a degradação.
export const NORMAL_THRESHOLDS = {
    // Menos de 1% das requisições pode falhar (status inesperado ou erro de rede).
    http_req_failed: ['rate<0.01'],
    // Pelo menos 99% das verificações de resposta precisam passar.
    checks: ['rate>0.99'],
    // Leituras: 95% abaixo de 500 ms. Escritas: 95% abaixo de 800 ms.
    ...latencyThresholds(500, 800),
};

// Métricas exibidas no resumo (inclui p(99) e mediana além do padrão).
export const SUMMARY_TREND_STATS = ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'];
