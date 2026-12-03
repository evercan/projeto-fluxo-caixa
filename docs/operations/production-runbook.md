# Operação de produção

Este runbook define o baseline-alvo; não afirma que os ambientes já foram
provisionados. O go-live depende dos gates no final deste documento.

## Ambientes e plataforma

- **Produção:** AWS `sa-east-1`, EKS regional, mínimo 3 nós `m7i.xlarge` (4
  vCPU/16 GiB), um por AZ; autoscaling até 6. API com 2 réplicas, worker com 1.
- **Stage:** GCP `southamerica-east1`, GKE Standard regional, 2 nós
  `e2-standard-4` (4 vCPU/16 GiB), autoscaling até 4. Stage usa o mesmo chart,
  imagem e políticas Kubernetes de produção, com sizing menor.
- **Plataforma:** EKS separado em AWS `sa-east-1`, 3 nós `m7i.xlarge`, em três
  AZs, dedicado a Rancher HA e Jenkins. Rancher importa/gerencia o EKS de prod
  e o GKE de stage. GKE Autopilot não é usado porque não é suportado pelo fluxo
  Rancher escolhido.
- **Jenkins:** controller persistente, acesso privado por SSO/MFA; builds em
  agents Kubernetes efêmeros. Pipeline versionado no repositório, credenciais
  curtas e ServiceAccounts sem `cluster-admin`. Aprovação humana explícita para
  promoção a prod. GitHub Actions permanece como validação rápida de PR; Jenkins
  é a autoridade de build/release/deploy.
- **SAST:** SonarQube Community Build self-managed no cluster de plataforma,
  integrado ao Jenkins pelo SonarQube Scanner plugin e SonarScanner CLI. O
  servidor parte de 2 vCPU, 4 GiB RAM e SSD de 30 GiB, com banco PostgreSQL
  dedicado; não usar H2 em produção nem o banco transacional da aplicação.
  Quality Gate bloqueia vulnerabilidade nova Critical/High e bug Blocker/Critical;
  novos Security Hotspots exigem revisão registrada. Conforme o GitFlow, o
  Community Build analisa a `main` e PRs de release/hotfix destinados à `main`;
  PRs de funcionalidades para `develop` são validados pelo GitHub Actions. Se
  análise contínua de branches além da `main` virar requisito, cotar edição que
  a suporte.
- **DAST:** OWASP ZAP em container efêmero do Jenkins contra GKE stage. Baseline
  passivo em cada deploy; API Scan ativa com OpenAPI e contexto autenticado
  antes de promover e semanalmente. Usar conta/dados descartáveis e limitar a
  origem a stage. Achados Critical/High bloqueiam release; exceção precisa de
  justificativa, responsável e prazo. Não executar varredura ativa em produção.
- **Configuração de pipeline:** instalar o plugin SonarQube Scanner no Jenkins,
  cadastrar o servidor como `sonarqube` e guardar token em credencial Jenkins;
  configurar Quality Gate webhook e aguardar o resultado antes de build/deploy.
  Fixar a imagem ZAP por versão/digest. O pipeline recebe URL de stage, OpenAPI
  e contexto de autenticação por configuração/credencial, publica os relatórios
  e falha acima do limite. Jenkinsfile, credenciais, endpoint stage e contexto
  ZAP ainda precisam ser configurados; estes gates são o padrão aprovado, não
  uma integração já ativa.
- **Rancher:** plano de controle da plataforma; indisponibilidade do Rancher
  não para os clusters, mas suspende gestão central e operações de cluster até
  sua recuperação. RBAC mapeado a grupos corporativos, auditoria habilitada.
- **Recuperação:** AWS `us-east-1`, fora do caminho normal, com PostgreSQL
  assíncrono, imagens replicadas e IaC para criar cluster EKS e serviços mínimos
  durante desastre. GCP stage não replica dados financeiros nem substitui DR.

## Objetivos de serviço

| Sinal | Objetivo | Medição |
| --- | --- | --- |
| Disponibilidade API | 99,9% mensal | Probe externo a cada minuto; contar 5xx, timeout e falha de conexão; excluir 4xx esperados. |
| Consolidado | 50 req/s por 30 min, p95 ≤ 500 ms, p99 ≤ 1 s e erro de serviço ≤ 1% | Ensaio autenticado em stage com sizing/produtos equivalentes. Teto do desafio: 5% de perda. |
| Escrita confirmada | Nenhuma perda após sucesso HTTP | Lançamento e outbox no mesmo commit; clientes repetem com `Idempotency-Key`. |
| Falha de AZ | RPO 0 para commits confirmados; RTO ≤ 30 min | Exercício semestral e após mudança de banco/rede. |
| Perda da região AWS | RPO ≤ 15 min; RTO ≤ 4 h | Exercício semestral; medir lag da réplica e promoção. |
| Outbox | Alerta acima de 2 min; crítico acima de 10 min ou dead-letter | Backlog, idade, retry, vazão e último evento em CloudWatch. |

99,9% permite 43,8 minutos indisponíveis por mês. Alertar ao consumir 50% do
orçamento antes da metade do mês ou 80% em qualquer momento.

## Build, deploy e rollback

1. Pull request passa validações GitHub Actions: Pint PSR-12, testes e build.
   O Jenkins CI executa SonarQube SAST, publica análise e aguarda Quality Gate;
   proteção de branch exige ambos os checks verdes e revisão de outra pessoa.
2. Jenkins executa build de imagem em agent efêmero, gera SBOM, verifica
   vulnerabilidades, assina a imagem e publica no registry com tag e digest
   imutáveis. Nunca implantar `latest`.
3. Jenkins implanta o digest em GKE stage via Helm; executa smoke tests de
   health, OIDC, lançamento, replay idempotente e consolidado.
4. OWASP ZAP executa baseline passivo e API Scan ativa autenticada em stage;
   publicar relatório e bloquear Critical/High sem exceção aprovada.
5. Após aprovação, Jenkins promove o mesmo digest e chart para EKS prod. Não
   reconstruir a imagem para produção. Registrar commit, digest, migration,
   operador, aprovador e plano de rollback.
6. Rodar migration como Kubernetes Job único. Aplicar expansão/contração de
   schema em releases compatíveis; remoções só depois que a versão anterior não
   puder voltar.
7. Atualizar Deployment com `maxUnavailable: 0`, `maxSurge: 1`, probes,
   PodDisruptionBudget e espalhamento por AZ; observar erro, p95/p99, readiness
   e outbox por 30 min.
8. Publicar SPA versionada em S3, executar smoke test e só então promover
   referência/invalidação CloudFront. Mudanças Imperva começam em monitoramento,
   passam por revisão de falsos positivos e depois entram em bloqueio.

**Rollback da aplicação:** reverter release Helm/Deployment para digest anterior
e restaurar versão SPA. Não reverter migration destrutiva; schema compatível é
pré-requisito. Se houver corrupção, pausar escritas e restaurar PostgreSQL por
procedimento separado. HPA e autoscaler de nodes não substituem análise de
conexões PostgreSQL antes de aumentar réplicas.

## Dimensionamento e capacidade Kubernetes

- EKS prod começa com 3 nós de 4 vCPU/16 GiB; limite inicial de 6. GKE stage
  começa com 2 nós equivalentes; limite de 4. O alvo de carga precisa ser
  medido antes de aumentar/contrair esses limites.
- Cluster de plataforma começa com 3 nós de 4 vCPU/16 GiB em AZs distintas.
  Rancher, Jenkins controller e SonarQube têm requests/limits reservados; a
  base inclui uma instalação SonarQube pequena de até 1M LOC. Agent pods são
  limitados; node pool adicional escala de 0 a 2 nós `m7i.xlarge` durante build.
- Reservar capacidade de sistema e upgrades; manter pelo menos 1 nó livre de
  capacidade equivalente ou margem consolidada para substituir um nó. Não
  agendar Jenkins build pesado em nós de produção.
- Aumentar nós somente com evidência de CPU/memória/eviction/pending pods ou
  p95 fora da meta; recalcular pool de conexões DB, custo de NAT, discos e
  limites de IP/subnet. Registrar antes/depois no relatório do ensaio.

## Backups, restauração e DR

- RDS prod: backups automáticos/PITR por 35 dias, snapshots mensais KMS por 12
  meses e réplica assíncrona para `us-east-1`. Restauração trimestral em
  ambiente isolado; failover regional semestral. Retenção legal aprovada
  prevalece sobre esta janela padrão.
- Guardar charts, manifests, IaC, políticas e imagem assinada em repositórios/
  registries replicados. Fazer backup de Jenkins home, configuração JCasC,
  plugins fixados e credenciais referenciadas; testar restauração trimestral.
  Exportar configuração/backup do Rancher e testar restauração anual. Fazer
  backup do banco e dos índices/configuração SonarQube; restaurar trimestralmente
  e reexecutar análise da main para validar os Quality Gates.
- **Falha de AZ:** verificar saúde do EKS, ALB, RDS Multi-AZ e Redis; permitir
  reagendamento/scale-out; validar escrita e consolidado; medir RTO.
- **Perda de região AWS:** declarar desastre, cercar escritores primários,
  confirmar lag e último ponto recuperável; promover réplica, provisionar EKS
  mínimo em `us-east-1` via IaC, restaurar secrets por procedimento controlado,
  trocar origem/DNS/Imperva e rodar smoke tests antes de abrir tráfego.
- Nunca fazer failback automático. Reconciliar outbox e registros; retorno é
  mudança planejada com pausa/replicação reversa validada.

## Alertas e resposta a incidentes

Alertar para disponibilidade, 5xx/timeouts, p95/p99, login OIDC, pods não
prontos/pending, restarts/evictions, saturação e capacidade dos nodes, ALB,
PostgreSQL, Redis, idade/backlog/dead-letter da outbox, replica lag, falha de
backup, expiração de TLS/domínio, bloqueios/falhas de origem Imperva, Rancher e
Jenkins. Alertas SEV-1/2 chegam a PagerDuty ou equivalente e telefone/on-call;
alerta só em dashboard não conta como notificação.

| Severidade | Exemplo | Ação inicial |
| --- | --- | --- |
| SEV-1 | Escrita indisponível; suspeita de perda ou exposição; indisponibilidade geral | Acionar on-call primário/secundário, declarar incidente e atualizar liderança a cada 30 min. |
| SEV-2 | Erro > 5% por 5 min; consolidado atrasado > 10 min; replica lag regional > 15 min | Acionar on-call, mitigar em até 30 min e atualizar a cada 60 min. |
| SEV-3 | Dead-letter isolada ou ferramenta de plataforma degradada sem impacto ao usuário | Abrir incidente operacional e corrigir em horário útil. |

### API degradada

1. Conferir probe externo, ALB, eventos e pods por AZ; identificar última release.
2. Checar logs por correlation ID e estado de DB/Redis/outbox.
3. Se regressão de release, reverter digest/chart e SPA; verificar migrations.
4. Confirmar health e uma operação idempotente antes de encerrar.

### Worker atrasado

1. Conferir idade/backlog, dead-letter, erros, lock, DB e Redis.
2. Restaurar Deployment; escritas continuam se DB/outbox estiver saudável.
3. Para dead-letter, corrigir causa e testar um evento antes de replay em lote;
   confirmar valor agregado sem duplicidade.

### Suspeita de exposição

1. Declarar SEV-1, restringir acessos, preservar auditoria e rotacionar segredo.
2. Avaliar escopo e contas afetadas com Segurança/Privacidade; não propagar
   payload financeiro para canal de incidente.
3. Jurídico/privacidade decide notificações obrigatórias; registrar timeline,
   evidência e mitigação.

## Controles de acesso e operação

- SSO corporativo, MFA, roles pessoais IAM/RBAC, menor privilégio e revisão
  trimestral. Acesso de emergência é temporário e auditado.
- Workloads usam IAM Roles for Service Accounts / Workload Identity; sem
  credenciais estáticas em imagens, Helm values ou Jenkinsfile.
- Jenkins deploya com ServiceAccounts separados por cluster/namespace, sem
  `cluster-admin`; bloquear execução de PR não confiável com secrets de deploy.
- Logs retidos 30 dias, sem token, Authorization, payload financeiro ou ID de
  conta; métricas sem labels de alta cardinalidade.
- Rotina de patch mensal de nodes/add-ons e upgrade Kubernetes dentro do suporte
  padrão; janela comunicada, stage primeiro, rollback/backup da plataforma.

## Gates para go-live

- EKS prod, GKE Standard stage e EKS de plataforma provisionados por IaC com
  node pools, quotas, RBAC, NetworkPolicy, autoscaling e orçamento aprovados.
- Rancher HA registra ambos os clusters; backup/restauração e audit logs
  testados. Versões suportadas compatíveis entre Rancher, EKS e GKE.
- Jenkins Pipeline e agentes efêmeros operacionais; CI verde; digest assinado,
  promoção stage→prod, aprovação, migration e rollback demonstrados.
- OIDC produção, Imperva, DNS/TLS, origem protegida, alertas externos, on-call,
  backup/PITR e restauração/failover testados.
- Ensaio autenticado de 50 req/s por 30 min arquivado com taxa oferecida,
  erros, p95/p99, CPU/memória, pods/nodes, conexões DB, backlog e custos.
- Retenção, privacidade, contato de incidente, owners e cobertura on-call
  aprovados antes de liberar tráfego financeiro real.
