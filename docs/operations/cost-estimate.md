# Estimativa de custo de referência

Estimativa de ordem de grandeza para orientar a decisão; não é cotação nem
recomendação de compra. Referência consultada em 2026-12-03. Topologia de alvo:
produção AWS `sa-east-1` com EKS, stage GCP `southamerica-east1` com GKE Standard
e EKS de plataforma para Rancher/Jenkins em AWS; Linux, execução 24x7 e tráfego
inicial baixo. Valores em USD/mês antes de impostos, suporte e
transferência extraordinária. Confirmar tudo no [AWS Pricing Calculator](https://calculator.aws/)
antes de provisionar.

| Componente | Premissa de capacidade | Faixa mensal indicativa (USD) |
| --- | --- | ---: |
| EKS workload de produção | 1 cluster; managed node group inicial 3 × `m7i.xlarge` (4 vCPU/16 GiB), autoscaling até 6; control plane US$0,10/h | 777–1.480 |
| EKS de plataforma (Rancher + Jenkins) | Cluster separado; 3 × `m7i.xlarge` em 3 AZs; control plane US$0,10/h | 777 |
| SonarQube Community Build | Server pequeno (2 vCPU/4 GiB/30 GiB) agendado no EKS de plataforma; banco PostgreSQL dedicado e storage | 60–180 |
| Jenkins agents | Pool efêmero de 0–2 × `m7i.xlarge` por demanda de build | 0–469 |
| Discos EBS, registry e balanceador de plataforma | Aproximação para 6 nodes, PVC Jenkins/Rancher, imagens e acesso privado | 50–120 |
| RDS PostgreSQL Multi-AZ | Instância burstable pequena, armazenamento inicial e backups/PITR | 180–450 |
| Réplica PostgreSQL cross-region e snapshots | Réplica em `us-east-1`, tráfego de replicação e snapshots 12 meses; sizing pendente | A cotar |
| Redis gerenciado | Cache/rate limit pequeno, alta disponibilidade | 60–180 |
| CloudFront CDN, ALB, S3, NAT e tráfego | Tráfego baixo; NAT pode ser parcela relevante; exclui WAF | 100–300 |
| Imperva Cloud WAF | Cotação e escopo do plano pendentes; não incluído no total | A cotar |
| Logs, métricas, tracing e armazenamento | Logs com retenção de 30 dias, sem ingestão de alto volume | 40–180 |
| DNS, KMS e Secrets Manager | Baixo volume de operações | 5–30 |
| **Total AWS prod/plataforma** | Sem Jenkins agents extras; exclui Imperva e recuperação regional | **2.050–3.700 + agents + Imperva + DR** |

O preço de referência de `m7i.xlarge` em `sa-east-1` é aproximadamente
US$0,3213/h (US$234,55/mês por nó); varia por sistema operacional, desconto e
contrato. EKS custa US$0,10/cluster/h em versão dentro do suporte padrão; nodes,
EBS, IPs e tráfego são cobrados separadamente. O total não inclui impostos,
suporte, replicação/snapshots DR nem a cotação Imperva. O sizing inicial de três
nodes não prova capacidade para 50 req/s; dimensionar por ensaio.

## Referência equivalente no Google Cloud

Estimativa indicativa consultada em 2026-12-03 para `southamerica-east1`
(São Paulo), Linux, tráfego inicial baixo e stage. Valores em USD/mês, antes
de impostos, suporte e transferência extraordinária. A estimativa preserva a
arquitetura do projeto: a API grava lançamento e evento na outbox PostgreSQL na
mesma transação; o worker atualiza o consolidado de forma assíncrona. Não foi
incluído Pub/Sub nem outro broker. O Cloud SQL regional mantém alta
disponibilidade. Confirmar as quantidades e os preços regionais no
[Google Cloud Pricing Calculator](https://cloud.google.com/products/calculator)
antes de provisionar.

| Componente | Premissa de capacidade | Faixa mensal indicativa (USD) |
| --- | --- | ---: |
| GKE Standard regional | 1 cluster; gestão US$0,10/h; 2 × `e2-standard-4` (4 vCPU/16 GiB), autoscaling até 4 | 269–465 |
| Cloud SQL for PostgreSQL (stage) | Instância regional menor; storage e backup básicos, sem volume de produção | 100–300 |
| Memorystore for Redis (stage) | Cache/rate limit pequeno; HA conforme requisito de stage | 35–100 |
| External Application Load Balancer, Cloud CDN e rede | Tráfego stage baixo; egress depende do uso; sem WAF | 40–120 |
| Imperva Cloud WAF | Cotação e escopo do plano pendentes; não incluído no total | A cotar |
| Cloud Logging, Monitoring e Trace | Logs por 30 dias e ingestão controlada | 20–150 |
| DNS, Secret Manager, KMS e Artifact Registry | Baixo volume de operações e armazenamento de imagens inicial | 5–40 |
| **Total GCP stage** | Sem Keycloak/Grafana dedicados; exclui Imperva | **469–1.175 + Imperva** |

### Leitura executiva do custo-alvo

Somando produção/plataforma AWS, stage GCP e até dois agents efêmeros, a faixa
indicativa é **US$ 2.519–5.344/mês**, antes de impostos e suporte, e ainda
**exclui a cotação Imperva e os recursos de DR em `us-east-1`**. Não inclui
Keycloak autogerenciado nem Grafana em VM, apresentados como cenários opcionais
abaixo. A amplitude reflete autoscaling e incerteza de tráfego, retenção e
dimensionamento; não representa um compromisso financeiro.

| Escolha | Benefício esperado | Custo/limite assumido |
| --- | --- | --- |
| Kubernetes em AWS prod e GCP stage | Validar charts, políticas e comportamento do mesmo workload em dois provedores; reduz dependência de uma única plataforma de execução. | Dois clusters e serviços de dados/observabilidade aumentam custo e carga operacional; GCP stage não oferece failover de produção. |
| EKS separado para plataforma | Isolar Rancher/Jenkins e limitar disputa de recursos e credenciais com o workload financeiro. | Mais um control plane e pelo menos três workers HA; é a maior parcela evitável se o requisito de isolamento/HA for reduzido. |
| Rancher + Jenkins | Gestão multi-cluster e pipeline centralizado com agents efêmeros. | Operação, atualização, backup e on-call próprios; agentes só geram custo de compute quando executam. |
| SonarQube + OWASP ZAP | SAST no código e DAST na aplicação em execução, com Quality Gate no fluxo de release. | Sem licença comunitária estimada, mas requer PostgreSQL/storage SonarQube e capacidade temporária de execução; as integrações ainda não estão ativas. |

O cenário reflete a decisão de arquitetura atual e atende ao uso de Kubernetes
nos dois ambientes. Antes de contratar, confirmar se teste multi-cloud e cluster
de plataforma dedicado são requisitos de negócio; se não forem, uma alternativa
de um único provedor ou de ferramentas gerenciadas pode reduzir custo e esforço.
Não precificamos essa alternativa sem sizing equivalente, para não comparar
estimativas com premissas diferentes.

### Kubernetes, Rancher e Jenkins: máquinas e capacidade

O dimensionamento de partida é **8 nós ligados**: 3 nós EKS para produção,
3 nós EKS de plataforma para Rancher/Jenkins e 2 nós GKE para stage. São VMs
worker; control planes EKS/GKE são gerenciados e não entram nessa contagem.
Jenkins agents adicionam 0–2 nós temporários, levando o pico normal a 10. A
região AWS de recuperação precisa de até 3 nós adicionais ao ser ativada. A
estimativa não inclui o EKS de recuperação em execução contínua.

| Pool | Inicial | Limite inicial | Tipo de referência | Uso |
| --- | ---: | ---: | --- | --- |
| EKS produção | 3 nós | 6 nós | `m7i.xlarge`, 4 vCPU/16 GiB | API, worker, ingress e add-ons; espalhar por 3 AZs. |
| EKS plataforma | 3 nós | 3 nós + agents | `m7i.xlarge`, 4 vCPU/16 GiB | Rancher HA, Jenkins controller e componentes de gestão. |
| Jenkins agents | 0 nós | 2 nós | `m7i.xlarge`, 4 vCPU/16 GiB | Subir por demanda; pods de agente efêmeros e quotas por job. |
| GKE stage | 2 nós | 4 nós | `e2-standard-4`, 4 vCPU/16 GiB | GKE Standard regional; validar spread/recursos em stage. |
| AWS DR | 0 nós | 3 nós | `m7i.xlarge`, 4 vCPU/16 GiB | Criar via IaC no exercício/incidente regional. |

Três nós em produção permitem distribuir réplicas entre AZs e manter capacidade
durante perda de um nó; não são garantia de 50 req/s. Reservar requests/limits
para pods de sistema, usar autoscaling, manter margem de memória/CPU e validar
subnets/IPs, NAT, discos, conexões PostgreSQL e custo no ensaio. Rancher requer
instalação HA em pelo menos três nós; o pool separado evita que builds ou
control-plane de gestão disputem recursos da API financeira. O Kubernetes
plugin do Jenkins cria agents como pods efêmeros, evitando VMs de build 24x7.

EKS cobra por cluster/hora além das instâncias; GKE regional também cobra taxa
de gestão por cluster/hora e as VMs dos nodes. Os preços de referência e fontes
oficiais estão no fim deste documento. SonarQube Community Build, Jenkins
Community e Rancher Community não têm licença comercial; suporte Rancher Prime
deve ser cotado. OWASP ZAP é aberto e não tem licença comercial. SonarQube usa
a capacidade do EKS de plataforma, mas reserva 2 vCPU/4 GiB, disco SSD de 30
GiB e PostgreSQL dedicado (estimado em US$60–180 por mês). A análise DAST do ZAP
usa agents efêmeros; os 0–2 nodes extras de Jenkins já estão estimados em
US$0–469 por mês. Armazenamento e retenção dos relatórios dependem do volume real
e estão cobertos pelas faixas de discos/registry e observabilidade. Se os ensaios
mostrarem contenção, ampliar o pool de plataforma ou agents aumenta a faixa de
infraestrutura; não há licença SAST/DAST adicional no cenário comunitário.

Em relação ao desenho anterior sem Kubernetes, são necessárias mais máquinas:
a arquitetura Kubernetes introduz node pools, um cluster de plataforma HA e nós
temporários de build. Se o tráfego medido ficar abaixo da reserva, reduzir tamanhos/minimum
nodes é possível, mas não remover o mínimo de três nós do EKS de produção nem os
três nós HA do cluster Rancher sem rever os objetivos de disponibilidade.

## Keycloak, Grafana e licenças

Os totais anteriores cobrem a aplicação e dependências de dados/observabilidade,
mas não hospedam um IdP Keycloak nem uma VM própria para Grafana. Para compará-los
com Keycloak autogerenciado, acrescente a estimativa abaixo. Este é um cenário
de custo, não uma escolha aprovada de IdP para produção. Assume duas pequenas
instâncias Keycloak em zonas distintas para reduzir ponto único de falha, uma
instância PostgreSQL gerenciada Multi-AZ/HA dedicada ao Keycloak, e reaproveita o
balanceador, domínio e TLS já estimados. Grafana fica numa VM separada de
2 vCPU/2 GiB, disco persistente de 30 GiB e backups básicos; é uma instalação
pequena, sem HA. Valores ainda são faixas indicativas por mês:

| Adicional | AWS `sa-east-1` | GCP `southamerica-east1` |
| --- | ---: | ---: |
| Keycloak: 2 nós de aplicação, 2 vCPU/4 GiB cada | 100–240 | 100–240 |
| Banco PostgreSQL HA dedicado para Keycloak, armazenamento e backups | 180–450 | 250–550 |
| Grafana OSS em VM separada, 2 vCPU/2 GiB, disco e backup | 25–60 (EC2) | 30–70 (Compute Engine) |
| **Adicional total de infraestrutura** | **305–750** | **380–860** |
| **Total com adicionais acima** | **755–2.055** | **825–2.250** |

Keycloak é Apache-2.0 e não tem licença por usuário na distribuição comunitária;
Grafana OSS é AGPLv3 e não tem preço de licença. Portanto, custo de licença
comercial estimado para ambos: **US$ 0**. Isso não zera infraestrutura, operação
ou suporte. Grafana Enterprise/Cloud, plugins empresariais, suporte comercial ou
um IdP SaaS pago podem gerar cobranças e não estão incluídos. A licença AGPLv3
tem obrigações de distribuição/uso em rede que devem ser revisadas para a forma
de distribuição da organização. As imagens e dependências de terceiros também
devem ser verificadas por SBOM antes da produção; a estimativa não presume
contratos comerciais de software adicionais.

Laravel, Angular, PostgreSQL e Docker Engine também não acrescentam licença
comercial por servidor/usuário na configuração descrita. **Docker Desktop para
estações de desenvolvimento pode exigir assinatura paga** em organizações que
ultrapassem os limites de uso gratuito; número de assentos e elegibilidade da
empresa não foram informados, então esse valor não está no total. Suporte
comercial dos provedores cloud também é opcional e excluído.

Como triagem dos lockfiles atuais, `composer.lock` declara licença para 79
pacotes PHP e `package-lock.json` para 601 pacotes frontend; não há entradas sem
metadado de licença nesses arquivos. Isso não substitui SBOM nem revisão jurídica:
`nette/schema` e `nette/utils` declaram opções BSD-3-Clause ou GPL, e há metadados
CC-BY em dependências frontend. Confirmar notices/atribuições e licença efetiva
das versões distribuídas; não foi identificado preço de licença por esses itens.

Esses totais assumem Keycloak redundante. Se for ambiente de demonstração, uma
única instância Keycloak e banco compartilhado podem reduzir o custo, mas criam
ponto único de falha e aumentam o acoplamento operacional; essa redução não foi
aplicada. Grafana pode ser desligado fora de uso em ambientes não produtivos,
mas na estimativa de produção a VM fica ligada 24x7.

## Avaliação dos três ambientes

Para controlar custo, `dev` pode usar regiões dos EUA se utilizar somente dados
sintéticos/anonimizados. O stage GKE definido fica em `southamerica-east1` para
validar topologia próxima à produção; o custo real de cada SKU deve ser
recalculado no calculator antes de provisionar.

| Ambiente | Região AWS | Região GCP | Premissa de operação | AWS (USD/mês) | GCP (USD/mês) |
| --- | --- | --- | --- | ---: | ---: |
| Dev em nuvem, opcional | `us-east-1` (Virginia) | `us-central1` (Iowa) | Uso sob demanda, até 8 h/dia em 22 dias úteis (176 h/mês), instância única, sem HA; Keycloak/Grafana podem ser locais/compartilhados | 80–250 | 70–230 |
| Stage | `us-east-1` (Virginia) | `us-central1` (Iowa) | Até 12 h/dia em 22 dias úteis (264 h/mês), tamanhos menores que prod e bancos single-zone; inclui Keycloak não HA e VM Grafana separada compartilhada com dev | 230–650 | 220–650 |
| Prod | `sa-east-1` (São Paulo) | `southamerica-east1` (São Paulo) | 24×7, HA no banco e serviços críticos, escala da API/worker; cenário inclui Keycloak redundante e Grafana em VM separada | 755–2.055 | 825–2.250 |
| **Soma se dev também ficar na nuvem** |  |  | Uma conta de cada ambiente, sem tráfego extraordinário | **1.065–2.955** | **1.115–3.130** |
| **Soma com dev local** |  |  | Docker Compose local sem recursos cloud dedicados de dev | **985–2.705** | **1.045–2.900** |

O desenvolvimento padrão pode continuar no Docker Compose local, com **US$ 0
de infraestrutura cloud direta**; a linha de dev mostra o custo de uma cópia
remota opcional. As faixas de `stage` pressupõem desligamento agendado de
compute fora da janela e de banco quando o provedor permitir; discos, backups,
endereços reservados e alguns serviços continuam cobrando. Se `stage` precisar
ficar 24×7, reservar aproximadamente **1,5× a 2×** a faixa apresentada e
recalcular no pricing calculator. A faixa de `prod` mantém os totais anteriores,
incluindo Keycloak e Grafana.

A economia de `dev`/`stage` vem de região, menor capacidade, ausência de HA e
horário agendado; não é um desconto garantido apenas por escolher Virginia/Iowa.
O efeito prático é mais latência do Brasil para ambientes não produtivos e menor
fidelidade de falha/HA no stage. Não usar esse `stage` para provar o requisito de
50 req/s ou failover de produção: escalar temporariamente e executar o ensaio em
perfil equivalente a prod. Não conectar aplicações a banco de outra região; isso
adiciona latência e transferência entre regiões. O stage deve usar dados
sintéticos/anonimizados e não espelhar diretamente dados produtivos.

**Leitura recomendada:** AWS Virginia tende a ser uma boa escolha econômica para
`dev` e `stage`, mantendo prod em São Paulo. No GCP, Iowa é a alternativa de
menor preço inicial para workloads não produtivos; se reduzir latência regional
for mais importante que buscar o menor custo, compare também `us-east4`
(Virginia) no calculator. As tarifas são específicas por serviço e região, então
essa recomendação precisa ser confirmada com classes, armazenamento, tráfego e
horas reais.

## Como obter valor contratável

1. Escolher classes e armazenamento a partir de métricas do ensaio de 50 req/s.
2. Preencher região, quantidade de tasks, horas, HA, backup e retenção no
   calculator de cada provedor, separando `dev`, `stage` e `prod`.
3. Comparar custo 24×7 com desligamento agendado e incluir tráfego de saída e
   testes de carga temporários.
4. Aprovar orçamento, alarmes de custo e tags antes de criar recursos.

Para comparar provedores, use a mesma região, retenção, HA, capacidade mínima,
tráfego e critérios de recuperação. O intervalo GCP não deve ser comparado como
preço fechado com AWS: ainda é necessário inserir o perfil real de uso nos dois
calculadores.

## Fontes oficiais

- [Amazon EKS pricing](https://aws.amazon.com/eks/pricing/) — taxa por cluster/hora; nodes e storage são cobrados separadamente.
- [Amazon RDS for PostgreSQL pricing](https://aws.amazon.com/rds/postgresql/pricing/)
  — preço por instância-hora e opções Multi-AZ.
- [Amazon ElastiCache pricing](https://aws.amazon.com/elasticache/pricing/) —
  preço depende do modo serverless ou nós, motor e região.
- [AWS Pricing Calculator](https://calculator.aws/) — cálculo configurável por
  região e dimensões reais do deployment.
- [AWS Regions](https://docs.aws.amazon.com/global-infrastructure/latest/regions/aws-regions.html)
  — identifica `us-east-1` como N. Virginia e `sa-east-1` como São Paulo.
- [Amazon EC2 On-Demand pricing](https://aws.amazon.com/ec2/pricing/on-demand/)
  — preço varia com tipo de instância e região.
- [Amazon CloudFront pricing](https://aws.amazon.com/cloudfront/pricing/) —
  cache e transferência variam por região de edge, tráfego e requests.
- [Imperva Web Application Firewall](https://www.imperva.com/products/web-application-firewall-waf/)
  — serviço SaaS; preço depende da cotação e do plano contratado.
- [GKE pricing](https://cloud.google.com/kubernetes-engine/pricing) — taxa por cluster/hora e custo dos nodes; crédito gratuito não cobre cluster regional.
- [Compute Engine pricing](https://cloud.google.com/products/compute/pricing/general-purpose) — referência `e2-standard-4` em São Paulo.
- [Cloud SQL pricing](https://cloud.google.com/sql/pricing?hl=en) — instâncias,
  armazenamento, backups e opções regionais de alta disponibilidade.
- [Memorystore for Redis pricing](https://cloud.google.com/memorystore/docs/redis/pricing?hl=en)
  — cobrança por capacidade provisionada, tier e região.
- [Cloud Load Balancing pricing](https://cloud.google.com/load-balancing/pricing)
- [Imperva Web Application Firewall](https://www.imperva.com/products/web-application-firewall-waf/)
  — solução SaaS; preço depende da cotação e do plano contratado.
- [Cloud CDN pricing](https://cloud.google.com/cdn/pricing) — egress de cache,
  cache fill e solicitações; assets somente, sem cache de API financeira.
- [Google Cloud Observability pricing](https://cloud.google.com/products/observability/pricing?hl=en)
  — ingestão de logs, métricas e tracing.
- [Google Cloud Pricing Calculator](https://cloud.google.com/products/calculator)
  — cálculo por região, serviços e dimensões reais do deployment.
- [SonarQube Community Build — requisitos de host](https://docs.sonarsource.com/sonarqube-server/server-installation/server-host-requirements) — baseline pequeno de 2 cores, 4 GiB RAM e 30 GiB disco.
- [SonarQube — integração Jenkins](https://docs.sonarsource.com/sonarqube-server/2026.1/analyzing-source-code/ci-integration/jenkins-integration/global-setup) — plugin e scanner no pipeline.
- [SonarQube — banco de produção](https://docs.sonarsource.com/sonarqube-server/server-installation/installing-the-database) — PostgreSQL externo recomendado para produção.
- [OWASP ZAP Docker](https://www.zaproxy.org/docs/docker/) — baseline passivo, full scan e API scan para CI.
- [Rancher — requisitos de instalação](https://ranchermanager.docs.rancher.com/getting-started/installation-and-upgrade/installation-requirements) — sizing varia com clusters e workloads.
- [Keycloak license](https://github.com/keycloak/keycloak/blob/main/LICENSE.txt)
  — Apache License 2.0.
- [Grafana OSS license](https://grafana.com/licensing/) — AGPLv3; Enterprise
  plugins e suporte comercial têm termos/custos próprios.
- [Docker Desktop licensing](https://docs.docker.com/subscription-billing/desktop-license/)
  — assinatura paga pode ser necessária conforme porte e tipo da organização;
  Docker Engine não tem essa cobrança de desktop.
- [PostgreSQL license](https://www.postgresql.org/about/licence/) — licença
  aberta permissiva, sem taxa de uso.
