# ADR-0020 — Produção em São Paulo e stage econômico em Virginia

- **Status:** Accepted
- **Data:** 2026-12-03
- **Decisores:** responsáveis pelo projeto

## Contexto

O ambiente de produção atende usuários e requisitos operacionais no Brasil. O Stage é usado principalmente para integração, demonstração e validações funcionais, e precisa ter custo recorrente reduzido. Manter os dois ambientes na região de São Paulo eleva custos de rede, especialmente NAT Gateway. Stage não precisa reproduzir continuamente a latência brasileira nem a alta disponibilidade de produção.

## Decisão

- Produção permanece em AWS `sa-east-1` (São Paulo), com topologia multi-AZ conforme requisitos de disponibilidade.
- Stage passa a AWS `us-east-1` (N. Virginia), isolado de produção por conta, rede, dados, secrets e permissões. Usar duas AZs, capacidade de pré-produção e agenda de execução em horário comercial, quando compatível com o uso da equipe.
- Stage usa dados sintéticos ou anonimizados; nunca dados financeiros reais.
- Stage em Virginia serve para validações funcionais, integração, smoke tests e demonstrações. Não serve, por si só, como evidência de latência no Brasil, capacidade equivalente à produção, alta disponibilidade ou recuperação de desastre.
- Ensaios de desempenho/latência brasileira devem ocorrer em ambiente representativo em `sa-east-1`, com sizing e caminho de rede equivalentes ao perfil que se deseja validar.
- Stage em `us-east-1` não conta como DR: indisponibilidade dessa região afetará Stage e quaisquer recursos de recuperação nela. Definir região de DR somente com RPO/RTO aprovados, isolamento e estimativa de custo.
- Jenkins pode orquestrar a agenda e os deploys; IaC deve registrar a topologia por região e tornar a recriação do Stage repetível.

## Consequências

- Reduz o custo fixo estimado de NAT no Stage em cerca de US$ 103/mês ao substituir dois NATs em `sa-east-1` por um em `us-east-1`, antes do tráfego.
- Compute agendado reduz horas faturáveis do Fargate; NAT e ALB ainda custam por hora enquanto provisionados. A estimativa vigente, detalhada em [`cost-estimate.md`](../operations/cost-estimate.md), é ~US$ 136/mês para Stage, ~US$ 895/mês para produção e ~US$ 35/mês de CI/CD compartilhado, total estimado de ~US$ 1.066/mês. Stage usa duas AZs e dados sintéticos/anonimizados. Os valores incluem premissas de horas, banco, volume de logs/tráfego e número de recursos; consumo acima dessas premissas pode aumentar a fatura.
- A transferência entre regiões pode adicionar latência e custo quando componentes ou dados atravessarem regiões; manter o tráfego de cada ambiente local à sua região sempre que possível.
- O Stage não comprova comportamento regional brasileiro; planejar um teste temporário em São Paulo quando esse requisito surgir.
- Stage e DR não devem competir por capacidade/recursos na mesma região sem isolamento, limites e plano explícitos.

## Alternativas consideradas

1. **Stage em São Paulo, multi-AZ:** oferece maior fidelidade geográfica, mas mantém custos maiores sem requisito contínuo que justifique.
2. **Stage em Virginia com duas AZs e dois NATs:** maior resiliência, porém desproporcional para um ambiente econômico e agendado.
3. **Stage local com Docker Compose:** menor custo cloud, adequado ao desenvolvimento, mas não substitui a validação de integração/deploy em AWS.

## Revisão

Revisar a decisão se Stage passar a sustentar testes de desempenho, requisitos de disponibilidade, dados regulados, validação regional brasileira ou recuperação de desastre.
