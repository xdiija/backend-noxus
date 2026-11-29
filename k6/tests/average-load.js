// AVERAGE LOAD TEST — carga média, em condições normais de uso.
//
// Objetivo: verificar se a API atende aos critérios de desempenho com o
// volume de uso esperado, sustentado por tempo suficiente para estabilizar
// (caches aquecidos, pool de conexões, filas do PHP-FPM em regime).
//
// Cenário: 30 usuários virtuais simultâneos fazendo a jornada de
// lib/journey.js (listar, consultar, 30% buscam, 20% criam/editam/excluem),
// com 1 s de pausa entre as ações — aproximadamente 30 req/s.
//
// Por que 30 VUs: a sondagem de capacidade (docs/testes/testes-de-carga.md)
// mostrou o "joelho" da linha de base em ~60 req/s (≈ 60 VUs); acima disso a
// latência dispara. 30 VUs é ~50% da capacidade: o uso normal com folga para
// picos, que é o que se espera de um ambiente bem dimensionado.
//
// Perfil:   0 → 30 VUs em 1 min (aumento gradual)
//           30 VUs por 3 min    (carga sustentada)
//           30 → 0 VUs em 1 min (desaceleração)
// Total: 5 min. Os testes anteriores mostraram que a API entra em regime
// estável em poucos segundos; 3 min de patamar (~5.500 requisições) bastam
// para um p95 confiável.
//
// Critérios de aceitação: os de uso normal (lib/config.js) — falhas < 1%,
// checks > 99%, p95 de leitura < 500 ms e de escrita < 800 ms, também por
// endpoint.

import { prepare } from '../lib/api.js';
import { NORMAL_THRESHOLDS, SUMMARY_TREND_STATS, thinkTime } from '../lib/config.js';
import { userJourney } from '../lib/journey.js';
import { summaryFor } from '../lib/summary.js';

export const options = {
    scenarios: {
        average_load: {
            executor: 'ramping-vus',
            startVUs: 0,
            stages: [
                { duration: '1m', target: 30 },
                { duration: '3m', target: 30 },
                { duration: '1m', target: 0 },
            ],
            gracefulRampDown: '30s',
        },
    },
    summaryTrendStats: SUMMARY_TREND_STATS,
    thresholds: NORMAL_THRESHOLDS,
};

const THINK = thinkTime(1);

export function setup() {
    return prepare();
}

export default function (ctx) {
    userJourney(ctx, THINK);
}

export const handleSummary = summaryFor('average-load');
