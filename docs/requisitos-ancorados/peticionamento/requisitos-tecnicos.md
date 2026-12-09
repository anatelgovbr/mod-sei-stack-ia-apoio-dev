# Requisitos técnicos: Peticionamento e Intimação Eletrônicos (PET)

## RT-PET-001: Verificar cada entrada do usuário no Peticionamento Interno

O módulo deve passar pelo filtro XSS do SEI, no nível de verificação configurado, cada texto, campo de formulário, texto de editor e nome de arquivo que o usuário informa no Peticionamento Interno, exceto a senha de assinatura e os filtros de pesquisa (ADR-PET-005).

- Categoria: Segurança.
- Critério de aceitação: no nível A, `<script>alert(1)</script>` e `<img src=x onerror=alert(1)>` são recusados e `A & B Ltda, 5 < 6 e 7 > 3` é aceito; no nível B, `document.cookie` e `innerHTML` são recusados; no nível N, nada é recusado (teste automatizado).

## RT-PET-002: Repetir a verificação antes de abrir o processo no Peticionamento Interno

O módulo deve repetir a verificação da RT-PET-001 na conclusão do Peticionamento Interno, antes de abrir o processo (ADR-PET-005).

- Categoria: Segurança.
- Critério de aceitação: o peticionamento com conteúdo não permitido é recusado sem comando de gravação no banco (teste automatizado), e a verificação roda antes da abertura do processo (leitura do código).

## RT-PET-003: Verificar o nome e o conteúdo HTML de cada arquivo enviado como documento

O módulo deve passar pelo filtro XSS do SEI o nome de cada arquivo enviado como documento e o conteúdo do arquivo HTML, no Peticionamento Interno e no Peticionamento Externo, antes de o arquivo entrar na lista de documentos (ADR-PET-005).

- Categoria: Segurança.
- Critério de aceitação: o arquivo com nome acusado ou com HTML acusado é recusado e apagado da área temporária, e o arquivo comum é aceito (teste automatizado); cada envio de documento do Peticionamento Interno e do Peticionamento Externo passa por essa verificação (leitura do código).

## RT-PET-004: Recusar PDF legível com conteúdo ativo

Enquanto o nível de verificação XSS for A ou B, o módulo deve recusar o PDF legível enviado como documento que contém JavaScript, ação de abrir programa, ação de enviar dados ou ação de importar dados, ou cujo texto o filtro XSS do SEI acusa (ADR-PET-001).

- Categoria: Segurança.
- Critério de aceitação: o PDF com cada uma dessas ações e o PDF com texto acusado são recusados nos níveis A e B, e o PDF comum é aceito (teste automatizado).

## RT-PET-005: Aceitar sem verificação o PDF que o leitor não consegue ler

O módulo deve aceitar sem verificação de conteúdo o PDF enviado como documento que o leitor de PDF não consegue ler, como o PDF protegido ou fora do padrão (ADR-PET-001).

- Categoria: Segurança.
- Critério de aceitação: o PDF criptografado e o PDF fora do padrão são aceitos nos níveis A e B (teste automatizado).

## RT-PET-006: Registrar no log a falha ao desfazer a conclusão da Vinculação

Se o desfazimento da conclusão da Vinculação de Responsável Legal ou da Alteração de Responsável Legal falhar, então o módulo deve registrar no log do SEI um erro com o número do processo (ADR-PET-002).

- Categoria: Rastreabilidade.
- Critério de aceitação: nos dois fluxos, a falha simulada ao desfazer a conclusão grava no log um registro de erro que começa pelo número do processo (teste automatizado).

## RT-PET-007: Auditar as exceções de suspensão sem dados pessoais

O módulo deve registrar na auditoria da inclusão e da exclusão de exceção de suspensão automática o contexto e os identificadores, sem o nome nem o CPF ou CNPJ do contato.

- Categoria: Rastreabilidade.
- Critério de aceitação: o registro de auditoria da inclusão traz os identificadores e não traz o documento do contato (teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_test.php`).

## RT-PET-008: Executar os agendamentos de CPF e CNPJ sob o usuário técnico

O módulo deve executar os agendamentos de consulta de CPF e de CNPJ à Receita Federal sob o usuário técnico configurado no módulo, que existe, está ativo e é do tipo sistema.

- Categoria: Segurança.
- Critério de aceitação: a fila, a consulta, a suspensão e o registro final de cada agendamento rodam com a identidade do usuário técnico (teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/suspensao_identidade_test.php`).

## RT-PET-009: Interromper o agendamento com usuário técnico inválido

Se o usuário técnico configurado não existir, estiver desativado ou não for do tipo sistema, então o módulo deve interromper o agendamento antes de montar a fila.

- Categoria: Confiabilidade.
- Critério de aceitação: parâmetro ausente, usuário inexistente, identificador zero ou negativo, usuário humano e usuário desativado interrompem o agendamento sem processar a fila (teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/suspensao_identidade_test.php`).

## RT-PET-010: Dispensar o bloqueio do Litigioso só na suspensão automática

O módulo deve permitir que o módulo Litigioso dispense o bloqueio de alteração de contato só durante a suspensão automática executada pelo usuário técnico.

- Categoria: Integração.
- Critério de aceitação: alteração feita por usuário humano, por outro usuário, fora do contexto da suspensão automática ou com o Peticionamento desativado continua bloqueada pelo Litigioso (teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/suspensao_identidade_test.php`).

## RT-PET-011: Restaurar a sessão depois da geração de documento pelo agendamento

O módulo deve restaurar a sessão anterior depois de gerar documento na unidade do processo durante o agendamento, inclusive quando a geração falha.

- Categoria: Confiabilidade.
- Critério de aceitação: depois de falha na fila, no processo, no documento, no registro, no login ou de erro do PHP, a sessão volta à identidade e à unidade anteriores (teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/suspensao_identidade_test.php`).

## RT-PET-012: Interromper a fila quando a lista de exceções não pode ser lida

Se a leitura da lista de exceções de suspensão automática falhar, então o módulo deve interromper a montagem da fila do agendamento.

- Categoria: Confiabilidade.
- Critério de aceitação: a falha na leitura das exceções, dos contatos ou dos vínculos interrompe a montagem da fila em vez de tratá-la como lista vazia (teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_filas_test.php`).

## RT-PET-013: Mostrar a recusa de conteúdo do SEI como validação ao usuário externo

Se o SEI recusar o conteúdo por segurança na conclusão de um peticionamento externo, então o módulo deve mostrar ao usuário externo a mensagem "O documento possui conteúdo não permitido por restrição de segurança. Revise o conteúdo e tente novamente.", sem detalhes técnicos (ADR-PET-007).

- Categoria: Segurança.
- Critério de aceitação: a recusa do filtro XSS do SEI, sozinha ou encadeada em outra exceção, vira validação com essa mensagem (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/int/MdPetExcecaoINTTest.php`), e as páginas de conclusão do Peticionamento Externo aplicam essa conversão depois do rollback (leitura do código).

## RT-PET-014: Manter no log a exceção original convertida

O módulo deve manter no log do SEI a exceção original do SEI quando a converte em mensagem de validação ao usuário (ADR-PET-007).

- Categoria: Rastreabilidade.
- Critério de aceitação: a validação gerada traz a exceção original anexada (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/int/MdPetExcecaoINTTest.php`).

## RT-PET-015: Funcionar no SEI 5.0.5

O módulo deve funcionar no SEI 5.0.5.

- Categoria: Compatibilidade.
- Critério de aceitação: a suíte de testes unitários e a de testes de navegador passam no SEI 5.0.5 do repositório (teste automatizado).

## RT-PET-016: Repetir a verificação antes de gravar no Peticionamento Externo

O módulo deve passar pelo filtro XSS do SEI, antes de gravar, a especificação, o nome e o complemento de cada arquivo e os campos do formulário do Documento Principal no Peticionamento de Processo Novo; o nome, o complemento e o conteúdo de cada documento no Peticionamento Intercorrente e na Resposta a Intimação; e os dados da pessoa jurídica e o complemento e o conteúdo de cada documento na Vinculação e na Alteração de Responsável Legal (ADR-PET-005).

- Categoria: Segurança.
- Critério de aceitação: o conteúdo acusado é recusado sem comando de gravação no banco, e nome, complemento e campo com `&` e sinais de comparação são aceitos (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetProcessoRNTest.php`, `MdPetIntercorrenteProcessoRNTest.php`, `MdPetIntDestRespostaRNTest.php` e `MdPetVinculoUsuExtRNTest.php`); a verificação roda antes da gravação do contato e da abertura do processo na Vinculação, antes da alteração do vínculo, antes da abertura do processo no Processo Novo e antes da inclusão dos documentos no Intercorrente e na Resposta a Intimação, inclusive pela página de ações da resposta (leitura do código).

## RT-PET-017: Escapar o texto do usuário no Recibo Eletrônico de Protocolo

O módulo deve escapar para HTML, ao montar o Recibo Eletrônico de Protocolo, o nome do usuário externo, de contato e de interessado e o tipo, o complemento e o número de cada documento.

- Categoria: Segurança.
- Critério de aceitação: no nível B, o complemento `<img src=x onerror=alert(1)>` aparece como texto no recibo aberto pelo usuário interno, sem executar, e texto com `&` e acento aparece como foi informado (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetReciboRNTest.php`, `MdPetReciboIntercorrenteRNTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_intercorrente.py`).

## RT-PET-018: Desfazer a conclusão do Peticionamento Externo em uma só transação

Se uma etapa da conclusão da Vinculação de Responsável Legal, da Alteração de Responsável Legal, do Peticionamento Intercorrente ou da Resposta a Intimação falhar, então o módulo deve desfazer as etapas já gravadas em uma só transação, de modo que a falha no desfazimento não altere nada do que estava gravado (ADR-PET-002).

- Categoria: Confiabilidade.
- Critério de aceitação: nos três métodos de desfazimento das etapas, a falha simulada no meio cancela a transação inteira, e o desfazimento até o fim confirma uma só transação; no encerramento do responsável legal anterior, o desfazimento segue a mesma regra, e o anterior só volta quando nenhum outro responsável legal ficou ativo ou suspenso; documento ou recibo que a etapa cancelada não deixou gravado não impede o desfazimento; no processo sigiloso, o desfazimento usa a credencial provisória da inclusão, e nenhuma credencial fica concedida; o processo que a primeira etapa reabriu volta a ficar concluído depois do desfazimento, e a recusa dessa conclusão pelo core fica só no rastro (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetVinculoUsuExtRNTest.php`, `MdPetVincRepresentantRNTest.php` e `MdPetIntercorrenteProcessoRNTest.php`); com banco real, em cada fluxo, a falha em cada etapa não deixa documento, recibo, processo novo nem registro do módulo, e a nova tentativa conclui (teste automatizado, `tests/integracao/sei/web/modulos/peticionamento/rn/`).

## RT-PET-019: Informar ao usuário o resultado da falha na conclusão do Peticionamento Externo

Se a conclusão do Peticionamento de Processo Novo, do Peticionamento Intercorrente, da Resposta a Intimação, da Vinculação ou da Alteração de Responsável Legal falhar por erro técnico, então o módulo deve mostrar ao usuário, depois do desfazimento, uma mensagem de validação sem detalhes técnicos, que diga se a operação foi desfeita e o que fazer (ADR-PET-007).

- Categoria: Confiabilidade.
- Critério de aceitação: com o desfazimento concluído ou com a falha na primeira etapa, a validação é "Não foi possível concluir <fluxo>, e <resultado>. Tente novamente. Se o erro continuar, entre em contato com a gestão do SEI deste órgão."; com o desfazimento recusado, é "Não foi possível concluir <fluxo>. Não tente novamente. Entre em contato com a gestão do SEI deste órgão e informe o processo <número do processo>."; <fluxo> e <resultado> são "o Peticionamento de Processo Novo" e "nenhum processo foi criado", "o Peticionamento Intercorrente" e "nenhum documento foi incluído", "a Resposta a Intimação" e "nenhum documento foi incluído", "a Vinculação de Responsável Legal" e "nenhum processo foi criado", ou "a alteração do Responsável Legal" e "nada foi alterado"; validação do módulo e recusa XSS mantêm a mensagem própria, e a exceção original fica anexada à validação (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetProcessoRNTest.php`, `MdPetIntercorrenteProcessoRNTest.php`, `MdPetVinculoUsuExtRNTest.php` e `MdPetVincRepresentantRNTest.php`, `tests/unit/sei/web/modulos/peticionamento/int/MdPetExcecaoINTTest.php`, `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_intercorrente.py`, `test_peticionamento_processo_novo.py` e `test_peticionamento_vinculacao.py`).

## RT-PET-020: Registrar o rastro da conclusão do Peticionamento Externo

O módulo deve registrar no log do SEI, no nível de informação, com o UUID da requisição em cada linha e em frases que nomeiam o fluxo e descrevem a etapa, o início e o fim de cada etapa da conclusão do Peticionamento de Processo Novo, do Peticionamento Intercorrente, da Resposta a Intimação, da Vinculação e da Alteração de Responsável Legal, cada passo do rollback, o fim do rollback e os passos internos da Vinculação e da Alteração (ADR-PET-009).

- Categoria: Rastreabilidade.
- Critério de aceitação: cada linha traz o UUID da requisição, que também fica no POST impresso pelo log de erro do SEI; o processo aparece com o número formatado e o id, quando o número já existe, e os dois são do processo que recebe os documentos; no Peticionamento Intercorrente com processo relacionado, a conclusão da etapa 1 diz que ele foi criado e a que processo se relaciona (teste automatizado, `tests/integracao/sei/web/modulos/peticionamento/rn/MdPetIntercorrenteProcessoRNTest.php`); os passos do rollback são numerados a partir de 1 em cada rollback, e o rollback que termina grava a linha "rollback concluído com sucesso"; depois de uma falha tratada, os passos da transação cancelada são gravados de novo, com a hora e a indicação de que o banco os cancelou; a linha de falha traz o motivo informado ao usuário, em uma linha, e a classe, o arquivo e a linha da causa, sem a trilha; a linha de falha sem motivo deixa fora a mensagem da causa; a falha ao gravar o rastro não interrompe o peticionamento (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/int/MdPetRastreioINTTest.php`, `MdPetVinculoUsuExtRNTest.php`, `MdPetVincRepresentantRNTest.php`, `MdPetIntercorrenteProcessoRNTest.php` e `MdPetProcessoRNTest.php`); depois de um rollback real, o usuário interno acha o rastro em Infra > Log pelo UUID do aviso, com a etapa, o motivo, os passos numerados e a conclusão do rollback (teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_vinculacao.py`); os marcos gravados entre as transações permanecem depois da queda do PHP (leitura do código).

## RT-PET-021: Avisar o administrador do SEI sobre o rollback do Peticionamento Externo

Se a conclusão do Peticionamento de Processo Novo, do Peticionamento Intercorrente, da Resposta a Intimação, da Vinculação ou da Alteração de Responsável Legal acionar o rollback, então o módulo deve enviar ao endereço do parâmetro `SEI_EMAIL_ADMINISTRADOR` um e-mail de texto fixo com o motivo, quando o rollback terminar e quando ele falhar (ADR-PET-009).

- Categoria: Rastreabilidade.
- Critério de aceitação: o assunto é "SEI Peticionamento: rollback acionado (<fluxo>)" ou "SEI Peticionamento: rollback falhou (<fluxo>)"; o remetente é o parâmetro `SEI_EMAIL_SISTEMA`; o corpo traz o fluxo, o processo ou vínculo, o motivo, que é a mensagem que o usuário recebeu, a classe e o local de cada causa e o UUID do rastro; na falha técnica, em que o usuário recebe a mensagem genérica, o corpo traz também a linha "Erro técnico" com a classe e a mensagem da causa raiz, em uma linha e cortada em 500 caracteres; o aviso de falha traz também o erro do rollback, com o mesmo limite; nenhum aviso traz a trilha ou o POST; a falha no envio fica no rastro e não muda o resultado da operação (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetAvisoRollbackRNTest.php`, `MdPetProcessoRNTest.php`, `MdPetIntercorrenteProcessoRNTest.php`, `MdPetVinculoUsuExtRNTest.php` e `MdPetVincRepresentantRNTest.php`); o aviso chega ao endereço do parâmetro, com o motivo, depois de uma falha real do core (teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_intercorrente.py`, `test_peticionamento_processo_novo.py` e `test_peticionamento_vinculacao.py`).

## RT-PET-022: Recusar no upload o arquivo acima do limite de tamanho do SEI

O módulo deve recusar, antes de transferir o arquivo e de novo no upload com o tamanho real, o documento do Peticionamento Interno e do Peticionamento Externo acima do limite do SEI, que é o limite da extensão em Extensões de Arquivos Permitidas ou, sem ele, o parâmetro `SEI_TAM_MB_DOC_EXTERNO`. Antes de transferir, a tela confere o limite do próprio módulo e depois os limites do SEI que a página trouxe do servidor ao carregar, sem requisição ao servidor (ADR-PET-010).

- Categoria: Confiabilidade.
- Critério de aceitação: a mensagem é "O arquivo "<nome>" tem <tamanho> MB. O tamanho máximo permitido para arquivos <EXTENSÃO> é <limite> MB." ou, sem limite da extensão, "O arquivo "<nome>" tem <tamanho> MB. O tamanho máximo geral permitido para documentos externos é <limite> MB."; o tamanho aparece em MB com duas casas, arredondado para cima; o nome aparece sem caractere de controle, "#", "<", ">" e "&", com até 100 caracteres; o limite da extensão acima do limite geral dá a recusa de configuração do SEI; o arquivo no limite é aceito; os limites e os textos que a página recebe vêm em JSON só com ASCII e com marcação, aspas e "&" escapados; o nome com os marcadores da mensagem fica como o usuário escreveu; o upload recusado apaga o arquivo da área temporária (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetTamanhoArquivoRNTest.php` e `PeticionamentoIntegracaoTest.php`); com o limite do PDF em 1 MB, o PDF de 1,5 MB é recusado ao clicar em Adicionar, sem nenhuma requisição ao servidor, na Vinculação de Responsável Legal, no Peticionamento de Processo Novo, no Peticionamento Intercorrente e no Peticionamento Interno, e, com a verificação da tela contornada, o upload recusa o arquivo com a mesma mensagem na Vinculação e no Peticionamento Interno, e, na Vinculação, o nome com marcação e "&" aparece sem esses caracteres antes da transferência e no upload (teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_vinculacao.py`, `test_peticionamento_processo_novo.py`, `test_peticionamento_intercorrente.py` e `test_peticionamento_interno_xss.py`); com o limite do módulo em 1 MB e o do PDF em 2 MB, o PDF de 3 MB recebe, ao clicar em Adicionar, a mensagem do limite do módulo que a tela já mostrava, sem nenhuma requisição ao servidor, no Peticionamento de Processo Novo e na Vinculação de Responsável Legal (teste automatizado, `test_peticionamento_processo_novo.py` e `test_peticionamento_vinculacao.py`); a Resposta a Intimação usa o mesmo upload, os mesmos limites da página e a mesma conferência do limite do módulo, e o Peticionamento Intercorrente confere o limite do módulo ao escolher o arquivo (leitura do código).

## RT-PET-023: Repetir a verificação de tamanho antes de gravar

O módulo deve conferir com o limite de tamanho do SEI, antes de gravar, cada arquivo da conclusão do Peticionamento Interno, do Peticionamento de Processo Novo, do Peticionamento Intercorrente, da Resposta a Intimação, da Vinculação e da Alteração de Responsável Legal (ADR-PET-010).

- Categoria: Confiabilidade.
- Critério de aceitação: cada arquivo acima do limite vira uma validação com a mensagem da RT-PET-022, sem comando de gravação no banco; arquivo inexistente ou fora da pasta temporária não entra nessa conferência e, no Peticionamento Intercorrente, na Resposta a Intimação, na Vinculação e na Alteração de Responsável Legal, é recusado pela RT-PET-026 (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`, `rn/MdPetProcessoRNTest.php`, `MdPetPiPeticaoRNTest.php`, `MdPetIntercorrenteProcessoRNTest.php` e `MdPetVinculoUsuExtRNTest.php`); na Resposta a Intimação, com o limite do banco real, o arquivo acima do limite da extensão ou do limite geral é recusado sem gravar nada, e o arquivo no limite passa da verificação (teste automatizado, `tests/integracao/sei/web/modulos/peticionamento/rn/MdPetIntDestRespostaRNTest.php`); a Alteração de Responsável Legal passa pela mesma conferência da Vinculação (leitura do código).

## RT-PET-024: Recusar o Complemento do Tipo de Documento que não cabe no Nome na Árvore

O módulo deve recusar, ao clicar em Adicionar, no upload e novamente antes de gravar, o Complemento do Tipo de Documento com caractere fora da codificação do SEI, e, no upload e antes de gravar, o Complemento com mais de 50 caracteres, no Peticionamento Interno, no Peticionamento de Processo Novo, no Peticionamento Intercorrente, na Resposta a Intimação, na Vinculação e na Alteração de Responsável Legal.

- Categoria: Confiabilidade.
- Critério de aceitação: o complemento com caractere fora da codificação do SEI é recusado com a mensagem "O campo "Complemento do Tipo de Documento" contém caracteres que o SEI não aceita. Tente digitar em vez de copiar e colar.": ao clicar em Adicionar, antes do upload e sem requisição ao servidor, sem o documento entrar na lista, e, no upload e antes de gravar, pela referência numérica de caractere acima de 255 (`&#NNN;`), que é como o navegador envia o caractere fora da codificação da página; o complemento com mais de 50 caracteres, sem contar os espaços das pontas, é recusado com a mensagem "Complemento do Tipo de Documento possui tamanho superior a 50 caracteres."; o texto acentuado digitado, as aspas curvas, o travessão curto e a referência numérica de caractere até 255 são aceitos; o upload devolve a recusa sem receber o arquivo (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`); no Peticionamento de Processo Novo, o complemento de 40 caracteres colado com o acento separado da letra é recusado ao clicar em Adicionar, sem requisição ao servidor e sem entrar na lista; com a verificação da tela contornada, o upload recusa com a mesma mensagem; o complemento com aspas curvas e travessão curto do Word entra na lista e conclui com recibo; o complemento trocado na lista depois do upload é recusado na assinatura, sem processo aberto e sem aviso de rollback; a referência numérica acima de 255 digitada como texto, como `&#8364;`, é recusada ao clicar em Adicionar com a mesma mensagem, sem requisição ao servidor (teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_complemento_nome_arvore.py`); no Peticionamento Intercorrente, na Resposta a Intimação, na Vinculação e no Peticionamento Interno, o complemento colado com o acento separado da letra é recusado ao clicar em Adicionar, sem requisição ao servidor (teste automatizado, `test_peticionamento_intercorrente.py`, `test_peticionamento_resposta_intimacao.py`, `test_peticionamento_vinculacao.py` e `test_peticionamento_interno_xss.py`); o upload do Peticionamento Interno recusa o mesmo complemento antes do arquivo (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/int/MdPetPiPeticaoINTTest.php`); na Alteração de Responsável Legal, pedida por outro usuário externo para a empresa já vinculada, a tela faz a mesma recusa ao clicar em Adicionar (teste automatizado, `test_peticionamento_vinculacao.py`), e o método da alteração recusa antes de encerrar o responsável legal anterior, sem gravar nada (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetVincRepresentantRNTest.php`).

## RT-PET-025: Enviar a hipótese legal só com documento Restrito na Resposta a Intimação

O módulo deve enviar ao SEI a hipótese legal de um documento da Resposta a Intimação e do Peticionamento Intercorrente somente quando o documento é Restrito, e a tela da Resposta a Intimação deve descartar a hipótese escolhida quando o nível de acesso muda e depois de adicionar cada documento.

- Categoria: Confiabilidade.
- Critério de aceitação: na Resposta a Intimação, o documento marcado como Restrito, com hipótese escolhida, e trocado para Público entra na lista sem hipótese; o documento Restrito seguinte leva a própria hipótese, e o documento Público adicionado depois dele entra sem hipótese; a resposta conclui com recibo; a linha Pública que chega ao servidor com hipótese conclui com recibo, sem a recusa "Hipótese Legal não aplicável ao protocolo" (teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_resposta_intimacao.py`); na montagem dos documentos que o Peticionamento Intercorrente e a Resposta a Intimação enviam ao SEI, o documento Restrito leva a hipótese, e o Público e o sem nível vão sem hipótese (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/int/MdPetIntercorrenteINTTest.php`).

## RT-PET-026: Recusar antes de gravar o arquivo que não está mais na área temporária

O módulo deve conferir, antes da primeira etapa da conclusão do Peticionamento Intercorrente, da Resposta a Intimação, da Vinculação e da Alteração de Responsável Legal, se cada arquivo carregado ainda está na área temporária, e recusar a conclusão sem gravar nada quando algum arquivo não está mais disponível.

- Categoria: Confiabilidade.
- Critério de aceitação: o arquivo apagado da área temporária, o arquivo fora dela e o nome de arquivo temporário vazio são recusados com a mensagem "Entre o carregamento dos arquivos e a conclusão passou-se muito tempo e o arquivo carregado não está mais disponível para concluir o Peticionamento. Feche essa janela e repita o procedimento do início.", sem comando de gravação no banco, e o arquivo presente é aceito (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`, `rn/MdPetIntercorrenteProcessoRNTest.php` e `rn/MdPetVinculoUsuExtRNTest.php`); no Peticionamento Intercorrente, na Resposta a Intimação e na Vinculação, a conclusão com o arquivo apagado mostra essa mensagem na janela de assinatura, sem aviso de rollback ao administrador (teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_intercorrente.py`, `test_peticionamento_resposta_intimacao.py` e `test_peticionamento_vinculacao.py`); na Alteração de Responsável Legal, a conclusão da substituição com o arquivo apagado mostra a mesma mensagem, sem aviso de rollback (teste automatizado, `test_peticionamento_vinculacao.py`), e o método da alteração recusa antes de encerrar o responsável legal anterior, sem gravar nada (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetVincRepresentantRNTest.php`).

## RT-PET-027: Recusar o arquivo vazio antes da transferência e antes de gravar

O módulo deve recusar o arquivo de 0 byte enviado como documento ao clicar em Adicionar, antes da transferência, no upload e novamente antes de gravar, no Peticionamento Interno, no Peticionamento de Processo Novo, no Peticionamento Intercorrente, na Resposta a Intimação, na Vinculação e na Alteração de Responsável Legal.

- Categoria: Confiabilidade.
- Critério de aceitação: o arquivo vazio, com ou sem extensão, é recusado com a mensagem "O arquivo "<nome>" está vazio. Escolha um arquivo com conteúdo.", com o nome tratado como na RT-PET-022, sem caractere de controle, "#", "<", ">" e "&" e com até 100 caracteres; o arquivo de 1 byte é aceito; o upload recusado apaga o arquivo da área temporária; a conferência antes de gravar recusa o arquivo vazio e aceita os demais; o texto chega à página no JSON dos limites, só com ASCII e com marcação, aspas e "&" escapados (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetTamanhoArquivoRNTest.php` e `PeticionamentoIntegracaoTest.php`); no Peticionamento de Processo Novo, o Documento Complementar vazio com marcação e "&" no nome é recusado ao clicar em Adicionar, sem nenhuma requisição ao servidor, e, com a verificação da tela contornada, o upload recusa com a mesma mensagem e o mesmo tratamento do nome (teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_processo_novo.py`); no Peticionamento Intercorrente, na Resposta a Intimação, na Vinculação e no Peticionamento Interno, o arquivo vazio é recusado ao clicar em Adicionar, sem requisição ao servidor (teste automatizado, `test_peticionamento_intercorrente.py`, `test_peticionamento_resposta_intimacao.py`, `test_peticionamento_vinculacao.py` e `test_peticionamento_interno_xss.py`); na Alteração de Responsável Legal, pedida por outro usuário externo para a empresa já vinculada, a tela faz a mesma recusa ao clicar em Adicionar (teste automatizado, `test_peticionamento_vinculacao.py`), e o método da alteração passa pela mesma conferência da Vinculação antes de encerrar o responsável legal anterior (leitura do código).

## RT-PET-028: Manter o contraste do ícone de intimação nos esquemas de cores escuros

O módulo deve mostrar o ícone de intimação do Controle de Acessos Externos (RF-PET-044 e RF-PET-045) sobre fundo branco nos esquemas de cores Preto (Alto Contraste) e Cinza Escuro, para que o desenho do ícone tenha contraste de pelo menos 3:1 com o fundo em todos os esquemas.

- Categoria: Usabilidade.
- Critério de aceitação: nos esquemas Preto (Alto Contraste) e Cinza Escuro, o ícone vermelho e o ícone normal saem com fundo branco e cantos arredondados, e nos demais esquemas saem sem fundo próprio (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`); medido no navegador sobre o fundo real das linhas, com e sem o ponteiro sobre a linha, nos nove esquemas da área externa, o desenho do ícone tem contraste de pelo menos 3:1 com o fundo e o fundo branco tem contraste de pelo menos 3:1 com a linha escura (inspeção, medição com Playwright das cores renderizadas).

## RT-PET-029: Repetir a validação do nome do anexo antes de gravar

O módulo deve aplicar a regra de caracteres especiais de AnexoRN ao nome do arquivo enviado para conclusão e recusar o peticionamento antes de gravar se houver uma sequência "&#" após a normalização do nome. A interface deve prever a conversão para referências numéricas que o navegador faz ao enviar os caracteres que a codificação da página não representa.

- Verificação: teste unitário de nomes aceitos e recusados em PeticionamentoIntegracaoTest.php e testes e2e de inclusão de anexos.
- Critério de aceitação: um PDF com "✔" no nome recebe "Nome do anexo possui caracteres especiais." após o upload e fica fora da lista. Caracteres representáveis na página e as combinações de acentos reconhecidas pelo core passam por essa verificação. A mesma crítica impede a gravação quando o nome da lista chega à conclusão com uma referência que o core recusaria.

## RT-PET-030: Manter o contraste na seleção em lote de destinatários de intimação

Nas lupas de Usuários Externos e de Pessoa Jurídica da tela Gerar Intimação Eletrônica, a seção Selecionar em Lote deve acompanhar o esquema de cores ativo do SEI. Os rótulos, campos, lista de resultados e botões devem permanecer legíveis, com foco visível ao navegar pelo teclado.

- Verificação: inspeção no navegador em ambas as lupas nos esquemas disponibilizados pelo SEI, incluindo Cinza Escuro e Preto (Alto Contraste).
- Critério de aceitação: os textos da seção têm contraste de pelo menos 4,5:1 e os contornos dos campos e indicadores de foco têm contraste de pelo menos 3:1 com o fundo adjacente.

## RT-PET-031: Suspender cada CPF ou CNPJ em uma transação e avisar depois do commit

O módulo deve suspender os vínculos de cada CNPJ, gerar os documentos e lançar o andamento em uma única transação, e só depois do commit indexar os documentos e enviar os e-mails. A falha em um CNPJ desfaz só a suspensão dele, sem e-mail, e o agendamento segue para o próximo CNPJ.

O agendamento de CPF segue o mesmo limite de uma transação por documento. Os vínculos, a alteração da observação do contato e a desativação do acesso externo fazem parte da mesma transação, mesmo sem autorrepresentação ativa. As notificações dos vínculos e da autorrepresentação só saem depois do commit.

- Categoria: Confiabilidade.
- Critério de aceitação: a suspensão roda dentro da transação, e o e-mail sai depois do commit. Se já houver uma transação aberta, a suspensão não é iniciada, e não há indexação nem envio de notificação. Uma falha na transação aciona o cancelamento, não envia e-mail e registra `erro_suspensao`. O resumo não afirma desfazimento sem confirmação. Uma falha na indexação após o commit mantém a suspensão e os documentos no resumo, sem tentar enviar as notificações que dependem dessa etapa (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php`). Com banco real, a falha depois do documento gerado não deixa documento, andamento nem e-mail, e a nova tentativa suspende (teste automatizado, `tests/integracao/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php`).
- Critério de aceitação para CPF: uma falha depois da gravação mantém os vínculos de responsável legal, as procurações expedidas e recebidas, a autorrepresentação, a observação do contato e o usuário externo no estado anterior, sem notificação aos envolvidos. A execução sem falha confirma as alterações e envia as notificações nos cenários com e sem autorrepresentação ativa (teste de integração no mesmo arquivo).

## RT-PET-032: Registrar o resultado do agendamento de CNPJ sem dado pessoal

O módulo deve registrar no log e no e-mail do agendamento de consulta de CNPJ só o CNPJ, o resultado, a situação cadastral devolvida pela Receita Federal, as quantidades de vínculos suspensos e mantidos, o número dos documentos de suspensão e a mensagem da causa da falha ou do e-mail não enviado, com até 300 caracteres e sem a trilha. Quando a causa não puder ser exibida com segurança, o resumo informa a etapa da falha sem copiar a exceção. A descrição e o código da situação cadastral entram sem caractere de controle, como a quebra de linha, e com até 100 caracteres cada. O nome, o CPF e o e-mail de pessoas ficam fora.

- Categoria: Segurança.
- Critério de aceitação: o e-mail ao administrador traz o texto esperado, sem dado pessoal, e o mesmo resumo vai para o log; a situação cadastral com quebra de linha e texto longo fica em uma linha, com até 100 caracteres (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php`).

## RT-PET-033: Entregar o retorno do WS da Receita Federal sem alteração

O módulo deve entregar ao agendamento o retorno da consulta de CNPJ como o WS devolveu, inclusive com `&` e com os dados em níveis. Deve enviar o CNPJ sem formatação e com as letras do CNPJ alfanumérico, baixar o WSDL uma vez por execução e tratar como falha da consulta o retorno sem a pessoa jurídica e a integração inativa.

- Categoria: Integração.
- Critério de aceitação: o retorno com `&` e níveis chega intacto, o CNPJ alfanumérico vai ao WS com as letras, e a falha do WS, a operação inexistente e a integração inativa lançam exceção sem atualizar o contato (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetIntegracaoRNTest.php`).

## RT-PET-034: Recusar no servidor o Acesso Externo Integral com a opção oculta

O módulo deve recusar, antes de gravar, o pedido de intimação com Acesso Externo Integral enquanto o parâmetro `MODULO_PETICIONAMENTO_OCULTA_GERAR_INTIMACAO_ACESSO_INTEGRAL` tiver o valor 1 (RF-PET-054).

- Categoria: Segurança.
- Critério de aceitação: o pedido com o campo da opção Integral preenchido, inclusive enviado como lista ou por requisição alterada, recebe a validação "O Tipo de Acesso Externo Integral está desabilitado nesta instalação." sem nenhum comando no banco. Com o valor 0, sem o parâmetro ou com valor que o módulo não usa, o pedido segue (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetIntimacaoRNTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_gerar_intimacao_acesso_integral.py`).

## RT-PET-035: Ligar a ocultação da opção Integral só com o valor exato 1

O módulo deve tratar o parâmetro `MODULO_PETICIONAMENTO_OCULTA_GERAR_INTIMACAO_ACESSO_INTEGRAL` como ligado só quando o valor gravado for o texto exato 1 (RF-PET-054).

- Categoria: Confiabilidade.
- Critério de aceitação: os valores ausente, vazio, 0, 01, 1.0, 1e0, +1, " 1", S, sim, 2 e false mantêm a opção Integral, e só o valor 1 a oculta. A instalação da versão 5.0.0 cria o parâmetro com o valor 0 quando ele não existe e mantém o valor que já existe (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetIntimacaoRNTest.php`; leitura do código do `instalarv500` em `sei_atualizar_versao_modulo_peticionamento.php`).

## RT-PET-036: Registrar o valor que o módulo não usa no parâmetro da opção Integral

O módulo deve gravar em Infra > Log, como aviso, o nome e o valor do parâmetro `MODULO_PETICIONAMENTO_OCULTA_GERAR_INTIMACAO_ACESSO_INTEGRAL` quando o valor preenchido não for 0 nem 1 (RF-PET-054).

- Categoria: Rastreabilidade.
- Critério de aceitação: com o valor S, Infra > Log mostra a linha "Parâmetro MODULO_PETICIONAMENTO_OCULTA_GERAR_INTIMACAO_ACESSO_INTEGRAL com valor "S": a opção Integral continua exibida na tela Gerar Intimação Eletrônica, porque só o valor 1 oculta a opção". Os valores ausente, vazio, 0 e 1 não gravam linha (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetIntimacaoRNTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_gerar_intimacao_acesso_integral.py`).

## RT-PET-037: Consultar a Receita por REST com certificado verificado e erro tratado

Na integração do tipo REST, o módulo deve chamar o serviço com o certificado do servidor verificado, tempo limite de conexão de 5 segundos e de resposta de 15 segundos, e tratar como falha da consulta a resposta HTTP fora de 2xx, o conteúdo que não é JSON e a resposta com o campo "erro" preenchido, mesmo com HTTP 200; os textos da resposta são convertidos para ISO-8859-1. O header marcado como Dado Restrito é gravado com a ofuscação do Utilidades (base64 e inversão da string, duas vezes), só é desfeito na montagem da chamada, não volta ao navegador, não vai para o log do SEI e não entra na requisição gravada na auditoria; a auditoria da gravação da integração recebe só o valor ofuscado (ADR-PET-012). O token do "Body Authentication by Token" é gravado com a mesma ofuscação, na linha de entrada `authorization` de `md_pet_adm_integ_param`, com `sin_dado_confidencial` "S" e `sta_local_parametro` "B", segue as mesmas regras de navegador, log e auditoria do header restrito e vai sempre no primeiro nível do corpo JSON, no campo escolhido, mesmo quando o documento declara outro local para o campo (ADR-PET-013). Na resposta com o campo "erro" preenchido, o usuário vê que não foi possível obter os dados na Receita Federal e que deve procurar o administrador do SEI, com a indicação de que a integração está sem cache quando a consulta foi online, e o código e o texto do serviço ficam só no log do SEI.

- Verificação: teste automatizado - `tests/unit/sei/web/modulos/peticionamento/rn/MdPetIntegRestRNTest.php`, contra um serviço simulado no servidor PHP embutido e um servidor TLS com certificado autoassinado, `rn/MdPetIntegracaoRNTest.php` (header restrito gravado ofuscado e ausente do DTO auditado), `rn/MdPetIntegFabricaRNTest.php` (header restrito e token do corpo enviados sem a ofuscação) e `int/MdPetIntegracaoINTTest.php` (ofuscação igual à do Utilidades e máscara na grade).
- Critério de aceitação: a consulta com certificado não confiável, tempo esgotado, HTTP 500, resposta sem JSON ou erro "E01" em HTTP 200 volta como falha, no mesmo formato da falha do cliente SOAP, e é registrada no log do SEI; o erro "E01" com `mesesExpiraCache` 0 mostra a mensagem que cita a integração sem cache, com outro prazo ou sem o parâmetro mostra a mensagem sem o cache, e o log guarda "E01 - CPF do usuário não informado"; o header Authorization marcado como Dado Restrito e o token do corpo chegam ao serviço com o valor original, o token no corpo JSON mesmo com outro local no documento, ficam gravados só ofuscados, e a auditoria da gravação não contém o valor original.

## RT-PET-038: Consultar pelo contrato e preservar a compatibilidade SOAP

Os pontos que consultam a Receita devem chamar o serviço pelo contrato de consulta, com o cliente escolhido pelo Tipo de Integração gravado, e a integração SOAP deve ler os mesmos dados e gravar o mesmo mapeamento de antes do Tipo de Integração (ADR-PET-011). Na consulta de CNPJ do agendamento, o SOAP deve enviar o CPF do solicitante quando a entrada `cpfUsuario` estiver associada ao campo `cpfUsuario`, inclusive quando `cpfPessoa` não estiver associada. Se nenhuma das entradas `cpfPessoa` e `cpfUsuario` estiver associada a um campo, a consulta deve enviar o CPF fixo no campo `cpfUsuario`: no SOAP, nos parâmetros da operação; no REST, no corpo para POST, PUT ou PATCH e na query para os demais métodos. Os demais parâmetros e mapeamentos continuam iguais.

- Verificação: teste automatizado - caracterização em `tests/unit/sei/web/modulos/peticionamento/rn/MdPetIntegracaoRNTest.php` e `int/MdPetIntegracaoINTTest.php`, escrita antes da refatoração, e escolha do cliente em `rn/MdPetIntegFabricaRNTest.php`.
- Critério de aceitação: com `cpfPessoa` sem campo e `cpfUsuario` associado a `cpfUsuario`, a consulta SOAP do agendamento envia o CPF do solicitante; sem as duas associações, SOAP e REST enviam o CPF fixo, inclusive com usuário externo, e o REST usa o corpo em POST, PUT e PATCH e a query em GET. Os demais testes de caracterização do SOAP passam; o registro sem tipo ou com tipo "S" usa o cliente SOAP, e só o tipo "R" usa o cliente REST; `rn/MdPetSoapClienteRN.php` não é alterado.

## RT-PET-039: Aplicar o parâmetro da quantidade de arquivos externos

O script de atualização do SEI deve criar `MODULO_PETICIONAMENTO_QTD_LIMITE_ANEXOS_PET_EXTERNO` com valor inicial `100` em `instalarv500()` quando o parâmetro ainda não existe. Parâmetro ausente ou vazio desativa o limite. O valor válido contém somente dígitos e representa um inteiro de zero até `PHP_INT_MAX`. Zero impede adicionar arquivos nas seções sujeitas ao limite e bloqueia a conclusão se houver qualquer arquivo, inclusive o Documento Principal enviado como arquivo. Valor preenchido fora desse formato desativa o limite e gera aviso em Infra > Log.

O servidor deve recontar os arquivos enviados na conclusão, com o valor vigente do parâmetro, antes de gravar o Peticionamento Externo. A quantidade deve ser calculada pela lista de documentos enviada ao servidor. A regra se aplica somente aos fluxos externos com upload de arquivos.

- Verificação: inspeção de `instalarv500()` e teste automatizado `testValidaQuantidadeDeAnexosExternos`, em `tests/unit/sei/web/modulos/peticionamento/rn/MdPetTamanhoArquivoRNTest.php`.

## RT-PET-040: Apagar na remoção de upload do acesso externo só o arquivo enviado pela própria sessão

O módulo deve apagar, nas ações `md_pet_usu_ext_remover_upload_arquivo` e `md_pet_intercorrente_usu_ext_remover_upload_arquivo`, só o arquivo temporário que a própria sessão externa enviou (RT-PET-042), e retirar o nome da lista da sessão. O nome diferente do próprio nome base, como um nome com `../`, é recusado mesmo que esteja na lista. O campo `hdnTbDocumento` é lido como texto, a tabela de documentos, ou como lista de textos, a linha da tabela; outro formato não apaga nada.

- Categoria: Segurança.
- Critério de aceitação: a remoção com um nome que contém `../` apontando para fora da pasta temporária, ou com o nome de arquivo enviado por outra sessão, não apaga o arquivo e devolve `<success>false</success>`, a mesma resposta do arquivo inexistente; o arquivo da própria sessão é apagado, com `<success>true</success>`; a linha com item que não é texto não apaga nada (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetIntercorrenteProcessoRNTest.php`, `PeticionamentoIntegracaoTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_processo_novo.py`).

## RT-PET-041: Não devolver o e-mail de login na consulta por CPF do acesso externo

O módulo deve, na consulta por CPF do acesso externo (ação `md_pet_vinc_consulta_usuext_valido`), devolver o nome e o id do contato do usuário externo dono do CPF, sem a sigla de login, que no usuário externo é o e-mail de login.

- Categoria: Segurança.
- Critério de aceitação: a resposta da consulta por CPF não traz a tag `<sg-contato>` nem o e-mail de login do usuário consultado (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/int/MdPetVincUsuarioExternoINTTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_consulta_usuario_externo_por_cpf.py`).

## RT-PET-042: Aceitar na conclusão do acesso externo só o arquivo enviado pela própria sessão

O módulo deve guardar na sessão externa o nome do arquivo temporário de cada upload aceito do Peticionamento Externo e recusar, antes de gravar, na conclusão do Peticionamento de Processo Novo, do Peticionamento Intercorrente, da Resposta a Intimação e da Vinculação, o arquivo que a sessão não enviou, com a mesma mensagem do arquivo que não está mais na área temporária (RT-PET-026).

- Categoria: Segurança.
- Critério de aceitação: o upload aceito fica registrado na sessão, e o recusado não; a conclusão com o nome de um arquivo que está na área temporária mas foi enviado por outra sessão recebe "Entre o carregamento dos arquivos e a conclusão passou-se muito tempo e o arquivo carregado não está mais disponível para concluir o Peticionamento. Feche essa janela e repita o procedimento do início.", sem comando no banco (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`, `rn/MdPetProcessoRNTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_processo_novo.py`).

## RT-PET-043: Mostrar só o começo do e-mail de login na consulta por CPF da Procuração Eletrônica

O módulo deve, na consulta por CPF da Procuração Eletrônica do acesso externo (ação `md_pet_vinc_consulta_usuext_valido_procuracao`), descrever cada conta de usuário externo do CPF com o nome e o e-mail de login mascarado: os dois primeiros caracteres antes da arroba, seguidos de `***` e do domínio.

- Categoria: Segurança.
- Critério de aceitação: a conta com o e-mail `fulano@gmail.com` aparece como "Nome (fu***@gmail.com)"; com um caractere antes da arroba, só esse caractere aparece; a sigla sem arroba mostra os dois primeiros caracteres seguidos de `***` (teste automatizado, `tests/unit/sei/web/modulos/peticionamento/int/MdPetVincUsuarioExternoINTTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_consulta_usuario_externo_por_cpf.py`).
