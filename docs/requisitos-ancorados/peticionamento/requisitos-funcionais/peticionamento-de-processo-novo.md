# Peticionamento de Processo Novo

O usuário externo abre um processo pelo acesso externo do SEI: escolhe o tipo para peticionamento, informa a especificação, indica os interessados quando o tipo pede, prepara o Documento Principal e os demais documentos e conclui com a assinatura.

Fora do escopo: o Peticionamento Intercorrente e a Resposta a Intimação, que incluem documentos em processo já existente.

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

## Interessados

### RF-PET-036: Recusar CPF ou CNPJ incompleto na indicação de interessado

Se o usuário externo acionar Validar na indicação de interessado por CPF ou CNPJ com CPF de menos de 11 dígitos ou CNPJ de menos de 14 dígitos, então o sistema deve informar "CPF Inválido." ou "CNPJ Inválido." e não abrir o cadastro de interessado.

- Verificação: teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_processo_novo_interessado.py`.

### RF-PET-037: Exigir interessado no tipo com indicação de interessado

Se o usuário externo concluir o peticionamento de processo novo de um tipo em que ele indica os interessados sem informar nenhum interessado, então o sistema deve informar "Informe o(s) Interessado(s)." e não abrir o processo. A verificação acontece ao acionar Peticionar e se repete na conclusão.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetProcessoRNTest.php` e `tests/integracao/sei/web/modulos/peticionamento/rn/MdPetProcessoRNTest.php`.

## Documento Principal

### RF-PET-057: Recusar texto do editor com conteúdo não permitido

Se o usuário externo salvar no editor do Documento Principal um texto com conteúdo não permitido, então o sistema deve recusar o salvamento, manter a última versão salva e informar "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança. Revise o que está inserindo e tente novamente.".

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`; inspeção do salvamento em `fontes/sei/src/main/php/sei/web/modulos/peticionamento/md_pet_editor_usuario_externo_processar.php`.

### RF-PET-027: Recusar campo do formulário com conteúdo não permitido

Se o usuário externo salvar o formulário do Documento Principal com um campo de conteúdo não permitido, então o sistema deve recusar o salvamento com mensagem que cite o rótulo do campo.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetProcessoRNTest.php`.

## Conclusão

### RF-PET-008: Abrir o processo e registrar o recibo

Quando o usuário externo assinar o peticionamento de processo novo, o sistema deve abrir o processo e registrar o recibo eletrônico de protocolo na lista de recibos do usuário externo.

- Verificação: teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_processo_novo.py`.

### RF-PET-028: Recusar a conclusão com conteúdo não permitido

Se a especificação, o nome ou o complemento de um arquivo, um campo do formulário, o texto do Documento Principal ou o conteúdo de um arquivo HTML ou PDF tiver conteúdo não permitido na conclusão, então o sistema deve recusar o peticionamento, sem abrir o processo. A mensagem identifica o campo ou arquivo recusado quando for seguro e é genérica para o editor. A especificação também deve ser verificada ao acionar Peticionar, antes de abrir a janela de assinatura, com a mesma mensagem da conclusão.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetProcessoRNTest.php` e, para o conteúdo dos arquivos, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`.
