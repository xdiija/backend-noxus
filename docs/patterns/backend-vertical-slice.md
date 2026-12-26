# Backend Development Patterns (Vertical Slice)

How a resource is built end-to-end in this codebase. Every shelter resource
follows this layering.

**Reference implementations** — copy these, not older slices:

| Slice | Use it for |
|-------|-----------|
| **Animal** (`AnimalController`, `AnimalService`, `AnimalTest`…) | The full shape: filters, eager loading, `form-options`, `options()`, transactions, status history |
| **Kennel** (`KennelController`, `KennelService`, `KennelTest`…) | A small org-scoped CRUD with a per-org **status lookup** (`kennel_statuses`) |

> ⚠️ `users` and `roles` predate the shelter module and are **not**
> organization-scoped — don't copy them for tenant data. See
> [Organization scoping](#organization-scoping) and
> [ADR-0001](../decisions/0001-multi-tenancy-org-scoping.md).

## Layers & responsibilities

Request flow: **Route → Controller → FormRequest → DTO → Service → Model → Resource → Response**

| Layer | Location | Responsibility | Must NOT |
|-------|----------|----------------|----------|
| Migration | `database/migrations/` | Table, FKs, indexes, `softDeletes()`. | Hold data fixes (no production data yet). |
| Model | `app/Models/<Model>.php` | Eloquent mapping, relationships, casts, `SoftDeletes`, `Auditable`, accessors. | Contain cross-entity workflow logic. |
| FormRequest | `app/Http/Requests/<Resource>/` | Validation + input sanitization + PT-BR messages. | Persist or transform for storage. |
| DTO | `app/DTOs/<Resource>/<Resource>DTO.php` | Typed, immutable carrier from request → service. | Contain business logic, touch the DB, or carry `organization_id`. |
| Service | `app/Services/<Resource>Service.php` | All business logic, Eloquent access and **org scoping**; returns models/paginators. | Know about HTTP (requests/responses). |
| Resource | `app/Http/Resources/<Resource>Resource.php` | Shape the JSON response (dates, nested lookups). | Contain business logic or DB queries. |
| Controller | `app/Http/Controllers/<Resource>Controller.php` | Orchestrate: build DTO, call Service, wrap result in a Resource. | Query models, contain business rules, or validate. |
| Route | `routes/api.php` | Map URL → action with `auth` + `check.permissions`. | Contain logic. |
| Menu seeder | `database/seeders/<Domain>MenusSeeder.php` | Sidebar entry + `role_menu` grants. | Be skipped — the frontend never hardcodes menus. |

Supporting pieces: `app/Enums/` (e.g. `Status` with `label()`), `app/Helpers/`
(`DateHelper::toBR`, `CpfHelper`, `CnpjHelper`, `PhoneHelper`),
`app/Rules/` (`CpfRule`, `CnpjRule`, `PhoneRule`), `app/Models/Concerns/Auditable`.

## Migration conventions

- Tenant-owned tables: `$table->foreignId('organization_id')->constrained()->cascadeOnDelete();`
- Lookup FKs: `foreignId('status_id')->constrained('<resource>_statuses')`;
  optional relations `->nullable()->constrained()->nullOnDelete()`.
- `timestamps()` + `softDeletes()`.
- Uniqueness that is per organization goes in a composite index
  (`unique(['organization_id', 'cpf'])`), never a global one.
- Not in production yet: edit the original migration instead of adding
  "alter" migrations, unless the user says otherwise.

## Model conventions

- `use Auditable, SoftDeletes;` — `Auditable` writes `audit_logs` on
  create/update/delete (Module 7).
- `$fillable` includes `organization_id` (the Service sets it).
- `$casts` for dates and booleans.
- Typed relationships (`BelongsTo`, `HasMany`…); lookup FKs named explicitly
  (`belongsTo(AnimalStatus::class, 'status_id')`).
- Derived values are accessors, never stored (e.g. `age` from
  `estimated_birth_date`, ADR-0006).

## FormRequest conventions

- One folder per resource: `app/Http/Requests/<Resource>/`.
- **Two request classes**:
  - `StoreUpdate<Resource>Request` — shared by store **and** update.
  - `Index<Resources>Request` — `per_page` (`integer|min:1|max:100`),
    `filter`, and resource filters; defaults (`per_page` 10, `filter` '')
    applied in `passedValidation()`.
- `authorize(): bool` returns `true` (authorization lives in
  `check.permissions` middleware).
- **Related IDs are validated against the organization** (see
  [Organization scoping](#organization-scoping)):
  - org-owned table: `Rule::exists('donors', 'id')->where('organization_id', $orgId)->whereNull('deleted_at')`
  - per-org lookup: `Rule::exists('kennel_statuses', 'id')->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $orgId))`
  - Noxus-managed global lookups (`species`, `breeds`, `animal_sizes`,
    `animal_statuses`, `tags` — ADR-0008) have no org rows, so
    `exists:table,id` is fine for them.
- Unique rules: `Rule::unique('table')->where('organization_id', $orgId)->ignore($this->id)`.
- Sanitize input in `prepareForValidation()` (e.g. strip CPF/phone masks via
  Helpers) before rules run.
- `messages()` returns **Portuguese** validation messages.

## DTO conventions

- `app/DTOs/<Resource>/<Resource>DTO.php`, one per resource.
- Immutable: `public readonly` promoted constructor properties, typed.
- `public static function fromRequest(StoreUpdate<Resource>Request $request): self`
  builds from `$request->validated()` with named arguments, casting types
  (`(int)`, `(bool)`, `?? null` for optional fields).
- `public function toArray(): array` produces the model-ready payload.
- **No `organization_id`** — the Service adds it on create from the
  authenticated user, so it can't be spoofed from the request body.

## Service conventions

- `app/Services/<Resource>Service.php`, constructor-injectable, no HTTP types.
- Standard methods: `list(int $perPage, string $filter, …filters): LengthAwarePaginator`,
  `find(string $id)`, `create(<Resource>DTO $dto)`, `update(string $id, <Resource>DTO $dto)`,
  `delete(string $id): void`, plus `options()` and domain actions
  (`changeStatus`, `adopt`/`return`…).
- Every query starts from `scoped()` (see below) and uses `findOrFail`.
- `private const WITH = [...]` lists the relationships eager-loaded for every
  read, so the Resource can nest lookups without N+1 queries.
- Filters: `->when($statusId, fn ($q) => $q->where('status_id', $statusId))`;
  a text filter with `orWhere` **must be grouped** in a nested `where(fn ...)`
  so it can't escape the organization scope. Order with `latest('id')`.
- `options(string $filter = '', int $limit = 20)` returns slim
  `['id' => …, 'name' => …]` rows for host-gated selects.
- Writes that touch more than one row/table run in `DB::transaction`.
- **This is where shelter business rules live** — e.g. "one active adoption
  per animal" (ADR-0002), writing `animal_status_history` on a status change,
  closing an open kennel stay when an animal leaves the shelter.
- Soft deletes don't fire FK cascades: if children surface elsewhere,
  soft-delete them explicitly in `delete()` (see `AnimalService::delete`).

## Resource conventions

- `app/Http/Resources/<Resource>Resource.php`, `toArray(Request): array`.
- Dates with `DateHelper::toBR(...)`; include `created_at` / `updated_at`.
- Lookup FKs return the nested lookup Resource (`{id, name, color?}`) via
  `whenLoaded()`, never the raw id.
- Never expose `organization_id` or internal fields the frontend doesn't use.

## Controller conventions

- Thin. Constructor property promotion to inject the Service:
  `public function __construct(protected KennelService $kennelService) {}`
- Actions: `index`, `store`, `show`, `update`, `destroy`, plus `formOptions`,
  `<x>Options` and domain actions.
- `store`/`update`: `new XResource($this->service->create(XDTO::fromRequest($request)))`.
- `index` returns a Resource collection with **ETag / 304** support:
  ```php
  $response = KennelResource::collection(
      $this->kennelService->list($request->input('per_page'), $request->input('filter'))
  )->response();
  $response->setEtag(md5($response->getContent()));
  $response->isNotModified($request);
  return $response;
  ```
- `formOptions` bundles the lookups the form needs in one payload:
  `response()->json(['data' => ['statuses' => …, 'sizes' => …]])`.
- `destroy` → `response()->noContent()`. Domain actions → a PT-BR JSON message.

## Route conventions

```php
Route::prefix('kennels')->middleware('auth')->controller(KennelController::class)->group(function () {
    Route::get('/', 'index')->middleware('check.permissions:kennels,view');
    // Options routes go ABOVE /{id}, gated by this resource's permission.
    Route::get('/form-options', 'formOptions')->middleware('check.permissions:kennels,view');
    Route::get('/{id}', 'show')->middleware('check.permissions:kennels,view');
    Route::post('/', 'store')->middleware('check.permissions:kennels,create');
    Route::put('/{id}', 'update')->middleware('check.permissions:kennels,update');
    Route::delete('/{id}', 'destroy')->middleware('check.permissions:kennels,update');
});
```

- Reads use `view`; create uses `create`; update **and delete** use `update`.
- The permission name is the menu route without the leading slash
  (`/kennels` → `kennels`).
- **Host-gated options:** a select on resource A's form that lists resource B
  gets a route under A gated by A's permission (e.g.
  `GET /adoptions/animal-options` → `check.permissions:adoptions,view`), so a
  user with only A's menu can still fill the form.

## Menu seeder

Each navigable resource is seeded, idempotently, in a `<Domain>MenusSeeder`
registered in `DatabaseSeeder` (see `AnimalMenusSeeder`, `KennelsMenusSeeder`):

1. `updateOrInsert` the parent group (`route = null`): **Abrigo** for the
   animal lifecycle, **Financeiro** for donations/donors/expenses,
   **Configurações** only for Noxus-managed global lookups.
2. `updateOrInsert` the child menu keyed by `route` (`/kennels`) with `name`
   (PT-BR), `icon` (Material icon), `parent_id`, `order`, `status = 1`,
   `exclusive_noxus = 0`.
3. Grant `Role::ADMIN_ROLE` `can_view/can_create/can_update = 1` in
   `role_menu`. Noxus (`role_id = 1`) bypasses checks and needs no grant.

## Status fields

Model workflow statuses as a lookup table, not a boolean/enum:
`<resource>_statuses` with nullable `organization_id`, `name`, `color`,
`sort_order`, `is_default`; PT-BR defaults in a `<Resource>StatusesTableSeeder`
(see `KennelStatusesTableSeeder`) registered in `DefaultLookupsSeeder`. The Service resolves the default
(`is_default`) when none is sent and reads statuses with
`whereNull('organization_id')->orWhere('organization_id', $orgId)`.
Derived states (e.g. "occupied" from open stays vs capacity) are computed.

## Organization scoping

For every shelter resource (ADR-0001):

1. **Read:** a private `scoped()` helper —
   `Model::query()->where('organization_id', $this->organizationId())` — is
   the start of every query (`list`, `find`, `update`, `delete`, `options`,
   domain actions). A record from another org is therefore a **404**.
2. **Write:** `create` merges `['organization_id' => $this->organizationId()]`
   (from `auth()->user()->organization_id`) into the DTO payload; it is never
   accepted from the request, and `update` never changes it.
3. **Related IDs and uniqueness:** validated against the organization (see
   FormRequest conventions) and composed with `organization_id` in DB indexes.
4. **Noxus bypasses permissions, not tenancy:** services still scope by the
   Noxus user's own organization.

## Tests

One feature test per resource: `tests/Feature/<Resource>Test.php` with
`RefreshDatabase`. In `setUp()`, insert the Noxus/Admin roles, seed the menu
seeder (so `check.permissions` passes for Admin) and the lookups the form needs
(see `AnimalTest`, `KennelTest`). Required cases:

- **store** creates the row with the authenticated user's `organization_id`
  (and ignores an `organization_id` sent in the body).
- **index** is scoped to the organization; filters work together (AND).
- **another org's record** returns 404 on show/update/delete.
- **validation** returns 422 for missing/invalid fields, including a related ID
  from another organization.
- **permissions**: a role without the grant gets 403; options routes return
  200 with only the host permission.
- **destroy** soft-deletes.

## Checklist — adding a new shelter resource

1. Spec: add/update the domain spec in `docs/data-model/entities/` (e.g. `kennels.md`) plus `schema.dbml` / `ERD.md`.
2. Migration (+ `<resource>_statuses` table and seeder, registered in
   `DefaultLookupsSeeder`, if it has a status).
3. Model — `Auditable`, `SoftDeletes`, `$fillable`, `$casts`, relationships.
4. `StoreUpdate<Resource>Request` + `Index<Resources>Request` (org-aware
   `exists`/`unique`, PT-BR messages).
5. `<Resource>DTO` (`fromRequest`, `toArray`; **no** `organization_id`).
6. `<Resource>Service` (`scoped()`, `WITH`, CRUD, `options()`, transactions).
7. `<Resource>Resource` (nested lookups via `whenLoaded`, `DateHelper::toBR`).
8. `<Resource>Controller` (thin, ETag on `index`, `formOptions` if needed).
9. Routes in `routes/api.php` (`auth` + `check.permissions`, options above `/{id}`).
10. Menu seeder + registration in `DatabaseSeeder`.
11. `tests/Feature/<Resource>Test.php` with the required cases above.
12. Full suite green and `./vendor/bin/pint` clean.
