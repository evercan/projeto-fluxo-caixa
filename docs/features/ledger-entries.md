# Feature: registro e consulta de lançamentos

## Capacidade de negócio

Controlar os movimentos financeiros diários do comerciante por meio de
lançamentos de crédito e débito.

## Ator principal

Comerciante ou usuário autorizado a operar uma conta do comerciante.

## Objetivo e valor

Registrar entradas e saídas com histórico confiável, para que o comerciante
acompanhe a movimentação financeira e os dados possam alimentar o consolidado
diário.

## Escopo funcional

- Registrar lançamento de crédito ou débito.
- Consultar lançamentos da conta autorizada, com filtros de período e tipo e
  paginação.
- Identificar cada lançamento e registrar data de negócio e instante de
  criação.
- Manter lançamentos confirmados somente por inclusão; a API não oferece
  operação de edição ou remoção.
- Retornar confirmação da gravação independentemente da atualização do
  consolidado diário.

## Regras de negócio

1. Todo lançamento pertence a uma conta/comerciante.
2. O tipo é crédito ou débito; o valor informado é positivo. Crédito aumenta e
   débito reduz o saldo.
3. O valor deve preservar precisão monetária; não se admite arredondamento
   binário de ponto flutuante.
4. Cada lançamento tem moeda, data de negócio e descrição.
5. `business_date` é informado como data de negócio (`YYYY-MM-DD`); não há
   conversão de timestamp para data. Instantes técnicos são armazenados em UTC.
6. Lançamentos confirmados não são editados nem removidos pela API.
7. A identidade autenticada precisa estar autorizada para a conta. A
   indisponibilidade da consolidação não pode impedir o registro.
8. Reenvio da mesma intenção de criação deve ser idempotente para evitar
   duplicidade após timeout ou repetição de rede.

## Fluxo principal

1. Usuário autenticado informa tipo, valor, moeda, data de negócio e descrição.
2. Aplicação valida os campos e envia a intenção para a API.
3. API valida identidade, autorização e regras de domínio.
4. API persiste o lançamento e o evento/outbox de consolidação atomicamente.
5. Aplicação recebe confirmação do lançamento e informa que o consolidado pode
   levar algum tempo para refletir a movimentação.

## Critérios de aceite

- Dado um usuário autorizado e dados válidos, quando registrar um crédito ou
  débito, então o lançamento é persistido uma única vez e retornado com
  identificador.
- Dado um valor inválido ou dados incompletos, quando submeter, então a API
  rejeita a operação com erro de validação compreensível e estável.
- Dado um usuário sem acesso à conta, quando consultar ou registrar, então a
  operação é negada sem revelar dados da conta.
- Dado que o consumidor de consolidação esteja indisponível, quando registrar
  um lançamento, então o lançamento continua confirmado e o evento fica
  recuperável para processamento posterior.
- Dada a repetição de uma chave idempotente com mesmo conteúdo, então não se
  cria lançamento duplicado; com conteúdo diferente, a API responde conflito.
- Dado um lançamento confirmado, então a API não oferece edição ou remoção que
  altere o histórico silenciosamente.

## Fora de escopo inicial

Importação em lote, conciliação bancária, múltiplas moedas, regras fiscais,
integração direta com adquirentes, derivação da data de negócio a partir de um
timestamp com timezone por conta e estorno/compensação dependem de decisão de
produto futura. Uma futura função de estorno deverá ser um novo movimento
auditável e possuir contrato, autorização, idempotência e critérios de aceite
próprios.
