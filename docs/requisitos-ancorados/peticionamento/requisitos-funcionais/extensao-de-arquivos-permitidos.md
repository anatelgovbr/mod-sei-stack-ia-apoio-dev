# Extensão de Arquivos Permitidos

Em Administração > Peticionamento Eletrônico > Extensão de Arquivos Permitidos, o administrador do módulo define as extensões de arquivo que o usuário externo pode anexar no peticionamento.

Fora do escopo: o cadastro das extensões de arquivo do SEI, feito na administração do SEI.

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

## Escolher extensões

### RF-PET-007: Sugerir extensões cadastradas no SEI

Quando o administrador do módulo digitar parte de uma extensão em um campo de extensão da tela Extensão de Arquivos Permitidos, o sistema deve sugerir as extensões cadastradas no SEI que correspondem ao texto digitado.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/int/MdPetArquivoExtensaoINTTest.php`.

### RF-PET-021: Oferecer só extensões ativas no SEI

O sistema deve oferecer, nas seleções de extensões do Documento Principal e dos demais documentos, só as extensões ativas no SEI.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/extensoes_arquivo_test.php`.

## Salvar

### RF-PET-022: Manter pelo menos uma extensão em cada seleção

Se o administrador do módulo salvar a seleção do Documento Principal ou a dos demais documentos sem nenhuma extensão, então o sistema deve recusar o salvamento.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/extensoes_arquivo_test.php`.

### RF-PET-023: Manter as extensões salvas na seleção inválida

Se a seleção enviada for inválida, então o sistema deve manter as extensões já salvas, sem confirmar sucesso.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/extensoes_arquivo_test.php`.

### RF-PET-060: Desconsiderar extensões não ativas no SEI

Quando a seleção enviada contiver extensões que não estão ativas no SEI, o sistema deve desconsiderá-las antes de validar e salvar as seleções.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/extensoes_arquivo_test.php`, nos casos de seleção mista e de seleção sem extensão ativa.
