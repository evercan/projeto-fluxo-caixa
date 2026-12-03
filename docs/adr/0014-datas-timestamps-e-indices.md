# ADR-0014: Datas, timestamps e índices de consulta

- **Status:** Accepted
- **Data:** 2026-12-03
- **Decisores:** Arquitetura do projeto
- **Áreas:** Dados, backend, desempenho

## Contexto

O produto recebe uma data civil de negócio e também precisa registrar instantes
técnicos de criação e atualização. São conceitos diferentes: usar o instante de
criação para inferir o dia do saldo pode deslocar lançamentos em bordas de fuso.
Há também uma proposta de separar data e hora para acelerar consultas, que deve
ser avaliada contra os filtros e índices já existentes.

## Decisão

- Persistir `business_date` como `DATE`, pois representa o dia civil informado
  pelo comerciante e não contém hora ou fuso.
- Persistir instantes técnicos como `TIMESTAMPTZ` e gravá-los/interpretá-los em
  UTC. Exemplos: `created_at`, `updated_at`, `available_at`, `processed_at`.
- Não dividir um mesmo instante técnico em colunas `date` e `time`. Consultas por
  instante usam intervalo semiaberto (`>= início`, `< fim`) no timestamp; consultas
  do domínio diário usam `business_date`.
- Criar índices compostos na ordem das colunas de igualdade e filtro/ordenação
  demonstrados pelas consultas. Manter `ledger_entries(account_id,
  business_date, created_at)` para o filtro de conta/data e ordenação cronológica;
  manter a chave única de `daily_balances(account_id, business_date, currency)`.
- Não adicionar partições ou índices redundantes sem plano de consulta e medição
  que demonstrem gargalo. Revalidar índices com `EXPLAIN (ANALYZE, BUFFERS)` em
  volume representativo.

## Alternativas consideradas

### Colunas separadas para data e hora de `created_at`

- **Vantagens:** podem ser exibidas separadamente sem formatação na aplicação.
- **Desvantagens:** duplicam informação, dificultam ordenação/intervalos,
  carregam risco de inconsistência e exigem mais lógica de fuso.
- **Motivo para não escolher:** PostgreSQL compara e indexa `TIMESTAMPTZ` como um
  único valor; índices compostos atendem aos filtros reais sem decompor o instante.

### Usar apenas `created_at` para agrupar o saldo diário

- **Vantagens:** elimina o campo de data de negócio.
- **Desvantagens:** o dia de negócio pode divergir do instante de recepção e do
  fuso do comerciante.
- **Motivo para não escolher:** a entrada já exige `business_date` como data
  civil explícita.

## Consequências

### Positivas

- Mantém semântica clara entre data de negócio e instante técnico.
- Permite filtros indexáveis sem função aplicada à coluna timestamp.
- Preserva ordenação cronológica e precisão de UTC.

### Custos e riscos

- O índice composto ocupa espaço de armazenamento e deve ser confirmado com
  consultas reais/planos de execução.
- Consultas por instante precisam calcular corretamente limites UTC; se no futuro
  houver timezone por conta, o serviço deve converter bordas de dia antes da
  consulta.

### Impactos operacionais

- **Desenvolvimento:** usar `DATE` para `business_date` e `TIMESTAMPTZ` para
  instantes; não usar `whereDate(created_at, ...)` em consultas de alta frequência.
- **Deploy e infraestrutura:** criar ou alterar índices com migrações compatíveis
  com produção e avaliar criação concorrente em tabelas grandes.
- **Observabilidade e suporte:** medir latência e planos das consultas por conta,
  intervalo de negócio e idade da outbox.
- **Segurança e dados:** timestamps são UTC; não inferir fuso ou dia local sem
  timezone explicitamente definida para a conta.

## Plano de implementação e validação

- O schema atual já implementa `business_date DATE`, timestamps com fuso e
  índices de conta/data, definido em
  `backend/database/migrations/2026_12_01_000001_create_cashflow_tables.php`.
- Manter o esquema atual; só alterar índices após capturar plano de consulta e
  testar com volume representativo.
- Incluir checagem de tipos temporais e alinhamento dos índices na revisão de
  migrations e performance.

## Referências

- [Migration de tabelas financeiras](../../backend/database/migrations/2026_12_01_000001_create_cashflow_tables.php)
- [Feature de lançamentos](../features/ledger-entries.md)
- [Feature de consolidação](../features/daily-consolidation.md)
- [Requisitos não funcionais](../requirements/non-functional.md)
