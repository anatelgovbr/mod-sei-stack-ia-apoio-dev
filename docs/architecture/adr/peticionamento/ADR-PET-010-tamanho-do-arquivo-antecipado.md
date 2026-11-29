# ADR-PET-010: Verificar o tamanho do arquivo antes da transferência, no upload e antes de gravar no Peticionamento

- Status: aceita
- Data: 2026-11-10
- Proprietário: desenvolvedor responsável pela demanda de correção do rollback do Peticionamento Externo
- Participantes afetados: área gestora do Peticionamento, administradores do SEI que mantêm os limites de arquivo, usuários internos das unidades que usam o Peticionamento Interno e usuários externos
- Escopo: upload e conclusão do Peticionamento Interno, do Peticionamento de Processo Novo, do Peticionamento Intercorrente, da Resposta a Intimação, da Vinculação de Responsável Legal e da Alteração de Responsável Legal (`PeticionamentoIntegracao`, `MdPetTamanhoArquivoRN`, `MdPetPiPeticaoINT`, `MdPetPiPeticaoRN`, `MdPetProcessoRN`, `MdPetIntercorrenteProcessoRN`, `MdPetIntDestRespostaRN`, `MdPetVinculoUsuExtRN`, `MdPetVincRepresentantRN` e o JavaScript das telas com upload); RT-PET-022 e RT-PET-023, novos
- Substitui: nenhuma
- Substituída por: nenhuma

## Contexto

O Peticionamento tem limite de tamanho de arquivo próprio, em Administração > Peticionamento Eletrônico > Tamanho Máximo de Arquivos. O SEI tem outro limite: o da extensão, em Extensões de Arquivos Permitidas, ou, sem ele, o parâmetro `SEI_TAM_MB_DOC_EXTERNO`. O SEI só confere esse limite quando o anexo entra no processo, em `AnexoRN::validarNumTamanhoRN0867`, um método privado do core.

Quando o limite do módulo é maior que o do SEI, o arquivo passa pelo upload e só é recusado na conclusão, depois de o usuário preencher tudo e assinar. No Peticionamento Externo, a recusa acontece na segunda etapa, com o processo já criado, e aciona o rollback ([ADR-PET-002](ADR-PET-002-transacoes-por-etapa.md)). Em 2026-11-10, o caso foi provado no ambiente local e na homologação: o limite do módulo era de 280 MB, e um PDF de 1,5 MB, acima do limite de 1 MB definido para o PDF, criou e desfez um processo na Vinculação de Responsável Legal.

Com vários arquivos, o usuário só descobre no fim qual deles passou do limite. A área gestora pediu que o tamanho seja verificado antes, como já acontece com o filtro XSS ([ADR-PET-005](ADR-PET-005-xss-em-toda-entrada.md)), nos dois peticionamentos, com o nome do arquivo na mensagem, e sem uso do servidor quando o navegador do usuário pode decidir.

No Peticionamento de Processo Novo, na Vinculação e na Resposta a Intimação, a tela confere o limite do módulo só depois da transferência. Uma verificação do limite do SEI que rode antes dela, sozinha, daria ao arquivo acima dos dois limites a mensagem do limite do SEI, que não é o limite que vale quando o do módulo é menor. Os limites do SEI e os do módulo são configuração que muda raramente e não é sigilosa.

## Critérios da decisão

- Recusar o arquivo antes da transferência, com mensagem que cite o arquivo e o limite que vale, mantendo na tela o que o usuário preencheu.
- Usar o servidor só onde o navegador não pode decidir com os dados da página.
- Repetir a verificação antes de gravar, porque o limite pode mudar entre o upload e a conclusão e a tela não é o único caminho até a RN.
- Dar ao arquivo o mesmo resultado que o SEI daria, com a mesma origem do limite e a mesma regra.
- Manter, para o arquivo acima do limite do módulo, a mensagem que a tela já mostrava.
- Não criar motivo novo de falha no upload.
- Mostrar o nome do arquivo sem permitir injeção de HTML ou de comando no banco.
- Não alterar o core nem exigir parâmetro, tabela ou script de release novos.

## Alternativas consideradas e tradeoffs

### A. Manter como está

Não exige mudança. O usuário continua sabendo da recusa só depois de assinar, e o Peticionamento Externo continua criando e desfazendo processo por causa do tamanho. Rejeitada.

### B. Orientar a administração a manter o limite do módulo abaixo do limite do SEI

Não exige código. O módulo tem um limite por área de documento, e o SEI tem um por extensão, então nenhum valor do módulo cobre todas as extensões. Qualquer mudança em Extensões de Arquivos Permitidas reabre o problema sem aviso. Rejeitada.

### C. Verificar só no navegador

Avisa antes de transferir o arquivo. Deixa a RN sem a verificação, e o valor alterado na página, ou o limite mudado depois do upload, chega à conclusão. Rejeitada como verificação única.

### D. Levar os limites do SEI para a página e conferir em JavaScript

A página recebe do servidor, ao carregar, os limites do SEI e os textos da recusa, gerados pela mesma classe que confere no upload e na RN. O JavaScript só acha o limite da extensão, compara o tamanho que o navegador informa e preenche o nome e o tamanho no texto pronto. Nenhuma requisição sai por arquivo. A comparação passa a existir em PHP e em JavaScript, mas os dados e os textos vêm de um lugar só, e os testes de navegador conferem a mensagem exata. O limite alterado com a página aberta só é pego no upload. Adotada, com a ordem definida em H.

### E. Chamar a regra do core

Daria o resultado exato do SEI. O método é privado e só roda ao cadastrar o anexo, que grava no banco. Usar a regra exigiria mudar o core. Rejeitada.

### F. Verificar no servidor, no upload e antes de gravar, com a regra do core reproduzida no módulo

Recusa no momento em que o arquivo chega e de novo na RN, com o mesmo desenho da verificação XSS. O arquivo grande é transferido inteiro antes da recusa. Rejeitada sozinha, porque o usuário espera a transferência do arquivo que vai ser recusado.

### G. Consultar o servidor com o nome e o tamanho antes de transferir

O navegador conhece o nome e o tamanho do arquivo escolhido sem transferi-lo e os envia ao servidor por AJAX. Evita a transferência do arquivo recusado e mantém a regra só em PHP. Cada arquivo escolhido, inclusive o aceito, que é o caso mais comum, custa uma requisição inteira ao SEI, com carga do framework, validação da sessão e consulta ao banco. A transferência precisa esperar a resposta: a requisição síncrona trava a tela e está descontinuada nos navegadores, e a assíncrona complica o envio. A falha da consulta vira um ponto novo de falha. Rejeitada, porque os limites são configuração estática e não sigilosa, que a página pode trazer ao carregar.

### H. Conferir o limite do módulo antes do limite do SEI

A tela já conhece o limite do módulo e já tem a mensagem dele. Conferir esse limite com o tamanho informado pelo navegador, antes do limite do SEI, faz o arquivo acima do limite do módulo receber a mesma mensagem que a tela já mostrava, sem a transferência, e deixa para o limite do SEI só o arquivo que a tela deixava passar. Adotada.

### I. Mostrar o menor dos dois limites

Cita sempre o menor limite. Exige que cada tela entregue o valor do limite do módulo e escolha entre duas mensagens com textos diferentes. Rejeitada pela complexidade, para um caso que só acontece com o limite do módulo configurado acima do limite do SEI.

## Decisão e justificativa

O módulo confere o tamanho de cada arquivo com a regra de limite do SEI: o limite da extensão em Extensões de Arquivos Permitidas, quando existe, ou o parâmetro `SEI_TAM_MB_DOC_EXTERNO`. A regra e os textos ficam em `MdPetTamanhoArquivoRN`, e a verificação é aplicada em três momentos.

O primeiro é a escolha do arquivo, antes da transferência, no navegador. A tela confere primeiro o limite do módulo, com o tamanho que o navegador informa e com a mesma mensagem que já mostrava depois da transferência. Depois, compara o tamanho com os limites do SEI que a página trouxe do servidor ao carregar, e não faz o upload quando o arquivo passa do limite. Nenhuma requisição sai por arquivo. O segundo é o upload, no servidor, com o tamanho real, antes de o arquivo entrar na grade. Os dois primeiros valem em todos os uploads do Peticionamento Interno e do Peticionamento Externo. O terceiro é a verificação de retaguarda nas RNs, antes de gravar, junto da verificação XSS da ADR-PET-005, para cada arquivo da lista. A verificação do limite do módulo depois da transferência continua.

A recusa cita o nome do arquivo, tratado para não carregar marcação nem caractere de controle, e o limite que ele passou. Os limites e os textos chegam à página em JSON escapado. O texto da mensagem e o tratamento do nome ficam na RT-PET-022 e na RT-PET-023.

A decisão atende aos critérios porque recusa o arquivo antes da transferência sem usar o servidor, cita o limite do módulo quando ele é o primeiro a ser passado, confirma a regra do SEI com o tamanho real no upload, repete a regra antes de qualquer gravação e usa as mesmas fontes de limite do SEI, sem tocar no core.

## Consequências

### Favoráveis

- O usuário sabe, ao escolher o arquivo, se ele passou do limite, sem esperar a transferência e sem requisição ao servidor.
- O servidor só trabalha no upload e na conclusão, que já existiam.
- O arquivo acima do limite do módulo recebe a mesma mensagem que a tela já mostrava.
- O tamanho do arquivo deixa de criar e desfazer processo no Peticionamento Externo.
- O Peticionamento Interno e o Externo recusam o mesmo arquivo pelo mesmo motivo.

### Desfavoráveis

- A regra copiada pode divergir do core depois de uma atualização do SEI, sem aviso.
- A comparação existe em PHP e em JavaScript, e uma mudança na regra precisa chegar aos dois.
- A página consulta, ao carregar, os limites por extensão e o parâmetro.
- O limite alterado com a página aberta só é pego no upload.
- Cada tela com upload precisa trazer os limites e conferir antes o limite do módulo, e uma tela nova com upload precisa entrar nos três momentos.
- Com o JavaScript desligado ou alterado, o arquivo grande é transferido e só é recusado no upload.
- Com o limite do módulo acima do limite do SEI, o arquivo acima dos dois recebe a mensagem do limite do módulo, que não é o limite que vale; reduzido abaixo dele, recebe a recusa do limite do SEI.
- O tamanho do arquivo deixa de servir como gatilho para testar o rollback no navegador. Os testes do rollback passam a depender dos outros gatilhos.

## Verificação

Testes PHPUnit em `tests/unit/sei/web/modulos/peticionamento/`, vistos falhando com uma cópia quebrada do código e passando com o código real: limite da extensão, limite geral, limite da extensão acima do geral, arquivo exatamente no limite e nomes com marcação, `&`, `#`, os marcadores da mensagem e tamanho longo, no upload e na verificação antes de gravar, sem comando de gravação no banco quando o arquivo é recusado, e os limites e os textos da tela em JSON só com ASCII e escapado. Testes e2e em `tests/e2e/sei/web/modulos/peticionamento/`, vistos falhando com uma cópia quebrada do módulo: o arquivo acima do limite do SEI é recusado com o nome na mensagem, sem nenhuma requisição ao servidor, na Vinculação de Responsável Legal, no Peticionamento de Processo Novo, no Peticionamento Intercorrente e no Peticionamento Interno; com a verificação da tela contornada, o upload recusa o arquivo com a mesma mensagem; com o limite do módulo abaixo do limite do SEI, o arquivo acima dos dois recebe a mensagem do limite do módulo, sem requisição ao servidor, no Peticionamento de Processo Novo e na Vinculação.

## Gatilhos de revisão

- Atualização do SEI que altere `AnexoRN::validarNumTamanhoRN0867`, o uso do parâmetro `SEI_TAM_MB_DOC_EXTERNO` ou o limite por extensão.
- Tela nova com upload no Peticionamento.
- O core passar a conferir o tamanho no upload.
- Relato de usuário confuso com a mensagem do limite do módulo configurado acima do limite do SEI.

## Referências

- [ADR-PET-002](ADR-PET-002-transacoes-por-etapa.md) e [ADR-PET-005](ADR-PET-005-xss-em-toda-entrada.md).
- `AnexoRN::validarNumTamanhoRN0867` (core) e parâmetro `SEI_TAM_MB_DOC_EXTERNO` (Infra > Parâmetros do SEI).
- [Guia de validação de entrada do OWASP](https://cheatsheetseries.owasp.org/cheatsheets/Input_Validation_Cheat_Sheet.html), sobre a validação no cliente para a experiência do usuário e no servidor como autoridade.
- Testes e2e `test_pdf_acima_do_limite_do_sei_e_recusado_antes_da_transferencia`, em `test_peticionamento_vinculacao.py`, `test_peticionamento_processo_novo.py` e `test_peticionamento_intercorrente.py`, e `test_anexo_acima_do_limite_do_sei_e_recusado_antes_da_transferencia`, em `test_peticionamento_interno_xss.py`, todos em `tests/e2e/sei/web/modulos/peticionamento/`.
