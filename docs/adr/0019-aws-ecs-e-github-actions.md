# ADR-0019 — AWS, ECS/Fargate e GitHub Actions

- **Status:** Accepted
- **Data:** 2026-12-03

## Contexto

O projeto precisa de uma plataforma de execução proporcional ao domínio, reprodutível e com baixo custo operacional. A aplicação é um monólito modular Laravel com API, worker e PostgreSQL. O pipeline deve executar validações, publicar artefatos imutáveis e promover a mesma versão entre ambientes.

## Decisão

- AWS é o único provedor cloud.
- ECS/Fargate executa API e worker em serviços separados.
- PostgreSQL gerenciado é a fonte transacional.
- GitHub Actions executa CI e CD, com runners hospedados e autenticação AWS por OIDC.
- O mesmo digest de imagem é promovido de pré-produção para produção.
- Produção usa sa-east-1; pré-produção usa us-east-1.
- Promoção para produção exige aprovação de ambiente no GitHub e rollback por imagem anterior.
- Kubernetes e múltiplos provedores não fazem parte do baseline.

## Consequências

- Reduz a operação de infraestrutura e mantém o pipeline no mesmo sistema de controle de código.
- OIDC evita chaves AWS estáticas nos secrets do repositório.
- Runners hospedados reduzem custo fixo; runners self-hosted só serão adotados por requisito de rede, ferramenta ou capacidade.
- ECS/Fargate pode ser reavaliado se carga, isolamento ou requisitos de plataforma demonstrarem necessidade de outra opção.
- A pré-produção permanece isolada e dimensionada para aproximadamente metade do custo de produção.

## Fluxo de release

1. Pull request executa checks obrigatórios.
2. Tag ou execução manual aprovada inicia o workflow de release.
3. GitHub Actions executa testes, constrói a imagem e publica no ECR.
4. O workflow atualiza os serviços ECS da pré-produção.
5. Após aprovação do ambiente, o mesmo digest é promovido para produção.
