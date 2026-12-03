---
name: backend-validator
description: Valida mudanças e implementações no backend Laravel/PHP do fluxo de caixa contra arquitetura, requisitos, segurança, contrato OpenAPI e qualidade.
metadata:
  short-description: Validação do backend
---

# Validador do backend

Use esta skill para revisar ou verificar uma implementação backend antes de
considerá-la pronta. Fundamente a avaliação em evidências no código,
configuração e resultados de comandos. Esta skill orienta validação; não altere
código automaticamente. Corrija apenas se o usuário também pedir
implementação/correção.

## Fontes de verdade

- Requisitos funcionais: [`docs/features/`](../../../docs/features/).
- Requisitos não funcionais: [`docs/requirements/non-functional.md`](../../../docs/requirements/non-functional.md).
- Contrato HTTP: [`docs/api/openapi.yaml`](../../../docs/api/openapi.yaml).
- Arquitetura e aplicação: skills `backend-architecture` e
  `backend-implementation` em `.codex/skills/`.
- Rastreabilidade do desafio: [`docs/requirements/challenge-traceability.md`](../../../docs/requirements/challenge-traceability.md).

Se código e documentação divergirem, registre a divergência como achado; não
escolha silenciosamente qual representa o comportamento correto.

## Escopo de validação

### Arquitetura e domínio

- Verifique se Ledger/DailyBalance e os limites de responsabilidade
  correspondem às features documentadas.
- Avalie dependências Clean Architecture: domínio/aplicação não devem depender
  de Laravel, Eloquent, PostgreSQL, HTTP, fila ou provedor externo.
- Confira se controllers, models e jobs atuam como adaptadores, sem concentrar
  regras financeiras ou casos de uso.
- Verifique se gravar lançamento não depende sincronicamente da consolidação.

### PHP e Laravel

- Confira PHP 8.4 e compatibilidade declarada de Laravel/dependências.
- Verifique Composer PSR-4: namespaces e caminhos correspondem e autoload é
  reproduzível.
- Verifique PSR-12 usando formatter/linter configurado; não declare
  conformidade apenas por inspeção visual.
- Procure tipos frágeis, `float` em valores financeiros, dependências
  desnecessárias e regras de domínio presas ao framework.

### Persistência e requisitos funcionais

- Verifique migrations PostgreSQL, constraints, índices, transações e
  integridade de conta/data/moeda. Confirme testes em PostgreSQL quando o
  comportamento depender do banco.
- Confira `business_date DATE` versus instantes `TIMESTAMPTZ` UTC; rejeite a
  decomposição redundante de um instante em data/hora. Confirme índices contra
  filtros/ordenações reais e planos de consulta representativos.
- Verifique retenção: logs de produção por 30 dias; expurgo em 1 ano limitado a
  dados operacionais concluídos e elegíveis. Confirme que lançamentos, chaves de
  idempotência necessárias e outbox pendente/dead-letter não são apagados. Exija
  dry-run, reconciliação, backup/restore e monitoramento para jobs destrutivos.
- Confira TTL padrão de 300 segundos para cache não financeiro; dados
  financeiros precisam de política específica de invalidação/consistência e
  isolamento por conta. Cache não pode ser fonte de verdade.
- Confira precisão monetária, imutabilidade/estorno, timezone de negócio e
  timestamps UTC.
- Verifique gravação atômica de lançamento e outbox, idempotência do produtor e
  consumidor, retentativas, replay e prevenção de duplicidade.
- Confira fluxos e critérios de aceite em `docs/features/`.

### API e integrações

- Compare rotas, schemas, status HTTP, filtros, paginação, erros e exemplos com
  `docs/api/openapi.yaml`; identifique divergências.
- Verifique documentação de OAuth/scopes, `Idempotency-Key`, correlation ID e
  consistência eventual.
- Confirme timeout e tratamento de falhas nas integrações; escrita não pode
  ser repetida sem idempotência.

### OAuth e segurança

- Confirme validação de access token: assinatura/JWKS, emissor, audiência,
  expiração e scopes. ID token não pode ser bearer da API.
- Verifique autorização por comerciante/conta e testes de isolamento
  multi-tenant.
- Procure exposição de tokens, secrets ou dados financeiros em logs, respostas,
  imagens Docker, arquivos versionados ou telemetria.
- Confira TLS/CORS/rate limiting/secrets de acordo com o ambiente.

### Health checks e observabilidade

- Confirme `GET /api/v1/health/live` e `GET /api/v1/health/ready` conforme
  contrato. Liveness não consulta serviços remotos; readiness verifica
  dependências síncronas essenciais com timeout.
- Falha na fila de consolidação não deve tirar a API de lançamentos da
  readiness se DB/outbox permitem aceitar lançamentos. Separe health do worker
  quando necessário.
- Health público não deve revelar detalhes internos. Docker HEALTHCHECK e
  probes devem corresponder aos processos certos.
- Verifique métricas/logs/traces para latência, erros, throughput, lag e idade
  do consolidado, com redação de dados sensíveis.

### Docker, ambientes e operação

- Confira execução Docker reproduzível de API, PostgreSQL e worker/fila
  necessária, build reproduzível e usuário não-root quando suportado.
- Verifique separação de `dev`, `stage` e `prod`, ausência de secrets em
  imagens, debug desligado em stage/prod e instruções de migrations/rollback.
- Não alegue prontidão produtiva sem evidência de backup, recuperação e
  operação.

### Testes e coverage

- Inspecione testes unitários de domínio/aplicação, feature/integração com
  PostgreSQL e casos de falha, concorrência e idempotência.
- Quando autorizado e viável, execute lint, análise estática, testes e coverage
  definidos pelo repositório, preferencialmente via Docker.
- Confirme se relatório mede linhas e branches e se domínio/aplicação atendem à
  meta de 80% de linhas definida na skill de aplicação. Registre exclusões,
  arquivos não medidos e comando usado.
- Não invente resultados. Se dependência ou serviço faltar, registre o comando
  e a limitação como não verificados.

## Formato do relatório

1. **Resultado geral:** aprovado, aprovado com ressalvas ou reprovado, com
   justificativa objetiva.
2. **Achados:** severidade (crítica/alta/média/baixa), evidência com caminho e
   linha, risco concreto e requisito afetado.
3. **Verificações executadas:** comandos e resultados observados.
4. **Não verificado:** pontos sem evidência, ambiente indisponível ou requisito
   ainda pendente de decisão.

Priorize defeitos que ameacem integridade financeira, isolamento entre contas,
perda de lançamentos, exposição de credenciais ou indisponibilidade dos fluxos
de negócio. Não classifique preferência de estilo como defeito funcional.
