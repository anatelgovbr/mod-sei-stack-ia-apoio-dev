# ADR-PET-007: Mostrar mensagem ao usuário na falha da conclusão do Peticionamento Externo

- Status: aceita
- Data: 2026-11-05
- Proprietário: desenvolvedor responsável pela demanda de correção do rollback do Peticionamento Externo
- Participantes afetados: área gestora do Peticionamento, equipe de suporte que consulta o log de erros do SEI, usuários externos e usuários internos que alteram o Responsável Legal
- Escopo: conclusão do Peticionamento de Processo Novo, do Peticionamento Intercorrente, da Resposta a Intimação, da Vinculação de Responsável Legal e da Alteração de Responsável Legal (`MdPetProcessoRN`, `MdPetIntercorrenteProcessoRN`, `MdPetVinculoUsuExtRN` e `MdPetVincRepresentantRN`) e conversor de exceções do Peticionamento Externo (`MdPetExcecaoINT`); RT-PET-013, RT-PET-014 e RT-PET-019
- Substitui: ADR-PET-006
- Substituída por: nenhuma

## Contexto

`InfraPagina::processarExcecao` exibe a mensagem ao usuário só quando a exceção contém validação. Nos demais casos, grava o log, monta a página de erro e encerra o script, com o texto técnico da exceção. Com o SEI em produção, a página mostra só esse texto, sem os detalhes nem a trilha.

A ADR-PET-006 converteu a falha técnica em validação na Vinculação e na Alteração de Responsável Legal, depois do desfazimento, porque só a RN sabe se a operação foi desfeita. Os demais fluxos ficaram com a página de erro. No Processo Novo e no Intercorrente, a falha forçada na conclusão mostrou ao usuário textos como "Registro não encontrado em md_pet_rel_recibo_protoc." depois de o processo ter sido excluído ou de o documento ter sido retirado.

A área gestora pediu o mesmo tratamento sempre que o rollback acontecer: uma mensagem genérica, que peça nova tentativa e, se o erro continuar, o contato com o órgão, sem citar endereço de e-mail, porque não há parâmetro para recuperá-lo. O estouro do próprio rollback pode continuar aparecendo ao usuário, porque é imprevisível.

## Critérios da decisão

- Dizer ao usuário o que aconteceu com a operação e o que fazer, sem detalhes técnicos.
- Só afirmar que nada foi gravado quando o desfazimento terminou.
- Orientar o contato com a gestão do SEI quando o usuário não consegue resolver sozinho.
- Manter no log o erro original.
- Manter a mensagem própria da recusa de conteúdo e das validações.
- Seguir o mesmo tratamento em todo fluxo de conclusão com rollback compensatório.
- Não alterar o core.

## Alternativas consideradas e tradeoffs

### A. Manter a página de erro no Processo Novo, no Intercorrente e na Resposta a Intimação

É o que a ADR-PET-006 deixou nesses fluxos. Não exige mudança, mas o usuário continua com texto técnico e sem saber se o processo ou o documento ficou gravado. Rejeitada.

### B. Mensagem genérica no conversor das páginas, para toda exceção sem validação

Cobre todo erro com uma mudança em um só ponto, mas a página não sabe se o desfazimento terminou. Depois de um processo gravado, o texto seria falso, e a mudança alcançaria as procurações eletrônicas, que não têm rollback compensatório. Rejeitada.

### C. Mensagem definida na RN depois do desfazimento, em cada fluxo de conclusão

A RN escolhe o texto pelo resultado do desfazimento: com o desfazimento concluído, informa que nada foi gravado e sugere nova tentativa; com ele recusado, pede o contato com a gestão do SEI e informa o número do processo. Exige textos próprios por fluxo. Adotada.

### D. Mensagem genérica também na recusa de conteúdo e nas validações

Esconderia o estouro em todos os casos, mas o usuário perderia a informação do que corrigir, e a nova tentativa levaria à mesma recusa. Rejeitada.

### E. Alterar o core para lançar validação

Resolveria na origem, mas a alteração seria perdida na atualização do SEI. Rejeitada.

## Decisão e justificativa

A conclusão do Peticionamento de Processo Novo, do Peticionamento Intercorrente, da Resposta a Intimação, da Vinculação e da Alteração de Responsável Legal converte a falha técnica em validação depois de terminar o desfazimento, com texto que diz se a operação foi desfeita, e anexa a exceção original para o log. A falha técnica na primeira etapa, que não deixa nada gravado, recebe o mesmo texto. Validação e exceção conhecida mantêm a mensagem própria. A decisão atende aos critérios porque a RN é o único ponto que conhece o resultado do desfazimento, e o texto só afirma o que aconteceu de fato.

A Atualização de Atos Constitutivos e as páginas do usuário interno usam a mesma RN da Alteração e recebem a mesma mensagem. Os textos ficam na RT-PET-019.

Continuam valendo da ADR-PET-006: a lista de exceções conhecidas do core em `MdPetExcecaoINT`, identificadas por trecho da mensagem e procuradas também nas exceções encadeadas; a aplicação do conversor no `catch` final das páginas de conclusão, depois do rollback e antes de `processarExcecao`; a falha da montagem de documentos, que sobe para o rollback em vez de encerrar o script; e, nas procurações eletrônicas, a exceção fora da lista na página de erro.

## Consequências

### Favoráveis

- O usuário sabe se a operação foi gravada e o que fazer, e permanece na tela.
- O log mantém o erro original, inclusive o que a falha no desfazimento escondia.
- Todos os fluxos com rollback compensatório têm o mesmo tratamento.

### Desfavoráveis

- Falhas de causas diferentes aparecem com o mesmo texto; a causa fica só no log.
- As procurações eletrônicas e o caminho de `gerarProcedimentoVinculo` com vínculo informado, que nenhuma página aciona no fluxo normal, continuam com a página de erro para exceção fora da lista.
- A lista de exceções conhecidas depende do texto das mensagens do core e precisa de revisão a cada atualização do SEI.

## Verificação

Testes PHPUnit em `tests/unit/sei/web/modulos/peticionamento/`, vistos falhando antes da mudança e passando com o código real: falha técnica em cada fluxo, validação e recusa XSS mantidas, falha no desfazimento com o número do processo e exceção original anexada. A mensagem na tela é verificada em navegador, com falha real do core na conclusão do Peticionamento Intercorrente, seguida de nova tentativa no mesmo modal.

## Gatilhos de revisão

- Pedido do mesmo tratamento nas procurações eletrônicas.
- Mudança da ADR-PET-002 que altere o desfazimento.
- Atualização do SEI que altere `SeiINT::$MSG_ERRO_XSS` ou a forma de lançar a recusa XSS.
- O core passar a lançar a recusa XSS como validação.

## Referências

- [ADR-PET-002](ADR-PET-002-transacoes-por-etapa.md) e [ADR-PET-006](ADR-PET-006-mensagem-na-falha-da-vinculacao.md).
- `InfraPagina::processarExcecao` e `InfraException::lancarValidacao` (InfraPHP).
- Seção "Conversão de exceções conhecidas do core" do [README do módulo](../../../../fontes/sei/src/main/php/sei/web/modulos/peticionamento/README.md).
