# Roteiro da apresentação (N3 — Testes de Software)

Duração: **~17 min** (limite do enunciado: 15–20 min), com ~3 min de folga,
mais as perguntas. A ordem importa: os testes do PHPUnit precisam do ambiente
de **desenvolvimento**, e o k6 do ambiente de **carga**. Por isso primeiro vêm
os testes unitários e depois o k6.

O que poupa tempo: **nada de esperar na frente da plateia.** A cobertura roda
num segundo terminal desde o início, e o smoke do k6 roda enquanto os scripts
e os resultados são explicados.

| Seção | Tempo |
|-------|------:|
| 1. Contexto (e a cobertura já iniciada em paralelo) | 1,5 min |
| 2. Demonstração do CRUD | 2,5 min |
| 3. Testes unitários e cobertura | 4 min |
| 4. k6 ao vivo, resultados e análise | 9 min |
| **Total** | **~17 min** |

## Antes da apresentação (no dia anterior)

- [ ] `docker compose up -d` e conferir que todos os containers estão no ar
      (`docker compose ps`).
- [ ] `docker compose exec app composer test:coverage`: confirma os 380 testes
      passando e deixa um relatório `coverage/html/index.html` de reserva.
- [ ] `docker pull grafana/k6:1.0.0`, para não depender da internet na hora.
- [ ] Abrir no navegador, em abas separadas:
  - `coverage/html/index.html` (cobertura; recarregar quando a execução ao vivo terminar)
  - `docs/testes/resultados/average-load-report.html`
  - `docs/testes/resultados/stress-5-workers-report.html`
  - `docs/testes/resultados/stress-16-workers-report.html`
- [ ] Deixar `./scripts/loadtest-env.sh down` aplicado (ambiente de dev).
- [ ] **Dois terminais** com fonte grande, já na pasta `backend-noxus`:
      **T1** para a demonstração e **T2** só para a cobertura.
- [ ] Ensaiar uma vez com cronômetro.

> **Nunca rode dois PHPUnit ao mesmo tempo.** Os dois usam o mesmo banco
> `noxus_testing` e se atrapalham (tabelas somem, deadlocks): a suíte parece
> quebrada. Só o T2 roda testes que usam banco; no T1 roda apenas a suíte `Unit`,
> que não usa banco.

## 1. Contexto (1,5 min)

**Antes de falar**, no **T2**:

```bash
docker compose exec app composer test:coverage
```

Ele roda sozinho enquanto as seções 1 e 2 são apresentadas. A demonstração do
CRUD usa o banco de desenvolvimento, não o de testes, então não há conflito.

- O que é o projeto: API REST em Laravel para abrigos de animais.
- Recurso do trabalho: **Animais**, o CRUD mais completo (validação, regras de
  negócio, histórico de status, isolamento por ONG).
- Arquitetura em camadas: **Controller → FormRequest → DTO → Service →
  Resource**. Cada camada é testada isolada.

## 2. Demonstração do CRUD (2,5 min)

No **T1**:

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

Citar o `403` numa frase: um perfil sem permissão recebe 403, e isso é testado
em `CheckPermissionsTest`.

## 3. Testes unitários e cobertura (4 min)

No **T1** (a suíte `Unit` não usa banco, então pode rodar junto com o T2):

```bash
docker compose exec app php vendor/bin/phpunit --testsuite Unit --testdox
```

- A saída em frases (`--testdox`) já mostra os cenários de **sucesso**,
  **falha** e **validação**.
- Abrir **um** teste no editor: `tests/Unit/Controllers/AnimalControllerTest.php`.
  O Service é um **mock**, e o controller é testado sem banco, no sucesso e na
  propagação do 404.
- Só citar os outros: `CpfHelperTest` (*data providers* de validação) e
  `CheckPermissionsTest` (403 sem executar o controller).

Voltar ao **T2**, que já terminou:

- Mostrar **380 testes passando** e o resumo: **100% de linhas, métodos e
  classes**.
- Recarregar `coverage/html/index.html` e abrir `Services/AnimalService.php`
  (linhas verdes).
- Escopo numa frase: o `app/` inteiro, exceto o código de estrutura gerado
  pelo Laravel (lista no `phpunit.xml`).

> Se o T2 ainda não tiver terminado, seguir com a aba do relatório gerado na
> véspera e voltar ao terminal no fim da seção.

## 4. k6 ao vivo, resultados e análise (9 min)

Só depois de o T2 terminar (com o ambiente de carga ligado, o PHPUnit se
recusa a rodar):

```bash
./scripts/loadtest-env.sh up      # ~10 s; mostra as verificações ✔
./k6/run.sh smoke                 # 1 min, ao vivo
```

**Enquanto o smoke roda (1 min)**, sem esperar:

- Abrir <http://localhost:5665> (painel ao vivo) por alguns segundos.
- `k6/lib/config.js`: **thresholds** (falhas < 1%, p95 < 500 ms para leitura e
  < 800 ms para escrita, também por endpoint).
- `k6/lib/api.js`: os **checks** de cada resposta.

> **Fechar a aba `localhost:5665` antes de o smoke terminar.** Com o painel
> aberto, o k6 não encerra e fica parado no fim do teste.

Mostrar o resumo do smoke no terminal (checks 100%, thresholds ✅) e seguir:

- `k6/tests/average-load.js` e `stress.js`: os estágios (VUs × tempo).
  Os números vieram da **sondagem de capacidade**: o "joelho" fica em
  ~60 req/s, então a carga média tem 30 VUs (~50% da capacidade) e o stress vai
  de 1× a 4× (30 → 120 VUs).
- Average load (5 min) e stress (7 min) não cabem ao vivo: mostrar os
  **relatórios gravados** (`docs/testes/resultados/*-report.html`).

Análise em **três pontos**, com as tabelas de
[resultados-testes-de-carga.md](resultados-testes-de-carga.md):

1. **Comparação:** smoke e average load com o mesmo p95 (~50 ms), ou seja,
   sem fila. No stress a API aguenta até 3× a carga média com p95 de 74 ms; com
   4× (120 VUs) o p95 vai a 282 ms. **Zero falhas** nos três testes.
2. **Gargalo, o PHP-FPM com 5 processos:** o log avisa `server reached
   pm.max_children`, sobra CPU e **todos os endpoints têm o mesmo p95**, sinal
   de espera na fila e não de consulta lenta. **Melhoria aplicada:** 16
   processos. Com 5, a vazão **travava em ~88 req/s**; com 16, o p95 do stress
   ficou **66% menor** e a vazão com 120 VUs **38% maior**. Mostrar os HTML de 5 e de 16 workers lado a lado.
3. **Próximos passos, numa frase:** agora o limite é a CPU do notebook, e o
   próximo ganho vem de escalar horizontalmente e de cachear os dados de
   referência. O resto fica para as perguntas.

```bash
./scripts/loadtest-env.sh down    # ao terminar
```

## Perguntas prováveis

| Pergunta | Resposta curta |
|----------|----------------|
| Por que testes de Feature contam como "unitários"? | O enunciado pede testes com a ferramenta da tecnologia; o PHPUnit cobre os dois tipos. Há 89 testes unitários puros (com mocks, sem banco) e 291 de endpoint, que validam sucesso, falha e validação via HTTP. A lógica com banco é testada com banco real; *mockar* o Eloquent daria testes frágeis. |
| Por que excluir arquivos da cobertura? | São código gerado pelo Laravel, sem regra de negócio (kernels, providers, middlewares padrão). A lista é explícita no `phpunit.xml`; todo o restante do `app/` tem 100%. |
| Por que o p95 e não a média? | A média esconde a cauda lenta. O p95 garante a experiência de 95% dos usuários. |
| Por que 30 VUs como carga média? | ~50% da capacidade medida na sondagem: uso normal com folga para picos. |
| Qual o segundo gargalo? | Com 16 workers, a CPU do notebook: 4 núcleos físicos divididos entre API, MySQL e o próprio k6. Mais processos só disputariam os mesmos núcleos. |
| Que outras melhorias existem? | Escala horizontal, cache dos dados de referência, evitar o `count(*)` por página, menos trabalho por requisição autenticada, busca FULLTEXT e OPcache de produção (lista em resultados-testes-de-carga.md). |
| O resultado vale para produção? | Os valores absolutos dependem do hardware (notebook, k6 na mesma máquina). O comportamento (onde e por que satura) se repete. Está nas limitações do relatório. |
| Como o k6 autentica? | Login uma vez no `setup()`; o JWT vem do cookie `token` e vai no cabeçalho `Authorization` de todos os VUs. |
| O teste suja o banco? | Não: cada ciclo de escrita exclui o animal que criou, e a massa fica numa organização própria, recriada a cada `loadtest-env.sh up`. |
