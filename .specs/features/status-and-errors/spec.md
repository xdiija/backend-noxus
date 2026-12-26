# Status e erros padronizados (nxb-92) Specification

**Approved**: 2026-12-26 - user: "criar o ERR-10 com esses textos, aprovo as fatias" (primeira aprovação: "aprovo os dois specs com esses textos")

## Problem Statement

Os 5 endpoints `PUT /api/{recurso}/{id}/status` respondem em formatos diferentes e comparam o status com números soltos. O voluntário guarda inativo como `0`, que o enum `Status` não conhece, e a API devolve `status.name = null`. As respostas de erro saem em 5 formatos (`message`, `error`, `errors` sem `message`), e o frontend não consegue ler todos do mesmo jeito.

## Goals

- [ ] Os 5 endpoints de status devolvem o recurso atualizado, no mesmo formato de `show`.
- [ ] Toda comparação e atribuição de ativo/inativo no backend passa pelo enum `App\Enums\Status`.
- [ ] Toda resposta de erro da API tem `message` (string PT-BR), e só o 422 tem `errors`.

## Out of Scope

| Feature | Reason |
| --- | --- |
| Migrar os formulários do frontend para um helper de erro | Feature `nxf-70` no `frontend-noxus` |
| Status de pagamento de despesas (`ExpenseController`) | Não é o toggle ativo/inativo; o usuário não pediu |
| Status de animal, adoção e canil (tabelas de lookup) | São listas por organização, não o enum `Status`; animals só muda o formato da resposta (STS-02) |
| Campo `code` em todos os erros | Só o login de usuário inativo ganha `code` (Q3) |

---

## Must never

| # | Must never | Criterion |
| --- | --- | --- |
| N2 | o 403 deixar de ter uma mensagem que o frontend mostra | ERR-02 |
| N3 | a migration perder ou inverter o status de algum voluntário | VOL-01 |
| N4 | um 500 expor stack trace ou mensagem interna em produção | ERR-08 |
| N5 | a mudança de formato quebrar o login | ERR-03 |

N1 (um erro do backend não chegar ao usuário) é do frontend: feature `nxf-70`.

## External behavior

None - nenhum serviço de terceiros é chamado; tudo roda no Laravel e no MySQL do projeto.

## Assumptions & Open Questions

| Assumption / decision | Chosen default | Rationale | Confirmed? |
| --- | --- | --- | --- |
| Os 404 com mensagem própria (`Usuário não encontrado ou inacessível.`, `Perfil não encontrado ou inacessível.`) | Mantêm o texto | Já seguem o formato `{message}` | y - Q3 delegated |

**Open questions:** none - all resolved or logged above.

## Answers

- Q1 resposta do changeStatus: "concordo com as outras recomendações" (recomendação: os 5 endpoints devolvem o recurso atualizado `{data: {...}}`) - criteria STS-01, STS-02, STS-03
- Q2 status do voluntário: "converter os dados" - criteria VOL-01, VOL-02, VOL-03, VOL-04
- Q3 formato único de erro: "concordo com as outras recomendações" (recomendação: `{message}` em todo 4xx/5xx, `errors` só no 422, 403 e login trocam `error` por `message`, `code: "inactive_user"` só no login inativo, 500 genérico em produção) - criteria ERR-01..ERR-08
- Q6 onde ficam os specs: "concordo com as outras recomendações" (recomendação: um spec por repositório, `.specs/` versionado) - AD-001
- Q7 o que nunca pode acontecer: "concordo com as outras recomendações" (N1..N5; N1 fica no nxf-70) - criteria ERR-02, VOL-01, ERR-08, ERR-03
- Q8 textos dos erros (401 `Não autenticado.`, 404 `Recurso não encontrado.`, 500 `Erro interno do servidor.`, login `Email ou senha incorretos.`): "aprovo os dois specs com esses textos" - criteria ERR-03, ERR-06, ERR-07, ERR-08
- R3 da revisão, erros HTTP restantes em inglês (405, 429, outros): "criar o ERR-10 com esses textos" - criteria ERR-10
- Usar enum para comparação: "padronizar respostas changeStatus, (usar enum para comparacao)" - criteria STS-04, STS-05


## User Stories

### P1: Status padronizado ⭐ MVP

**User Story**: Como frontend, quero que todo `PUT /{id}/status` devolva o recurso atualizado com `status.id` do enum, para atualizar a tela sem outra chamada e comparar pelo id.

**Why P1**: É o pedido principal da tarefa.

**Acceptance Criteria**:

1. **STS-01** WHEN um usuário autorizado chama `PUT /api/volunteers/{id}/status` THEN the system SHALL responder 200 com `{"data": VolunteerResource}`, no mesmo formato de `GET /api/volunteers/{id}`
2. **STS-02** WHEN um usuário autorizado chama `PUT /api/animals/{id}/status` com um `status_id` válido THEN the system SHALL responder 200 com `{"data": AnimalResource}` cujo `status.id` é o `status_id` enviado
3. **STS-03** WHEN um usuário autorizado chama `PUT /api/{users|roles|menus}/{id}/status` THEN the system SHALL responder 200 com `{"data": Resource}` (comportamento atual, mantido)
4. **STS-04** WHEN o status de um usuário, perfil, menu ou voluntário é alternado THEN the system SHALL gravar `2` (`Status::INACTIVE`) se estava `1` (`Status::ACTIVE`), e `1` em qualquer outro caso
5. **STS-05** The system SHALL comparar e atribuir ativo/inativo em `app/` só pelo enum `App\Enums\Status`, sem número solto (`status === 1`, `? 2 : 1`, `? 0 : 1`)

**Independent Test**: `PUT /api/volunteers/{id}/status` num voluntário ativo devolve `data.status = {id: 2, name: "Inativo"}`.

---

### P1: Voluntário no enum ⭐ MVP

**User Story**: Como administrador da ONG, quero ver "Inativo" na lista de voluntários, em vez de um campo em branco.

**Why P1**: Sem isso o STS-04 e o STS-05 não valem para voluntários.

**Acceptance Criteria**:

1. **VOL-01** WHEN a migration roda THEN the system SHALL gravar `2` em todo voluntário com status `0` e manter `1` em todo voluntário com status `1`, sem alterar nenhuma outra coluna
2. **VOL-02** WHEN a migration é revertida THEN the system SHALL gravar `0` em todo voluntário com status `2` e manter `1` nos com status `1`
3. **VOL-03** IF um voluntário é criado ou editado com `status` diferente de `1` ou `2` THEN the system SHALL responder 422 com `errors.status = ["O status é inválido."]`
4. **VOL-04** WHEN um voluntário inativo é lido THEN the system SHALL devolver `status = {"id": 2, "name": "Inativo"}`

**Independent Test**: depois da migration, `GET /api/volunteers` mostra os antigos `0` como `{id: 2, name: "Inativo"}`.

---

### P1: Erros num formato só ⭐ MVP

**User Story**: Como frontend, quero ler `message` em todo erro e `errors` só na validação, para mostrar a mensagem do backend com um único helper.

**Why P1**: É a segunda parte do pedido.

**Acceptance Criteria**:

1. **ERR-01** IF a validação de um request falha THEN the system SHALL responder 422 com `{"message": "Erro na validação dos dados.", "errors": {campo: [mensagens]}}` (comportamento atual, mantido)
2. **ERR-02** IF o usuário não tem a permissão da rota THEN the system SHALL responder 403 com `{"message": "Usuário sem permissão para acessar este recurso!"}` e sem a chave `error`
3. **ERR-03** IF o login recebe email ou senha errados THEN the system SHALL responder 401 com `{"message": "Email ou senha incorretos."}` e sem a chave `error`
4. **ERR-04** IF o login recebe credenciais certas de um usuário inativo THEN the system SHALL responder 401 com `{"message": "Usuário inativo.", "code": "inactive_user"}` e sem a chave `error`
5. **ERR-05** IF a troca de senha recebe um id diferente do usuário logado THEN the system SHALL responder 422 com `{"message": "Erro na validação dos dados.", "errors": {"id": ["ID diferente do usuário logado!"]}}`
6. **ERR-06** IF uma requisição à API chega sem token válido THEN the system SHALL responder 401 com `{"message": "Não autenticado."}`
7. **ERR-07** IF a rota ou o registro pedido não existe e o código não definiu outra mensagem THEN the system SHALL responder 404 com `{"message": "Recurso não encontrado."}`
8. **ERR-08** IF uma exceção não tratada ocorre WHILE `APP_DEBUG=false` THEN the system SHALL responder 500 com apenas `{"message": "Erro interno do servidor."}`, sem `exception`, `file`, `line` ou `trace`
9. **ERR-09** IF uma regra de negócio é violada (`BusinessRuleException`) THEN the system SHALL responder com o status da exceção e `{"message": <mensagem da regra>}` (comportamento atual, mantido)
10. **ERR-10** IF outro erro HTTP ocorre numa rota da API sem mensagem escrita pelo código THEN the system SHALL manter o status e responder `{"message": "Método não permitido."}` no 405, `{"message": "Muitas requisições. Tente novamente em instantes."}` no 429 e `{"message": "Erro na requisição."}` nos demais

**Independent Test**: um usuário sem permissão chama uma rota protegida e recebe `{"message": "Usuário sem permissão para acessar este recurso!"}` com 403.

---

## Sources

- Ticket nxb-92 (backend) e nxf-70 (frontend) - escopo da tarefa
- `app/Exceptions/Handler.php`, `app/Http/Middleware/CheckPermissions.php`, `app/Http/Controllers/AuthController.php` - os formatos de erro atuais
- `frontend-noxus/.specs/features/status-and-errors/spec.md` - o lado do frontend, que consome este contrato
