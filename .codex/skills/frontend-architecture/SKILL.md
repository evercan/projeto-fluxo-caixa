---
name: frontend-architecture
description: Define ou revisa a arquitetura do frontend do fluxo de caixa, incluindo Clean Architecture, domínios, integração com API e segurança OIDC.
metadata:
  short-description: Arquitetura do frontend
---

# Arquitetura do frontend

Use esta skill para decisões, limites, contratos e requisitos arquiteturais da
SPA. Use `frontend-implementation` para implementar código Angular.

Consulte [`docs/features/`](../../../docs/features/) para capacidades e
critérios funcionais, e [`docs/requirements/non-functional.md`](../../../docs/requirements/non-functional.md)
para requisitos transversais. Atualize esses documentos quando decisões
alterarem comportamento, integração ou qualidade exigida.

## Contexto e camadas

- O frontend é uma SPA Angular para comerciantes registrarem e consultarem
  lançamentos e saldos diários. A API Laravel é a única fronteira de acesso a
  dados; o navegador nunca conecta diretamente ao PostgreSQL.
- Aplique Clean Architecture com dependências apontando para regras internas:
  domínio (conceitos/regras), aplicação (casos de uso/portas), adaptadores de
  interface (páginas/componentes) e infraestrutura (HTTP, OIDC e configuração).
- Componentes Angular são adaptadores de apresentação. Não concentre regra de
  dinheiro, autorização real ou protocolo HTTP em componentes.
- Separe capacidades `ledger`, `daily-balance` e `identity`. Compartilhe código
  apenas quando houver responsabilidade realmente comum; evite dependência
  circular e camadas sem valor.

## Integração

- `docs/api/openapi.yaml` é o contrato de integração. Gere tipos/cliente quando
  a geração for reproduzível e validada; não mantenha contratos manuais
  divergentes.
- Coordene mudanças de API com backend. Use versão explícita `/api/v1`, schemas,
  filtros, paginação, datas, moeda e erros documentados.
- Escritas usam `Idempotency-Key` por intenção do usuário. Retentativa da mesma
  intenção reutiliza chave; nova ação usa nova chave. Repita automaticamente
  apenas leituras idempotentes com limite/backoff.
- Após gravar lançamento, represente estado pendente do consolidado sem alegar
  que o saldo já foi atualizado.

## Identidade e segurança

- Use OAuth 2.0/OIDC Authorization Code com PKCE via biblioteca mantida. SPA é
  cliente público: nenhum `client_secret` é seguro no browser.
- Solicite scopes mínimos (`ledger:read`, `ledger:write`, `balances:read`).
  Envie access token à API; ID token não autoriza chamadas de recurso.
- Considere BFF/cookie HttpOnly se o modelo de ameaça pedir menor exposição de
  tokens a JavaScript. Evite persistir tokens em `localStorage`.
- Configure redirect/logout URI específicos por ambiente, sem curingas em
  stage/prod. Validação de state, nonce e PKCE fica com biblioteca OIDC.
- Guards no cliente melhoram navegação, mas não substituem autorização no
  backend. Não permita vazamento entre contas no estado/cache após troca de
  usuário.
- Não registre tokens nem dados financeiros em logs, replay de sessão ou
  telemetria; defina CSP e headers seguros na hospedagem.

## Operação

- Containerize o ambiente de desenvolvimento e sirva o build por servidor
  estático/container apropriado. Separe `dev`, `stage` e `prod`, URLs de API e
  IdP, redirect URIs e headers.
- Toda variável incluída no bundle é pública; segredos devem permanecer no
  backend/secret manager.
- Health do frontend mede capacidade de servir os assets, sem autenticação e
  sem depender do backend. Mantenha-o separado de `/api/v1/health/live`,
  `/api/v1/health/ready` e health do worker.
- Defina monitoramento de erros e disponibilidade sem coletar tokens ou
  conteúdo financeiro sensível.
