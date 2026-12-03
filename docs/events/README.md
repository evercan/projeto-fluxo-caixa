# Contrato interno da outbox

## Evento `LedgerEntryRegistered` — versão 1

O evento é persistido na tabela PostgreSQL `outbox_events` e lido pelo worker
`outbox:work`. Não é publicado em broker externo. A outbox é uma fila durável,
com entrega interna pelo menos uma vez; o consumidor grava o agregado e marca o
evento processado na mesma transação.

| Coluna | Contrato |
| --- | --- |
| `id` | UUID único do evento. |
| `event_type` | Identificador estável `LedgerEntryRegistered`. |
| `schema_version` | Versão inteira do payload; atualmente `1`. |
| `aggregate_id` | UUID do lançamento registrado. |
| `account_id` | UUID da conta autorizada que originou o lançamento. |
| `business_date` | Data de negócio `YYYY-MM-DD`. |
| `created_at` | Instante UTC de criação do evento. |
| `payload` | JSON conforme [`ledger-entry-registered.v1.schema.json`](ledger-entry-registered.v1.schema.json). |

`account_id`, `business_date` e o identificador do lançamento aparecem também
no payload. Os valores duplicados devem ser idênticos aos campos de indexação
da linha; alterações futuras do contrato devem manter essa invariável ou criar
nova versão.

## Compatibilidade e falhas

- Mudança incompatível cria nova versão de schema; não reinterpretar eventos
  v1 já persistidos.
- O worker reconhece somente o tipo e a versão implementados. Evento desconhecido
  é retentado segundo a política da outbox e vai para dead-letter; não é
  silenciosamente descartado nem aplicado parcialmente.
- Reprocessar uma linha dead-letter exige corrigir a causa e usar o comando
  `outbox:requeue-dead-letter`; a aplicação do efeito e `processed_at` são
  atômicos.
- O contrato descreve o formato interno persistido. Publicação para consumidores
  externos exigiria contrato de transporte, autenticação, retenção e estratégia
  adicional de compatibilidade.

## Implementação

- Produção: `EloquentCashflowStore` grava o evento junto ao lançamento.
- Consumo: `OutboxProcessor` atualiza `daily_balances` e conclui o evento numa
  transação PostgreSQL.
- Schema: migration `2026_12_01_000001_create_cashflow_tables.php` e migration
  `2026_12_02_000001_add_schema_version_to_outbox_events.php`.
- Decisão: [ADR-0006](../adr/0006-idempotencia-e-outbox-transacional.md).
