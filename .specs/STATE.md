# STATE

## Decisions

### AD-001
- **Decision**: Uma feature que toca os dois repositórios tem um spec em cada um, com o mesmo nome de pasta; o do backend define o contrato da API e o do frontend o consome. `.specs/` é versionado nos dois.
- **Reason**: `check_proofs.py` roda no `HEAD` de um repositório só, e os PRs de cada repositório são integrados separadamente (backend primeiro).
- **Trade-off**: O contrato fica num repositório e o frontend aponta para ele, em vez de um spec único.
- **Scope**: todas as features de `backend-noxus` e `frontend-noxus`
- **Date**: 2026-12-26
- **Status**: active

## Testing

> From `backend-noxus/AGENTS.md` (Tests, Commands), `phpunit.xml`, `tests/Feature/*Test.php`, `tests/Unit/` - confirmed with the tasks of status-and-errors.

| Code layer | Test type | Depth | Location | Command |
| --- | --- | --- | --- | --- |
| Route + service + DB | feature (PHPUnit, `RefreshDatabase`, banco `noxus_testing`) | todo endpoint: caminho feliz, validação, permissão, isolamento por organização | `tests/Feature/<Resource>Test.php` | `docker compose exec -T app php vendor/bin/phpunit <file>` |
| Middleware, helper, regra arquitetural | unit (PHPUnit) | todos os ramos | `tests/Unit/` | `docker compose exec -T app php vendor/bin/phpunit <file>` |
| Migration de dados | feature | cada valor antes/depois, `up` e `down` | `tests/Feature/` | idem |

- Teste com requisito: método `test_<id em minúsculas, com _>_<descrição>` (ex.: `test_err_02_...`; o Pint exige minúsculas) e atributo `#[TestDox('ERR-02 ...')]`, para o `--testdox` imprimir o ID.
- Todo comando roda no container `app` (`docker compose up -d`). Com o ambiente de carga ligado o PHPUnit recusa rodar: `scripts/loadtest-env.sh down` antes.

## Handoff
