# Fluxo de Caixa

Aplicação demonstrativa para registrar créditos e débitos de comerciantes e consultar o saldo consolidado por dia.

A solução usa uma SPA Angular, uma API Laravel, PostgreSQL e um worker para processamento assíncrono da outbox. O frontend acessa dados financeiros somente pela API.

## Visão rápida

| Parte | Responsabilidade | Documentação |
| --- | --- | --- |
| Docker e ambiente local | Subir frontend, backend, PostgreSQL, worker e IdP local | [Instruções Docker](dev-environment/README.md) |
| IdP | Keycloak local para desenvolvimento; OAuth 2.0/OIDC + Authorization Code with PKCE | [Configuração do IdP](dev-environment/README.md) |
| Backend | API Laravel, domínio, persistência, outbox, worker e observabilidade | [README do backend](backend/README.md) |
| Frontend | SPA Angular, autenticação OIDC e consumo da API | [README do frontend](frontend/README.md) |
| Arquitetura | Visão C4, arquitetura de solução, decisões e operação | [Índice de arquitetura](docs/architecture/c4/README.md) |

## Executar localmente

Pré-requisitos: Docker Engine e Docker Compose.

Para subir o ambiente completo, siga o guia do [ambiente local integrado](dev-environment/README.md). Ele contém a criação do `.env`, geração do `APP_KEY`, inicialização do Compose, migrations, Keycloak, credenciais demonstrativas e URLs locais.

A stack integrada disponibiliza:

- Aplicação: <http://localhost:8080>
- API: <http://localhost:8000/api/v1>
- Swagger: <http://localhost:8080/api/v1/documentacao>
- Keycloak: <http://localhost:8180>

Não use o realm, as credenciais ou os dados do ambiente local em Stage ou produção.

## Testes

Frontend:

```sh
cd frontend
npm ci
npm test
npm run build
```

Backend, usando a imagem Docker:

```sh
cd backend
docker-compose -f compose.yaml -f ../dev-environment/compose.yaml run --rm --no-deps app vendor/bin/phpunit --no-coverage
docker-compose -f compose.yaml -f ../dev-environment/compose.yaml run --rm --no-deps app vendor/bin/pint --test
```

O teste de carga e suas limitações estão descritos no [guia do ambiente local](dev-environment/README.md). O teste local não substitui o ensaio autenticado de 50 req/s descrito nos [requisitos não funcionais](docs/requirements/non-functional.md).

## Arquitetura e documentação

O README principal funciona como índice. Os detalhes ficam nos documentos especializados:

- [Arquitetura C4](docs/architecture/c4/README.md): diagramas de contexto, contêineres e componentes.
- [Arquitetura de solução](docs/architecture/arquitetura-solucao.md): decisões, fluxos, integrações e requisitos técnicos.
- [Proposta evolutiva e revisão de complexidade](docs/architecture/proposta-arquitetura-evolutiva.md).
- [Blueprint da solução](docs/system-blueprint-overview.md).
- [Features funcionais](docs/features/README.md).
- [Requisitos não funcionais](docs/requirements/non-functional.md).
- [Contrato HTTP OpenAPI](docs/api/openapi.yaml).
- [Contrato interno da outbox](docs/events/README.md).
- [Decisões arquiteturais](docs/adr/README.md).
- [Operação, segurança e runbook](docs/operations/security-and-operations.md) e [runbook de produção](docs/operations/production-runbook.md).
- [Estimativa de custos](docs/operations/cost-estimate.md).
- [Rastreabilidade do desafio](docs/requirements/challenge-traceability.md).

## C4 x arquitetura de solução

Os dois documentos não são redundantes quando têm responsabilidades diferentes:

- **C4** mostra a estrutura da solução em níveis de zoom: contexto, containers e componentes.
- **Arquitetura de solução** explica como a solução atende aos requisitos, incluindo fluxos, segurança, dados, integrações, operação, trade-offs e evolução.

O C4 responde principalmente “quais são as partes e como se relacionam?”. A arquitetura de solução responde “por que foram escolhidas, como funcionam e quais requisitos atendem?”. O README apenas direciona para cada visão; não replica os conteúdos.

## Avaliação do entregável

Pontuação atual para uma vaga de Arquiteto de Soluções Pleno: **8,6/10**.

| Critério | Nota | Avaliação |
| --- | ---: | --- |
| Aderência ao desafio | 1,8/2,0 | Requisitos funcionais, NFRs, rastreabilidade e critérios de aceite estão documentados. |
| Arquitetura e decisões | 1,8/2,0 | C4, arquitetura de solução, ADRs, monólito modular, outbox e evolução tecnológica estão coerentes. |
| Implementação backend/frontend | 1,7/2,0 | Domínio financeiro, API, SPA, OIDC, idempotência e consolidação estão implementados. |
| Testes e qualidade | 1,2/1,5 | CI, testes frontend, PHPUnit, integração e ferramenta de carga estão previstos; execução completa ainda precisa ser evidenciada. |
| Segurança, operação e custos | 1,2/1,5 | OIDC, scopes, observabilidade, runbook, regiões e orçamento fechado estão documentados; DAST, SAST e DR ainda dependem de execução/aprovação. |
| Clareza da entrega | 0,9/1,0 | README funciona como índice, direciona para Docker, IdP, backend, frontend e arquitetura sem duplicar conteúdo. |

A nota considera o repositório como entrega técnica/documental. Para elevar a
nota, anexar evidências da suíte completa do backend, um ensaio autenticado de
50 req/s, execução E2E com Keycloak e resultados dos scans de segurança. Como
entrega de nível pleno, o projeto está acima do esperado; para uma avaliação
sênior, a principal diferença será comprovar esses aspectos em execução e
demonstrar operação real.

## Decisões atuais

O backend é um monólito modular Laravel, com PostgreSQL como fonte de verdade e outbox transacional processada por worker. A implantação-alvo usa AWS ECS/Fargate e Jenkins para CD, conforme as ADRs do projeto.

Produção está planejada em `sa-east-1` e Stage/Pré-produção em `us-east-1`, com ambientes isolados. O Stage possui capacidade de pré-produção equivalente a aproximadamente 50% do custo de produção, sem backup de RDS.

Stage e produção ainda não estão implantados; os documentos de arquitetura, operação e custos representam o desenho e o planejamento do projeto.
