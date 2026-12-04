# Estimativa de custo de referência

## Estado da estimativa

A arquitetura vigente é AWS como único provedor, ECS/Fargate como execução
padrão e GitHub Actions para CD, conforme [ADR-0019](../adr/0019-aws-ecs-e-github-actions.md).
Produção usa `sa-east-1` (São Paulo) e stage usa `us-east-1` (N. Virginia), isolados por conta/rede. Stage opera em duas AZs e pode ser agendado para horário comercial; a região de recuperação deve ser decidida separadamente, pois stage em Virginia não equivale a DR.

## Resumo mensal de planejamento

Todos os valores abaixo são **estimativas** em USD, on-demand, antes de impostos
e descontos. Os subtotais incluem somente itens com quantidade, região e horas
definidas; “a calcular” identifica custos para os quais ainda faltam premissas.
**Não são preços contratados, fatura ou total completo da solução.**

| Ambiente | Subtotal quantificado | Componentes ainda sem valor | Total mensal |
| --- | ---: | --- | ---: |
| Stage — RDS PostgreSQL | **~US$ 93,18 quantificados** | ALB/LCU, processamento NAT, logs, storage de aplicação, observabilidade e CI/CD | **Total a calcular** |
| Produção em `sa-east-1` | **~US$ 203,67 quantificados** (tarifa horária dos 3 NAT Gateways) | Fargate, RDS Multi-AZ, ALB/LCU, tráfego NAT, Redis, logs, storage, observabilidade, backup/PITR e CI/CD | **Total a calcular** |
| GitHub Actions | **A calcular** | Plano/uso de runners e armazenamento não definidos | **A calcular** |
| **Projeto completo** | — | Componentes acima pendentes | **A calcular** |

O subtotal Stage de US$ 93,18 soma Fargate (US$ 19,55), RDS PostgreSQL
Single-AZ (estimativa de US$ 7,93) e tarifa horária dos dois NAT Gateways
(US$ 65,70). Não inclui ALB, dados processados pelo NAT, logs, storage da
aplicação ou outros itens listados como pendentes.

O ensaio local autenticado executou 90.000 requisições em 30 minutos a 50 req/s.
P95/P99 foram 32,4/41,6 ms; não houve 5xx nem falhas de transporte, mas houve
23 respostas 429 porque o limite local estava em 3.000/min. Portanto o ensaio
falhou no critério de todas as respostas 2xx. A série local registrou PostgreSQL
em cerca de 33–40% de CPU durante o ensaio e 25–29 MiB de memória; esses números
ajudam a descartar saturação evidente nesse conjunto de dados, mas não podem ser
convertidos diretamente em vCPU/RAM de RDS. O arquivo não contém
métricas de conexões ativas, latência de query, IOPS nem lag da outbox.

### Composição e principais premissas

| Componente | Stage — `us-east-1` | Produção — `sa-east-1` | Base do cálculo / dado pendente |
| --- | ---: | ---: | --- |
| ECS/Fargate — API e worker | **~US$ 19,55** | **A calcular** | Stage: 2 API de 1 vCPU/2 GB + 1 worker de 0,25 vCPU/0,5 GB, Linux/x86, 176 h. Produção: sizing e horas em `sa-east-1` pendentes. |
| RDS PostgreSQL | **~US$ 7,93** | **A calcular** | Stage: `db.t4g.small`, Single-AZ, 176 h + 20 GB gp3/mês. Produção: classe, Multi-AZ, storage e retenção/PITR a definir. |
| NAT Gateways — tarifa horária | **~US$ 65,70** | **~US$ 203,67** | Stage: 2 × US$ 0,045/h × 730 h. Produção: 3 × US$ 0,093/h × 730 h. Processamento por GB e transferência não incluídos. |
| ALB + LCU | **A calcular** | **A calcular** | Faltam horas efetivas, conexões, bytes, regras e tráfego por ambiente. |
| Redis/ElastiCache | **US$ 0 estimados no baseline** | **A calcular** | Redis não foi incluído no desenho atual de Stage. Produção requer validar necessidade de serviço compartilhado e sizing. |
| Logs, métricas, traces, S3/CDN, ECR, KMS e secrets | **A calcular** | **A calcular** | Faltam ingestão, retenção, volume de artefatos, requests e transferências. |
| GitHub Actions / CI/CD | **A calcular** | **A calcular** | Faltam plano aplicável, minutos/uso de runners e retenção de artefatos; não há controller dedicado incluído no baseline. |
| WAF e IdP | **A calcular** | **A calcular** | Fornecedor, plano e volume ainda não definidos; WAF é opcional no desenho. |
| DR regional | **Fora do subtotal** | **Fora do subtotal** | A região secundária, RPO/RTO e recursos de réplica/recuperação não foram aprovados. |

O custo estimado de Fargate usa as taxas Linux/x86 publicadas para `us-east-1`
e mantém 20 GB de armazenamento efêmero incluído. A estimativa RDS considera
US$ 0,032 por hora de `db.t4g.small` e aproximadamente US$ 0,115 por GB-mês de
gp3. A tarifa horária de NAT considerada é US$ 0,045 por gateway em `us-east-1`
e US$ 0,093 em `sa-east-1`. São taxas de referência, não propostas comerciais;
validar região, modalidade e premissas no AWS Pricing Calculator.

### Dimensionamento do RDS PostgreSQL

**Recomendação: RDS PostgreSQL no Stage e produção.** O código e os
testes usam PostgreSQL padrão, não há requisito demonstrado de escalabilidade
elástica do banco ou de leitura distribuída, e a carga existente não saturou o
PostgreSQL local. Para Stage, agendar também a parada do RDS fora do expediente
reduz horas de compute; storage e snapshots continuam cobrados. No cenário de
176 h e 20 GB, a referência de custo para `db.t4g.small` Single-AZ é ~US$ 7,93.
Esse tamanho é um ponto inicial para avaliação em Stage, não uma capacidade
aprovada para produção. Como a aplicação pode abrir até 10 conexões PHP-FPM por
task (duas
tasks) mais a conexão do worker, dimensionar o limite do banco para pelo menos
21 conexões da aplicação, além de administração e margem, e monitorar
`DatabaseConnections`.

Para produção, usar RDS Multi-AZ somente após aprovar classe, storage, retenção
de backup/PITR e RPO/RTO. O preço de produção permanece a calcular com essas
premissas no AWS Pricing Calculator.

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

Para produção, dimensionar duas tasks API de 1 vCPU/2 GB como hipótese inicial,
worker de 0,25 vCPU/0,5 GB, RDS Multi-AZ, três NATs, ALB, Redis, retenção de
35 dias para PITR e tráfego real. O subtotal de NAT está estimado em US$ 203,67/mês
antes de tráfego. Calcular os itens pendentes no AWS Pricing Calculator.
Reavaliar VPC endpoints com o desenho de egress; não remover redundância de
rede sem revisar disponibilidade.

## Stage/Pré-produção em horário comercial na Virginia

O custo estimado de compute Fargate é **~US$ 19,55/mês** para duas tasks de
API (1 vCPU/2 GB cada) e uma task worker (0,25 vCPU/0,5 GB), por 176 horas. O
valor considera taxas de `us-east-1` e as horas descritas. RDS PostgreSQL
`db.t4g.small` Single-AZ está estimado em ~US$ 7,93/mês para 176 h e 20 GB.
Somados os dois NATs (~US$ 65,70), os itens quantificados totalizam ~US$ 93,18.
ALB/LCU, processamento NAT, logs, storage da aplicação, observabilidade e CI/CD
ficam pendentes; por isso o total mensal do Stage ainda está a calcular.

Agendar API, worker e RDS em conjunto pode reduzir compute. RDS parado continua
cobrando storage e snapshots. NAT e ALB permanecem provisionados e
cobrando por hora enquanto não forem removidos. Stage deve usar dados sintéticos
ou anonimizados. O custo de tráfego acima do volume inicial pode aumentar a
fatura.

### Quando usar o stage agendado

Use o stage econômico em Virginia para validações funcionais e demonstrações. Ele não comprova latência brasileira nem tolerância a falha de AZ. O ensaio de 50 req/s por 30 minutos deve usar ambiente representativo em `sa-east-1`, incluindo topologia/sizing compatíveis com o requisito que se deseja medir.

O desafio anexado exige repositório público, documentação e testes, mas não exige manter uma implantação cloud disponível continuamente. Para apresentar a solução, Docker Compose local e CI podem demonstrar a implementação sem custo recorrente de ambiente cloud. A estimativa de produção deve ficar identificada como cenário futuro condicionado a requisitos e aprovação.

O custo de GitHub Actions não está estimado porque plano, uso de runners e
retenção de artefatos não foram definidos. O desafio anexado não exige
operar uma instalação dedicada. Se a organização já possuir uma instância
compartilhada, contabilizar somente o custo incremental de agents e
armazenamento; caso contrário, deixar fora do cenário mínimo.

Referências operacionais: [ações programadas do ECS](https://docs.aws.amazon.com/AmazonECS/latest/developerguide/scheduled-action-create-policy.html), [parada temporária de instâncias RDS](https://docs.aws.amazon.com/AmazonRDS/latest/UserGuide/USER_StopInstance.html) e [cobrança de NAT Gateways](https://docs.aws.amazon.com/vpc/latest/userguide/nat-gateway-pricing.html).

### Recuperação regional opcional

Recuperação regional não está incluída nos subtotais estimados. O Stage
em Virginia não é DR. Qualquer réplica, backup cross-region, compute de
contingência ou exercício de failover deve ser orçado como mudança separada.

## Itens ainda sem custo calculado

| Componente | Premissa que precisa ser definida |
| --- | --- |
| ECS/Fargate — API | CPU/memória por task, mínimo de 2 tasks prod, autoscaling e horas ligadas. |
| ECS/Fargate — worker | CPU/memória, número mínimo de tasks e escala a partir de backlog/idade da outbox. |
| GitHub Actions | Compute/storage do controller persistente, agents efêmeros, backup e retenção de artefatos. Não requer cluster Kubernetes. |
| RDS PostgreSQL | Classe, storage, Multi-AZ, backups/PITR, conexões, horas de Stage e eventual recuperação regional. |
| ALB, VPC e NAT | Requisições, transferência, sub-redes privadas e estratégia de egress/NAT. |
| ECR | Armazenamento de imagens, retenção e replicação regional se aprovada. |
| S3 + CloudFront | Volume de assets, requests e egress; API financeira não deve ser cacheada. |
| Redis/ElastiCache | Incluir somente se rate limit compartilhado/cache JWKS exigir serviço distribuído em runtime. |
| CloudWatch/telemetria | Ingestão, retenção de logs/métricas/traces e alertas. Evitar logar payloads financeiros. |
| WAF e identidade | Confirmar AWS WAF ou fornecedor escolhido, plano/cotação e se IdP é serviço já contratado ou custo incremental. |
| Recuperação regional | RDS replica/PITR, imagens/configuração e compute ECS sob demanda em `us-east-1`, dimensionados pelo RPO/RTO aprovado. |
| Segurança de release | GitHub Actions agents para SBOM, scan de imagens e ZAP; SonarQube self-managed somente se aprovado, com banco/storage próprios. |

## Limites da estimativa

1. **Stage econômico:** horários de execução limitados quando permitido,
   capacidade reduzida e sem dados reais. O ensaio local não comprova NFR de
   banco gerenciado nem sizing de produção.
2. **Produção inicial:** ECS/Fargate multi-AZ, banco conforme disponibilidade
   aprovada, backups/PITR, logs com retenção acordada, GitHub Actions e alertas.
   O custo total de produção permanece a calcular.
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

O baseline anterior multi-cloud Kubernetes/múltiplos provedores foi supersedido. Os custos desta revisão são parciais até que o AWS Pricing Calculator contenha sizing, horas, tráfego, storage e retenção aprovados. Consulte a [ADR-0017](../adr/0017-operacao-de-producao-aws.md)
para o histórico e a [ADR-0019](../adr/0019-aws-ecs-e-github-actions.md) para a
topologia vigente.

## Fontes e método

Valores consultados em **2026-12-04**, on-demand, sem descontos
contratuais. Fargate foi estimado com as taxas Linux/x86 publicadas para
`us-east-1` (CPU US$ 0,000011244/vCPU-s e memória US$ 0,000001235/GB-s), com
20 GB de armazenamento efêmero incluído. RDS e NAT usam taxas públicas de
referência, ainda sujeitas a confirmação no calculator para o cenário final.
A AWS cobra Fargate pela CPU, memória e armazenamento alocados; o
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

As referências de cálculo de NAT usadas são US$ 0,093 por gateway-hora em `sa-east-1` e US$ 0,045 por gateway-hora em `us-east-1`; cobrança por GB processado também varia por região. Os demais intervalos agregam sizing preliminar e margens
para storage/LCU/telemetria, não uma leitura de fatura real. Não são valores
garantidos nem compromisso financeiro.
