# CRUD de Animais — endpoints REST

Recurso principal usado na demonstração do trabalho de Testes de Software
(testes unitários + testes de carga com k6).

Base URL: `http://localhost:8989/api`

## Autenticação

`POST /auth/login` com `{"email": "...", "password": "..."}`.

O JWT **não** vem no corpo da resposta: ele é devolvido no cookie `HttpOnly`
`token` (cabeçalho `Set-Cookie`). Clientes que não usam cookies (curl, k6)
podem ler esse valor e enviá-lo como `Authorization: Bearer <token>`.

## Endpoints

| Operação   | Método e rota          | Sucesso          | Erros possíveis                          |
|------------|------------------------|------------------|------------------------------------------|
| Listar     | `GET /animals`         | `200 OK`         | `401`, `403`, `422` (filtro inválido)    |
| Consultar  | `GET /animals/{id}`    | `200 OK`         | `401`, `403`, `404`                      |
| Criar      | `POST /animals`        | `201 Created`    | `401`, `403`, `422`                      |
| Atualizar  | `PUT /animals/{id}`    | `200 OK`         | `401`, `403`, `404`, `422`               |
| Excluir    | `DELETE /animals/{id}` | `204 No Content` | `401`, `403`, `404`                      |

Endpoints auxiliares do mesmo recurso:

| Operação                     | Método e rota                | Sucesso  |
|------------------------------|------------------------------|----------|
| Opções do formulário         | `GET /animals/form-options`  | `200 OK` |
| Opções de status             | `GET /animals/status-options`| `200 OK` |
| Alterar status (subrecurso)  | `PUT /animals/{id}/status`   | `200 OK` |

`GET /animals` aceita `per_page`, `page`, `filter`, `status_id`, `species_id`,
`sex` e `size_id`, e devolve um `ETag`: se o cliente reenviar
`If-None-Match`, a API responde `304 Not Modified`.

## Significado dos códigos de erro

| Código | Quando ocorre                                                                 |
|--------|-------------------------------------------------------------------------------|
| `401`  | Sem token, token inválido ou expirado.                                        |
| `403`  | Usuário autenticado, mas o perfil não tem a permissão exigida pela rota.      |
| `404`  | Registro inexistente, excluído (soft delete) ou de outra organização.         |
| `422`  | Dados inválidos (validação) ou regra de negócio violada. Corpo: `{"message", "errors": {campo: [mensagens]}}`. |

Todas as respostas de `/api/*` são JSON, mesmo sem o cabeçalho
`Accept: application/json` (coberto por `tests/Feature/ApiJsonResponsesTest.php`).

## Exemplo de corpo (criar/atualizar)

```json
{
  "name": "Rex",
  "species_id": 1,
  "size_id": 1,
  "status_id": 1,
  "birth_date_is_estimated": false,
  "neutered": false
}
```

Campos obrigatórios: `name`, `species_id`, `size_id`, `status_id`,
`birth_date_is_estimated`, `neutered`. Os IDs válidos vêm de
`GET /animals/form-options`.
