# ADR-0004: Autenticação por OAuth 2.0 / OpenID Connect

- **Status:** Accepted
- **Data:** 2026-12-01
- **Decisores:** Arquitetura do projeto
- **Áreas:** Segurança, backend, integrações

## Contexto

A API precisa autenticar chamadas e identificar a conta proprietária dos dados.
Credenciais e emissão de tokens devem ficar sob gestão de um provedor de
identidade externo ao serviço de fluxo de caixa.

## Decisão

Usar tokens bearer JWT emitidos por provedor compatível com OAuth 2.0 / OpenID
Connect. O backend atua como resource server e verifica assinatura RS256 via
JWKS, issuer, audience, expiração, subject, claim de conta e scopes exigidos.
Falhas de validação negam a chamada; indisponibilidade do provedor de chaves é
tratada como indisponibilidade, sem liberar a operação.

Issuer, audience, URL JWKS e nome da claim são configurações por ambiente. A
escolha do provedor ainda não está definida. O fluxo de login e emissão do token
pertence ao cliente e ao provedor.

## Alternativas consideradas

### Sessão e autenticação locais

- **Vantagens:** controle do fluxo de login no próprio backend.
- **Desvantagens:** custodiar credenciais, recuperação de senha e sessões.
- **Motivo para não escolher:** autenticação deve ser delegada ao provedor.

### API key estática

- **Vantagens:** simples para integrações servidor a servidor.
- **Desvantagens:** identidade e autorização por usuário/conta são limitadas; segredo tende a ser longevo.
- **Motivo para não escolher:** não atende scopes e identidade de conta exigidos pela API.

## Consequências

### Positivas

- O serviço não emite nem armazena senhas de usuário.
- Tokens são verificados por audiência, emissor, assinatura e autorização.
- Rotação de chaves pode ocorrer pelo JWKS do provedor.

### Custos e riscos

- Disponibilidade e configuração do provedor tornam-se dependências operacionais.
- Configuração incorreta de issuer/audience impede o acesso às rotas protegidas.
- JWKS usa cache e precisa lidar com rotação e `kid` desconhecido.

### Impactos operacionais

- **Desenvolvimento:** credenciais e issuer de dev devem ser distintos de stage/prod.
- **Deploy e infraestrutura:** fornecer parâmetros por ambiente via configuração segura.
- **Observabilidade e suporte:** distinguir token inválido (401) de provedor indisponível (503), sem registrar tokens.
- **Segurança e dados:** obter `account_id` da identidade verificada, nunca confiar em account arbitrária no body.

## Plano de implementação e validação

- Porta de identidade em `backend/app/Application/Identity/`.
- Verificador JWT/JWKS em `backend/app/Infrastructure/Security/`.
- Configuração em `backend/config/oidc.php` e arquivos `.env.*.example`.
- Antes de cada release, configurar e validar issuer, audience, JWKS, claim e scopes com o IdP selecionado.

## Referências

- [Requisitos não funcionais](../requirements/non-functional.md)
- [Contrato OpenAPI](../api/openapi.yaml)
- [Configuração OIDC](../../backend/config/oidc.php)
