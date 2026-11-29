# Tipos para Peticionamento

Em Administração > Peticionamento Eletrônico > Tipos para Peticionamento, o administrador do módulo configura os tipos de processo que o usuário externo pode abrir pelo Peticionamento de Processo Novo, com orientações, unidade de abertura, indicação de interessado e Documento Principal.

Fora do escopo: os tipos de processo do Peticionamento Interno, configurados em Tipos para Peticionamento Interno.

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

## Cadastrar

### RF-PET-009: Cadastrar tipo para peticionamento

Quando o administrador do módulo cadastrar um tipo para peticionamento, o sistema deve incluir o tipo na lista de tipos para peticionamento.

- Verificação: teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_tipo_processo_peticionamento.py`.

## Consultar

### RF-PET-010: Consultar tipo para peticionamento

Quando o administrador do módulo consultar um tipo para peticionamento, o sistema deve exibir os dados gravados, entre eles o tipo de processo, as orientações e o tipo do Documento Principal.

- Verificação: teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_tipo_processo_peticionamento.py` e `tests/unit/sei/web/modulos/peticionamento/rn/MdPetTipoProcessoRNTest.php`.

## Alterar

### RF-PET-011: Alterar tipo para peticionamento

Quando o administrador do módulo alterar um tipo para peticionamento, o sistema deve gravar os dados alterados.

- Verificação: teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_tipo_processo_peticionamento.py`.

## Excluir

### RF-PET-012: Excluir tipo para peticionamento

Quando o administrador do módulo excluir um tipo para peticionamento, o sistema deve retirar o tipo da lista de tipos para peticionamento.

- Verificação: teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_tipo_processo_peticionamento.py`.
