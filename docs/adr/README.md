# Architecture Decision Records (ADR)

Esta pasta registra decisões arquiteturais relevantes do Fluxo de Caixa. Cada
ADR preserva contexto, decisão, consequências e alternativas para que mudanças
futuras tenham histórico e motivação claros.

## Como usar

1. Copie [`0000-template.md`](0000-template.md) para o próximo número sequencial.
2. Use o nome `NNNN-titulo-em-kebab-case.md`.
3. Registre uma decisão por ADR. Se ela mudar, crie outro ADR em vez de apagar
   o histórico; marque o anterior como substituído.
4. Mantenha regras de negócio nas [features](../features/), requisitos
   transversais em [requirements](../requirements/) e contrato de integração no
   [OpenAPI](../api/openapi.yaml). ADRs explicam escolhas técnicas e trade-offs.

## Status

- **Proposed**: em discussão, ainda não adotada.
- **Accepted**: aprovada e vigente.
- **Rejected**: avaliada e não adotada.
- **Superseded by ADR-NNNN**: substituída por outro ADR.
- **Deprecated**: não recomendada, mas ainda presente no sistema.

## Índice

| ADR | Decisão | Status |
| --- | --- | --- |
| [0001](0001-clean-architecture-no-backend.md) | Clean Architecture no backend | Accepted |
| [0002](0002-monolito-modular-laravel.md) | Monólito modular com Laravel | Accepted |
| [0003](0003-postgresql-como-banco-relacional.md) | PostgreSQL como banco relacional | Accepted |
| [0004](0004-autenticacao-oauth-oidc.md) | Autenticação OAuth 2.0 / OpenID Connect | Accepted |
| [0005](0005-api-rest-versionada-com-openapi.md) | API REST versionada e OpenAPI | Accepted |
| [0006](0006-idempotencia-e-outbox-transacional.md) | Idempotência e outbox transacional | Accepted |
| [0007](0007-agregacao-diaria-assincrona.md) | Consolidação diária assíncrona | Accepted |
| [0008](0008-execucao-dockerizada-por-ambiente.md) | Execução conteinerizada por ambiente | Accepted |
| [0009](0009-seguranca-api-owasp.md) | Controles de segurança da API alinhados ao OWASP | Accepted |
| [0010](0010-spa-angular-e-proxy-same-origin.md) | Angular como framework do frontend SPA | Accepted |
| [0011](0011-observabilidade-local-open-telemetry.md) | Stack local de observabilidade com OpenTelemetry e Grafana | Accepted |
| [0012](0012-severidade-e-status-http-em-logs.md) | Severidade de logs e status HTTP | Accepted |
| [0013](0013-retencao-e-expurgo-de-dados.md) | Retenção e expurgo de dados | Accepted |
| [0014](0014-datas-timestamps-e-indices.md) | Datas, timestamps e índices de consulta | Accepted |
| [0015](0015-ttl-e-uso-de-cache.md) | TTL padrão e limites de uso de cache | Accepted |
| [0016](0016-waf-gerenciado-na-borda.md) | WAF gerenciado na borda das aplicações | Superseded by ADR-0019 (plataforma) |
| [0017](0017-operacao-de-producao-aws.md) | Baseline de operação de produção na AWS | Superseded by ADR-0019 (topologia) |
| [0018](0018-gitflow-branches-e-releases.md) | GitFlow para branches e releases | Accepted |
| [0019](0019-aws-ecs-e-github-actions.md) | AWS único, ECS/Fargate e GitHub Actions para CD | Accepted |
| [0020](0020-stage-us-east-1-production-sa-east-1.md) | Produção em São Paulo e stage econômico em Virginia | Accepted |

O protocolo OAuth/OIDC é definido. O ambiente local usa Keycloak pelo overlay
`dev-environment/compose.yaml`; o IdP externo de produção é gate de go-live. O
código recebe issuer, audience e JWKS URL por configuração. A operação-alvo está
em [ADR-0017](0017-operacao-de-producao-aws.md) e no
[runbook de produção](../operations/production-runbook.md).
