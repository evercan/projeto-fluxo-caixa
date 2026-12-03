# ADR-0018: GitFlow para branches e releases

- **Status:** Accepted
- **Data:** 2026-12-03
- **Decisores:** Responsáveis pelo projeto
- **Substitui:** —
- **Substituído por:** —
- **Áreas:** desenvolvimento, CI/CD, operação

## Contexto

O repositório usa `main` como branch principal e já valida alterações por GitHub
Actions. É necessário padronizar a integração de funcionalidades, a preparação
de releases e as correções urgentes, mantendo `main` como referência do código
pronto para produção. O runbook também define Jenkins como autoridade de
build, release e deploy; GitHub Actions permanece como validação rápida de PR.

## Decisão

Adotar GitFlow com as branches permanentes `main` e `develop` e branches de
trabalho temporárias:

- `feature/<descricao>` nasce de `develop` e retorna a `develop` por Pull
  Request.
- `release/<versao>` nasce de `develop`. Após validação, integra em `main`,
  recebe a tag `v<versao>` e também retorna a `develop`.
- `hotfix/<versao-ou-descricao>` nasce de `main`. Após validação, integra em
  `main`, recebe a tag `v<versao>` e também retorna a `develop`.
- `main` e `develop` não recebem commits diretos. Integrações são feitas por
  Pull Request e preservam os commits de merge (`--no-ff`); não usar squash
  merge nas branches `main` e `develop`.

O CI do GitHub Actions roda em pushes para as branches GitFlow e em Pull
Requests destinados a `develop`, `main` ou `release/**`. Merge para `main` é o
único evento GitFlow que pode iniciar promoção para produção, sujeita aos gates
e à aprovação definidos no runbook. A configuração de proteção das branches e
as credenciais de deploy são controles do repositório/ambiente e não são
versionados neste projeto.

O procedimento operacional e exemplos de comandos ficam em
[`docs/operations/gitflow.md`](../operations/gitflow.md).

## Alternativas consideradas

### Trunk-based development

- **Vantagens:** menos branches de longa duração e integração contínua frequente.
- **Desvantagens:** exige disciplina de feature flags e releases desacopladas
  para funcionalidades incompletas.
- **Motivo para não escolher:** o projeto solicitou um fluxo GitFlow com etapas
  explícitas de integração e preparação de release.

### GitHub Flow

- **Vantagens:** fluxo simples com branches curtas integradas diretamente à
  branch de produção.
- **Desvantagens:** não oferece uma branch de integração ou preparação de
  release dedicada.
- **Motivo para não escolher:** não atende à separação desejada entre
  integração, estabilização e produção.

## Consequências

### Positivas

- Há pontos claros para integrar funcionalidades, estabilizar versões e tratar
  correções urgentes.
- O histórico relaciona cada release ao commit promovido para produção.
- CI valida as branches do fluxo e os Pull Requests de integração.

### Custos e riscos

- `develop` pode divergir de `main`; releases e hotfixes precisam ser integrados
  às duas branches para evitar perda de correções.
- Branches permanentes exigem proteção e regras de merge configuradas no GitHub.
- O CI executa em mais branches e Pull Requests do que um fluxo limitado a
  `main`.

### Impactos operacionais

- **Desenvolvimento:** criar branches a partir da base indicada e integrar
  somente por Pull Request, seguindo o guia GitFlow.
- **Deploy e infraestrutura:** Jenkins continua autoridade de build/release/
  deploy. Releases são promovidas a partir de `main`; o pipeline deve validar a
  tag `v*` e exigir aprovação para produção conforme o runbook.
- **Observabilidade e suporte:** relacionar incidentes e releases à tag `v*` e
  ao SHA implantado.
- **Segurança e dados:** proteger `main` e `develop`, exigir checks de CI,
  impedir force push e restringir bypass às pessoas administradoras autorizadas.

## Plano de implementação e validação

- Configurar CI para as branches GitFlow e PRs destinados às branches de
  integração e release.
- Documentar criação inicial de `develop`, estratégia de merge, tags e
  proteção de branches.
- Configurar no GitHub a proteção de `main` e `develop` e os ambientes/aprovações
  de deploy; esses ajustes precisam ser feitos nas configurações do repositório.
- Validar a configuração do workflow e conferir que uma PR para `develop` e
  outra para `main` disparam os checks esperados.

## Referências

- [Guia GitFlow do projeto](../operations/gitflow.md)
- [Runbook de produção](../operations/production-runbook.md)
- [Workflow de CI](../../.github/workflows/ci.yml)
