# C4 — Nível 3: Componentes da API Laravel

## Escopo

O diagrama detalha componentes dentro do container `app` (Laravel API). O
container `worker` é mostrado fora desse limite porque é outro processo Docker,
embora use a mesma imagem de aplicação. Os nomes representam as responsabilidades
presentes no backend atual.

```mermaid
flowchart TB
    subgraph ApiContainer[Container: API Laravel 13 / PHP-FPM 8.4]
        request["HTTP Request / Laravel Router<br/>routes/api.php"]
        correlation["CorrelationId Middleware<br/>X-Correlation-ID"]
        oidc["AuthenticateOidc Middleware<br/>valida access token"]
        scopes["RequireScope Middleware<br/>ledger:read / ledger:write / balances:read"]
        controllers["HTTP Controllers<br/>LedgerEntryController, DailyBalanceController, HealthController"]
        usecases["Application Use Cases<br/>RegisterLedgerEntry, ListLedgerEntries, ListDailyBalances"]
        ports["Application Ports<br/>LedgerEntryStore, DailyBalanceStore, AccessTokenVerifier"]
        domain["Domain<br/>LedgerEntry, Money, EntryType, IdempotencyConflict"]
        persistence["Eloquent Persistence Adapters<br/>EloquentCashflowStore, EloquentDailyBalanceStore"]
        oidcAdapter["OIDC/JWKS Adapter<br/>OidcAccessTokenVerifier"]
        composition["Composition / Rate Limits<br/>AppServiceProvider"]
        errors["API Error Mapping<br/>Problem Details"]

        request --> correlation --> oidc --> scopes --> controllers
        controllers --> usecases
        usecases --> ports
        usecases --> domain
        ports -. implementado por .-> persistence
        ports -. implementado por .-> oidcAdapter
        composition -. registra bindings .-> persistence
        composition -. registra bindings .-> oidcAdapter
        request -. exceções .-> errors
    end

    postgres[("PostgreSQL<br/>ledger_entries, idempotency_records,<br/>outbox_events, daily_balances")]
    redis[("Redis<br/>JWKS cache e rate limits")]
    idp["IdP por ambiente<br/>dev local: Keycloak 26.8.2<br/>stage/prod: fornecedor externo a escolher"]
    worker["Container: Worker Laravel<br/>outbox:work"]

    persistence -->|transações e consultas| postgres
    oidcAdapter -->|obtém JWKS / valida claims| idp
    oidcAdapter -->|cache de chaves| redis
    controllers -->|health readiness| postgres
    worker -->|consome outbox e atualiza projeção| postgres

    classDef external stroke-dasharray: 5 5;
    class idp external;
```

## Responsabilidades e mapeamento de código

| Componente | Responsabilidade | Código |
| --- | --- | --- |
| Router | Mapeia operações `/api/v1` e aplica middlewares | `backend/routes/api.php` |
| CorrelationId Middleware | Gera/propaga identificador de correlação | `backend/app/Infrastructure/Http/Middleware/CorrelationId.php` |
| AuthenticateOidc Middleware | Extrai Bearer token e autentica identidade | `backend/app/Infrastructure/Http/Middleware/AuthenticateOidc.php` |
| RequireScope Middleware | Garante scopes requeridos pela operação | `backend/app/Infrastructure/Http/Middleware/RequireScope.php` |
| HTTP Controllers | Validam/transmitem requests e formatam responses | `backend/app/Infrastructure/Http/Controllers/` |
| Application Use Cases | Orquestram registro e consultas do domínio | `backend/app/Application/` |
| Application Ports | Definem contratos para identidade e persistência | `backend/app/Application/Identity/`, `Ledger/`, `DailyBalance/` |
| Domain | Regras de dinheiro, tipo e entidade do lançamento | `backend/app/Domain/` |
| Eloquent Persistence Adapters | Implementam transações, queries, outbox e projeção | `backend/app/Infrastructure/Persistence/` |
| OIDC/JWKS Adapter | Verifica JWT RS256, claims e cache JWKS | `backend/app/Infrastructure/Security/OidcAccessTokenVerifier.php` |
| Composition / Rate Limits | Liga ports a adapters e registra rate limiters | `backend/app/Providers/AppServiceProvider.php` |
| API Error Mapping | Traduz exceções para Problem Details | `backend/bootstrap/app.php` |
| Worker | Processa eventos pendentes e mantém consolidados | `backend/app/Infrastructure/Persistence/OutboxProcessor.php`, `backend/routes/console.php` |

## Fluxos principais

### Registrar lançamento

1. Router aplica correlation ID, autenticação OIDC e verificação do scope.
2. Controller valida o payload e constrói a solicitação da aplicação.
3. `RegisterLedgerEntry` aplica as regras do domínio e usa a porta de persistência.
4. `EloquentCashflowStore` grava lançamento, idempotência e evento outbox na
   mesma transação PostgreSQL.
5. Controller responde `201`; o consolidado pode continuar pendente.

### Consultar consolidados

1. Router autentica o access token e exige `balances:read`.
2. `DailyBalanceController` encaminha o intervalo ao caso de uso.
3. `EloquentDailyBalanceStore` consulta a projeção e representa dias ainda não
   processados como pendentes, conforme o contrato.
4. O worker atualiza a projeção usando eventos da outbox, sem bloquear o fluxo
   HTTP de registro.

## Notas de arquitetura

- Dependências apontam para dentro: Application define ports e Infrastructure
  contém adapters Laravel/Eloquent/OIDC.
- `Money` representa e valida valores decimais sem ponto flutuante binário.
- O limite de confiança para `account_id` é o token verificado; o cliente não
  escolhe arbitrariamente a conta no corpo da requisição.
- A projeção `daily_balances` é derivada; a outbox garante que a intenção de
  consolidar é gravada junto com o lançamento.
- A readiness HTTP verifica PostgreSQL e não depende da disponibilidade do
  worker, preservando o requisito de que falha na consolidação não interrompa
  registro de lançamentos.

## Referências

- [Clean Architecture ADR](../../adr/0001-clean-architecture-no-backend.md)
- [Outbox ADR](../../adr/0006-idempotencia-e-outbox-transacional.md)
- [Consolidação ADR](../../adr/0007-agregacao-diaria-assincrona.md)
- [System Blueprint](../../system-blueprint-overview.md)
