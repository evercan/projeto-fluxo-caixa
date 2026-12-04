# Proposta de arquitetura evolutiva e revisão de complexidade

## Objetivo e escopo

Esta revisão compara o escopo funcional atual — registrar lançamentos e consultar consolidados diários — com o código, os requisitos não funcionais, ADRs, composição local e arquitetura-alvo. O objetivo é identificar complexidade cujo custo atual não tem evidência proporcional de benefício e propor uma sequência reversível de evolução.

As conclusões distinguem **implementado** de **planejado**. A arquitetura de produção descrita em `target-deployment.md` ainda não foi provisionada; portanto, seus componentes representam compromissos de custo e operação futuros, não problemas observados em produção. “Over engineering” aqui significa desproporção verificável entre escopo/evidência e complexidade, não que uma tecnologia seja ruim em si.

## Resumo executivo

O núcleo transacional está razoavelmente dimensionado: monólito modular, PostgreSQL, idempotência e outbox são coerentes com a necessidade de preservar lançamentos mesmo quando o consolidador falha. A projeção assíncrona também tem justificativa explícita na meta de consulta e desacopla o worker do caminho HTTP.

O maior risco de excesso estava na **plataforma-alvo**: AWS para produção, outro provedor para stage e um terceiro cluster Kubernetes para plataforma, além de Rancher e SonarQube autogerenciado. Foi adotado AWS como provedor único e ECS/Fargate como execução padrão; GitHub Actions permanece no CD. A topologia AWS anterior baseada em Kubernetes segue apenas como contexto histórico na ADR-0017, substituída pela ADR-0019. O cenário regional foi ajustado: produção em `sa-east-1` e Stage econômico em `us-east-1`, agendado. A estimativa atual quantifica aproximadamente US$ 93,18/mês de itens do Stage (Fargate, RDS PostgreSQL e tarifa horária dos NATs); ALB, processamento NAT, logs, storage de aplicação e CI/CD seguem pendentes de dados. Produção tem aproximadamente US$ 203,67/mês estimados para a tarifa horária de três NATs, antes de tráfego; os demais componentes aguardam sizing. O PostgreSQL local não saturou visivelmente no teste, mas 23 respostas 429 fizeram o resultado de carga falhar e faltam métricas gerenciadas de conexões, memória ou I/O.

Há também uma **stack local de observabilidade com nove serviços** enquanto traces da aplicação ainda não são exportados, Alertmanager não notifica e parte das métricas vem de consultas de logs. Isso é útil como laboratório, mas custa bastante para a necessidade local e ainda não comprova observabilidade fim a fim.

Recomendação: manter o desenho do domínio e reduzir primeiro o número de plataformas e ferramentas operacionais. Evoluir por gates de evidência (requisito, medição, risco, capacidade de suporte e custo), em vez de adotar desde já o alvo mais complexo.

## Achados

| Área | Evidência observada | Avaliação | Direção proposta |
| --- | --- | --- | --- |
| Cloud e orquestração | Alvo revisado para AWS apenas e ECS/Fargate; sem evidência atual que exija control plane Kubernetes, nodes ou Rancher. | **Kubernetes seria complexidade provável sem requisito específico.** AWS reduz variedade de provedores; ECS remove gestão de cluster Kubernetes. | Usar ECS/Fargate como padrão. Reavaliar Kubernetes somente com requisito concreto de ecossistema Kubernetes, portabilidade ou políticas que ECS não cubra. |
| CI/CD e gestão | `.github/workflows/ci.yml` já executa validação em GitHub Actions; GitHub Actions permanece autoridade de CD. GitHub Actionsfile, SonarQube e ZAP ainda não estão configurados. | **Separação adequada se os papéis não duplicarem:** CI valida cada mudança; GitHub Actions constrói/release/deploy. | Formalizar CI como checks obrigatórios no GitHub e GitHub Actions como CD. Adicionar scans incrementais se aprovados; evitar GitHub Actions e GitHub Actions rodarem pipelines completos de CI redundantes. |
| Observabilidade local | Compose de `observabilidade/` contém Prometheus, Grafana, Alertmanager, Blackbox, exporters, OTel Collector, Tempo, Loki e Alloy. ADR-0011 registra tracing da aplicação incompleto e ausência de destino externo de alertas. | **Médio/alto — amplitude acima do uso atual.** Cobertura existe, mas parte da stack não recebe sinais úteis ainda. | Manter a stack completa como perfil opcional. Para o ciclo padrão, oferecer perfil mínimo com logs estruturados, health checks e métricas essenciais; habilitar traces e armazenamento dedicado junto com instrumentação real. |
| Camadas backend | Laravel organizado em Domain/Application/Infrastructure, portas e adaptadores; domínio financeiro tem invariantes próprias. | **Não classificado como excesso por si só.** A separação protege regras de dinheiro e facilita testar sem Eloquent. O risco é criar interface/mapeamento para cada operação trivial. | Preservar limites de domínio; revisar abstrações pelo critério “há mais de uma implementação, regra isolável ou motivo de teste?” Remover portas/mappers sem consumidor ou política independente. |
| Camadas frontend | SPA pequena com `domain`, `application`, adaptador HTTP e componentes Angular; há casos de uso e tipos separados. | **Baixa evidência de excesso.** A separação é pequena; custo pode crescer se cada chamada simples virar várias classes sem regra/alternativa. | Preservar domínio puro para dinheiro e casos de uso quando coordenarem regra/estado. Para CRUD simples, permitir fluxo Angular direto via adaptador tipado, sem camadas cerimoniais. |
| Outbox e consolidação | Tabelas PostgreSQL, worker separado, tentativas/dead-letter, idempotência; requisito exige lançamento resiliente à indisponibilidade do consumidor e pico de 50 req/s no consolidado. | **Justificado pelo requisito**, apesar do custo operacional. | Manter. Só trocar a execução local por fila/broker quando volume, contenção no PostgreSQL, isolamento ou escala de consumidores exigir e houver plano de migração/duplicidade. |
| Redis | Redis está no Compose para cache JWKS e rate limit compartilhado; produção prevê ElastiCache. | **Condicional.** É justificável com múltiplas réplicas para rate limit consistente, mas não deve ser dependência geral de negócio. | Manter no perfil distribuído. Em desenvolvimento simples, verificar se cache Laravel local e rate limit simplificado seguro bastam; não degradar permissivamente controles de produção. Confirmar comportamento de falha. |
| ADRs e blueprint | 18 ADRs, blueprint amplo, documentação de produção/custos apesar de estágio demonstrativo. | **Custo documental moderado, não necessariamente excesso.** Parte documenta requisitos e riscos reais; há risco de detalhe de ferramenta virar compromisso sem necessidade validada. | Preservar histórico e rastreabilidade. Nas revisões, rotular decisão como requisito, baseline proposto ou opção; exigir evidência e dono para cada componente operacional. |

## Arquitetura evolutiva proposta

```mermaid
flowchart LR
    Browser[SPA Angular / CDN ou Nginx]
    IdP[IdP OIDC gerenciado ou existente]
    API[Laravel API - monólito modular]
    DB[(PostgreSQL gerenciado)]
    Worker[Worker Laravel da outbox]
    Telemetry[Logs + métricas + alertas essenciais]
    Browser -->|HTTPS / API same-origin| API
    Browser -.->|OIDC PKCE| IdP
    API -.->|JWKS| IdP
    API -->|transação: lançamento + idempotência + outbox| DB
    Worker -->|consome outbox; atualiza projeção| DB
    API -->|logs/métricas| Telemetry
    Worker -->|logs/métricas| Telemetry
```

### Estágio 1 — base enxuta (agora)

- Um repositório e um monólito modular Laravel, com módulos `Ledger` e `DailyBalance` e limites de dependência úteis, sem microserviços.
- PostgreSQL como fonte de verdade; transação com lançamento, idempotência e outbox. Worker separado como processo/container usando o mesmo artefato.
- SPA estática Angular servida por Nginx local ou hosting/CDN gerenciado; API permanece única fronteira de dados.
- OIDC com IdP já disponível/gerenciado, sem operar Keycloak próprio para produção salvo requisito de identidade.
- Compose principal só com frontend, API/web, worker, PostgreSQL e Redis se indispensável à configuração local compartilhada. Stack de observabilidade completa em perfil opcional.
- CI em um único orquestrador. Logs estruturados, liveness/readiness, métricas de erro/latência e idade/backlog da outbox.
- Uma implantação principal em AWS, infraestrutura declarada reproduzivelmente e deploy simples com rollback. ECS/Fargate executa API e worker; GitHub Actions faz CI/CD. Não pressupõe Kubernetes nem outro provedor cloud.

### Estágio 2 — escala comprovada

Depois que carga e SLO forem medidos, evoluir somente quando ensaio
representativo ou incidente mostrar gargalo concreto:

- Escalar API horizontalmente e worker de forma independente; configurar pool/limites para não saturar PostgreSQL.
- Adotar Redis gerenciado quando houver múltiplas réplicas ou necessidade medida de rate limiting/JWKS compartilhados.
- Instrumentar traces OTLP na API/worker e habilitar backend de telemetria com retenção e alertas que tenham dono/runbook.
- Se ECS/Fargate não cobrir um requisito demonstrado, registrar avaliação de Kubernetes/Kubernetes para uma etapa posterior; primeiro escalar horizontalmente e serviços AWS gerenciados.

### Estágio 3 — Kubernetes e continuidade, se requisitos justificarem

Só então considerar clusters separados ou implantação multi-região dentro
da AWS, se requisitos reais de disponibilidade, isolamento, portabilidade
operacional ou escala justificarem o custo. Separar cluster de plataforma
somente se o isolamento lógico e agents efêmeros não forem suficientes.
Multi-cloud está fora do desenho.
Ativar HA/recuperação conforme objetivos formalmente aceitos: RDS Multi-AZ,
PITR, teste de restauração e réplica regional se RPO/RTO exigirem. WAF/CDN,
SAST/DAST/SBOM, on-call e alertas externos também exigem risco/benefício,
responsável, custo aprovado e exercício operacional.

## Gatilhos para adicionar complexidade

| Decisão | Evidência mínima antes de adotar |
| --- | --- |
| Kubernetes | Requisito de workload/política/portabilidade que plataforma gerenciada simples não atende; capacidade de operação e custo comparado. |
| Kubernetes/Kubernetes e múltiplos clusters/regiões AWS | Objetivo de disponibilidade, isolamento ou escala que ECS/Fargate não atenda; exercício operacional, análise de custo e equipe responsável. Permanecer em AWS; não usar segundo provedor cloud. |
| Cluster de plataforma/Rancher | Necessidade comprovada de isolamento de credenciais e blast radius, gestão multi-cluster de escala e equipe responsável por patch/backup/on-call. |
| GitHub Actions e ferramentas próprias de análise | GitHub Actions permanece porque foi solicitado para CD. Operar SonarQube próprio só com requisito de controle/localidade ou custo/integração que não se resolva com etapa hospedada; contabilizar horas e disponibilidade. |
| Broker externo | Backlog/throughput ou contenção do polling PostgreSQL demonstrados; requisitos de fan-out/retenção/consumidores independentes; plano de dual-run e reconciliação. |
| Stack de tracing completa | Instrumentação emite spans úteis, há perguntas operacionais definidas, retenção/custo conhecidos e responsável pelas consultas. |
| Nova interface/camada | Regra isolável, implementação alternativa, política transversal ou ganho de teste/manutenção observável. Evitar abstração especulativa. |

## Sequência recomendada

1. **Primeira implantação**: monólito modular, PostgreSQL gerenciado e worker em ECS/Fargate na AWS; GitHub Actions conduz CD. Usar uma única cloud (AWS), produção em São Paulo e stage em Virginia; manter contas e dados isolados.
2. **CI obrigatório**: configurar branch protection para exigir os jobs existentes em `.github/workflows/ci.yml`; documentar o que eles cobrem e os gaps. GitHub Actions continua responsável pelo CD, não substitui checks de PR.
3. **Completar gates de CI por prioridade**: primeiro lint/validação do OpenAPI e auditoria de dependências/imagens; depois análise estática adicional se houver requisito aprovado. DAST roda após deploy em stage pelo GitHub Actions, não em cada PR.
4. **Separar perfis de execução local**: perfil essencial e perfil de observabilidade completo; deixar explícito no README quando usar cada um.
5. **Escalar a partir de evidência**: ensaio autenticado para 50 req/s em setup representativo em São Paulo; registrar p95/p99, erros, conexões, lag da outbox e custo. Só considerar Kubernetes/multi-cluster/multi-região AWS depois que carga e SLOs demonstrarem necessidade.
6. **Revisar abstrações em mudanças de domínio**: remover apenas as que adicionam indirection sem política/regra/alternativa concreta; não reescrever camadas por preferência estética.

## Validação contínua (CI) existente e pendente

O workflow [CI](../../.github/workflows/ci.yml) existe e roda em push/PR. Atualmente valida: testes da ferramenta de carga Python; `npm ci`, testes Angular com coverage e build; Laravel Pint em modo de verificação; e suítes PHPUnit unitária, feature e integração em PostgreSQL com artefato de coverage. Isso oferece baseline útil, mas o arquivo não executa lint do OpenAPI, auditoria de vulnerabilidades de dependências, scan de imagem/container ou SAST explícito. O workflow também não valida deploy nem faz promoção; esses atos ficam no GitHub Actions.

Gates incrementais recomendados para CI: (1) lint/parse do `docs/api/openapi.yaml` e validação de consistência do contrato; (2) auditoria de dependências Composer/npm com política de severidade e exceções com prazo; (3) build das imagens Docker para detectar falhas de empacotamento, seguido de scan de vulnerabilidades/SBOM no pipeline GitHub Actions antes de publicar release; (4) proteção de `main` e `develop` exigindo os checks obrigatórios existentes e os novos quando implantados. Não marcar esses gates como ativos até adicionar a configuração e observar execução verde. GitHub Actions deve consumir somente commits aprovados e promover o mesmo digest de stage para produção, com aprovação humana.

## Limites desta revisão

Esta é uma revisão documental e estática do repositório, não análise de tráfego, custos faturados, threat model formal ou auditoria de código linha a linha. Não foram executados testes nem ensaio de carga. As faixas monetárias citadas são as registradas em `docs/operations/cost-estimate.md`, não cotação. A adequação final depende de requisitos de negócio e capacidade real de operação.

## Referências internas

- [Blueprint do sistema](../system-blueprint-overview.md)
- [Arquitetura-alvo de implantação](target-deployment.md)
- [Requisitos não funcionais](../requirements/non-functional.md)
- [ADR-0017 — baseline de produção](../adr/0017-operacao-de-producao-aws.md)
- [ADR-0006 — idempotência e outbox](../adr/0006-idempotencia-e-outbox-transacional.md)
- [ADR-0007 — consolidação diária assíncrona](../adr/0007-agregacao-diaria-assincrona.md)
- [Estimativa de custos](../operations/cost-estimate.md)
- [Compose local de backend](../../backend/compose.yaml)
- [Compose local de observabilidade](../../observabilidade/compose.yaml)
