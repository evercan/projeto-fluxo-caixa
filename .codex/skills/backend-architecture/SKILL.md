---
name: backend-architecture
description: Define ou revisa a arquitetura do backend do fluxo de caixa, incluindo Clean Architecture, domínios, integrações, segurança e requisitos não funcionais.
metadata:
  short-description: Arquitetura do backend
---

# Arquitetura do backend

Use esta skill para decisões, diagramas, limites de domínio, contratos e
requisitos arquiteturais. Use `backend-implementation` para implementar
código PHP/Laravel seguindo esta arquitetura.

Use [`docs/features/`](../../../docs/features/) como fonte dos requisitos
funcionais e [`docs/requirements/non-functional.md`](../../../docs/requirements/non-functional.md)
como catálogo dos requisitos não funcionais. Não misture novos requisitos
transversais nas features sem necessidade; atualize o documento correspondente.

## Contexto e decisões arquiteturais

- O sistema controla lançamentos financeiros de comerciantes e oferece
  consolidação diária. A arquitetura alvo é um backend Laravel modular com
  Clean Architecture, PostgreSQL e execução containerizada.
- Trate Laravel como framework de entrega/infraestrutura. Direcione
  dependências para o núcleo de domínio e aplicação; domínio não conhece
  Laravel, Eloquent, HTTP, banco, fila ou provedor de identidade.
- Separe capacidades `Ledger` (registrar/consultar lançamentos) e
  `DailyBalance` (consolidar/consultar saldos). Mantenha contratos explícitos
  entre módulos; evite acoplamento que torne o lançamento dependente da
  consolidação.
- Represente a arquitetura em contexto, containers e componentes conforme a
  decisão exigir. Registre trade-offs em ADRs: escolha de monólito modular,
  persistência, mensageria, autenticação e estratégia de consistência.
- PostgreSQL é o armazenamento relacional primário. Use constraints e
  transações para integridade financeira.

## Temporalidade, retenção e cache

- Diferencie `business_date DATE` (dia civil do lançamento) de instantes técnicos
  `TIMESTAMPTZ` em UTC. Não divida um timestamp em colunas separadas de data/hora
  para tentar melhorar desempenho; desenhe índices a partir dos predicados e da
  ordenação reais e confirme com plano de execução.
- Considere as políticas em `docs/adr/0013-retencao-e-expurgo-de-dados.md`:
  logs de produção 30 dias; expurgo após 1 ano somente para dados operacionais
  concluídos elegíveis. Nunca expurgue lançamentos ou idempotência associada por
  uma regra genérica. Preserve outbox pendente/dead-letter; reconcilie e prove
  reconstrução da projeção antes de eliminar outbox processada.
- TTL padrão do cache de aplicação: 300 segundos para dados efêmeros não
  financeiros. Não cacheie lançamentos, respostas de escrita ou saldo sem
  invalidação, isolamento por conta e consistência explicitamente decididos.
- Antes de adotar retenção destrutiva, avalie obrigação legal/contratual, legal
  hold, backup e restore; prefira dry-run, lotes, métricas e execução idempotente.

## Disponibilidade, consistência e escala

- O serviço de lançamento deve continuar aceitando operações quando o
  consumidor do consolidado estiver indisponível. Grave lançamento e evento
  outbox de forma atômica; processe consolidação de forma assíncrona, idempotente
  e reprocessável.
- Explicite consistência eventual e como a API comunica estado/defasagem do
  consolidado. Defina retentativas com backoff, dead-letter, replay e métricas
  de idade/lag.
- Considere pico de 50 req/s no consolidado e perda máxima de 5%. Defina como
  medir throughput, latência, erros e perdas; não descarte silenciosamente
  trabalho aceito. Dimensione consultas, índices, cache e concorrência com base
  em medições.
- Descreva redundância, failover, backups, recuperação e dependências críticas.
  Não alegue HA sem estratégia verificável.

## Contratos e integrações

- Mantenha `docs/api/openapi.yaml` como contrato público versionado. Registre
  endpoints, schemas, scopes, erros, paginação, filtros, idempotência e
  semântica de consistência. Integrações HTTP externas também devem ser
  documentadas com timeout, autenticação, retentativas e mapeamento de falhas.
- Versione endpoints sob `/api/v1`; mudanças incompatíveis exigem versão nova.
- Lançamentos devem usar `Idempotency-Key`, com comportamento definido para
  repetição idêntica e colisão de payload.
- Inclua `/api/v1/health/live` para liveness e `/api/v1/health/ready` para
  readiness. Liveness não consulta serviços remotos. Readiness verifica
  dependências síncronas essenciais; falha de fila de consolidação não deve
  derrubar a capacidade de lançar quando o outbox puder ser gravado.
- Separe readiness de API, worker e frontend. Nunca exponha detalhes internos
  de infraestrutura nos health checks.

## Segurança

- API é resource server OAuth 2.0/OIDC. SPA usa Authorization Code + PKCE.
  Valide access token (assinatura/JWKS, `iss`, `aud`, expiração e scopes); não
  aceite ID token como token de API.
- Defina scopes mínimos `ledger:read`, `ledger:write` e `balances:read` e
  autorização por comerciante/conta em cada operação.
- Use TLS, CORS por allowlist, rate limiting, menor privilégio, rotação de
  chaves e gestão de secrets fora do repositório/imagem.
- Identifique dados financeiros sensíveis e defina redação em logs/traces,
  retenção, auditoria e controles de acesso.

## Ambientes e operação

- Todos os componentes necessários para desenvolver e executar localmente
  devem ser containerizados com Docker/Compose: API, PostgreSQL e worker/fila
  conforme a solução adotada.
- Separe `dev`, `stage` e `prod` por configuração e secrets. Stage deve
  aproximar produção; produção deve desabilitar debug, usar secrets geridos,
  TLS, backup e estratégia de migração/rollback.
- Defina logs estruturados, métricas, tracing, correlation ID, painéis e alertas
  para latência, erro, saturação, fila e idade do consolidado.
- Documente SLOs, runbooks e recuperação. Não misture health de container com
  disponibilidade percebida pelo usuário.
