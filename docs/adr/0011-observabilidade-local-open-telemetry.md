# ADR-0011: Stack local de observabilidade com OpenTelemetry e Grafana

- **Status:** Accepted
- **Data:** 2026-12-02
- **Decisores:** Arquitetura do projeto
- **Áreas:** Backend, infraestrutura, operação, segurança

## Contexto

O desafio destaca monitoramento e observabilidade. Os requisitos transversais
pedem logs correlacionáveis, métricas de API e worker, tracing, alertas,
indicadores de saúde e diagnóstico de PostgreSQL/Redis. O projeto já tem
`X-Correlation-ID`, endpoints liveness/readiness e health check do worker, mas
não tinha backend de telemetria nem dashboard.

É necessário demonstrar esses sinais localmente sem atrelar o código da
aplicação a um fornecedor de APM antes da definição da plataforma de stage/prod.

## Decisão

Disponibilizar uma stack Docker local, separada da composição da aplicação, em
`observabilidade/compose.yaml`, conectada à rede Compose do backend. A stack
usa:

- Prometheus para coleta e regras de métricas, com intervalo de scrape de 15 s
  e retenção local de 15 dias.
- Grafana para dashboard e exploração, com provisionamento de Prometheus, Loki
  e Tempo como fontes de dados.
- OpenTelemetry Collector com receptores OTLP gRPC e HTTP; aplicações podem
  exportar para `otel-collector:4317` ou `otel-collector:4318` pela rede Docker.
- Tempo para armazenamento local de traces, com retenção de 48 horas.
- Alloy para coletar logs stdout/stderr dos containers do projeto Compose
  `backend` via Docker Engine e enviá-los ao Loki. A configuração inclui
  redação adicional de campos comuns de segredo.
- Laravel emite evento HTTP concluído em JSON estruturado para `/api`, com rota
  nomeada, método, status, duração, classe de tráfego e correlation ID. O
  dashboard usa esses eventos no Loki para volume, erro e latência por rota;
  somente rotas de lançamento/saldo recebem a classe `business`.
- A API expõe `/api/metrics` com agregados da outbox (pendentes, idade do mais
  antigo, dead-letter, processados e último processamento); o Nginx restringe
  essa rota a redes privadas para scrape do Prometheus.
- Blackbox Exporter para verificar liveness, readiness e health da SPA;
  PostgreSQL Exporter e Redis Exporter para sinais básicos dessas dependências.
- Alertmanager recebendo alertas Prometheus locais, sem destino externo de
  notificação configurado.

O dashboard deve mostrar disponibilidade da API/PostgreSQL, latência dos probes
de readiness, distribuição de status HTTP e taxa 5xx derivados dos access logs
Nginx, conexões PostgreSQL e clientes Redis. O intervalo padrão é uma hora.
As estatísticas mínimo/média/máximo usam até 10 scrapes; P95/P99 usam até 60
scrapes. Esses quantis representam probes periódicos, não a latência de todas
as requisições reais.

A instrumentação de traces Laravel e propagação de contexto até o worker são
uma evolução pendente. A stack aceita OTLP, mas não se considera que exista
tracing distribuído fim a fim enquanto API e worker não exportarem spans. As
métricas HTTP atuais são derivadas dos eventos JSON consultados no Loki; não
são histogramas Prometheus nativos. A composição local não é configuração de
produção.

## Alternativas consideradas

### Integrar diretamente um serviço APM proprietário

- **Vantagens:** onboarding rápido e recursos gerenciados de APM.
- **Desvantagens:** escolha de fornecedor, credenciais, custo e dependência
  operacional antes de existir plataforma de stage/prod definida.
- **Motivo para não escolher:** manter o ponto de exportação OTLP neutro até a
  decisão de hospedagem.

### Usar somente logs e health checks existentes

- **Vantagens:** pouca infraestrutura adicional.
- **Desvantagens:** não oferece armazenamento/consulta de métricas, traces,
  correlação operacional nem painéis e alertas reproduzíveis.
- **Motivo para não escolher:** não cobre o diferencial explícito nem os
  requisitos NFR-OBS do projeto.

## Consequências

### Positivas

- A stack pode ser iniciada localmente sem alterar as dependências essenciais
  do fluxo transacional.
- OTLP mantém aberta a escolha futura de backend de observabilidade.
- Métricas de infraestrutura e saúde ficam disponíveis antes da instrumentação
  detalhada da aplicação.
- Status HTTP e falhas podem ser inspecionados a partir dos access logs Nginx.

### Custos e riscos

- Há consumo adicional de CPU, memória e armazenamento local.
- Alloy requer acesso ao socket Docker; a coleta é restrita ao projeto Compose
  `backend`, mas o socket continua sendo uma interface privilegiada do host.
- Logs e métricas locais não têm política de backup ou retenção de produção.
- Logs HTTP só são classificados corretamente enquanto o formato de access log
  do Nginx corresponder ao parser do dashboard.
- O acesso dos exporters usa as credenciais locais da aplicação; para stage/prod
  deve haver usuário de monitoramento separado, privilégios mínimos e secrets
  geridos fora do Compose versionado.
- Sem instrumentação OTLP Laravel, não há tracing fim a fim nem métricas de
  saturação do processo/worker; métricas HTTP são calculadas a partir de logs e
  indicadores agregados da outbox vêm de um endpoint Prometheus interno.
- Consultas de métricas HTTP via Loki dependem da ingestão/retenção dos logs e
  custam mais que consultar séries Prometheus nativas em alto volume.

### Impactos operacionais

- **Desenvolvimento:** iniciar primeiro `backend/compose.yaml`, configurar
  `observabilidade/.env` com os valores locais e iniciar a composição de
  observabilidade; instruções ficam em `observabilidade/README.md`.
- **Deploy e infraestrutura:** stage/prod devem selecionar e dimensionar os
  backends, armazenamento, autenticação, retenção e endpoints de notificação.
- **Observabilidade e suporte:** alertas locais cobrem probes HTTP e
  indisponibilidade dos exporters; regras de lag/outbox dependem de métricas
  ainda não implementadas. Alertmanager não envia notificações externas.
- **Segurança e dados:** portas publicadas ficam em loopback; não enviar tokens,
  payload financeiro ou identificadores de conta em logs, traces ou labels.
  Redação no Alloy não substitui a redação na aplicação.

## Plano de implementação e validação

- Compose e configuração da stack em `observabilidade/`.
- Dashboard `observabilidade/grafana/dashboards/visao-operacional.json`.
- Regras Prometheus em `observabilidade/prometheus/alerts.yml`.
- Operação e limitações em `observabilidade/README.md`.
- Instrumentar Laravel e worker para OTLP e correlação de trace antes de
  considerar NFR-OBS plenamente atendido; instrumentação HTTP via JSON e
  agregados de outbox já estão implementados localmente.
- Definir SLOs, destinos de notificação e runbooks antes de stage/prod.

## Referências

- [Requisitos não funcionais](../requirements/non-functional.md)
- [Compose de observabilidade](../../observabilidade/compose.yaml)
- [Dashboard operacional](../../observabilidade/grafana/dashboards/visao-operacional.json)
- [README da observabilidade](../../observabilidade/README.md)
- [Configuração OTLP do Collector](../../observabilidade/otel/collector.yaml)
- [OpenTelemetry Collector](https://opentelemetry.io/docs/collector/)
