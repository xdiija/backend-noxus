// Resumo final de cada teste: o texto padrão no terminal e, em k6/results/,
// o JSON completo (para comparar os testes na análise) e o mesmo texto em .txt.
// O relatório HTML vem do web dashboard do k6 (ver run.sh).

import { textSummary } from 'https://jslib.k6.io/k6-summary/0.1.0/index.js';

export function summaryFor(testName) {
    return (data) => ({
        stdout: textSummary(data, { indent: ' ', enableColors: true }),
        [`results/${testName}.json`]: JSON.stringify(data, null, 2),
        [`results/${testName}.txt`]: textSummary(data, { indent: ' ', enableColors: false }),
    });
}
