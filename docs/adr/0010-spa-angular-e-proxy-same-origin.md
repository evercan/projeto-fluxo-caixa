# ADR-0010: Angular como framework do frontend SPA

- **Status:** Accepted
- **Data:** 2026-12-02
- **Decisores:** Arquitetura do projeto
- **Áreas:** Frontend, integração, segurança, deploy

## Contexto

O sistema precisa de uma interface web para comerciantes registrarem e
consultarem lançamentos e saldos diários pela API Laravel. O repositório já
possui uma aplicação Angular, escrita em TypeScript, com roteamento, formulários,
cliente HTTP e integração OIDC. A arquitetura deve sustentar uma SPA modular,
com fronteiras claras entre apresentação, casos de uso e adaptadores de
infraestrutura.

## Decisão

Adotar Angular com TypeScript como framework padrão da aplicação web. A SPA é
cliente público da API; componentes e páginas cuidam da apresentação, enquanto
regras de domínio e casos de uso permanecem desacoplados do framework quando
possível. Integrações HTTP e OIDC ficam em adaptadores próprios. A aplicação
deve seguir uma única versão principal de Angular por workspace e manter suas
dependências reproduzíveis pelo lockfile.

Empacotar a SPA em container independente: a imagem compila os assets estáticos
e os serve por Nginx. O Nginx do frontend encaminha `/api/` ao container web da
API e serve os demais caminhos como SPA, mantendo chamadas do navegador
same-origin.

A autenticação do cliente usa OAuth 2.0/OIDC Authorization Code com PKCE por
meio da biblioteca `angular-auth-oidc-client`. A SPA solicita access tokens
para os scopes necessários e os envia à API; nenhum `client_secret` é incluído
no bundle. Authority, client ID e configuração por ambiente são públicos e
configuráveis. O provedor OIDC concreto continua a ser escolhido por ambiente.

O Compose local expõe a SPA em `127.0.0.1:8080` e a API em
`127.0.0.1:8000`. Stage/prod devem servir a SPA por HTTPS e preservar um
roteamento same-origin equivalente, ou documentar e proteger explicitamente
uma topologia alternativa.

## Alternativas consideradas

### React ou Vue

- **Vantagens:** ecossistemas maduros e flexibilidade para compor a arquitetura.
- **Desvantagens:** migrar a aplicação existente exigiria reescrever telas e
  integrações sem benefício funcional ou operacional demonstrado; a equipe
  também passaria a manter convenções e dependências diferentes.
- **Motivo para não escolher:** Angular já é o framework implementado e oferece
  estrutura integrada de componentes, roteamento, formulários, HTTP e
  TypeScript adequada à SPA deste projeto. A decisão evita uma reescrita e
  mantém uma plataforma única para novas telas.

### Servir a SPA a partir do container Laravel

- **Vantagens:** um ponto de entrada e menos um serviço local.
- **Desvantagens:** acopla ciclo de build e deploy do frontend ao backend.
- **Motivo para não escolher:** frontend e API têm artefatos e ciclos de
  evolução independentes.

### A SPA chamar diretamente a API em outra origem

- **Vantagens:** topologia direta e simples de entender.
- **Desvantagens:** requer gestão de CORS e expõe a URL de API ao cliente.
- **Motivo para não escolher:** o proxy same-origin simplifica o fluxo local
  e centraliza o encaminhamento HTTP sem tornar o proxy uma fronteira de
  autorização.

## Consequências

### Positivas

- Frontend e backend podem ser construídos e escalados como artefatos distintos.
- O browser não precisa conhecer nomes de serviços internos do Compose.
- O tráfego local da SPA para a API não depende de CORS.

### Custos e riscos

- A operação precisa publicar e monitorar o container estático além da API.
- O proxy não substitui autenticação, autorização, TLS ou controles da API.
- Redirect URIs e configuração OIDC devem ser específicos por ambiente.

### Impactos operacionais

- **Desenvolvimento:** configuração Angular por ambiente fica em `frontend/src/environments/`.
- **Deploy e infraestrutura:** publicar a imagem estática Nginx e configurar domínio, TLS, proxy `/api/` e redirect URIs.
- **Observabilidade e suporte:** health da SPA verifica entrega dos assets; liveness/readiness da API e health do worker permanecem separados.
- **Segurança e dados:** access token é enviado apenas à API configurada; secrets não podem ser colocados no bundle e logs não devem conter tokens.

## Plano de implementação e validação

- Aplicação Angular: `frontend/src/`.
- Build e runtime Nginx: `frontend/Dockerfile` e `frontend/nginx.conf`.
- Integração local: serviço `frontend` em `backend/compose.yaml`.
- Atualizar o C4 e o blueprint quando mudarem fronteiras, proxy ou estado de implantação.

## Referências

- [Arquitetura do frontend](../../.codex/skills/frontend-architecture/SKILL.md)
- [README do frontend](../../frontend/README.md)
- [Compose](../../backend/compose.yaml)
- [ADR OAuth/OIDC](0004-autenticacao-oauth-oidc.md)
- [C4 nível 2](../architecture/c4/level-2-containers.md)
