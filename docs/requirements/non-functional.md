# Requisitos não funcionais

Este documento é o catálogo dos requisitos transversais do projeto. Requisitos
funcionais e critérios de aceite estão em [`../features/`](../features/); a
cobertura do desafio e as evidências pendentes estão em
[`challenge-traceability.md`](challenge-traceability.md). Requisitos sem limite
numérico definido continuam pendentes de validação com negócio/operação antes
de serem considerados metas de produção.

## Disponibilidade e resiliência

- **NFR-RES-01 — Isolamento de falhas:** indisponibilidade do processamento de
  consolidados não pode tornar indisponível o registro de lançamentos. Use
  persistência durável de evento/outbox, processamento assíncrono, idempotência
  e reprocessamento.
- **NFR-RES-02 — Recuperação:** eventos não processados devem ser observáveis,
  retentáveis e recuperáveis após falha. Defina backoff, limite de tentativas,
  dead-letter e procedimento de replay.
- **NFR-RES-03 — Health checks:** API deve expor liveness e readiness; worker
  deve ter verificação separada quando executado como processo distinto.
  Liveness não depende de serviços externos. Readiness verifica apenas
  dependências síncronas essenciais.
- **NFR-RES-04 — Recuperação de dados:** backups/PITR PostgreSQL por 35 dias e
  snapshots mensais por 12 meses. Objetivos iniciais: RPO 0/RTO 30 min para
  falha de AZ e RPO 15 min/RTO 4 h para perda regional, usando réplica em região
  secundária; demonstrar por exercício antes de produção.

## Desempenho e capacidade

- **NFR-PERF-01 — Pico do consolidado:** suportar 50 requisições por segundo no
  serviço de consolidado por 30 minutos, com p95 ≤ 500 ms e p99 ≤ 1 s em ambiente representativo em `sa-east-1`, dimensionado como produção. Stage funcional padrão fica em `us-east-1`; ele não comprova latência brasileira. Metas iniciais conforme
  [ADR-0017](../adr/0017-operacao-de-producao-aws.md); comprovar por ensaio.
- **NFR-PERF-02 — Perda máxima:** objetivo operacional de erro de serviço ≤ 1%
  no perfil de pico, abaixo do teto de 5% do enunciado. Contar 5xx, timeout e
  falha de conexão; não contar 4xx esperados. Requisições aceitas não podem ser
  descartadas silenciosamente.
- **NFR-PERF-03 — Latência:** p95 ≤ 500 ms e p99 ≤ 1 s para leitura de
  consolidado no perfil de pico; medir e comprovar antes de produção.
- **NFR-PERF-04 — Crescimento:** use paginação, limites de consulta, índices
  PostgreSQL e escalabilidade horizontal onde a medição justificar.

## Segurança e privacidade

- **NFR-SEC-01 — Identidade:** OAuth 2.0/OIDC; SPA Authorization Code + PKCE;
  API valida access tokens, emissor, audiência, assinatura, validade e scopes.
- **NFR-SEC-02 — Autorização:** valide acesso à conta/comerciante em cada
  operação. Scopes mínimos iniciais: `ledger:read`, `ledger:write` e
  `balances:read`.
- **NFR-SEC-03 — Transporte e segredos:** TLS em stage/prod; secrets externos
  ao repositório e às imagens; rotação de credenciais/chaves.
- **NFR-SEC-04 — Proteção de dados:** não registre tokens, segredos ou dados
  financeiros sensíveis. Aplique CORS restrito, rate limiting e validação de
  entrada.
- **NFR-SEC-05 — Auditoria:** preserve trilha de alterações financeiras e
  registre ações relevantes sem expor dados sensíveis.

## Integridade e consistência

- **NFR-DATA-01 — Precisão monetária:** cálculos e persistência sem ponto
  flutuante binário; defina moeda e escala suportadas.
- **NFR-DATA-02 — Imutabilidade:** lançamento confirmado não deve ser alterado
  silenciosamente; corrija por estorno/compensação auditável.
- **NFR-DATA-03 — Consistência:** persista lançamento e evento de consolidação
  atomicamente; consumidor idempotente. Comunique consistência eventual do
  agregado.
- **NFR-DATA-04 — Tempo:** persista instantes técnicos em UTC. No escopo atual,
  `business_date` é uma data civil explícita, não derivada de timestamp. Se
  integrações futuras enviarem instantes, configurar timezone por conta e
  validar conversões nas bordas de dia antes de habilitar esse fluxo.

## Observabilidade e operação

- **NFR-OBS-01:** logs estruturados com correlation/trace ID e redação de
  campos sensíveis.
- **NFR-OBS-02:** métricas para taxa de requisições, latência, erros,
  saturação, lag/idade da fila, falhas de processamento e idade do consolidado.
- **NFR-OBS-03:** usar o SLO mensal de 99,9%, alertas e runbooks do
  [ADR-0017](../adr/0017-operacao-de-producao-aws.md) antes da operação
  produtiva; validar notificação externa e cobertura em stage.
- **NFR-OBS-04:** endpoints de health não devem revelar topologia, credenciais,
  stack traces ou detalhes internos.

## Retenção, temporalidade e cache

- **NFR-OBS-05 — Retenção de logs:** manter logs de aplicação e infraestrutura
  por 30 dias em produção, com redação de tokens, secrets e payloads financeiros.
  Backups e trilhas de auditoria podem ter janelas distintas conforme
  classificação e obrigação aplicável.
- **NFR-DATA-05 — Retenção e expurgo:** não expurgar lançamentos financeiros ou
  dados de idempotência associados por política genérica de 1 ano. Um ano é o
  limite padrão para dados operacionais concluídos que não sejam mais necessários;
  eventos pendentes/dead-letter ficam preservados. Expurgo requer reconciliação,
  dry-run, logs de execução e validação jurídico/negócio dos prazos aplicáveis.
- **NFR-DATA-06 — Tipos temporais:** `business_date` é `DATE` e representa data
  civil; instantes técnicos são `TIMESTAMPTZ` em UTC. Não decompor um instante
  em duas colunas de data e hora. Consultas devem usar índices alinhados a conta,
  data de negócio e ordenação/filtro temporal real.
- **NFR-CACHE-01 — TTL padrão:** cache de aplicação para dados não financeiros
  usa TTL padrão de 300 segundos. Lançamentos, respostas de escrita e saldos
  consolidados não entram no cache genérico sem política aprovada de invalidação,
  isolamento por conta e consistência.

## Portabilidade e ambientes

- **NFR-ENV-01:** execução reproduzível e containerizada com Docker; PostgreSQL
  como banco relacional.
- **NFR-ENV-02:** separe configuração de `dev`, `stage` e `prod`; stage deve
  aproximar produção sem compartilhar dados/segredos reais.
- **NFR-ENV-03:** mudanças de schema devem ter estratégia compatível de
  implantação e rollback, sem migrações destrutivas automáticas no start.

## Pendências de definição

- Medir disponibilidade e validar o SLO mensal de 99,9% e as janelas de
  manutenção definidos no ADR-0017.
- Executar ensaio de 50 req/s por 30 min em setup representativo em `sa-east-1` e demonstrar erro abaixo de 1%
  (teto do enunciado: 5%), com p95/p99 dentro das metas.
- Demonstrar RPO/RTO e restauração por exercícios; aprovar retenção financeira
  e de auditoria.
- Confirmar retenção legal/contratual dos dados financeiros e as exceções de
  legal hold antes de ativar expurgo produtivo.
- Moedas e escalas adicionais; timezone por conta caso o produto passe a aceitar
  timestamps como entrada de data de negócio.
- Limites máximos de intervalo consultável e paginação.
