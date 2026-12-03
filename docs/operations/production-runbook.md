# Operação de produção

Este runbook define o baseline-alvo; não afirma que os ambientes já foram
provisionados. O go-live depende dos gates no final deste documento.

## Ambientes e plataforma

- **Cloud:** AWS é o único provedor. Produção fica em `sa-east-1` (São Paulo); Stage fica em `us-east-1` (N. Virginia), em conta e VPC isoladas, uma AZ, com dados, secrets e permissões próprios. Stage pode operar em horário comercial. Ele não conta como DR; recuperação regional deve ser em terceira região aprovada conforme RPO/RTO.
- **Execução:** ECS com AWS Fargate é o padrão. API começa com 2 tasks em AZs
  distintas; worker é um ECS Service separado, inicialmente 1 task e escala
  guiada por idade/backlog. Validar sizing e custo no ensaio antes de ajustar.
  EKS não é requisito; uma adoção futura exige ADR e justificativa operacional.
- **GitHub Actions:** runners hospedados em compute AWS isolado, acesso privado por
  SSO/MFA; runners efêmeros em ECS/Fargate ou compute isolado. Pipeline
  versionado, IAM de curta duração e aprovação humana para promoção à produção.
  GitHub Actions é CI obrigatório; GitHub Actions é autoridade de CD.
- **SAST (pendente):** SonarQube Community Build é uma opção, não serviço
  implantado nem parte do CI atual. Se aprovado, hospedar em compute AWS
  isolado e integrar como gate de código; o
  servidor parte de 2 vCPU, 4 GiB RAM e SSD de 30 GiB, com banco PostgreSQL
  dedicado; não usar H2 em produção nem o banco transacional da aplicação.
  Quality Gate bloqueia vulnerabilidade nova Critical/High e bug Blocker/Critical;
  novos Security Hotspots exigem revisão registrada. Conforme o GitFlow, o
  Community Build analisa a `main` e PRs de release/hotfix destinados à `main`;
  PRs de funcionalidades para `develop` são validados pelos checks existentes
  do GitHub Actions. Se
  análise contínua de branches além da `main` virar requisito, cotar edição que
  a suporte.
- **DAST:** OWASP ZAP em container efêmero do GitHub Actions contra ECS stage. Baseline
  passivo em cada deploy; API Scan ativa com OpenAPI e contexto autenticado
  antes de promover e semanalmente. Usar conta/dados descartáveis e limitar a
  origem a stage. Achados Critical/High bloqueiam release; exceção precisa de
  justificativa, responsável e prazo. Não executar varredura ativa em produção.
- **Configuração de pipeline:** se SonarQube for aprovado, instalar o plugin
  Scanner no GitHub Actions, cadastrar o servidor como `sonarqube` e guardar token em
  credencial; configurar Quality Gate webhook. Priorizar lint OpenAPI e
  auditoria de dependências no workflow CI versionado.
  Fixar a imagem ZAP por versão/digest. O pipeline recebe URL de stage, OpenAPI
  e contexto de autenticação por configuração/credencial, publica os relatórios
  e falha acima do limite. workflow de GitHub Actions, credenciais, endpoint stage e contexto
  ZAP ainda precisam ser configurados; estes gates são o padrão aprovado, não
  uma integração já ativa.
- **Recuperação:** Região de DR aprovada, distinta do Stage em `us-east-1`, fora do caminho normal, com PostgreSQL
  assíncrono, imagens replicadas e IaC para provisionar ECS e serviços mínimos
  durante desastre. Stage não replica dados financeiros nem substitui DR.

## Objetivos de serviço

| Sinal | Objetivo | Medição |
| --- | --- | --- |
| Disponibilidade API | 99,9% mensal | Probe externo a cada minuto; contar 5xx, timeout e falha de conexão; excluir 4xx esperados. |
| Consolidado | 50 req/s por 30 min, p95 ≤ 500 ms, p99 ≤ 1 s e erro de serviço ≤ 1% | Ensaio autenticado em ambiente representativo em `sa-east-1`; stage padrão em Virginia serve para funcionalidade/smoke, não comprova latência brasileira. Teto do desafio: 5% de perda. |
| Escrita confirmada | Nenhuma perda após sucesso HTTP | Lançamento e outbox no mesmo commit; clientes repetem com `Idempotency-Key`. |
| Falha de AZ | RPO 0 para commits confirmados; RTO ≤ 30 min | Exercício semestral e após mudança de banco/rede. |
| Perda da região AWS | RPO ≤ 15 min; RTO ≤ 4 h | Exercício semestral; medir lag da réplica e promoção. |
| Outbox | Alerta acima de 2 min; crítico acima de 10 min ou dead-letter | Backlog, idade, retry, vazão e último evento em CloudWatch. |

99,9% permite 43,8 minutos indisponíveis por mês. Alertar ao consumir 50% do
orçamento antes da metade do mês ou 80% em qualquer momento.

## Build, deploy e rollback

1. Pull Request passa os checks de GitHub Actions: testes da ferramenta Python,
   testes Angular com coverage e build, Laravel Pint PSR-12, PHPUnit unitário,
   feature e integração em PostgreSQL com coverage. Branch protection exige
   checks verdes e revisão. O workflow está em `.github/workflows/ci.yml`.
2. GitHub Actions executa CD build de imagem em agent efêmero, gera SBOM, verifica
   vulnerabilidades, assina a imagem e publica no registry com tag e digest
   imutáveis. Nunca implantar `latest`.
3. GitHub Actions implanta o digest em ECS stage; executa smoke tests de
   health, OIDC, lançamento, replay idempotente e consolidado.
4. OWASP ZAP executa baseline passivo e API Scan ativa autenticada em stage;
   publicar relatório e bloquear Critical/High sem exceção aprovada.
5. Após aprovação, GitHub Actions promove o mesmo digest para ECS prod. Não
   reconstruir a imagem para produção. Registrar commit, digest, migration,
   operador, aprovador e plano de rollback.
6. Rodar migration como tarefa ECS única controlada pelo pipeline. Aplicar expansão/contração de
   schema em releases compatíveis; remoções só depois que a versão anterior não
   puder voltar.
7. Atualizar ECS Service com deployment circuit breaker, health checks e
   distribuição em AZs; observar erro, p95/p99, readiness e outbox por 30 min.
8. Publicar SPA versionada em S3, executar smoke test e só então promover
   referência/invalidação CloudFront. Regras WAF, se adotadas, começam em
   monitoramento, passam por revisão de falsos positivos e depois entram em bloqueio.

**Rollback da aplicação:** reverter release Helm/Deployment para digest anterior
e restaurar versão SPA. Não reverter migration destrutiva; schema compatível é
pré-requisito. Se houver corrupção, pausar escritas e restaurar PostgreSQL por
procedimento separado. HPA e autoscaler de nodes não substituem análise de
conexões PostgreSQL antes de aumentar réplicas.

## Dimensionamento ECS/Fargate

- Definir CPU/memória por task da API e worker com ensaio; manter mínimo de duas
  tasks de API em AZs distintas para produção; stage usa uma AZ e agenda. Para carga/latência brasileira, provisionar sizing representativo em São Paulo
  equivalente quando comprovar NFRs.
- Configurar autoscaling de API por CPU/memória/concorrência e worker por idade
  da outbox; limitar concorrência em função do pool de conexões PostgreSQL.
- GitHub Actions runners não compartilham permissões de runtime; executam jobs
  efêmeros e escalam sob demanda. Não executar builds com credenciais de deploy
  em PR não confiável.
- Aumentar tasks somente com evidência de saturação ou p95 fora da meta;
  recalcular conexões DB, NAT, ALB, Fargate e armazenamento. Registrar
  antes/depois no relatório do ensaio.

## Backups, restauração e DR

- RDS prod: backups automáticos/PITR por 35 dias, snapshots mensais KMS por 12
  meses e réplica assíncrona para `us-east-1`. Restauração trimestral em
  ambiente isolado; failover regional semestral. Retenção legal aprovada
  prevalece sobre esta janela padrão.
- Guardar IaC, task definitions, políticas e imagem assinada em repositórios/
  registries replicados. Fazer backup de GitHub Actions home, configuração JCasC,
  plugins fixados e credenciais referenciadas; testar restauração trimestral.
  Se SonarQube self-managed for aprovado, fazer backup do banco e da
  configuração; restaurar trimestralmente
  e reexecutar análise da main para validar os Quality Gates.
- **Falha de AZ:** verificar ECS, ALB, RDS Multi-AZ e Redis; permitir
  reposição/scale-out de tasks; validar escrita e consolidado; medir RTO.
- **Perda de região AWS:** declarar desastre, cercar escritores primários,
  confirmar lag e último ponto recuperável; promover réplica, provisionar ECS
  mínimo em `us-east-1` via IaC, restaurar secrets por procedimento controlado,
  trocar origem/DNS/WAF e rodar smoke tests antes de abrir tráfego.
- Nunca fazer failback automático. Reconciliar outbox e registros; retorno é
  mudança planejada com pausa/replicação reversa validada.

## Alertas e resposta a incidentes

Alertar para disponibilidade, 5xx/timeouts, p95/p99, login OIDC, tasks não
prontas/pending, restarts, saturação e capacidade ECS/Fargate, ALB,
PostgreSQL, Redis, idade/backlog/dead-letter da outbox, replica lag, falha de
backup, expiração de TLS/domínio, bloqueios/falhas de origem WAF e GitHub Actions.
Alertas SEV-1/2 chegam a PagerDuty ou equivalente e telefone/on-call;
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
- Workloads usam ECS task roles; sem
  credenciais estáticas em imagens, Helm values ou workflow de GitHub Actions.
- GitHub Actions deploya com roles IAM separados por ambiente e menor privilégio;
  bloquear execução de PR não confiável com secrets de deploy.
- Logs retidos 30 dias, sem token, Authorization, payload financeiro ou ID de
  conta; métricas sem labels de alta cardinalidade.
- Aplicar patch de imagens base, task definitions e agentes GitHub Actions em janela
  comunicada; validar em stage e manter rollback do digest anterior.

## Gates para go-live

- ECS/Fargate stage e produção provisionados via IaC com serviços, IAM, redes,
  autoscaling, health checks e orçamento aprovados.
- GitHub Actions Pipeline e runners efêmeros operacionais; GitHub Actions CI verde;
  digest assinado,
  promoção stage→prod, aprovação, migration e rollback demonstrados.
- OIDC produção, WAF se aprovado, DNS/TLS, origem protegida, alertas externos, on-call,
  backup/PITR e restauração/failover testados.
- Ensaio autenticado de 50 req/s por 30 min arquivado com taxa oferecida,
  erros, p95/p99, CPU/memória, pods/nodes, conexões DB, backlog e custos.
- Retenção, privacidade, contato de incidente, owners e cobertura on-call
  aprovados antes de liberar tráfego financeiro real.
