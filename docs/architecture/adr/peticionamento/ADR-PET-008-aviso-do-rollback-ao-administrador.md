# ADR-PET-008: Avisar o administrador do SEI sobre o rollback do Peticionamento Externo

- Status: descontinuada
- Data: 2026-11-05
- Proprietário: desenvolvedor responsável pela demanda de correção do rollback do Peticionamento Externo
- Participantes afetados: área gestora do Peticionamento, administradores do SEI e equipe de desenvolvimento do módulo
- Escopo: conclusão do Peticionamento de Processo Novo, do Peticionamento Intercorrente, da Resposta a Intimação, da Vinculação de Responsável Legal e da Alteração de Responsável Legal (`MdPetAvisoRollbackRN`); RT-PET-021
- Substitui: nenhuma
- Substituída por: ADR-PET-009

## Contexto

A segregação das transações do Peticionamento Externo (ADR-PET-002) troca o rollback do banco por um rollback compensatório, que desfaz fisicamente o que as etapas confirmaram. Para o usuário, a operação é uma tela só. Quando esse desfazimento falha, o processo fica pela metade até alguém corrigir, e isso aconteceu em produção mais de uma vez sem que a gestão soubesse na hora.

O rastro da RT-PET-020 registra cada passo no log, mas só ajuda quem já sabe que precisa procurar. A área gestora pediu para saber de cada acionamento do rollback, porque ele mostra um caso que a verificação antecipada não pegou, e de cada rollback que falha, que exige ação imediata.

O envio precisa respeitar o limite de segurança do projeto: em outra equipe, um log exposto em tela ou por e-mail revelou a credencial do banco de produção.

## Critérios da decisão

- Avisar o acionamento e a falha do rollback sem depender de consulta ao log.
- Não enviar dado pessoal, segredo, mensagem de erro nem trilha.
- Permitir localizar os passos da requisição no log.
- Não mudar o resultado da operação quando o aviso falhar.
- Não exigir parâmetro, tabela nem script de release novos.
- Não alterar o core.

## Alternativas consideradas e tradeoffs

### A. Manter só o rastro no log

Não exige mudança, mas ninguém recebe o aviso, e o caso só aparece quando o usuário reclama. Rejeitada.

### B. Modelo de e-mail em `email_sistema`

Deixa o texto editável pelo administrador, mas exige script de release, e o aviso deixa de sair se o modelo for desativado. O texto é técnico e não precisa de edição. Rejeitada.

### C. E-mail com texto fixo no código para o parâmetro `SEI_EMAIL_ADMINISTRADOR`

Usa um parâmetro que todo SEI já tem, sem configuração nova, com um e-mail para o acionamento e outro para a falha. Adotada.

### D. E-mail com a mensagem do erro ou a trilha

Dispensaria a consulta ao log, mas a mensagem pode trazer dado pessoal, e a trilha pode trazer parâmetros, como no incidente da credencial exposta. O UUID já leva ao log, que guarda esses detalhes. Rejeitada.

### E. Agendamento que varre o log

Não atrasaria a resposta ao usuário, mas o aviso da falha chegaria com atraso, e o agendamento dependeria de um formato de texto no log. Rejeitada.

## Decisão e justificativa

Depois do desfazimento, a conclusão envia um e-mail com texto fixo ao endereço do parâmetro `SEI_EMAIL_ADMINISTRADOR`, um quando o rollback termina e outro quando ele falha, por `MdPetAvisoRollbackRN`. O e-mail leva o fluxo, o processo ou vínculo, a classe e o local de cada causa e o UUID do rastro. A falha no envio fica no rastro e não muda o resultado da operação. A decisão atende aos critérios porque usa o que o SEI já tem, sai no único ponto que conhece o resultado do desfazimento e separa o aviso dos detalhes, que continuam no log. Assunto, corpo e remetente ficam na RT-PET-021.

## Consequências

### Favoráveis

- A gestão e o desenvolvimento sabem de cada rollback no momento em que ele acontece.
- O rollback que falha chega com o processo que precisa de correção e com o UUID dos passos no log.
- Nenhum dado pessoal ou segredo sai pelo e-mail.

### Desfavoráveis

- O envio é síncrono: com o servidor de e-mail lento, a resposta ao usuário atrasa até o limite do envio.
- Não há limite de avisos: cada rollback gera um e-mail, mesmo em repetição do mesmo usuário.
- A Alteração de Responsável Legal tem dois desfazimentos e pode gerar dois avisos com o mesmo UUID.
- As procurações eletrônicas não geram aviso, porque rodam em transação única e não têm rollback compensatório.
- O texto só muda com uma nova versão do módulo.

## Verificação

Testes PHPUnit em `tests/unit/sei/web/modulos/peticionamento/`, vistos falhando antes da mudança e passando com o código real: assunto e corpo de cada aviso, sem a mensagem do erro, parâmetros usados, falha no envio sem interromper a operação e aviso em cada fluxo. O teste e2e do Peticionamento Intercorrente verifica, com falha real do core, a chegada do e-mail ao endereço do parâmetro.

## Gatilhos de revisão

- Volume de avisos que atrapalhe a administração ou atrase a resposta ao usuário.
- Mudança da ADR-PET-002 que altere o desfazimento.
- Inclusão de rollback compensatório nas procurações eletrônicas.
- Pedido para enviar a mensagem do erro ou a trilha.

## Referências

- [ADR-PET-002](ADR-PET-002-transacoes-por-etapa.md) e [ADR-PET-007](ADR-PET-007-mensagem-na-falha-da-conclusao.md).
- `InfraMail::enviarConfigurado` (InfraPHP) e parâmetros `SEI_EMAIL_SISTEMA` e `SEI_EMAIL_ADMINISTRADOR` (Infra > Parâmetros do SEI).
- Seção "Aviso de rollback ao administrador do SEI" do [README do módulo](../../../../fontes/sei/src/main/php/sei/web/modulos/peticionamento/README.md).
