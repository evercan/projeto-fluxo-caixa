# Rastreabilidade dos critérios do desafio

Este quadro separa existência de código/documentação da prova de execução. Um
desenho ou teste unitário isolado não prova capacidade operacional.

| Critério | Evidência no projeto | Evidência ainda necessária | Situação |
| --- | --- | --- | --- |
| Capacidades e domínios | Mapa de capacidades/domínios no [System Blueprint](../system-blueprint-overview.md) e componentes no [C4 L3](../architecture/c4/level-3-api-components.md). | Revisão de produto/arquitetura e alinhamento formal da fronteira dos módulos. | Documentado; aprovação organizacional não informada. |
| Requisitos funcionais e não funcionais | [Features](../features/README.md), [NFRs](non-functional.md), [OpenAPI](../api/openapi.yaml) e objetivos operacionais em ADR-0017. | Executar ensaios e exercícios para comprovar SLOs, RPO/RTO e perda máxima. | Definidos; evidência operacional pendente. |
| Frontend | SPA com formulários, consulta e estados; specs de domínio, serviço, interceptor e dashboard, incluindo rótulos de formulário e anúncio de erro. Fluxo browser/OIDC real registrado em [`oidc-browser-e2e.json`](../architecture/evidencias/oidc-browser-e2e.json). | Auditoria WCAG automatizada completa e browser E2E além do login/dashboard. | Login Authorization Code + PKCE no Chrome headless voltou do Keycloak, exibiu conta conectada e carregou áreas de lançamentos/consolidados sem alerta. O teste semântico de acessibilidade cobre apenas o formulário principal. |
| API de lançamentos/consolidado | Rotas autenticadas, validação, scopes, paginação e contrato OpenAPI. Testes de autorização de escrita e leitura do consolidado. | Exercitar contrato completo e persistência PostgreSQL juntos, incluindo todos os erros documentados. | Implementado; cobertura de integração HTTP/PostgreSQL parcial. |
| Persistência e cálculo | PostgreSQL, migration, decimal fixo, outbox e projeção diária. Testes de replay, colisão de chave, rollback da outbox e isolamento por conta. | Teste de concorrência real de idempotência e carga com volume representativo. | Parcial; corrida concorrente não demonstrada. |
| Evento e resiliência | Outbox atômica, worker independente, retries, dead-letter e comando de replay; contrato em [`docs/events/`](../events/README.md). Testes PG cobrem worker parado, colisão/replay idempotente e dead-letter/requeue. | Executar os casos no PostgreSQL e observar falha/recuperação do processo com métricas. | Implementado localmente; novos casos ainda aguardam execução. Não há broker externo: PostgreSQL outbox é a fila durável. |
| Segurança | OIDC/JWKS, scopes, claim de conta, CORS e rate limits; testes RS256, scope e isolamento; pipeline de produção define SonarQube SAST e OWASP ZAP DAST. | Executar PHPUnit, E2E com IdP, SAST/DAST em stage, rotação de chave, TLS e secrets geridos. | Código/testes documentados; execução do backend e scans de segurança ainda pendentes. |
| Observabilidade | Compose local, logs JSON, métricas de outbox e HTTP, painéis e regras de alertas. | Spans OTLP API→outbox worker, métricas de saturação e destino de notificação externo. | Parcial; alertas são locais e tracing distribuído não está instrumentado. |
| 50 req/s e até 5% de perda | Gerador autenticado chama `GET /api/v1/daily-balances`, renova access token e registra status, taxa e latências; relatório da tentativa e amostras locais em [`evidencias`](../architecture/evidencias-validacao-arquitetura.md). | Repetir sem 429 após corrigir o rate limit local e comprovar em ambiente representativo em `sa-east-1`, com telemetria completa. | Tentativa local de 50 req/s por 30 min completou 90.000 solicitações: 89.977 HTTP 200, 23 HTTP 429, p95 32,4 ms, p99 41,6 ms. Latência/erro de serviço passaram; requisito de respostas 2xx falhou porque o `.env` local limitava a rota em 3.000/min. Nova carga não executada. |
| Testes obrigatórios | PHPUnit unit/feature e PostgreSQL; specs frontend. CI configura execução e publicação de artefatos de coverage de frontend e backend. | Executar workflow completo e revisar cobertura de linhas/branches; completar concorrência e falhas restantes. | Nesta revisão: backend PostgreSQL, 29 testes/95 assertions; Pint PSR-12, 69 arquivos; gerador, 3 testes. Frontend: execução anterior documentada abaixo; cobertura de concorrência e CI completo ainda pendentes. |
| Documentação e diagramas | README, blueprint, C4, features, NFRs, OpenAPI, eventos, ADRs, operação e custos. | Validar comandos em checkout limpo e publicar no repositório público do desafio. | Documentado; publicação depende de definir/autorização de destino GitHub público. |
| Arquitetura de transição | Não há legado descrito no escopo. | Nenhuma para a entrega greenfield; iniciar desenho se surgir migração de legado. | Não aplicável ao escopo atual. |
| Custos | Resumo mensal e composição por componente em [`cost-estimate.md`](../operations/cost-estimate.md): Stage tem ~US$ 93,18 estimados para Fargate, RDS PostgreSQL e horas dos NATs; produção tem ~US$ 203,67 estimados para horas de NAT. | Preencher os componentes marcados “a calcular” com horas, sizing, tráfego, armazenamento e retenção no AWS Pricing Calculator. O ensaio local registrou PostgreSQL em ~33–40% CPU, mas 23 respostas 429 e sem métricas de conexões/IOPS/consultas. | Parcial: valores são estimativas; custo total e consumo cloud não verificados. |

## Verificações desta revisão

- Frontend: `CI=true npm test` — 16 testes em 5 arquivos passaram.
- Frontend: `CI=true npm run test:coverage` — 100% de linhas e 65,82% de
  branches no relatório de 16 testes em `frontend/coverage/`. Após adicionar o
  teste de acessibilidade do formulário, os 6 testes do dashboard passaram em
  execução isolada; a execução completa com coverage excedeu o limite do
  sandbox.
- Ferramenta de carga: `python3 -m unittest discover -s dev-environment -p
  'test_*.py' -v` — 3 testes passaram, incluindo refresh/rotação OIDC e redação
  de credenciais.
- Frontend: `npm run build` — build de produção concluído.
- Infraestrutura: `docker-compose -f backend/compose.yaml -f
  backend/compose.test.yaml config` e parse do workflow CI concluídos.
- Backend PostgreSQL: `docker-compose -f backend/compose.yaml -f
  backend/compose.test.yaml run --rm test` — 29 testes/95 assertions passaram.
- Backend PSR-12: `docker-compose -f backend/compose.yaml run --rm --no-deps
  app vendor/bin/pint --test --preset=psr12` — 69 arquivos passaram.
- Carga: 90.000 requisições autenticadas em 30 min. O resultado global falhou
  por 23 respostas 429; os percentis e o erro de serviço ficaram dentro das
  metas. A causa observada foi limite local de 3.000/min. A segunda execução
  não foi iniciada.

## Critério para considerar a entrega demonstrada

1. A suíte unitária/feature e a suíte PostgreSQL concluem sem falhas em CI.
2. O teste de resiliência prova que a API confirma o lançamento quando o worker
   está parado e que o worker recupera o evento sem contagem duplicada.
3. Um relatório de carga no endpoint protegido mostra taxa oferecida/concluída,
   códigos de resposta, erros de transporte, p50/p95/p99, recursos do banco/API
   e backlog durante o perfil acordado.
4. O código e a documentação do desafio estão commitados em repositório público;
   nenhum segredo, `.env` real ou dado de usuário foi incluído.
5. Custos e arquitetura de implantação indicam premissas, limites e itens que
   ainda dependem de aprovação.
