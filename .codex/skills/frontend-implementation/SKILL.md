---
name: frontend-implementation
description: Implementa a aplicação web Angular do fluxo de caixa, com regras TypeScript/Angular, testes, coverage, OAuth/OIDC e Docker.
metadata:
  short-description: Implementação Angular
---

# Implementação da aplicação frontend

Use esta skill para criar ou alterar código Angular/TypeScript. Para limites de
domínio, contratos e decisões de segurança, consulte
`frontend-architecture`.

## Regras Angular e TypeScript

- Use Angular e TypeScript strict mode, com Angular, CLI e bibliotecas em
  versões compatíveis e registradas no lockfile. Preserve padrões existentes
  do workspace.
- Separe componentes/páginas, casos de uso/serviços de aplicação, modelos de
  domínio e adaptadores de infraestrutura. Componentes devem ser pequenos,
  focados na apresentação e interação.
- Centralize HTTP, URL base, token, correlation ID, serialização e mapeamento de
  erros no adaptador apropriado. Não monte URLs diretamente em componentes.
- Prefira APIs reativas e gerenciamento de estado consistente com a versão e
  convenções Angular adotadas. Evite subscriptions sem teardown e estado global
  mutável sem necessidade.
- Use tipos explícitos em fronteiras, evite `any`, trate `unknown` antes de
  usar e valide dados remotos. Não use casts para silenciar incompatibilidades
  do contrato.
- Use formulários tipados quando disponíveis. Validação do browser melhora UX,
  mas backend permanece autoridade.
- Use renderização segura do Angular; não contorne sanitização sem revisão
  explícita de segurança. Prefira templates declarativos e acessíveis.

## Experiência da aplicação

- Fluxos: login, registrar crédito/débito, listar lançamentos paginados e
  consultar consolidado por dia/intervalo.
- Apresente valor, moeda e data segundo locale/configuração. Não use cálculos
  monetários com ponto flutuante binário; mantenha decimal como string/unidades
  menores até formatação.
- Indique `updated_at`/estado do consolidado e consistência eventual. Confirme
  o lançamento salvo sem sugerir que o saldo diário foi atualizado.
- Inclua estados de carregamento, vazio, validação, sucesso, erro, offline,
  sessão expirada, falta de permissão e rate limit com ações compreensíveis.
- Garanta teclado, foco visível, labels, mensagens vinculadas aos campos,
  contraste, leitores de tela e layouts responsivos.

## OAuth e comunicação HTTP

- Integre OAuth/OIDC por Authorization Code + PKCE através de biblioteca
  mantida; não implemente protocolo criptográfico manualmente nem embuta
  `client_secret`.
- Solicite scopes mínimos. Envie access token como Bearer, nunca ID token como
  token da API. Não exponha tokens em console, telemetria ou relatórios de erro.
- Configure redirects por ambiente e deixe state/nonce/PKCE para biblioteca.
  Evite `localStorage` para tokens; siga decisão arquitetural de sessão/BFF.
- Envie uma `Idempotency-Key` para cada intenção de criação. Preserve a chave
  em retentativas da mesma submissão e não gere nova escrita automática após
  timeout sem política segura.
- Trate 401 sem loop de redirecionamento; diferencie 403 de sessão expirada.
  Respeite `Retry-After` e não repita mutações de forma cega.

## Docker e ambientes

- Forneça Docker Compose para executar frontend localmente com configuração de
  API e IdP; PostgreSQL permanece acessível pelo backend, nunca pelo browser.
- Use build multi-stage (Node para instalar/buildar e servidor estático para
  servir), versões reproduzíveis, usuário não-root quando suportado e fallback
  de rotas SPA.
- Separe `dev`, `stage` e `prod` com URLs, redirect URIs e headers/CSP
  próprios. Toda variável embutida no bundle é pública.
- Não copie `.env` com segredos para imagem. Stage/prod sem debug; configure
  TLS e headers no ingress/servidor apropriado.
- Configure health check simples do servidor/assets, separado da saúde da API.

## Testes e coverage

- Teste regras/casos de uso sem Angular quando possível; use testes unitários
  de componentes e serviços e integração de UI nos fluxos críticos.
- Cubra retorno OIDC e sessão, autorização de navegação, lançamento com
  idempotência, paginação, consolidado pendente e respostas 401/403/422/429.
- Configure coverage no CI e publique cobertura de linhas/branches. Priorize
  lógica de domínio, casos de uso e fluxos críticos; não exclua módulos de
  produção apenas para aumentar percentual.
- Mantenha lint, build, testes e coverage executáveis no fluxo containerizado.
  Não afirme validações/deploys não executados.
