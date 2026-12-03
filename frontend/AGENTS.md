---
project: fluxo-caixa-frontend
type: frontend-spa
stack:
  framework: Angular
  language: TypeScript
architecture: Clean Architecture
identity: OAuth 2.0 / OpenID Connect
---

# Frontend do Fluxo de Caixa

Para implementação frontend, use [`../agents/arch-frontend-web-developer.md`](../agents/arch-frontend-web-developer.md)
como orientação do agente deste projeto. Esse arquivo reúne regras Angular,
TypeScript, integração, segurança, acessibilidade, Docker e testes.

Consulte as skills conforme a tarefa:

- Arquitetura: [`../.codex/skills/frontend-architecture/SKILL.md`](../.codex/skills/frontend-architecture/SKILL.md).
- Implementação: [`../.codex/skills/frontend-implementation/SKILL.md`](../.codex/skills/frontend-implementation/SKILL.md).
- Revisão/validação: [`../.codex/skills/frontend-validator/SKILL.md`](../.codex/skills/frontend-validator/SKILL.md).

Fontes de requisitos e contrato:

- Features e critérios de aceite: [`../docs/features/`](../docs/features/).
- Requisitos não funcionais: [`../docs/requirements/non-functional.md`](../docs/requirements/non-functional.md).
- Contrato HTTP: [`../docs/api/openapi.yaml`](../docs/api/openapi.yaml).
- Rastreabilidade dos critérios do desafio: [`../docs/requirements/challenge-traceability.md`](../docs/requirements/challenge-traceability.md).

Mantenha esses documentos como fontes separadas: comportamento de negócio em
features, requisitos transversais em requirements e contrato de integração no
OpenAPI. Se uma tarefa alterar mais de uma dessas áreas, atualize as fontes
afetadas e mantenha-as coerentes.

Siga a [ADR-0010](../docs/adr/0010-spa-angular-e-proxy-same-origin.md): Angular
com TypeScript é o framework padrão do frontend; preserve os limites entre
apresentação, casos de uso e adaptadores, e não introduza outro framework de SPA
sem uma nova decisão arquitetural.

## Nomenclatura e organização do código

Siga as convenções Angular/TypeScript e estas regras específicas do projeto:

- Use `PascalCase` para classes, interfaces, enums, types e componentes; nomes
  de arquivos seguem kebab-case com sufixo de papel (`.component.ts`,
  `.service.ts`, `.models.ts`, `.use-cases.ts`, `.routes.ts`). Use `camelCase`
  para funções, métodos, propriedades, variáveis e parâmetros; `UPPER_SNAKE_CASE`
  para constantes globais imutáveis compartilhadas. Mantenha nomes e arquivos
  consistentes com os padrões Angular e as ferramentas do workspace.
- Não use prefixos húngaros (`str`, `arr`, `obj`) nem prefixe interfaces com
  `I`. Não use `Service` como sufixo genérico para qualquer classe: reserve-o
  para adaptadores com dependências/efeitos (HTTP, autenticação, storage), e
  nomeie casos de uso por ação/intenção (`RegisterLedgerEntry`, `ListBalances`).
- Use sufixos explícitos para papéis Angular: `Component`, `Directive`,
  `Pipe`, `Service`, `Guard`, `Interceptor` e `Module` apenas quando o
  workspace usar módulos. Componentes usam selector `app-<kebab-case>`;
  diretivas usam prefixo `app` e nome camelCase conforme convenção Angular.
- Nomeie métodos com verbo e resultado/domínio (`loadEntries`, `registerEntry`,
  `formatAmount`). Predicados booleanos usam `is`, `has`, `can` ou `should`.
  Handlers de interação podem usar `on` seguido do evento/intenção (`onSubmit`);
  evite nomes vagos (`doAction`, `processData`) e prefixos repetidos no mesmo
  contexto.
- Use `camelCase` para propriedades JSON/TypeScript, respeitando o contrato
  OpenAPI; use `kebab-case` em rotas e seletores. Não transforme formatos de
  dados silenciosamente na borda HTTP: faça o mapeamento em adaptador explícito
  quando backend e frontend tiverem convenções diferentes.
- Mantenha regras de domínio em funções/types sem dependência Angular quando
  possível; componentes focam apresentação e interação. Não crie abstrações ou
  arquivos apenas para seguir sufixos sem haver uma responsabilidade concreta.
- Testes seguem `<nome-da-unidade>.spec.ts` e descrevem comportamento observável
  (`should ...`) em vez de detalhes privados de implementação.
- Preserve nomes requeridos por Angular, bibliotecas ou geração de código. Em
  caso de exceção, siga a convenção da ferramenta e registre o motivo na
  mudança.
