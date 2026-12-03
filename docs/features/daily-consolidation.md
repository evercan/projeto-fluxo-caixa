# Feature: consolidação diária

## Capacidade de negócio

Disponibilizar ao comerciante o saldo consolidado por dia, agregando os
lançamentos da conta.

## Ator principal

Comerciante ou usuário autorizado a consultar uma conta.

## Objetivo e valor

Oferecer uma visão diária consistente de créditos, débitos e saldo líquido para
apoiar o acompanhamento e a tomada de decisão financeira.

## Escopo funcional

- Consolidar créditos e débitos por conta, moeda e data de negócio.
- Consultar consolidados por intervalo de datas, com paginação quando
  aplicável.
- Informar quando o consolidado foi atualizado pela última vez e sinalizar
  pendência/defasagem quando houver.
- Reprocessar eventos pendentes sem duplicar valores.

## Regras de negócio

1. Créditos são somados como entradas e débitos como saídas; saldo líquido do
   período diário corresponde a créditos menos débitos.
2. O agregado é isolado por conta, moeda e data de negócio.
3. A data de negócio é o campo civil `YYYY-MM-DD` enviado no lançamento; a API
   não converte um instante para data. Se uma integração futura enviar
   timestamps, a timezone da conta deverá ser configurada e as bordas do dia
   definidas sem ambiguidade.
4. A consolidação pode ser eventualmente consistente após um lançamento. A
   resposta ou interface deve permitir identificar sua atualização mais
   recente.
5. Reprocessar a mesma origem não pode contar duas vezes o mesmo lançamento.
6. A indisponibilidade desta capacidade não pode interromper a gravação de
   lançamentos.

## Fluxo principal

1. Um lançamento confirmado publica evento/outbox de forma durável.
2. O consumidor processa o evento e atualiza o agregado diário de forma
   idempotente.
3. Usuário autenticado solicita consolidados para período autorizado.
4. API verifica acesso, retorna os valores agregados e o instante de atualização.
5. Se houver atraso, a API/interface identifica o consolidado como pendente ou
   defasado conforme o contrato.

## Critérios de aceite

- Dado um período e conta autorizados, quando consultar, então a resposta
  retorna créditos, débitos, saldo líquido, moeda, data e `updated_at`.
- Dado um novo lançamento, quando ele for processado, então o consolidado do
  dia de negócio correspondente reflete o valor uma única vez.
- Dado que processamento esteja atrasado, quando consultar, então a resposta
  permite identificar a última atualização e não afirma atualidade falsa.
- Dado que o consumidor falhe e seja reiniciado/reprocessado, então eventos
  recuperáveis atualizam o agregado sem duplicidade.
- Dado um usuário sem escopo ou acesso à conta, então a consulta é negada sem
  expor dados de terceiros.

## Requisito de carga associado

O enunciado define pico de 50 requisições por segundo e perda máxima de 5% para
o serviço de consolidado. Critérios mensuráveis, duração do pico e definição de
“perda” devem ser fechados no plano de teste de carga e na documentação de
requisitos não funcionais.
