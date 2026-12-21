// Chamadas à API de Animais com as verificações (checks) de cada resposta.
//
// Toda requisição recebe duas tags:
//   name — agrupa as URLs com id (/animals/123, /animals/456…) numa só série
//          de métricas: "GET /animals/{id}".
//   op   — read | write, usada nos thresholds por tipo de operação; as
//          chamadas do setup() levam op=setup e ficam fora dos critérios.

import http from 'k6/http';
import { check, fail } from 'k6';
import { BASE_URL, CREDENTIALS } from './config.js';

const PAGE_SIZE = 10;

function params(token, name, op, extra = {}) {
    const headers = { Accept: 'application/json', 'Content-Type': 'application/json' };
    if (token) headers.Authorization = `Bearer ${token}`;
    return { headers, tags: { name, op }, ...extra };
}

function json(res, path) {
    try {
        return res.json(path);
    } catch (e) {
        return undefined;
    }
}

const randInt = (min, max) => Math.floor(Math.random() * (max - min + 1)) + min;
const pick = (list) => list[randInt(0, list.length - 1)];

/**
 * Login JWT. A API devolve o token só no cookie HttpOnly `token` (não no
 * corpo); lê-se o cookie da resposta e ele passa a ir no cabeçalho
 * Authorization das demais requisições.
 */
export function login() {
    const res = http.post(`${BASE_URL}/auth/login`, JSON.stringify(CREDENTIALS), params(null, 'POST /auth/login', 'setup'));
    const cookie = res.cookies.token && res.cookies.token[0];

    if (res.status !== 200 || !cookie) {
        fail(`login falhou (HTTP ${res.status}). O ambiente de carga está ligado? (scripts/loadtest-env.sh up)`);
    }

    return cookie.value;
}

/**
 * Executado uma única vez (setup): login e dados de apoio que todos os VUs
 * compartilham — ids válidos de espécie/porte/status para os cadastros e
 * ids de animais existentes para as consultas.
 */
export function prepare() {
    const token = login();

    const options = http.get(`${BASE_URL}/animals/form-options`, params(token, 'setup: form-options', 'setup'));
    const data = json(options, 'data');
    if (options.status !== 200 || !data) fail(`form-options falhou (HTTP ${options.status})`);

    const first = http.get(`${BASE_URL}/animals?per_page=100&page=1`, params(token, 'setup: ids', 'setup'));
    const total = json(first, 'meta.total') || 0;
    if (first.status !== 200 || total === 0) fail('nenhum animal na organização de carga — rode o LoadTestSeeder');

    const ids = [];
    const lastPage = Math.min(json(first, 'meta.last_page') || 1, 5);
    for (let page = 1; page <= lastPage; page++) {
        const res = page === 1 ? first : http.get(`${BASE_URL}/animals?per_page=100&page=${page}`, params(token, 'setup: ids', 'setup'));
        (json(res, 'data') || []).forEach((a) => ids.push(a.id));
    }

    return {
        token,
        ids,
        pages: Math.ceil(total / PAGE_SIZE),
        species: data.species.map((s) => s.id),
        sizes: data.sizes.map((s) => s.id),
        statuses: data.statuses.map((s) => s.id),
        names: ['Rex', 'Luna', 'Thor', 'Mel', 'Bidu', 'Pipoca', 'Nina', 'Amora'],
    };
}

/** READ — listagem paginada (a tela inicial do módulo). */
export function listAnimals(ctx) {
    const page = randInt(1, ctx.pages);
    const res = http.get(`${BASE_URL}/animals?page=${page}&per_page=${PAGE_SIZE}`, params(ctx.token, 'GET /animals', 'read'));

    check(res, {
        'listar: status 200': (r) => r.status === 200,
        'listar: página com animais': (r) => (json(r, 'data') || []).length > 0,
        'listar: página certa': (r) => json(r, 'meta.current_page') === page,
    });

    return res;
}

/** READ — busca textual + filtro de status (combinação usada na tela). */
export function searchAnimals(ctx) {
    const term = pick(ctx.names);
    const status = pick(ctx.statuses);
    const res = http.get(
        `${BASE_URL}/animals?filter=${term}&status_id=${status}&per_page=${PAGE_SIZE}`,
        params(ctx.token, 'GET /animals?filter', 'read'),
    );

    check(res, {
        'buscar: status 200': (r) => r.status === 200,
        'buscar: só o status pedido': (r) => (json(r, 'data') || []).every((a) => a.status && a.status.id === status),
    });

    return res;
}

/** READ — detalhe de um animal existente. */
export function showAnimal(ctx, id = pick(ctx.ids)) {
    const res = http.get(`${BASE_URL}/animals/${id}`, params(ctx.token, 'GET /animals/{id}', 'read'));

    check(res, {
        'consultar: status 200': (r) => r.status === 200,
        'consultar: animal pedido': (r) => json(r, 'data.id') === id,
    });

    return res;
}

function animalPayload(ctx, name) {
    return {
        name,
        species_id: pick(ctx.species),
        size_id: pick(ctx.sizes),
        status_id: pick(ctx.statuses),
        sex: Math.random() < 0.5 ? 'M' : 'F',
        color: 'Caramelo',
        birth_date_is_estimated: true,
        estimated_birth_date: '2023-03-10',
        neutered: false,
    };
}

/**
 * WRITE — ciclo completo do CRUD num animal novo: criar → atualizar →
 * excluir → confirmar que sumiu. O animal criado é excluído no próprio ciclo,
 * então a massa de dados permanece do mesmo tamanho durante todo o teste.
 */
export function crudCycle(ctx) {
    const name = `k6 VU${__VU} it${__ITER}`;

    const created = http.post(`${BASE_URL}/animals`, JSON.stringify(animalPayload(ctx, name)), params(ctx.token, 'POST /animals', 'write'));
    const id = json(created, 'data.id');
    const ok = check(created, {
        'criar: status 201': (r) => r.status === 201,
        'criar: devolve o id': () => Number.isInteger(id),
        'criar: grava o nome': (r) => json(r, 'data.name') === name,
    });
    if (!ok || !id) return;

    const updated = http.put(
        `${BASE_URL}/animals/${id}`,
        JSON.stringify({ ...animalPayload(ctx, `${name} (editado)`), neutered: true, neuter_date: '2025-01-15' }),
        params(ctx.token, 'PUT /animals/{id}', 'write'),
    );
    check(updated, {
        'atualizar: status 200': (r) => r.status === 200,
        'atualizar: nome novo': (r) => json(r, 'data.name') === `${name} (editado)`,
        'atualizar: castrado': (r) => json(r, 'data.neutered') === true,
    });

    const deleted = http.del(`${BASE_URL}/animals/${id}`, null, params(ctx.token, 'DELETE /animals/{id}', 'write'));
    check(deleted, { 'excluir: status 204': (r) => r.status === 204 });

    // 404 aqui é o resultado esperado: não conta como falha em http_req_failed.
    const gone = http.get(
        `${BASE_URL}/animals/${id}`,
        params(ctx.token, 'GET /animals/{id} (excluído)', 'read', { responseCallback: http.expectedStatuses(404) }),
    );
    check(gone, { 'excluir: animal some (404)': (r) => r.status === 404 });
}
