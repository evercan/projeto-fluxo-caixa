# System Blueprint — Aplicação de Fluxo de Caixa

> Documento de visão da aplicação baseado no [template de System Blueprint](system-blueprint-overview-template.md).
> **Estado documentado:** 2026-12-03. Distingue o que está implementado, o que
> representa arquitetura-alvo e o que continua pendente. Dados não encontrados
> no repositório são indicados como “não informado” ou “a definir”.

## Overview

A aplicação permite que um comerciante acompanhe o fluxo de caixa diário por
meio do registro de créditos e débitos e da consulta de consolidados por dia.
O backend expõe uma API REST versionada, consumida por uma SPA Angular.

O backend está implementado como monólito modular em Laravel 13 e PHP 8.4,
organizado segundo Clean Architecture. Usa PostgreSQL como fonte transacional,
Redis para cache/rate limiting e um worker assíncrono para atualizar os saldos
diários a partir de eventos persistidos em uma outbox. A execução local é
conteinerizada com Docker Compose; API e SPA são servidas por containers Nginx
separados. A SPA encaminha `/api/` ao backend por same-origin. Stage/prod ainda
não foram provisionados. A topologia revisada na ADR-0019 usa AWS como cloud
única, ECS/Fargate na primeira implantação e Jenkins para CD. Kubernetes,
múltiplos clusters e regiões AWS são evolução condicional após medir carga/SLO;
multi-cloud está fora do desenho.

### Usuários e sistemas integrados

- **Comerciante/usuário autorizado:** registra e consulta movimentos da conta.
- **SPA Angular:** cliente público da API; usa a biblioteca
  `angular-auth-oidc-client` com Authorization Code + PKCE e envia access tokens
  Bearer. Authority e client ID são configuráveis; o IdP não foi escolhido.
- **Provedor OAuth 2.0 / OpenID Connect (a escolher):** emite tokens; a API
  valida assinatura RS256 via JWKS, emissor, audiência, expiração, claim de
  conta e scopes.
- **Keycloak local:** IdP 26.8.2 iniciado pelo overlay `dev-environment/compose.yaml`
  para testes locais. Não é o IdP definido para stage/prod; essa escolha permanece
  pendente. A estimativa de custos inclui Keycloak autogerenciado como cenário.
- **Worker de consolidação:** consome eventos da outbox PostgreSQL e atualiza a
  projeção diária.
- **Operação/plataforma:** administra configuração, segredos, deploy, banco,
  cache, logs e recuperação de eventos.

### Capacidades principais

1. Registrar créditos e débitos monetários positivos, isolados por conta.
2. Evitar duplicidade de lançamentos com `Idempotency-Key`.
3. Consultar lançamentos com intervalo, filtros e paginação.
4. Consultar créditos, débitos e saldo líquido por data de negócio.
5. Consolidar lançamentos por processamento assíncrono e idempotente.
6. Expor liveness/readiness e propagar `X-Correlation-ID` nas respostas.

### Cadeia de valor e resultados esperados

| Etapa da jornada | Capacidade habilitada | Resultado para o comerciante | Medida de aceite |
| --- | --- | --- | --- |
| Registrar uma movimentação | Validar e persistir crédito/débito com idempotência | Histórico financeiro confiável sem duplicar uma operação repetida | Sucesso confirmado significa lançamento e outbox no mesmo commit; repetição com a mesma chave não cria novo lançamento. |
| Consultar movimentos | Filtrar/paginar histórico isolado por conta | Encontrar rapidamente a origem dos valores | Respostas autorizadas e limitadas ao escopo da conta; paginação e filtros definidos no contrato OpenAPI. |
| Acompanhar saldo diário | Consolidar lançamentos e mostrar estado/defasagem | Entender créditos, débitos e saldo por data, com transparência quando o consolidado está atrasado | Ensaio-alvo de 50 req/s por 30 min, p95 ≤ 500 ms, p99 ≤ 1 s e erro de serviço ≤ 1%; limite obrigatório do desafio permanece ≤ 5%. |
| Recuperar processamento | Reprocessar outbox sem duplicidade e alertar sobre atraso | Retomar atualização do saldo após falha do worker sem perder lançamentos confirmados | Alerta após 2 min de atraso; crítico após 10 min ou dead-letter; exercícios de RPO/RTO definidos no ADR-0017. |

As metas de desempenho e operação são alvos a validar; não são resultados já
comprovados. Indicadores de negócio como redução de divergência e tempo de
fechamento diário dependem de baseline e validação com Product Owner, não
informados no desafio.

### Mapeamento de capacidades e domínios

| Capacidade de negócio | Domínio funcional | Responsabilidade principal | Componentes implementados |
| --- | --- | --- | --- |
| Registrar e consultar movimentos | `Ledger` | Validar crédito/débito, isolar por conta, garantir idempotência e manter histórico | `RegisterLedgerEntry`, `ListLedgerEntries`, `LedgerEntryController`, `EloquentCashflowStore` |
| Consolidar e consultar saldo por dia | `DailyBalance` | Processar eventos pendentes e expor créditos, débitos, líquido e defasagem | `OutboxProcessor`, `ListDailyBalances`, `DailyBalanceController`, `EloquentDailyBalanceStore` |
| Autenticar e autorizar acesso | `Identity` (capacidade transversal) | Validar access token, identidade da conta e scopes | `OidcAccessTokenVerifier`, `AuthenticateOidc`, `RequireScope` |
| Apresentar fluxos ao usuário | `Cashflow Web` (adaptador) | Capturar intenção, apresentar estados e consumir API sem acessar o banco | SPA Angular, `LedgerApiService`, `DashboardComponent` |

`Ledger` e `DailyBalance` são módulos do mesmo monólito modular, não serviços
implantáveis independentes. A separação de processos existe entre API e worker;
ambos usam a mesma aplicação e a mesma fonte transacional.

### Estado atual

| Componente | Estado | Observação |
| --- | --- | --- |
| API backend | Implementado | Rotas de lançamentos, saldos diários e health checks. |
| Persistência | Implementada no código | PostgreSQL, migrations e modelo transacional de outbox. |
| Worker | Implementado no código | Comandos outbox, retentativa e dead-letter. |
| Autenticação da API | Código implementado; configuração pendente | Depende de issuer, audience e JWKS de um IdP ainda não escolhido. |
| OpenAPI | Documentado | Contrato versionado em `docs/api/openapi.yaml`. |
| Frontend Angular | Implementado no repositório; IdP pendente | SPA Angular com build/runtime Nginx em container próprio e proxy `/api/` same-origin. A configuração OIDC ainda depende de valores válidos por ambiente. |
| Observabilidade local | Stack Docker implementada; instrumentação da aplicação parcial | Prometheus, Grafana, OTel Collector, Tempo, Loki, Alloy, Alertmanager, Blackbox e exporters PostgreSQL/Redis em `observabilidade/`. |
| Ambientes stage/prod | Arquitetura-alvo documentada; não provisionados | AWS ECS/Fargate; Jenkins para CD. GitHub Actions CI existente; scans adicionais ainda pendentes. |

## Responsabilidades e governança

Os nomes e e-mails não foram informados; portanto, a matriz define papéis
propostos, não pessoas já designadas. Antes do go-live, Product Owner deve
validar resultados de negócio, FinOps deve aprovar o custo e Segurança/Operação
devem aprovar controles, suporte e recuperação.

| Decisão/atividade | Responsável pelo aceite | Participantes consultados | Evidência |
| --- | --- | --- | --- |
| Prioridade, jornada e indicadores de valor | Product Owner / negócio | Arquiteto de Soluções, Engenharia | Critérios de aceite e baseline de negócio aprovados |
| Domínios, contratos e trade-offs arquiteturais | Arquiteto de Soluções | Product Owner, Tech Lead, Segurança, Operação | ADRs, C4, OpenAPI e rastreabilidade |
| Implementação e qualidade técnica | Tech Lead / Engenharia | Arquiteto de Soluções, QA | CI, revisão de código, cobertura e artefatos |
| Cloud, Kubernetes, deploy e continuidade | Plataforma / SRE | Segurança, Engenharia, FinOps | IaC, runbooks, exercícios e alertas |
| IAM, WAF, SAST/DAST e dados | Segurança da Informação | Arquiteto, Plataforma, Jurídico/Privacidade | Políticas, relatórios de scan e exceções aprovadas |
| Orçamento e contratação | FinOps / responsável financeiro | Product Owner, Arquitetura, Plataforma | Estimativa revisada e aprovação de custo |

## Architecture Diagrams

Os diagramas separam a arquitetura local implementada das integrações e
implantação-alvo. Frontend, API e worker estão definidos no Compose. O IdP
externo continua pendente; os recursos cloud da arquitetura-alvo ainda não
foram provisionados.

### Contexto do sistema

```mermaid
flowchart LR
    Merchant[Comerciante / usuário]
    SPA[SPA Angular<br/>cliente público]
    IdP[Provedor OAuth 2.0 / OIDC<br/>a definir]
    API[API de Fluxo de Caixa<br/>Laravel 13 / PHP 8.4]
    Merchant --> SPA
    SPA -->|Authorization Code + PKCE| IdP
    SPA -->|same-origin /api + Bearer token| API
    API -->|JWKS para validar tokens| IdP
```

### Containers e dependências do backend

```mermaid
flowchart LR
    Browser[Navegador] -->|HTTP local :8080 / HTTPS no deploy| SpaNginx[Nginx da SPA<br/>assets Angular + proxy /api]
    SpaNginx -->|/api same-origin| Nginx[Nginx da API]
    Nginx -->|FastCGI| App[Laravel API<br/>PHP-FPM 8.4]
    App -->|transações e consultas| PG[(PostgreSQL 17<br/>ledger_entries, outbox_events, daily_balances)]
    App -->|cache JWKS e rate limits| Redis[(Redis 7)]
    Worker[Worker Laravel<br/>outbox:work] -->|reivindica evento e atualiza projeção<br/>na mesma transação| PG
    SpaNginx -.->|Authorization Code + PKCE| IdP[IdP OIDC a definir]
    App -.->|valida token/JWKS| IdP
```

### Fluxo de registro e consolidação

```mermaid
sequenceDiagram
    participant Client as SPA / consumidor
    participant API as Laravel API
    participant DB as PostgreSQL
    participant Worker as Worker de outbox
    Client->>API: POST /api/v1/entries + Bearer + Idempotency-Key
    API->>API: valida token, scope e payload
    API->>DB: transação: lançamento + idempotência + evento outbox
    DB-->>API: commit
    API-->>Client: 201 Created (consolidação pendente)
    Worker->>DB: reivindica evento pendente
    Worker->>DB: atualiza daily_balances e marca evento processado
    Client->>API: GET /api/v1/daily-balances
    API->>DB: consulta projeção da conta
    DB-->>API: valores e updated_at/status
    API-->>Client: 200 OK
```

| Description | Link / path |
| --- | --- |
| C4 L1 — System Context | [Diagrama C4 nível 1](architecture/c4/level-1-system-context.md) |
| C4 L2 — Containers | [Diagrama C4 nível 2](architecture/c4/level-2-containers.md); [Compose](../backend/compose.yaml) |
| C4 L3 — Componentes da API | [Diagrama C4 nível 3](architecture/c4/level-3-api-components.md) |
| ADR-0010 — SPA e proxy same-origin | [Decisão de frontend e roteamento](adr/0010-spa-angular-e-proxy-same-origin.md) |
| Fluxo de registro/consolidação | Mermaid neste blueprint; [features](features/README.md) |
| Arquitetura-alvo de implantação | [Referência para stage/prod](architecture/target-deployment.md) |

## Resources

### Databases

| Name / identifier | Type | Purpose | Env |
| --- | --- | --- | --- |
| `db` / `fluxo_caixa` | PostgreSQL 17 | Lançamentos, idempotência, outbox, consolidados e tabelas auxiliares Laravel | Dev local (Compose) |
| Banco de stage | RDS PostgreSQL (dimensionamento pendente) | Persistência isolada de homologação | AWS `sa-east-1`; alvo proposto, não provisionado |
| Banco de produção | RDS PostgreSQL Multi-AZ | Fonte de dados produtiva | AWS `sa-east-1`; alvo definido, não provisionado |

Configuração em `backend/config/database.php`; schema de negócio na migration
`backend/database/migrations/2026_12_01_000001_create_cashflow_tables.php`.
O baseline aprovado é AWS `sa-east-1` com recuperação regional em `us-east-1`,
PITR por 35 dias e objetivos RPO/RTO de ADR-0017; ainda não está provisionado.

### Queues / Message brokers

| Name / identifier | Type | Purpose | Env |
| --- | --- | --- | --- |
| `outbox_events` | Tabela PostgreSQL / transactional outbox | Entregar com segurança atualização dos consolidados ao worker | Dev local; alvo stage/prod |
| Broker externo | Não utilizado | A arquitetura não depende de RabbitMQ, Kafka ou SQS | Não aplicável |

O worker é executado como container `worker`, usando o mesmo artefato Laravel e
o comando `php artisan outbox:work`. Retentativas e dead-letter são persistidas
no banco. Não há broker externo configurado.

### Caches

| Name / identifier | Type | Purpose | Env |
| --- | --- | --- | --- |
| `redis` | Redis 7 | Cache JWKS e estado compartilhado de rate limiting | Dev local (Compose) |
| Redis de stage | ElastiCache Redis, se necessário | Cache e rate limiting entre réplicas | AWS `sa-east-1`; condicional, não provisionado |
| Redis de produção | ElastiCache Redis | Cache e rate limiting entre réplicas | AWS `sa-east-1`; alvo definido, não provisionado |

Redis não é fonte de verdade de lançamentos ou consolidados. Em produção, sua
configuração deve ser externa ao Compose local e protegida por TLS/segredos.

### Serverless Functions

Não há funções serverless na arquitetura atual.

### Storage

| Name / identifier | Type | Purpose | Env |
| --- | --- | --- | --- |
| Laravel local filesystem | Filesystem do container | Arquivos de runtime do framework; não armazena documentos de negócio | Dev/container |
| Bucket de assets da SPA | S3 privado (prod) / Cloud Storage (stage) | Servir artefatos estáticos versionados via CDN | Alvo definido, ainda não provisionado |

### AI

Não há serviços, modelos ou integrações de IA nas features atuais.

### Serverless automated workflows

Não há Logic Apps, workflows gerenciados ou automações serverless definidos. O
processamento assíncrono atual é realizado pelo worker Laravel.

### CDN / Edge

Não há CDN/WAF implantados no repositório. O alvo AWS pode usar CloudFront para
assets e AWS WAF conforme ameaça, tráfego e custo; a escolha final ainda não foi
provisionada. Nginx é apenas proxy HTTP no Compose local. Veja
[arquitetura-alvo de implantação](architecture/target-deployment.md)
e [ADR-0019](adr/0019-aws-ecs-e-jenkins-cd.md).

### Service Identity

Não há identidade de workload configurada no repositório. A API autentica
usuários/clientes com tokens do IdP escolhido; o alvo usa ECS Task Roles para
acesso cloud sem credenciais estáticas. Configuração e permissões ainda precisam
ser provisionadas e revisadas.

### Service Account

Nenhuma conta de e-mail ou conta técnica está configurada. Não há integração de
e-mail necessária nas features implementadas.

### Push & In-App Messaging

Não há Firebase Cloud Messaging, push ou mensageria in-app na aplicação atual.

### App configuration

| Name / identifier | Type | Purpose | Env |
| --- | --- | --- | --- |
| `.env.example` | Variáveis Laravel | Referência de desenvolvimento local | Dev |
| `.env.example` | Template de configuração | Referência única de configuração, sem credenciais reais | Todos os ambientes |
| `OIDC_*` | Variáveis de ambiente | Issuer, audience, JWKS, claim de conta e cache de chaves | Todos (valores por ambiente) |
| `CORS_ALLOWED_ORIGINS` | Variável de ambiente | Origens cliente autorizadas | Todos |

Arquivos `.env` reais e segredos não devem entrar no repositório ou nas imagens.
Stage/prod devem receber configuração por secret manager ou mecanismo seguro
fornecido pela plataforma.

### Other resources

| Name / identifier | Type | Purpose | Env |
| --- | --- | --- | --- |
| `app` | Container PHP-FPM 8.4 / Laravel 13 | API e comandos Artisan | Dev; mesma imagem prevista para stage/prod |
| `web` | Container Nginx 1.30.8 | Proxy para PHP-FPM e exposição HTTP local | Dev; alvo AWS ALB/ECS, ainda não provisionado |
| `frontend` | Container Angular compilado + Nginx 1.27 | Serve assets e encaminha `/api/` ao serviço `web` | Dev (`127.0.0.1:8080`); alvo S3+CloudFront e API ECS, ainda não implantado |
| `worker` | Container PHP CLI | Processamento da outbox | Dev; processo equivalente necessário em stage/prod |
| Docker Compose | Orquestração local | Executar SPA, app, worker, Nginx, PostgreSQL e Redis | Dev local |

O Compose mapeia a API em `127.0.0.1:8000`, a SPA em `127.0.0.1:8080` e
PostgreSQL por padrão em `127.0.0.1:5433` (configurável por
`DB_FORWARD_PORT`); Redis não publica porta no host. Stage/prod não têm
topologia cloud definida neste blueprint.

## Monitoring

### Stack local

| Componente | Finalidade | Estado local |
| --- | --- | --- |
| Prometheus | Scrape de 15 s, métricas e regras de alerta; retenção de 15 dias | Implementado |
| Grafana | Dashboard operacional e exploração | Implementado em `localhost:3000` |
| OpenTelemetry Collector | Ingestão OTLP por gRPC/HTTP | Implementado; API e worker ainda não exportam spans OTLP |
| Tempo | Armazenamento local de traces por 48 h | Implementado; sem traces da aplicação até instrumentação Laravel |
| Alloy + Loki | Coleta de stdout/stderr dos containers do projeto `backend` e consulta de logs JSON da API | Implementado; requer socket Docker |
| Blackbox / exporters | Probes HTTP, PostgreSQL e Redis | Implementados |
| Métricas Cashflow | Agregados de pendências, idade, dead-letter e processamento da outbox | Endpoint interno `/api/metrics`, acessível ao Prometheus por rede privada |

Eventos HTTP JSON de `/api` registram rota nomeada, método, status, duração,
classe de tráfego e `X-Correlation-ID`; apenas lançamentos/saldos entram como
`business`. Os painéis HTTP derivam volume, taxa de erro e quantis desses logs
no Loki. Esses quantis dependem da ingestão/retenção dos logs e não são
histogramas Prometheus nativos. O correlation ID não substitui `trace_id`/
`span_id`; tracing fim a fim depende de instrumentação da API e do worker. A
stack é local e não representa escolha de fornecedor ou topologia para stage/prod.

### Dashboards

| Name | Purpose | Account | Env | Link |
| --- | --- | --- | --- | --- |
| Fluxo de Caixa \| Visão operacional | Saúde API/PostgreSQL, latência de probes, HTTP, outbox e dependências | Local | Desenvolvimento | `observabilidade/grafana/dashboards/visao-operacional.json` |
| Fluxo de Caixa \| API | Volume, status e p95/p99 de duração por rota a partir de eventos HTTP JSON | Local | Desenvolvimento | `observabilidade/grafana/dashboards/api.json` |
| Fluxo de Caixa \| Worker e Outbox | Backlog, idade, dead-letter e progresso de processamento | Local | Desenvolvimento | `observabilidade/grafana/dashboards/worker-outbox.json` |
| Fluxo de Caixa \| Dependências | Conexões PostgreSQL/Redis e saúde dos exporters | Local | Desenvolvimento | `observabilidade/grafana/dashboards/dependencias.json` |
| Fluxo de Caixa \| Logs e Traces | Eventos de logs e ponto de entrada para exploração de traces | Local | Desenvolvimento | `observabilidade/grafana/dashboards/logs-traces.json` |

O painel operacional apresenta latência de probes periódicos; o dashboard API
usa duração por requisição registrada após o tratamento HTTP e extrai p95/p99
do Loki. Backlog/idade da outbox vêm de agregados SQL expostos internamente.
Métricas de saturação do worker e traces ponta a ponta ainda dependem de
instrumentação adicional.

### Health checks

| Check | O que verifica | Onde |
| --- | --- | --- |
| `GET /api/v1/health/live` | Processo HTTP ativo, sem consultar dependências | API / container web |
| `GET /api/v1/health/ready` | Consulta curta ao PostgreSQL; não depende do worker | Health check do Nginx/Compose |
| `php artisan outbox:health` | Conectividade do worker com PostgreSQL | Health check do container worker |
| PostgreSQL `pg_isready` | Disponibilidade do banco | Health check do container `db` |
| Redis `redis-cli ping` | Disponibilidade do cache | Health check do container `redis` |
| Blackbox HTTP | Liveness, readiness e health da SPA a cada 15 s | Prometheus / Grafana |
| PostgreSQL Exporter `pg_up` | Conectividade do exporter com o banco | Prometheus / Grafana |
| `GET /api/metrics` | Agregados operacionais da outbox; permitido em rede privada | Prometheus / Grafana |

### Alerts

Há regras locais no Prometheus para falha sustentada dos probes, indisponibilidade
dos exporters e eventos em dead-letter. O Alertmanager recebe esses alertas,
mas não tem destino externo de notificação configurado. Limites e SLOs iniciais
estão definidos no runbook; falta implantar e comprovar notificação externa.

| Name | Condition / severity | Runbook / action |
| --- | --- | --- |
| API indisponível | Falha de liveness/erro HTTP sustentado; severidade a definir | Investigar Nginx, PHP-FPM, deploy e dependências |
| API não pronta | Readiness falha por conexão/consulta PostgreSQL | Verificar banco, rede, credenciais e pool de conexões |
| Worker parado ou atrasado | Health check falha ou idade/backlog da outbox excede limite a definir | Diagnosticar, verificar dead-letter e reprocessar evento corrigido |
| Erro/latência do consolidado | Limiar a acordar a partir do requisito de 50 req/s | Verificar API, Redis, banco, índices e capacidade |
| Disco/backup PostgreSQL | Limite atingido ou backup/restauração falha | Acionar runbook de banco e validar recuperação |

O requisito especifica 50 req/s e até 5% de perda na consulta de consolidados,
mas latência p95/p99, duração do pico, definição de perda, disponibilidade e
SLOs ainda precisam de acordo. O rate limit de 6000 requisições/minuto por conta
permite margem sobre a meta; é proteção por janela de minuto e não comprova capacidade de carga.

## Repositories

| Repository | Type | Purpose | Tech stack |
| --- | --- | --- | --- |
| Repositório local `fluxo_caixa` (raiz deste workspace) | Monorepo | Documentação, backend, frontend, agentes e skills | Markdown, Laravel 13/PHP 8.4, Angular 20/TypeScript, Docker, PostgreSQL, Redis |
| `backend/` | API backend | API REST e worker de consolidação | Laravel 13, PHP 8.4, Clean Architecture, PostgreSQL, Redis |
| `frontend/` | SPA web | Cliente Angular da API; servido por Nginx e integrado via proxy same-origin | Angular 20, TypeScript, Docker/Nginx |

URL remota Git, organização/owner, branch padrão e política de release não estão
informados nos arquivos disponíveis.

## Integrações e interfaces

Base local da API: `http://localhost:8000/api/v1`; pela SPA, use a origem
`http://localhost:8080` e o proxy `/api/v1`. Contrato completo em
[`api/openapi.yaml`](api/openapi.yaml).

| Operação | Método e caminho | Autorização |
| --- | --- | --- |
| Criar lançamento | `POST /entries` | Scope `ledger:write`; requer `Idempotency-Key` |
| Consultar lançamentos | `GET /entries` | Scope `ledger:read` |
| Consultar consolidados | `GET /daily-balances` | Scope `balances:read` |
| Liveness | `GET /health/live` | Público |
| Readiness | `GET /health/ready` | Público |
| Informações do serviço | `GET /` no host local | Público |

Erros usam Problem Details (`application/problem+json`). CORS é controlado por
`CORS_ALLOWED_ORIGINS`; rate limits são compartilhados via Redis. A API não
implementa login nem emite access tokens.

## Decisões arquiteturais

ADRs aceitos estão no [índice de decisões arquiteturais](adr/README.md). As
decisões principais são Clean Architecture, monólito modular, PostgreSQL,
OAuth/OIDC, API versionada/OpenAPI, idempotência/outbox, consolidação assíncrona,
execução Dockerizada e SPA Angular em container próprio com proxy same-origin.
O [contrato do evento outbox](events/README.md) define a forma persistida e a
versão do evento `LedgerEntryRegistered`.

## Gates para ativar o blueprint operacional

- Nomear responsáveis de engenharia, produto, arquitetura e operação.
- Escolher e configurar o provedor OIDC, redirect URIs, issuer, audience, JWKS e scopes para cada ambiente.
- Provisionar AWS ECS/Fargate para stage e produção via IaC conforme ADR-0019; manter Kubernetes/múltiplas regiões como evolução condicionada a SLO/carga comprovados.
- Configurar TLS, ECS Task Roles e proteção de origem; escolher AWS WAF se ameaça/custo justificarem.
- Instrumentar tracing OTLP da API/worker e configurar destino externo dos alertas definidos.
- Comprovar SLOs e carga autenticada no endpoint de consolidados conforme `requirements/non-functional.md`.
- Executar restore/failover, registrar RPO/RTO e confirmar cobertura de on-call.
- Manter GitHub Actions como CI (testes, build, coverage e Pint já configurados); completar lint OpenAPI e auditoria de dependências. Implementar Jenkins CD stage→prod com SBOM/scan de imagem, DAST e aprovação; gates pendentes não estão ativos até configurados.
