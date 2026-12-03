# ADR-0013: Retenção e expurgo de dados

- **Status:** Accepted
- **Data:** 2026-12-03
- **Decisores:** Arquitetura do projeto
- **Áreas:** Dados, segurança, operação, observabilidade

## Contexto

Logs e eventos operacionais podem crescer sem limite, mas lançamentos financeiros
são a fonte histórica do sistema e não podem receber a mesma política de descarte.
O projeto ainda não tinha prazo de retenção definido para logs, outbox e outros
dados temporários. A política também precisa respeitar obrigações legais,
regulatórias, contratuais e eventuais bloqueios de preservação.

## Decisão

- Reter logs de aplicação e infraestrutura por **30 dias** em produção. Redigir
  segredos e dados financeiros antes da ingestão. A política abrange armazenamento
  online nos coletores; backups e trilhas de auditoria podem ter prazos próprios.
- Usar **1 ano** como prazo máximo de retenção para dados operacionais elegíveis
  que já não sejam necessários, após conclusão e validação do processamento.
- Não expurgar automaticamente `ledger_entries`: são a fonte histórica
  financeira. Não expurgar `idempotency_records` enquanto o lançamento associado
  for mantido, pois a chave registrada protege contra duplicidade.
- Não expurgar eventos de outbox pendentes nem em dead-letter. Eventos já
  processados podem ser expurgados após 1 ano somente depois de confirmar o
  efeito no consolidado e garantir reconstrução de `daily_balances` a partir dos
  lançamentos. Eventos reprocessados passam a contar o prazo a partir de
  `processed_at` após a conclusão final.
- `daily_balances` acompanha o período de consulta dos lançamentos e é dado
  derivado reconstruível; não aplicar expurgo anual independente.
- Aplicar a política a dados de execução do framework (jobs concluídos, cache
  persistido e registros operacionais) conforme sua semântica e expiração. Não
  usar limpeza genérica que possa apagar filas vivas, dead-letter ou dados de
  negócio.
- Antes de ativar tarefas destrutivas, classificar os dados, definir retenção
  legal/contratual com responsáveis de negócio e privacidade, testar em modo de
  relatório e manter backup/restore verificados.

O prazo de 1 ano é um limite operacional proposto para dados elegíveis, não uma
regra para registros financeiros ou prazo jurídico universal. Se obrigação legal,
contratual, investigação ou legal hold exigir prazo maior, prevalece a preservação.

## Alternativas consideradas

### Expurgar todas as tabelas após um ano

- **Vantagens:** limite simples para crescimento do banco.
- **Desvantagens:** pode destruir histórico financeiro, deduplicação, trilha de
  recuperação e dados sob obrigação de preservação.
- **Motivo para não escolher:** tabelas têm finalidades e requisitos de retenção
  diferentes.

### Não expurgar nenhum dado

- **Vantagens:** facilita auditoria e reconstrução histórica.
- **Desvantagens:** crescimento indefinido e maior custo de armazenamento,
  consulta e exposição de dados.
- **Motivo para não escolher:** dados operacionais concluídos podem ser removidos
  depois de janela definida e validação de integridade.

## Consequências

### Positivas

- Preserva a fonte financeira e a deduplicação enquanto os lançamentos existirem.
- Limita a permanência de logs e dados operacionais sem finalidade ativa.
- Permite dimensionar custos com janelas explícitas de retenção.

### Custos e riscos

- Um job de expurgo precisa ser idempotente, auditável, limitado por lotes e
  observável; deve suportar dry-run, métricas, retry e pausa.
- Expurgo de outbox depende de ferramenta de reconstrução/reconciliação da
  projeção a partir de `ledger_entries`; implementar e validar antes de habilitá-lo.
- Os 30 dias de logs podem não atender a investigações ou contratos específicos;
  definir exceções/hold com acesso controlado.
- A retenção final de registros financeiros depende de validação jurídica,
  regulatória e do modelo de negócio antes da produção.

### Impactos operacionais

- **Desenvolvimento:** não adicionar cascade/delete de lançamentos nem limpeza
  ampla por idade; preservar registros pendentes e em dead-letter.
- **Deploy e infraestrutura:** configurar retenção de 30 dias em cada backend de
  logs. Não confundir retenção de logs com retenção de backup.
- **Observabilidade e suporte:** emitir contagem e idade dos registros elegíveis,
  quantidade expurgada, duração, falhas e último sucesso; alertar sobre job
  parado ou backlog elegível excessivo.
- **Segurança e dados:** eliminar/redigir dados pessoais desnecessários em logs;
  registrar responsável, janela e resultado das operações de expurgo.

## Plano de implementação e validação

- Documentar a política em `docs/requirements/non-functional.md` e
  `docs/operations/security-and-operations.md`.
- Configurar logs de produção para 30 dias no backend de telemetria escolhido.
- Implementar, em etapa posterior, comando de dry-run e job em lotes para dados
  elegíveis; exigir reconciliação antes de excluir outbox processada.
- Validar retenção/restore em stage e revisar os prazos com responsáveis legais
  e de negócio antes de produção.

## Referências

- [Requisitos não funcionais](../requirements/non-functional.md)
- [Segurança e operação](../operations/security-and-operations.md)
- [LGPD, art. 16](https://www.planalto.gov.br/ccivil_03/_ato2015-2018/2018/lei/l13709.htm)
