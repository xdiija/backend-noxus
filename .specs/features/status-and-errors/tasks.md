# Status e erros padronizados Tasks

**Approved**: 2026-12-26 - user: "criar o ERR-10 com esses textos, aprovo as fatias"
**Slice gate**: `docker compose exec -T app php vendor/bin/phpunit --testdox --filter '/test_(sts|vol|err)_[0-9]+/'`
**Run all**: `docker compose exec -T app php vendor/bin/phpunit --testdox --filter '/test_(sts|vol|err)_[0-9]+/'`
**Build**: `docker compose exec -T app ./vendor/bin/pint --test; docker compose exec -T app php vendor/bin/phpunit`

## Slices

- [x] **S1** Toggle do voluntário pelo enum, com a migration de dados e o Resource na resposta - STS-01, STS-04, VOL-01, VOL-02
  Where: `app/Services/VolunteerService.php`, `app/Http/Controllers/VolunteerController.php`, `app/Services/UserService.php`, migration `2026_12_26_000001_convert_volunteer_inactive_status`, `database/seeders/VolunteersTableSeeder.php`, `tests/Feature/VolunteerTest.php` (expectativa `0` → `2`), `tests/Feature/VolunteerStatusMigrationTest.php`
- [x] **S2** Validação e leitura do status do voluntário - VOL-03, VOL-04
  Where: `app/Http/Requests/Volunteer/StoreUpdateVolunteerRequest.php`, `tests/Feature/VolunteerTest.php`
- [x] **S3** Resposta do status de animal, regressão de users/roles/menus e a regra sem números soltos - STS-02, STS-03, STS-05
  Where: `app/Http/Controllers/AnimalController.php`, `app/Models/User.php:96`, `tests/Unit/StatusLiteralsTest.php`, `tests/Feature/{Animal,User,Role,Menu}Test.php`
- [x] **S4** `message` no 403, no login e na troca de senha - ERR-02, ERR-03, ERR-04, ERR-05
  Where: `app/Http/Middleware/CheckPermissions.php`, `app/Http/Controllers/AuthController.php`, `app/Http/Controllers/UserController.php`, `tests/Feature/AuthTest.php`, `tests/Unit/Middleware/CheckPermissionsTest.php` (expectativas `error` → `message`)
- [x] **S5** `Handler` com 401, 404 e 500 genéricos, e a regressão do 422 e da regra de negócio - ERR-01, ERR-06, ERR-07, ERR-08, ERR-09, ERR-10
  Where: `app/Exceptions/Handler.php`, `tests/Feature/ErrorResponsesTest.php`

## Handoff

**Settled mid-build:** none
**Dispatched:** Verifier at 012625c3a4caec4b063b5ba723d096dae5cd0053 (2026-12-26) - returned PASS
**Walked:** none
