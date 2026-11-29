# ADR-PET-009: Enviar o motivo do rollback no aviso ao administrador e no rastro

- Status: aceita
- Data: 2026-11-10
- Proprietário: desenvolvedor responsável pela demanda de correção do rollback do Peticionamento Externo
- Participantes afetados: área gestora do Peticionamento, administradores do SEI que recebem o aviso, segurança da informação e equipe de desenvolvimento do módulo
- Escopo: aviso do rollback (`MdPetAvisoRollbackRN`) e rastro (`MdPetRastreioINT`) da conclusão do Peticionamento de Processo Novo, do Peticionamento Intercorrente, da Resposta a Intimação, da Vinculação de Responsável Legal e da Alteração de Responsável Legal (`MdPetProcessoRN`, `MdPetIntercorrenteProcessoRN`, `MdPetVinculoUsuExtRN` e `MdPetVincRepresentantRN`); RT-PET-020 e RT-PET-021
- Substitui: ADR-PET-008
- Substituída por: nenhuma

## Contexto

A [ADR-PET-008](ADR-PET-008-aviso-do-rollback-ao-administrador.md) manda ao administrador do SEI um e-mail de texto fixo a cada rollback, com o fluxo, o processo, a classe e o local da causa e o UUID do rastro, sem a mensagem do erro. O rastro da RT-PET-020 segue a mesma regra: a linha de falha traz só a classe, o arquivo e a linha da causa.

Na homologação de 2026-11-10, um PDF acima do limite do SEI acionou o rollback da Vinculação de Responsável Legal. O rastro e o aviso mostraram só `InfraException em AnexoRN.php:62`. Nenhum dos dois dizia que o motivo era o tamanho do arquivo, e a mensagem que o usuário recebeu não fica em log nenhum, porque a validação não passa pelo log de erro do SEI. Para saber o motivo, foi preciso reproduzir o caso.

A área gestora pediu que o aviso diga o motivo do rollback: a mesma mensagem que o usuário recebeu e, na falha técnica, em que o usuário recebe uma mensagem genérica, também o erro técnico. Pediu também que o rastro possa ser lido por quem não conhece o código.

O limite de segurança que motivou a ADR-PET-008 continua valendo: em outra equipe, um log exposto em tela ou por e-mail revelou a credencial do banco de produção.

## Critérios da decisão

- O administrador entende o motivo do rollback pelo e-mail, sem consultar o log.
- Quem não conhece o código entende pelo rastro o que aconteceu em cada etapa e no rollback.
- Não enviar nem gravar a trilha, o POST ou segredo.
- Não mudar a mensagem que o usuário recebe.
- Não exigir parâmetro, tabela nem script de release novos.
- Não alterar o core.

## Alternativas consideradas e tradeoffs

### A. Manter a ADR-PET-008

Não exige mudança. A classe e o local da causa não dizem o motivo, e a validação, como a de tamanho do arquivo, não fica registrada em lugar nenhum. Rejeitada.

### B. Enviar só a mensagem que o usuário recebeu

Resolve a validação e a recusa XSS, que já chegam ao usuário com a mensagem própria. Na falha técnica, o usuário recebe a mensagem genérica de que nada foi gravado, e o aviso continuaria sem dizer o que falhou. Rejeitada.

### C. Enviar a mensagem do usuário e, na falha técnica, a mensagem da causa, sem trilha e com tamanho limitado

Cobre os dois casos com a distinção que o conversor de exceções já faz ([ADR-PET-003](ADR-PET-003-conversao-de-excecoes-do-core.md) e [ADR-PET-007](ADR-PET-007-mensagem-na-falha-da-conclusao.md)): a validação e a recusa conhecida do core mantêm a mensagem própria, e a falha técnica recebe a mensagem genérica. A mensagem da causa pode trazer dado digitado pelo usuário ou trecho de comando do banco, mas não traz a trilha, onde ficam os parâmetros. Adotada.

### D. Enviar a exceção completa, com a trilha

Dispensaria o log de erro do SEI. A trilha pode trazer parâmetros e credenciais, como no incidente citado. Rejeitada.

### E. Gravar o motivo só no rastro

Mantém o e-mail sem a mensagem, mas obriga o administrador a abrir o log a cada aviso, que é o que a ADR-PET-008 quis evitar. Rejeitada.

## Decisão e justificativa

O aviso do rollback passa a trazer o motivo. Esse motivo é a mensagem que o usuário recebeu. Quando a falha é técnica e o usuário recebe a mensagem genérica, o aviso traz também a classe e a mensagem da causa raiz, com tamanho limitado, sem a trilha e sem o POST. O aviso de falha do rollback traz, além disso, a classe e a mensagem da causa da falha do rollback, com o mesmo limite. A linha de falha do rastro passa a trazer o mesmo motivo do aviso.

Continuam valendo da ADR-PET-008: o destinatário no parâmetro `SEI_EMAIL_ADMINISTRADOR` e o remetente no `SEI_EMAIL_SISTEMA`, o texto no código, um e-mail quando o rollback termina e outro quando ele falha, o envio síncrono, o UUID do rastro no aviso e a regra de que a falha no envio fica no rastro e não muda o resultado da operação. Assunto, corpo, limite de tamanho e texto do rastro ficam na RT-PET-020 e na RT-PET-021.

A decisão atende aos critérios porque reaproveita a separação entre validação e falha técnica que o módulo já faz para o usuário, entrega o motivo no e-mail e no rastro e deixa a trilha só no log de erro do SEI.

## Consequências

### Favoráveis

- O administrador sabe pelo e-mail por que o rollback aconteceu, inclusive quando o motivo é uma validação que não vai para o log de erro.
- O rastro fica legível para a área gestora e para o suporte.
- A trilha continua fora do e-mail e do rastro.

### Desfavoráveis

- O motivo pode trazer o nome de um arquivo ou outro texto digitado pelo usuário, que passa a constar no e-mail e no log.
- A mensagem da causa de uma falha técnica pode trazer trecho de comando do banco com valores gravados. O limite de tamanho reduz, mas não elimina, esse risco.
- Pesquisa no log ou alerta montado sobre o texto antigo do rastro deixa de encontrar as linhas.
- Cada linha de falha do rastro fica mais longa.

## Verificação

Testes PHPUnit em `tests/unit/sei/web/modulos/peticionamento/`, vistos falhando com uma cópia quebrada do código e passando com o código real: motivo da validação, da recusa XSS e da falha técnica, com a mensagem da causa cortada no limite e sem trilha, no aviso de acionamento e no de falha, e o mesmo motivo na linha de falha do rastro. Testes de integração com banco real em `tests/integracao/` para as linhas do rastro. O teste e2e de cada fluxo com rollback confere o motivo no e-mail.

## Gatilhos de revisão

- Relato de dado sensível no aviso ou no log.
- Mudança do conversor de exceções que altere a separação entre validação e falha técnica.
- Volume de avisos que atrapalhe a administração ou atrase a resposta ao usuário.
- Inclusão de rollback compensatório nas procurações eletrônicas.

## Referências

- [ADR-PET-002](ADR-PET-002-transacoes-por-etapa.md), [ADR-PET-003](ADR-PET-003-conversao-de-excecoes-do-core.md), [ADR-PET-007](ADR-PET-007-mensagem-na-falha-da-conclusao.md) e [ADR-PET-008](ADR-PET-008-aviso-do-rollback-ao-administrador.md).
- `MdPetExcecaoINT::converterFalhaTecnica`, que separa a validação da falha técnica.
- Teste e2e `test_pdf_acima_do_limite_do_sei_desfaz_a_vinculacao_e_a_nova_tentativa_conclui`, em `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_vinculacao.py`, que provoca o rollback descrito no contexto.
