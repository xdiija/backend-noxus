# Roteiro da apresentação (N3 — Testes de Software)

Duração sugerida: **20–25 min** + perguntas. A ordem importa: os testes do
PHPUnit precisam do ambiente de **desenvolvimento**, e o k6 do ambiente de
**carga**. Por isso primeiro vêm os testes unitários e depois o k6.

## Antes da apresentação (no dia anterior)

- [ ] `docker compose up -d` e conferir que todos os containers estão no ar
      (`docker compose ps`).
- [ ] `docker compose exec app composer test:coverage`: deixa o relatório
      `coverage/html/index.html` pronto e confirma os 340 testes passando.
- [ ] `docker pull grafana/k6:1.0.0`, para não depender da internet na hora.
- [ ] Abrir no navegador, em abas separadas:
  - `coverage/html/index.html` (cobertura)
  - `docs/testes/resultados/average-load-report.html`
  - `docs/testes/resultados/stress-5-workers-report.html`
  - `docs/testes/resultados/stress-16-workers-report.html`
- [ ] Deixar `./scripts/loadtest-env.sh down` aplicado (ambiente de dev).
- [ ] Terminal com fonte grande, já na pasta `backend-noxus`.

## 1. Contexto (2 min)

- O que é o projeto: API REST em Laravel para abrigos de animais.
- Recurso escolhido para o trabalho: **Animais**, o CRUD mais completo
  (validação, regras de negócio, histórico de status, isolamento por ONG).
- Arquitetura em camadas: **Controller → FormRequest (validação) → DTO →
  Service (regras) → Resource (JSON)**. Ela facilita os testes unitários:
  cada camada é testada isolada.

## 2. Demonstração do CRUD (3 min)

```bash
PAUSE=1 ./scripts/demo-crud.sh
```

Com ENTER, passo a passo, mostrar os códigos REST:

| Passo | Mostra |
|-------|--------|
| Sem token | `401` |
| Listar | `200`, resposta paginada (`data`, `meta`) |
| Dados inválidos | `422` com a mensagem de cada campo |
| Criar | `201 Created` |
| Consultar / atualizar | `200` |
| Excluir | `204 No Content` |
| Consultar excluído | `404` |

Mencionar também o `403`: um perfil sem permissão recebe 403, e isso é testado
em `CheckPermissionsTest`. A tabela completa está em
[crud-animais.md](crud-animais.md).

## 3. Testes unitários e cobertura (6 min)

```bash
docker compose exec app php vendor/bin/phpunit --testsuite Unit --testdox
```

- Mostrar a saída em formato de frases (`--testdox`): cada teste descreve um
  cenário de **sucesso**, **falha** ou **validação**.
- Abrir 2 ou 3 testes no editor, como exemplos de cada tipo:
  - `tests/Unit/Helpers/CpfHelperTest.php`: *data providers* com CPFs válidos
    e inválidos (validação).
  - `tests/Unit/Controllers/AnimalControllerTest.php`: o Service é um
    **mock**; o controller é testado sem banco (sucesso e propagação do 404).
  - `tests/Unit/Middleware/CheckPermissionsTest.php`: usuário sem permissão
    → `403` e o controller **não** é executado (falha).

```bash
docker compose exec app composer test:coverage
```

- Mostra 340 testes passando e o resumo: **94,86% das linhas**.
- Abrir `coverage/html/index.html`: navegar até `Services/AnimalService.php`
  (100%) e mostrar as linhas verdes.
- Explicar o escopo: o `app/` inteiro, exceto o código de estrutura gerado
  pelo Laravel (lista no `phpunit.xml`).

## 4. Testes de carga com k6 (8 min)

```bash
./scripts/loadtest-env.sh up      # ~10 s; mostra as verificações ✔
./k6/run.sh smoke                 # 1 min, ao vivo
```

- Enquanto o smoke roda, abrir <http://localhost:5665> (painel ao vivo).
- Mostrar no editor:
  - `k6/lib/config.js`: **thresholds** (falhas < 1%, p95 < 500 ms para leitura
    e < 800 ms para escrita, também por endpoint).
  - `k6/lib/api.js`: os **checks** de cada resposta.
  - `k6/tests/average-load.js` e `stress.js`: os estágios (VUs × tempo) e a
    justificativa no cabeçalho.
- Explicar de onde vieram os números: a **sondagem de capacidade** mostrou o
  "joelho" em ~60 req/s. Por isso a carga média tem 30 VUs (~50% da
  capacidade) e o stress vai de 1× a 4× (30 → 120 VUs).
- Average load (13 min) e stress (18 min) não cabem ao vivo. Mostrar os
  **relatórios gravados** (`docs/testes/resultados/*-report.html`).

## 5. Resultados e análise (5 min)

Usar as tabelas de [resultados-testes-de-carga.md](resultados-testes-de-carga.md):

1. **Comparação dos três testes:** smoke e average load com folga (p95 de 52
   e 85 ms); no stress a vazão **trava em ~68 req/s** e o p95 sobe para 1,9 s.
   **Zero falhas** em todos os testes.
2. **Gargalo 1, o PHP-FPM com 5 processos.** As evidências:
   - o próprio log: `server reached pm.max_children setting (5)`;
   - CPU sobrando (2,9 de 8 threads);
   - **todos os endpoints com o mesmo p95**, sinal de espera na fila, não de
     consulta lenta;
   - 5 ÷ 0,07 s ≈ 70 req/s.
3. **Melhoria aplicada:** 16 processos. No stress, o p95 caiu **41%** e, com
   120 VUs, a vazão subiu **32%**. Mostrar o HTML do stress 5 × 16 workers
   lado a lado.
4. **Gargalo 2, a CPU do notebook** (4 núcleos físicos, divididos com o
   MySQL e o próprio k6).
5. **Oportunidades de melhoria:** escala horizontal, cache dos dados de
   referência, evitar o `count(*)` por página e menos trabalho por requisição
   autenticada.

```bash
./scripts/loadtest-env.sh down    # ao terminar
```

## Perguntas prováveis

| Pergunta | Resposta curta |
|----------|----------------|
| Por que testes de Feature contam como "unitários"? | O enunciado pede testes com a ferramenta da tecnologia; o PHPUnit cobre os dois tipos. Há 80 testes unitários puros (com mocks, sem banco) e 260 de endpoint, que validam sucesso, falha e validação via HTTP. A lógica com banco é testada com banco real; *mockar* o Eloquent daria testes frágeis. |
| Por que excluir arquivos da cobertura? | São código gerado pelo Laravel, sem regra de negócio (kernels, providers, middlewares padrão). A lista é explícita no `phpunit.xml`, e o CRUD avaliado tem 100%. |
| Por que o p95 e não a média? | A média esconde a cauda lenta. O p95 garante a experiência de 95% dos usuários. |
| Por que 30 VUs como carga média? | ~50% da capacidade medida na sondagem: uso normal com folga para picos. |
| O resultado vale para produção? | Os valores absolutos dependem do hardware (notebook, k6 na mesma máquina). O comportamento (onde e por que satura) se repete. Está nas limitações do relatório. |
| Por que não aumentar ainda mais os workers? | Com 16 o limite passou a ser a CPU. Mais processos só disputariam os mesmos 4 núcleos. |
| Como o k6 autentica? | Login uma vez no `setup()`; o JWT vem do cookie `token` e vai no cabeçalho `Authorization` de todos os VUs. |
| O teste suja o banco? | Não: cada ciclo de escrita exclui o animal que criou, e a massa fica numa organização própria, recriada a cada `loadtest-env.sh up`. |
