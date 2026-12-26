# Status e erros padronizados verification

verified_sha: 012625c3a4caec4b063b5ba723d096dae5cd0053
**Verdict**: PASS
**Proofs**: `proofs.md` at 012625c
**Verifier**: independent sub-agent (author != verifier)

## Findings

None - probes run (PHPUnit against noxus_testing, at code 012625c): migration up/down on a soft-deleted row with an old updated_at (0->2->0, deleted_at/updated_at untouched); volunteer update with status true/false/"2"/2/0/3/"1.0"/"abc"/null (only 1/2/true/"2" accepted, the rest 422 "O status é inválido."/"obrigatório"); volunteer toggle from a legacy 0 -> 1 -> 2 -> 1, each response byte-equal to GET show; APP_DEBUG=false on POST /api/auth/{me,logout,refresh} with no token, bad Bearer, garbage cookie, Accept text/html -> 401 {"message":"Não autenticado."}; empty login -> 401 {"message":"Email ou senha incorretos."}; GET /api/auth/login -> 405 {"message":"Método não permitido."}.

## Notes

- The dev database has not run `2026_12_26_000001_convert_volunteer_inactive_status` yet (`migrate:status` Pending; one volunteer still at status 0). Run `php artisan migrate` before exercising the UI; the code is right, the environment is behind.
- The stack trace in the `proofs.md` output is the exception `report()` writing to the log/stderr during ERR-08, not the response body: the test asserts the exact JSON and that `segredo` is absent.
- `Handler::hasFrameworkMessage` does not cover the other framework 404 texts from `prepareException`: `RecordsNotFoundException` ("Not found."), `SuspiciousOperationException` ("Bad hostname provided."), `BackedEnumCaseNotFoundException` ("Case [...] not found..."), nor an `AuthorizationException` with a status and no message (Symfony status text, e.g. "Not Found"). Those would come out in English. Nothing in `app/` triggers them today (no `sole()`, no enum route binding, no `denyAsNotFound`), so it was not probed.
- Volunteer `status: true` passes the new rule and is stored as 1; `false` now gets 422. The frontend (nxf-70) has to send 1/2 instead of booleans.
- The dev API at http://localhost:8989 returned an nginx "400 Bad Request" HTML page for every curl, so all probes ran through PHPUnit instead.
