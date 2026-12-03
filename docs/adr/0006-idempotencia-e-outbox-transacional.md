# ADR-0006: Idempotência e outbox transacional

- **Status:** Accepted
- **Data:** 2026-12-01
- **Decisores:** Arquitetura do projeto
- **Áreas:** Backend, persistência, confiabilidade

## Contexto

Clientes podem repetir uma criação após timeout. Cada lançamento também precisa
atualizar a consolidação diária. Gravar o lançamento e encaminhar sua
atualização em operações separadas pode deixar os dados inconsistentes.

## Decisão

Exigir `Idempotency-Key` ao criar lançamento. Na mesma transação PostgreSQL,
gravar lançamento, associação entre conta/chave e evento pendente na outbox.
Repetição com mesma chave e conteúdo retorna o resultado original; conteúdo
diferente com a mesma chave resulta em conflito.

Um worker consome eventos com locks e `SKIP LOCKED`, aplica a consolidação
idempotentemente e marca o evento como processado. Falhas recebem tentativas
com backoff e eventos não recuperáveis podem ser reprocessados da dead-letter.

## Alternativas consideradas

### Atualização síncrona após salvar lançamento

- **Vantagens:** saldo atualizado no caminho HTTP.
- **Desvantagens:** falha entre as operações pode gerar inconsistência e aumentar latência.
- **Motivo para não escolher:** não oferece atomicidade entre gravação e processamento sem transação compartilhada.

### Broker sem outbox

- **Vantagens:** processamento assíncrono com broker dedicado.
- **Desvantagens:** persiste a janela entre commit do banco e envio da mensagem.
- **Motivo para não escolher:** broker isolado não resolve atomicidade entre estado de negócio e evento.

## Consequências

### Positivas

- Repetições não criam lançamentos duplicados.
- Intenção de atualizar saldo é persistida atomicamente com o lançamento.
- Workers podem processar eventos em concorrência.

### Custos e riscos

- Outbox exige monitoramento de backlog, retenção e procedimento de dead-letter.
- Worker pode falhar após aplicar efeito e antes de confirmar; o efeito precisa ser idempotente.

### Impactos operacionais

- **Desenvolvimento:** alterações de estado assíncronas escrevem o evento na transação de origem.
- **Deploy e infraestrutura:** executar worker com a mesma imagem e política de reinício.
- **Observabilidade e suporte:** monitorar idade e quantidade de pendentes, tentativas e dead-letter.
- **Segurança e dados:** chave é delimitada por conta e não deve conter dado sensível.

## Plano de implementação e validação

- Persistência transacional em `EloquentCashflowStore`.
- Schema na migration de cashflow.
- Processamento em `OutboxProcessor` e comandos `outbox:*`.

## Referências

- [Feature de lançamentos](../features/ledger-entries.md)
- [Feature de consolidação](../features/daily-consolidation.md)
- [Migration](../../backend/database/migrations/2026_12_01_000001_create_cashflow_tables.php)
- [Retenção e expurgo de dados](0013-retencao-e-expurgo-de-dados.md)
