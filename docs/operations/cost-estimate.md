# Estimativa de custo de referência

## Estado da estimativa

A arquitetura vigente é AWS como único provedor, ECS/Fargate como execução
padrão e GitHub Actions para CD, conforme [ADR-0019](../adr/0019-aws-ecs-e-github-actions.md).
Produção usa `sa-east-1` (São Paulo) e stage usa `us-east-1` (N. Virginia), isolados por conta/rede. Stage opera em duas AZs e pode ser agendado para horário comercial; a região de recuperação deve ser decidida separadamente, pois stage em Virginia não equivale a DR.

## Revisão após evidência de carga

Os totais anteriores (produção US$ 1.050, Stage US$ 525 e GitHub Actions
US$ 120) não são uma estimativa fechada validada: faltam classes, volume de
storage, retenção, tráfego e cálculo regional reproduzível. Os valores abaixo
substituem o total de US$ 1.575 como referência de planejamento; não representam
fatura nem cotação. Produção permanece sem total até aprovar sizing e HA.

O ensaio local autenticado executou 90.000 requisições em 30 minutos a 50 req/s.
P95/P99 foram 32,4/41,6 ms; não houve 5xx nem falhas de transporte, mas houve
23 respostas 429 porque o limite local estava em 3.000/min. Portanto o ensaio
falhou no critério de todas as respostas 2xx. A série local registrou PostgreSQL
em cerca de 33–40% de CPU durante o ensaio e 25–29 MiB de memória; esses números
ajudam a descartar saturação evidente nesse conjunto de dados, mas não podem ser
convertidos diretamente em vCPU/RAM de RDS ou Aurora. O arquivo não contém
métricas de conexões ativas, latência de query, IOPS nem lag da outbox.

### Custos identificáveis com as premissas atuais

| Item Stage | Cálculo mensal de referência | Status |
| --- | ---: | --- |
| ECS/Fargate: 2 API (1 vCPU/2 GB cada) + 1 worker (0,25 vCPU/0,5 GB), Linux/x86, 176 h | **US$ 19,55** | Recalculado pelas taxas publicadas para `us-east-1`; exclui tráfego, ALB, logs e eventuais adicionais de armazenamento. |
| RDS PostgreSQL `db.t4g.small`, Single-AZ | **~US$ 7,93** com 176 h de compute + 20 GB de storage por mês | Comparação indicativa: compute a US$ 0,032/h (~US$ 5,63) e storage gp3 a ~US$ 0,115/GB-mês (~US$ 2,30). Confirmar no Calculator; sem tráfego, backup extra ou impostos. |
| Aurora PostgreSQL Serverless v2, Standard | **US$ 10,56 de compute** a 0,5 ACU por 176 h + ~US$ 2 de storage para 20 GB; I/O à parte | Alternativa mais elástica, mas estimada em pelo menos ~US$ 12,56 no período ativo, antes de I/O e picos. A tarifa de compute é US$ 0,12/ACU-h em `us-east-1`. |
| 2 NAT Gateways | US$ 66 (premissa antiga) | Revalidar tarifa atual e tráfego no Pricing Calculator; gateways continuam cobrando quando tasks estão desligadas. |
| ALB + LCU | US$ 30 (premissa antiga) | Revalidar tráfego e LCU no Pricing Calculator. |
| Logs/storage/serviços auxiliares | US$ 119 (premissa agregada) | Não decomposto; precisa de retenção e volumes para confirmar. |

Com as premissas antigas de NAT, ALB e serviços auxiliares, o subtotal conhecido
de Stage antes do banco é **US$ 234,55** (Fargate + NAT + ALB + serviços
auxiliares). Com as referências acima, o subtotal seria aproximadamente **US$
242,48 com RDS** ou **US$ 247,11 com Aurora**. A diferença favorece RDS em
cerca de US$ 4,63/mês sob essas horas/volumes. Esses totais ainda carregam os
US$ 66 de NAT, US$ 30 de ALB e US$ 119 de serviços auxiliares não revalidados;
logo, não são uma cotação final. Os US$ 150 anteriormente atribuídos ao RDS não têm
composição que os sustente e foram retirados como preço validado.

### PostgreSQL gerenciado ou Aurora

**Recomendação atual: manter RDS PostgreSQL no Stage e produção.** O código e os
testes usam PostgreSQL padrão, não há requisito demonstrado de escalabilidade
elástica do banco ou de leitura distribuída, e a carga existente não saturou o
PostgreSQL local. Para Stage, agendar também a parada do RDS fora do expediente
é uma forma simples de reduzir horas de compute; storage e snapshots continuam
cobrados. No cenário de 176 h e 20 GB, RDS `db.t4g.small` fica em torno de
US$ 7,93, comparado a pelo menos US$ 12,56 para Aurora Serverless v2 (0,5 ACU,
176 h e 20 GB), sem I/O. A economia indicativa do RDS é ~US$ 4,63/mês; por isso
Aurora não se justifica por preço no Stage atual. Aurora só deve ser reconsiderado
se auto-pause reduzir significativamente as horas efetivas ou se autoscaling/HA
resolverem requisito demonstrado que RDS não atenda. Como a aplicação pode abrir até 10 conexões PHP-FPM por task (duas
tasks) mais a conexão do worker, dimensionar o limite do banco para pelo menos
21 conexões da aplicação, além de administração e margem, e monitorar
`DatabaseConnections`.

Aurora Serverless v2 merece cotação se o Stage passar longos períodos sem uso
ou se a demanda do banco variar bastante. Com mínimo de 0,5 ACU e auto-pause
suportado pela versão/região escolhida, pode deixar de cobrar compute durante a
pausa; em 176 horas ativas, o mínimo de compute estimado é US$ 10,56, antes de
storage, I/O e picos. Se ficar ativo 730 h, o mínimo de compute seria US$ 43,80
antes desses itens. O valor de 0,5 ACU corresponde aproximadamente a 1 GiB de
memória. Para Stage agendado, RDS interrompido fora do horário tende a ser mais
simples e mais barato sob a hipótese de 176 h; Aurora não é adotado. Para produção,
Multi-AZ e RPO/RTO continuam requisitos a decidir; Aurora não é automaticamente
mais econômico que RDS Multi-AZ.

### Dimensionamento do banco a partir da evidência

- Não repetir a carga por causa desta revisão. O teste existente já mostra
  latência baixa e PostgreSQL local sem saturação aparente para o dataset
  exercitado; o resultado geral continua **FAIL** por 23 respostas 429.
- Não aumentar o banco com base em CPU do host ou na amostra local. Antes de
  fechar tamanho de RDS/Aurora, medir em Stage: conexões, CPU, memória livre,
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
  `FreeableMemory`, `FreeStorageSpace`, `ReadLatency` e `WriteLatency`; em
  Aurora, acompanhar também `ServerlessDatabaseCapacity` e
  eventos de auto-pause/resume.

### Composição de produção pendente

Os valores detalhados antigos por componente foram retirados da estimativa
validada: não havia classes/volumes que reproduzissem os valores de RDS e
Fargate. Para produção, contabilizar duas tasks API de 1 vCPU/2 GB como piso
proposto, worker de 0,25 vCPU/0,5 GB como hipótese inicial, horas ligadas,
autoscaling, RDS Multi-AZ ou Aurora, três NATs (topologia atual proposta), ALB,
Redis, armazenamento, retenção de 35 dias para PITR e tráfego real. Os valores
devem sair do AWS Pricing Calculator por região antes de manter um total mensal.
Três NAT Gateways em São Paulo têm parcela horária relevante mesmo sem tráfego;
reavaliar a necessidade de um NAT por AZ e VPC endpoints com o desenho de
egress. Não remover redundância de rede de produção sem revisar disponibilidade.

## Stage/Pré-produção em horário comercial na Virginia

O custo de compute Fargate recalculado é **US$ 19,55/mês** para duas tasks de
API (1 vCPU/2 GB cada) e uma task worker (0,25 vCPU/0,5 GB), por 176 horas. O
valor anterior de US$ 160 foi removido porque não corresponde às taxas e horas
descritas. Para o banco, a comparação indicativa é RDS PostgreSQL `db.t4g.small`
Single-AZ por ~US$ 7,93 (176 h e 20 GB) versus Aurora Serverless v2 por pelo
menos ~US$ 12,56 (0,5 ACU, 176 h e 20 GB, sem I/O). RDS permanece recomendado;
confirmar as duas opções no AWS Pricing Calculator antes de aprovar orçamento.

Agendar API, worker e RDS em conjunto pode reduzir compute. RDS parado continua
cobrando storage e snapshots; Aurora Serverless v2 pode pausar compute se a
versão e região suportarem auto-pause. NAT e ALB permanecem provisionados e
cobrando por hora enquanto não forem removidos. Stage deve usar dados sintéticos
ou anonimizados. O custo de tráfego acima do volume inicial pode aumentar a
fatura.

### Quando usar o stage agendado

Use o stage econômico em Virginia para validações funcionais e demonstrações. Ele não comprova latência brasileira nem tolerância a falha de AZ. O ensaio de 50 req/s por 30 minutos deve usar ambiente representativo em `sa-east-1`, incluindo topologia/sizing compatíveis com o requisito que se deseja medir.

O desafio anexado exige repositório público, documentação e testes, mas não exige manter uma implantação cloud disponível continuamente. Para apresentar a solução, Docker Compose local e CI podem demonstrar a implementação sem custo recorrente de ambiente cloud. A estimativa de produção deve ficar identificada como cenário futuro condicionado a requisitos e aprovação.

O valor anterior de GitHub Actions (US$ 120/mês) era uma hipótese de CD
compartilhado e não integra os subtotais revisados. O desafio anexado não exige
operar uma instalação dedicada. Se a organização já possuir uma instância
compartilhada, contabilizar somente o custo incremental de agents e
armazenamento; caso contrário, deixar fora do cenário mínimo.

Referências operacionais: [ações programadas do ECS](https://docs.aws.amazon.com/AmazonECS/latest/developerguide/scheduled-action-create-policy.html), [parada temporária de instâncias RDS](https://docs.aws.amazon.com/AmazonRDS/latest/UserGuide/USER_StopInstance.html) e [cobrança de NAT Gateways](https://docs.aws.amazon.com/vpc/latest/userguide/nat-gateway-pricing.html).

### Recuperação regional opcional

Recuperação regional não está incluída em um total mensal validado. O Stage
em Virginia não é DR. Qualquer réplica, backup cross-region, compute de
contingência ou exercício de failover deve ser orçado como mudança separada.

## Itens ainda sem custo calculado

| Componente | Premissa que precisa ser definida |
| --- | --- |
| ECS/Fargate — API | CPU/memória por task, mínimo de 2 tasks prod, autoscaling e horas ligadas. |
| ECS/Fargate — worker | CPU/memória, número mínimo de tasks e escala a partir de backlog/idade da outbox. |
| GitHub Actions | Compute/storage do controller persistente, agents efêmeros, backup e retenção de artefatos. Não requer cluster Kubernetes. |
| RDS PostgreSQL ou Aurora | Classe/ACUs, storage, Multi-AZ, backups/PITR, conexões, horas de stage e eventual recuperação regional. |
| ALB, VPC e NAT | Requisições, transferência, sub-redes privadas e estratégia de egress/NAT. |
| ECR | Armazenamento de imagens, retenção e replicação regional se aprovada. |
| S3 + CloudFront | Volume de assets, requests e egress; API financeira não deve ser cacheada. |
| Redis/ElastiCache | Incluir somente se rate limit compartilhado/cache JWKS exigir serviço distribuído em runtime. |
| CloudWatch/telemetria | Ingestão, retenção de logs/métricas/traces e alertas. Evitar logar payloads financeiros. |
| WAF e identidade | Confirmar AWS WAF ou fornecedor escolhido, plano/cotação e se IdP é serviço já contratado ou custo incremental. |
| Recuperação regional | RDS replica/PITR, imagens/configuração e compute ECS sob demanda em `us-east-1`, dimensionados pelo RPO/RTO aprovado. |
| Segurança de release | GitHub Actions agents para SBOM, scan de imagens e ZAP; SonarQube self-managed somente se aprovado, com banco/storage próprios. |

## Limites da estimativa revisada

1. **Stage econômico:** horários de execução limitados quando permitido,
   capacidade reduzida e sem dados reais. O ensaio local não comprova NFR de
   banco gerenciado nem sizing de produção.
2. **Produção inicial:** ECS/Fargate multi-AZ, banco conforme disponibilidade
   aprovada, backups/PITR, logs com retenção acordada, GitHub Actions e alertas.
   O total anterior de US$ 1.050 permanece não validado.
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
contratuais. Fargate foi calculado com as taxas Linux/x86 publicadas para
`us-east-1` (CPU US$ 0,000011244/vCPU-s e memória US$ 0,000001235/GB-s), com
20 GB de armazenamento efêmero incluído. Aurora Serverless v2 foi calculado com
US$ 0,12/ACU-h para Aurora Standard em `us-east-1`; o RDS foi deixado pendente
do calculator oficial porque a classe/tamanho/storage ainda precisam ser
confirmados. A AWS cobra Fargate pela CPU, memória e armazenamento alocados; o
ECS em si não tem taxa adicional quando executado em Fargate. RDS calcula por
classe, horas, armazenamento e backups; implantação Multi-AZ cobra recursos do
primário e standby. NAT cobra horas provisionadas e GB processados. ALB cobra
horas mais LCUs. Use as páginas oficiais para atualizar as taxas e refazer a
estimativa antes da compra:

- [AWS Fargate pricing](https://aws.amazon.com/fargate/pricing/) e [Amazon ECS pricing](https://aws.amazon.com/ecs/pricing/).
- [Amazon RDS for PostgreSQL pricing](https://aws.amazon.com/rds/postgresql/pricing/) e [cobrança de instâncias Multi-AZ](https://docs.aws.amazon.com/AmazonRDS/latest/UserGuide/USER_OnDemandDBInstances.html).
- [Amazon Aurora pricing](https://aws.amazon.com/rds/aurora/pricing/) e [auto-pause do Aurora Serverless v2](https://docs.aws.amazon.com/AmazonRDS/latest/AuroraUserGuide/aurora-serverless-v2-auto-pause.html).
- [Amazon VPC pricing — NAT Gateway](https://aws.amazon.com/vpc/pricing/) e [fórmula de cobrança de NAT](https://docs.aws.amazon.com/vpc/latest/userguide/nat-gateway-pricing.html).
- [Elastic Load Balancing pricing](https://aws.amazon.com/elasticloadbalancing/pricing/).
- [AWS Price List API e arquivos oficiais por região](https://docs.aws.amazon.com/awsaccountbilling/latest/aboutv2/using-the-aws-price-list-bulk-api-fetching-price-list-files-manually.html).
- [AWS Pricing Calculator](https://calculator.aws/).

As referências de cálculo de NAT usadas são US$ 0,093 por gateway-hora em `sa-east-1` e US$ 0,045 por gateway-hora em `us-east-1`; cobrança por GB processado também varia por região. Os demais intervalos agregam sizing preliminar e margens
para storage/LCU/telemetria, não uma leitura de fatura real. Não são valores
garantidos nem compromisso financeiro.
