# AGENTS.md — backend-noxus (Laravel 10 API)

REST API for **Noxus**, a management system for animal shelters / NGOs
(animals, health, adoptions, fostering, volunteers, donations, expenses,
kennels). The SPA that consumes it lives in the separate `frontend-noxus`
repository.

- Code, identifiers and docs in **English**; validation messages and seeded
  data in **PT-BR**.
- **Multi-tenant**: almost every record belongs to an `organization_id`.
  Never return or modify another organization's data.
- Not in production yet (as of 2026-12-21): edit migrations/seeders freely, no
  data backfills or deploy precautions unless the user says it went live.

## How to work on a task

1. Check `git status` first, so you don't mix your changes with existing ones.
2. Read the relevant docs and ADRs (table below), then copy an existing
   implementation of a similar resource.
3. Identify the affected layers and whether the API contract changes. A
   feature that touches the frontend needs the plan and contract approved by
   the user **before** writing code.
4. Make the smallest change that meets the requirement. Don't refactor
   unrelated code or introduce new patterns without a clear reason.
5. Add or update tests; run the **full** suite and `pint` (see *Tests*).
6. Review the final diff for unintended changes, then report what you did,
   the test results and any open limitations.

## Stack

PHP 8.1 · Laravel 10 · MySQL 5.7 · Redis · MinIO (S3) · JWT (`tymon/jwt-auth`)
· PHPUnit · Pint (StyleCI, Laravel preset). Everything runs in Docker.

## Commands

All PHP commands run **inside the `app` container**:

```bash
docker compose up -d        # API :8989, MySQL :3388, MinIO :9000
docker compose exec app bash

php vendor/bin/phpunit                          # full suite (or: composer test)
php vendor/bin/phpunit tests/Feature/AnimalTest.php
php vendor/bin/phpunit --filter test_name
composer test:coverage                          # coverage in coverage/html (PCOV)
./vendor/bin/pint                               # format code (config: pint.json)
./vendor/bin/pint --test                        # check only, exits non-zero on a diff
php artisan migrate --seed
```

From the host, prefix with `docker compose exec app …`.

- API: `http://localhost:8989/api/` · Swagger: `http://localhost:8989/api/documentation`
- Tests use the dedicated `noxus_testing` database.
- While the load-test env is on (`scripts/loadtest-env.sh up`) config is
  cached and PHPUnit refuses to run — run `scripts/loadtest-env.sh down` first.
- `pint.json` excludes `.docker/` (MySQL data owned by root): don't remove
  that entry, or pint crashes with "Permission denied".
- k6 load tests: `./k6/run.sh smoke|average-load|stress` (results in `docs/testes/`).

## Documentation — read before changing the matching area

| Need | Document |
|------|----------|
| Module plan and progress | `docs/roadmap.md` |
| Data model (`README.md` → `conventions.md` → `entities/`, `lookups.md`) | `docs/data-model/` |
| Why an invariant exists (ADRs) | `docs/decisions/` |
| Backend slice pattern | `docs/patterns/backend-vertical-slice.md` |
| Frontend slice pattern (used by `frontend-noxus`) | `docs/patterns/frontend-vertical-slice.md` |
| Share a demo via ngrok | `docs/playbooks/expose-with-ngrok.md` |

- The migrations in `database/migrations/` are the source of truth for the
  schema (the shelter tables start at `2026_07_01_*`; later ones such as
  `2026_07_14_*` kennels change it further). If a spec disagrees, the
  migration wins — fix the spec.
- **Read the relevant ADR before changing an invariant** (tenancy, adoptions
  not unique per animal, rescue 1:1, nullable `organization_id` on lookups,
  polymorphic documents…).

## Architecture — the vertical slice

Every resource follows **Controller → FormRequest → DTO → Service → Resource**.
Copy an existing slice (e.g. Animal, Kennel) rather than inventing a new shape.

To create a whole new org-scoped resource, follow the project skill
`.claude/skills/backend-resource/SKILL.md` (Claude Code loads it
automatically; other agents should read it). It adds the step-by-step
procedure, the approval stop and `scripts/check_resource.py`, which checks the
finished slice.

| Layer | Location | Rule |
|-------|----------|------|
| Route | `routes/api.php` | `check.permissions:<route>,<action>` middleware |
| Controller | `app/Http/Controllers/` | Thin: builds the DTO, calls the Service, returns a Resource |
| Request | `app/Http/Requests/<Resource>/` | `StoreUpdate*Request` + `Index*Request`; PT-BR `messages()`; sanitize in `prepareForValidation()` |
| DTO | `app/DTOs/<Resource>/` | Immutable; `fromRequest()` / `toArray()` |
| Service | `app/Services/` | Business logic **and `organization_id` scoping** |
| Resource | `app/Http/Resources/` | JSON shape of the response |
| Model | `app/Models/` | Mostly `SoftDeletes` |

## Multi-tenancy security

Tenant isolation is enforced in the Service layer. Each org-scoped Service
has a private `scoped()` query (`Model::query()->where('organization_id',
$this->organizationId())`) and an `organizationId()` helper returning
`auth()->user()?->organization_id` — see `AnimalService` / `KennelService`.
Every query in the Service starts from `scoped()`.

- **Never take `organization_id` from the request.** Set it from the
  authenticated user on create (see `AnimalService::create`).
- **Every read, update, delete and file access goes through the scoped
  query.** A record from another organization must return **404** (not found
  in the scoped query), not 403.
- **Validate related IDs against the organization**, not just existence:
  - org-scoped tables: `Rule::exists('donors', 'id')->where('organization_id', $orgId)->whereNull('deleted_at')`
  - lookups (nullable `organization_id`): accept rows where
    `organization_id` is `NULL` **or** equals `$orgId`.
  - A bare `exists:table,id` rule is a tenant leak for org-owned data.
- Nested routes (`animals/{animal}/images`) are scoped through the parent,
  which must belong to the organization. Options routes are scoped too.
- **Noxus (`role_id=1`) bypasses permission checks, not tenant isolation**:
  shelter services still scope by the Noxus user's own organization.

## Data integrity

- Wrap operations that modify several related records in `DB::transaction`
  (as in `AdoptionService`, `KennelStayService`, `FosterPlacementService`).
- Guard the real concurrency cases: kennel capacity, and at most one open
  stay / foster placement per animal. Check them inside the transaction,
  using `lockForUpdate()` on the rows that decide availability.
  **Known gap:** the existing services (`KennelStayService::assertCapacity`,
  `FosterPlacementService`) check inside a transaction but don't lock yet.
  New code must lock; fixing the existing checks is a separate task.
- Use foreign keys and DB constraints in migrations where they express an
  invariant.

## API contracts

Responses are a contract with the separate `frontend-noxus` repository.

- Don't change the shape of an existing response (fields, nesting, types)
  unless the user asks for it. If a change is needed, say which frontend
  services/pages are affected.
- Keep pagination (Laravel `paginate()` through Resources), filters and errors
  consistent with existing endpoints: errors are always JSON — 401, 403, 404,
  422 with `message` + `errors` (see `Exceptions/Handler.php`, `ApiJsonResponsesTest`).
- Expose only what the frontend needs through the Resource.

## Conventions for new resources

1. **Permissions** — authorize every route with
   `check.permissions:<route>,<action>` (`view` for reads, `create`/`update`
   for writes) plus matching `role_menu` grants. Noxus (`role_id=1`) bypasses
   all checks.
2. **Menus are seeded** — a `menus` row + `role_menu` grants (the frontend
   never hardcodes menus). Org-scoped shelter resources go under **Abrigo**
   (animal lifecycle) or **Financeiro** (donations, donors, expenses);
   global, Noxus-managed lookups go under **Configurações**.
3. **Statuses are lookup tables**, not booleans/enums: `<resource>_statuses`
   with nullable `organization_id`, `name`, `color`, `sort_order`,
   `is_default`, PT-BR defaults seeded in `DefaultLookupsSeeder` (like
   `animal_statuses`). Derived states stay computed, not stored.
4. **Host-gated options routes** — a select on a form must not require the
   listed resource's own permission. Add a host-prefixed route (e.g.
   `GET /animals/form-options`, `GET /adoptions/animal-options`) gated by the
   host's permission, returning slim `{id, name}` rows via an org-scoped
   `Service::options()`, declared **above** `/{id}`.
5. **Files go to MinIO** (presigned-private): upload with
   `$file->store("dir/{$orgId}/...", 's3')`; in the Resource return
   `Storage::disk('s3_public')->temporaryUrl($path, now()->addMinutes(30))`
   (`s3` = docker-internal endpoint, `s3_public` = browser-facing, signing
   only). Reference: `AnimalImageService` / `AnimalImageResource`.

## Tests

- Feature tests per resource in `tests/Feature/` (`<Resource>Test.php`); shared
  fixtures in `tests/Concerns/` (`BuildsAccessFixtures`, `AccessIds`).
- Every new endpoint needs tests for: happy path, validation errors, permission
  denied (403), **tenant isolation** (another org's record is invisible) and,
  for options routes, raw route 403 vs options route 200.
- Files: `Storage::fake('s3')` + `Storage::fake('s3_public')` and stub
  `buildTemporaryUrlsUsing(...)`. The container's GD lacks JPEG support, so use
  `UploadedFile::fake()->create('x.jpg', 200, 'image/jpeg')`, not `->image()`.
- Done means: the full suite passes and `./vendor/bin/pint --test` reports
  no file to fix (the whole codebase is pint-clean, keep it that way).

## Don'ts

- Don't put business logic or queries in controllers.
- Don't query shelter data without scoping by the user's organization.
- Don't set `APP_ENV=production` in `.env`: Laravel would load
  `.env.production`, which points at the production database.
- Don't commit `.env` files or credentials.
- Don't run `migrate:fresh` / `db:wipe` against the dev database without asking.
- Don't commit, push or open PRs unless the user asks.
