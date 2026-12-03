# Arquitetura de solução — Fluxo de Caixa Diário

Documento visual de arquitetura para leitura e apresentação. Os diagramas
descrevem a solução implementada no repositório e identificam decisões ainda
pendentes ou alternativas futuras.

## Legenda e estado

- **Implementado:** existe no código ou na composição local.
- **Pendente:** depende de decisão/configuração ou validação antes de stage e
  produção.
- **Evolução possível:** alternativa que pode ser adotada se requisitos futuros
  justificarem a complexidade adicional.

> **Resumo:** a aplicação é um monólito modular Laravel, com API e worker como
> processos separados. PostgreSQL guarda lançamentos, outbox e projeção. Não há
> broker externo. O provedor OIDC de produção ainda não foi escolhido; Keycloak
> é usado apenas no ambiente local de demonstração. O alvo de cloud está
> definido para AWS como cloud única, com ECS/Fargate e GitHub Actions no CD, ainda
> não provisionado; consulte a [arquitetura de implantação](target-deployment.md)
> e a [ADR-0019](../adr/0019-aws-ecs-e-GitHub Actions-cd.md).

## Escopo e capacidades

| Domínio/capacidade | Responsabilidade | Componentes atuais |
| --- | --- | --- |
| Lançamentos | Validar e registrar créditos e débitos; manter o histórico como fonte de verdade. | Caso de uso `RegisterLedgerEntry`, API Laravel e PostgreSQL. |
| Consolidação diária | Projetar e consultar créditos, débitos e saldo líquido por conta, moeda e data de negócio. | Worker `outbox:work`, projeção `daily_balances` e API de consulta. |
| Identidade | Validar identidade e autorizar por escopo e conta. | SPA OIDC + middleware/API JWKS; IdP configurável. Keycloak local demonstrativo. |
| Operação | Acompanhar saúde, erros, latência, dependências e atraso da outbox. | Health checks, logs estruturados e stack local Prometheus/Grafana/OTel. Tracing distribuído parcial. |

Regra de negócio: **saldo líquido = total de créditos − total de débitos**.
Valores são tratados como decimais monetários de duas casas (`BRL`), sem uso de
ponto flutuante binário. A proposta de API em centavos inteiros é válida como
alternativa de contrato, mas **não é o contrato atual**: a API usa campos como
`amount: "125.00"` e `currency: "BRL"`.

A projeção diária é derivada e eventualmente consistente. A fonte reconstruível
é o histórico de lançamentos e os eventos persistidos na outbox.

## C1 — Contexto do sistema

```mermaid
flowchart LR
    user["Comerciante / usuário autorizado"]
    system["Sistema de Fluxo de Caixa<br/>SPA Angular + API Laravel"]
    idp["IdP OIDC por ambiente<br/>Dev local: Keycloak 26.8.2<br/>Stage/prod: externo a escolher"]
    ops["Operação / plataforma"]
    obs["Stack de observabilidade<br/>Prometheus, Grafana, OTel, Tempo, Loki"]

    user -->|Registra lançamentos e consulta saldos| system
    system <-->|Authorization Code + PKCE / validação JWKS| idp
    system -->|Logs e métricas; traces parciais| obs
    ops -->|Configura, implanta e monitora| system
```

### Apontamentos C1

- A SPA não acessa persistência diretamente; todas as operações passam pela API.
- OIDC é a decisão de protocolo. **Keycloak é usado somente em dev local**;
  issuer, audience, JWKS, scopes e redirect URIs de stage/prod continuam
  configuráveis até o IdP externo ser selecionado.
- Os sistemas externos adicionais e os responsáveis operacionais ainda não
  estão identificados.

## C2 — Containers e dependências

```mermaid
flowchart LR
    user["Comerciante"] -->|Browser| spa["SPA Angular / Nginx<br/>assets + proxy same-origin /api"]
    spa -.->|Authorization Code + PKCE| idp["IdP por ambiente<br/>dev local: Keycloak 26.8.2<br/>stage/prod: fornecedor externo a escolher"]
    spa -->|HTTPS no deploy; Bearer token| nginx["Nginx da API"]
    nginx -->|FastCGI| api["API Laravel / PHP-FPM<br/>monólito modular"]
    api -->|Transação: lançamento + idempotência + outbox| pg[("PostgreSQL<br/>fonte transacional + projeção")]
    api -->|Cache JWKS / rate limit| redis[("Redis")]
    api -.->|Valida token via JWKS| idp
    worker["Worker Laravel / PHP CLI<br/>outbox:work"] -->|Reivindica evento e atualiza saldo| pg
    api -.->|Logs JSON / métricas; traces parciais| telemetry["Stack de observabilidade"]
    worker -.->|Métricas de backlog e processamento| telemetry
```

### Responsabilidades

| Container/componente | Responsabilidade | Estado |
| --- | --- | --- |
| SPA Angular / Nginx | Apresentar a interface e encaminhar `/api/` pela mesma origem. | Implementado localmente; parâmetros OIDC por ambiente pendentes. |
| Nginx da API | Receber tráfego HTTP e encaminhar ao PHP-FPM. | Implementado no Compose; TLS/ingress de produção pendentes. |
| API Laravel | Validar token, scope e entrada; executar casos de uso e servir contratos REST. | Implementado. |
| Worker Laravel | Processar eventos da outbox e atualizar a projeção sem tráfego HTTP. | Implementado no Compose com imagem da API e comando distinto. |
| PostgreSQL | Guardar lançamentos, idempotência, outbox e projeções. | Implementado localmente; alvo AWS RDS para stage e produção, ainda não provisionado. |
| Redis | Cache JWKS e rate limiting compartilhado. | Implementado localmente; serviço de produção pendente. |
| Broker externo | Kafka/RabbitMQ/SQS ou equivalente. | Não utilizado; avaliar apenas se volume, distribuição ou independência operacional justificarem. |

### Apontamentos C2

- API e worker são **processos separados**, mas pertencem ao mesmo monólito e
  usam o mesmo artefato. “Serviço de lançamentos” e “serviço de consolidação”
  descrevem responsabilidades/módulos, não deploys independentes atuais.
- A outbox PostgreSQL é a fila durável interna. Adicionar um broker não elimina
  a necessidade da outbox: o publicador ainda precisa encaminhar eventos de
  forma recuperável após o commit.
- A API de lançamentos continua disponível durante parada do worker enquanto
  PostgreSQL estiver disponível; o saldo pode ficar atrasado.
- A arquitetura de stage/produção usa AWS como cloud única, ECS/Fargate como
  primeira implantação e GitHub Actions para CD; ainda não foi provisionada.
  Kubernetes/múltiplos clusters ou regiões AWS são evolução condicional. Ver
  [arquitetura-alvo](target-deployment.md) e [ADR-0019](../adr/0019-aws-ecs-e-GitHub Actions-cd.md).

## C3 — Componentes do backend

```mermaid
flowchart TB
    request["Request / Router"] --> correlation["Correlation ID"]
    correlation --> auth["OIDC authentication"]
    auth --> scope["Scope + isolamento por conta"]
    scope --> runners hospedados["runners hospedadoss REST"]
    runners hospedados --> usecase["Application use cases"]
    usecase --> domain["Domain<br/>LedgerEntry, Money, regras"]
    usecase --> ports["Ports de aplicação"]
    ports --> adapters["Adapters Eloquent / PostgreSQL"]
    adapters --> tables[("ledger_entries<br/>idempotency_records<br/>outbox_events<br/>daily_balances")]
    worker["OutboxProcessor"] --> tables
    auth --> verifier["OIDC/JWKS verifier"]
    verifier --> jwks["IdP JWKS + cache Redis"]
```

No registro, o runners hospedados valida o formato, o caso de uso aplica as regras e o
adaptador persiste em uma transação. A resposta HTTP não espera a projeção
diária. Na leitura, o caso de uso consulta a projeção já calculada, respeitando
o escopo da conta.

### Fluxo — registrar lançamento e consolidar

```mermaid
sequenceDiagram
    actor C as Comerciante
    participant F as SPA Angular
    participant A as API Laravel
    participant P as PostgreSQL
    participant W as Worker outbox:work
    C->>F: Informa crédito/débito
    F->>A: POST /api/v1/entries + Bearer + Idempotency-Key
    A->>A: Valida token, scope, conta e payload
    A->>P: BEGIN: lançamento + idempotência + evento outbox
    P-->>A: COMMIT
    A-->>F: 201 Created (lançamento aceito)
    W->>P: Reivindica evento pendente (lock)
    W->>P: Atualiza daily_balances e conclui evento
```

### Fluxo — consultar saldo diário

```mermaid
sequenceDiagram
    actor C as Comerciante
    participant F as SPA Angular
    participant A as API Laravel
    participant P as PostgreSQL
    C->>F: Seleciona período/data
    F->>A: GET /api/v1/daily-balances + Bearer
    A->>A: Valida token, scope e conta
    A->>P: Consulta projeção por conta/data/moeda
    P-->>A: Créditos, débitos, líquido e updated_at/status
    A-->>F: 200 OK
    F-->>C: Exibe saldo e estado de atualização
```

### Apontamentos C3 e consistência

1. Lançamento, chave idempotente e evento outbox são confirmados juntos na
   transação PostgreSQL.
2. O worker processa com lock e efeito idempotente. Falha antes da conclusão
   leva a nova tentativa; eventos não recuperáveis podem ir para dead-letter e
   ser reprocessados após correção.
3. A entrega interna é pelo menos uma vez; portanto, deduplicação/idempotência é
   responsabilidade do consumidor.
4. A criação confirma persistência durável, não atualização imediata do saldo.
   Respostas e interface devem usar `updated_at`/estado para tornar a defasagem
   compreensível.

## Contratos atuais

### Criar lançamento

```http
POST /api/v1/entries
Authorization: Bearer <access-token>
Idempotency-Key: <chave-opaca>
Content-Type: application/json
```

```json
{
  "type": "credit",
  "amount": "125.00",
  "currency": "BRL",
  "business_date": "2026-12-02",
  "description": "Venda balcão"
}
```

### Consultar consolidado

O contrato vigente é `GET /api/v1/daily-balances` com intervalo de datas e
paginação. Os campos e estados de atualização são definidos no OpenAPI; o
exemplo abaixo é apenas ilustrativo:

```json
{
  "business_date": "2026-12-02",
  "total_credits": "125.00",
  "total_debits": "30.00",
  "net_balance": "95.00",
  "currency": "BRL",
  "updated_at": "2026-12-02T14:31:05Z"
}
```

- [Contrato HTTP completo — OpenAPI](../api/openapi.yaml)
- [Evento interno `LedgerEntryRegistered` v1](../events/README.md)

> Os nomes de rota/campos da proposta original (`/lancamentos`,
> `valorCentavos`, `/consolidados/diarios`) não são os nomes vigentes no
> contrato. Adotá-los exige mudança coordenada de API, frontend, OpenAPI e
> compatibilidade de dados.

## Segurança e identidade

- SPA pública usa Authorization Code + PKCE; não deve possuir `client_secret`.
- A API verifica assinatura, issuer, audience, expiração, claim da conta e
  scopes. Cada leitura e escrita é limitada à conta autorizada.
- TLS, segredos externos ao repositório/imagem, CORS restrito, rate limiting e
  validação de entrada são requisitos para ambientes implantados.
- Logs não devem registrar tokens, segredos ou payload financeiro sensível.
- Keycloak 26.8.2 atende somente o desenvolvimento local. Escolher IdP externo
  para stage/prod, política de MFA/sessão, revogação e rotação de chaves é
  pendência de ambiente.

Referências: [segurança e operação](../operations/security-and-operations.md),
[ADR OAuth/OIDC](../adr/0004-autenticacao-oauth-oidc.md) e
[ADR segurança de API](../adr/0009-seguranca-api-owasp.md).

## Observabilidade e operação

| Sinal | Acompanhar | Situação/ação |
| --- | --- | --- |
| Métricas | RPS, latência, erros, saturação, conexões PostgreSQL/Redis, backlog e idade da outbox, retries e dead-letter. | Há métricas operacionais da outbox e stack local; SLOs-alvo estão definidos no ADR-0017, falta validá-los em stage/prod. |
| Logs | JSON estruturado, correlation ID, severidade/status HTTP; sem tokens ou dados financeiros sensíveis. | Implementado parcialmente; revisar campos sempre que canais mudarem. |
| Traces | Caminho API, banco, worker e processamento do evento. | Collector/Tempo disponíveis localmente; spans distribuídos da aplicação ainda parciais. |
| Alertas | API indisponível/5xx, latência, backlog/idade elevada, dead-letter, dependências e backup. | Runbook e limites-alvo definidos; destino externo/on-call e operação ainda pendentes. |

O stack usa OpenTelemetry Collector e Grafana; Tempo é o backend de traces
local. Jaeger é uma alternativa, não uma dependência da arquitetura atual.

## Requisitos e critérios de validação

- **Carga:** medir a consulta autenticada de consolidados a 50 req/s por 30 min,
  p95 ≤ 500 ms, p99 ≤ 1 s e erro de serviço ≤ 1%; o teto obrigatório do desafio
  é ≤ 5%. Perfil, dados e ambiente de ensaio devem ser registrados.
- **Idempotência:** repetição da mesma requisição com a mesma chave/conteúdo
  não cria novo lançamento; chave reutilizada com conteúdo distinto gera
  conflito. Reprocessamento do evento não duplica agregados.
- **Resiliência:** worker parado não impede gravação; após restabelecimento,
  eventos são processados ou encaminhados à dead-letter para diagnóstico.
- **Segurança:** token inválido/expirado, scope insuficiente e tentativa de
  acesso cruzado entre contas devem ser rejeitados.
- **Integridade:** testar aritmética decimal, crédito/débito, data de negócio e
  consistência entre registros fonte e projeção.

Plano detalhado: [requisitos não funcionais](../requirements/non-functional.md).

## Decisões, trade-offs e evolução

| Decisão atual | Motivo | Custo/limitação | Evolução possível |
| --- | --- | --- | --- |
| Monólito modular + Clean Architecture | Limites de domínio com implantação e transações simples. | Escala/deploy compartilhados; disciplina de módulos necessária. | Separar deploys se carga, equipe ou domínio exigirem autonomia. |
| PostgreSQL como fonte de verdade e projeção | Transação ACID entre lançamento, idempotência e outbox; consultas agregadas compactas. | Worker e consultas competem pelo banco; requer índices, capacidade e manutenção. | Banco de leitura ou particionamento se medições justificarem. |
| Datas, retenção e cache | Data civil separada de timestamps UTC; logs por 30 dias; expurgo operacional elegível após 1 ano; TTL de cache padrão de 5 minutos. | Expurgo financeiro requer classificação legal e os dados de saldo não são cacheados por padrão. | Ajustar após volume, obrigações e SLOs serem acordados. |
| Outbox no PostgreSQL; sem broker externo | Não perde a intenção de consolidar entre commit do lançamento e envio da mensagem. Menos infraestrutura. | Polling e backlog ficam no banco; worker precisa operar e escalar adequadamente. | Publicador para broker durável mantendo outbox se houver fan-out/escala independentes. |
| Projeção diária assíncrona | Caminho HTTP de escrita não depende da consolidação; leitura não agrega todo o histórico. | Eventual consistency e estado pendente/atrasado visível. | Leitura forte ou reconstrução síncrona apenas se produto exigir e aceitar o custo. |
| Decimais `BRL` com duas casas | Contrato atual explícito e cálculo sem ponto flutuante binário. | Contrato não usa inteiros de centavos. | Migrar para centavos requer versão/compatibilidade de API e dados. |

## Questões em aberto

- Haverá múltiplos comerciantes/usuários por conta? Qual a regra de associação?
- Lançamentos retroativos são aceitos? Qual janela e como recalcular saldo?
- Como registrar estornos/compensações sem editar o histórico?
- Qual timezone determina fechamento e data de negócio se futuramente forem
  recebidos timestamps?
- Quais são p95/p99, disponibilidade, RPO/RTO e requisitos de trilha de auditoria?
- Qual IdP e qual topologia de stage/produção serão aprovados?
- Qual volume/retention justifica cache, broker externo ou separação de bancos?

Essas decisões devem ser fechadas antes de declarar metas operacionais ou
custos como compromissos. Consulte também a
[estimativa de custos](../operations/cost-estimate.md), que é referência de
planejamento. Retenção, timestamps e TTL estão detalhados nas ADRs
[0013](../adr/0013-retencao-e-expurgo-de-dados.md),
[0014](../adr/0014-datas-timestamps-e-indices.md) e
[0015](../adr/0015-ttl-e-uso-de-cache.md).

## Referências de arquitetura

- [Narrativa para apresentação](narrativa-apresentacao-arquitetura.md)
- [Blueprint completo do sistema](../system-blueprint-overview.md)
- [Diagramas C4 existentes](c4/README.md)
- [ADRs](../adr/README.md)
- [Arquitetura de implantação de referência](target-deployment.md)
