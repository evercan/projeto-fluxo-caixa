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

Os testes detalhados estão nos documentos específicos:

- [Testes do ambiente integrado](dev-environment/README.md);
- [Testes do backend](backend/README.md);
- [Testes do frontend](frontend/README.md);
- [Workflow de CI do GitHub Actions](.github/workflows/ci.yml).

A ferramenta de carga local e suas limitações estão descritas no
[guia do ambiente integrado](dev-environment/README.md). O teste local não
substitui o ensaio autenticado de 50 req/s definido nos
[requisitos não funcionais](docs/requirements/non-functional.md).

## Arquitetura e documentação

O README principal funciona como índice. Os detalhes ficam nos documentos especializados:

- [Arquitetura C4](docs/architecture/c4/README.md): diagramas de contexto, contêineres e componentes. [Baixar arquivo Draw.io](docs/architecture/c4/fluxo-caixa-c4.drawio).
- [Arquitetura de solução](docs/architecture/arquitetura-solucao.md): decisões, fluxos, integrações e requisitos técnicos.
- [Evidências de validação e embasamento da arquitetura](docs/architecture/evidencias-validacao-arquitetura.md): decisões relacionadas a ADRs, resultados executados e validações pendentes.
- [Proposta evolutiva e revisão de complexidade](docs/architecture/proposta-arquitetura-evolutiva.md): análise de overengineering, evolução por fases e critérios para adicionar complexidade.
- [Blueprint da solução](docs/system-blueprint-overview.md): visão de capacidades, domínios, responsabilidades e limites do sistema.
- [Features funcionais](docs/features/README.md): catálogo das capacidades de negócio e seus critérios de aceite.
- [Requisitos não funcionais](docs/requirements/non-functional.md): metas de desempenho, segurança, disponibilidade, consistência e operação.
- [Contrato HTTP OpenAPI](docs/api/openapi.yaml): endpoints, parâmetros, payloads, autenticação e respostas da API.
- [Contrato interno da outbox](docs/events/README.md): evento, estados, retries, dead-letter, replay e idempotência.
- [Decisões arquiteturais](docs/adr/README.md): histórico das decisões técnicas, alternativas e consequências.
- [Operação e segurança](docs/operations/security-and-operations.md): controles de segurança, observabilidade, resiliência e resposta operacional.
- [Runbook de produção](docs/operations/production-runbook.md): procedimento de implantação, rollback, incidentes, escala e recuperação.
- [Estimativa de custos](docs/operations/cost-estimate.md): composição fechada de custos para produção e pré-produção.
- [Rastreabilidade do desafio](docs/requirements/challenge-traceability.md): relação entre requisitos, evidências implementadas e validações pendentes.

## C4 x arquitetura de solução

Os dois documentos não são redundantes quando têm responsabilidades diferentes:

- **C4** mostra a estrutura da solução em níveis de zoom: contexto, containers e componentes.
- **Arquitetura de solução** explica como a solução atende aos requisitos, incluindo fluxos, segurança, dados, integrações, operação, trade-offs e evolução.

O C4 responde principalmente “quais são as partes e como se relacionam?”. A arquitetura de solução responde “por que foram escolhidas, como funcionam e quais requisitos atendem?”. O README apenas direciona para cada visão; não replica os conteúdos.

## Decisões atuais

O backend é um monólito modular Laravel, com PostgreSQL como fonte de verdade e outbox transacional processada por worker. A implantação-alvo usa AWS ECS/Fargate e GitHub Actions para CI/CD, conforme as ADRs do projeto.

Produção está planejada em `sa-east-1` e Stage/Pré-produção em `us-east-1`, com ambientes isolados. O Stage possui capacidade de pré-produção equivalente a aproximadamente 50% do custo de produção, sem backup de RDS.

Stage e produção ainda não estão implantados; os documentos de arquitetura, operação e custos representam o desenho e o planejamento do projeto.
