# Estimativa de custo de referência

## Estado da estimativa

A arquitetura vigente é AWS como único provedor, ECS/Fargate como execução
padrão e Jenkins para CD, conforme [ADR-0019](../adr/0019-aws-ecs-e-jenkins-cd.md).
Produção usa `sa-east-1` (São Paulo) e stage usa `us-east-1` (N. Virginia), isolados por conta/rede. Stage opera em uma AZ e pode ser agendado para horário comercial; a região de recuperação deve ser decidida separadamente, pois stage em Virginia não equivale a DR.

## Resumo mensal de planejamento

As faixas anteriores de stage em São Paulo e ligado continuamente foram
**substituídas**. Produção permanece em São Paulo, multi-AZ. Stage passa para
N. Virginia (us-east-1), uma AZ, com ECS/Fargate agendado por 8 h/dia em
22 dias úteis (176 h/mês). Os valores de stage ainda são parciais até fechar
classe e agenda do RDS, armazenamento, tráfego e Calculator.

| Ambiente | Faixa mensal estimada (USD) | O que inclui |
| --- | ---: | --- |
| Produção | **US$ 750–1.700** | ECS/Fargate, RDS Multi-AZ, 3 NAT Gateways, ALB, Redis gerenciado, logs/monitoramento e storage inicial. |
| Stage (parcial conhecido) | **a partir de ~US$ 60/mês + RDS e itens variáveis** | Fargate agendado (~US$ 10,86), 1 NAT ligado 730 h (~US$ 32,85) e ALB ligado 730 h (~US$ 16,43); exclui RDS, LCU, storage, logs, egress e processamento NAT. |
| Jenkins CD (compartilhado) | **US$ 70–200** | Controller pequeno persistente, disco/backup e agents efêmeros de uso moderado. Não inclui SonarQube self-managed. |
| **Total AWS stage + produção + Jenkins** | **Não fechado** | Não somar a antiga faixa de stage; fechar o stage no AWS Pricing Calculator após decidir agenda do RDS e componentes mantidos. |

O subtotal conhecido de Stage é **~US$ 60,14/mês** (aprox. R$ 331 a
R$ 5,50/USD), antes do banco e dos itens variáveis. Produção + Jenkins fica
em **US$ 820–1.900/mês** (aprox. R$ 4.510–10.450), sem incluir Stage.
A economia de NAT frente a dois gateways em São Paulo é cerca de **US$ 103/mês**
(2 × US$ 0,093/h versus 1 × US$ 0,045/h, 730 h); frente a um gateway em São
Paulo, cerca de **US$ 35/mês**. Compute agendado da API e worker reduz o item
estimado em aproximadamente **US$ 34/mês**, comparado ao Fargate 24/7.
São economias por componentes, não uma nova cotação total.

Conversão cambial é apenas referência, não taxa comercial. O custo regional,
impostos, descontos e tráfego devem ser confirmados no
[AWS Pricing Calculator](https://calculator.aws/).

### Composição e principais premissas
### Composição e principais premissas

| Item | Stage (USD/mês) | Produção (USD/mês) | Premissa usada |
| --- | ---: | ---: | --- |
| ECS/Fargate — API + worker | ~11 agendado | 160–350 | Stage: API (1 vCPU/2 GB) + worker (0,25 vCPU/0,5 GB), 176 h/mês; preços Fargate Linux/x86 em us-east-1. Prod: 2 tasks API + 1 worker; faixa contempla alguma escala. |
| RDS PostgreSQL + storage/backups | pendente | 200–500 | Stage Single-AZ em us-east-1; definir se para fora do expediente. Storage e backups seguem cobrados. Prod Multi-AZ em sa-east-1, 30–100 GB e retenção básica. |
| NAT Gateway + processamento | ~33 + tráfego | 204–300 | Stage: 1 gateway em us-east-1 ligado 730 h; referência US$ 0,045/h e US$ 0,045/GB. Prod: 3 gateways em sa-east-1. Egress pode ser adicional. |
| ALB + LCU | 25–60 | 30–80 | Um balanceador por ambiente, pouco tráfego; LCU varia com conexões/bytes/regras. |
| Redis/ElastiCache | 0–60 | 60–180 | Stage pode omitir se não precisar de estado compartilhado; produção inclui instância pequena para rate limit/JWKS. |
| Jenkins CD | — | 70–200 compartilhado | Controller persistente e agentes efêmeros. A faixa total considera uso baixo/moderado; agents adicionais elevam o custo. |
| Logs, métricas, artifacts, S3/CDN, ECR, KMS/secrets | 60–150 | 100–250 | Retenção inicial moderada, assets e imagens pequenos; WAF externo não incluso. |

O maior piso de custo é infraestrutura sempre ligada: três NAT Gateways de produção representam aproximadamente **US$ 204/mês antes de processar GB**. Stage com um NAT em us-east-1 soma **US$ 32,85/mês** se mantido por 730 h. Cada GB processado pelo NAT tem tarifa regional; transferência inter-regional e internet podem somar custos. Avaliar VPC endpoints após medir serviços acessados.

## Stage em horário comercial na Virginia

A agenda de referência é 8 horas/dia por 22 dias úteis em America/Sao_Paulo:
176 h/mês (24,1% de 730 h). O ambiente fica em us-east-1 e usa uma AZ para
reduzir custo; não comprova alta disponibilidade regional ou latência de
usuários no Brasil.

| Item | Estimativa | Premissa |
| --- | ---: | --- |
| ECS/Fargate API + worker | **~US$ 10,86/mês** | API 1 vCPU/2 GB + worker 0,25 vCPU/0,5 GB por 176 h, preços públicos us-east-1. Economia ~US$ 34/mês versus mesmas tasks 24/7. |
| NAT Gateway | **US$ 32,85/mês + tráfego** | Um NAT por 730 h, a US$ 0,045/h. |
| ALB | **US$ 16,43/mês + LCU** | Um ALB por 730 h, a US$ 0,0225/h; LCUs são variáveis. |
| Subtotal conhecido | **~US$ 60,14/mês** | Não inclui RDS, storage/backups, logs, egress, NAT por GB, LCU ou outros serviços. |
| RDS | **Pendente** | Definir classe, storage, retenção e se a instância será parada fora do expediente. |

Se o Stage mantiver um NAT em us-east-1 em vez de dois NATs em São Paulo, o
custo fixo estimado cai de ~US$ 136 para ~US$ 32,85/mês, redução de ~US$ 103.
Essa comparação não inclui tráfego e custos de transferência entre regiões.

### Agenda de operação sugerida

- Agendar API e worker para escala zero fora da janela e retornar à capacidade prevista antes do expediente.
- Se o RDS for parado, iniciá-lo primeiro e aguardar readiness; iniciar API/worker depois. Ao desligar, parar aplicações antes do banco.
- Storage e backups do RDS continuam cobrados quando a instância está parada; confirmar limites e comportamento atuais na documentação AWS.
- Manter ALB e NAT custa por hora mesmo com tasks paradas. Removê-los pode reduzir custo, mas exige automação IaC para recriação e amplia o tempo de ativação.
- Stage não deve conter dados financeiros reais e precisa ser isolado por conta, rede, secrets e permissões. Definir alertas de orçamento.

### Quando usar o stage agendado

Use o stage econômico para validações funcionais e demonstrações no horário combinado. Para o ensaio de 50 req/s por 30 minutos, ligue e dimensione o stage antes do teste para representar a capacidade que se quer avaliar. Se o ensaio também pretende comprovar alta disponibilidade, a topologia de stage precisa reproduzir as características relevantes da produção; o cenário Single-AZ atual não comprova tolerância a falha de AZ.

O desafio anexado exige repositório público, documentação e testes, mas não exige manter uma implantação cloud disponível continuamente. Para apresentar a solução, Docker Compose local e CI podem demonstrar a implementação sem custo recorrente de ambiente cloud. A estimativa de produção deve ficar identificada como cenário futuro condicionado a requisitos e aprovação.

Jenkins está incluído no total apenas como hipótese de CD compartilhado. O desafio anexado não exige operar uma instalação dedicada de Jenkins. Se a organização já possuir uma instância compartilhada, contabilizar somente o custo incremental de agents e armazenamento; caso Jenkins não seja requisito da vaga/organização, removê-lo do cenário mínimo.

Referências operacionais: [ações programadas do ECS](https://docs.aws.amazon.com/AmazonECS/latest/developerguide/scheduled-action-create-policy.html), [parada temporária de instâncias RDS](https://docs.aws.amazon.com/AmazonRDS/latest/UserGuide/USER_StopInstance.html) e [cobrança de NAT Gateways](https://docs.aws.amazon.com/vpc/latest/userguide/nat-gateway-pricing.html).

### Recuperação regional opcional

O Stage já fica em `us-east-1`; isso **não** o transforma em DR. Uma falha regional afetará Stage e recursos de recuperação nessa região. Se os objetivos RPO/RTO exigirem uma réplica RDS cross-region, backups extras,
replicação de imagens e ensaio de failover, reservar **mais US$ 150–600/mês**
como faixa preliminar, além de compute ativado durante exercício/incidente.
Esse valor depende principalmente do tamanho/tipo do banco e do tráfego de
replicação; deve ser estimado separadamente no Calculator antes da aprovação.

**Leitura executiva:** o total combinado está **pendente de recálculo** após a mudança de região e agenda do Stage; a faixa antiga de US$ 1,22 mil–2,80 mil foi supersedida. Produção + Jenkins permanece preliminarmente em US$ 820–1.900/mês, sem Stage. A recuperação regional opcional exige nova estimativa. O limite inferior pressupõe baixo tráfego e
dimensionamento mínimo; não é prova de que o NFR de 50 req/s, o SLO de 99,9% ou
os RPO/RTO serão atendidos. Validar carga e disponibilidade antes de fixar o
orçamento.

## Componentes a estimar

| Componente | Premissa que precisa ser definida |
| --- | --- |
| ECS/Fargate — API | CPU/memória por task, mínimo de 2 tasks prod, autoscaling e horas ligadas. |
| ECS/Fargate — worker | CPU/memória, número mínimo de tasks e escala a partir de backlog/idade da outbox. |
| Jenkins CD | Compute/storage do controller persistente, agents efêmeros, backup e retenção de artefatos. Não requer cluster Kubernetes. |
| RDS PostgreSQL | Classe, storage, Multi-AZ, backups/PITR, conexões, stage e eventual recuperação regional. |
| ALB, VPC e NAT | Requisições, transferência, sub-redes privadas e estratégia de egress/NAT. |
| ECR | Armazenamento de imagens, retenção e replicação regional se aprovada. |
| S3 + CloudFront | Volume de assets, requests e egress; API financeira não deve ser cacheada. |
| Redis/ElastiCache | Incluir somente se rate limit compartilhado/cache JWKS exigir serviço distribuído em runtime. |
| CloudWatch/telemetria | Ingestão, retenção de logs/métricas/traces e alertas. Evitar logar payloads financeiros. |
| WAF e identidade | Confirmar AWS WAF ou fornecedor escolhido, plano/cotação e se IdP é serviço já contratado ou custo incremental. |
| Recuperação regional | RDS replica/PITR, imagens/configuração e compute ECS sob demanda em `us-east-1`, dimensionados pelo RPO/RTO aprovado. |
| Segurança de release | Jenkins agents para SBOM, scan de imagens e ZAP; SonarQube self-managed somente se aprovado, com banco/storage próprios. |

## Cenários a comparar

1. **Stage econômico:** horários de execução limitados quando permitido,
   capacity reduzida, sem dados reais; não usar para comprovar NFR de carga se
   não tiver sizing equivalente à produção.
2. **Produção inicial:** ECS/Fargate multi-AZ, RDS conforme disponibilidade
   aprovada, backups/PITR, logs com retenção acordada, Jenkins CD e alertas.
3. **Continuidade regional:** adicionar recursos de recuperação apenas após
   aprovar RPO/RTO e executar exercício de restauração/failover.

O ensaio de 50 req/s por 30 minutos deve registrar taxa, erros, p95/p99,
CPU/memória das tasks, conexões PostgreSQL, lag da outbox e custo observado.
Usar essa evidência para dimensionar Fargate e banco; não inferir capacidade de
um tamanho fixo de cluster.

## Processo para estimativa contratável

1. Fechar sizing e horas de stage/prod, retenção, tráfego e requisitos de HA/DR.
2. Inserir os mesmos parâmetros regionais no [AWS Pricing Calculator](https://calculator.aws/).
3. Registrar versão/data do cálculo, hipóteses, descontos, impostos/suporte
   excluídos e itens sob cotação.
4. Aprovar orçamento e alarmes de custo antes de provisionar; comparar custo
   previsto com consumo observado após o ensaio.

O baseline anterior multi-cloud EKS/GKE foi supersedido e não deve ser usado
para decisão de compra. Consulte a [ADR-0017](../adr/0017-operacao-de-producao-aws.md)
para o histórico e a [ADR-0019](../adr/0019-aws-ecs-e-jenkins-cd.md) para a
topologia vigente.

## Fontes e método

Valores de referência consultados em **2026-12-03**, on-demand, sem descontos
contratuais. A AWS cobra Fargate pela CPU, memória e armazenamento alocados; o
ECS em si não tem taxa adicional quando executado em Fargate. RDS calcula por
classe, horas, armazenamento e backups; implantação Multi-AZ cobra recursos do
primário e standby. NAT cobra horas provisionadas e GB processados. ALB cobra
horas mais LCUs. Use as páginas oficiais para atualizar as taxas e refazer a
estimativa antes da compra:

- [AWS Fargate pricing](https://aws.amazon.com/fargate/pricing/) e [Amazon ECS pricing](https://aws.amazon.com/ecs/pricing/).
- [Amazon RDS for PostgreSQL pricing](https://aws.amazon.com/rds/postgresql/pricing/) e [cobrança de instâncias Multi-AZ](https://docs.aws.amazon.com/AmazonRDS/latest/UserGuide/USER_OnDemandDBInstances.html).
- [Amazon VPC pricing — NAT Gateway](https://aws.amazon.com/vpc/pricing/) e [fórmula de cobrança de NAT](https://docs.aws.amazon.com/vpc/latest/userguide/nat-gateway-pricing.html).
- [Elastic Load Balancing pricing](https://aws.amazon.com/elasticloadbalancing/pricing/).
- [AWS Price List API e arquivos oficiais por região](https://docs.aws.amazon.com/awsaccountbilling/latest/aboutv2/using-the-aws-price-list-bulk-api-fetching-price-list-files-manually.html).
- [AWS Pricing Calculator](https://calculator.aws/).

As referências aproximadas de NAT são US$ 0,093 por gateway-hora em `sa-east-1` e US$ 0,045 por gateway-hora em `us-east-1`; cobrança por GB processado também varia por região. Os demais intervalos agregam sizing preliminar e margens
para storage/LCU/telemetria, não uma leitura de fatura real. Não são valores
garantidos nem compromisso financeiro.
