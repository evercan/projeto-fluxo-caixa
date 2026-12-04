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

Para ensaios mais longos que a validade do access token, configure também
`STRESS_TEST_REFRESH_TOKEN` com um refresh token da mesma sessão OIDC. O
gerador renova o access token 30 segundos antes do vencimento e acompanha a
rotação do refresh token em memória. Para o Keycloak deste ambiente, o endpoint
e o client ID locais já são os padrões; em outro IdP, informe
`STRESS_TEST_TOKEN_URL` e `STRESS_TEST_CLIENT_ID`. Nenhum token é impresso ou
gravado no relatório.

O perfil reproduzível do requisito NFR-PERF-01 aplica 50 req/s por 30 minutos
e valida: todas as respostas 2xx, erro de serviço ≤ 1% (5xx, timeout e erro de
rede), p95 ≤ 500 ms e p99 ≤ 1 s. Ele para com código diferente de zero quando
algum critério falha. O relatório registra o critério esperado e o resultado
de cada etapa:

```sh
export STRESS_TEST_BEARER_TOKEN='TOKEN_LOCAL'
python3 dev-environment/stress_test.py \
  'http://127.0.0.1:8000/api/v1/daily-balances?from=2026-12-01&to=2026-12-02' \
  --profile nfr-perf-01 \
  --output artifacts/daily-balances-nfr-perf-01.json
unset STRESS_TEST_BEARER_TOKEN
```

O teste é somente leitura e não mede carga de escrita. Use uma conta de teste
com volume de consolidados representativo. Para que a evidência seja completa,
registre no mesmo intervalo e anexe ao JSON: ambiente/região e sizing; CPU e
memória da API/worker; CPU, memória, conexões e consultas lentas do PostgreSQL;
backlog e idade máxima da outbox; e métricas de requisições/latência do
Prometheus/Grafana. Um teste local ou em `us-east-1` ajuda a detectar regressões,
mas não comprova a meta de latência brasileira: a comprovação de produção exige
setup representativo em `sa-east-1`. O token não é impresso nem incluído no
relatório; não o coloque na linha de comando ou em logs.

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
