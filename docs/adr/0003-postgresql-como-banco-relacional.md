# ADR-0003: PostgreSQL como banco relacional principal

- **Status:** Accepted
- **Data:** 2026-12-01
- **Decisores:** Arquitetura do projeto
- **Áreas:** Dados, backend, infraestrutura

## Contexto

O sistema registra lançamentos e consolida valores por conta e data. Lançamento,
chave de idempotência e evento de atualização devem ser consistentes. Valores
monetários não podem depender de ponto flutuante.

## Decisão

Usar PostgreSQL como banco principal. Valores financeiros são persistidos em
decimal de precisão fixa (`NUMERIC(14,2)`). Constraints e índices protegem
integridade; adapters de persistência isolam o acesso ao banco. Transações
atômicas protegem comandos de negócio e `FOR UPDATE SKIP LOCKED` coordena workers.

## Alternativas consideradas

### SQLite

- **Vantagens:** configuração local simples.
- **Desvantagens:** concorrência e recursos diferem do ambiente pretendido.
- **Motivo para não escolher:** não representa o alvo que precisa de locks de linha.

### MySQL

- **Vantagens:** banco relacional maduro e conhecido.
- **Desvantagens:** exigiria outra base de operação e validação de tipos/locks.
- **Motivo para não escolher:** PostgreSQL atende às transações e consultas requeridas e já é a escolha do projeto.

## Consequências

### Positivas

- Transações protegem gravações relacionadas.
- Precisão decimal evita erros de ponto flutuante em dinheiro.
- Locks permitem consumo concorrente de eventos.

### Custos e riscos

- O serviço exige backup, monitoramento, atualização e recuperação planejados.
- Migrações devem ser compatíveis com a versão PostgreSQL usada nos ambientes.

### Impactos operacionais

- **Desenvolvimento:** Compose fornece PostgreSQL local.
- **Deploy e infraestrutura:** stage/prod precisam de serviço durável e conexão protegida por TLS.
- **Observabilidade e suporte:** monitorar conexões, latência, locks e espaço.
- **Segurança e dados:** menor privilégio, backups protegidos e criptografia em trânsito.

## Plano de implementação e validação

- Configuração em `backend/config/database.php`.
- Schema em `backend/database/migrations/2026_12_01_000001_create_cashflow_tables.php`.
- Serviço local em `backend/compose.yaml`.

## Referências

- [Requisitos não funcionais](../requirements/non-functional.md)
- [Feature de lançamentos](../features/ledger-entries.md)
- [Feature de consolidação diária](../features/daily-consolidation.md)
