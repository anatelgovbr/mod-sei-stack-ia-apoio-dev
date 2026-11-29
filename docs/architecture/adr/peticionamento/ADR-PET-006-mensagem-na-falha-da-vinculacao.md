# ADR-PET-006: Mostrar mensagem ao usuário na falha da Vinculação e da Alteração de Responsável Legal

- Status: descontinuada
- Data: 2026-11-05
- Proprietário: desenvolvedor responsável pela demanda de correção da Vinculação de Responsável Legal
- Participantes afetados: área gestora do Peticionamento, equipe de suporte que consulta o log de erros do SEI, usuários externos e usuários internos que alteram o Responsável Legal
- Escopo: conclusão da Vinculação de Responsável Legal e da Alteração de Responsável Legal (`MdPetVinculoUsuExtRN` e `MdPetVincRepresentantRN`) e conversor de exceções do Peticionamento Externo (`MdPetExcecaoINT`); RT-PET-013, RT-PET-014 e RT-PET-019
- Substitui: ADR-PET-003
- Substituída por: ADR-PET-007

## Contexto

`InfraPagina::processarExcecao` exibe a mensagem ao usuário só quando a exceção contém validação. Nos demais casos, grava o log, monta a página de erro e encerra o script, com o texto técnico da exceção. A ADR-PET-003 converteu em validação só as exceções conhecidas do core, como a recusa do filtro XSS, e rejeitou uma mensagem genérica para toda exceção sem validação, porque ela misturaria falhas de sistema com recusa de conteúdo e esconderia a necessidade de acionar o suporte.

Em produção, a área gestora relatou processo gerado sem documento de vinculação da pessoa jurídica. O usuário externo recebeu a página de erro com "Atributo [IdDocumento] não recebeu valor.", sem saber se o processo existia, e a nova tentativa foi barrada porque ele já constava como responsável legal. Esse texto não diz o que aconteceu nem o que fazer.

A conclusão da Vinculação e da Alteração desfaz o que gravou quando uma etapa falha (ADR-PET-002), em uma só transação (RT-PET-018). Por isso, a RN sabe ao final se a operação foi desfeita, informação que a página não tem.

## Critérios da decisão

- Dizer ao usuário o que aconteceu com a operação e o que fazer, sem detalhes técnicos.
- Só afirmar que nada foi gravado quando o desfazimento terminou.
- Orientar o contato com a gestão do SEI quando o usuário não consegue resolver sozinho.
- Manter no log o erro original.
- Manter a mensagem própria da recusa de conteúdo e das validações.
- Não alterar o core.

## Alternativas consideradas e tradeoffs

### A. Manter a página de erro para exceção fora da lista

É a decisão da ADR-PET-003. Não exige mudança, mas o usuário continua com texto técnico e sem saber se o processo foi criado. Rejeitada.

### B. Mensagem genérica no conversor das páginas, para toda exceção sem validação

Cobre todo erro com uma mudança em um só ponto, mas a página não sabe se o desfazimento terminou. Depois de um processo gravado, o texto seria falso, e a mudança alcançaria fluxos fora do escopo. Rejeitada.

### C. Mensagem definida na RN depois do desfazimento

A RN escolhe o texto pelo resultado do desfazimento: com o desfazimento concluído, informa que nada foi gravado e sugere nova tentativa; com ele recusado, pede o contato com a gestão do SEI e informa o número do processo. Exige textos próprios por fluxo. Adotada.

### D. Alterar o core para lançar validação

Resolveria na origem, mas a alteração seria perdida na atualização do SEI. Rejeitada.

## Decisão e justificativa

A conclusão da Vinculação e da Alteração de Responsável Legal converte a falha técnica em validação depois de terminar o desfazimento, com texto que diz se a operação foi desfeita, e anexa a exceção original para o log. Validação e exceção conhecida mantêm a mensagem própria. A decisão atende aos critérios porque a RN é o único ponto que conhece o resultado do desfazimento, e o texto só afirma o que aconteceu de fato.

A Atualização de Atos Constitutivos e as páginas do usuário interno usam a mesma RN da Alteração e recebem a mesma mensagem. Os textos ficam na RT-PET-019.

Continuam valendo da ADR-PET-003: a lista de exceções conhecidas do core em `MdPetExcecaoINT`, identificadas por trecho da mensagem e procuradas também nas exceções encadeadas; a aplicação do conversor no `catch` final das páginas de conclusão, depois do rollback e antes de `processarExcecao`; a falha da montagem de documentos, que sobe para o rollback em vez de encerrar o script; e, nos demais fluxos, a exceção fora da lista na página de erro.

## Consequências

### Favoráveis

- O usuário sabe se a Vinculação ou a Alteração foi gravada e o que fazer, e permanece na tela.
- O log mantém o erro original, inclusive o que a falha no desfazimento escondia.
- A falha na primeira etapa recebe o mesmo tratamento das demais.

### Desfavoráveis

- Falhas de causas diferentes aparecem com o mesmo texto na Vinculação e na Alteração; a causa fica só no log.
- Os demais fluxos do Peticionamento Externo e o caminho de `gerarProcedimentoVinculo` com vínculo informado, que nenhuma página aciona no fluxo normal, continuam com a página de erro para exceção fora da lista.
- A lista de exceções conhecidas depende do texto das mensagens do core e precisa de revisão a cada atualização do SEI.

## Verificação

Testes PHPUnit em `tests/unit/sei/web/modulos/peticionamento/`, vistos falhando antes da mudança e passando com o código real: falha técnica em cada etapa, validação e recusa XSS mantidas, falha no desfazimento com o número do processo e exceção original anexada. A mensagem na tela é verificada em navegador, com falha real do core na conclusão da Vinculação e da Substituição do Responsável Legal, seguida de nova tentativa no mesmo modal.

## Gatilhos de revisão

- Pedido do mesmo tratamento nos demais fluxos do Peticionamento Externo.
- Mudança da ADR-PET-002 que altere o desfazimento.
- Atualização do SEI que altere `SeiINT::$MSG_ERRO_XSS` ou a forma de lançar a recusa XSS.
- O core passar a lançar a recusa XSS como validação.

## Referências

- [ADR-PET-002](ADR-PET-002-transacoes-por-etapa.md) e [ADR-PET-003](ADR-PET-003-conversao-de-excecoes-do-core.md).
- `InfraPagina::processarExcecao` e `InfraException::lancarValidacao` (InfraPHP).
- Seção "Conversão de exceções conhecidas do core" do [README do módulo](../../../../fontes/sei/src/main/php/sei/web/modulos/peticionamento/README.md).
