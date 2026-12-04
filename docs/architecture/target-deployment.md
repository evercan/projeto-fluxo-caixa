# Arquitetura-alvo de implantação

## Estado e premissas

Esta é a arquitetura-alvo proposta, não uma implantação existente. AWS é o
único provedor cloud: produção fica em `sa-east-1` (São Paulo), enquanto stage fica em `us-east-1` (N. Virginia), isolados por conta
e recursos. Stage usa duas AZs, capacidade de pré-produção e pode ser desligado fora do horário comercial. A execução preferencial é ECS com AWS Fargate para API e worker;
Kubernetes só será reconsiderado se um requisito concreto exigir Kubernetes. GitHub Actions
permanece como autoridade de CD, com controller fora do caminho de execução da
aplicação e agents efêmeros. Stage em `us-east-1` não é recuperação regional. Para DR, escolher outra região e aprovar/exercitar RPO/RTO; uma falha em Virginia afeta o Stage.

Premissas: tráfego público pela internet; SPA e API na mesma origem; serviços
sem estado local; PostgreSQL como fonte de verdade; IdP OIDC externo; escala do
worker guiada por backlog. Stage e produção usam o mesmo artefato e família de
serviços, com sizing separado. Logs de produção retidos por 30 dias; dados
operacionais elegíveis expurgados após 1 ano, sujeitos à reconciliação e
validação legal. As metas de serviço estão em
[ADR-0017](../adr/0017-operacao-de-producao-aws.md) e a revisão de plataforma
em [ADR-0019](../adr/0019-aws-ecs-e-github-actions.md) e [ADR-0020](../adr/0020-stage-us-east-1-production-sa-east-1.md). Stage Virginia valida funcionalidade; desempenho com latência brasileira requer ambiente representativo em São Paulo.

## Diagrama

```mermaid
flowchart LR
    Browser[Browser]
    IdP[IdP OIDC de stage/prod<br/>produto ainda a escolher]
    WAF[AWS WAF<br/>se aprovado]
    Edge[Amazon CloudFront CDN]
    Assets[(S3 privado: SPA estática)]
    ALB[Application Load Balancer]
    ECS[ECS cluster regional<br/>Fargate tasks em múltiplas AZs]
    API[ECS Service: API Laravel<br/>mínimo 2 tasks]
    Worker[ECS Service: worker outbox<br/>escala por backlog/idade]
    GitHub Actions[GitHub Actions<br/>controller + agents efêmeros]
    RDS[(RDS PostgreSQL Multi-AZ<br/>primário transacional)]
    DR[(RDS replica regional<br/>condicional: us-east-1)]
    Redis[(ElastiCache Redis<br/>TLS e autenticação)]
    Secrets[Secrets Manager + KMS]
    Telemetry[CloudWatch + OTel Collector<br/>backend de métricas/logs/traces]

    Browser -->|HTTPS| WAF --> Edge
    Edge -->|assets| Assets
    Edge -->|/api/*| ALB --> ECS --> API
    Browser -.->|Authorization Code + PKCE| IdP
    API -.->|JWKS/HTTPS| IdP
    API -->|transação + outbox| RDS
    Worker -->|consome outbox e atualiza projeção| RDS
    GitHub Actions -.->|deploy ECS via IAM/OIDC| ECS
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
| AWS WAF + CloudFront | Serviços opcionais conforme ameaça, tráfego e custo. CloudFront serve assets e encaminha `/api/*` sem cache. Restringir acesso direto à origem conforme desenho aprovado. |
| S3 privado | Artefatos estáticos versionados; acesso somente por Origin Access Control do CloudFront; sem segredos no bundle. |
| ECS + AWS Fargate | Um cluster ECS por ambiente/conta. Fargate elimina gestão de nodes; tasks sem estado em sub-redes privadas e distribuídas por AZ; Stage mantém duas AZs para representar pré-produção. Avaliar EC2 capacity provider apenas se medições mostrarem vantagem de custo sustentada. |
| ALB | Entrada HTTPS para o target group do ECS Service; health/readiness probes removem tasks não prontas do tráfego. |
| API ECS Service | Mínimo de 2 tasks em AZs distintas; autoscaling por CPU/memória ou métrica de concorrência após ensaio; deployment circuit breaker e rollback habilitados. |
| Worker ECS Service | Serviço separado, inicialmente 1 task; escala por idade/backlog da outbox. Indisponibilidade não impede gravação na outbox. |
| GitHub Actions | Controller persistente em EC2 pequena ou serviço gerenciado compatível com a política da organização; agentes efêmeros em ECS/Fargate ou compute isolado. Deploy via IAM de curta duração, sem chaves estáticas. Não requer cluster dedicado. |
| Banco gerenciado | Baseline: RDS PostgreSQL, compatível diretamente com o código e os testes; Stage Single-AZ agendado, produção Multi-AZ após aprovar RPO/RTO. Comparar Aurora PostgreSQL Serverless v2 por preço e retomada se Stage tiver longos períodos ocioso ou carga variável. A evidência local (90.000 requisições, 23 HTTP 429, PostgreSQL a ~33–40% CPU) não dimensiona serviço gerenciado; fechar classe/ACUs somente com métricas de conexões, memória, latência, I/O e consultas em Stage. |
| ElastiCache Redis | Rate limit compartilhado e cache JWKS; TLS, autenticação e sub-redes privadas. A perda do Redis deve falhar conforme política de segurança definida, sem transformar limites por conta em limites inconsistentes entre tasks. |
| Secrets Manager + KMS | Segredos runtime e chaves de criptografia; IAM task roles com menor privilégio, rotação e auditoria de acesso. |
| Observabilidade | Logs estruturados, métricas e traces OTLP com retenção/controle de acesso definidos; alertas para erro, latência, saturação, idade da outbox e falha do worker. |

## Pipeline CI/CD e segurança de aplicação

GitHub Actions é o CI obrigatório para PRs e branches de integração; GitHub Actions é
responsável pelo CD, construção/publicação do artefato de release, deploy em
stage e promoção aprovada para produção. A validação rápida de PR inclui PSR-12,
testes e build;
os gates de segurança do fluxo de release são SonarQube para análise estática do
código-fonte e OWASP ZAP para análise dinâmica da aplicação implantada. A
combinação cobre classes diferentes de falha e se integra ao ciclo stage→prod:
SAST encontra problemas no código antes do deploy; DAST observa comportamento
exposto pela aplicação em execução. As duas ferramentas foram escolhidas como
opções de uso comunitário, evitando licença por execução no baseline, com custo
de infraestrutura e operação considerado na estimativa.

1. **SAST — SonarQube Community Build:** analisar backend e frontend no GitHub Actions,
   publicar resultados e aguardar o Quality Gate antes de gerar/promover o
   artefato. Vulnerabilidades novas Critical/High e bugs Blocker/Critical
   bloqueiam o fluxo; Security Hotspots novos exigem revisão registrada.
2. **DAST — OWASP ZAP:** executar baseline passivo quando stage recebe o deploy e
   API Scan ativa com OpenAPI e autenticação antes da promoção para produção,
   repetindo-a semanalmente. Critical/High bloqueiam a promoção, salvo exceção
   aprovada, com responsável e prazo. A varredura ativa usa dados descartáveis e
   tem como alvo somente stage.
3. **Promoção:** após os gates, promover para ECS prod a mesma imagem identificada
   por digest, com aprovação humana. Relatórios SAST/DAST, commit, digest e
   decisão de exceção ficam associados à execução do GitHub Actions.

SonarQube e ZAP são componentes da arquitetura-alvo de segurança do pipeline,
mas ainda não estão instalados/configurados no repositório: não existe GitHub Actionsfile
nem endpoint de stage/credenciais de varredura definidos. A análise de branches
além de `main` depende de edição SonarQube compatível; Community Build cobre
`main` e PRs destinados a `main`. Ver [ADR-0017](../adr/0017-operacao-de-producao-aws.md)
e [runbook de produção](../operations/production-runbook.md) para gates e
procedimentos operacionais.

O custo de licença de SonarQube Community Build e OWASP ZAP é estimado em US$ 0;
se aprovados, contabilizar compute/storage do SonarQube e agents efêmeros. A
[estimativa de custos](../operations/cost-estimate.md) deve usar AWS Pricing
Calculator para ECS/Fargate, GitHub Actions e perfis reais de stage/prod. CDN serve
assets estáticos versionados; respostas financeiras e `/api/*` não são
armazenadas em cache. Encaminhar o header
`Authorization` ao backend sem registrá-lo nos logs da borda. O rate limit por
conta continua na API/Redis; regras WAF de borda são uma camada adicional.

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

- Falha de task/AZ: probes removem task não saudável do target group; ECS repõe
  tasks em AZs saudáveis. Fargate administra a capacidade subjacente.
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

- Provisionar ECS/Fargate para produção em `sa-east-1` e stage em `us-east-1`, com stage em uma AZ e agenda de operação, com contas,
  VPCs, serviços e dados isolados via IaC; validar quotas, custo e IAM do GitHub Actions.
- Escolher/contratar o IdP OIDC e configurar issuer, audience, JWKS, scopes,
  claim de conta, redirect URIs e política de rotação.
- Configurar DNS, certificados, AWS WAF se aprovado, cache apenas de assets e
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
