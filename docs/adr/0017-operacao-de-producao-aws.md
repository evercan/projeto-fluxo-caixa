# ADR-0017: Baseline de operação de produção na AWS

- **Status:** Superseded by ADR-0019 (topologia cloud e plataforma)
- **Data:** 2026-12-03
- **Decisores:** Arquitetura
- **Substitui:** Nenhum
- **Substituído por:** ADR-0019 (topologia cloud e plataforma)
- **Áreas:** infraestrutura, operações, segurança, continuidade

## Contexto

O projeto já documenta uma topologia AWS em `sa-east-1`, mas mantinha em aberto
SLOs, recuperação, deploy, alertas e responsabilidade operacional. O desafio
exige que a gravação de lançamentos sobreviva à indisponibilidade do worker e
que o consolidado suporte 50 req/s com no máximo 5% de perda. A operação precisa
separar esses requisitos demonstráveis dos objetivos adicionais de produção.

## Decisão

> **Estado atual:** a decisão de topologia desta ADR foi substituída pela
> [ADR-0019](0019-aws-ecs-e-jenkins-cd.md): AWS é o único provedor e ECS/Fargate
> é o padrão, com Jenkins no CD. Os objetivos de serviço abaixo permanecem
> referências propostas somente onde não conflitarem com requisitos posteriores;
> devem ser reconfirmados antes do go-live.

Adotar AWS `sa-east-1` como produção em EKS e GCP `southamerica-east1` como
stage em GKE Standard. Rancher gerencia os clusters de workload; Jenkins é o
orquestrador CI/CD. Rancher e Jenkins ficam em um EKS de plataforma separado
com três nós. A recuperação regional de produção fica em AWS `us-east-1`, com
réplica PostgreSQL assíncrona, imagens replicadas e infraestrutura reproduzível
por IaC. GCP stage não é réplica de dados nem failover automático. Usar RDS
PostgreSQL Multi-AZ, ElastiCache Redis, S3/CloudFront e Imperva na produção AWS.

### Fundamento e limites da escolha

A padronização Kubernetes em produção e stage permite validar o mesmo artefato,
charts e políticas de workload nos dois provedores. O cluster EKS separado
isola o plano de gestão e CI/CD dos workloads financeiros; Rancher centraliza a
operação multi-cluster e Jenkins coordena gates e promoção imutável. Essa
combinação foi escolhida para atender ao requisito de Kubernetes nos dois
ambientes e à gestão centralizada solicitada, não por uma necessidade atual de
multi-cloud ativo-ativo.

O custo é maior que manter aplicação e gestão em um único provedor/cluster:
há dois clusters de workload, um cluster de plataforma HA e serviços de dados
por ambiente. GCP stage serve homologação e teste de portabilidade, não DR nem
failover de produção. Se essa validação multi-cloud deixar de ser requisito,
revisar a topologia antes de contratação. A estimativa registra a faixa do alvo
e exclui Imperva e DR enquanto não houver cotação/sizing.

Adotar estes objetivos iniciais:

- Disponibilidade mensal da API: **99,9%**, medida por probes externos e
  requisições válidas. Erros 5xx, timeouts e falhas de conexão contam como
  indisponibilidade; erros 4xx causados por entrada/identidade do cliente não.
- Leitura do consolidado: **50 req/s por 30 minutos**, com p95 ≤ **500 ms**,
  p99 ≤ **1 s** e no máximo **1%** de erros de serviço/timeouts no ensaio. O
  limite do desafio de 5% permanece como teto de aceitação, não como objetivo
  operacional.
- Escrita confirmada: após resposta de sucesso, lançamento e outbox são
  duráveis na mesma transação; retries do cliente usam `Idempotency-Key`.
- Falha de AZ: RPO **zero para commits confirmados** e RTO **30 minutos**.
- Perda da região primária: RPO **15 minutos** e RTO **4 horas**, com promoção
  manual da réplica e restauração do serviço na região secundária.
- Worker: evento pendente por mais de **2 minutos** gera alerta; idade acima de
  **10 minutos** ou qualquer dead-letter gera alerta crítico.

Deploy de API usa atualização progressiva Kubernetes com no mínimo duas
réplicas, readiness, PodDisruptionBudget e rollback de revisão Helm/Deployment.
Jenkins executa SAST pelo SonarQube Community Build, espera o Quality Gate,
executa DAST com OWASP ZAP em stage, constrói imagem imutável, verifica SBOM e
vulnerabilidades, publica no registry e promove o mesmo digest de stage para
produção com aprovação manual. Agents de
build são pods efêmeros e isolados, sem permissões de cluster-admin. Migration
executa como Job único antes do tráfego e segue expansão/contração. Deploy da
SPA publica artefato imutável no S3 e promove versão após validação. Alteração
de WAF inicia em monitoramento, é validada com tráfego e só então muda para
bloqueio.

Backups automáticos RDS/PITR ficam retidos por **35 dias**. Snapshots mensais
criptografados ficam retidos por **12 meses**, conforme política aprovada de
retenção financeira. A réplica cross-region é monitorada por lag. Executar
restauração trimestral em conta/ambiente isolado e simulação semestral de
failover regional. Não limpar lançamentos, registros de idempotência necessários
ou eventos de outbox pendentes/dead-letter por política genérica.

## Alternativas consideradas

### Uma única região com backup e restore

- **Vantagens:** custo e operação menores.
- **Desvantagens:** recuperação de região depende de restore e recriação de
  recursos, sem caminho para o RPO/RTO regional definidos.
- **Motivo para não escolher:** não oferece o objetivo de continuidade definido.

### ECS/Fargate sem Kubernetes

- **Vantagens:** menos componentes operacionais e nós gerenciados pelo cliente.
- **Desvantagens:** não unifica a plataforma de execução entre AWS e GCP.
- **Motivo para não escolher:** manter Kubernetes em produção e stage facilita
  empacotamento, políticas e gestão multi-cluster.

## Consequências

### Positivas

- Há metas operacionais mensuráveis para disponibilidade, latência, carga e
  recuperação.
- A falha de AZ e o desastre regional têm procedimentos e objetivos separados.
- Releases podem ser interrompidas por alarmes e revertidas para a revisão
  anterior mantendo compatibilidade de schema.

### Custos e riscos

- Réplica cross-region, snapshots, ambiente de recuperação, Imperva e tráfego
  entre regiões aumentam custos; a estimativa precisa ser recalculada antes da
  contratação.
- RPO/RTO regionais são objetivos a provar em exercícios, não garantias até que
  a réplica, IaC, quotas, DNS e permissões estejam implantados e testados.
- O provedor OIDC de produção permanece uma dependência contratual. O lançamento
  fica bloqueado até issuer, audience, JWKS, redirect URIs, scopes e rotação de
  chaves serem aprovados e testados em stage.
- A arquitetura atual ainda não envia spans distribuídos da API/worker; completar
  instrumentação antes de usar traces como sinal de operação.

### Impactos operacionais

- **Desenvolvimento:** CI deve publicar imagens identificadas por commit e
  executar lint, testes, análise de dependências e migrations de compatibilidade.
- **Deploy e infraestrutura:** IaC versionada; mudanças de produção com revisão,
  janela comunicada, operador responsável e rollback registrado.
- **Observabilidade e suporte:** CloudWatch/alarms externos notificam on-call;
  manter painel de SLO, API, banco, Redis, ALB, worker e outbox.
- **Segurança e dados:** IAM por workload, KMS, Secrets Manager, TLS, logs sem
  payload financeiro e retenção conforme classificação aprovada.

## Plano de implementação e validação

- Criar ambientes isolados para `dev`, `stage`, `prod`, recuperação e plataforma;
  provisionar EKS, GKE Standard, Rancher, Jenkins, RDS Multi-AZ, Redis, S3,
  CloudFront, Imperva, observabilidade e IAM via IaC.
- Configurar réplica em `us-east-1`, alarmes de lag e procedimento de promoção;
  testar failover de AZ e regional nos intervalos definidos.
- Adicionar Jenkinsfile versionado, agents efêmeros, RBAC por cluster, gates de
  release, promoção stage→prod, migrations compatíveis e rollback.
- Validar 50 req/s por 30 minutos com taxa, erros, latências, recursos e lag;
  testar recuperação PostgreSQL e da outbox com evidência arquivada.
- Completar configuração OIDC de produção, integração de alertas on-call,
  instrumentação OTel e aprovação jurídica/negócio da retenção antes do go-live.

## Referências

- [Arquitetura-alvo de implantação](../architecture/target-deployment.md)
- [Runbook de produção](production-runbook.md)
- [Requisitos não funcionais](../requirements/non-functional.md)
- [Estimativa de custos](cost-estimate.md)
- [Amazon RDS — retenção de backups](https://docs.aws.amazon.com/AmazonRDS/latest/UserGuide/USER_WorkingWithAutomatedBackups.BackupRetention.html)
- [SonarQube Community Build — integração Jenkins](https://docs.sonarsource.com/sonarqube-server/2026.1/analyzing-source-code/ci-integration/jenkins-integration/global-setup)
- [OWASP ZAP — Docker scans para CI](https://www.zaproxy.org/docs/docker/)
- [Rancher — registro de EKS/GKE e suporte GKE Standard](https://ranchermanager.docs.rancher.com/how-to-guides/new-user-guides/kubernetes-clusters-in-rancher-setup/register-existing-clusters)
- [Jenkins Kubernetes plugin — agents efêmeros](https://plugins.jenkins.io/kubernetes/)
