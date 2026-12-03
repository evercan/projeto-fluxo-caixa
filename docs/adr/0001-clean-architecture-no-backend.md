# ADR-0001: Clean Architecture no backend

- **Status:** Accepted
- **Data:** 2026-12-01
- **Decisores:** Arquitetura do projeto
- **Áreas:** Backend, domínio, aplicação, infraestrutura

## Contexto

As regras de fluxo de caixa devem permanecer testáveis e independentes de HTTP,
Laravel, Eloquent e serviços externos. As features de lançamentos e consolidação
e os requisitos não funcionais pedem separação entre negócio e tecnologia.
Consulte [features](../features/README.md) e
[requisitos não funcionais](../requirements/non-functional.md).

## Decisão

Adotar Clean Architecture com dependências apontando para dentro:

- `Domain`: conceitos e invariantes de negócio sem dependência do Laravel.
- `Application`: casos de uso e portas/interfaces necessárias aos casos de uso.
- `Infrastructure`: adapters HTTP, persistência, segurança e integrações externas.
- `AppServiceProvider`: composição das implementações das portas.

O domínio e a aplicação não devem depender de controllers, Eloquent, banco ou
serviços externos. O framework pode ser usado nos adapters de infraestrutura.

## Alternativas consideradas

### MVC Laravel sem separação explícita

- **Vantagens:** menos estrutura inicial e uso direto das convenções do framework.
- **Desvantagens:** facilita acoplamento de regras a controllers e models Eloquent.
- **Motivo para não escolher:** não atende ao isolamento desejado para domínio e casos de uso.

### Microserviços

- **Vantagens:** deploy e escala independentes por serviço.
- **Desvantagens:** adiciona rede, consistência distribuída e operação de múltiplos serviços.
- **Motivo para não escolher:** o escopo atual não justifica essa complexidade.

## Consequências

### Positivas

- Regras de negócio podem evoluir sem depender diretamente de Laravel.
- Adapters podem ser trocados através das portas da aplicação.
- Casos de uso podem ser exercitados isoladamente.

### Custos e riscos

- Há mais interfaces e mapeamentos; abstrações sem necessidade devem ser evitadas.
- A equipe precisa preservar as fronteiras de dependência.

### Impactos operacionais

- **Desenvolvimento:** mudanças de regra começam no domínio ou caso de uso.
- **Deploy e infraestrutura:** sem impacto no formato de deploy.
- **Observabilidade e suporte:** adapters propagam correlation ID sem registrar dados sensíveis.
- **Segurança e dados:** autenticação fica no limite HTTP; autorização da conta é aplicada pelos casos de uso/adapters.

## Plano de implementação e validação

- Manter portas em `backend/app/Application/` e regras em `backend/app/Domain/`.
- Implementar adapters em `backend/app/Infrastructure/`.
- Preservar o domínio sem imports de `Illuminate`.

## Referências

- [Regras do backend](../../backend/AGENTS.md)
- [Feature de lançamentos](../features/ledger-entries.md)
- [Requisitos não funcionais](../requirements/non-functional.md)
