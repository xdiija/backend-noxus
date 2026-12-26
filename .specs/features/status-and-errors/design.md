# Status e erros padronizados Design

**Spec**: `.specs/features/status-and-errors/spec.md`
**Status**: Draft
**Reviewed**: review.md

---

## Architecture Overview

Duas mudanças independentes, sem componente novo:

1. **Status**: os controllers de volunteers e animals passam a devolver o Resource, como users/roles/menus. `UserService` e `VolunteerService` alternam o status pelo enum. Uma migration de dados converte o voluntário inativo de `0` para `2`.
2. **Erros**: `Handler::render` passa a ser o único lugar que monta o corpo dos erros genéricos (401 sem token, 404, 500). Os dois pontos que montam erro à mão com `error` (`CheckPermissions`, `AuthController::login`) passam a montar `{message}`. A troca de senha relança como `ValidationException`, que o `Handler` já renderiza.

```mermaid
flowchart TD
    E[Exceção na requisição /api/*] --> V{ValidationException?}
    V -- sim --> R422["422 {message, errors} (ERR-01, ERR-05)"]
    V -- não --> B{BusinessRuleException?}
    B -- sim --> RB["status da exceção {message} (ERR-09)"]
    B -- não --> A{AuthenticationException?}
    A -- sim --> R401["401 {message: Não autenticado.} (ERR-06)"]
    A -- não --> N{ModelNotFoundException, ou NotFoundHttpException sem mensagem própria?}
    N -- sim --> R404["404 {message: Recurso não encontrado.} (ERR-07)"]
    N -- não --> H{HttpException?}
    H -- sim --> RH["status mantido; {message} do código, ou o texto PT-BR do ERR-10"]
    H -- não --> D{APP_DEBUG?}
    D -- false --> R500["500 {message: Erro interno do servidor.} (ERR-08)"]
    D -- true --> RD[parent::render: detalhes de debug, só em dev]
```

---

## Code Reuse Analysis

### Existing Components to Leverage

| Component | Location | How to Use |
| --- | --- | --- |
| `Status` enum | `app/Enums/Status.php` | `Status::ACTIVE->value` / `Status::INACTIVE->value` no toggle (STS-04, STS-05) |
| Toggle de `RoleService`/`MenuService` | `app/Services/RoleService.php:78`, `app/Services/MenuService.php:117` | Mesmo padrão em `UserService` e `VolunteerService` |
| `Handler::render` | `app/Exceptions/Handler.php:61` | Já trata 422 e `BusinessRuleException`; ganha os ramos 401/404/500 |
| `AnimalService::find` | `app/Services/AnimalService.php:64` | O controller relê o animal depois do `changeStatus`, para a resposta ser igual ao `show` (STS-02) |
| `ApiJsonResponsesTest` | `tests/Feature/ApiJsonResponsesTest.php` | Ganha os testes ERR-06..08 ao lado dos de 401/404/422 |

### Integration Points

| System | Integration Method |
| --- | --- |
| `frontend-noxus` | Consome o contrato; adaptação na feature `nxf-70` |
| MySQL | Migration só de dados em `volunteers.status`; a coluna continua `tinyint(1)` |

---

## Components

### Toggle de status

- **Purpose**: Alternar ativo/inativo só pelo enum.
- **Location**: `app/Services/UserService.php:66`, `app/Services/VolunteerService.php:67`
- **Interfaces**: `changeStatus(string $id): User|Volunteer` (sem mudança de assinatura)
- **Reuses**: o padrão de `MenuService::changeStatus`

### Respostas de status

- **Location**: `app/Http/Controllers/VolunteerController.php:51`, `app/Http/Controllers/AnimalController.php:100`
- **Interfaces**: devolvem `new VolunteerResource(...)` e `new AnimalResource($this->animalService->find($id))`

### Regra arquitetural STS-05

- **Purpose**: Impedir número solto em comparação/atribuição de status.
- **Location**: `tests/Unit/StatusLiteralsTest.php`
- **Interfaces**: lê cada `app/**/*.php` e falha se uma linha casar um destes padrões, todos ancorados em `status` para não pegar código sem relação (ex.: o dígito do CNPJ em `app/Helpers/CnpjHelper.php:27`):
  - comparação: `status\s*(===|!==|==|!=)\s*[0-9]`
  - ternário de toggle: `status\s*(===|==)\s*\S+\s*\?\s*[0-9]\s*:\s*[0-9]`
  - `where` com número: `status['"]\s*,\s*[0-9]`
- **Também corrige**: `app/Models/User.php:96` (`->where('roles.status', 1)` → `Status::ACTIVE->value`), o único caso fora dos toggles que o padrão `where` pega

### Migration de dados do voluntário

- **Location**: `database/migrations/2026_12_26_000001_convert_volunteer_inactive_status.php`
- **up**: `UPDATE volunteers SET status = 2 WHERE status = 0` (VOL-01)
- **down**: `UPDATE volunteers SET status = 0 WHERE status = 2` (VOL-02)
- Também: `StoreUpdateVolunteerRequest` troca `boolean` por `integer` + `in:1,2` com a mensagem `O status é inválido.` (VOL-03); `VolunteersTableSeeder` troca `0` por `2`.

### Erros

- `app/Exceptions/Handler.php`: sobrescreve `unauthenticated()` (401, ERR-06) e `convertExceptionToArray()` (404, 405, 429, outros HTTP e 500; ERR-07, ERR-08, ERR-10). O Laravel só chama os dois no caminho JSON, depois do `prepareException` (que já transforma `ModelNotFoundException` em `NotFoundHttpException` e `AuthorizationException` em 403); o fluxograma descreve o resultado. Eles só valem quando `$this->shouldReturnJson($request, $exception)` é verdadeiro (rotas `api/*` ou cliente que pede JSON); fora disso tudo vai para `parent::render`, e o redirect web do 401 e as páginas de erro web não mudam.
- `app/Http/Middleware/CheckPermissions.php:17`: `error` → `message` (ERR-02).
- `app/Http/Controllers/AuthController.php:33,37`: `{message: "Email ou senha incorretos."}` e `{message: "Usuário inativo.", code: "inactive_user"}` (ERR-03, ERR-04).
- `app/Http/Controllers/UserController.php:67`: o `catch` relança `ValidationException::withMessages([$e->field => $e->getMessage()])` (ERR-05). O mesmo vale para `old_password`, que passa ao formato padrão junto.

---

## Error Handling

- O ramo 404 genérico só troca a mensagem quando ela não foi escrita pelo código: `ModelNotFoundException`, ou `NotFoundHttpException` de rota inexistente (mensagem `The route … could not be found.` ou vazia). Um `abort(404, 'texto')` mantém o texto. Hoje não há nenhum `abort(` em `app/`.
- Os 404 com mensagem própria (`UserController::show`, `RoleController::show`) respondem antes de chegar ao `Handler` e não mudam.
- O ramo `HttpException` (ERR-10) mantém a mensagem quando o código a escreveu (`abort(4xx, 'texto')`); quando a mensagem é a padrão do Symfony/Laravel ou vazia, troca pelo texto do ERR-10 conforme o status.
- O ramo 500 só age com `APP_DEBUG=false`; em dev os detalhes continuam, para depurar.

---

## Must never

| # | Mechanism |
| --- | --- |
| N2 | `CheckPermissions` monta `{message}` com o mesmo texto; o teste ERR-02 afirma a chave `message` e a ausência de `error` |
| N3 | A migration faz um `UPDATE` por valor (`0→2`), sem tocar `1` nem outra coluna; o teste VOL-01 cria voluntários `0` e `1` e compara cada linha antes e depois; o VOL-02 roda o `down` |
| N4 | O ramo 500 do `Handler` devolve um array literal com só `message` quando `APP_DEBUG=false`; o teste ERR-08 força `app.debug=false`, dispara uma exceção e afirma as chaves exatas do JSON |
| N5 | `AuthController::login` mantém status 401 e só troca a chave; os testes ERR-03 e ERR-04 cobrem os dois casos de falha, e o login certo segue coberto pela suíte atual |

---

## Risks & Concerns

| Concern | Location (file:line) | Impact | Mitigation |
| --- | --- | --- | --- |
| Testes atuais afirmam o formato antigo: `status => 0` depois do toggle, e a chave `error` no login e no 403 | `tests/Feature/VolunteerTest.php:124`, `tests/Feature/AuthTest.php:57`, `tests/Feature/AuthTest.php:72`, `tests/Unit/Middleware/CheckPermissionsTest.php:41` | Os 4 passam a falhar, porque o comportamento pedido mudou | Atualizar cada expectativa no slice do requisito que a muda (VOL-01/STS-04, ERR-03, ERR-04, ERR-02); é mudança de requisito (Q2, Q3), não enfraquecimento, e o commit diz isso |
| Coluna `volunteers.status` é `boolean` (`tinyint(1)`) | `database/migrations/2026_07_01_000024_create_volunteers_table.php:18` | O nome do tipo sugere 0/1 | O MySQL guarda `2` em `tinyint(1)`; trocar o tipo exige `doctrine/dbal`, que o projeto não tem. Fica o tipo, com um comentário na migration nova |
| O frontend lê `error` no 403 e no login | `frontend-noxus/src/boot/axios.js:20`, `frontend-noxus/src/pages/Login.vue:83` | Sem o `nxf-70`, o aviso do 403 cai no texto padrão, o login inativo vira "senha incorreta", e o formulário de voluntário (que envia `status: false` para inativo, `VolunteersForm.vue:40,126`) recebe 422 do VOL-03 ao salvar um inativo | Integrar o `nxf-70` junto: backend primeiro, frontend logo depois (AGENTS.md da raiz) |

---

## Tech Decisions (only non-obvious ones)

| Decision | Choice | Rationale |
| --- | --- | --- |
| Cast do atributo `status` para o enum no model | Não fazer; comparar com `Status::X->value` | O cast muda o tipo em filtros, DTOs, Resources e no login; a tarefa pede só a comparação |
| Tipo da coluna de voluntário | Manter `tinyint(1)` | Sem `doctrine/dbal`; o valor `2` cabe |
