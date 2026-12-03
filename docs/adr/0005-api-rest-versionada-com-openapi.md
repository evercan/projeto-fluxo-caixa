# ADR-0005: API REST versionada e descrita em OpenAPI

- **Status:** Accepted
- **Data:** 2026-12-01
- **Decisores:** Arquitetura do projeto
- **Áreas:** Backend, integrações, documentação

## Contexto

O frontend Angular e outros consumidores precisam de contrato estável e
revisável, sem depender da leitura dos controllers. Erros de validação e domínio
também precisam de formato previsível.

## Decisão

Expor endpoints sob `/api/v1` e manter o contrato em `docs/api/openapi.yaml`,
usando OpenAPI 3.1. Erros seguem Problem Details com
`application/problem+json` e `correlation_id`. Mudanças incompatíveis recebem
uma nova versão de caminho.

## Alternativas consideradas

### Rotas sem versão explícita

- **Vantagens:** URLs menores e menos duplicação inicial.
- **Desvantagens:** não há fronteira clara para mudanças incompatíveis.
- **Motivo para não escolher:** consumidores precisam de compatibilidade previsível.

### Documentação apenas nos controllers

- **Vantagens:** documentação próxima ao código.
- **Desvantagens:** contrato fica acoplado à implementação e menos consumível por ferramentas.
- **Motivo para não escolher:** OpenAPI oferece uma especificação independente para equipes e tooling.

## Consequências

### Positivas

- Consumidores podem revisar schemas, endpoints e segurança antes da integração.
- Versionamento no caminho explicita compatibilidade.
- Erros e identificadores de correlação ficam previsíveis.

### Custos e riscos

- OpenAPI deve evoluir junto das rotas e schemas reais.
- Nova versão pode exigir coexistência e plano de migração dos consumidores.

### Impactos operacionais

- **Desenvolvimento:** alteração de rota/payload também atualiza OpenAPI.
- **Deploy e infraestrutura:** a especificação pode ser carregada por Swagger UI sem alterar o runtime.
- **Observabilidade e suporte:** propagar correlation ID em logs e respostas.
- **Segurança e dados:** não colocar tokens ou dados financeiros em exemplos e erros.

## Plano de implementação e validação

- Rotas em `backend/routes/api.php`.
- Erros e correlation ID no bootstrap/middleware Laravel.
- Contrato em `docs/api/openapi.yaml`.

## Referências

- [Contrato OpenAPI](../api/openapi.yaml)
- [Catálogo de features](../features/README.md)
- [Requisitos não funcionais](../requirements/non-functional.md)
