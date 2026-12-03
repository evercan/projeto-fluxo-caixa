# Fluxo de Caixa — Backend

API REST em Laravel 13 com PHP 8.4, PostgreSQL e Clean Architecture pragmática.
O contrato HTTP está em [`../docs/api/openapi.yaml`](../docs/api/openapi.yaml),
com features em [`../docs/features/`](../docs/features/) e NFRs em
[`../docs/requirements/non-functional.md`](../docs/requirements/non-functional.md).

## Capacidades implementadas

- Registrar créditos e débitos vinculados à conta identificada no access token.
- Consultar lançamentos por intervalo, tipo e página.
- Consultar créditos, débitos e saldo diário, incluindo status pendente quando
  um lançamento ainda aguarda consolidação.
- Persistir lançamento, chave de idempotência e evento outbox na mesma
  transação PostgreSQL.
- Processar outbox em worker separado, com lock concorrente, idempotência,
  retentativa exponencial e dead-letter após limite configurável.
- Verificar liveness e readiness em `/api/v1/health/live` e
  `/api/v1/health/ready`.
- Registrar eventos HTTP concluídos em JSON com rota, status, duração, classe
  de tráfego e correlation ID para consulta local no Loki.
- Expor agregados da outbox em `/api/metrics` para scrape Prometheus; o Nginx
  restringe o endpoint a redes privadas e a resposta não contém IDs financeiros.

## Arquitetura

- `app/Domain`: entidades, tipo do lançamento, dinheiro e exceções de domínio.
- `app/Application`: casos de uso e portas para persistência e identidade.
- `app/Infrastructure`: Laravel HTTP, OAuth/OIDC, Eloquent, PostgreSQL e outbox.
- `routes/api.php`: adaptador HTTP versionado.

O domínio não depende de Eloquent. PostgreSQL usa valores `NUMERIC` para manter
precisão monetária. O worker atualiza o consolidado via upsert e marca o evento
processado dentro da mesma transação.

## Requisitos locais

- Docker Engine e Docker Compose (plugin v2 ou `docker-compose` v1.29+).
- PHP/Composer locais não são necessários para executar; o container usa
  PHP-FPM 8.4. O projeto requer Laravel 13, compatível com PHP 8.4.

## Executar em desenvolvimento

Na pasta `backend`:

```bash
cp .env.example .env
```

Gere uma chave e copie o resultado para `APP_KEY` no arquivo `.env`:

```bash
docker-compose run --rm app php artisan key:generate --show
```

Configure `OIDC_ISSUER`, `OIDC_AUDIENCE` e `OIDC_JWKS_URL` para um provedor
OAuth 2.0/OIDC de desenvolvimento. O token precisa conter `account_id` como UUID
e os scopes necessários (`ledger:read`, `ledger:write`, `balances:read`). O
backend valida assinatura RS256 por JWKS, emissor, audiência, expiração e scopes.

Suba o PostgreSQL, aplique migrations e inicie API, Nginx e worker:

```bash
docker-compose up -d db
docker-compose run --rm app php artisan migrate --force
docker-compose up --build -d
```

O Compose também sobe a SPA integrada em `http://localhost:8080`; chamadas
`/api/v1` são encaminhadas internamente ao Nginx da API. A API continua
disponível diretamente em `http://localhost:8000` para ferramentas locais.
PostgreSQL fica exposto apenas em
`127.0.0.1:5433` por padrão (ajuste `DB_FORWARD_PORT` no `.env` se necessário);
Redis permanece na rede interna do Compose. Swagger/OpenAPI está versionado em
`../docs/api/openapi.yaml` e a documentação interativa fica em
`http://localhost:8000/api/v1/documentacao` (também disponível pela SPA em
`http://localhost:8080/api/v1/documentacao`).

A interface carrega o YAML sem cache e não mantém uma cópia separada. Depois de
alterar o contrato, reconstrua a imagem da API para publicar a mesma versão do
backend:

```bash
docker-compose -f compose.yaml -f ../dev-environment/compose.yaml \
  up --build -d app web
```

Comandos úteis:

```bash
docker-compose logs -f app web worker db
docker-compose exec app php artisan migrate:status
docker-compose exec app php artisan outbox:work --once
docker-compose exec app php artisan outbox:requeue-dead-letter
docker-compose down
```

## Testes, coverage e PSR-12

O target de desenvolvimento instala Xdebug com modo desligado por padrão. A
execução de coverage o habilita somente no processo de testes. O relatório mede
linhas, branches e paths do código em `app/`, e grava HTML em
`coverage/html/`, Clover em `coverage/clover.xml` e o resumo no terminal.
Coverage fica fora da imagem de produção.

Na pasta `backend`, construa a imagem de desenvolvimento e rode:

```bash
docker-compose build app
docker-compose run --rm --no-deps app vendor/bin/phpunit
docker-compose run --rm --no-deps app sh -lc 'XDEBUG_MODE=coverage vendor/bin/phpunit'
docker-compose run --rm --no-deps app vendor/bin/pint --test
```

Para exercitar transações, migrations, locks, constraints e SQL PostgreSQL em
um banco descartável isolado (sem usar o banco de desenvolvimento), execute na
pasta `backend`:

```sh
docker-compose -f compose.yaml -f compose.test.yaml run --rm test
```

O serviço `db-test` usa `tmpfs` e credenciais exclusivas de teste; seus dados
desaparecem quando o container termina. Os testes de integração ficam em
`tests/Integration/` e são carregados por `phpunit.pgsql.xml`.

O último comando verifica PSR-12. Para formatar os arquivos, rode
`docker-compose run --rm --no-deps app vendor/bin/pint`. Para que os relatórios
sejam escritos no workspace, monte a pasta no container:

```bash
docker-compose run --rm --no-deps \
  -v ./coverage:/var/www/html/coverage \
  -v ./bootstrap/cache:/var/www/html/bootstrap/cache \
  -v ./storage:/var/www/html/storage \
  -u "$(id -u):$(id -g)" \
  -e XDEBUG_MODE=coverage \
  app vendor/bin/phpunit
```

## Ambientes

- **dev:** use `.env.example`, Docker Compose local e credenciais de IdP de
  desenvolvimento. A senha de banco `local-dev-only` é somente local.
- **stage:** construa a mesma imagem com `APP_BUILD_ENV=production`, injete
  `APP_KEY`, banco, Redis, OIDC e origens CORS por secret manager/ambiente. Use
  recursos de stage dedicados, `APP_DEBUG=false`, `DB_SSLMODE=require`, Redis
  com TLS e TLS no ingress.
- **prod:** promova a imagem imutável validada em stage; injete secrets em
  runtime, use PostgreSQL gerenciado/HA, Redis compartilhado, backups testados,
  TLS, `APP_DEBUG=false` e migrations em etapa controlada do deploy. Não use
  volumes de código nem credenciais de desenvolvimento.

O arquivo `compose.yaml` fornece topologia de desenvolvimento. Ele não publica
uma topologia de produção completa, pois provedor cloud, ingress, secrets,
backup e disponibilidade ainda dependem de decisões de implantação.

## Autenticação e limites

A emissão de tokens é responsabilidade do IdP escolhido. A SPA usa Authorization
Code + PKCE; API recebe access token Bearer. Nenhum token de teste ou segredo do
IdP é armazenado neste repositório. CORS usa `CORS_ALLOWED_ORIGINS` com origens
explícitas.

O limite inicial do consolidado é 6000 chamadas/minuto por conta, permitindo
folga sobre a meta de 50 req/s; leituras de lançamentos e escritas têm limites
próprios configuráveis.
Redis compartilha o estado dos limites entre réplicas da API.
Isso é proteção por janela de minuto, não substitui teste de carga nem garante
latência/throughput de produção. O requisito de até 5% de perda precisa de
janela e definição operacional acordadas.

## Operação

- `health/live` verifica apenas que o processo responde.
- `health/ready` executa uma consulta curta ao PostgreSQL; não depende do worker.
- `outbox:work` é executado separadamente e seus eventos mortos ficam marcados
  em `outbox_events.dead_lettered_at`, com último erro para investigação. Use
  `outbox:requeue-dead-letter [eventId]` após corrigir a causa para reprocessar.
- Logs incluem `X-Correlation-ID`; não registre tokens nem dados financeiros.
- Use a especificação OpenAPI como contrato; mudanças de API devem atualizar o
  YAML e serem compatíveis com frontend/consumidores.
