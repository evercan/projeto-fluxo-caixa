# ADR-0009: Controles de segurança da API alinhados ao OWASP

- **Status:** Accepted
- **Data:** 2026-12-02
- **Decisores:** Arquitetura do projeto
- **Áreas:** Segurança, backend, API, operação

## Contexto

A API processa lançamentos e consolidados financeiros por conta e usa OAuth 2.0/OIDC. O projeto já define autenticação, scopes, isolamento por conta, validação, CORS, rate limiting e idempotência, mas faltava um checklist de segurança aplicável às mudanças futuras e uma decisão que ligasse esses controles aos riscos específicos de APIs.

O OWASP API Security Top 10:2023 organiza riscos como autorização quebrada por objeto ou função, exposição/manipulação indevida de propriedades, consumo irrestrito de recursos, SSRF, configuração insegura, inventário incompleto e consumo inseguro de serviços externos. O Top 10 é uma referência de conscientização, não uma certificação nem uma análise de risco completa.

## Decisão

Adotar o OWASP API Security Top 10:2023 como checklist mínimo obrigatório para desenho e revisão da API, com controles concretos do projeto registrados em [AGENTS.md](../../backend/AGENTS.md). Reavaliar a versão do checklist em revisões de segurança futuras e registrar qual versão foi usada.

As seguintes regras são obrigatórias em endpoints e fluxos novos ou alterados:

1. **Autorização por objeto e função (API1, API5):** negar por padrão; exigir scope mínimo; derivar a conta do access token verificado; restringir toda leitura, escrita, replay, job e acesso por identificador à conta autorizada. IDs não substituem autorização.
2. **Autenticação (API2):** aceitar somente access tokens e validar assinatura com algoritmo permitido, JWKS confiável, `iss`, `aud`, expiração/validade temporal, `sub`, claim de conta e scopes. Falha de verificação não concede acesso; indisponibilidade do IdP/JWKS falha fechada. Nunca registrar tokens.
3. **Propriedades de objeto (API3):** validar campos por allowlist e tipos; não hidratar models diretamente de payloads; montar respostas explicitamente e expor somente propriedades do contrato OpenAPI.
4. **Consumo de recursos e fluxos sensíveis (API4, API6):** impor limites proporcionais para corpo, headers, paginação, intervalo de datas, consultas, chamadas externas e taxa por conta/identidade. Escritas financeiras exigem idempotência, regras de negócio e auditoria; rate limiting não substitui autorização.
5. **SSRF e integrações (API7, API10):** não buscar URLs arbitrárias fornecidas pelo cliente. URLs de integrações vêm de configuração confiável; fora de desenvolvimento usam HTTPS, timeout e cache quando apropriado. Validar conteúdo e tamanho das respostas externas e não repassá-las sem filtragem.
6. **Configuração (API8):** desativar debug em stage/prod; usar TLS, CORS por allowlist, secrets fora do repositório/imagens, privilégio mínimo, erros sem detalhes internos e logs sem tokens, credenciais ou dados financeiros sensíveis. Headers HTTP são configurados na camada de proxy/ingress responsável.
7. **Inventário (API9):** manter rotas, versões e respostas no OpenAPI; remover endpoints de depuração/versões obsoletas; health checks retornam apenas status genérico.

Toda mudança de rota deve atualizar o OpenAPI e avaliar autenticação, autorização por conta e scope, propriedades, limites de consumo, erros, exposição de dados e logs. Revisões percorrem API1–API10, registram evidências, severidade, impacto, mitigação e justificativa para itens não aplicáveis. Não declarar conformidade apenas por completar o checklist.

## Alternativas consideradas

### Não formalizar um checklist

- **Vantagens:** nenhuma mudança de processo ou documentação.
- **Desvantagens:** segurança depende de conhecimento tácito e revisões inconsistentes; riscos próprios de APIs podem não ser avaliados.
- **Motivo para não escolher:** o serviço trata dados financeiros e precisa de controles repetíveis em cada endpoint.

### Tratar o Top 10 como certificação ou padrão exaustivo

- **Vantagens:** critério superficialmente simples de aprovação.
- **Desvantagens:** o Top 10 é awareness, não certifica segurança e não cobre toda análise de ameaça ou requisito regulatório.
- **Motivo para não escolher:** criaria falsa garantia; o checklist será complementado por análise de risco e controles operacionais.

## Consequências

### Positivas

- Revisões de endpoints usam critérios consistentes e associados a riscos reconhecíveis.
- Isolamento de conta, scopes, exposição de propriedades, limites e integrações ficam explícitos para implementação e revisão.
- Achados e exceções passam a ter evidência e justificativa registradas.

### Custos e riscos

- O checklist exige manutenção conforme API, infraestrutura e ameaças evoluem.
- Completar o checklist não prova ausência de vulnerabilidades; testes de segurança e análise de risco continuam necessários.
- Configurações de TLS, limites no proxy e controles de egress dependem do ambiente de implantação.

### Impactos operacionais

- **Desenvolvimento:** aplicar as regras em `backend/AGENTS.md` a toda mudança backend e atualizar contrato OpenAPI.
- **Deploy e infraestrutura:** manter TLS/headers, limites de corpo e egress seguro no proxy/ingress e proteger configuração de JWKS.
- **Observabilidade e suporte:** revisar redação de dados em logs e respostas; investigar eventos sem armazenar tokens ou payload financeiro desnecessário.
- **Segurança e dados:** manter autorização por conta em cada operação e reduzir dados expostos ao mínimo necessário.

## Plano de implementação e validação

- Registrar o checklist no `backend/AGENTS.md`.
- Aplicar o checklist na revisão atual e em cada novo endpoint/alteração de segurança; evidências devem citar arquivos, rotas, testes ou configuração.
- Revisar o OpenAPI e o inventário implantado em releases.
- Antes de produção, validar limites de corpo/rate limiting, TLS, CORS, headers e egress no ambiente real; o repositório sozinho não comprova a configuração do ingress.

## Referências

- [OWASP API Security Top 10:2023](https://api-security.owasp.org/editions/2023/en/0x11-t10/)
- [OWASP API Security Project](https://owasp.org/projects/api-security-project)
- [Requisitos não funcionais](../requirements/non-functional.md)
- [Contrato OpenAPI](../api/openapi.yaml)
- [Regras do agente backend](../../backend/AGENTS.md)
