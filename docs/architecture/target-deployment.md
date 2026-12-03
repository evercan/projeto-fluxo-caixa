# Arquitetura-alvo de implantação

## Estado e premissas

Esta é a arquitetura-alvo aprovada, não uma implantação existente. Produção usa
AWS São Paulo (`sa-east-1`) com EKS; stage usa GCP `southamerica-east1` com GKE
Standard. Um cluster EKS de plataforma separado hospeda Rancher e Jenkins. A
recuperação regional da produção usa AWS `us-east-1`; GCP stage não é réplica de
dados nem failover automático de produção.

Premissas iniciais: tráfego público pela internet; SPA e API na mesma origem;
três zonas de disponibilidade para os node pools EKS; aplicação sem estado
local; PostgreSQL como fonte de verdade; IdP OIDC externo; escala do worker
guiada por backlog. Logs de produção retidos por 30 dias; dados operacionais
elegíveis expurgados após 1 ano, sujeitos à reconciliação e validação legal. As metas iniciais de
disponibilidade, latência e recuperação estão definidas em
[ADR-0017](../adr/0017-operacao-de-producao-aws.md); devem ser comprovadas em
stage antes do go-live.

## Diagrama

```mermaid
flowchart LR
    Browser[Browser]
    IdP[IdP OIDC de stage/prod<br/>produto ainda a escolher]
    Imperva[Imperva Cloud WAF]
    Edge[Amazon CloudFront CDN]
    Assets[(S3 privado: SPA estática)]
    ALB[Application Load Balancer]
    EKS[EKS regional<br/>mínimo 3 nós de trabalho em AZs distintas]
    API[Deployment Kubernetes: API Laravel<br/>mínimo 2 réplicas]
    Worker[Deployment Kubernetes: worker outbox<br/>escala por backlog/idade]
    Platform[EKS de plataforma<br/>Rancher HA + Jenkins]
    RDS[(RDS PostgreSQL Multi-AZ<br/>primário transacional)]
    DR[(RDS PostgreSQL read replica<br/>us-east-1: recuperação regional)]
    Redis[(ElastiCache Redis<br/>TLS e autenticação)]
    Secrets[Secrets Manager + KMS]
    Telemetry[CloudWatch + OTel Collector<br/>backend de métricas/logs/traces]

    Browser -->|HTTPS| Imperva --> Edge
    Edge -->|assets| Assets
    Edge -->|/api/*| ALB --> EKS --> API
    Browser -.->|Authorization Code + PKCE| IdP
    API -.->|JWKS/HTTPS| IdP
    API -->|transação + outbox| RDS
    Worker -->|consome outbox e atualiza projeção| RDS
    Platform -.->|gerencia EKS/GKE e pipelines| EKS
    RDS -.->|replicação assíncrona; monitorar lag| DR
    API --> Redis
    API --> Secrets
    Worker --> Secrets
    API --> Telemetry
    Worker --> Telemetry
```

## Responsabilidades e disponibilidade

| Componente | Responsabilidade e configuração de referência |
| --- | --- |
| Imperva + Amazon CloudFront | Imperva Cloud WAF é a primeira camada de entrada; CloudFront continua como CDN e encaminha para S3/ALB. Proteger a origem contra acesso direto que contorne Imperva; regras WAF protegem SPA e `/api/*`. |
| S3 privado | Artefatos estáticos versionados; acesso somente por Origin Access Control do CloudFront; sem segredos no bundle. |
| EKS de produção | Cluster regional com managed node group mínimo de 3 nós `m7i.xlarge` (4 vCPU/16 GiB), um por AZ; autoscaling inicial até 6 nós. Aplicar requests/limits, PodDisruptionBudget, topology spread, NetworkPolicy e namespaces separados. |
| ALB + AWS Load Balancer Controller | Entrada HTTPS da API para Services Kubernetes; health/readiness probes removem pods não prontos do tráfego. |
| API Kubernetes | Deployment mínimo de 2 réplicas em nós/AZs distintos; HPA por CPU/concorrência após ensaio; rollout com readiness e PodDisruptionBudget. |
| Worker Kubernetes | Deployment independente, mínimo 1 réplica; escala por backlog/idade. Indisponibilidade não impede gravação na outbox. |
| Cluster EKS de plataforma | Cluster separado em 3 AZs, mínimo 3 nós `m7i.xlarge`; Rancher em HA e Jenkins controller persistente. Jenkins agents efêmeros em pool expansível; sem acesso admin aos clusters de workload. |
| RDS PostgreSQL Multi-AZ + réplica cross-region | Primário transacional em `sa-east-1`, backups/PITR por 35 dias e réplica assíncrona em `us-east-1` para desastre regional; promover somente por procedimento manual após cercar o primário. |
| ElastiCache Redis | Rate limit compartilhado e cache JWKS; TLS, autenticação e sub-redes privadas. A perda do Redis deve falhar conforme política de segurança definida, sem transformar limites por conta em limites inconsistentes entre tasks. |
| Secrets Manager + KMS | Segredos runtime e chaves de criptografia; IAM por ServiceAccount/workload identity com menor privilégio, rotação e auditoria de acesso. |
| Observabilidade | Logs estruturados, métricas e traces OTLP com retenção/controle de acesso definidos; alertas para erro, latência, saturação, idade da outbox e falha do worker. |

## Pipeline CI/CD e segurança de aplicação

Jenkins é o orquestrador de build, validação e promoção entre stage e produção.
GitHub Actions permanece para feedback rápido de PR (PSR-12, testes e build);
os gates de segurança do fluxo de release são SonarQube para análise estática do
código-fonte e OWASP ZAP para análise dinâmica da aplicação implantada. A
combinação cobre classes diferentes de falha e se integra ao ciclo stage→prod:
SAST encontra problemas no código antes do deploy; DAST observa comportamento
exposto pela aplicação em execução. As duas ferramentas foram escolhidas como
opções de uso comunitário, evitando licença por execução no baseline, com custo
de infraestrutura e operação considerado na estimativa.

1. **SAST — SonarQube Community Build:** analisar backend e frontend no Jenkins,
   publicar resultados e aguardar o Quality Gate antes de gerar/promover o
   artefato. Vulnerabilidades novas Critical/High e bugs Blocker/Critical
   bloqueiam o fluxo; Security Hotspots novos exigem revisão registrada.
2. **DAST — OWASP ZAP:** executar baseline passivo quando stage recebe o deploy e
   API Scan ativa com OpenAPI e autenticação antes da promoção para produção,
   repetindo-a semanalmente. Critical/High bloqueiam a promoção, salvo exceção
   aprovada, com responsável e prazo. A varredura ativa usa dados descartáveis e
   tem como alvo somente stage.
3. **Promoção:** após os gates, promover para EKS prod a mesma imagem identificada
   por digest, com aprovação humana. Relatórios SAST/DAST, commit, digest e
   decisão de exceção ficam associados à execução do Jenkins.

SonarQube e ZAP são componentes da arquitetura-alvo de segurança do pipeline,
mas ainda não estão instalados/configurados no repositório: não existe Jenkinsfile
nem endpoint de stage/credenciais de varredura definidos. A análise de branches
além de `main` depende de edição SonarQube compatível; Community Build cobre
`main` e PRs destinados a `main`. Ver [ADR-0017](../adr/0017-operacao-de-producao-aws.md)
e [runbook de produção](../operations/production-runbook.md) para gates e
procedimentos operacionais.

O custo de licença de SonarQube Community Build e OWASP ZAP é estimado em US$ 0;
o custo de execução está incluído no cluster EKS de plataforma e nos agents
efêmeros Jenkins. SonarQube requer recursos reservados, armazenamento SSD e
PostgreSQL dedicado; jobs ZAP consomem CPU/memória temporárias e armazenamento
para relatórios. A [estimativa de custos](../operations/cost-estimate.md)
considera banco/storage SonarQube e até dois nodes extras de agent sob demanda.

Em ambos os provedores, CDN serve assets estáticos versionados; respostas
financeiras e `/api/*` não são armazenadas em cache. Encaminhar o header
`Authorization` ao backend sem registrá-lo nos logs da borda. O rate limit por
conta continua na API/Redis; regras WAF de borda são uma camada adicional.

### Variante de edge no Google Cloud

No stage GCP, **Imperva Cloud WAF** recebe tráfego antes do **External
Application Load Balancer**. O Load Balancer mantém **Cloud CDN** para assets e
encaminha `/api/*` por GKE Gateway/Ingress para GKE Standard regional em
`southamerica-east1`. Usar Standard porque Rancher não suporta GKE Autopilot
para clusters gerenciados. Proteger origem contra bypass; validar TLS, headers e
cache. Nunca armazenar `/api/*` ou respostas financeiras. Ver
[ADR-0016](../adr/0016-waf-gerenciado-na-borda.md).

```mermaid
flowchart LR
    Browser[Browser]
    Imperva[Imperva Cloud WAF]
    LB[External Application Load Balancer<br/>Cloud CDN habilitada para assets]
    Assets[(Cloud Storage: assets estáticos)]
    GKE[GKE Standard regional<br/>2 nós e autoscaling até 4]
    Backend[Service Kubernetes<br/>Gateway/Ingress]
    API[Deployment: API Laravel<br/>mínimo 2 réplicas]
    Worker[Deployment: worker outbox]
    IdP[IdP OIDC de stage/prod<br/>produto ainda a escolher]

    Browser -->|HTTPS| Imperva --> LB
    LB -->|assets / CDN| Assets
    LB -->|/api/*| Backend --> GKE --> API
    Worker --> GKE
    Browser -.->|Authorization Code + PKCE| IdP
    API -.->|JWKS / HTTPS| IdP
```

### Identidade por ambiente

O C4 de contexto e containers referencia o **IdP correspondente ao ambiente**:
Keycloak 26.8.2 somente no Compose local de desenvolvimento; em stage/prod,
um IdP externo ainda precisa ser escolhido e configurado. A estimativa de
Keycloak autogerenciado é um cenário de custo, não a decisão de identidade de
produção. O backend valida tokens e JWKS conforme OIDC, independentemente do
produto de IdP escolhido.

O desenho mantém o registro independente do processo de consolidação, mas não
independente do banco primário: se PostgreSQL estiver indisponível, a API não
pode confirmar um lançamento que ainda não foi persistido. A outbox reduz a
dependência do worker, não substitui alta disponibilidade do banco.

## Escala e consistência

- O serviço de API escala horizontalmente; não mantém estado de sessão nem
  arquivos de negócio no container.
- O worker escala separadamente. A métrica primária é idade do evento pendente,
  acompanhada de backlog, taxa de processamento, retries e dead-letter.
- O agregado pode estar temporariamente atrasado. `status` e `updated_at`
  continuam visíveis à API e à SPA.
- A escrita de lançamento continua sendo uma transação PostgreSQL que inclui a
  outbox; não se adiciona broker remoto no caminho crítico.
- Pool de conexões, limites de concorrência e capacidade do banco devem ser
  testados em conjunto; aumentar tasks sem controlar conexões pode saturar
  PostgreSQL.

## Estratégia de falhas e recuperação

- Falha de pod/node: probes removem pod não saudável do Service; o scheduler
  repõe réplicas em nós/AZs saudáveis. EKS node group escala para substituir
  capacidade perdida.
- Falha do worker: eventos permanecem duráveis na outbox; alertar por idade e
  backlog, reiniciar worker e verificar recuperação sem duplicidade.
- Falha do Redis: aplicar uma política explícita para rate limit e cache; não
  aceitar comportamento permissivo que viole limites de segurança.
- Failover PostgreSQL: RDS Multi-AZ promove standby; medir tempo de recuperação
  em exercício e configurar retry limitado com idempotência.
- Corrupção/exclusão: PITR e backups protegidos; executar restauração periódica
  em ambiente isolado e registrar RPO/RTO atingidos.
- Indisponibilidade do IdP: tokens válidos já assinados podem ser verificados
  usando JWKS em cache enquanto as chaves estiverem válidas; falha ao obter
  chaves necessárias deve negar acesso de forma fechada.

## Evolução de legado

Não há sistema legado ou migração identificados no escopo deste desafio. Uma
arquitetura de transição não é necessária para a entrega inicial. Se houver
migração futura, exigir inventário de dados, estratégia de carga incremental,
reconciliação e plano de cutover antes de criar um desenho de transição.

## Gates de entrada em produção

- Provisionar EKS de produção em AWS `sa-east-1`, EKS regional de plataforma e
  GKE Standard regional de stage em GCP `southamerica-east1` via IaC; validar
  quotas, node pools e custo de Jenkins/Rancher.
- Escolher/contratar o IdP OIDC e configurar issuer, audience, JWKS, scopes,
  claim de conta, redirect URIs e política de rotação.
- Configurar DNS, certificados, regras Imperva, cache apenas de assets e
  proteção da origem; executar teste de bypass e falsos positivos.
- Comprovar SLOs, ensaio de carga, restauração e failover regional AWS conforme o
  [runbook de produção](../operations/production-runbook.md).
- Definir contatos e on-call de produção; aprovar classificação/retensão com
  negócio e jurídico antes do go-live.

## Referências

- [System Blueprint](../system-blueprint-overview.md)
- [Requisitos não funcionais](../requirements/non-functional.md)
- [ADR-0002 — Monólito modular](../adr/0002-monolito-modular-laravel.md)
- [ADR-0006 — Outbox transacional](../adr/0006-idempotencia-e-outbox-transacional.md)
- [ADR-0013 — Retenção e expurgo](../adr/0013-retencao-e-expurgo-de-dados.md)
- [ADR-0014 — Datas, timestamps e índices](../adr/0014-datas-timestamps-e-indices.md)
- [ADR-0015 — TTL de cache](../adr/0015-ttl-e-uso-de-cache.md)
- [Estimativa de custos](../operations/cost-estimate.md)
