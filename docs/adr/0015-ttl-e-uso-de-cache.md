# ADR-0015: TTL padrão e limites de uso de cache

- **Status:** Accepted
- **Data:** 2026-12-03
- **Decisores:** Arquitetura do projeto
- **Áreas:** Backend, dados, segurança, desempenho

## Contexto

O backend usa Redis como cache compartilhado em stage/produção e já mantém o
JWKS OIDC em cache por 300 segundos. Ainda faltava um padrão explícito para
novas chaves e uma regra para evitar servir dados financeiros desatualizados.

## Decisão

- Adotar **300 segundos (5 minutos)** como TTL padrão de cache de aplicação para
  dados efêmeros não financeiros. Cada chave deve declarar o TTL explicitamente
  ou usar uma constante/configuração central com esse valor.
- Manter o TTL de JWKS em **300 segundos**, configurável por
  `OIDC_JWKS_CACHE_SECONDS`, com mínimo efetivo de 30 segundos. Rotação/expiração
  de chaves e falha de busca não devem ser ocultadas indefinidamente.
- Não colocar lançamentos, respostas de escrita, autorização por conta ou
  consolidados financeiros no cache genérico. Uma proposta futura de cache para
  saldo precisa definir invalidação após o processamento da outbox, consistência
  máxima tolerada, isolamento por conta e TTL próprio; o padrão de 5 minutos não
  deve ser aplicado automaticamente a esses dados.
- Cache é otimização descartável, nunca fonte de verdade. Falha/evicção deve
  permitir buscar a fonte autoritativa sem perder lançamentos nem eventos.
- Evitar dados pessoais e payloads financeiros em chaves/valores. Usar namespace
  por aplicação/ambiente e tamanho/serialização limitados.

## Alternativas consideradas

### Não definir TTL padrão

- **Vantagens:** cada dado pode usar qualquer janela.
- **Desvantagens:** chaves esquecidas podem permanecer indefinidamente e gerar
  inconsistência/custo.
- **Motivo para não escolher:** um padrão explícito reduz risco, mantendo exceções
  deliberadas por caso de uso.

### Cachear consolidados por cinco minutos

- **Vantagens:** pode reduzir leituras ao banco.
- **Desvantagens:** soma atraso ao processamento assíncrono e pode mostrar saldo
  antigo após a outbox já ter sido processada.
- **Motivo para não escolher:** primeiro medir o banco; qualquer cache de saldo
  precisa de invalidação explícita e requisito de consistência aprovado.

## Consequências

### Positivas

- Limita a vida de cache geral e torna o custo de cache mais previsível.
- Mantém dados financeiros sob fonte autoritativa e consistência definida.
- Facilita revisão de chaves e políticas por ambiente.

### Custos e riscos

- Cache de cinco minutos pode não servir para dados que mudam mais rápido; o
  caso deve escolher TTL menor ou não usar cache.
- TTL do JWKS implica janela de propagação de rotação; a configuração deve ser
  compatível com a política do provedor OIDC.

### Impactos operacionais

- **Desenvolvimento:** toda leitura/escrita de cache define TTL e invalidação
  quando aplicável; não guardar respostas financeiras por conveniência.
- **Deploy e infraestrutura:** usar Redis compartilhado em produção, namespace
  distinto por aplicação/ambiente e limites de memória/eviction documentados.
- **Observabilidade e suporte:** monitorar memória, evictions, hit/miss, latência
  e falhas; não registrar valores de cache.
- **Segurança e dados:** cache não deve guardar tokens de acesso nem conteúdo
  financeiro identificável sem avaliação específica.

## Plano de implementação e validação

- O JWKS já usa 300 segundos em `backend/config/oidc.php` e
  `backend/.env.example`.
- Documentar o padrão no requisito não funcional e nas skills de backend.
- Ao adicionar cache de aplicação, centralizar o valor padrão e exigir TTL
  explícito na revisão; não introduzir cache de saldo nesta decisão.

## Referências

- [Configuração OIDC](../../backend/config/oidc.php)
- [Requisitos não funcionais](../requirements/non-functional.md)
- [Segurança e operação](../operations/security-and-operations.md)
