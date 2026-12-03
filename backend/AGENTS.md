---
project: fluxo-caixa-backend
type: backend-api
stack:
  framework: Laravel
  language: PHP
  php: "8.4"
database: PostgreSQL
architecture: Clean Architecture
---

# Backend do Fluxo de Caixa

Para implementação backend, use [`../agents/arch-backend-ms-developer.md`](../agents/arch-backend-ms-developer.md)
como orientação do agente deste projeto. Esse arquivo reúne regras de PHP 8.4,
Laravel, PSR-4/PSR-12, domínio, API, segurança, Docker e testes.

Consulte as skills conforme a tarefa:

- Arquitetura: [`../.codex/skills/backend-architecture/SKILL.md`](../.codex/skills/backend-architecture/SKILL.md).
- Implementação: [`../.codex/skills/backend-implementation/SKILL.md`](../.codex/skills/backend-implementation/SKILL.md).
- Revisão/validação: [`../.codex/skills/backend-validator/SKILL.md`](../.codex/skills/backend-validator/SKILL.md).

## Segurança da API (OWASP)

Use o OWASP API Security Top 10:2023 como checklist mínimo de conscientização
e revisão; isso não representa certificação nem substitui modelagem de ameaças,
requisitos legais ou análise de risco do sistema. Consulte a versão vigente do
projeto OWASP API Security quando fizer uma revisão de segurança e registre a
versão usada. Regras específicas deste projeto:

- **Autorização por objeto (API1) e função (API5):** derive `account_id` da
  identidade verificada, nunca de campos editáveis pelo cliente. Toda consulta,
  escrita, replay idempotente, job e acesso por identificador deve aplicar
  escopo de conta no caso de uso/repositório. Exija o scope mínimo por rota e
  negue por padrão; não confie apenas em middleware ou em IDs difíceis de
  adivinhar.
- **Autenticação (API2):** aceite somente access tokens; valide assinatura por
  chaves confiáveis/JWKS, algoritmo explicitamente permitido, emissor,
  audiência, validade temporal e scopes. Não registre tokens. Falha de
  verificação do IdP deve falhar fechada e não virar acesso anônimo.
- **Autorização de propriedades (API3):** valide allowlists de campos e tipos
  na entrada; não faça mass assignment de payload para models. Construa
  respostas por DTO/serialização explícita e exponha somente propriedades
  previstas no OpenAPI. Segredos, claims internas e dados de outra conta nunca
  entram na resposta.
- **Consumo de recursos (API4) e fluxos sensíveis (API6):** limite tamanho do
  corpo e de headers, paginação, intervalo de datas, tempo de consultas e
  chamadas externas. Configure rate limits por identidade/conta e proteções
  contra abuso de operações de escrita. Escritas financeiras exigem
  `Idempotency-Key`, limites de negócio e trilha auditável; não use limite de
  taxa como substituto de autorização.
- **SSRF (API7) e consumo de APIs externas (API10):** não busque URLs fornecidas
  pelo cliente sem validação explícita. Endpoints de JWKS e outras integrações
  vêm de configuração confiável, usam HTTPS fora de desenvolvimento, timeout,
  cache e tratamento seguro de falha. Valide formato/tamanho e conteúdo das
  respostas externas; não repasse respostas externas sem filtragem.
- **Configuração segura (API8):** sem debug/stack traces em stage/prod; TLS,
  CORS por allowlist, secrets fora do repositório/imagem, permissões mínimas,
  respostas de erro sem detalhes internos e logs sem tokens, credenciais ou
  conteúdo financeiro sensível. Configure headers HTTP de segurança no proxy
  quando aplicáveis e documente a responsabilidade de cada camada.
- **Inventário (API9):** mantenha todas as rotas e versões implantadas no
  OpenAPI; remova endpoints/debug routes obsoletos e restrinja health checks a
  status genérico sem detalhes de infraestrutura.

## Severidade de logs

Siga a [ADR-0012](../docs/adr/0012-severidade-e-status-http-em-logs.md) ao criar
ou revisar logs. Use somente níveis PSR-3 (`emergency`, `alert`, `critical`,
`error`, `warning`, `notice`, `info`, `debug`) e mantenha severidade (`level`)
separada do código HTTP numérico (`status_code`). Não classifique todo 4xx como
erro: respostas esperadas são `INFO`; 401/403/429 são `WARNING`; 5xx são
`ERROR`, conforme exceções e critérios descritos na ADR.

Ao criar ou alterar uma rota, atualize OpenAPI e cubra autenticação,
autorização por conta e scope, validação/allowlist de propriedades, limites de
consumo, erros e logs. Na revisão, percorra API1–API10 e registre evidência,
severidade, impacto e mitigação para cada achado; marque como não aplicável
somente com justificativa. Não declare conformidade OWASP só por ter passado
este checklist.

## Nomenclatura e organização do código

Siga PSR-4/PSR-12 e estas convenções específicas do projeto:

- Use `PascalCase` para classes, interfaces, traits, enums e nomes de arquivos
  PHP; `camelCase` para métodos, funções, propriedades e parâmetros; `UPPER_SNAKE_CASE`
  para constantes. Mantenha namespaces e caminhos alinhados ao PSR-4.
- Não use prefixos húngaros (`str`, `arr`, `obj`) nem prefixe interfaces com
  `I`. Nomeie interfaces pela capacidade/porta (`LedgerEntryStore`) e
  implementações pelo mecanismo (`EloquentCashflowStore`).
- Use sufixos Laravel quando indicarem papel real: `Controller`, `Request`,
  `Resource`, `Middleware`, `Policy`, `Job`, `Event`, `Listener`, `Command`.
  Não acrescente `Helper`, `Manager`, `Util` ou `Service` sem responsabilidade
  clara. Para casos de uso, prefira nomes de ação e intenção (`RegisterLedgerEntry`,
  `ListDailyBalances`).
- Nomeie métodos com verbo e objeto/resultado específico (`register`,
  `listForAccount`, `verify`, `hasScope`). Use `is`, `has`, `can` ou `should`
  para métodos booleanos. `handle` fica reservado ao padrão já adotado para
  executar casos de uso e middleware; evite nomes vagos como `doStuff` ou
  `processData` quando a intenção puder ser descrita.
- Use funções globais apenas para operações puras pequenas que não precisem de
  estado ou dependências; comportamento de domínio deve ficar em tipos do
  domínio/caso de uso. Declare tipos de parâmetros e retorno; nomeie variáveis
  e parâmetros em `camelCase`, sem codificar o tipo no nome.
- Use `snake_case` em colunas/tabelas PostgreSQL, chaves JSON, chaves de
  configuração Laravel e variáveis de ambiente em `UPPER_SNAKE_CASE`. Rotas
  HTTP usam kebab-case para segmentos compostos. Não renomeie contrato público
  sem atualizar OpenAPI e consumidores.
- Testes PHPUnit usam classes `PascalCase` terminadas em `Test` e nomes de
  métodos `test_<comportamento_observável>`. Nomeie migrations conforme o
  padrão Laravel e descreva a alteração de schema no nome.
- Preserve os nomes canônicos do framework quando exigidos por descoberta,
  convenção ou integração. Em caso de conflito, documente a exceção local em
  vez de criar prefixos inconsistentes.

Fontes de requisitos e contrato:

- Features funcionais: [`../docs/features/`](../docs/features/).
- Requisitos não funcionais: [`../docs/requirements/non-functional.md`](../docs/requirements/non-functional.md).
- Contrato HTTP: [`../docs/api/openapi.yaml`](../docs/api/openapi.yaml).
- Rastreabilidade dos critérios do desafio: [`../docs/requirements/challenge-traceability.md`](../docs/requirements/challenge-traceability.md).

A documentação interativa pública fica em `/api/v1/documentacao`; sua UI deve
carregar `/api/v1/documentacao/openapi.yaml` diretamente do contrato
versionado. Ao alterar rotas, schemas, parâmetros ou respostas, atualize
`docs/api/openapi.yaml` e reconstrua a imagem da API para que a documentação
implantada acompanhe a versão do backend.

Mantenha esses documentos como fontes separadas: comportamento de negócio em
features, requisitos transversais em requirements e contrato de integração no
OpenAPI. Se uma tarefa alterar mais de uma dessas áreas, atualize as fontes
afetadas e mantenha-as coerentes.
