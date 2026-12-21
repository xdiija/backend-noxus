// SMOKE TEST — carga mínima e curta.
//
// Objetivo: provar que os scripts funcionam (login, dados de apoio, todas as
// rotas do CRUD e os checks) e registrar o comportamento da API sem
// concorrência relevante, como referência para os outros testes.
//
// Cenário: 2 usuários virtuais durante 1 minuto, executando a jornada
// completa (listar, consultar, buscar e o ciclo criar/atualizar/excluir).
// Para cobrir o CRUD em toda execução, aqui a busca e a escrita acontecem em
// TODAS as iterações, e não em 30%/20% delas como na jornada dos testes de
// carga (lib/journey.js).
//
// Critérios de aceitação: os mesmos limites de uso normal (config.js). Se o
// smoke não passa com 2 usuários, não faz sentido seguir para carga maior.

import { group, sleep } from 'k6';
import { crudCycle, listAnimals, prepare, searchAnimals, showAnimal } from '../lib/api.js';
import { NORMAL_THRESHOLDS, SUMMARY_TREND_STATS, thinkTime } from '../lib/config.js';
import { summaryFor } from '../lib/summary.js';

export const options = {
    scenarios: {
        smoke: {
            executor: 'constant-vus',
            vus: 2,
            duration: '1m',
        },
    },
    summaryTrendStats: SUMMARY_TREND_STATS,
    thresholds: {
        ...NORMAL_THRESHOLDS,
        // No smoke nenhuma verificação pode falhar.
        checks: ['rate==1.0'],
    },
};

const THINK = thinkTime(1);

export function setup() {
    return prepare();
}

export default function (ctx) {
    group('consultar animais', () => {
        listAnimals(ctx);
        sleep(THINK);
        showAnimal(ctx);
        sleep(THINK);
        searchAnimals(ctx);
        sleep(THINK);
    });

    group('cadastrar, editar e excluir', () => {
        crudCycle(ctx);
        sleep(THINK);
    });
}

export const handleSummary = summaryFor('smoke');
