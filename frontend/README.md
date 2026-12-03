# Fluxo Caixa Web

SPA Angular para registrar lançamentos e consultar consolidados da conta. A API Laravel é a única fronteira de dados financeiros.

## Desenvolvimento

Requisitos: Node.js 22 e npm.

```sh
npm ci
npm start
```

A aplicação fica em `http://localhost:4200`. Configure `apiBaseUrl`, `oidcAuthority` e `oidcClientId` em `src/environments/environment.ts` para o ambiente local. O client OIDC é público; nunca adicione `client_secret` ao bundle. Cadastre no provedor a redirect URI `http://localhost:4200/` e habilite Authorization Code + PKCE. O issuer de exemplo precisa ser substituído pelo provedor definido pela equipe.

## Docker

Para subir frontend, API, PostgreSQL, Redis e worker integrados, configure
`backend/.env` conforme `backend/README.md` e execute na pasta `backend`:

```sh
docker compose up --build
```

A SPA fica em `http://localhost:8080` e encaminha `/api/*` ao Nginx da API na
rede privada do Compose. Assim, o navegador usa a URL relativa `/api/v1` e não
precisa de CORS nesse fluxo local. `/health` verifica somente a entrega dos
assets. Para executar a SPA isolada, configure `apiBaseUrl` para uma API
acessível pelo navegador e permita a origem correspondente em CORS.

O Dockerfile usa build multi-stage, executa Nginx como usuário não root e entrega fallback para rotas SPA. `dev`, `stage` e `prod` devem usar URLs e redirect URIs próprias. As configurações compiladas são públicas e stage/prod devem usar TLS no ingress. Configure CSP no hosting incluindo somente as origens necessárias do IdP e da API. Os headers de segurança básicos são enviados pelo Nginx.

## Arquitetura

A aplicação frontend segue uma separação pragmática entre regras de apresentação,
casos de uso, contratos de domínio e integrações externas:

- `src/app/pages/`: páginas e componentes de tela, incluindo dashboard,
  formulários e estados de carregamento/erro.
- `src/app/domain/`: tipos, modelos e regras puras do domínio do frontend,
  como lançamentos, saldos, períodos e estados de consolidação.
- `src/app/application/`: casos de uso e serviços de aplicação que coordenam
  ações da interface, validações e chamadas aos adaptadores.
- `src/app/infrastructure/`: adaptadores HTTP, autenticação OIDC, interceptors
  e integração com a API Laravel.
- `src/environments/`: configuração por ambiente, como URL da API, issuer OIDC
  e client ID. Essas configurações são públicas no bundle; nunca incluir
  `client_secret`.
- `src/app/app.routes.ts` e `src/app/app.config.ts`: composição da aplicação,
  rotas e providers Angular.

O frontend não acessa PostgreSQL, Redis ou qualquer persistência diretamente. A
API Laravel é a única fronteira para dados financeiros. O login usa
Authorization Code + PKCE; o access token é enviado como Bearer somente para a
API configurada. A separação não cria microfrontends nem módulos independentes:
é uma organização interna da SPA para manter regras e integrações testáveis.

## Fluxos disponíveis

- Consulta paginada de lançamentos com filtro de período e busca local.
- Consulta de consolidados diários com sinalização de estado pendente e última atualização.
- Criação de crédito ou débito com validação decimal, UUID `Idempotency-Key` e aviso de consistência eventual.
- Login por Authorization Code + PKCE com `angular-auth-oidc-client`; token de acesso Bearer enviado somente à API configurada.

O endpoint de consolidação aceita intervalo e paginação conforme OpenAPI. A interface mostra os dias retornados (até 31) e o período padrão é os últimos 30 dias. A conta demonstrativa do layout é apenas texto de apresentação; a autorização e a conta efetiva são responsabilidade do IdP/API.
