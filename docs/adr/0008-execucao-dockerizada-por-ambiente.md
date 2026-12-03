# ADR-0008: Execução conteinerizada por ambiente

- **Status:** Accepted
- **Data:** 2026-12-01
- **Decisores:** Arquitetura do projeto
- **Áreas:** Infraestrutura, deploy, operação

## Contexto

Desenvolvimento, stage e produção precisam executar a aplicação com versões
compatíveis de PHP, extensões, servidor HTTP, banco e cache. Instalações locais
diferentes podem causar divergências entre ambientes.

## Decisão

Empacotar a aplicação em Docker. O Compose local oferece PHP-FPM/Laravel, Nginx
da API, SPA Angular/Nginx, PostgreSQL, Redis e worker. API e worker usam a mesma
imagem Laravel, com comandos diferentes; a SPA tem imagem separada de build
estático. A stack local de observabilidade é opcional e fica em
`observabilidade/compose.yaml`, conectada à rede do backend. Stage e produção
devem promover imagens imutáveis, variando configuração e segredos por
ambiente. O Compose é a composição local; a escolha de orquestrador e
provisionamento de stage/prod fica para a plataforma de deploy.

## Alternativas consideradas

### Instalar dependências diretamente em cada ambiente

- **Vantagens:** menos arquivos de containerização.
- **Desvantagens:** mais divergência de versões e instalações manuais.
- **Motivo para não escolher:** reduz reprodutibilidade entre desenvolvimento e deploy.

### Um container para aplicação e dependências

- **Vantagens:** execução inicial simples.
- **Desvantagens:** acopla ciclo de vida de API, worker, banco, cache e servidor HTTP.
- **Motivo para não escolher:** esses componentes têm responsabilidades e operação distintas.

## Consequências

### Positivas

- PHP e extensões ficam definidos na imagem.
- Serviços locais podem ser inicializados de forma reprodutível.
- O mesmo artefato pode ser promovido entre ambientes.

### Custos e riscos

- Imagens precisam receber atualizações de segurança e ser reconstruídas.
- PostgreSQL e Redis precisam de persistência, backup e recuperação adequados.
- Docker adiciona requisitos de rede e armazenamento.

### Impactos operacionais

- **Desenvolvimento:** instruções de execução ficam em `backend/README.md`.
- **Deploy e infraestrutura:** carregar segredos de secret manager; controlar aplicação de migrations.
- **Observabilidade e suporte:** health checks cobrem web, worker, PostgreSQL e Redis; logs seguem para stdout/stderr e podem ser coletados pela stack local definida na [ADR-0011](0011-observabilidade-local-open-telemetry.md).
- **Segurança e dados:** não embutir `.env` na imagem, expor apenas portas necessárias e executar como não root quando possível.

## Plano de implementação e validação

- Imagem PHP em `backend/Dockerfile` e ajustes em `backend/docker/`.
- Imagem da SPA em `frontend/Dockerfile`, servida por Nginx.
- Serviços locais em `backend/compose.yaml`.
- Stack opcional de observabilidade local em `observabilidade/compose.yaml`.
- Exemplos de configuração para dev, stage e prod em `backend/.env*.example`.
- Procedimentos em `backend/README.md`.

## Referências

- [Dockerfile](../../backend/Dockerfile)
- [Dockerfile do frontend](../../frontend/Dockerfile)
- [Compose](../../backend/compose.yaml)
- [README do backend](../../backend/README.md)
- [Requisitos não funcionais](../requirements/non-functional.md)
