---
name: backend-resource
description: Creates a new organization-scoped backend resource in backend-noxus (migration, model, request, DTO, service, resource, controller, routes, menu seeder, feature tests) following the Animal/Kennel vertical slice. Use when the user asks to create, add or scaffold a new resource, entity, CRUD or endpoint set, e.g. "crie o recurso X", "novo cadastro de Y", "adicionar CRUD de Z", "preciso registrar W no sistema". Do NOT use for child resources nested under another (e.g. animals/{id}/images), for frontend screens, or for changing an existing resource.
metadata:
  version: 1.0.0
---

# Backend resource

Build a complete, tenant-safe resource in backend-noxus — from the table to the passing tests — the same way the Kennel and Animal slices are built. The rules in `AGENTS.md` (multi-tenancy, data integrity, API contracts) apply throughout; this skill adds the procedure.

**Critical, in order of how often they go wrong:**

1. Every query goes through the Service's `scoped()`; `organization_id` comes from `auth()->user()`, never from the request or the DTO.
2. Related IDs pointing to org-owned tables or per-org lookups are validated with `Rule::exists(...)->where(organization_id ...)` — never a bare `exists:table,id`.
3. Nothing is written before the user approves the proposal in Step 2.
4. The resource isn't done until the full suite passes, `pint` is clean and `check_resource.py` reports 0 errors.

## Step 1: Gather the requirements

You need: the resource name (PT-BR label and English StudlyCase model, e.g. "Microchipagem" → `Microchipping`), its fields (type, required, unique per org?), relations to other tables, whether it has a workflow status, and which menu group it belongs to (**Abrigo** for animal lifecycle, **Financeiro** for money).

If the user gave only an idea ("preciso registrar microchipagens"), don't interrogate them field by field: propose a concrete design in Step 2 and let them correct it. Read `docs/data-model/README.md`, `docs/data-model/conventions.md` and any related entity spec in `docs/data-model/entities/` first, so the proposal fits the existing model. If the design touches an invariant, read the matching ADR in `docs/decisions/`.

## Step 2: Propose and wait for approval

Present, in PT-BR, one message with:

```
Recurso: <Label> (`<Model>`, tabela `<table>`, rota `/<route>`)

Campos
| campo | tipo | obrigatório | regra |
...

Relações: <fk> → <table> (org-scoped | lookup global | lookup por organização)
Status: <none | tabela `<resource>_statuses` com padrões: ...>

Contrato da API
GET    /api/<route>               ?per_page&filter&<filters>   → paginado
GET    /api/<route>/form-options                                → {data: {<lookups>}}
GET    /api/<route>/{id}
POST   /api/<route>                                             → 201
PUT    /api/<route>/{id}
DELETE /api/<route>/{id}                                        → 204
Erros: 401, 403 (sem permissão), 404 (inexistente ou de outra organização), 422 (validação)

Menu: <Grupo> → <Label> (ícone `<material-icon>`), Admin com acesso total
```

Then **stop and wait**. Only continue once the user approves (or adjust and re-present). Record the approved design in the matching domain spec in `docs/data-model/entities/` (e.g. `kennels.md`, `health.md`) — or a new `<domain>.md` — following the existing format, and keep `docs/data-model/schema.dbml` and `ERD.md` in sync.

## Step 3: Generate the slice

Read `docs/patterns/backend-vertical-slice.md` now — it is the reference for every layer below. Open the matching Kennel file (small CRUD) or Animal file (filters, transactions, status history) next to each file you write and mirror its structure; don't invent a new shape.

Create, in this order (follow the checklist at the end of the pattern doc):

1. Migration `database/migrations/<today YYYY_MM_DD>_00000N_create_<table>_table.php` (+ `<resource>_statuses` migration and `<Resource>StatusesTableSeeder` registered in `DefaultLookupsSeeder`, if it has a status). Unique-per-org columns get a composite `unique(['organization_id', ...])`.
2. Model — `use Auditable, SoftDeletes;`, `$fillable` with `organization_id`, `$casts`, typed relationships.
3. `app/Http/Requests/<Model>/StoreUpdate<Model>Request.php` and `Index<Models>Request.php` with PT-BR `messages()`.
4. `app/DTOs/<Model>/<Model>DTO.php` — no `organization_id`.
5. `app/Services/<Model>Service.php` — `scoped()`, `WITH`, `list/find/create/update/delete/options`, `DB::transaction` for multi-row writes, grouped `orWhere`.
6. `app/Http/Resources/<Model>Resource.php` — nested lookups via `whenLoaded`, dates via `DateHelper::toBR`.
7. `app/Http/Controllers/<Model>Controller.php` — thin, ETag on `index`, `formOptions` if the form needs lookups.
8. Route group in `routes/api.php` — `auth` + `check.permissions:<route>,<action>` on every route; options routes **above** `/{id}`; DELETE uses `update`.
9. Menu: add the entry to the domain's existing `*MenusSeeder` (e.g. `AnimalMenusSeeder` for Abrigo, `FinanceMenusSeeder` for Financeiro) or create one and register it in `DatabaseSeeder`.

## Step 4: Write the feature test

Create `tests/Feature/<Model>Test.php`, with `setUp()` modeled on `KennelTest` (roles, menu seeder, lookups). Cover at least: store sets the user's `organization_id` (and ignores one sent in the body); index returns only the user's organization; another org's record returns 404 on show/update/delete; 422 for invalid input, including a related ID from another organization; 403 for a role without the grant (call `User::forgetUserPermissionsCache()` after changing grants); options routes return 200 with only this resource's permission; destroy soft-deletes.

## Step 5: Validate

Run, and fix until all three are clean:

```bash
docker compose exec app php vendor/bin/phpunit                        # full suite, not just the new test
docker compose exec app ./vendor/bin/pint
python3 .claude/skills/backend-resource/scripts/check_resource.py <Model> [--route <route>]
```

`check_resource.py` runs on the host from the backend-noxus root; pass `--route` when the route isn't the kebab-case plural of the model. Treat its ERRORs as blocking; for WARNs, fix or explain why they don't apply. If the same failure persists after three fix attempts, stop and report it instead of working around it.

## Step 6: Report

Reply in PT-BR with: the files created/changed, the final API contract (routes, request fields, response shape — this is what the frontend will be built against), the test/pint/checker results, and anything left open. Don't commit — only when the user asks.

## Examples

**Idea only.** User: "preciso registrar as microchipagens dos animais". → Read the animal specs, propose `Microchipping` with `animal_id` (org-scoped, validated with `Rule::exists('animals')->where('organization_id', $orgId)`), `chip_number` (unique per org), `implanted_at`, `vet_name`, under Abrigo; host-gated `GET /microchippings/animal-options` for the animal select. Wait for approval, then Steps 3–6.

**Full spec.** User: "crie o recurso de fornecedores de ração: nome, CNPJ, telefone, ativo/inativo". → Propose `FeedSupplier` under Financeiro; flag that "ativo/inativo" is a status, so suggest a `feed_supplier_statuses` lookup (project rule) and confirm; CNPJ unique per org, sanitized with `CnpjHelper` in `prepareForValidation()` and validated with the existing rules in `app/Rules/`.

## Troubleshooting

- **PHPUnit refuses to run / hits the dev database:** the load-test env caches config. Run `scripts/loadtest-env.sh down`.
- **403 in your own test with an Admin user:** the menu seeder isn't seeded in `setUp()`, the route name in `check.permissions` doesn't match the menu route, or the permissions cache is stale (`User::forgetUserPermissionsCache()`).
- **`/form-options` returns 404 or hits `show`:** the options route is declared below `/{id}`.
- **`UploadedFile::fake()->image()` throws:** the container's GD has no JPEG support; use `UploadedFile::fake()->create('x.jpg', 200, 'image/jpeg')`.
