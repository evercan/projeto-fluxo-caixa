# Evidências de validação e embasamento da arquitetura

**Data da execução:** 2026-12-04
**Escopo:** inspeção documental e do código, suíte backend PostgreSQL, lint PHP
e ensaio curto de carga local.
**Conclusão:** as decisões arquiteturais centrais têm justificativa registrada
e evidência de implementação no repositório. A validação executada confirma
alguns comportamentos locais; ela não certifica segurança nem comprova metas de
produção.

## Decisões e evidências

| Decisão | Justificativa documentada | Evidência no repositório | O que a execução confirma |
| --- | --- | --- | --- |
| Clean Architecture no backend | [ADR-0001](../adr/0001-clean-architecture-no-backend.md) separa domínio, aplicação e adaptadores para manter regras independentes de Laravel e infraestrutura. | `backend/app/Domain/`, `backend/app/Application/`, `backend/app/Infrastructure/`; testes unitários em `backend/tests/Unit/`. | O conjunto PHPUnit executado passou; não é uma prova automatizada completa das regras de dependência. |
| Monólito modular com processos de API e worker | [ADR-0002](../adr/0002-monolito-modular-laravel.md) evita custo distribuído prematuro e mantém responsabilidades modulares. | `backend/compose.yaml`, `backend/routes/`, `backend/app/`; serviços separados `app`/`worker`. | Compose local mostrou serviços ativos; a suíte PostgreSQL passou. Não houve ensaio de falha/recuperação dos processos nesta execução. |
| PostgreSQL como fonte transacional | [ADR-0003](../adr/0003-postgresql-como-banco-relacional.md) fundamenta transações, precisão decimal e locks compatíveis com concorrência. | Migration `backend/database/migrations/2026_12_01_000001_create_cashflow_tables.php`; adaptadores em `backend/app/Infrastructure/Persistence/`. | 29 testes e 95 assertions passaram com PostgreSQL containerizado. |
| Idempotência, outbox e consolidação assíncrona | [ADR-0006](../adr/0006-idempotencia-e-outbox-transacional.md) e [ADR-0007](../adr/0007-agregacao-diaria-assincrona.md) mantêm registro durável independente da projeção diária. | `backend/app/Infrastructure/Persistence/EloquentCashflowStore.php`, `backend/app/Infrastructure/Outbox/`, `backend/app/Console/Commands/`; testes em `backend/tests/Integration/OutboxPostgresTest.php`. | A suíte PostgreSQL passou, incluindo os cenários atualmente implementados. Uma corrida de idempotência concorrente continua sem evidência conforme a rastreabilidade. |
| OAuth/OIDC e acesso por scope/conta | [ADR-0004](../adr/0004-autenticacao-oauth-oidc.md) define protocolo e validação no limite da API; [ADR-0009](../adr/0009-seguranca-api-owasp.md) registra controles de segurança. | Middleware e verificador em `backend/app/Infrastructure/`; realm local em `dev-environment/`; contrato em `docs/api/openapi.yaml`. | Os testes executados não equivalem a auditoria independente, DAST, rotação de chaves ou validação do IdP de produção. |
| API versionada e contrato OpenAPI | [ADR-0005](../adr/0005-api-rest-versionada-com-openapi.md) usa contrato explícito entre SPA e backend. | `docs/api/openapi.yaml`, rotas em `backend/routes/api.php`. | Não foi executada comparação automática completa entre contrato e respostas HTTP. |
| SPA Angular separada com proxy same-origin | [ADR-0010](../adr/0010-spa-angular-e-proxy-same-origin.md) mantém ciclos de build separados e reduz configuração de CORS no browser. | `frontend/`, `backend/compose.yaml`, `frontend/nginx.conf`. | Não foram executados nesta revisão build Angular ou fluxo browser/OIDC. |
| Implantação AWS ECS/Fargate | A decisão vigente está em [ADR-0019](../adr/0019-aws-ecs-e-github-actions.md); [ADR-0020](../adr/0020-stage-us-east-1-production-sa-east-1.md) define as regiões. | Workflows em `.github/workflows/`, documentação de implantação em `docs/architecture/target-deployment.md`. | A infraestrutura AWS não está provisionada. Não há evidência de deploy, IAM efetivo, backup/restore ou SLO de produção. |

## Resultados observados nesta execução

- `python3 -m unittest discover -s dev-environment -p 'test_*.py' -v` — **2
  testes passaram na validação anterior. Após incluir renovação OIDC, a suíte
  passou novamente com **3 testes**, cobrindo renovação/rotação de token,
  bloqueio de destinos externos e redação de credenciais.
- `docker-compose -f backend/compose.yaml -f backend/compose.test.yaml run --rm
  test` — **29 testes, 95 assertions; passou** em PHP 8.4.28 com PostgreSQL.
- `docker-compose -f backend/compose.yaml run --rm --no-deps app
  vendor/bin/pint --test --preset=psr12` — **69 arquivos; passou**.
- `GET http://127.0.0.1:8000/api/v1/health/ready` — **200**, corpo
  `{"status":"ready"}`.
- Carga curta em readiness, 50 req/s por 10 segundos — **500/500 respostas
  200**, 0 falhas, throughput concluído de 50 req/s, p50 15,4 ms, p95 21,0 ms,
  p99 24,1 ms. Relatório bruto: [readiness-50rps-10s.json](evidencias/readiness-50rps-10s.json).
- Fluxo browser/OIDC com Google Chrome headless — **aprovado**: SPA inicial,
  redirecionamento para Keycloak, retorno por authorization code, estado
  autenticado e seções de lançamentos/consolidados carregadas sem alerta.
  Evidência: [oidc-browser-e2e.json](evidencias/oidc-browser-e2e.json).
- Carga autenticada NFR-PERF-01 — **90.000/90.000 requisições em 30 minutos**
  a 50 req/s no endpoint de consolidados. Houve 89.977 respostas 200 e 23
  respostas 429 (0,026%); não houve 5xx nem falha de transporte. Latência
  passou: p50 22,9 ms, p95 32,4 ms e p99 41,6 ms. O critério de respostas
  exclusivamente 2xx **falhou**. Relatório: [tentativa 1](evidencias/daily-balances-nfr-perf-01-attempt-1.json).
- Diagnóstico da tentativa: `backend/.env` limitava a rota a 3.000 req/min,
  igual à taxa nominal de 50 req/s. O limitador por minuto não tinha margem para
  a variação entre janelas e respondeu 429 a 23 solicitações. O padrão do
  projeto é 6.000 req/min; o limite local original de 3.000 foi restaurado após
  o ensaio. A segunda carga não foi executada.
- Amostras de CPU, memória, rede e I/O dos containers: [série da tentativa 1](evidencias/daily-balances-resources-attempt-1.tsv).
  A amostragem cobriu a maior parte do ensaio e seguiu por alguns minutos após
  seu encerramento; não é uma série integral perfeitamente alinhada à janela.

O ensaio de readiness mede resposta da API e consulta curta ao banco. A carga
autenticada de consolidados mede o endpoint protegido no Compose local, mas o
resultado global falhou por rate limit e não comprova capacidade em produção.
Mesmo com todos os critérios aprovados, a comprovação do NFR-PERF-01 requer
ambiente representativo em `sa-east-1`, volume representativo e telemetria
completa.

## Evidências ainda necessárias

1. Executar a carga autenticada de 50 req/s por 30 minutos em ambiente
   representativo em `sa-east-1`, sobre `GET /api/v1/daily-balances`, com
   respostas 2xx, erro de serviço ≤ 1%, p95 ≤ 500 ms e p99 ≤ 1 s.
2. Anexar métricas simultâneas de CPU/memória da API e worker, conexões e
   consultas lentas do PostgreSQL, backlog/idade da outbox e métricas do
   Prometheus/Grafana.
3. Executar o workflow completo de CI, incluindo suites frontend, análise de
   segurança e comparação de contrato; demonstrar testes de concorrência de
   idempotência.
4. Antes de produção, apresentar evidência de configuração IAM de menor
   privilégio, TLS, gestão de secrets, backup/restore e exercícios de RPO/RTO.

O perfil autenticado e a renovação de access token estão descritos no
[guia do ambiente local](../../dev-environment/README.md). O realm local emite
access tokens com validade de 300 segundos e desabilita concessão direta de
senha; o ensaio usou Authorization Code + PKCE e refresh token rotativo.
