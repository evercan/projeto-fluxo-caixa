# Diagramas C4

Diagramas da arquitetura do sistema usando os níveis 1, 2 e 3 do modelo C4.
Os arquivos usam Mermaid para que possam ser revisados junto à documentação.

Para uma visão consolidada de apresentação, com fluxos, contratos e
apontamentos sobre decisões pendentes, consulte a
[Arquitetura de solução — Fluxo de Caixa Diário](../arquitetura-solucao.md).

| Nível | Diagrama | Escopo |
| --- | --- | --- |
| 1 | [Contexto do sistema](level-1-system-context.md) | Pessoas, sistema de fluxo de caixa e sistemas externos. |
| 2 | [Containers](level-2-containers.md) | SPA, API, worker, PostgreSQL, Redis e proxy HTTP. |
| 3 | [Componentes da API](level-3-api-components.md) | Componentes internos do container Laravel API. |

## Convenções

- **Implementado** indica elementos presentes no código ou no Compose atual.
- **Planejado** indica decisões de arquitetura que ainda não têm implementação
  correspondente. A SPA Angular e o Keycloak de desenvolvimento têm execução
  local; o IdP de produção e o provisionamento cloud seguem como gates de
  entrada em produção.
- O protocolo OIDC está decidido. Keycloak é somente o IdP local de dev; o
  fornecedor IdP de stage/prod e a infraestrutura cloud ainda não foram escolhidos.
- CDN/WAF são detalhes de implantação: ambas as variantes usam Imperva Cloud
  WAF; AWS mantém CloudFront e GCP mantém External Application Load Balancer +
  Cloud CDN para assets. As
  escolhas e os fluxos estão no documento de [implantação-alvo](../target-deployment.md).
- Os containers `app` e `worker` executam a mesma imagem Laravel; são
  processos com responsabilidades e comandos distintos. A SPA é uma imagem
  separada, baseada em Nginx.
- No L3, o limite de componentes é o container da API Laravel. O worker é
  mostrado como sistema/container adjacente quando interage com a API e o banco.

## Fontes

- [System Blueprint](../../system-blueprint-overview.md)
- [OpenAPI](../../api/openapi.yaml)
- [Features](../../features/README.md)
- [ADRs](../../adr/README.md)
- [Compose do backend](../../../backend/compose.yaml)
