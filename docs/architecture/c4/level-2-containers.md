# C4 — Nível 2: Containers

## Escopo

O diagrama detalha as aplicações e os stores que compõem a solução. “Container”
no C4 significa unidade executável/deployável, não necessariamente container
Docker. Os containers abaixo refletem o Compose de desenvolvimento; a topologia
alvo de stage/prod está documentada, mas ainda não foi provisionada.

```mermaid
flowchart LR
    merchant["Pessoa: Comerciante / usuário autorizado"]
    spa["Container: SPA Angular / Nginx 1.27<br/>Implementado — assets estáticos e Authorization Code + PKCE"]
    nginx["Container: Nginx 1.30.8<br/>Implementado no Compose — proxy HTTP local"]
    api["Container: API Laravel 13 / PHP-FPM 8.4<br/>Implementado — endpoints REST, autenticação, validação e casos de uso"]
    worker["Container: Worker Laravel / PHP CLI 8.4<br/>Implementado no Compose — comando outbox:work"]
    postgres[("Container: PostgreSQL 17<br/>ledger_entries, idempotency_records, outbox_events, daily_balances")]
    redis[("Container: Redis 7<br/>cache JWKS e rate limiting compartilhado")]
    idp["Sistema de identidade OIDC<br/>Dev local: Keycloak 26.8.2<br/>Stage/prod: IdP externo a escolher"]

    merchant -->|Usa| spa
    spa -->|Proxy HTTP /api/| nginx
    spa -.->|Authorization Code + PKCE| idp
    nginx -->|FastCGI| api
    api -->|Transações, consultas e eventos atômicos| postgres
    api -->|Cache JWKS e limites de taxa| redis
    api -->|Valida access token com JWKS| idp
    worker -->|Reivindica eventos e atualiza saldos| postgres

    classDef planned stroke-dasharray: 5 5;
    class idp planned;
```

## Responsabilidades dos containers

| Container | Responsabilidade | Estado / ambiente |
| --- | --- | --- |
| SPA Angular / Nginx | Entrega assets Angular e encaminha `/api/` ao proxy da API; fallback de rotas para `index.html`. | Implementado em `frontend/`, serviço Compose publicado em `127.0.0.1:8080`. |
| Nginx | Recebe HTTP e encaminha requisições PHP por FastCGI. | Compose local; alvo de produção usa ALB/EKS e stage usa Load Balancer/GKE; TLS e recursos ainda não provisionados. |
| API Laravel | Autentica access tokens, autoriza scopes, executa casos de uso e responde JSON/OpenAPI. | Código presente em `backend/`. |
| Worker Laravel | Processa a outbox e atualiza a projeção de saldos de forma idempotente. | Serviço `worker` no Compose, mesma imagem da API e comando diferente. |
| PostgreSQL | Fonte transacional dos lançamentos, idempotência, eventos e saldos diários. | PostgreSQL 17 no Compose; alvo stage em Cloud SQL e produção em RDS Multi-AZ, ainda não provisionados. |
| Redis | Cache de JWKS e backend compartilhado para rate limiting. | Redis 7 no Compose; alvo stage Memorystore e produção ElastiCache, ainda não provisionados. |
| IdP OIDC do ambiente | Emite tokens e publica chaves para validação. | Keycloak 26.8.2 no Compose de desenvolvimento; IdP externo de stage/prod ainda não selecionado. |

## Limites de rede locais

- Nginx da API publica `127.0.0.1:8000` no host de desenvolvimento.
- Nginx da SPA publica `127.0.0.1:8080`; o browser usa `/api/` same-origin e o proxy encaminha à API.
- PostgreSQL publica `127.0.0.1:5433` por padrão para uso local (`DB_FORWARD_PORT` configurável).
- Redis permanece na rede interna do Compose.
- API e worker acessam PostgreSQL e Redis pela rede Compose.
- O overlay `dev-environment/compose.yaml` inicia Keycloak 26.8.2 para o
  desenvolvimento local. Ele não faz parte da imagem Laravel nem foi aprovado
  como IdP de stage/prod.
- Em stage/prod, TLS, ingress, rede privada, secrets e identidade de workload
  dependem da plataforma que vier a ser escolhida.

## Implementação

- [ADR-0010 — SPA e proxy same-origin](../../adr/0010-spa-angular-e-proxy-same-origin.md)
- [Compose](../../../backend/compose.yaml)
- [Dockerfile PHP](../../../backend/Dockerfile)
- [Dockerfile Nginx](../../../backend/docker/nginx/Dockerfile)
- [README do backend](../../../backend/README.md)

