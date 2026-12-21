// STRESS TEST — carga acima da média, em degraus.
//
// Objetivo: avaliar a estabilidade da API e como o desempenho degrada sob
// uso intenso — em que ponto a latência sobe, se surgem erros e se a API
// volta ao normal quando a carga diminui.
//
// Cenário: a mesma jornada do average load (lib/journey.js), subindo em
// degraus a partir da carga média (30 VUs):
//
//   30 VUs   1× a carga média   (referência)
//   60 VUs   2×  ≈ o "joelho" medido na sondagem de capacidade
//   90 VUs   3×  acima da capacidade da linha de base
//  120 VUs   4×  sobrecarga
//
// Cada degrau sobe em 30 s e fica 1 min parado, o bastante para a fila do
// servidor estabilizar (leva poucos segundos) e cada nível aparecer separado
// nos gráficos. A descida final (1 min) mostra se a API se recupera sem
// reiniciar. Total: 7 min.
//
// Critérios de aceitação (mais folgados que os de uso normal: aqui se aceita
// degradação, não colapso):
//   - falhas < 5% e checks > 95%  → a API continua respondendo corretamente
//   - p95 de leitura < 2 s e de escrita < 3 s → degradação ainda "usável"
// Os limites não interrompem o teste (abortOnFail: false): o objetivo é ver
// a curva inteira.

import { prepare } from '../lib/api.js';
import { latencyThresholds, SUMMARY_TREND_STATS, thinkTime } from '../lib/config.js';
import { userJourney } from '../lib/journey.js';
import { summaryFor } from '../lib/summary.js';

export const options = {
    scenarios: {
        stress: {
            executor: 'ramping-vus',
            startVUs: 0,
            stages: [
                { duration: '30s', target: 30 },
                { duration: '1m', target: 30 },
                { duration: '30s', target: 60 },
                { duration: '1m', target: 60 },
                { duration: '30s', target: 90 },
                { duration: '1m', target: 90 },
                { duration: '30s', target: 120 },
                { duration: '1m', target: 120 },
                { duration: '1m', target: 0 },
            ],
            gracefulRampDown: '30s',
        },
    },
    summaryTrendStats: SUMMARY_TREND_STATS,
    thresholds: {
        http_req_failed: ['rate<0.05'],
        checks: ['rate>0.95'],
        ...latencyThresholds(2000, 3000),
    },
};

const THINK = thinkTime(1);

export function setup() {
    return prepare();
}

export default function (ctx) {
    userJourney(ctx, THINK);
}

export const handleSummary = summaryFor('stress');
