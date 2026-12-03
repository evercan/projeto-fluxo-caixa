# Narrativa de apresentação — Arquitetura de solução

> Roteiro de apoio para apresentar o projeto Fluxo de Caixa. Os links levam às
> decisões, contratos e diagramas que sustentam cada parte da narrativa.
>
> **Estado da solução:** documentação revisada em 2026-12-03. O código e a
> execução local estão implementados; a escolha do provedor OIDC e a
> implantação cloud ainda estão pendentes. O alvo está definido: AWS EKS para
> produção, GCP GKE Standard para stage e EKS de plataforma em AWS; não é uma
> implantação ativa.

## Mensagem central

O Fluxo de Caixa registra movimentos financeiros com segurança contra
duplicidade e disponibiliza uma visão diária eficiente. O lançamento é a
fonte de verdade; o consolidado é uma projeção derivada, atualizada de forma
assíncrona. Essa escolha mantém a gravação simples e confiável, ao custo de
uma janela de consistência eventual que precisa ser visível para o usuário e
monitorada pela operação.

## Roteiro sugerido

### 1. Problema e objetivo

“A aplicação permite que um comerciante registre créditos e débitos e consulte
seus movimentos e saldos por dia. A prioridade arquitetural é preservar o
histórico financeiro e permitir que a consulta do consolidado continue
eficiente mesmo quando o histórico cresce.”

O escopo funcional cobre criação e consulta de lançamentos, isolamento por
conta, idempotência e consulta dos agregados diários. Lançamentos confirmados
não são editados ou apagados silenciosamente; correções futuras devem ser
movimentos auditáveis próprios.

- [Feature de lançamentos](../features/ledger-entries.md)
- [Feature de consolidação diária](../features/daily-consolidation.md)
- [Rastreabilidade dos critérios do desafio](../requirements/challenge-traceability.md)

### 2. Contexto e fronteiras

“O usuário opera pela SPA Angular. A SPA chama uma API REST Laravel; não acessa
o banco diretamente. A identidade é delegada a um provedor OIDC externo. O
backend valida o token e aplica autorização por escopo e por conta.”

Essa fronteira mantém regras de negócio e acesso a dados no backend. A SPA usa
Authorization Code com PKCE e encaminha `/api/` pela mesma origem. O provedor
OIDC concreto ainda deve ser escolhido e configurado para cada ambiente.

- [Diagrama C4 nível 1 — contexto](c4/level-1-system-context.md)
- [Diagrama C4 nível 2 — containers](c4/level-2-containers.md)
- [ADR-0004 — OAuth 2.0 / OIDC](../adr/0004-autenticacao-oauth-oidc.md)
- [ADR-0010 — SPA Angular e proxy same-origin](../adr/0010-spa-angular-e-proxy-same-origin.md)

### 3. Estrutura da solução

“O backend é um monólito modular em Laravel, dividido por responsabilidades
como Ledger e DailyBalance e organizado com Clean Architecture. API e worker
são processos separados que usam o mesmo artefato de aplicação. Essa estrutura
mantém uma implantação simples neste estágio e permite separar serviços mais
tarde se escala, autonomia de equipes ou limites de domínio justificarem esse
custo.”

PostgreSQL é a fonte transacional dos lançamentos, da idempotência, da outbox e
da projeção diária. Redis apoia cache de chaves JWKS e rate limiting
compartilhado. O worker não recebe tráfego HTTP; sua responsabilidade é
processar eventos persistidos e atualizar a projeção.

- [Diagrama C4 nível 3 — componentes da API](c4/level-3-api-components.md)
- [ADR-0001 — Clean Architecture](../adr/0001-clean-architecture-no-backend.md)
- [ADR-0002 — monólito modular Laravel](../adr/0002-monolito-modular-laravel.md)
- [ADR-0003 — PostgreSQL](../adr/0003-postgresql-como-banco-relacional.md)

### 4. Fluxo crítico: lançamento até consolidado

“Ao receber uma criação, a API valida identidade, escopo, conta e dados. A
chave `Idempotency-Key` faz com que uma repetição da mesma intenção não crie
um segundo lançamento. Em uma única transação PostgreSQL, a API grava o
lançamento, o registro de idempotência e o evento que solicita a atualização do
consolidado. Só então confirma a criação ao cliente.”

“Um worker reivindica o evento da outbox, atualiza o agregado por conta,
moeda e data de negócio e marca o evento como processado. O consumidor é
idempotente: repetição do evento não soma o lançamento novamente. A consulta
do consolidado lê essa projeção e informa quando ela foi atualizada.”

O resultado é consistência forte na gravação do lançamento e da intenção de
processá-lo, com consistência eventual entre o lançamento e o agregado. Se o
worker parar, o lançamento continua registrado enquanto PostgreSQL estiver
disponível; o atraso deve aparecer como backlog/defasagem e ser recuperável.

- [Fluxo no blueprint do sistema](../system-blueprint-overview.md)
- [ADR-0006 — idempotência e outbox transacional](../adr/0006-idempotencia-e-outbox-transacional.md)
- [ADR-0007 — consolidação diária assíncrona](../adr/0007-agregacao-diaria-assincrona.md)
- [Contrato interno da outbox](../events/README.md)
- [Schema do evento v1](../events/ledger-entry-registered.v1.schema.json)

### 5. Contratos e integração

“A interface externa é uma API REST versionada e descrita em OpenAPI. As
operações têm contratos explícitos de autenticação, validação, resposta e
erro. O evento da outbox tem schema versionado, mas é interno: não há broker
nem publicação para consumidores externos.”

Operações principais: `POST /entries` para criar, `GET /entries` para
consultar histórico e `GET /daily-balances` para consultar os agregados. A
criação exige `ledger:write` e `Idempotency-Key`; leitura de lançamentos exige
`ledger:read`; consulta de saldo exige `balances:read`.

- [Contrato OpenAPI](../api/openapi.yaml)
- [Contrato e compatibilidade do evento](../events/README.md)
- [ADR-0005 — API versionada e OpenAPI](../adr/0005-api-rest-versionada-com-openapi.md)

### 6. Segurança, resiliência e observabilidade

“O desenho aplica autenticação OIDC, autorização por escopo e isolamento por
conta em cada acesso. A API não confia em um identificador de conta fornecido
livremente pelo cliente. Segredos ficam fora do código e das imagens; em
stage/produção, tráfego e conexões de serviço devem usar TLS.”

“A outbox permite recuperar trabalho após falha do worker. Tentativas,
backoff e dead-letter dão suporte ao tratamento de eventos que falham. A
operação observa saúde da API e do banco, taxa de erro, latência, backlog e
idade da outbox, retries e dead letters. Os SLOs-alvo estão definidos no
ADR-0017; falta demonstrá-los com execução de carga, alertas externos e
exercícios de recuperação. A instrumentação de tracing distribuído permanece
parcial.”

- [Segurança e operação](../operations/security-and-operations.md)
- [Requisitos não funcionais](../requirements/non-functional.md)
- [ADR-0009 — segurança da API](../adr/0009-seguranca-api-owasp.md)
- [ADR-0011 — observabilidade local](../adr/0011-observabilidade-local-open-telemetry.md)

### 7. Requisitos de qualidade e validação

“O requisito obrigatório é sustentar 50 requisições por segundo no consolidado,
com perda máxima de 5%. O alvo operacional é mais exigente: 30 minutos, p95 de
até 500 ms, p99 de até 1 segundo e erro de serviço de até 1%. A disponibilidade
alvo da API é 99,9% ao mês. Ainda precisamos executar o ensaio autenticado e
medir banco, Redis, recursos Kubernetes e atraso do worker.”

Integridade monetária, histórico auditável, isolamento de dados, idempotência e
recuperação da projeção são critérios funcionais e de qualidade. As metas estão
definidas como decisões-alvo, ainda sem evidência de execução.

- [Requisitos não funcionais e plano de validação](../requirements/non-functional.md)
- [Rastreabilidade do desafio](../requirements/challenge-traceability.md)

### 8. Implantação e custo

“A execução reproduzível local usa Docker Compose. A arquitetura-alvo usa AWS
São Paulo para produção e GCP São Paulo para stage, ambos em Kubernetes, com
um EKS separado para Rancher e Jenkins. Isso padroniza a plataforma de execução
entre os ambientes e permite ensaiar o mesmo artefato; adiciona custo de dois
provedores e operação multi-cluster. Stage GCP não é DR de produção. A topologia
está documentada, mas ainda não foi provisionada.”

A faixa de custo mensal documentada é uma estimativa preliminar para um
ambiente produtivo pequeno, não uma cotação. Dimensionamento e custo precisam
ser recalculados após ensaio de carga e decisões sobre disponibilidade,
retenção, backup e ambientes adicionais.

- [Arquitetura-alvo de implantação](target-deployment.md)
- [Estimativa de custos](../operations/cost-estimate.md)
- [ADR-0008 — execução conteinerizada por ambiente](../adr/0008-execucao-dockerizada-por-ambiente.md)

## Decisões de arquitetura em uma página

| Tema | Definição atual | Motivo e consequência | Referência |
| --- | --- | --- | --- |
| Estilo do backend | Monólito modular com Clean Architecture | Menos complexidade de deploy e limites explícitos entre domínio e infraestrutura; serviços independentes podem ser avaliados quando houver necessidade concreta. | [ADR-0001](../adr/0001-clean-architecture-no-backend.md), [ADR-0002](../adr/0002-monolito-modular-laravel.md) |
| Persistência | PostgreSQL como fonte transacional | Transação atômica para movimento, idempotência e outbox; exige operação e dimensionamento do banco. | [ADR-0003](../adr/0003-postgresql-como-banco-relacional.md) |
| Mensageria | Outbox transacional no PostgreSQL e worker; sem broker externo | Evita a janela de perda entre commit e publicação e reduz componentes; cria dependência de operação do worker e monitoramento de backlog. | [ADR-0006](../adr/0006-idempotencia-e-outbox-transacional.md) |
| Consistência | Lançamento/outbox atômicos; projeção diária eventual e idempotente | Escrita durável sem esperar consolidação e leitura agregada eficiente; interface deve expor atualização/defasagem. | [ADR-0007](../adr/0007-agregacao-diaria-assincrona.md) |
| API | REST versionada com OpenAPI e Problem Details | Contrato explícito para consumidores e erros; mudanças devem preservar compatibilidade ou versionar. | [OpenAPI](../api/openapi.yaml), [ADR-0005](../adr/0005-api-rest-versionada-com-openapi.md) |
| Identidade | OIDC; SPA usa Authorization Code + PKCE | Delegação de autenticação e API como ponto de autorização; IdP e configuração de ambientes pendentes. | [ADR-0004](../adr/0004-autenticacao-oauth-oidc.md) |
| Frontend | SPA Angular em origem única com proxy `/api/` | Separação entre UI e API com integração same-origin; configuração OIDC continua necessária por ambiente. | [ADR-0010](../adr/0010-spa-angular-e-proxy-same-origin.md) |
| Implantação | Docker Compose local; AWS EKS prod, GCP GKE Standard stage, EKS plataforma | Alvo multi-cloud escolhido, ainda não provisionado; aumenta custo e exige operação multi-cluster. | [Compose](../../backend/compose.yaml), [alvo](target-deployment.md), [ADR-0017](../adr/0017-operacao-de-producao-aws.md) |

## Perguntas que a apresentação deve responder

1. **O que garante que o lançamento não se perde?** PostgreSQL confirma o
   lançamento e a outbox na mesma transação; a atualização pode ser retomada.
2. **O que acontece com uma repetição do cliente?** A chave de idempotência
   devolve o resultado original para o mesmo conteúdo e rejeita reutilização
   incompatível.
3. **Por que o saldo não é atualizado dentro da requisição?** Para manter a
   criação independente da disponibilidade do worker e evitar recalcular o
   histórico em toda leitura; a contrapartida é consistência eventual.
4. **Como se evita somar duas vezes?** O processamento do evento e a atualização
   da projeção são idempotentes e transacionais.
5. **Há Kafka, RabbitMQ ou SQS?** Não na solução atual; a outbox PostgreSQL é a
   fila durável interna. Broker externo só faria sentido com novos requisitos
   de escala, distribuição ou consumo independente.
6. **O que está pronto para produção?** Há código e stack local. O desenho cloud,
   metas e runbook estão definidos, mas IdP, infraestrutura, pipeline, scans,
   testes de carga/DR, alertas externos e tracing completo ainda são pendências.

## Pendências que devem ser declaradas

- Escolher e configurar o provedor OIDC por ambiente.
- Executar ensaio de carga com perfil/duração e critério de perda definidos.
- Executar exercícios de RPO/RTO e restauração de backup.
- Validar carga autenticada na consulta de consolidado e dimensionar recursos.
- Provisionar arquitetura stage/prod aprovada e validar segurança, alertas,
  runbooks e custo real.
- Completar tracing distribuído e destino de alertas externos.

## Índice de documentação do projeto

- [Blueprint completo](../system-blueprint-overview.md)
- [Arquitetura C4](c4/README.md)
- [ADRs](../adr/README.md)
- [Requisitos](../requirements/README.md)
- [Contratos HTTP](../api/openapi.yaml) e [evento](../events/README.md)
- [Segurança e operação](../operations/security-and-operations.md)
- [Estimativa de custos](../operations/cost-estimate.md)
