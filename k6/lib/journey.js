// Jornada de um usuário do abrigo — o que cada VU repete a cada iteração.
//
// Mistura de operações (perfil de uso real: muito mais consulta que cadastro):
//   sempre      listar animais (página aleatória)       → leitura
//   sempre      abrir o detalhe de um animal             → leitura
//   30%         buscar por nome + filtro de status       → leitura
//   20%         criar → atualizar → excluir um animal    → escrita (CRUD completo)
//
// Entre as ações há uma pausa (think time), como uma pessoa lendo a tela.

import { group, sleep } from 'k6';
import { crudCycle, listAnimals, searchAnimals, showAnimal } from './api.js';

export const SEARCH_RATIO = 0.3;
export const WRITE_RATIO = 0.2;

export function userJourney(ctx, think) {
    group('consultar animais', () => {
        listAnimals(ctx);
        sleep(think);
        showAnimal(ctx);
        sleep(think);

        if (Math.random() < SEARCH_RATIO) {
            searchAnimals(ctx);
            sleep(think);
        }
    });

    if (Math.random() < WRITE_RATIO) {
        group('cadastrar, editar e excluir', () => {
            crudCycle(ctx);
            sleep(think);
        });
    }
}
