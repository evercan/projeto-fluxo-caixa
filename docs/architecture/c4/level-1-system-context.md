# C4 — Nível 1: Contexto do sistema

## Escopo

O diagrama apresenta pessoas, o sistema de fluxo de caixa e seus sistemas
externos. O usuário interage pela SPA Angular implementada. O protocolo OIDC está
definido; Keycloak 26.8.2 atende somente o ambiente local de desenvolvimento.
O produto IdP de stage/prod continua pendente. API e frontend têm código e
execução local em Compose. A implantação-alvo está definida como AWS EKS para
produção, GCP GKE Standard para stage e EKS de plataforma em AWS; os recursos
ainda não foram provisionados.

```mermaid
flowchart LR
    merchant["Pessoa: Comerciante / usuário autorizado<br/>Registra e consulta movimentos financeiros"]
    cashflow["Sistema: Aplicação de Fluxo de Caixa<br/>SPA Angular + API Laravel 13<br/>Registro de lançamentos e consulta de consolidados diários"]
    identity["Sistema de identidade OAuth 2.0 / OpenID Connect<br/>Dev local: Keycloak 26.8.2<br/>Stage/prod: IdP externo a escolher"]

    merchant -->|Usa a interface web| cashflow
    cashflow -->|Authorization Code + PKCE; emissão de token| identity
    cashflow -->|HTTPS / JSON com access token Bearer; validação por JWKS| identity
```

## Relações

| Origem | Destino | Relação |
| --- | --- | --- |
| Comerciante/usuário | Aplicação de Fluxo de Caixa | Usa a SPA Angular para operar lançamentos e consultar saldos. |
| SPA Angular | IdP do ambiente | Authorization Code + PKCE; dev local usa Keycloak 26.8.2, stage/prod usam IdP externo ainda não selecionado. |
| API Laravel | IdP do ambiente | Busca JWKS por HTTPS e valida access tokens, emissor, audiência e scopes; não autentica usuários por sessão própria. |

## Estado e decisões pendentes

- A API implementa lançamentos, consulta de lançamentos, consolidação e health checks.
- A SPA Angular possui aplicação, configuração OIDC e imagem de runtime em `frontend/`; a integração deve ser configurada com o IdP escolhido antes do uso em cada ambiente.
- O IdP de stage/prod, issuer, audience, JWKS e redirect URIs devem ser
  escolhidos/configurados por ambiente. Keycloak local não representa uma
  escolha de produção.
- Os clientes e integrações externos adicionais ainda não estão identificados.

## Referências

- [System Blueprint](../../system-blueprint-overview.md)
- [Contrato da API](../../api/openapi.yaml)
- [ADR OAuth/OIDC](../../adr/0004-autenticacao-oauth-oidc.md)
