# Peticionamento Interno

O usuário interno abre um processo pelo Peticionamento Interno: escolhe o tipo de processo, informa a especificação, prepara o Documento Principal no editor, em formulário ou como arquivo, adiciona anexos e conclui com a senha, que também assina o Documento Principal escrito no editor ou preenchido em formulário.

Fora do escopo: documentos adicionais gerados automaticamente pela configuração da administração, que não são entrada do usuário.

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

## Documento Principal

### RF-PET-001: Recusar texto do editor com conteúdo não permitido

Se o usuário interno salvar no editor do Documento Principal um texto com conteúdo não permitido, então o sistema deve recusar o salvamento, sem alterar a última versão salva, e informar "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança. Revise o que está inserindo e tente novamente.".

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/int/MdPetPiPeticaoINTTest.php`, no editor completo; teste manual, cenários RF-PET-001.C1 e RF-PET-001.C2, no editor antigo.
- Cenário: RF-PET-001.C1 Texto com termo bloqueado no editor antigo
  - Dado uma unidade que usa o editor antigo e o nível de verificação XSS B
  - Quando o usuário interno salvar no Documento Principal um texto com o termo `innerHTML`
  - Então o sistema informa que a operação não foi realizada por envolver conteúdo não permitido
  - E o Documento Principal continua com a última versão salva
- Cenário: RF-PET-001.C2 Texto comum no editor antigo
  - Dado uma unidade que usa o editor antigo e o nível de verificação XSS B
  - Quando o usuário interno salvar no Documento Principal um texto comum
  - Então o texto fica salvo no Documento Principal

### RF-PET-002: Recusar campo do formulário com conteúdo não permitido

Se o usuário interno salvar o formulário do Documento Principal com um campo de conteúdo não permitido, então o sistema deve recusar o salvamento com a mensagem "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo <rótulo>. Revise o que está inserindo e tente novamente.", com o rótulo do campo recusado.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/int/MdPetPiPeticaoINTTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_interno_xss.py`.

### RF-PET-024: Usar o formulário do tipo de documento configurado

Onde o Documento Principal do tipo de processo for formulário, o sistema deve montar o formulário associado ao tipo de documento configurado para o Documento Principal.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetPiDocPrincRNTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_interno_xss.py`.

### RF-PET-025: Interromper quando o tipo de documento não tem formulário

Se o tipo de documento configurado para o Documento Principal do tipo formulário não existir ou não tiver formulário associado, então o sistema deve interromper a abertura do formulário com mensagem de erro.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetPiDocPrincRNTest.php`, e leitura do código da janela do formulário.

### RF-PET-026: Mostrar o nome do tipo de documento na lista

Quando o usuário interno adicionar o Documento Principal escrito no editor ou preenchido em formulário, o sistema deve mostrar na lista de documentos o nome do tipo de documento configurado.

- Verificação: teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_interno_xss.py`.

## Envio de arquivo

### RF-PET-003: Recusar arquivo com conteúdo não permitido

Se o usuário interno enviar como Documento Principal ou como anexo um arquivo HTML ou PDF com conteúdo não permitido, então o sistema deve recusar o arquivo antes de ele entrar na lista de documentos e informar "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no arquivo '<nome>'. Revise o que está inserindo e tente novamente.". Se o nome não puder ser apresentado com segurança no retorno do upload, a mensagem não deve incluí-lo.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_interno_xss.py`.

### RF-PET-004: Recusar arquivo com nome não permitido

Se o usuário interno enviar um arquivo cujo nome tem conteúdo não permitido, então o sistema deve recusar o arquivo antes de ele entrar na lista de documentos e informar "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança. Revise o que está inserindo e tente novamente.".

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`.

### RF-PET-032: Recusar complemento antes de adicionar documento

Se o Complemento do Tipo de Documento de um Documento Principal externo ou anexo tiver conteúdo não permitido, então o sistema deve recusá-lo antes de verificar o conteúdo do arquivo e antes de adicionar o documento à lista, com a mensagem "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Complemento do Tipo de Documento. Revise o que está inserindo e tente novamente.".

Se o upload retornar uma resposta incompatível com o formato esperado, como uma página de login após expiração da sessão, o sistema não deve adicionar o documento à lista e deve orientar o usuário a verificar a sessão.

- Verificação: testes automatizados, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`, `tests/unit/sei/web/modulos/peticionamento/int/MdPetPiPeticaoINTTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_interno_xss.py`; teste manual nos quadros de Documento Principal, Anexos Obrigatórios e Mais Anexos.

### RF-PET-042: Recusar complemento com caractere fora da codificação do SEI

Se o Complemento do Tipo de Documento de um Documento Principal externo ou anexo tiver caractere fora da codificação do SEI, então o sistema deve recusá-lo ao acionar Adicionar, antes de enviar o arquivo e antes de adicionar o documento à lista, com a mensagem "O campo "Complemento do Tipo de Documento" contém caracteres que o SEI não aceita. Tente digitar em vez de copiar e colar.". A referência numérica de caractere acima de 255 digitada como texto, como "&#8364;", tem a mesma recusa. A mesma verificação e mensagem devem ser aplicadas novamente no envio do arquivo.

- Verificação: testes automatizados, `tests/unit/sei/web/modulos/peticionamento/int/MdPetPiPeticaoINTTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_interno_xss.py`.

### RF-PET-043: Recusar arquivo vazio

Se o usuário interno escolher um arquivo vazio, então o sistema deve recusá-lo ao acionar Adicionar, antes de enviá-lo e antes de adicionar o documento à lista, com a mensagem "O arquivo "<nome>" está vazio. Escolha um arquivo com conteúdo.". O nome do arquivo aparece sem caractere de controle, "#", "<", ">" e "&", com até 100 caracteres. A mesma verificação e mensagem devem ser aplicadas novamente no envio do arquivo e antes da gravação.

- Verificação: testes automatizados, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetTamanhoArquivoRNTest.php`, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_interno_xss.py`.

### RF-PET-047: Recusar nome de anexo com caracteres especiais no Peticionamento Interno

Se o nome do arquivo de Documento Principal externo, de Anexos Obrigatórios ou de Mais Anexos for recusado pela regra de caracteres especiais de documento externo do SEI, então, ao acionar Adicionar, o sistema deve exibir "Nome do anexo possui caracteres especiais." após o upload e impedir a inclusão do arquivo na lista. O usuário pode escolher outro arquivo na mesma tela.

- Verificação: teste e2e de inclusão de arquivo em Mais Anexos. Os três quadros verificam o retorno do upload pela mesma função.

## Conclusão

### RF-PET-005: Recusar a conclusão com conteúdo não permitido

Se a especificação, o cargo ou função da assinatura, o nome ou o complemento de um arquivo, um campo do formulário, o texto do Documento Principal ou o conteúdo de um arquivo HTML ou PDF tiver conteúdo não permitido na conclusão, então o sistema deve recusar o peticionamento, sem abrir o processo. A mensagem identifica o campo ou arquivo recusado quando for seguro; para o editor, usa a mensagem genérica da RF-PET-001. A especificação também deve ser verificada ao acionar Peticionar, antes de abrir a janela de assinatura, com a mesma mensagem da conclusão.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetPiPeticaoRNTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_interno_xss.py`.
