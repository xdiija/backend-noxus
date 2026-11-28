# Testes de carga — resultados e análise

Execuções completas dos três testes definidos em
[testes-de-carga.md](testes-de-carga.md), feitas em 28/11/2026 no ambiente de
[ambiente-de-carga.md](ambiente-de-carga.md). Os resumos do k6 (`.txt`/`.json`)
e os relatórios gráficos (`-report.html`, abrir no navegador) estão em
[`resultados/`](resultados/).

## Máquina de teste

| Item | Valor |
|------|-------|
| CPU | AMD Ryzen 5 3500U (notebook): **4 núcleos físicos / 8 threads**, ~78% da frequência máxima durante os testes |
| Serviços | API (PHP 8.1-FPM), nginx, MySQL 5.7, Redis, MinIO **e o próprio k6**, todos em Docker na mesma máquina |
| Massa de dados | 2000 animais numa organização dedicada (`LoadTestSeeder`) |
| PHP-FPM | **Linha de base: `pm.max_children = 5`** (padrão da imagem). Depois do ajuste: 16 |

Os números valem para essa máquina; em outro hardware os valores absolutos
mudam, mas o comportamento (onde e por que a API satura) se repete.

## Resultados dos três testes (linha de base)

| Métrica | Smoke | Average load | Stress |
|---|---:|---:|---:|
| Usuários virtuais | 2 | 30 | 30 → 120 |
| Duração | 1 min | 13 min | 18 min |
| Requisições | 217 | 24.267 | 58.385 |
| **Vazão média (req/s)** | 3,4 | 31,0 | 53,9 |
| **Taxa de falhas** | 0,00% | 0,00% | 0,00% |
| Checks corretos | 100% (450) | 100% (56.281) | 100% (135.566) |
| Média — leitura | 33 ms | 49 ms | 492 ms |
| **p95 — leitura** | **52 ms** | **85 ms** | **1.578 ms** |
| p99 — leitura | 54 ms | 115 ms | 2.002 ms |
| Média — escrita | 36 ms | 50 ms | 478 ms |
| **p95 — escrita** | **57 ms** | **86 ms** | **1.565 ms** |
| p99 — escrita | 62 ms | 114 ms | 1.988 ms |
| Maior tempo | 55 ms | 259 ms | 2.380 ms |
| **Critérios de aceitação** | ✅ todos | ✅ todos | ✅ todos |

### p95 por endpoint

| Endpoint | Smoke | Average load | Stress |
|---|---:|---:|---:|
| `GET /animals` (listar) | 53 ms | 94 ms | 1.618 ms |
| `GET /animals?filter` (buscar) | 53 ms | 89 ms | 1.580 ms |
| `GET /animals/{id}` (consultar) | 44 ms | 70 ms | 1.548 ms |
| `POST /animals` (criar) | 61 ms | 85 ms | 1.549 ms |
| `PUT /animals/{id}` (atualizar) | 42 ms | 93 ms | 1.587 ms |
| `DELETE /animals/{id}` (excluir) | 30 ms | 74 ms | 1.564 ms |

### Stress test degrau a degrau

O resumo do stress mistura todos os degraus. Separando cada patamar (série
temporal do k6, descartando os 30 s iniciais de cada degrau) e o uso de CPU dos
containers (`docker stats` a cada 5 s; 100% = 1 thread da CPU):

| Degrau | req/s | p50 | p95 | p99 | Falhas | CPU API | CPU MySQL |
|---|---:|---:|---:|---:|---:|---:|---:|
| 30 VUs (1×) | 34,7 | 49 ms | 73 ms | 96 ms | 0% | 122% | 44% |
| 60 VUs (2×) | 67,1 | 72 ms | 165 ms | 223 ms | 0% | 260% | 100% |
| 90 VUs (3×) | **68,1** | 517 ms | 704 ms | 792 ms | 0% | 292% | 121% |
| 120 VUs (4×) | **59,5** | 1.220 ms | 1.894 ms | 2.078 ms | 0% | 254% | 127% |
| descida (30 → 0) | 21,6 | 50 ms | 100 ms | 116 ms | 0% | 69% | 42% |

## Comparação entre os testes

- **Smoke → average load:** a vazão foi multiplicada por 9 (3,4 → 31 req/s) e
  o p95 subiu só de ~55 para ~85 ms. Com 30 usuários a API trabalha com folga.
  Nenhuma requisição falhou e o p99 ficou abaixo de 120 ms: o uso normal está
  bem dentro dos critérios (500/800 ms).
- **Average load → stress:** com o dobro de usuários (60 VUs) a vazão
  acompanhou (67 req/s) e o p95 ainda ficou em 165 ms. A partir daí a vazão
  **parou de crescer** (68 req/s com 90 VUs) e **caiu** com 120 VUs
  (59,5 req/s), enquanto o p95 ia a 704 ms e depois a 1,9 s. Cada usuário a mais
  só aumentou a fila.
- **Estabilidade:** mesmo com 4× a carga média **não houve nenhuma falha**: os
  135 mil checks passaram e não houve timeout, erro 5xx ou resposta incorreta.
  A degradação é só de tempo de resposta.
- **Recuperação:** na descida o p95 voltou a 100 ms com 30 VUs, igual ao
  início, sem reiniciar nada. A API não fica "presa" depois do pico.
- **Critérios:** todos os thresholds passaram. No stress, porém, o p95 de 1,9 s
  no degrau de 120 VUs está perto do limite de 2 s.

## Gargalo 1: o pool do PHP-FPM

Quatro evidências independentes apontam para o número de processos do
PHP-FPM (`pm.max_children = 5`):

1. **O próprio PHP-FPM avisa.** Durante o stress o log registrou 12 vezes
   `WARNING: [pool www] server reached pm.max_children setting (5)`.
2. **A CPU estava sobrando.** No pico a API usou ~2,9 threads e o MySQL ~1,2,
   de 8 disponíveis. Requisições esperavam com a máquina ociosa.
3. **Todos os endpoints ficaram igualmente lentos.** No stress, o p95 de todas
   as rotas ficou entre 1,55 e 1,62 s. A listagem faz 9 consultas SQL e o
   DELETE muito menos, mas tiveram o mesmo tempo. Se o banco fosse o gargalo,
   as rotas mais pesadas seriam mais lentas. O tempo era **espera na fila** por
   um processo livre, não trabalho.
4. **A conta fecha.** Com a API ocupada (60 VUs, antes da fila crescer) cada
   requisição leva ~70 ms (p50); 5 processos ÷ 0,07 s ≈ 70 req/s, exatamente
   o teto medido (68 req/s).

Não é falta de otimização das consultas: medindo as consultas SQL por
requisição, o número é **constante** (listar = 9, consultar = 11, buscar = 10),
com as relações carregadas em lote, **sem N+1**. A permissão de acesso vem do
cache no Redis, sem ir ao banco.

## Melhoria aplicada: 16 workers no PHP-FPM

O tamanho do pool passou a ser configurável (`docker/php/zz-pool.conf`, variável
`PHP_FPM_MAX_CHILDREN` no `docker-compose.yml`, padrão **16**).

Por que 16: com 5 processos a API usou ~2,9 threads, ou seja, ~0,6 thread por
processo. O resto do tempo cada processo espera MySQL e Redis. 16 processos
geram demanda de ~9 threads, o suficiente para ocupar a CPU da máquina em vez
de deixar requisições na fila. A memória não é limitante (5 processos somavam
~57 MB).

O stress test foi repetido nas mesmas condições (massa de dados recriada):

| Métrica (stress completo) | 5 workers | 16 workers | Variação |
|---|---:|---:|---:|
| Requisições | 58.385 | 64.226 | +10% |
| Vazão média | 53,9 req/s | 59,4 req/s | +10% |
| Falhas | 0% | 0% | = |
| p95 — leitura | 1.578 ms | **935 ms** | **−41%** |
| p95 — escrita | 1.565 ms | **914 ms** | **−42%** |
| p99 — leitura | 2.002 ms | 1.104 ms | −45% |
| Maior tempo | 2.380 ms | 1.408 ms | −41% |

| Degrau | 5 workers: req/s · p95 | 16 workers: req/s · p95 |
|---|---|---|
| 30 VUs | 34,7 · 73 ms | 35,3 · 81 ms |
| 60 VUs | 67,1 · 165 ms | 67,6 · 195 ms |
| 90 VUs | 68,1 · 704 ms | 69,3 · 715 ms |
| 120 VUs | 59,5 · **1.894 ms** | **78,5 · 1.055 ms** |

**Ganhos:** na sobrecarga (120 VUs) a vazão subiu 32% e o p95 caiu 44%; no
teste inteiro o p95 caiu ~41%. Com 5 workers a vazão **caía** quando a carga
passava do limite (68 → 59,5 req/s); com 16 ela continua subindo
(69 → 78,5 req/s). A API degrada de forma mais suave. Em carga normal
(30–60 VUs) não há mudança relevante: as diferenças de 8 a 30 ms ficam dentro
da variação entre execuções.

## Gargalo 2: a CPU da máquina de teste

Mesmo com 16 workers, no degrau de 90 VUs a vazão continuou em ~69 req/s e o
log ainda mostrou `server reached pm.max_children setting (16)` no pico. A
diferença é a causa da espera:

- Somando todos os containers, o uso chegou a ~5 threads de CPU (API 3,5 +
  MySQL 1,4 + k6, nginx e Redis). Num processador de **4 núcleos físicos**
  com SMT, isso é a capacidade real da máquina. Nos 8 threads nominais o
  segundo thread de cada núcleo rende bem menos que um núcleo inteiro, e o
  notebook ainda operava a ~78% da frequência.
- Com 5 workers as requisições esperavam **na fila do PHP-FPM**; com 16 elas
  são atendidas na hora, mas disputam os mesmos 4 núcleos e cada uma demora
  mais. Mais processos não criam CPU.
- O k6 roda na mesma máquina e também consome CPU: parte da capacidade medida
  é tirada pelo próprio gerador de carga.

Daqui em diante, mais vazão exige mais CPU (outra máquina, ou várias instâncias
da API atrás do nginx) ou **menos CPU por requisição** (próxima seção).

## Oportunidades de melhoria

Em ordem de impacto esperado:

| # | Melhoria | Por quê / efeito esperado |
|---|----------|---------------------------|
| 1 | **Escalar horizontalmente** (mais containers `app` atrás do nginx, banco em outra máquina) | O teto agora é a CPU. A API não guarda estado em memória (JWT + Redis), então escala adicionando instâncias. |
| 2 | **Cache dos dados de referência** (espécies, raças, portes, status) | 4 das 9 consultas da listagem buscam tabelas que quase nunca mudam. Em cache no Redis, cada listagem cairia para ~5 consultas. |
| 3 | **Evitar o `count(*)` a cada página** | `paginate()` conta todos os animais da organização em toda listagem. `simplePaginate()` (só "próxima página") ou cachear o total por alguns segundos elimina uma consulta por requisição. |
| 4 | **Menos trabalho por requisição autenticada** | Toda requisição busca o usuário do JWT no banco e faz um `SADD` no Redis em `hasPermission()`, mesmo com a permissão já em cache. Registrar a chave só quando ela é criada e cachear o usuário por alguns segundos tira 1 consulta e 1 escrita no Redis de cada requisição. |
| 5 | **Busca textual** | `LIKE '%termo%'` em nome/microchip/cor não usa índice. Com 2000 animais o custo é baixo, mas cresce com o cadastro. Um índice FULLTEXT ou busca por prefixo resolve. |
| 6 | **OPcache de produção** | Em produção (sem código montado como volume), `opcache.validate_timestamps=0` evita checar a data dos arquivos PHP em toda requisição. |
| 7 | **Ambiente de medição** | Rodar o k6 em outra máquina e o banco num servidor dedicado dá números mais próximos de produção e separa o custo do gerador de carga. |

## Limitações

- O k6, a API e o banco dividem o mesmo notebook: o gerador de carga compete
  por CPU com o sistema medido.
- Todos os usuários virtuais usam o mesmo login; o custo de cada requisição é o
  mesmo, mas o cache de permissões é sempre "quente".
- Uma execução de cada teste (mais a repetição do stress); variações de ~10–30 ms
  entre execuções são ruído (frequência da CPU, processos do sistema).
- O average load foi executado só na linha de base (5 workers). O degrau de
  30 VUs do stress com 16 workers (p95 81 ms) mostra que o ajuste não altera o
  uso normal.

## Como reproduzir

```bash
./scripts/loadtest-env.sh up
./k6/run.sh smoke && ./k6/run.sh average-load && ./k6/run.sh stress
./scripts/loadtest-env.sh down

# Linha de base (5 workers) para comparar:
PHP_FPM_MAX_CHILDREN=5 docker compose up -d app
```
