# ADR-LIT-002: Registrar no log do SEI também a consulta de lançamentos ao SIGEC, com resumo por agendamento

- Status: aceita
- Data: 2026-11-26
- Proprietário: desenvolvedor responsável pela demanda do log da integração com o SIGEC
- Participantes afetados: área gestora do Controle Litigioso, administradores do SEI, área responsável pela proteção de dados pessoais, equipe do Sistema de Arrecadação e equipe de desenvolvimento do módulo
- Escopo: cliente SOAP do módulo (`MdLitSoapClienteRN`) nas operações de escrita no Sistema de Arrecadação e na consulta de lançamentos: ao abrir a tela de situação, depois da inclusão e do cancelamento, no Vincular Lançamento e no agendamento `MdLitAgendamentoAutomaticoRN :: consultarLancamento`; RT-LIT-001 e RT-LIT-002
- Substitui: ADR-LIT-001
- Substituída por: nenhuma

## Contexto

A [ADR-LIT-001](ADR-LIT-001-log-da-integracao-sigec.md) passou a registrar no log do SEI cada operação de escrita no Sistema de Arrecadação (SIGEC), com os dados completos e gravação fora da transação, e deixou a consulta de lançamentos de fora. O desenvolvedor pediu também o registro da consulta.

A consulta acontece em dois contextos. Na tela, cada consulta é de um lançamento só, feita para o usuário que abriu a tela ou que acabou de incluir, cancelar ou vincular um lançamento. No agendamento, que roda a cada 4 horas, o módulo consulta todos os lançamentos em situação acompanhada, um por um, numa única execução. Um registro por consulta no agendamento multiplicaria o volume do log sem ajudar a achar o problema, que está nas falhas.

As decisões da ADR-LIT-001 continuam valendo: o registro usa o log e a tela Infra > Log que o SEI já tem, leva os dados completos enviados ao SIGEC, inclusive CPF e CNPJ, e é gravado fora da transação, para sobreviver ao rollback.

## Critérios da decisão

- Registrar cada operação de escrita no SIGEC, com tipo Erro na falha e tipo Informação no sucesso, como na ADR-LIT-001.
- Registrar cada consulta de lançamento feita na tela.
- Mostrar, para cada execução do agendamento, quantos lançamentos foram atualizados e quantos falharam.
- Registrar cada falha de consulta, inclusive no agendamento, com os dados da chamada.
- Manter o registro quando a transação é desfeita.
- Não exigir tabela, parâmetro, recurso SIP nem script de release novos.
- Não alterar o core.

## Alternativas consideradas e tradeoffs

### A. Manter a consulta fora do log (ADR-LIT-001)

Não gera volume novo, mas a consulta que falha na tela ou no agendamento não deixa registro com os dados da chamada. Rejeitada pelo pedido do desenvolvedor.

### B. Um registro individual para cada consulta, também no agendamento

Dá o detalhe de cada chamada, mas cada execução do agendamento gera um registro por lançamento acompanhado, a cada 4 horas, e as falhas ficam misturadas com os sucessos. Rejeitada.

### C. Só um resumo por execução do agendamento

Tem o menor volume, mas a falha de um lançamento não traz a requisição nem o retorno do SIGEC, e a análise exige reproduzir a chamada. Rejeitada.

### D. Registro individual na tela, resumo no agendamento e registro individual de cada falha do agendamento

Na tela, toda consulta gera o registro individual. No agendamento, o sucesso entra só na contagem do resumo, e cada falha gera também o registro individual de erro. Adotada.

## Decisão e justificativa

Cada operação de escrita no SIGEC e cada consulta de lançamento feita na tela geram um registro individual no log do SEI, do tipo Informação no sucesso e Erro na falha. Cada execução do agendamento de consulta gera um registro de resumo com o total de lançamentos atualizados e o total de falhas, e cada falha gera também o registro individual de erro. Os registros levam os dados completos enviados ao SIGEC e são gravados fora da transação, como na ADR-LIT-001. A decisão atende aos critérios porque guarda o detalhe onde ele ajuda, nas chamadas da tela e nas falhas, e resume o que é repetitivo. O formato de cada registro fica no RT-LIT-001 e no RT-LIT-002 de [requisitos-tecnicos.md](../../../requisitos-ancorados/litigioso/requisitos-tecnicos.md).

## Consequências

### Favoráveis

- A consulta que falha na tela ou no agendamento fica registrada com a requisição e o retorno do SIGEC.
- Cada execução do agendamento mostra, num registro só, quantos lançamentos foram atualizados e quantos falharam.
- Continuam valendo as consequências favoráveis da ADR-LIT-001.

### Desfavoráveis

- O volume do log cresce com cada consulta feita na tela e com um resumo por execução do agendamento.
- CPF, CNPJ e o conteúdo enviado ao SIGEC também ficam visíveis em Infra > Log para as consultas, como já acontece nas operações de escrita.
- O sucesso de cada lançamento no agendamento não tem registro individual, só a contagem.
- Continuam valendo as consequências desfavoráveis da ADR-LIT-001.

## Verificação

Testes PHPUnit em `tests/unit/sei/web/modulos/litigioso/`, vistos falhando antes da mudança e passando com o código real: formato do registro individual da consulta no sucesso e na falha, contagem e formato do resumo do agendamento, registro individual só das falhas do agendamento, e gravação depois do rollback. Os testes da ADR-LIT-001 continuam valendo.

## Gatilhos de revisão

- Orientação da área responsável pela proteção de dados pessoais contra o registro de CPF, CNPJ ou requisição completa.
- Volume do log que atrapalhe a administração.
- Saída das chamadas ao SIGEC de dentro da transação, que dispensa a gravação no encerramento.
- Troca do SOAP por outra forma de integração com o SIGEC.

## Referências

- Demanda sem issue do log da integração com o SIGEC, pedida pelo desenvolvedor em 2026-11-25 e ampliada em 2026-11-26.
- [ADR-LIT-001](ADR-LIT-001-log-da-integracao-sigec.md).
- [MdLitSoapClienteRN](../../../../fontes/sei/src/main/php/sei/web/modulos/litigioso/rn/MdLitSoapClienteRN.php), `MdLitConsultarLancamentoRN` e `MdLitAgendamentoAutomaticoRN`.
- [README das ADRs](../README.md).
