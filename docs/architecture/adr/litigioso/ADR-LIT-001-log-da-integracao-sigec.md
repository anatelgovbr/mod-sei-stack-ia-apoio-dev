# ADR-LIT-001: Registrar no log do SEI cada operação de escrita no SIGEC, com os dados completos e fora da transação

- Status: descontinuada
- Data: 2026-11-25
- Proprietário: desenvolvedor responsável pela demanda do log da integração com o SIGEC
- Participantes afetados: área gestora do Controle Litigioso, administradores do SEI, área responsável pela proteção de dados pessoais, equipe do Sistema de Arrecadação e equipe de desenvolvimento do módulo
- Escopo: cliente SOAP do módulo (`MdLitSoapClienteRN`) nas funcionalidades de escrita no Sistema de Arrecadação: incluir, cancelar, retificar e suspender lançamento, denegar e cancelar recurso e gerar número do interessado para entidade não outorgada; RT-LIT-001
- Substitui: nenhuma
- Substituída por: ADR-LIT-002

## Contexto

O módulo envia ao Sistema de Arrecadação (SIGEC) as operações que criam e alteram os créditos da multa. Hoje só a falha SOAP fica no log do SEI, em texto livre, com o tipo Informação, às vezes duas vezes, e sem os dados que identificam o crédito. O sucesso não deixa registro.

O log do SEI (`LogSEI`, tabela `infra_log`) é gravado na mesma conexão do banco do SEI. Como as chamadas ao SIGEC acontecem dentro da transação da operação, um erro depois da chamada desfaz a transação e apaga o log junto. Na #85915, o SIGEC criou um crédito que o SEI desfez em seguida, e não sobrou registro da chamada.

O desenvolvedor pediu um log em formato fixo para cada chamada, com CPF ou CNPJ, dado complementar, sequencial, requisição e resposta. O CPF e a requisição completa são dados pessoais, e o `infra_log` é consultado pelos administradores do SEI em Infra > Log. Isso diverge da orientação do [AGENTS.md](../../../../AGENTS.md) de nunca registrar dado pessoal em log e do padrão do Peticionamento ([MdPetRastreioINT](../../../../fontes/sei/src/main/php/sei/web/modulos/peticionamento/int/MdPetRastreioINT.php)), que grava o rastro sem dado pessoal.

## Critérios da decisão

- Registrar cada operação de escrita no SIGEC, com tipo Erro na falha e tipo Informação no sucesso.
- Manter o registro mesmo quando a transação da operação é desfeita.
- Identificar no registro o crédito e o interessado, para conferência com o SIGEC.
- Não mudar o resultado nem as mensagens das operações.
- Não exigir tabela, parâmetro, recurso SIP nem script de release novos.
- Não alterar o core.

## Alternativas consideradas e tradeoffs

### A. Manter o log atual

Não exige mudança, mas o sucesso continua sem registro, a falha continua com o tipo errado e o registro some no rollback. Rejeitada.

### B. Registrar com CPF e CNPJ mascarados, sem a requisição completa

Segue a orientação do `AGENTS.md` sobre dado pessoal, mas o registro deixa de identificar o interessado e o conteúdo enviado ao SIGEC. Rejeitada pelo proprietário em 2026-11-25, que decidiu registrar os dados completos.

### C. Gravar o log no momento da chamada

É a forma mais simples, mas o registro entra na transação da operação e é apagado no rollback, que é justamente o caso em que ele mais importa. Rejeitada.

### D. Gravar numa conexão separada, como a do banco de auditoria

O registro sobreviveria ao rollback, mas o banco de auditoria pode ficar em outro servidor e não ter a tabela `infra_log`, e a troca de conexão do `LogSEI` afetaria o log de todo o SEI na requisição. Rejeitada.

### E. Tabela própria do módulo

Permitiria consulta e retenção próprias, mas exige script de release e tela nova, e o SEI já tem a tela Infra > Log. Rejeitada.

### F. Log do SEI com os dados completos, gravado depois da transação

O texto é montado no cliente SOAP do módulo. Sem transação aberta, ele é gravado na hora. Com transação aberta, fica em memória e é gravado no encerramento da requisição, fora da transação, com o mesmo mecanismo de execução depois do commit usado em [MdAptIntegracao](../../../../fontes/sei/src/main/php/sei/web/modulos/apoio-plano-trabalho/MdAptIntegracao.php). Adotada.

## Decisão e justificativa

Cada operação de escrita no SIGEC gera um registro no log do SEI, com tipo Erro na falha e tipo Informação no sucesso. O registro leva CPF ou CNPJ completo, dado complementar, sequencial, requisição e resposta, e é gravado fora da transação da operação, na hora ou no encerramento da requisição. A decisão atende aos critérios porque usa o log e a tela que o SEI já tem, fica concentrada no cliente SOAP do módulo e mantém o registro quando a operação é desfeita. O formato do registro e a lista de funcionalidades ficam no RT-LIT-001 de [requisitos-tecnicos.md](../../../requisitos-ancorados/litigioso/requisitos-tecnicos.md).

## Consequências

### Favoráveis

- A chamada ao SIGEC fica registrada mesmo quando o SEI desfaz a operação, o que permite conferir crédito criado ou alterado só do lado do SIGEC.
- O registro tem formato fixo, com o tipo certo, e substitui os registros duplicados em texto livre.
- Não há tabela, parâmetro nem script de release novos.

### Desfavoráveis

- CPF, CNPJ e o conteúdo enviado ao SIGEC ficam visíveis a quem acessa Infra > Log, diferente da orientação do `AGENTS.md`. A exceção vale só para este log.
- O registro guardado em memória pode se perder se a requisição terminar de forma abrupta, como pela morte do processo do PHP.
- As consultas ao SIGEC, inclusive as do agendamento, não geram registro novo.
- A falha na carga do WSDL continua registrada só pelo core, sem o formato do RT-LIT-001.

## Verificação

Testes PHPUnit em `tests/unit/sei/web/modulos/litigioso/`, vistos falhando antes da mudança e passando com o código real: formato e tipo do registro no sucesso e na falha, em SOAP 1.1 e 1.2; operação inexistente; campos ausentes; registro único por chamada; e gravação depois do rollback. O teste e2e do Controle Litigioso verifica, com a integração apontando para um endereço fora do ar, o registro de erro em Infra > Log depois de a operação ser desfeita.

## Gatilhos de revisão

- Orientação da área responsável pela proteção de dados pessoais contra o registro de CPF, CNPJ ou requisição completa.
- Saída das chamadas ao SIGEC de dentro da transação, que dispensa a gravação no encerramento.
- Pedido para registrar as consultas ou o agendamento.
- Troca do SOAP por outra forma de integração com o SIGEC.

## Referências

- Demanda sem issue do log da integração com o SIGEC, pedida pelo desenvolvedor em 2026-11-25, e Redmine #85915.
- [MdLitSoapClienteRN](../../../../fontes/sei/src/main/php/sei/web/modulos/litigioso/rn/MdLitSoapClienteRN.php), `LogSEI` e `InfraLog` (InfraPHP).
- [README das ADRs](../README.md).
