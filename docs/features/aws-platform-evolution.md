# Feature: plataforma AWS evolutiva e entrega contínua

## Capacidade

Executar stage e produção do Fluxo de Caixa em AWS com uma plataforma
proporcional ao workload atual, mantendo validações de integração contínua
obrigatórias e uma entrega controlada por GitHub Actions.

## Ator principal

Equipe de engenharia/operação responsável por validar mudanças e publicar
versões da aplicação.

## Objetivo e valor

Reduzir a carga operacional e o custo de plataforma sem comprometer integridade
financeira, segurança, capacidade de recuperação ou qualidade das releases.
Prover um caminho evolutivo: ECS/Fargate como padrão, com eventual adoção de
EKS condicionada a requisito técnico comprovado.

## Evolução por fases

1. **Primeira implantação:** monólito modular Laravel, PostgreSQL gerenciado e
   worker separado para consumir a outbox. Executar em ECS/Fargate na AWS;
   GitHub Actions realiza CD. Esta fase prioriza simplicidade operacional e preserva
   os limites funcionais já implementados.
2. **Escala medida:** adicionar escala horizontal e serviços gerenciados AWS
   conforme carga, SLO e falhas observados. Dimensionar API, worker, banco,
   cache e observabilidade com ensaios e métricas reais.
3. **Plataforma avançada condicional:** considerar Kubernetes/EKS, múltiplos
   clusters e implantação multi-região somente quando requisitos reais de
   disponibilidade, isolamento, portabilidade operacional ou escala justificarem
   o custo. Toda evolução permanece dentro da AWS; não adotar multi-cloud.

## Escopo

- AWS é o único provedor cloud para stage, produção e recuperação regional.
- ECS/Fargate executa a API Laravel e o worker outbox como serviços distintos,
  compartilhando o artefato de aplicação.
- GitHub Actions é o orquestrador de CD: release, deploy em stage, smoke/DAST,
  aprovação e promoção do mesmo artefato à produção.
- GitHub Actions executa CI em push/PR e fornece checks obrigatórios para
  integração de código.
- Contas, redes, dados, segredos e permissões de stage e produção são isolados. Produção fica em `sa-east-1`; stage econômico fica em `us-east-1`, uma AZ e com agenda de horário comercial. Carga e latência de usuários brasileiros devem ser validadas em setup representativo em São Paulo. Stage não substitui DR.
- Serviços como RDS, Redis, CloudFront, WAF e recuperação regional são adotados
  conforme requisitos aprovados, sizing e custo; não são presumidos por padrão.

## Fluxo principal

1. Desenvolvedor abre Pull Request.
2. GitHub Actions executa lint, testes, build e checks definidos; branch
   protection bloqueia merge quando algum check obrigatório falha.
3. Após merge/tag aprovada, GitHub Actions obtém o commit validado, constrói a imagem
   imutável e executa geração de SBOM e scan de imagem/dependências de release.
4. GitHub Actions implanta o mesmo digest em stage ECS, executa smoke tests e DAST
   autenticado com dados descartáveis.
5. Após aprovação operacional, GitHub Actions promove o mesmo digest à produção ECS,
   registra commit/digest e mantém caminho de rollback.

## Validação CI existente

O workflow `.github/workflows/ci.yml` já executa:

- testes unitários da ferramenta de carga Python;
- `npm ci`, testes Angular com coverage e build;
- Laravel Pint em modo de verificação PSR-12;
- PHPUnit unitário, feature e integração em PostgreSQL, com coverage;
- publicação dos artefatos de coverage.

Ainda não há lint de OpenAPI, auditoria automatizada de dependências, SAST
explícito, build de imagem nem scan de container no workflow. Esses itens são
pendências, não controles ativos. Priorizar lint do contrato e auditoria de
dependências em GitHub Actions; manter SBOM/scan de imagem e DAST stage nos
gates GitHub Actions de release. Segredos de deploy nunca são disponibilizados a PRs
de forks.

## Critérios de aceite

- Dado um Pull Request para `main` ou `develop`, quando os checks CI existentes
  falharem, então a branch protegida não permite merge.
- Dado um PR aprovado, então o CI registra os resultados de backend, frontend,
  ferramenta de carga e coverage sem credenciais de deploy.
- Dado um commit liberado para CD, então GitHub Actions implanta em stage ECS e executa
  smoke tests sem reconstruir um artefato diferente para produção.
- Dado um resultado de DAST acima do limiar definido, então GitHub Actions bloqueia a
  promoção até correção ou exceção formal com responsável e prazo.
- Dada aprovação de produção, então GitHub Actions promove o mesmo digest validado em
  stage, registra evidências e oferece rollback para a versão anterior.
- Stage está em `us-east-1` e produção em `sa-east-1`, com isolamento de conta/rede/configuração; não
  há dependência de GCP ou cluster Kubernetes no caminho padrão.
- Adoção futura de EKS exige ADR com requisito, custo comparativo e capacidade
  operacional demonstrados.

## Referências

- [ADR-0019 — AWS, ECS/Fargate e GitHub Actions](../adr/0019-aws-ecs-e-GitHub Actions-cd.md)
- [Proposta de arquitetura evolutiva](../architecture/proposta-arquitetura-evolutiva.md)
- [CI GitHub Actions](../../.github/workflows/ci.yml)
- [Arquitetura-alvo](../architecture/target-deployment.md)
- [Runbook de produção](../operations/production-runbook.md)
