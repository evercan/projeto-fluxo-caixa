# Estimativa de custo de referência

## Estado da estimativa

A arquitetura vigente é AWS como único provedor, ECS/Fargate como execução
padrão e GitHub Actions para CD, conforme [ADR-0019](../adr/0019-aws-ecs-e-github-actions.md).
Produção usa `sa-east-1` (São Paulo) e stage usa `us-east-1` (N. Virginia), isolados por conta/rede. Stage opera em duas AZs e pode ser agendado para horário comercial; a região de recuperação deve ser decidida separadamente, pois stage em Virginia não equivale a DR.

## Resumo mensal de planejamento

Todos os valores abaixo são **estimativas** em USD/mês, on-demand, antes de
impostos, suporte AWS e descontos. Para permitir orçamento, os itens sem
medição usam hipóteses explícitas de tráfego, retenção e capacidade. **Não são
preços contratados nem fatura.**

| Ambiente | Estimativa mensal | Hipótese principal |
| --- | ---: | --- |
| Stage — AWS em `us-east-1` | **~US$ 136** | Fargate e RDS 176 h/mês; NAT e ALB 730 h; 20 GB via NAT; logs e auxiliares US$ 25. |
| Produção — AWS em `sa-east-1` | **~US$ 895** | Fargate 3 tasks 730 h; RDS `db.m7g.large` Multi-AZ com 100 GB; 3 NATs e 100 GB processados; 2 nós Redis; WAF; logs e auxiliares US$ 45. |
| GitHub Actions compartilhado | **~US$ 35** | 5.000 minutos de runner Linux 2-core a US$ 0,006/minuto + US$ 5 de artifacts. |
| **Total estimado** | **~US$ 1.066/mês** | Stage + produção + CI/CD compartilhado. |

O total equivale a **~R$ 5.863/mês** usando câmbio de planejamento de
R$ 5,50/US$ sobre o total arredondado de US$ 1.066; é uma conversão para
orçamento, não cotação cambial. O tráfego de
saída regional está estimado em US$ 0 até o limite global de 100 GB/mês da AWS;
CDN tem provisão separada em logs/serviços auxiliares. Excesso de tráfego,
suporte AWS, impostos, transferência entre regiões e DR ficam fora do total e
podem aumentar a fatura.

O ensaio local autenticado executou 90.000 requisições em 30 minutos a 50 req/s.
P95/P99 foram 32,4/41,6 ms; não houve 5xx nem falhas de transporte, mas houve
23 respostas 429 porque o limite local estava em 3.000/min. Portanto o ensaio
falhou no critério de todas as respostas 2xx. A série local registrou PostgreSQL
em cerca de 33–40% de CPU durante o ensaio e 25–29 MiB de memória; esses números
ajudam a descartar saturação evidente nesse conjunto de dados, mas não podem ser
convertidos diretamente em vCPU/RAM de RDS. O arquivo não contém
métricas de conexões ativas, latência de query, IOPS nem lag da outbox.

### Composição e principais premissas

| Componente | Stage — `us-east-1` | Produção — `sa-east-1` | Premissa usada |
| --- | ---: | ---: | --- |
| ECS/Fargate — API e worker | **~US$ 19,55** | **~US$ 139,30** | Stage: 2 API (1 vCPU/2 GB) + 1 worker (0,25 vCPU/0,5 GB), 176 h. Prod: mesmas tasks, 730 h; preços regionais Linux/x86. |
| RDS PostgreSQL | **~US$ 7,93** | **~US$ 360,26** | Stage: `db.t4g.small`, Single-AZ, 176 h + 20 GB. Prod: `db.m7g.large`, Multi-AZ, 730 h + 100 GB e US$ 10 de reserva para backup adicional. |
| NAT Gateways | **~US$ 66** | **~US$ 213** | Stage: 2 gateways × 730 h + 20 GB processados. Prod: 3 gateways × 730 h + 100 GB processados. |
| ALB + LCU | **~US$ 17** | **~US$ 33** | Stage: ALB 730 h + média de 0,1 LCU. Prod: ALB 730 h + média de 1 LCU. |
| Redis/ElastiCache | **US$ 0** | **~US$ 89** | Stage sem Redis. Prod: 2 nós `cache.t4g.small` em AZs distintas, 730 h. |
| Logs, métricas, traces, S3/CDN, ECR, KMS e secrets | **~US$ 25** | **~US$ 45** | Stage: até 5 GB logs, 20 GB S3, 10 GB ECR, chaves/secrets e baixa entrega CDN. Prod: até 20 GB logs, 100 GB S3, 30 GB ECR, chaves/secrets e entrega CDN moderada. |
| AWS WAF | **US$ 0** | **~US$ 16** | Stage sem WAF. Prod: 1 ACL, 5 regras e 10 milhões de requests/mês. |
| IdP OIDC | **US$ 0 incremental** | **US$ 0 incremental** | Supõe IdP já contratado pela organização; custo de licença não está na conta AWS. |
| Egress de internet | **US$ 0 estimado** | **US$ 0 estimado** | Supõe consumo consolidado inferior a 100 GB/mês gratuitos na conta AWS. |
| GitHub Actions / CI/CD compartilhado | — | **~US$ 35** | 5.000 minutos Linux 2-core × US$ 0,006 + US$ 5 de artifacts; contado uma vez no total. |
| DR regional | **US$ 0 no baseline** | **US$ 0 no baseline** | Sem réplica ou capacidade de recuperação provisionada. |

O cálculo de Fargate segue as taxas regionais Linux/x86 por vCPU-hora e GB-hora.
Para RDS, a premissa de Stage é US$ 0,032/h para `db.t4g.small` e 20 GB gp3; em
produção, US$ 0,442/h para a implantação Multi-AZ de `db.m7g.large`, 100 GB gp3
com duplicação Multi-AZ e US$ 10 para eventual backup além da franquia. NAT usa
US$ 0,045/h e US$ 0,045/GB em Virginia; em São Paulo, US$ 0,093/h e US$ 0,093/GB.
Os números são preços públicos de referência arredondados para orçamento.

### Dimensionamento do RDS PostgreSQL

**Recomendação: RDS PostgreSQL no Stage e produção.** O código e os
testes usam PostgreSQL padrão, não há requisito demonstrado de escalabilidade
elástica do banco ou de leitura distribuída, e a carga existente não saturou o
PostgreSQL local. Para Stage, agendar também a parada do RDS fora do expediente
reduz horas de compute; storage e snapshots continuam cobrados. No cenário de
176 h e 20 GB, a referência de custo para `db.t4g.small` Single-AZ é ~US$ 7,93.
Esse tamanho é um ponto inicial para avaliação em Stage, não uma capacidade
aprovada para produção. A estimativa de produção usa `db.m7g.large` Multi-AZ
(2 vCPU, 8 GiB) e 100 GB provisionados como baseline conservador, sem alegar que
o teste local validou essa classe. Como a aplicação pode abrir até 10 conexões
PHP-FPM por task (duas tasks) mais a conexão do worker, dimensionar o limite
do banco para pelo menos
21 conexões da aplicação, além de administração e margem, e monitorar
`DatabaseConnections`.

Para produção, usar RDS Multi-AZ conforme a hipótese de `db.m7g.large` e 100 GB
incluída nesta estimativa. A classe, storage e retenção de backup/PITR precisam
ser confirmados no AWS Pricing Calculator após aprovar RPO/RTO.

### Dimensionamento do banco a partir da evidência

- Não repetir a carga por causa desta revisão. O teste existente já mostra
  latência baixa e PostgreSQL local sem saturação aparente para o dataset
  exercitado; o resultado geral continua **FAIL** por 23 respostas 429.
- Não aumentar o banco com base em CPU do host ou na amostra local. Antes de
  fechar tamanho de RDS, medir em Stage: conexões, CPU, memória livre,
  latência de leitura/escrita, IOPS/throughput, locks, consultas lentas e idade
  da outbox. O ensaio local não mediu esses indicadores de serviço gerenciado.
- O pool PHP-FPM configura `pm.max_children = 10`; com duas tasks API há até 20
  processos capazes de usar conexões, além do worker. Não há pool de conexões
  explícito na configuração Laravel. Configurar `max_connections` considerando
  concorrência, margem administrativa e limite da classe; considerar RDS Proxy
  apenas se métricas mostrarem churn/saturação de conexões, pois ele adiciona
  custo.
- Validar `EXPLAIN (ANALYZE, BUFFERS)` com volume representativo para as consultas
  de saldo, lançamentos e varredura da outbox. Os índices atuais existem, mas
  não há plano de execução registrado na evidência de carga.
- Ativar alarmes para `DatabaseConnections`, `CPUUtilization`,
  `FreeableMemory`, `FreeStorageSpace`, `ReadLatency` e `WriteLatency`.

Para produção, esta estimativa usa duas tasks API de 1 vCPU/2 GB, um worker de
0,25 vCPU/0,5 GB, RDS Multi-AZ, três NATs, ALB, dois nós Redis, WAF, retenção
de 35 dias para PITR e os volumes descritos na tabela. O componente de NAT está
estimado em ~US$ 213/mês, incluindo 100 GB processados. VPC endpoints e egress
acima da franquia gratuita não estão incluídos; não remover redundância de rede
sem revisar disponibilidade.

## Stage/Pré-produção em horário comercial na Virginia

O Stage está estimado em **~US$ 136/mês**, composto por Fargate (~US$ 19,55),
RDS PostgreSQL `db.t4g.small` (~US$ 7,93), dois NATs com 20 GB processados
(~US$ 66), ALB com média de 0,1 LCU (~US$ 17) e logs/serviços auxiliares
(~US$ 25). Redis e WAF não entram no Stage; IdP e egress ficam estimados em
US$ 0 sob as premissas da tabela.

Agendar API, worker e RDS em conjunto pode reduzir compute. RDS parado continua
cobrando storage e snapshots. NAT e ALB permanecem provisionados e
cobrando por hora enquanto não forem removidos. Stage deve usar dados sintéticos
ou anonimizados. O custo de tráfego acima do volume inicial pode aumentar a
fatura.

### Quando usar o stage agendado

Use o stage econômico em Virginia para validações funcionais e demonstrações. Ele não comprova latência brasileira nem tolerância a falha de AZ. O ensaio de 50 req/s por 30 minutos deve usar ambiente representativo em `sa-east-1`, incluindo topologia/sizing compatíveis com o requisito que se deseja medir.

O desafio anexado exige repositório público, documentação e testes, mas não exige manter uma implantação cloud disponível continuamente. Para apresentar a solução, Docker Compose local e CI podem demonstrar a implementação sem custo recorrente de ambiente cloud. A estimativa de produção deve ficar identificada como cenário futuro condicionado a requisitos e aprovação.

GitHub Actions está estimado em **~US$ 35/mês**: 5.000 minutos Linux 2-core a
US$ 0,006/minuto e US$ 5 de artifacts. O desafio anexado não exige controller
dedicado; quota incluída no plano da organização ou repositório público pode
reduzir esse valor.

Referências operacionais: [ações programadas do ECS](https://docs.aws.amazon.com/AmazonECS/latest/developerguide/scheduled-action-create-policy.html), [parada temporária de instâncias RDS](https://docs.aws.amazon.com/AmazonRDS/latest/UserGuide/USER_StopInstance.html) e [cobrança de NAT Gateways](https://docs.aws.amazon.com/vpc/latest/userguide/nat-gateway-pricing.html).

### Recuperação regional opcional

Recuperação regional não está incluída nos subtotais estimados. O Stage
em Virginia não é DR. Qualquer réplica, backup cross-region, compute de
contingência ou exercício de failover deve ser orçado como mudança separada.

## Limites da estimativa

1. **Stage econômico:** horários de execução limitados quando permitido,
   capacidade reduzida e sem dados reais. O ensaio local não comprova NFR de
   banco gerenciado nem sizing de produção.
2. **Produção inicial:** ECS/Fargate multi-AZ, banco conforme disponibilidade
   aprovada, backups/PITR, logs com retenção acordada, GitHub Actions e alertas.
   Produção está estimada em ~US$ 895/mês nas hipóteses desta página.
3. **Continuidade regional:** adicionar recursos de recuperação apenas após
   aprovar RPO/RTO e executar exercício de restauração/failover.

O ensaio de 50 req/s por 30 minutos deve registrar taxa, erros, p95/p99,
CPU/memória das tasks, conexões PostgreSQL, lag da outbox e custo observado.
Usar essa evidência para dimensionar Fargate e banco; não inferir capacidade de
um tamanho fixo de cluster.

## Controle de custos

1. Fechar sizing e horas de stage/prod, retenção, tráfego e requisitos de HA/DR.
2. Inserir os mesmos parâmetros regionais no [AWS Pricing Calculator](https://calculator.aws/).
3. Registrar versão/data do cálculo, hipóteses, descontos, impostos/suporte
   excluídos e itens sob cotação.
4. Aprovar orçamento e alarmes de custo antes de provisionar; comparar custo
   previsto com consumo observado após o ensaio.

O cenário multi-cloud/Kubernetes não faz parte da arquitetura vigente. Os totais
estimados desta página cobrem os componentes e premissas indicados nas tabelas;
consumo acima desses volumes e mudanças de sizing alteram a fatura. Consulte a
[ADR-0017](../adr/0017-operacao-de-producao-aws.md) para o histórico e a
[ADR-0019](../adr/0019-aws-ecs-e-github-actions.md) para a topologia vigente.

## Fontes e método

Valores consultados em **2026-12-04**, on-demand, sem descontos
contratuais. Fargate foi estimado com taxas Linux/x86 publicadas para
`us-east-1` (CPU US$ 0,000011244/vCPU-s e memória US$ 0,000001235/GB-s) e
preços regionais da lista pública AWS para `sa-east-1`; 20 GB de armazenamento
efêmero estão incluídos. RDS, NAT, ALB, Redis e demais itens usam tarifas
públicas de referência e hipóteses de consumo explícitas.
A AWS cobra Fargate pela CPU, memória e armazenamento alocados; o
ECS em si não tem taxa adicional quando executado em Fargate. RDS calcula por
classe, horas, armazenamento e backups; implantação Multi-AZ cobra recursos do
primário e standby. NAT cobra horas provisionadas e GB processados. ALB cobra
horas mais LCUs. Use as páginas oficiais para atualizar as taxas e refazer a
estimativa antes da compra:

- [AWS Fargate pricing](https://aws.amazon.com/fargate/pricing/) e [Amazon ECS pricing](https://aws.amazon.com/ecs/pricing/).
- [Amazon RDS for PostgreSQL pricing](https://aws.amazon.com/rds/postgresql/pricing/) e [cobrança de instâncias Multi-AZ](https://docs.aws.amazon.com/AmazonRDS/latest/UserGuide/USER_OnDemandDBInstances.html).
- [Amazon ElastiCache pricing](https://aws.amazon.com/elasticache/pricing/), [AWS WAF pricing](https://aws.amazon.com/waf/pricing/) e [GitHub Actions runner pricing](https://docs.github.com/en/billing/reference/actions-runner-pricing).
- [Amazon VPC pricing — NAT Gateway](https://aws.amazon.com/vpc/pricing/) e [fórmula de cobrança de NAT](https://docs.aws.amazon.com/vpc/latest/userguide/nat-gateway-pricing.html).
- [Elastic Load Balancing pricing](https://aws.amazon.com/elasticloadbalancing/pricing/).
- [AWS Price List API e arquivos oficiais por região](https://docs.aws.amazon.com/awsaccountbilling/latest/aboutv2/using-the-aws-price-list-bulk-api-fetching-price-list-files-manually.html).
- [AWS Pricing Calculator](https://calculator.aws/).

As tarifas estimadas de NAT são US$ 0,093 por gateway-hora e por GB em
`sa-east-1`, e US$ 0,045 por gateway-hora e por GB em `us-east-1`. Os custos de
telemetria, artifacts e CDN usam as quantidades assumidas na tabela; não são
uma leitura de fatura nem compromisso financeiro.
