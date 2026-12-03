# ADR-0012: Padronização de severidade de logs e status HTTP

- **Status:** Accepted
- **Data:** 2026-12-02
- **Decisores:** Arquitetura do projeto
- **Áreas:** Backend, observabilidade, operação e segurança
- **Relacionada:** [ADR-0011](0011-observabilidade-local-open-telemetry.md)

## Contexto

Os logs estruturados da API registram eventos e códigos HTTP, mas não havia
critério comum para escolher a severidade (`INFO`, `WARNING`, `ERROR` etc.).
Severidade de log e status HTTP descrevem coisas diferentes: a primeira indica
a importância operacional do evento; o segundo é o resultado do protocolo HTTP.
Usar um no lugar do outro cria alertas ruidosos e dificulta consultas entre
serviços.

## Decisão

Adotar os oito níveis PSR-3/Monolog, serializados em maiúsculas no campo
estruturado `level`: `EMERGENCY`, `ALERT`, `CRITICAL`, `ERROR`, `WARNING`,
`NOTICE`, `INFO` e `DEBUG`. Na aplicação Laravel, usar os métodos PSR-3
correspondentes (`emergency`, `alert`, `critical`, `error`, `warning`, `notice`,
`info` e `debug`); não inventar níveis como `SUCCESS`, `FATAL` ou `TRACE`.

O campo `status_code` guarda o código HTTP numérico e permanece independente de
`level`. Quando aplicável, eventos devem usar `event` estável, `service`,
`correlation_id`, `trace_id`/`span_id` (quando houver tracing), `route` sem
parâmetros sensíveis e campos próprios do evento. Exceções usam `error.type`,
`error.code` e mensagem segura; stack trace somente em logs de erro e nunca
inclui credenciais, tokens, payload financeiro ou identificadores de conta.
Stack traces ficam restritos a eventos `ERROR` ou mais severos.

Para o evento de conclusão HTTP `http.api.request.completed`, aplicar esta
classificação padrão:

| Resposta/condição | Severidade | Uso |
| --- | --- | --- |
| HTTP 2xx ou 3xx | `INFO` | Requisição concluída normalmente. |
| HTTP 4xx esperado (por exemplo, validação, recurso ausente ou conflito de negócio), exceto 401/403/429 | `INFO` | Resultado esperado de entrada ou regra do cliente; não é falha do servidor. |
| HTTP 401, 403 ou 429 | `WARNING` | Acesso negado ou limite de taxa; usar amostragem/agrupamento para evitar ruído. |
| HTTP 5xx | `ERROR` | Requisição falhou no servidor; associar exceção segura quando disponível. |

Para outros eventos, usar os níveis conforme impacto, não apenas o código HTTP:

| Nível | Critério |
| --- | --- |
| `DEBUG` | Detalhe temporário de diagnóstico, desabilitado ou restrito em produção. |
| `INFO` | Operação normal ou evento de negócio relevante, sem ação imediata. |
| `NOTICE` | Mudança incomum, mas esperada, que pode merecer acompanhamento. |
| `WARNING` | Degradação recuperável, retentativa, dependência lenta ou situação que exige atenção. |
| `ERROR` | Operação falhou, mas o processo/serviço continua atendendo outras operações. |
| `CRITICAL` | Capacidade essencial degradada ou indisponível, requer intervenção prioritária. |
| `ALERT` | Ação corretiva imediata necessária. |
| `EMERGENCY` | Sistema inutilizável; operação emergencial imediata necessária. |

Alertas devem ser derivados de sinais agregados, como taxa de 5xx, duração,
disponibilidade e backlog, e não de cada linha individual. `DEBUG` não deve ser
ativado indiscriminadamente em produção.

## Consequências

### Positivas

- Severidade pode ser agregada consistentemente entre Laravel, worker e
  dependências.
- Respostas 4xx esperadas não são confundidas com falhas de servidor.
- Consultas e alertas podem separar resultado HTTP (`status_code`) de impacto
  operacional (`level`).

### Custos e riscos

- Cada novo evento precisa escolher sua severidade conforme os critérios desta
  ADR; severidades muito altas ou logs repetidos podem gerar ruído.
- A classificação HTTP precisa preservar exceções explícitas, como 401/403/429,
  sem tratar todo 4xx como indisponibilidade.
- O listener atual registra `http.api.request.completed` com `INFO` fixo; a
  aplicação dessa regra ao código e às consultas dos dashboards é um ajuste de
  implementação pendente. Até lá, consultas de falha devem usar `status_code`.

## Referências

- [ADR-0011: observabilidade local](0011-observabilidade-local-open-telemetry.md)
- [PSR-3: Logger Interface](https://www.php-fig.org/psr/psr-3/)
- [Requisitos não funcionais](../requirements/non-functional.md)
