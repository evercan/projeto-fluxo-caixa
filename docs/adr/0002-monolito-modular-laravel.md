# ADR-0002: Monólito modular com Laravel

- **Status:** Accepted
- **Data:** 2026-12-01
- **Decisores:** Arquitetura do projeto
- **Áreas:** Backend, runtime, deploy

## Contexto

O backend precisa oferecer API, autenticação, persistência e processamento
assíncrono. O domínio atual é coeso e não exige deploy independente dos
componentes. A stack solicitada é PHP 8.4 e Laravel.

## Decisão

Manter uma aplicação em formato de monólito modular, usando Laravel 13 com PHP
8.4. Os módulos são separados pelas camadas da Clean Architecture e compartilham
deploy e banco. HTTP e worker executam o mesmo artefato com comandos diferentes.
Neste projeto, “8.4” designa a versão do PHP; Laravel 13 é a versão do framework.

## Alternativas consideradas

### Microserviços desde o início

- **Vantagens:** isolamento de deploy e escala por componente.
- **Desvantagens:** comunicação remota, consistência distribuída e maior operação.
- **Motivo para não escolher:** os requisitos atuais não justificam esses custos.

### Laravel MVC sem modularização

- **Vantagens:** estrutura inicial simples.
- **Desvantagens:** favorece concentração de regra em controllers e models.
- **Motivo para não escolher:** não preserva as fronteiras definidas no ADR-0001.

## Consequências

### Positivas

- Um artefato e um repositório simplificam desenvolvimento e release.
- Domínios podem ser separados sem comunicação de rede.
- O worker reaproveita os casos de uso e as implementações do backend.

### Custos e riscos

- Módulos compartilham recursos e ciclo de release.
- Dependências cruzadas podem degradar a modularidade se não forem revisadas.

### Impactos operacionais

- **Desenvolvimento:** respeitar camadas e separar responsabilidades.
- **Deploy e infraestrutura:** API e worker usam a mesma imagem.
- **Observabilidade e suporte:** logs distinguem contexto HTTP e worker.
- **Segurança e dados:** operações delimitam registros por `account_id` verificado.

## Plano de implementação e validação

- Runtime em `backend/composer.json` e `backend/Dockerfile`.
- Código separado sob `backend/app/`.
- Reavaliar extração de serviços apenas com necessidade comprovada de escala ou deploy independente.

## Referências

- [Laravel 13 releases](https://laravel.com/docs/13.x/releases)
- [Clean Architecture](0001-clean-architecture-no-backend.md)
- [Compose](../../backend/compose.yaml)
