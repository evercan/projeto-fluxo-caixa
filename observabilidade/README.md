# Observabilidade local

Stack local de logs, métricas, traces, alertas e verificações HTTP para o Fluxo
de Caixa. Os serviços ficam nesta pasta e conectam-se à rede Docker do backend.
O Alloy consulta o Docker Engine para coletar logs e mantém somente containers
do projeto Compose `backend`.

## Subir

1. Inicie/reconstrua API, web e worker com
   `docker-compose -f backend/compose.yaml up -d --build app web worker`.
2. Copie `.env.example` para `.env` nesta pasta. Use os mesmos valores de banco
   de `backend/.env` e troque a senha inicial do Grafana.
3. Confirme o nome da rede com `docker network ls`; ajuste
   `BACKEND_DOCKER_NETWORK` se o projeto Compose tiver outro nome.
4. Na raiz do repositório, execute `docker-compose -f observabilidade/compose.yaml up -d`.

Interfaces locais:

- Grafana: <http://localhost:3000> (credenciais em `observabilidade/.env`)
- Prometheus: <http://localhost:9090>
- Alertmanager: <http://localhost:9093>
- OTLP gRPC/HTTP para aplicações: `localhost:4317` / `localhost:4318`

Para parar, execute `docker-compose -f observabilidade/compose.yaml down`. Os
volumes são mantidos; acrescente `-v` somente se quiser apagar os dados locais.

## Componentes e cobertura

| Sinal | Coleta/armazenamento | Estado nesta stack |
| --- | --- | --- |
| Logs | Grafana Alloy lê stdout/stderr dos containers e envia ao Loki | Eventos HTTP da API saem em JSON com rota nomeada, status, duração, classe de tráfego e correlation ID. |
| Métricas | Prometheus, Blackbox Exporter, PostgreSQL Exporter, Redis Exporter, endpoint interno `/api/metrics` e eventos HTTP JSON | Health HTTP, métricas do banco/cache, agregados da outbox e métricas HTTP derivadas dos eventos concluídos no Laravel. |
| Traces | OpenTelemetry Collector recebe OTLP e grava no Tempo | Infra pronta; Laravel ainda não exporta spans. |
| Alertas | Regras Prometheus passam ao Alertmanager | Regras locais para endpoints e exporters. O receiver é local e não envia notificações externas. |
| Saúde | Liveness/readiness da API, health da SPA e disponibilidade de exporters | Usa os endpoints existentes sem expor diagnóstico interno ao cliente. |

O Grafana provisiona dashboards separados para visão operacional, API,
worker/outbox, dependências e logs/traces. O dashboard de API usa eventos JSON
emitidos após cada resposta de rota `/api`, com rota nomeada, status, classe de
tráfego, duração e correlation ID. Somente lançamentos/saldos entram na classe
`business`; health checks são `probe` e documentação/rotas operacionais são
`system`. A rota de métricas é excluída. A visão operacional mantém a latência
do probe de readiness, distinta da duração das requisições medida pelo Laravel.

O endpoint `/api/metrics` expõe somente contagens agregadas da outbox, sem
identificadores nem dados financeiros. O Nginx restringe esse caminho a
endereços privados para o scrape do Prometheus. O dashboard worker/outbox mostra
pendentes, idade do evento mais antigo, dead-letter, throughput e último
processamento. Métricas de CPU/memória do worker e traces ponta a ponta ainda
dependem de instrumentação adicional.

## Instrumentação pendente na aplicação

O Collector aceita OTLP dentro da rede compartilhada pelo host
`otel-collector:4317` (gRPC) ou `otel-collector:4318` (HTTP). O `X-Correlation-ID`
existente é útil para suporte, mas não gera trace distribuído sozinho. Ainda é
necessário instrumentar Laravel para spans de entrada, PostgreSQL, chamadas
externas e processamento outbox; adicionar `trace_id`/`span_id` ao contexto dos
logs; e acrescentar métricas de saturação do worker e do processo PHP. Logs HTTP
estruturados são emitidos em JSON e as métricas da outbox são expostas por
scrape interno.

Quando o SDK/exporter OpenTelemetry for integrado ao Laravel, configure no
serviço `app` e no `worker` do `backend/compose.yaml` o endpoint OTLP interno e
identidade de serviço, por exemplo:

```yaml
OTEL_SERVICE_NAME: fluxo-caixa-api # usar fluxo-caixa-worker no worker
OTEL_EXPORTER_OTLP_ENDPOINT: http://otel-collector:4318
OTEL_EXPORTER_OTLP_PROTOCOL: http/protobuf
OTEL_RESOURCE_ATTRIBUTES: deployment.environment=local
```

O endpoint `otel-collector` resolve pela rede Docker compartilhada. A aplicação
precisa ter suporte OTLP instalado e habilitado para enviar telemetria.

Não inclua token, conteúdo de lançamento, segredo ou ID de conta em labels de
métricas. Labels devem ter cardinalidade limitada (rota normalizada, método,
status, serviço e ambiente). A redação do Alloy é uma proteção adicional e não
substitui a redação na aplicação.

## Alertas e operação

As regras atuais alertam para falha contínua de health probes/exporters e
eventos em dead-letter. Ajuste limiares `for` e severidades após definir SLOs. Para notificar equipe, configure
um receiver do Alertmanager fora deste ambiente local; atualmente os alertas
ficam visíveis no Prometheus/Alertmanager, sem e-mail, Slack ou PagerDuty.

Os dados são efêmeros e locais: Prometheus retém 15 dias e Tempo 48 horas. Não
use esta configuração como política de retenção, backup ou segurança de
produção. As portas publicadas escutam somente em `127.0.0.1`.

## Limitações e próximos passos

A API já registra requisições de negócio em JSON e o dashboard calcula volume,
taxa de erro e P95/P99 por rota a partir desses eventos no Loki. Como esses
quantis dependem da ingestão e retenção dos logs, para maior volume é desejável
adicionar métricas Prometheus nativas (histograma de duração e contador de
requisições). A outbox já expõe backlog, idade, dead-letter e processamento;
CPU/memória do worker ainda não estão instrumentados. A stack recebe OTLP, mas
tracing distribuído ponta a ponta depende de instrumentar API e worker e
propagar o contexto entre eles. Os probes continuam medindo a saúde e latência
dos endpoints de health, separadamente das requisições de negócio.
