# ADR-0017 — Operação de produção na AWS

- **Status:** Superseded by ADR-0019
- **Data:** 2026-12-03

## Contexto

Esta decisão registrava uma proposta anterior de implantação. Ela foi substituída pela arquitetura AWS com ECS/Fargate e GitHub Actions.

## Decisão vigente

A arquitetura atual está documentada na ADR-0019: AWS como provedor, ECS/Fargate para API e worker, GitHub Actions para CI/CD, produção em São Paulo e pré-produção em Virginia.

## Observação

Metas de disponibilidade, recuperação, segurança e observabilidade continuam válidas quando referenciadas pelos documentos atuais, mas devem ser avaliadas contra a topologia vigente. Este ADR não deve ser usado como instrução de provisionamento.
