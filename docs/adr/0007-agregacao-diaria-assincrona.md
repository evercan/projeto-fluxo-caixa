# ADR-0007: Consolidação diária assíncrona

- **Status:** Accepted
- **Data:** 2026-12-01
- **Decisores:** Arquitetura do projeto
- **Áreas:** Backend, domínio, persistência, performance

## Contexto

O sistema consulta entradas, saídas e saldo por conta/dia. Recalcular todos os
lançamentos a cada leitura aumenta o custo com o histórico. Fazer a agregação
síncrona também aumenta o tempo de resposta da criação.

## Decisão

Manter uma projeção `daily_balances` por conta e data, atualizada pelo worker
através dos eventos da outbox. A API lê a projeção. Para dias ainda sem
movimentação, a consulta pode retornar valores zero sem materializar uma linha.
Lançamentos e eventos são a fonte para reconstrução da projeção.

## Alternativas consideradas

### Agregar lançamentos em toda leitura

- **Vantagens:** não mantém projeção separada.
- **Desvantagens:** custo cresce junto com o histórico.
- **Motivo para não escolher:** consulta precisa manter custo previsível.

### Atualizar agregado dentro da criação

- **Vantagens:** projeção pronta ao responder a criação.
- **Desvantagens:** adiciona trabalho e acoplamento ao caminho HTTP.
- **Motivo para não escolher:** a outbox permite atualizar de forma assíncrona e confiável.

## Consequências

### Positivas

- Consulta lê uma projeção compacta.
- O cálculo ocorre fora do caminho HTTP.
- Projeção pode ser reconstruída a partir dos registros fonte.

### Custos e riscos

- Existe consistência eventual entre lançamento recente e saldo consultado.
- A falha do worker atrasa atualização até recuperação/reprocessamento.
- Consumidores devem considerar `updated_at` ao exibir dados recentes.

### Impactos operacionais

- **Desenvolvimento:** tratar saldos como dados derivados e manter processamento idempotente.
- **Deploy e infraestrutura:** manter worker ativo e ajustar capacidade ao backlog.
- **Observabilidade e suporte:** acompanhar atraso e eventos pendentes/em dead-letter.
- **Segurança e dados:** toda leitura e escrita da projeção é limitada por conta.

## Plano de implementação e validação

- Leitura em `EloquentDailyBalanceStore`.
- Atualização em `OutboxProcessor`.
- Contrato de leitura em [OpenAPI](../api/openapi.yaml).

## Referências

- [Feature de consolidação diária](../features/daily-consolidation.md)
- [Idempotência e outbox](0006-idempotencia-e-outbox-transacional.md)
