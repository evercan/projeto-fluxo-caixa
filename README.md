# Fluxo de Caixa

Aplicação demonstrativa para registrar créditos e débitos de comerciantes e
consultar o saldo consolidado por dia. A API Laravel mantém os lançamentos e a
outbox no PostgreSQL; um worker processa a consolidação de forma assíncrona. A
SPA Angular acessa os dados somente pela API.

## Executar localmente

Requisitos: Docker e Docker Compose. Na raiz do projeto:

```sh
cp backend/.env.example backend/.env
```

Configure `APP_KEY` e os parâmetros locais necessários. Para o IdP de
desenvolvimento, use a configuração descrita em
[`dev-environment/README.md`](dev-environment/README.md). Depois:

```sh
cd backend
docker-compose -f compose.yaml -f ../dev-environment/compose.yaml up --build -d
docker-compose -f compose.yaml -f ../dev-environment/compose.yaml run --rm app php artisan migrate --force
```

- SPA: <http://localhost:8080>
- API: <http://localhost:8000/api/v1>
- Swagger: <http://localhost:8080/api/v1/documentacao>
- Keycloak local: <http://localhost:8180>

Para parar os serviços, use `docker-compose -f compose.yaml -f
../dev-environment/compose.yaml down` na pasta `backend`. Os volumes são
preservados; `down -v` apaga os dados locais.

## Testes

```sh
cd frontend
npm ci
npm test
npm run build
```

Os testes backend devem ser executados na imagem Docker de desenvolvimento:

```sh
cd backend
docker-compose -f compose.yaml -f ../dev-environment/compose.yaml run --rm --no-deps app vendor/bin/phpunit --no-coverage
docker-compose -f compose.yaml -f ../dev-environment/compose.yaml run --rm --no-deps app vendor/bin/pint --test
```

O teste de carga local e as suas limitações estão em
[`dev-environment/README.md`](dev-environment/README.md). Ele não substitui o
ensaio autenticado de `/api/v1/daily-balances` descrito em
[`docs/requirements/non-functional.md`](docs/requirements/non-functional.md).

## Arquitetura e documentação

- [Blueprint da solução](docs/system-blueprint-overview.md)
- [Rastreabilidade dos critérios do desafio](docs/requirements/challenge-traceability.md)
- [Arquitetura C4](docs/architecture/c4/README.md)
- [Arquitetura de solução — C1 a C3, fluxos e apontamentos](docs/architecture/arquitetura-solucao.md)
- [Proposta de arquitetura evolutiva e revisão de complexidade](docs/architecture/proposta-arquitetura-evolutiva.md)
- [Feature de plataforma AWS evolutiva e entrega contínua](docs/features/aws-platform-evolution.md)
- [Narrativa para apresentação — arquitetura de solução](docs/architecture/narrativa-apresentacao-arquitetura.md)
- [Features funcionais](docs/features/README.md)
- [Requisitos não funcionais](docs/requirements/non-functional.md)
- [Contrato HTTP OpenAPI](docs/api/openapi.yaml)
- [Contrato interno do evento outbox](docs/events/README.md)
- [Decisões arquiteturais (ADRs)](docs/adr/README.md)
- [Fluxo GitFlow](docs/operations/gitflow.md)
- [Plano de segurança e operação](docs/operations/security-and-operations.md)
- [Runbook de produção](docs/operations/production-runbook.md)
- [Estimativa de custos](docs/operations/cost-estimate.md)

O backend é um monólito modular, decisão registrada na
[ADR-0002](docs/adr/0002-monolito-modular-laravel.md). Não há serviço externo
de mensageria: a outbox PostgreSQL é a fila durável e o worker a consulta.
Stage e produção não estão implantados; as arquiteturas e custos documentados
são uma referência de planejamento, não prova de operação produtiva.
