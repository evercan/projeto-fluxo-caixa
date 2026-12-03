# ADR-0016: WAF gerenciado na borda das aplicações

- **Status:** Superseded by ADR-0019 (provedor e plataforma alvo)
- **Data:** 2026-12-03
- **Decisores:** Arquitetura
- **Substitui:** Nenhum
- **Substituído por:** ADR-0019 (plataforma AWS; WAF sujeito a revisão de risco)
- **Áreas:** infraestrutura, segurança, operações

## Contexto

A arquitetura-alvo descreve variantes AWS e GCP para servir a SPA e a API de
fluxo financeiro. O sistema precisa de uma camada de proteção de aplicações web e APIs
na borda, além dos controles próprios da aplicação, incluindo autenticação OIDC,
autorização por conta e rate limit distribuído. A escolha de WAF deve ser
compatível com uma origem hospedada em cloud pública e não deve exigir que a
aplicação conheça o fornecedor.

O desenho anterior previa WAFs nativos diferentes por provedor. A arquitetura
deve manter uma camada gerenciada de proteção para aplicações e APIs na borda,
independente da cloud usada. Como referência atual de implementação, será usado
Imperva nas variantes AWS e GCP. Os recursos e o escopo contratado precisam ser
confirmados na contratação; este ADR não presume preço, SLA ou cobertura de
funcionalidades incluídas no plano.

## Decisão

Usar um **WAF gerenciado na borda** para inspecionar tráfego público da SPA e da
API antes de alcançar a infraestrutura da aplicação. Imperva é a implementação
de referência para AWS e GCP: na AWS, Browser → Imperva → CloudFront → S3/ALB →
EKS; no GCP, Browser → Imperva → External Application Load Balancer → Cloud
Storage/GKE Standard. CloudFront e Cloud CDN permanecem como CDNs dos respectivos
ambientes; nenhuma camada pode armazenar `/api/*`, respostas financeiras ou
conteúdo autenticado. Validar o encadeamento de cache para evitar armazenamento
duplicado ou inadequado.

O onboarding deve configurar domínio e TLS, modo de proteção, regras gerenciadas
com rollout monitorado, encaminhamento dos headers necessários e proteção da
origem para que o Load Balancer não possa ser acessado diretamente para
contornar o WAF. A restrição de origem deverá usar mecanismos suportados pelo
provedor cloud e pelo contrato Imperva e ser validada antes de ativar bloqueio. O
rate limit por conta continua na API/Redis; regras de WAF são defesa adicional.
Nenhum segredo ou token `Authorization` deve ser registrado nos logs da borda.

Esta decisão define o WAF para ambas as variantes; não seleciona qual plataforma
será adotada em produção.

## Alternativas consideradas

### WAF nativo do provedor cloud

- **Vantagens:** integração direta aos serviços e ferramentas da cloud adotada.
- **Desvantagens:** implementação e políticas variam conforme o provedor,
  exigindo adaptação caso a infraestrutura cloud mude.
- **Motivo para não escolher como padrão:** não oferece uma camada comum às
  variantes AWS e GCP descritas na arquitetura.

### WAF gerenciado independente da cloud (referência: Imperva)

- **Vantagens:** mesma camada gerenciada para aplicações e APIs em diferentes
  ambientes; reduz diferenças entre variantes de infraestrutura.
- **Desvantagens:** serviço e configuração externos ao GCP, dependência de
  fornecedor e custo contratado ainda não cotado; exige proteger a origem e
  validar TLS, headers, cache, disponibilidade e observabilidade de ponta a
  ponta.
- **Motivo da escolha:** atende ao requisito arquitetural de manter proteção
  gerenciada na borda nas variantes AWS e GCP; Imperva é a referência atual.

## Consequências

### Positivas

- A política WAF fica desacoplada do backend cloud e protege a aplicação antes
  do tráfego alcançar CloudFront ou o Load Balancer GCP.
- A operação pode usar regras gerenciadas do fornecedor para ataques web e de
  API, mantendo autenticação, autorização e limites de negócio na aplicação.

### Custos e riscos

- Preço, SLA, região/pontos de presença, retenção de eventos e recursos incluídos
  dependem da proposta e do plano Imperva contratados; a estimativa existente
  não inclui esse valor.
- Uma origem pública acessível diretamente pode permitir bypass do WAF. A
  implantação deve restringir a origem e confirmar que requisições legítimas
  chegam por Imperva.
- Falsos positivos podem bloquear operações legítimas. Fazer observação e
  ajuste de regras com tráfego representativo antes de impor bloqueio amplo;
  manter procedimento de rollback.
- Imperva e a CDN cloud ficam em sequência. É necessário testar headers, TLS,
  cache, invalidação e comportamento de `/api/*` para evitar armazenamento de
  respostas privadas.

### Impactos operacionais

- **Desenvolvimento:** a aplicação permanece independente do WAF; manter
  rate limiting por conta e validações OWASP na API.
- **Deploy e infraestrutura:** configurar DNS/TLS e origem no Imperva, proteger
  o Load Balancer contra acesso direto e automatizar regras quando o provider
  Terraform suportar os recursos contratados.
- **Observabilidade e suporte:** encaminhar eventos de segurança para o fluxo de
  monitoramento aprovado, sem tokens ou dados financeiros sensíveis; alertar
  sobre bloqueios, erros de origem e indisponibilidade do WAF.
- **Segurança e dados:** definir acesso administrativo com MFA e menor
  privilégio; revisar retenção, localização e tratamento dos logs com base no
  contrato antes da produção.

## Plano de implementação e validação

- Representar a camada WAF antes das CDNs/load balancers nas duas variantes; usar
  Imperva como implementação de referência e restringir acesso direto às origens.
- Configurar origem restrita, TLS, regras gerenciadas e exceções estritamente
  necessárias; não deixar o endpoint do Load Balancer como caminho alternativo.
- Validar bloqueio de tráfego de teste de ataques web, tráfego legítimo da SPA e
  API, headers OIDC, cache desabilitado para `/api/*`, health checks e
  indisponibilidade/rollback.
- Obter cotação e aprovar SLA, retenção, regiões e recursos do plano antes do
  provisionamento de produção; atualizar a estimativa de custos com a proposta.

## Referências

- [Arquitetura-alvo de implantação](../architecture/target-deployment.md)
- [Requisitos não funcionais](../requirements/non-functional.md)
- [Estimativa de custos](../operations/cost-estimate.md)
- [Imperva Web Application Firewall](https://www.imperva.com/products/web-application-firewall-waf/)
- [Imperva Secure CDN](https://www.imperva.com/products/content-delivery-network-cdn/)
