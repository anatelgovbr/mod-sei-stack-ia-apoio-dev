# Documentos do Peticionamento Externo

O usuário externo adiciona documentos ao Peticionamento de Processo Novo, ao Peticionamento Intercorrente, à Resposta a Intimação e à Vinculação de Responsável Legal, à Substituição de Responsável Legal e à Alteração de Atos Constitutivos.

## Adicionar documento

### RF-PET-058: Recusar arquivo com conteúdo não permitido

Se o usuário externo enviar um arquivo HTML ou PDF com conteúdo não permitido, então o sistema deve recusá-lo antes de entrar na lista de documentos e informar "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no arquivo '<nome>'. Revise o que está inserindo e tente novamente.". Se o nome não puder ser apresentado com segurança no retorno do upload, a mensagem omite o nome.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`; inspeção dos pontos de upload do Peticionamento Externo em `fontes/sei/src/main/php/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php`.

### RF-PET-059: Recusar arquivo com nome não permitido

Se o usuário externo enviar um arquivo cujo nome tem conteúdo não permitido, então o sistema deve recusá-lo antes de entrar na lista de documentos e informar "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança. Revise o que está inserindo e tente novamente.".

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`; inspeção dos pontos de upload do Peticionamento Externo em `fontes/sei/src/main/php/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php`.

### RF-PET-033: Recusar complemento antes de adicionar documento

Se o Complemento do Tipo de Documento tiver conteúdo não permitido, então o sistema deve recusá-lo antes de verificar o conteúdo do arquivo e antes de adicionar o documento à lista, com a mensagem "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Complemento do Tipo de Documento. Revise o que está inserindo e tente novamente.".

A mesma verificação e mensagem devem ser aplicadas novamente antes da gravação, inclusive quando a lista de documentos chegar à conclusão por outro caminho.

Se o upload retornar uma resposta incompatível com o formato esperado, como uma página de login após expiração da sessão, o sistema não deve adicionar o documento à lista e deve orientar o usuário a verificar a sessão.

- Verificação: testes automatizados, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetProcessoRNTest.php`, `MdPetIntercorrenteProcessoRNTest.php`, `MdPetIntDestRespostaRNTest.php` e `MdPetVinculoUsuExtRNTest.php`; teste manual nos quadros de documentos dos quatro fluxos.

### RF-PET-038: Recusar complemento com caractere fora da codificação do SEI

Se o Complemento do Tipo de Documento tiver caractere fora da codificação do SEI, então o sistema deve recusá-lo ao acionar Adicionar, antes de enviar o arquivo e antes de adicionar o documento à lista, com a mensagem "O campo "Complemento do Tipo de Documento" contém caracteres que o SEI não aceita. Tente digitar em vez de copiar e colar.". A referência numérica de caractere acima de 255 digitada como texto, como "&#8364;", tem a mesma recusa. A mesma verificação e mensagem devem ser aplicadas novamente no envio do arquivo e antes da gravação.

- Verificação: testes automatizados, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetVincRepresentantRNTest.php`, `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_complemento_nome_arvore.py`, `test_peticionamento_intercorrente.py`, `test_peticionamento_resposta_intimacao.py` e `test_peticionamento_vinculacao.py`.

### RF-PET-039: Recusar arquivo vazio

Se o usuário externo escolher um arquivo vazio, então o sistema deve recusá-lo ao acionar Adicionar, antes de enviá-lo e antes de adicionar o documento à lista, com a mensagem "O arquivo "<nome>" está vazio. Escolha um arquivo com conteúdo.". O nome do arquivo aparece sem caractere de controle, "#", "<", ">" e "&", com até 100 caracteres. A mesma verificação e mensagem devem ser aplicadas novamente no envio do arquivo e antes da gravação.

- Verificação: testes automatizados, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetTamanhoArquivoRNTest.php`, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`, `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_processo_novo.py`, `test_peticionamento_intercorrente.py`, `test_peticionamento_resposta_intimacao.py` e `test_peticionamento_vinculacao.py`.

### RF-PET-041: Descartar a hipótese legal ao trocar o nível de acesso na Resposta a Intimação

Na Resposta a Intimação, se o usuário externo trocar o nível de acesso de um documento, então o sistema deve descartar a hipótese legal escolhida antes. O documento Público deve ser protocolado sem hipótese legal, e o documento adicionado depois de um documento Restrito não deve levar a hipótese dele.

- Verificação: testes automatizados, `tests/unit/sei/web/modulos/peticionamento/int/MdPetIntercorrenteINTTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_resposta_intimacao.py`.

### RF-PET-046: Recusar nome de anexo com caracteres especiais

No Peticionamento de Processo Novo, no Peticionamento Intercorrente, na Resposta a Intimação, na Vinculação de Responsável Legal, na Substituição de Responsável Legal e na Alteração de Atos Constitutivos, se o nome do arquivo for recusado pela regra de caracteres especiais de documento externo do SEI, então, ao acionar Adicionar, o sistema deve exibir "Nome do anexo possui caracteres especiais." após o upload e impedir a inclusão do arquivo na lista. O usuário pode escolher outro arquivo na mesma tela.

- Verificação: testes e2e de inclusão de anexo em Processo Novo, Intercorrente, Resposta a Intimação, Vinculação de Responsável Legal, Substituição de Responsável Legal e Alteração de Atos Constitutivos.

### RF-PET-070: Limitar a quantidade de arquivos do Peticionamento Externo

Com o limite do Peticionamento Externo ativo, ao acionar Adicionar, o sistema deve recusar o arquivo que ultrapassaria o limite da seção e conservar os arquivos já adicionados. Ao acionar Peticionar, deve somar os arquivos de todas as seções e impedir a abertura da janela de conclusão se o total ultrapassar o limite. No Processo Novo, a seção Documento Principal aceita um único documento. Nessa seção, Adicionar aplica a regra de inclusão única. O limite configurado conta o Documento Principal em Peticionar quando ele foi enviado como arquivo. A recusa informa o limite e orienta o usuário a remover arquivos da lista.

- Verificação: teste manual no Peticionamento Externo.
  - RF-PET-070-C01: Peticionar dentro do limite.
    - Dado que o total de arquivos é igual ao limite.
    - Quando o usuário solicita a conclusão.
    - Então o sistema permite abrir a conclusão.
  - RF-PET-070-C02: Ultrapassar o limite da seção.
    - Dado que uma seção que aceita vários documentos já contém o máximo de arquivos permitido.
    - Quando o usuário tenta adicionar mais um arquivo naquela seção.
    - Então o sistema recusa a inclusão e informa o limite.
  - RF-PET-070-C03: Ultrapassar o limite total.
    - Dado que os arquivos de várias seções somam mais que o limite.
    - Quando o usuário solicita a conclusão.
    - Então o sistema mantém a conclusão fechada e informa o limite.

## Conclusão

### RF-PET-040: Recusar a conclusão com arquivo que não está mais disponível

No Peticionamento Intercorrente, na Resposta a Intimação, na Vinculação e na Alteração de Responsável Legal, se um arquivo adicionado não estiver mais disponível na conclusão, então o sistema deve recusar o peticionamento antes de gravar, com a mensagem "Entre o carregamento dos arquivos e a conclusão passou-se muito tempo e o arquivo carregado não está mais disponível para concluir o Peticionamento. Feche essa janela e repita o procedimento do início.".

- Verificação: testes automatizados, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetIntercorrenteProcessoRNTest.php`, `MdPetVinculoUsuExtRNTest.php`, `MdPetVincRepresentantRNTest.php`, `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_intercorrente.py`, `test_peticionamento_resposta_intimacao.py` e `test_peticionamento_vinculacao.py`.

