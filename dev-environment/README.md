# Ambiente local integrado

Este ambiente isolado adiciona Keycloak ao Compose do projeto e configura um
realm local com uma conta demonstrativa. O realm emite tokens de desenvolvimento
para a SPA e para a API; não use estes dados fora da máquina local.

## Pré-requisitos

- Docker Engine e Docker Compose (`docker-compose --version` ou
  `docker compose version`).
- Portas locais 5433, 8000, 8080 e 8180 livres.

## Subir

Na raiz do repositório, crie a configuração inicial do backend se ainda não
existir:

```sh
cp backend/.env.example backend/.env
```

Entre na pasta `backend` para que o Compose leia as variáveis desse `.env`:

```sh
cd backend
```

Use `docker-compose` (ou troque o comando por `docker compose` se tiver o
plugin v2):

```sh
docker-compose -f compose.yaml -f ../dev-environment/compose.yaml up --build -d
```

Se `APP_KEY` estiver vazio em `backend/.env`, gere uma chave:

```sh
docker-compose -f compose.yaml -f ../dev-environment/compose.yaml \
  run --rm app php artisan key:generate --show
```

Copie o valor exibido para `APP_KEY` em `backend/.env`. Depois aplique as
migrations e inicie novamente os serviços:

```sh
docker-compose -f compose.yaml -f ../dev-environment/compose.yaml \
  run --rm app php artisan migrate --force

docker-compose -f compose.yaml -f ../dev-environment/compose.yaml up -d
```

Na primeira inicialização, espere o Keycloak importar o realm. Consulte o
andamento com:

```sh
docker-compose -f compose.yaml -f ../dev-environment/compose.yaml logs -f keycloak
```

## Acessar

- Aplicação: <http://localhost:8080>
- Keycloak: <http://localhost:8180>
- Swagger da API: <http://localhost:8080/api/v1/documentacao>
- Console administrativo: <http://localhost:8180/admin> (`admin` /
  `local-admin-only`)
- API: <http://localhost:8000/api/v1/health/live>

Na aplicação, clique em **Entrar** e use `demo` / `demo123`. Essa conta tem a
claim `account_id` e os scopes `ledger:read`, `ledger:write` e `balances:read`.
Os dados ficam no PostgreSQL local e podem ser consultados e alterados pela
interface.

## Simulação local de carga

Com a stack integrada em execução, rode da raiz do repositório:

```sh
python3 dev-environment/stress_test.py http://127.0.0.1:8000/api/v1/health/ready
python3 dev-environment/stress_test.py http://127.0.0.1:8080/health
```

O perfil padrão sobe progressivamente para 10, 25 e 50 req/s por 10 segundos
em cada etapa. O script aceita somente destinos localhost/loopback, faz apenas
requisições GET, para uma rota se a etapa anterior exceder 5% de erros e exibe
latência p50/p95/p99. `health/ready` exercita API e consulta curta ao
PostgreSQL; esse ensaio não substitui carga autenticada do endpoint de
consolidados nem define metas de latência.

O cliente OIDC é público, usa Authorization Code + PKCE (S256) e não tem
`client_secret`. A API valida assinatura RS256, emissor, audiência, expiração,
claim de conta e scopes nos tokens emitidos pelo Keycloak.

Para medir a rota protegida de consolidados, obtenha um access token válido no
ambiente local e mantenha-o somente em variável de ambiente:

```sh
export STRESS_TEST_BEARER_TOKEN='TOKEN_LOCAL'
python3 dev-environment/stress_test.py \
  'http://127.0.0.1:8000/api/v1/daily-balances?from=2026-12-01&to=2026-12-02' \
  --rates 10,25,50 --duration 60 \
  --output artifacts/daily-balances-load.json
unset STRESS_TEST_BEARER_TOKEN
```

Esse perfil executa até 60 segundos por etapa (3 minutos no total) e permite
no máximo 5% de respostas não-2xx/falhas de rede. O script não cria lançamentos
nem mede carga de escrita. Registre também recursos da máquina, backlog/idade
da outbox e latências do Prometheus/Grafana durante o ensaio. O JSON registra
taxa oferecida/concluída, códigos, falhas e p50/p95/p99; não inclui o token.
Use volume de consolidados representativo e anexe as métricas de recursos e
backlog ao relatório antes de considerar o requisito comprovado. O token não é
impresso pelo script; não o coloque na linha de comando ou em logs.

## Parar e reiniciar

Na pasta `backend`:

```sh
docker-compose -f compose.yaml -f ../dev-environment/compose.yaml down
```

Os volumes mantêm PostgreSQL, Redis e Keycloak entre reinícios. Para remover os
dados, use `down -v`; isso apaga os dados locais do banco, do Keycloak e da fila.

Para executar Angular fora do Docker em `http://localhost:4200`, rode
`npm ci && npm start` em `frontend`. O realm também permite esse redirect e a
origem já está incluída no CORS do backend.
