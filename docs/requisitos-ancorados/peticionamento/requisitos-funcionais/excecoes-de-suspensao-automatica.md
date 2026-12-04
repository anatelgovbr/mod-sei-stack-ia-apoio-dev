# Exceções de Suspensão Automática

Em Administração > Peticionamento Eletrônico > Vinculações e Procurações Eletrônicas > Exceções de Suspensão Automática, o administrador do módulo mantém a lista de CPF e CNPJ que os agendamentos não consultam nem suspendem.

Fora do escopo: a suspensão manual de vínculos e a consulta cadastral feita pelos agendamentos, tratada em [Suspensão automática de vínculos](suspensao-automatica-de-vinculos.md).

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

## Listar

### RF-PET-061: Manter visível a exceção de contato que deixou de ser elegível

Se o contato de uma exceção cadastrada deixar de atender aos critérios de inclusão, então o sistema deve manter a exceção na listagem.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_test.php`.

## Incluir

### RF-PET-013: Incluir o primeiro contato elegível do documento

Quando o administrador do módulo incluir uma exceção com a natureza e o CPF ou CNPJ completo, o sistema deve incluir na lista o primeiro contato elegível com esse documento, em ordem de nome e, no mesmo nome, em ordem de identificador.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_test.php`.

### RF-PET-014: Recusar documento sem contato elegível

Se nenhum contato com o CPF ou CNPJ informado for elegível, então o sistema deve recusar a inclusão sem gravar exceção.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_test.php`.

### RF-PET-015: Recusar contato que já está na lista

Se o primeiro contato elegível do documento já estiver na lista de exceções, então o sistema deve recusar a inclusão sem tentar outro contato com o mesmo documento.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_test.php`.

### RF-PET-016: Aceitar CNPJ alfanumérico e CPF com zero inicial

O sistema deve aceitar na inclusão de exceção o CNPJ alfanumérico e o CPF com zero inicial, conforme a validação de documentos do SEI.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_test.php`.

### RF-PET-062: Destacar a exceção incluída

Quando o administrador do módulo incluir uma exceção, o sistema deve destacar na listagem somente a associação incluída.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_pagina_test.php`.

### RF-PET-063: Limpar os critérios após a inclusão

Quando o administrador do módulo incluir uma exceção, o sistema deve limpar a natureza e o documento informados para uma nova inclusão.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_pagina_test.php`.

### RF-PET-064: Preservar os critérios quando a inclusão é recusada

Se o documento informado for inválido ou a inclusão de uma exceção for recusada por falta de contato elegível ou duplicidade, então o sistema deve manter a natureza e o documento informados para correção.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_pagina_test.php`.

### RF-PET-069: Formatar o documento conforme a natureza

Quando o administrador do módulo digitar ou colar o documento de uma exceção, o sistema deve aplicar a máscara de CPF ou CNPJ conforme a natureza escolhida, sem completar documentos parciais com zeros.

- Verificação: inspeção da formatação em `fontes/sei/src/main/php/sei/web/modulos/peticionamento/md_pet_exc_suspensao_auto_lista.php`.

## Remover

### RF-PET-017: Remover só a exceção

Quando o administrador do módulo remover uma exceção, o sistema deve excluir só a associação do contato com a lista, sem alterar o cadastro do contato.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_test.php` e `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_pagina_test.php`.

### RF-PET-067: Confirmar a remoção

Quando o administrador do módulo solicitar a remoção de uma exceção, o sistema deve pedir confirmação antes de removê-la.

- Verificação: inspeção da ação de remoção em `fontes/sei/src/main/php/sei/web/modulos/peticionamento/md_pet_exc_suspensao_auto_lista.php` e teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_pagina_test.php`.

## Resultado

### RF-PET-065: Confirmar a inclusão ou a remoção

Quando a inclusão ou a remoção de uma exceção for concluída, o sistema deve apresentar uma mensagem de sucesso.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_pagina_test.php`.

### RF-PET-066: Evitar repetição ao recarregar a listagem

Quando o administrador do módulo recarregar a listagem após incluir ou remover uma exceção, o sistema deve exibir a listagem sem repetir a operação.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_pagina_test.php`.

### RF-PET-068: Informar o motivo da recusa

Se uma inclusão ou remoção for recusada por validação, então o sistema deve apresentar o motivo da recusa sem detalhes técnicos.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_pagina_test.php`.
