# ADR-0019: AWS único, ECS/Fargate e GitHub Actions para CD

- **Status:** Accepted
- **Data:** 2026-12-03
- **Decisores:** Responsáveis pelo projeto
- **Substitui:** Parte da ADR-0017 (plataforma e topologia de ambientes)
- **Áreas:** cloud, execução, CI/CD, operação, custos

## Contexto

A ADR-0017 definiu EKS em AWS para produção, GKE em GCP para stage e um EKS
separado de plataforma para Rancher/GitHub Actions. O repositório não contém essa
infraestrutura e não há requisito confirmado de multi-cloud ou Kubernetes que
justifique três clusters e dois provedores. O sistema é composto por uma SPA,
uma API Laravel stateless, um worker e PostgreSQL; API e worker já compartilham
uma imagem Docker. O workflow GitHub Actions existente executa validações de CI.
GitHub Actions deve permanecer como ferramenta de Continuous Delivery.

## Decisão

- AWS será o único provedor cloud para stage, produção e recuperação regional.
- ECS com AWS Fargate será o padrão de execução da API e do worker. Stage e
  produção usarão serviços isolados por conta/rede/configuração, com o mesmo
  artefato. EKS poderá ser reconsiderado mediante requisito explícito e análise
  de custo/operação que demonstre benefício.
- Usar RDS PostgreSQL, S3/CloudFront, ALB, Secrets Manager/KMS e Redis gerenciado
  quando os requisitos de isolamento, disponibilidade e rate limit distribuído
  justificarem cada serviço. A implantação regional/DR depende dos RPO/RTO
  aprovados; não inferir multi-region apenas por usar AWS.
- GitHub Actions permanece o CI para lint, testes, build e checks de PR. GitHub Actions
  permanece a autoridade de CD: construir/publicar release, implantar em stage,
  executar smoke/DAST, solicitar aprovação humana e promover o mesmo digest à
  produção. Não duplicar no GitHub Actions todo o ciclo de validação de PR.
- GitHub Actions não exige cluster EKS de plataforma. Hospedar o controller em compute
  AWS isolado e persistente conforme política operacional; executar agents
  efêmeros em ECS/Fargate ou compute isolado, com IAM de curta duração e sem
  credenciais estáticas. A disponibilidade/backup do controller deve ter dono.

## Validações CI

O workflow `.github/workflows/ci.yml` já cobre testes Python da ferramenta de
carga, testes Angular com coverage e build, Pint PSR-12, suítes PHPUnit
unitária/feature/integração em PostgreSQL e artefatos de coverage. Deve ser
exigido como check obrigatório em PR para `main` e `develop`.

Ainda não há no workflow lint do OpenAPI, auditoria de dependências, build/scan
das imagens ou SAST explícito. Adicionar esses gates em mudanças versionadas e
confirmar execução verde antes de tratá-los como controles ativos. GitHub Actions
executa SBOM e scan de imagem antes da publicação de release, e DAST autenticado
em stage antes da aprovação de produção. Segredos de deploy não são expostos a
jobs de PR de forks.

## Alternativas consideradas

### EKS e multi-cloud

- **Vantagens:** Kubernetes padronizado entre provedores e portabilidade de
  manifests.
- **Desvantagens:** control planes, nodes, gestão, atualização e conhecimento
  operacional em três clusters; stage em outro provedor não constitui DR.
- **Motivo para não escolher agora:** não há necessidade Kubernetes/multi-cloud
  confirmada e ECS cobre o formato de workload atual.

### ECS sobre EC2

- **Vantagens:** pode reduzir custo em uso contínuo previsível e permitir
  capacity providers.
- **Desvantagens:** operação de instâncias, AMIs, capacidade e patches.
- **Motivo para não escolher como padrão inicial:** Fargate minimiza trabalho de
  plataforma enquanto volume/custo ainda não foram medidos. Reavaliar com
  métricas reais.

### GitHub Actions também para CD

- **Vantagens:** menos ferramentas operacionais.
- **Desvantagens:** contraria o requisito de manter GitHub Actions no CD.
- **Motivo para não escolher:** GitHub Actions permanece como solicitado; GitHub
  Actions faz CI e fornece evidência/checks ao pipeline de entrega.

## Consequências

- Menos serviços de plataforma e um único provedor reduzem variedade operacional.
- ECS/Fargate não fornece compatibilidade Kubernetes; workloads futuros que
  dependam de operadores/CRDs exigirão revisão da decisão.
- O custo antigo de EKS/GKE e a estimativa comparativa multi-cloud deixam de ser
  orçamento válido; recalcular ECS/Fargate e GitHub Actions no AWS Pricing Calculator.
- Stage deve ter isolamento e sizing suficiente para os ensaios que comprovam
  NFRs; reduzir custo de stage não pode invalidar a evidência de capacidade.
- RPO/RTO regional, tamanho de stage, hospedagem de GitHub Actions e serviços geridos
  opcionais ainda precisam de aprovação e estimativa concreta antes de
  provisionar.

## Plano de validação

- Atualizar arquitetura de implantação, runbook, blueprint, C4 e estimativa de
  custos para AWS/ECS e GitHub Actions.
- Proteger branches para exigir o workflow CI existente.
- Adicionar lint OpenAPI e auditoria de dependências ao CI; adicionar build/scan
  de imagem/SBOM e DAST em seus estágios definidos.
- Construir imagem única, implantá-la em stage ECS, executar smoke tests e
  ensaio de 50 req/s, então demonstrar aprovação/rollback em produção controlada.
- Substituir o baseline EKS/GKE anterior na ADR-0017 por status supersedido para
  topologia; preservar seus objetivos de serviço apenas se continuarem aceitos.

## Referências

- [ADR-0017 — baseline de operação anterior](0017-operacao-de-producao-aws.md)
- [Workflow CI](../../.github/workflows/ci.yml)
- [Arquitetura-alvo](../architecture/target-deployment.md)
- [Runbook de produção](../operations/production-runbook.md)
- [Estimativa de custos](../operations/cost-estimate.md)
