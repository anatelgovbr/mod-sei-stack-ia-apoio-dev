# Vinculações e Procurações Eletrônicas

Os usuários internos consultam as vinculações de usuários externos a pessoas jurídicas e as procurações eletrônicas em Relatórios e as administram em Administração > Peticionamento Eletrônico > Vinculações e Procurações Eletrônicas > Administrar Vinculações e Procurações Eletrônicas.

Os usuários externos listam, revogam ou renunciam a procurações pelo menu Procurações Eletrônicas do acesso externo.

Os usuários externos também informam os dados da pessoa jurídica na Vinculação de Responsável Legal.

Fora do escopo: os demais comportamentos da vinculação feita pelo usuário externo.

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

## Listar

### RF-PET-006: Listar o responsável legal sem documento de vinculação

Quando o usuário listar as vinculações e procurações eletrônicas, em Relatórios ou em Administração, o sistema deve incluir na lista o responsável legal ativo que não tem documento de vinculação, com a razão social e o CNPJ da pessoa jurídica.

- Verificação: teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_vinculacoes_procuracoes_eletronicas.py` e `tests/unit/sei/web/modulos/peticionamento/int/MdPetVincDocumentoINTTest.php`.

### RF-PET-035: Listar a procuração de outorgante com contato desativado

Quando o usuário externo listar as procurações eletrônicas no menu Procurações Eletrônicas do acesso externo, o sistema deve incluir a procuração cujo outorgante pessoa física teve o contato desativado, com o CPF do outorgante.

- Verificação: teste automatizado, `tests/e2e/sei/web/modulos/peticionamento/test_vinculacoes_procuracoes_eletronicas.py` e `tests/unit/sei/web/modulos/peticionamento/int/MdPetVincRepresentantINTTest.php`.

## Vincular responsável legal

### RF-PET-034: Recusar dados da pessoa jurídica com conteúdo não permitido

Se um campo de texto dos dados da pessoa jurídica tiver conteúdo não permitido, então o sistema deve interromper o envio ao acionar Peticionar, antes de abrir a janela de assinatura, e repetir a verificação antes de gravar o contato. Nos dois pontos, deve informar "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança. Revise o que está inserindo e tente novamente.".

- Verificação: testes automatizados, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php` e `tests/unit/sei/web/modulos/peticionamento/rn/MdPetVinculoUsuExtRNTest.php`; teste manual da vinculação com dados de pessoa jurídica permitidos e recusados.

## Revogar ou renunciar

### RF-PET-031: Recusar motivo com conteúdo não permitido

Se o usuário externo informar um motivo de revogação ou de renúncia com conteúdo não permitido pelo filtro XSS do SEI, então o sistema deve interromper a operação ao acionar Peticionar, antes de abrir a janela de assinatura, e repetir a verificação antes de gerar documento ou alterar a procuração. Nos dois pontos, deve informar "A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança. Revise o que está inserindo e tente novamente.".

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php` e `tests/unit/sei/web/modulos/peticionamento/rn/MdPetVinUsuExtProcRNTest.php`; leitura do código da conclusão e da RN; teste manual, cenários RF-PET-031.C1 e RF-PET-031.C2.
- Cenário: RF-PET-031.C1 Motivo recusado na revogação ou na renúncia
  - Dado o nível de verificação XSS B
  - Quando o usuário externo tentar revogar ou renunciar com o motivo "Eu não quero mais setRequestHeader na minha vida"
  - Então o sistema apresenta a mensagem de recusa sem abrir a janela de assinatura
  - E não gera documento nem altera a procuração
  - E mantém o motivo disponível para correção
- Cenário: RF-PET-031.C2 Motivo permitido na revogação ou na renúncia
  - Dado uma procuração que o usuário externo pode revogar ou renunciar e o nível de verificação XSS B
  - Quando o usuário externo concluir com motivo permitido e assinatura válida
  - Então o sistema conclui a operação e gera o documento correspondente
