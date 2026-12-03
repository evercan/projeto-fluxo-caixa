---
name: backend-implementation
description: Implementa a aplicação backend do fluxo de caixa em PHP 8.4 e Laravel, com padrões PHP, PostgreSQL, Docker, OAuth, health checks e testes.
metadata:
  short-description: Implementação PHP e Laravel
---

# Implementação da aplicação backend

Use esta skill para criar ou modificar código PHP/Laravel. Para decisões de
domínio, topologia, segurança e requisitos não funcionais, consulte
`backend-architecture`.

## Stack e regras PHP

- Use Laravel compatível com PHP 8.4. “Laravel 8.4” neste projeto significa
  Laravel executando em PHP 8.4, não necessariamente Laravel Framework 8.x.
  Preserve a versão definida no projeto e `composer.lock`.
- Use Composer com autoload PSR-4 explícito; namespace, diretório e nome de
  classe devem corresponder. Não use autoload classmap para código próprio sem
  justificativa.
- Siga PSR-12. Use `declare(strict_types=1)` quando compatível com os padrões
  do projeto; declare tipos de parâmetro e retorno e prefira imutabilidade
  quando fizer sentido.
- Mantenha regras em classes de domínio/casos de uso que possam ser testadas
  sem iniciar Laravel. Controllers, Eloquent models, Form Requests, jobs e
  middleware são adaptadores; não concentram regras financeiras.
- Use DTOs/commands para fronteiras de aplicação quando melhorarem clareza.
  Não faça entidades de domínio estenderem models Eloquent.
- Não use `float` para dinheiro. Use value object/decimal exato e mantenha
  representação sem perda nas fronteiras HTTP e PostgreSQL.
- Prefira APIs e dependências mantidas compatíveis com PHP 8.4. Evite helpers
  globais ou abstrações genéricas sem necessidade.

## Organização e regras funcionais

- Organize código por capacidade/domínio e camada, sem obrigar uma árvore de
  pastas única. Preserve separação Domain, Application, Interface Adapters e
  Infrastructure e faça bindings no container Laravel.
- `Ledger`: registre crédito/débito com valor positivo, moeda, data de negócio,
  descrição, comerciante/conta e timestamps. Crédito aumenta e débito reduz
  saldo.
- `DailyBalance`: consolide créditos, débitos e saldo líquido por conta/data;
  indique `updated_at` e estado de atualização.
- Lançamentos confirmados são imutáveis; correções por lançamento compensatório
  auditável. Timestamps em UTC; data de negócio usa timezone da conta.
- Grave lançamento e outbox na mesma transação. Consumidores devem ser
  idempotentes. Configure retentativas/backoff e reprocessamento sem duplicar
  efeitos.
- Use PostgreSQL como banco suportado. Crie migrations reversíveis,
  constraints, índices por conta/data e transações apropriadas. Teste
  comportamentos específicos em PostgreSQL, não dependa apenas de SQLite.
- Use `business_date DATE` para data de negócio e `TIMESTAMPTZ` UTC para
  instantes. Não crie colunas `created_date`/`created_time` para decompor o mesmo
  instante. Baseie índices nas consultas reais e preserve migrações compatíveis.
- Respeite [ADR-0013](../../../docs/adr/0013-retencao-e-expurgo-de-dados.md):
  logs de produção por 30 dias; expurgo após 1 ano só para dados operacionais
  elegíveis/concluídos. Não apague lançamentos nem idempotência ligada a eles;
  não apague outbox pendente/dead-letter. Expurgo de outbox processada depende
  de reconciliação e capacidade testada de reconstruir a projeção.
- TTL padrão de cache de aplicação é 300 segundos para dados não financeiros.
  Declare TTL em cada chave; não cacheie lançamentos ou saldos por padrão. Cache
  é descartável e jamais fonte de verdade.
- Exija `Idempotency-Key` nas escritas e documente os resultados para retry e
  colisão. Use paginação limitada e validação de intervalos no servidor.

## API, OAuth e health checks

- Implemente a API conforme `docs/api/openapi.yaml`; mantenha documentação e
  respostas reais em sincronia. Use `/api/v1`, JSON e erros estáveis (Problem
  Details ou padrão documentado).
- Valide access tokens OIDC pelo JWKS, emissor, audiência, expiração e scopes.
  Aplique autorização da conta em cada caso de uso. Não registre tokens ou
  dados financeiros sensíveis.
- Implemente `GET /api/v1/health/live` sem dependências externas e
  `GET /api/v1/health/ready` verificando dependências síncronas essenciais com
  timeout curto. Não inclua detalhes internos no corpo.
- Falha do worker/fila de consolidação não deve marcar API inteira como
  indisponível quando gravação e outbox em PostgreSQL seguem funcionais. Tenha
  health separado para worker quando a plataforma suportar.
- Configure `HEALTHCHECK` Docker coerente com o processo e probes de
  liveness/readiness no deploy. Não confunda status do container com status do
  endpoint de negócio.

## Docker e configuração

- Forneça execução local por Docker Compose para API, PostgreSQL e worker/fila
  necessários. Use build reproduzível, multi-stage quando apropriado, usuário
  não-root e somente extensões PHP necessárias.
- Separe configuração de `dev`, `stage` e `prod`. Stage deve validar a
  configuração próxima à produção; produção sem debug, com TLS, secrets
  externos, backup e processo controlado de migrations.
- Injete secrets em runtime; não inclua `.env`, credenciais ou chaves em imagem,
  repositório ou logs. Evite portas públicas e mounts de desenvolvimento em
  produção.
- Documente comandos para build, start/stop, migrations, worker, health e logs.

## Testes e coverage

- Use PHPUnit conforme a versão Laravel. Teste unitariamente entidades,
  objetos de valor e casos de uso sem banco/framework quando possível.
- Use testes de integração/feature com PostgreSQL containerizado para
  migrations, constraints, repositórios, controllers, transações e outbox.
- Cubra autorização OAuth e isolamento multi-tenant, idempotência, concorrência,
  reprocessamento, falhas de dependência e health live/ready.
- Configure coverage em CI via Xdebug ou PCOV; publique cobertura de linhas e
  branches. Meta inicial: pelo menos 80% de linhas em domínio e aplicação,
  cobrindo explicitamente regras financeiras e fluxos críticos. Não aumente
  percentual com testes artificiais ou exclusões indevidas.
- Mantenha lint PSR-12 e análise estática adotada pelo projeto executáveis no
  ambiente Docker. Não declare execução de teste, coverage ou deploy sem
  evidência.
