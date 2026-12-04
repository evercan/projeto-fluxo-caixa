# Diagramas C4

Diagramas da arquitetura do sistema usando os níveis 1, 2 e 3 do modelo C4.
Os arquivos usam Mermaid para que possam ser revisados junto à documentação.

Para uma visão consolidada de apresentação, com fluxos, contratos e
apontamentos sobre decisões pendentes, consulte a
[Arquitetura de solução — Fluxo de Caixa Diário](../arquitetura-solucao.md).

Arquivo editável para apresentação no Draw.io: [fluxo-caixa-c4.drawio](fluxo-caixa-c4.drawio).\n\nPara uma visão de infraestrutura usando os componentes nativos da AWS, consulte [System Design AWS](system-design-aws.drawio).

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
  fornecedor IdP de stage/prod ainda não foi escolhido. AWS é a única cloud
  alvo; ECS/Fargate é a primeira implantação e GitHub Actions executa CD.
- CDN/WAF são detalhes de implantação AWS, condicionados a requisitos e custo.
  Consulte [implantação-alvo](../target-deployment.md) e [ADR-0019](../../adr/0019-aws-ecs-e-GitHub Actions-cd.md).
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
