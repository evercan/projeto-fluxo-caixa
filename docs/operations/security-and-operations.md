# Segurança e operação

O modelo de produção adotado, os SLOs, os procedimentos de release, resposta e
recuperação estão definidos no [runbook de produção](production-runbook.md) e na
[ADR-0017](../adr/0017-operacao-de-producao-aws.md). Os controles abaixo são
requisitos que a implantação deve aplicar.

## Identidade e autorização

- A SPA é um cliente OIDC público: Authorization Code com PKCE S256, sem
  `client_secret`. Tokens de acesso são enviados somente ao backend pela origem
  same-origin configurada.
- A API valida assinatura RS256 por JWKS, `issuer`, `audience`, expiração, claim
  `account_id` e scopes. `ledger:write`, `ledger:read` e `balances:read` são
  verificados nas rotas; cada consulta e escrita também aplica o identificador
  da conta no acesso ao dado.
- O worker não aceita chamadas HTTP nem tokens de usuário. Em produção, deve
  usar identidade de workload e credencial de banco restrita às tabelas e
  operações necessárias; a configuração local usa uma credencial compartilhada
  apenas para simplificar o Compose.
- Keycloak local é somente demonstrativo. O IdP OIDC de produção é externo e
  deve passar pelos gates de issuer, audience, JWKS, scopes, rotação, sessão e
  revogação antes do go-live.

## Proteção de dados e transporte

- TLS é obrigatório em ingressos e conexões de serviço em stage/produção; banco
  e Redis devem ser privados, criptografados em repouso e acessíveis somente
  pelos grupos de segurança dos workloads autorizados.
- Segredos vêm do gerenciador de segredos do ambiente, nunca de imagens, Git,
  logs ou configuração Angular. Rotacionar credenciais e chaves OIDC conforme
  política do operador.
- CORS deve listar somente origens conhecidas. Rate limits são compartilhados
  por Redis. Validadores Laravel/OpenAPI limitam formato, intervalo, moeda,
  valor e tamanho da descrição.
- Logs não devem conter tokens, cabeçalhos de autorização, payload financeiro
  ou SQL parametrizado. Falhas SQL são registradas com classe da exceção e
  correlation ID; validar essa regra quando canais/coletores forem alterados.
- Aplicar 30 dias de retenção a logs de aplicação/infraestrutura em produção;
  redigir tokens, secrets e payloads financeiros antes da ingestão. Dados sob
  auditoria, investigação ou legal hold podem exigir retenção separada.
- O limite operacional proposto para expurgo de dados operacionais concluídos é
  1 ano. Não expurgar lançamentos nem idempotência associada por política geral;
  preservar eventos pendentes/dead-letter. Outbox processada só pode ser limpa
  após reconciliação do efeito e capacidade validada de reconstruir o consolidado
  a partir dos lançamentos. Retenção legal/contratual do histórico financeiro
  precisa ser aprovada antes de produção.
- TTL padrão do cache de aplicação é 300 segundos (5 minutos) para dados
  efêmeros não financeiros. JWKS já usa esse TTL configurável. Não cachear
  lançamentos ou consolidados sem invalidação e consistência definidas.
- Classificação LGPD, base legal, resposta a incidentes e acesso de suporte devem
  ser definidos antes de produção. A aplicação ainda não inclui workflow de
  privacidade nem gestão organizacional de incidentes.

## Observabilidade e resposta

- A stack local em `observabilidade/` inclui Prometheus, Grafana, OTel Collector,
  Tempo, Loki, Alloy, Alertmanager e exporters. A API emite logs JSON com
  correlation ID e métricas de outbox; os serviços ainda não propagam spans
  distribuídos completos.
- Alertas devem cobrir disponibilidade da API, taxa de 5xx, latência p95/p99,
  conexões/uso do PostgreSQL, Redis, quantidade e idade de eventos pendentes,
  retries e dead letters. Destino de notificação on-call deve estar configurado
  e testado antes do go-live; limites iniciais estão no runbook.
- Runbook mínimo para alerta de consolidação: verificar saúde do banco e worker,
  idade/backlog, erros e dead letters; corrigir a causa antes de reprocessar; não
  editar diretamente o saldo projetado. A outbox é a trilha para reconstrução.
- Runbook mínimo de banco: interromper mudanças de schema, preservar logs,
  avaliar último backup/restauração e validar integridade antes de reabrir
  escrita. RPO/RTO do ADR-0017 são objetivos e não garantias até serem medidos
  nos exercícios de recuperação.

## Operação e resiliência

- API e worker são processos separados; lançamento e evento outbox são gravados
  na mesma transação PostgreSQL. O worker usa lock com `SKIP LOCKED`, processamento
  idempotente, backoff e dead-letter. A API continua aceitando lançamentos durante
  parada do worker enquanto o PostgreSQL estiver disponível.
- PostgreSQL indisponível impede a gravação, pois é a fonte transacional. Não há
  fila externa nem modo de escrita offline. Monitorar capacidade do disco,
  conexões e idade da outbox.
- Aplicar backup/PITR por 35 dias, snapshots mensais por 12 meses e réplica
  regional conforme o runbook. Testar restauração trimestral e failover regional
  semestralmente.
- Antes de produção, cumprir os gates do runbook: TLS, ECS Task Roles, secrets,
  alertas on-call, OIDC, proteção de borda aprovada, CI, carga e recuperação.
