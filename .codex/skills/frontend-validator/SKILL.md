---
name: frontend-validator
description: Valida mudanças e implementações no frontend Angular do fluxo de caixa contra arquitetura, contrato, OAuth/OIDC, acessibilidade e qualidade.
metadata:
  short-description: Validação do frontend
---

# Validador do frontend

Use esta skill para revisar ou verificar uma implementação Angular antes de
considerá-la pronta. Fundamente conclusões no código, configuração, contrato e
resultados de comandos. Esta skill orienta validação; não altere código
automaticamente. Corrija apenas se o usuário também pedir
implementação/correção.

## Fontes de verdade

- Requisitos funcionais: [`docs/features/`](../../../docs/features/).
- Requisitos não funcionais: [`docs/requirements/non-functional.md`](../../../docs/requirements/non-functional.md).
- Contrato da API: [`docs/api/openapi.yaml`](../../../docs/api/openapi.yaml).
- Arquitetura e aplicação: skills `frontend-architecture` e
  `frontend-implementation` em `.codex/skills/`.
- Orientações locais: `frontend/AGENTS.md`.

Se implementação e contrato/documentação divergirem, registre o conflito como
achado em vez de assumir qual versão está correta.

## Escopo de validação

### Arquitetura e responsabilidades

- Verifique separação de domínio, aplicação, adaptadores de interface e
  infraestrutura conforme Clean Architecture.
- Componentes/páginas não devem conter regras financeiras, URLs de API,
  protocolo OAuth ou autorização real.
- Confira limites entre `ledger`, `daily-balance` e `identity`, sem dependência
  circular ou estado compartilhado que vaze dados entre contas.
- Confirme que browser acessa dados apenas pela API, nunca PostgreSQL.

### Angular e TypeScript

- Verifique Angular/CLI/dependências compatíveis e lockfile reproduzível.
- Confirme TypeScript strict mode, tipos explícitos nas fronteiras e ausência
  de `any`/casts que mascarem divergências do contrato.
- Procure subscriptions sem teardown, estado mutável sem controle, lógica
  duplicada e componentes com responsabilidades excessivas.
- Verifique que a renderização mantém sanitização Angular e não introduz bypass
  inseguro.

### Funcionalidade e contrato

- Compare cliente HTTP e modelos com `docs/api/openapi.yaml`: endpoints,
  schemas, formatos de data/valor, filtros, paginação, erros e scopes.
- Verifique os fluxos de lançamentos e consolidação frente às features em
  `docs/features/`.
- Confirme que sucesso ao registrar não é apresentado como consolidação já
  atualizada; represente estado pendente/`updated_at`.
- Escrita deve enviar chave de idempotência por intenção. Retry não pode criar
  nova intenção silenciosamente; chamadas repetidas devem respeitar semântica
  idempotente e `Retry-After`.
- Confira estados de carregamento, vazio, erro, offline, sessão expirada,
  403/422/429, feedback de formulários, formato monetário e datas.

### OAuth/OIDC e segurança

- Confirme Authorization Code + PKCE via biblioteca mantida, sem client secret
  no bundle, com redirect URIs apropriados por ambiente.
- Verifique envio de access token como Bearer e que ID token não é usado como
  autorização da API.
- Procure token em `localStorage`, logs, console, telemetria, replay de sessão,
  URLs ou relatórios de erro; avalie conforme a decisão de sessão/BFF.
- Guards de rota melhoram UX, mas não são controle de acesso suficiente.
- Confira risco de XSS, dependências vulneráveis relevantes, CSP e headers do
  servidor/hosting.

### Acessibilidade e apresentação

- Verifique navegação por teclado, foco visível, labels, mensagens de validação
  associadas, contraste e semântica para leitores de tela.
- Confira layout responsivo e se estados comunicam corretamente valores e
  consistência financeira.
- Quando houver ferramenta configurada, rode verificações automatizadas de
  acessibilidade; automação não substitui revisão dos fluxos principais.

### Health, Docker e ambientes

- Health do frontend verifica capacidade de servir assets, sem depender de
  login ou API; não confundir com health da API ou worker.
- Confira Docker multi-stage, lockfile/build reproduzíveis, servidor estático,
  fallback SPA e ausência de secrets no bundle/imagem.
- Verifique separação `dev`, `stage` e `prod`, URLs/redirect URIs próprios,
  debug desligado e headers/CSP adequados.
- Trate toda variável embutida no bundle como pública.

### Testes e coverage

- Inspecione testes de componentes/serviços e fluxos de integração: OIDC,
  autorização visual, lançamento idempotente, paginação, consolidado pendente e
  erros.
- Quando autorizado e viável, execute lint, build, testes e coverage pelos
  scripts do projeto, preferencialmente em Docker.
- Registre linhas/branches, módulos não cobertos e exclusões. Avalie confiança
  nos fluxos críticos; percentual sem testes relevantes não é evidência.
- Não declare comandos não executados. Se serviço/dependência faltar, reporte
  como não verificado e informe a causa observada.

## Formato do relatório

1. **Resultado geral:** aprovado, aprovado com ressalvas ou reprovado, com
   justificativa objetiva.
2. **Achados:** severidade (crítica/alta/média/baixa), evidência com caminho e
   linha, impacto e requisito afetado.
3. **Verificações executadas:** comandos e resultados observados.
4. **Não verificado:** riscos ou requisitos sem evidência suficiente.

Priorize defeitos que exponham tokens/dados, permitam confusão entre contas,
criem lançamentos duplicados, representem saldo incorreto ou impeçam fluxos
essenciais. Não trate preferência visual isolada como falha funcional.
