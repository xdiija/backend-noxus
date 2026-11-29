# Testes de carga — resultados e análise

Execuções completas dos três testes definidos em
[testes-de-carga.md](testes-de-carga.md), feitas em 29/11/2026 no ambiente de
[ambiente-de-carga.md](ambiente-de-carga.md). Os resumos do k6 (`.txt`/`.json`)
e os relatórios gráficos (`-report.html`, abrir no navegador) estão em
[`resultados/`](resultados/).

## Máquina de teste

| Item | Valor |
|------|-------|
| CPU | AMD Ryzen 5 3500U (notebook): **4 núcleos físicos / 8 threads** |
| Serviços | API (PHP 8.1-FPM), nginx, MySQL 5.7, Redis, MinIO **e o próprio k6**, todos em Docker na mesma máquina |
| Massa de dados | 2000 animais numa organização dedicada (`LoadTestSeeder`) |
| PHP-FPM | **16 processos** (configuração atual). O stress também foi rodado com **5**, o padrão da imagem e a linha de base do projeto |

Os números valem para essa máquina; em outro hardware os valores absolutos
mudam, mas o comportamento (onde e por que a API satura) se repete.

## Resultados dos três testes

| Métrica | Smoke | Average load | Stress |
|---|---:|---:|---:|
| Usuários virtuais | 2 | 30 | 30 → 120 |
| Duração | 1 min | 5 min | 7 min |
| Requisições | 217 | 8.611 | 32.817 |
| **Vazão média (req/s)** | 3,4 | 28,5 | 77,7 |
| **Taxa de falhas** | 0,00% | 0,00% | 0,00% |
| Checks corretos | 100% (450) | 100% (19.969) | 100% (76.289) |
| Média — leitura | 34 ms | 35 ms | 72 ms |
| **p95 — leitura** | **53 ms** | **49 ms** | **219 ms** |
| p99 — leitura | 55 ms | 54 ms | 293 ms |
| Média — escrita | 37 ms | 33 ms | 71 ms |
| **p95 — escrita** | **57 ms** | **53 ms** | **213 ms** |
| p99 — escrita | 63 ms | 56 ms | 293 ms |
| Maior tempo | 65 ms | 70 ms | 475 ms |
| **Critérios de aceitação** | ✅ todos | ✅ todos | ✅ todos |

### p95 por endpoint

| Endpoint | Smoke | Average load | Stress |
|---|---:|---:|---:|
| `GET /animals` (listar) | 54 ms | 52 ms | 243 ms |
| `GET /animals?filter` (buscar) | 53 ms | 50 ms | 223 ms |
| `GET /animals/{id}` (consultar) | 42 ms | 40 ms | 193 ms |
| `POST /animals` (criar) | 61 ms | 55 ms | 217 ms |
| `PUT /animals/{id}` (atualizar) | 46 ms | 46 ms | 226 ms |
| `DELETE /animals/{id}` (excluir) | 29 ms | 31 ms | 197 ms |

### Stress test degrau a degrau

O resumo do stress mistura todos os degraus. A tabela separa cada patamar
(série temporal do k6, descartando os 10 s iniciais de cada degrau) e mostra o
uso de CPU dos containers (`docker stats` a cada 5 s; 100% = 1 thread da CPU):

| Degrau | req/s | p50 | p95 | p99 | Falhas | CPU API | CPU MySQL |
|---|---:|---:|---:|---:|---:|---:|---:|
| 30 VUs (1×) | 35,0 | 36 ms | 52 ms | 56 ms | 0% | 91% | 28% |
| 60 VUs (2×) | 70,4 | 34 ms | 52 ms | 59 ms | 0% | 162% | 50% |
| 90 VUs (3×) | 107,3 | 37 ms | 74 ms | 107 ms | 0% | 305% | 101% |
| 120 VUs (4×) | **123,9** | 158 ms | **282 ms** | 353 ms | 0% | 508% | 177% |
| fim da descida | 26,5 | 36 ms | 56 ms | 61 ms | 0% | 75% | 29% |

## Comparação entre os testes

- **Smoke → average load:** a vazão foi multiplicada por 8 (3,4 → 28,5 req/s)
  e o p95 ficou igual (~50 ms). Com 30 usuários a API não forma fila: o tempo
  de resposta é o mesmo de quando há só 2.
- **Average load → stress:** até 3× a carga média (90 VUs) a vazão cresce na
  mesma proporção dos usuários (35 → 70 → 107 req/s) e o p95 fica abaixo de
  75 ms. Com 4× (120 VUs) a vazão já não acompanha (124 req/s em vez dos ~143
  esperados) e o p95 quadruplica (74 → 282 ms): é aí que a API começa a
  saturar.
- **Estabilidade:** mesmo com 4× a carga média **não houve nenhuma falha**: os
  76 mil checks passaram e não houve timeout, erro 5xx ou resposta incorreta.
  A degradação é só de tempo de resposta.
- **Recuperação:** no fim da descida o p95 voltou a 56 ms, igual ao início,
  sem reiniciar nada. A API não fica "presa" depois do pico.
- **Critérios:** todos os thresholds passaram com folga. O maior p95 do stress
  (282 ms, com 120 VUs) está bem abaixo do limite de 2 s.

## Gargalo 1: o pool do PHP-FPM (5 processos)

A configuração original da imagem tem `pm.max_children = 5`: no máximo 5
requisições PHP ao mesmo tempo. O stress com 5 processos mostra o gargalo:

| Degrau | req/s | p50 | p95 | CPU API | CPU MySQL |
|---|---:|---:|---:|---:|---:|
| 30 VUs | 35,7 | 38 ms | 58 ms | 102% | 30% |
| 60 VUs | 71,8 | 34 ms | 55 ms | 167% | 54% |
| 90 VUs | **87,1** | 118 ms | 575 ms | 282% | 91% |
| 120 VUs | **89,5** | 463 ms | **1.052 ms** | 340% | 116% |

A vazão **trava em ~88 req/s** a partir de 90 VUs, e cada usuário a mais só
aumenta a fila. Quatro evidências independentes apontam para o pool:

1. **O próprio PHP-FPM avisa.** Durante o teste o log registrou 12 vezes
   `WARNING: [pool www] server reached pm.max_children setting (5)`.
2. **A CPU estava sobrando.** No pico a API usou ~3,4 threads e o MySQL ~1,2,
   de 8 disponíveis. As requisições esperavam com a máquina ociosa.
3. **Todos os endpoints ficaram igualmente lentos.** O p95 de todas as rotas
   ficou entre 638 e 657 ms. A listagem faz 9 consultas SQL e o DELETE muito
   menos, mas tiveram o mesmo tempo. Se o banco fosse o gargalo, as rotas mais
   pesadas seriam mais lentas. O tempo era **espera na fila** por um processo
   livre, não trabalho.
4. **A conta fecha.** Com os 5 processos sempre ocupados e 89,5 req/s, cada
   requisição ocupa um processo por 5 ÷ 89,5 ≈ **56 ms**. Mas o usuário esperou
   463 ms (p50): cerca de **88% do tempo foi fila**.

Não é falta de otimização das consultas: medindo as consultas SQL por
requisição, o número é **constante** (listar = 9, consultar = 11, buscar = 10),
com as relações carregadas em lote, **sem N+1**. A permissão de acesso vem do
cache no Redis, sem ir ao banco.

## Melhoria aplicada: 16 processos no PHP-FPM

O tamanho do pool passou a ser configurável (`docker/php/zz-pool.conf`,
variáveis `PHP_FPM_*` no `docker-compose.yml`, padrão **16**).

Por que 16: com 5 processos a API usou ~3,4 threads, ou seja, ~0,7 thread por
processo. O resto do tempo cada processo espera MySQL e Redis. 16 processos
geram demanda suficiente para ocupar a CPU da máquina em vez de deixar
requisições na fila. A memória não é limitante (o container da API inteiro usa ~45 MB).

O stress foi rodado nas mesmas condições com os dois valores (massa de dados
recriada antes de cada um):

| Métrica (stress completo) | 5 processos | 16 processos | Variação |
|---|---:|---:|---:|
| Requisições | 28.764 | 32.817 | +14% |
| Vazão média | 68,2 req/s | 77,7 req/s | +14% |
| Falhas | 0% | 0% | = |
| p95 — leitura | 645 ms | **219 ms** | **−66%** |
| p95 — escrita | 645 ms | **213 ms** | **−67%** |
| p99 — leitura | 1.010 ms | 293 ms | −71% |
| Maior tempo | 1.190 ms | 475 ms | −60% |

| Degrau | 5 processos: req/s · p95 | 16 processos: req/s · p95 |
|---|---|---|
| 30 VUs | 35,7 · 58 ms | 35,0 · 52 ms |
| 60 VUs | 71,8 · 55 ms | 70,4 · 52 ms |
| 90 VUs | 87,1 · 575 ms | **107,3 · 74 ms** |
| 120 VUs | 89,5 · 1.052 ms | **123,9 · 282 ms** |

**Ganhos:** com 120 VUs a vazão subiu **38%** e o p95 caiu **73%**; com 90 VUs
o p95 caiu de 575 para 74 ms. Com 5 processos a vazão parava em ~88 req/s; com
16 ela continua subindo até 124 req/s. Em carga normal (30–60 VUs) não há
mudança: as diferenças de poucos ms ficam dentro da variação entre execuções.

## Gargalo 2: a CPU da máquina de teste

Com 16 processos, a fila do PHP-FPM praticamente some (3 avisos de
`max_children` no pico, contra 12), mas com 120 VUs o p95 ainda sobe de 74 para
282 ms. A causa agora é outra:

- Somando os containers, o uso chegou a ~7 threads de CPU (API 5,1 + MySQL 1,8),
  mais o k6, o nginx e o Redis. Isso ocupa os 8 threads de um processador de
  **4 núcleos físicos**, em que o segundo thread de cada núcleo rende bem menos
  que um núcleo inteiro.
- **O tempo cresce dentro do processo, não na fila.** Com 90 VUs o p50 é
  37 ms, o mesmo de 30 VUs. Com 120 VUs vai a 158 ms, quase sem fila no PHP-FPM:
  as requisições são atendidas na hora, mas disputam os mesmos núcleos e cada
  uma demora mais. Mais processos não criam CPU.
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
- O desempenho do notebook varia com temperatura, energia e programas abertos.
  Numa rodada anterior (28/11, com testes mais longos) os valores absolutos
  foram piores (com 5 processos a vazão travou em ~68 req/s em vez de ~88), mas
  o comportamento foi o mesmo: o mesmo gargalo, as mesmas evidências e o mesmo
  ganho com 16 processos. Por isso as conclusões valem, e os números absolutos
  devem ser lidos como desta máquina, neste dia.

## Como reproduzir

```bash
./scripts/loadtest-env.sh up
./k6/run.sh smoke && ./k6/run.sh average-load && ./k6/run.sh stress
./scripts/loadtest-env.sh down

# Linha de base (5 processos) para comparar; depois `docker compose up -d app` volta aos 16:
PHP_FPM_MAX_CHILDREN=5 PHP_FPM_START_SERVERS=2 PHP_FPM_MIN_SPARE_SERVERS=1 \
  PHP_FPM_MAX_SPARE_SERVERS=3 docker compose up -d app
```

A tabela degrau a degrau usa a série temporal do k6 (`--out csv=...`) e
`docker stats` durante a execução.
