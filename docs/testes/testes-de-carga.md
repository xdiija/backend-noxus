# Testes de carga com Grafana k6 — cenários

Definição e justificativa dos três testes de carga da API de Animais: smoke,
average load e stress. A preparação do ambiente está em
[ambiente-de-carga.md](ambiente-de-carga.md) e os endpoints em
[crud-animais.md](crud-animais.md).

## Como executar

```bash
cd backend-noxus
./scripts/loadtest-env.sh up     # ambiente de carga + massa de dados
./k6/run.sh smoke                # ~1 min
./k6/run.sh average-load         # ~5 min
./k6/run.sh stress               # ~7 min
./scripts/loadtest-env.sh down   # volta ao ambiente de desenvolvimento
```

O `run.sh` usa o k6 instalado na máquina ou, se não houver, a imagem Docker
oficial `grafana/k6:1.0.0`. Durante a execução o painel ao vivo do k6 fica em
<http://localhost:5665>. Ao final, em `k6/results/`:

| Arquivo | Conteúdo |
|---------|----------|
| `<teste>.txt` | Resumo do k6 (o mesmo do terminal) |
| `<teste>.json` | Todas as métricas do resumo, para comparar os testes |
| `<teste>-report.html` | Relatório gráfico (gráficos de VUs, req/s, latência ao longo do tempo) |

## Estrutura dos scripts

```
k6/
├── lib/config.js    URL, credenciais, think time e critérios de aceitação
├── lib/api.js       login JWT + uma função por endpoint, cada uma com seus checks
├── lib/journey.js   jornada do usuário usada no average load e no stress
├── lib/summary.js   exporta o resumo para k6/results/
├── tests/smoke.js
├── tests/average-load.js
├── tests/stress.js
└── run.sh
```

- **Autenticação:** o `setup()` faz login uma vez, lê o JWT do cookie `token`
  e o repassa a todos os VUs no cabeçalho `Authorization: Bearer`. Todos os VUs
  usam o mesmo usuário (`k6@noxus.local`). As requisições do `setup()` têm a
  tag `op:setup` e ficam fora dos critérios de aceitação.
- **Tags:** cada requisição tem `name` (rota com `{id}` no lugar do número,
  para agrupar as métricas) e `op` (`read` ou `write`), usadas nos thresholds.
- **Massa estável:** o ciclo de escrita exclui o animal que acabou de criar,
  então a base continua com 2000 animais ativos durante todo o teste.

## Endpoints avaliados e jornada do usuário

| Endpoint | Operação | Frequência na jornada |
|----------|----------|-----------------------|
| `GET /animals?page=N&per_page=10` | Listar (página aleatória) | toda iteração |
| `GET /animals/{id}` | Consultar um animal existente | toda iteração |
| `GET /animals?filter=…&status_id=…` | Buscar por nome + status | 30% das iterações |
| `POST /animals` | Criar | 20% das iterações |
| `PUT /animals/{id}` | Atualizar o animal criado | 20% das iterações |
| `DELETE /animals/{id}` | Excluir o animal criado | 20% das iterações |
| `GET /animals/{id}` (excluído) | Confirmar o `404` | 20% das iterações |

**Por que essa mistura:** num abrigo, a maior parte do uso é consulta (ver a
lista, abrir a ficha, procurar um animal); cadastro e edição são menos
frequentes. A jornada tem cerca de 80% de leituras e 20% de escritas. Entre as
ações há 1 s de pausa (*think time*), o tempo de uma pessoa ler a tela.

### Verificações (checks) em cada resposta

| Endpoint | Verifica |
|----------|----------|
| Listar | status 200, página não vazia, `meta.current_page` igual à pedida |
| Buscar | status 200, todos os resultados com o status filtrado |
| Consultar | status 200, `data.id` igual ao pedido |
| Criar | status 201, devolve um `id` inteiro, grava o nome enviado |
| Atualizar | status 200, nome novo, campo `neutered` atualizado |
| Excluir | status 204 e, em seguida, `GET` do mesmo id devolve 404 |

## Sondagem de capacidade (base para os números)

Antes de definir as cargas, uma rampa de 0 a 120 VUs em 4 minutos (mesma
jornada) mediu onde a API começa a degradar na infraestrutura de referência
(linha de base, PHP-FPM com 5 workers; os números dos testes foram definidos
sobre ela):

| VUs | req/s | p50 | p95 | Falhas |
|----:|------:|----:|----:|-------:|
| 19 | 16 | 44 ms | 69 ms | 0% |
| 39 | 41 | 41 ms | 59 ms | 0% |
| 49 | 50 | 43 ms | 62 ms | 0% |
| **59** | **59** | 103 ms | **279 ms** | 0% |
| 69 | 56 | 359 ms | 542 ms | 0% |
| 89 | 66 | 458 ms | 607 ms | 0% |
| 99 | 57 | 844 ms | 1094 ms | 0% |

Até ~50 VUs a vazão cresce junto com a carga e a latência fica estável. A
partir de **~60 VUs (~60 req/s)** a vazão para de crescer e o tempo de
resposta dispara: as requisições passam a esperar na fila. Esse é o "joelho"
da linha de base. É coerente com 5 workers do PHP-FPM e ~50 ms por requisição
(5 ÷ 0,05 s ≈ 100 req/s no limite teórico, menos o tempo de banco e rede).

A sondagem foi feita em 28/11. Na rodada final (29/11) o notebook rendeu mais
e, com 5 workers, o joelho ficou entre 60 e 90 VUs (~88 req/s). As escolhas
continuam válidas: 30 VUs é uso normal com folga, e o stress passa do joelho.

## Os três testes

| | Smoke | Average load | Stress |
|---|---|---|---|
| **Objetivo** | Validar os scripts e medir a API sem concorrência | Desempenho no uso normal, sustentado | Estabilidade e degradação sob uso intenso |
| **Executor** | `constant-vus` | `ramping-vus` | `ramping-vus` em degraus |
| **VUs** | 2 | 0 → 30 → 0 | 30 → 60 → 90 → 120 → 0 |
| **Duração** | 1 min | 5 min (1 min de subida, 3 min de patamar, 1 min de descida) | 7 min (degraus de 1 min com subida de 30 s, descida de 1 min) |
| **Carga aproximada** | ~3 req/s | ~30 req/s | até ~4× a carga média |
| **Jornada** | Todas as operações em toda iteração | `journey.js` (80/20) | `journey.js` (80/20) |

### Smoke test — justificativa

Carga mínima (2 VUs) e curta (1 min). Em toda iteração ele passa pelas 8
requisições do CRUD, garantindo que cada endpoint e cada check são exercitados
ao menos uma vez a cada execução. Serve de linha de referência: o tempo de
resposta "sem fila". Se o smoke falha, não adianta rodar os outros.

### Average load test — justificativa

**30 VUs ≈ 50% da capacidade medida**: o uso normal esperado com folga para
picos, como se espera de um ambiente bem dimensionado. A subida gradual
(1 min) evita que todos os usuários comecem juntos. O patamar de 3 min
(~5.500 requisições) basta para um p95 confiável: as execuções anteriores, com
10 min de patamar, mostraram que a API entra em regime estável em poucos
segundos e que o p95 não muda com mais tempo. A descida (1 min) encerra sem
cortar iterações no meio.

### Stress test — justificativa

Sobe em degraus a partir da carga média: **1× (30), 2× (60, o joelho),
3× (90) e 4× (120) VUs**. Cada degrau sobe em 30 s e fica 1 min parado:
a fila estabiliza em poucos segundos, e cada nível aparece separado nos
gráficos. A descida final de 1 min mostra se a API se recupera sozinha quando a carga volta a cair.
Os thresholds não interrompem o teste: o objetivo é registrar a curva inteira.

## Critérios de aceitação (thresholds)

| Critério | Smoke | Average load | Stress |
|----------|-------|--------------|--------|
| `http_req_failed` (falhas) | < 1% | < 1% | < 5% |
| `checks` (respostas corretas) | **100%** | > 99% | > 95% |
| p95 das leituras (`op:read` e cada endpoint de leitura) | < 500 ms | < 500 ms | < 2 s |
| p95 das escritas (`op:write` e cada endpoint de escrita) | < 800 ms | < 800 ms | < 3 s |

**Justificativa dos limites:**

- **500 ms para leitura:** abaixo de ~0,5 s a tela de listagem e a ficha do
  animal parecem instantâneas para quem usa. O p95 (e não a média) garante que
  95% das pessoas tenham essa experiência, sem esconder a cauda lenta.
- **800 ms para escrita:** criar e editar envolvem validação, transação e
  histórico de status; um pouco mais de tempo é aceitável numa ação pontual
  confirmada por um botão.
- **< 1% de falhas e > 99% de checks:** em uso normal praticamente nenhuma
  requisição pode falhar. No smoke, com 2 usuários, nenhuma.
- **Stress (5%, 2 s, 3 s):** acima da capacidade espera-se degradação. O
  critério é que a API continue **funcional** (respondendo corretamente, sem
  erros em massa) e com tempos ainda utilizáveis, ou seja, degradação sem
  colapso.

## Resultados e análise

Ver [resultados-testes-de-carga.md](resultados-testes-de-carga.md): execução
completa dos três testes, comparação de p95, taxa de falhas e req/s, os dois
gargalos encontrados, a melhoria aplicada (16 workers no PHP-FPM, com o stress
rodado com 5 e com 16) e as oportunidades de melhoria.
