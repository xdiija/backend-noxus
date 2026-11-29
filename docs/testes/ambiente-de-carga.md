# Ambiente dos testes de carga (k6)

Como preparar a API antes de rodar os scripts do k6 e por que cada ajuste
existe. Tudo é feito por um único script:

```bash
cd backend-noxus
docker compose up -d                 # containers no ar
./scripts/loadtest-env.sh up         # liga o ambiente de carga
# … rodar os testes do k6 …
./scripts/loadtest-env.sh down       # volta ao ambiente de desenvolvimento
```

`./scripts/loadtest-env.sh status` mostra o estado atual e
`./scripts/loadtest-env.sh verify` repete só as verificações.

## O que o `up` faz

| Passo | Por quê |
|-------|---------|
| Backup do `.env` em `.env.loadtest-backup` | O `down` restaura o arquivo original, byte a byte. |
| `db:seed --class=LoadTestSeeder` | Massa de dados realista e **reiniciada a cada execução**: toda rodada parte do mesmo estado. |
| `APP_DEBUG=false` | Com debug ligado, cada erro monta stack trace e o expõe na resposta — custo e vazamento que não existem em produção. |
| `LOG_LEVEL=warning` | Não gravar log de nível debug/info a cada requisição. |
| `API_RATE_LIMIT=0` | O limite padrão é 60 req/min por usuário. Com ele, o teste mediria o limitador (respostas `429`), não a API. |
| `APP_ENV=loadtest` | **Não** usar `production`: com `APP_ENV=X` o Laravel carrega `.env.X` se existir, e o `.env.production` do projeto aponta para banco/Redis de produção. O script aborta se `.env.loadtest` existir. |
| `config:cache`, `route:cache`, `event:cache` | Como em produção: a configuração e as rotas não são reprocessadas a cada requisição. |
| Checagem do host do banco no cache | Defesa extra: se a config em cache não apontar para o mesmo banco do `.env`, o script desfaz tudo. |
| Verificação final | Login do usuário de carga, `GET /animals` = 200 com a massa esperada, sem cabeçalho de rate limit e 404 sem stack trace. |

Enquanto o ambiente está ligado, **o PHPUnit se recusa a rodar**
(`tests/CreatesApplication.php`): com a config em cache o Laravel ignora as
variáveis do `phpunit.xml`, e o `RefreshDatabase` apagaria o banco de
desenvolvimento. Rode `down` antes dos testes unitários.

## Massa de dados (`LoadTestSeeder`)

| Item | Valor |
|------|-------|
| Organização | `ONG Teste de Carga (k6)` — CNPJ `44.667.000/0001-15` |
| Usuário | `k6@noxus.local` / `k6-carga-123`, perfil Admin (CRUD completo de animais) |
| Animais | 2000, com espécie, raça (~2/3), porte, sexo, cor, microchip único (`K6…`), castração e status variados; ~1/3 com etiquetas |
| Distribuição | Determinística (semente fixa): a mesma massa em toda execução |

Os dados ficam numa organização própria: o isolamento por organização da API
garante que o teste não lê nem altera dados de outras ONGs. Variáveis opcionais
(`LOADTEST_ANIMALS`, `LOADTEST_EMAIL`, `LOADTEST_PASSWORD`) podem ser passadas
ao script: `LOADTEST_ANIMALS=5000 ./scripts/loadtest-env.sh up`.

## Autenticação no k6

O login (`POST /api/auth/login`) devolve o JWT **apenas** no cookie
`HttpOnly` `token`. O script do k6 faz o login uma vez no `setup()`, lê o valor
do cabeçalho `Set-Cookie` e envia `Authorization: Bearer <token>` nas
requisições. O token vale 60 minutos (`JWT_TTL`).

## Infraestrutura de referência

Os resultados só são comparáveis na mesma máquina e configuração:

| Componente | Configuração |
|------------|--------------|
| Host | Notebook AMD Ryzen 5 3500U (4 núcleos / 8 threads), Docker com todos os serviços na mesma máquina, incluindo o k6 |
| PHP | 8.1-FPM, OPcache ligado |
| Workers do PHP-FPM | `PHP_FPM_MAX_CHILDREN` no `docker-compose.yml` (padrão **16**, ver `docker/php/zz-pool.conf`) |
| Servidor web | nginx:alpine |
| Banco | MySQL 5.7.22 |
| Cache / sessão | Redis |

A **linha de base** dos testes usou o padrão da imagem oficial,
`pm.max_children = 5` (no máximo 5 requisições PHP ao mesmo tempo). Esse
limite foi o primeiro gargalo encontrado e o padrão passou a ser 16 (análise
em [resultados-testes-de-carga.md](resultados-testes-de-carga.md)). Para
reproduzir a linha de base:

```bash
PHP_FPM_MAX_CHILDREN=5 PHP_FPM_START_SERVERS=2 PHP_FPM_MIN_SPARE_SERVERS=1 \
  PHP_FPM_MAX_SPARE_SERVERS=3 docker compose up -d app
```
