# Exceções de Suspensão Automática

Em Administração > Peticionamento Eletrônico > Vinculações e Procurações Eletrônicas > Exceções de Suspensão Automática, o administrador do módulo mantém a lista de CPF e CNPJ que os agendamentos não consultam nem suspendem.

Fora do escopo: a suspensão manual de vínculos e a consulta cadastral feita pelos agendamentos, tratada em [Suspensão automática de vínculos](suspensao-automatica-de-vinculos.md).

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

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

## Remover

### RF-PET-017: Remover só a exceção

Quando o administrador do módulo remover uma exceção, o sistema deve excluir só a associação do contato com a lista, sem alterar o cadastro do contato.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_test.php` e `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_pagina_test.php`.
