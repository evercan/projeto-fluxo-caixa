# Estimativa de custo de referência

## Estado da estimativa

A arquitetura vigente é AWS como único provedor, ECS/Fargate como execução
padrão e Jenkins para CD, conforme [ADR-0019](../adr/0019-aws-ecs-e-jenkins-cd.md).
Stage e produção usam `sa-east-1`, isolados por conta/rede; recuperação em
`us-east-1` só entra no orçamento quando RPO/RTO regionais forem confirmados.

## Resumo mensal de planejamento

Estimativa indicativa em USD/mês, usando AWS `sa-east-1`, 730 h/mês, Linux
On-Demand e baixo tráfego inicial. Stage e produção são ambientes separados,
sempre ligados. Produção usa 3 AZs e stage 2 AZs. O valor é para orçamento
preliminar, não cotação: sizing final, logs, egress, volume de banco e preço
regional precisam ser confirmados no [AWS Pricing Calculator](https://calculator.aws/).

| Ambiente | Faixa mensal estimada (USD) | O que inclui |
| --- | ---: | --- |
| Stage | **US$ 400–900** | ECS/Fargate menor, RDS PostgreSQL Single-AZ, 2 NAT Gateways, ALB, logs/monitoramento básicos e storage inicial. |
| Produção | **US$ 750–1.700** | ECS/Fargate com 2 tasks API e 1 worker, RDS PostgreSQL Multi-AZ, 3 NAT Gateways, ALB, Redis gerenciado, logs/monitoramento e storage inicial. |
| Jenkins CD (compartilhado) | **US$ 70–200** | Controller pequeno persistente, disco/backup e agents efêmeros de uso moderado. Não inclui SonarQube self-managed. |
| **Total AWS stage + produção + Jenkins** | **US$ 1.220–2.800/mês** | Sem recuperação regional contínua, impostos, suporte, WAF pago, tráfego alto ou compromisso Savings Plans. |

Para uma conversão apenas de referência, a **R$ 5,50/USD** esse total equivale
a aproximadamente **R$ 6.710–15.400/mês**. O câmbio é uma hipótese de
planejamento, não taxa comercial; substituir pela cotação financeira usada no
orçamento da empresa.

### Composição e principais premissas

| Item | Stage (USD/mês) | Produção (USD/mês) | Premissa usada |
| --- | ---: | ---: | --- |
| ECS/Fargate — API + worker | 80–180 | 160–350 | Stage: 1 task API (1 vCPU/2 GB) + worker (0,25 vCPU/0,5 GB). Prod: 2 tasks API (1 vCPU/2 GB cada) + worker (0,5 vCPU/1 GB); faixa contempla alguma escala. ECS não cobra taxa separada pelo control plane. |
| RDS PostgreSQL + storage/backups | 100–250 | 200–500 | Stage Single-AZ pequeno; prod Multi-AZ pequeno, 30–100 GB e retenção básica. Multi-AZ cobra primário e standby. |
| NAT Gateway + processamento | 136–180 | 204–300 | Stage 2 gateways; prod 3. A tarifa de referência em `sa-east-1` é cerca de US$ 0,093 por gateway-hora e US$ 0,093/GB processado; egress de internet pode ser adicional. |
| ALB + LCU | 25–60 | 30–80 | Um balanceador por ambiente, pouco tráfego; LCU varia com conexões/bytes/regras. |
| Redis/ElastiCache | 0–60 | 60–180 | Stage pode omitir se não precisar de estado compartilhado; produção inclui instância pequena para rate limit/JWKS. |
| Jenkins CD | — | 70–200 compartilhado | Controller persistente e agentes efêmeros. A faixa total considera uso baixo/moderado; agents adicionais elevam o custo. |
| Logs, métricas, artifacts, S3/CDN, ECR, KMS/secrets | 60–150 | 100–250 | Retenção inicial moderada, assets e imagens pequenos; WAF externo não incluso. |

O maior piso de custo é infraestrutura sempre ligada, não o processamento da
aplicação: três NAT Gateways de produção representam aproximadamente
**US$ 204/mês antes de processar qualquer GB**. Stage com dois gateways soma
aproximadamente **US$ 136/mês**. Endpoints VPC, menos AZs em stage ou desenho de
egress diferente podem reduzir esse valor, com trade-offs de disponibilidade e
rede. Cada GB processado pelo NAT adiciona cerca de US$ 0,093 em `sa-east-1`;
medir e habilitar endpoints para serviços AWS quando fizer sentido.

## Stage em horário comercial

Além do cenário sempre ligado, o stage pode operar somente durante o expediente. A estimativa abaixo usa uma hipótese simples de 8 horas por dia, 22 dias úteis por mês, em `America/Sao_Paulo`: 176 horas ativas em um mês de 730 horas, ou cerca de 24% do tempo.

| Item | Estimativa com agenda | Como foi calculada |
| --- | ---: | --- |
| ECS/Fargate do stage | **US$ 19–43/mês** | 24% do custo atual de US$ 80–180/mês. Economia indicativa de **US$ 61–137/mês** somente nesse item. |
| Stage completo | **aprox. US$ 340–760/mês**, antes da economia adicional de compute do RDS | Subtrai apenas a economia estimada de Fargate da faixa atual de US$ 400–900/mês. É uma projeção preliminar, não uma cotação. |
| AWS stage + produção + Jenkins | **aprox. US$ 1.160–2.660/mês**, antes da economia adicional de compute do RDS | Aplica apenas a economia estimada de Fargate à faixa combinada de US$ 1.220–2.800/mês. Produção e Jenkins permanecem ligados. |

Os valores da tabela não reduzem toda a conta na mesma proporção. Se o RDS do stage também for parado fora do expediente, há economia nas horas da instância; o valor precisa ser separado do custo de armazenamento e backups, que continuam sendo cobrados. A faixa atual do RDS agrupa esses componentes, portanto não há dados suficientes para fechar essa economia sem recalcular o cenário no AWS Pricing Calculator.

### Agenda de operação sugerida

- Agendar o ECS Service da API e o worker para escala zero após o expediente e retorno à capacidade necessária antes do início do expediente. O Application Auto Scaling do ECS aceita ações programadas e permite definir fuso horário.
- Se o RDS de stage for parado, iniciar primeiro o banco e aguardar readiness; depois iniciar API e worker. No encerramento, parar worker e API antes do banco.
- RDS mantém cobrança de armazenamento e backups enquanto está parado e reinicia automaticamente após até sete dias consecutivos parado. Uma agenda diária de parada/início evita depender desse limite; prever o tempo de inicialização antes de liberar o ambiente.
- Manter produção continuamente disponível. Um stage desligado fora do expediente não oferece disponibilidade nesses períodos.
- Os dois NAT Gateways do stage e o ALB continuam com seus custos por hora enquanto provisionados, mesmo com tasks paradas. Na estimativa atual, a parcela horária de NAT corresponde a cerca de US$ 136/mês; o processamento de dados varia com o tráfego. O ALB também mantém cobrança por hora/LCU. Remover esses recursos fora do expediente pode reduzir a parcela horária, mas exige recriação por automação/IaC e aumenta o tempo para disponibilizar o ambiente; comparar essa opção com endpoints VPC e outras alternativas de egress antes de adotá-la.
- Custos de armazenamento, snapshots/backups, imagens no ECR, assets no S3 e retenção de logs também podem continuar, conforme os recursos mantidos e o volume armazenado.

### Quando usar o stage agendado

Use o stage econômico para validações funcionais e demonstrações no horário combinado. Para o ensaio de 50 req/s por 30 minutos, ligue e dimensione o stage antes do teste para representar a capacidade que se quer avaliar. Se o ensaio também pretende comprovar alta disponibilidade, a topologia de stage precisa reproduzir as características relevantes da produção; o cenário Single-AZ atual não comprova tolerância a falha de AZ.

O desafio anexado exige repositório público, documentação e testes, mas não exige manter uma implantação cloud disponível continuamente. Para apresentar a solução, Docker Compose local e CI podem demonstrar a implementação sem custo recorrente de ambiente cloud. A estimativa de produção deve ficar identificada como cenário futuro condicionado a requisitos e aprovação.

Jenkins está incluído no total apenas como hipótese de CD compartilhado. O desafio anexado não exige operar uma instalação dedicada de Jenkins. Se a organização já possuir uma instância compartilhada, contabilizar somente o custo incremental de agents e armazenamento; caso Jenkins não seja requisito da vaga/organização, removê-lo do cenário mínimo.

Referências operacionais: [ações programadas do ECS](https://docs.aws.amazon.com/AmazonECS/latest/developerguide/scheduled-action-create-policy.html), [parada temporária de instâncias RDS](https://docs.aws.amazon.com/AmazonRDS/latest/UserGuide/USER_StopInstance.html) e [cobrança de NAT Gateways](https://docs.aws.amazon.com/vpc/latest/userguide/nat-gateway-pricing.html).

### Recuperação regional opcional

O cenário base acima não mantém a aplicação completa ligada em `us-east-1`.
Se os objetivos RPO/RTO exigirem uma réplica RDS cross-region, backups extras,
replicação de imagens e ensaio de failover, reservar **mais US$ 150–600/mês**
como faixa preliminar, além de compute ativado durante exercício/incidente.
Esse valor depende principalmente do tamanho/tipo do banco e do tráfego de
replicação; deve ser estimado separadamente no Calculator antes da aprovação.

**Leitura executiva:** planejar **US$ 1,22 mil–2,80 mil por mês** para os dois
ambientes AWS e CD, e **US$ 1,37 mil–3,40 mil por mês** se a recuperação
regional opcional for contratada. O limite inferior pressupõe baixo tráfego e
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

As faixas de NAT usam como referência pública de `sa-east-1` aproximadamente
US$ 0,093 por gateway-hora e US$ 0,093 por GB processado; a cobrança oficial é
por hora e por volume. Os demais intervalos agregam sizing preliminar e margens
para storage/LCU/telemetria, não uma leitura de fatura real. Não são valores
garantidos nem compromisso financeiro.
