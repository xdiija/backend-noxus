# Noxus — API de gestão para abrigos de animais

API REST em **Laravel 10 (PHP 8.1)** para ONGs e abrigos de cães e gatos:
animais, saúde, adoções, lares temporários, voluntários, doações e despesas.

Este repositório é a entrega do trabalho **N3 de Testes de Software**:

| Requisito | Onde está |
|-----------|-----------|
| Endpoints RESTful + CRUD completo | Recurso **Animais** (`/api/animals`): [docs/testes/crud-animais.md](docs/testes/crud-animais.md) |
| Testes unitários (sucesso, falha e validação) | PHPUnit em `tests/Unit` e `tests/Feature`: **380 testes** |
| Cobertura ≥ 90% das linhas | **100%** de linhas, métodos e classes (relatório HTML gerado pelo PHPUnit + PCOV) |
| Testes de carga com Grafana k6 | Smoke, average load e stress em `k6/`: [cenários](docs/testes/testes-de-carga.md) e [resultados](docs/testes/resultados-testes-de-carga.md) |

---

## Requisitos

- **Docker** e **Docker Compose** (v2: `docker compose`)
- **Git**
- O k6 **não** precisa ser instalado: o `k6/run.sh` usa a imagem oficial
  `grafana/k6:1.0.0` quando não encontra o k6 na máquina.

Portas usadas: `8989` (API), `3388` (MySQL), `6379` (Redis), `9000/9001` (MinIO) e `5665`
(painel do k6 durante os testes de carga).

## 1. Configurar o ambiente

```bash
git clone git@github.com:xdiija/backend-noxus.git
cd backend-noxus
cp .env.example .env

docker compose up -d                                  # app, nginx, MySQL, Redis, MinIO
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan jwt:secret
docker compose exec app php artisan migrate --seed    # tabelas + dados de exemplo
```

Na primeira subida, o MySQL também cria o banco **`noxus_testing`**, exclusivo
dos testes (`docker/mysql/init/`). Os testes nunca usam o banco de
desenvolvimento.

## 2. Executar a aplicação

A API fica em **<http://localhost:8989/api>** e a documentação Swagger em
<http://localhost:8989/api/documentation>.

Usuários criados pelo seed (senha `123456`):

| E-mail | Perfil |
|--------|--------|
| `juliana@example.com` | Admin da ONG de exemplo (acesso completo ao CRUD de animais) |
| `djalma@example.com` | Noxus (super-administrador de todas as organizações) |
| `felipevol@example.com` | Voluntário |

Exemplo do CRUD pelo terminal. O login devolve o JWT no cookie `token`:

```bash
API=http://localhost:8989/api
TOKEN=$(curl -s -D - -o /dev/null -X POST $API/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"juliana@example.com","password":"123456"}' \
  | grep -i '^set-cookie: token=' | sed -E 's/^[Ss]et-[Cc]ookie: token=([^;]+).*/\1/')

curl -s "$API/animals?per_page=5" -H "Authorization: Bearer $TOKEN"        # 200 listar
curl -s -X POST $API/animals -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' \
  -d '{"name":"Rex","species_id":1,"size_id":1,"status_id":1,"birth_date_is_estimated":false,"neutered":false}'   # 201 criar
curl -s -X POST $API/animals -H "Authorization: Bearer $TOKEN" -d '{}'    # 422 validação
```

Todos os endpoints, os códigos de resposta (200, 201, 204, 401, 403, 404, 422)
e os campos estão em [docs/testes/crud-animais.md](docs/testes/crud-animais.md).

## 3. Testes unitários e cobertura

```bash
docker compose exec app composer test            # roda os 380 testes
docker compose exec app composer test:coverage   # testes + relatório de cobertura
docker compose exec app php vendor/bin/phpunit --testsuite Unit   # só os 89 unitários
```

O relatório de cobertura fica em **`coverage/html/index.html`** (abrir no
navegador). O arquivo Clover fica em `coverage/clover.xml`.

| Cobertura | Resultado |
|-----------|-----------|
| Linhas | **100%** (3812 / 3812) |
| Métodos | **100%** (833 / 833) |
| Classes | **100%** (232 / 232) |

**O que há em cada suíte:**

- `tests/Unit` (89 testes): unidades isoladas, sem banco. Validação de
  CPF/CNPJ/telefone, Rules, Enum, DTOs (request em *mock*), controller com o
  Service em *mock*, middleware de permissão, PermissionService (Redis/Cache em
  *mock*), o tratamento de exceções e as relações dos models.
- `tests/Feature` (291 testes): cada endpoint via HTTP, com banco de teste.
  Cenários de sucesso, falha (401, 403, 404, regras de negócio) e validação
  (422), além do isolamento entre organizações.

**Escopo da cobertura:** todo o `app/`, exceto a estrutura padrão gerada pelo
Laravel, que não tem regra de negócio: kernels, providers, controller base,
middlewares de fábrica e anotações do Swagger. A lista está em `phpunit.xml`
(`<source>`).

**Instalação já existente** (MySQL criado antes do script de inicialização):
crie o banco de testes uma vez com

```bash
docker compose exec db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "CREATE DATABASE IF NOT EXISTS noxus_testing"'
```

## 4. Testes de carga (Grafana k6)

```bash
./scripts/loadtest-env.sh up      # ambiente de carga: sem debug, sem rate limit, 2000 animais
./k6/run.sh smoke                 # ~1 min   — 2 VUs
./k6/run.sh average-load          # ~5 min   — 30 VUs
./k6/run.sh stress                # ~7 min   — 30 → 60 → 90 → 120 VUs
./scripts/loadtest-env.sh down    # volta ao ambiente de desenvolvimento
```

Durante a execução o painel ao vivo fica em <http://localhost:5665>. Os
resultados ficam em `k6/results/` (`.txt`, `.json` e relatório `-report.html`).

Resumo das execuções completas (relatórios em
[docs/testes/resultados/](docs/testes/resultados/)):

| | Smoke | Average load | Stress (16 processos) | Stress (5 processos, linha de base) |
|---|---:|---:|---:|---:|
| Vazão | 3,4 req/s | 28,5 req/s | 77,7 req/s | 68,2 req/s |
| Falhas | 0% | 0% | 0% | 0% |
| p95 leitura | 53 ms | 49 ms | 219 ms | 645 ms |
| p95 escrita | 57 ms | 53 ms | 213 ms | 645 ms |
| Critérios | ✅ | ✅ | ✅ | ✅ |

O gargalo encontrado (pool do PHP-FPM com 5 processos), a melhoria aplicada e a
comparação completa estão em
[docs/testes/resultados-testes-de-carga.md](docs/testes/resultados-testes-de-carga.md).

> Enquanto o ambiente de carga está ligado, a configuração fica em cache e o
> PHPUnit se recusa a rodar, para não apagar o banco de desenvolvimento.
> Rode `./scripts/loadtest-env.sh down` antes dos testes unitários.

## Documentação do trabalho

| Documento | Conteúdo |
|-----------|----------|
| [crud-animais.md](docs/testes/crud-animais.md) | Endpoints REST do CRUD, códigos de resposta, exemplo de corpo |
| [ambiente-de-carga.md](docs/testes/ambiente-de-carga.md) | Preparação do ambiente de carga, massa de dados, infraestrutura |
| [testes-de-carga.md](docs/testes/testes-de-carga.md) | Cenários, endpoints, VUs, duração e critérios de aceitação, com justificativas |
| [resultados-testes-de-carga.md](docs/testes/resultados-testes-de-carga.md) | Resultados, comparação, gargalos e oportunidades de melhoria |
| [roteiro-apresentacao.md](docs/testes/roteiro-apresentacao.md) | Roteiro da demonstração |

## Estrutura

```
app/                 código da API (Controllers → Requests → DTOs → Services → Resources)
tests/Unit/          testes unitários
tests/Feature/       testes de endpoint (HTTP + banco de teste)
k6/                  scripts dos testes de carga (lib/, tests/, run.sh)
scripts/             loadtest-env.sh (ambiente de carga), share-ngrok.sh
docker/              configuração de PHP, PHP-FPM, nginx e MySQL
docs/testes/         documentação e resultados do trabalho
```

## Solução de problemas

| Sintoma | Causa / solução |
|---------|-----------------|
| PHPUnit: "Configuração em cache detectada" | O ambiente de carga está ligado: `./scripts/loadtest-env.sh down`. |
| PHPUnit: `Unknown database 'noxus_testing'` | Crie o banco de testes (comando na seção 3). |
| PHPUnit: `getaddrinfo for db failed` | Os containers não estão no ar: `docker compose up -d`. |
| k6: "login falhou" | O ambiente de carga não foi ligado: `./scripts/loadtest-env.sh up`. |
| `composer test:coverage` sem cobertura | A imagem é anterior ao PCOV: `docker compose build app && docker compose up -d`. |
