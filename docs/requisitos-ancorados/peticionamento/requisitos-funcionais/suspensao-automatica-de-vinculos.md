# Suspensão automática de vínculos

Os agendamentos de consulta de CPF e de CNPJ à Receita Federal montam filas de documentos, consultam a situação cadastral e suspendem automaticamente os vínculos conforme o resultado.

Fora do escopo: a suspensão manual de vínculos feita pela administração; a manutenção da lista de exceções, tratada em [Exceções de Suspensão Automática](excecoes-de-suspensao-automatica.md).

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

## Montar a fila

### RF-PET-018: Deixar fora da fila os documentos excepcionados

Quando o agendamento de consulta de CPF ou de CNPJ montar a fila, o sistema deve deixar fora cada documento que está na lista de exceções, conforme a RN-PET-001 e a RN-PET-002.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_filas_test.php`.

### RF-PET-019: Aplicar a lista de exceções atual

Quando a lista de exceções mudar, o sistema deve aplicar a mudança na próxima montagem da fila.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_filas_test.php`.

### RF-PET-048: Montar a fila de CNPJ pela consulta mais antiga

Quando o agendamento de consulta de CNPJ montar a fila, o sistema deve pegar só os vínculos de pessoa jurídica com representante ativo, a partir da consulta mais antiga, até a quantidade do parâmetro `QtConsulta` do agendamento, e incluir cada CNPJ uma vez, sem CNPJ vazio.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php` e `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/excecoes_suspensao_filas_test.php`.

## Consultar a Receita Federal

### RF-PET-049: Atualizar o contato da pessoa jurídica com os dados da Receita Federal

Quando a Receita Federal devolver os dados do CNPJ, o sistema deve gravar, antes de decidir a suspensão e sem alterar o texto recebido, o nome, o endereço e a cidade em cada contato de pessoa jurídica com esse CNPJ que tem vinculação.

- Verificação: teste automatizado do retorno entregue sem alteração, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetIntegracaoRNTest.php`, e da gravação do contato com banco real, `tests/integracao/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php`.

### RF-PET-050: Registrar a situação de cada CNPJ consultado

Quando o agendamento processar um CNPJ, o sistema deve registrar no resultado da execução uma destas situações: `cnpj_invalido`, `regular`, `suspenso`, `no_vinc_ativo`, `resp_diver_susp`, `erro_ws` ou `erro_suspensao`, com a situação cadastral devolvida pela Receita Federal, a quantidade de responsáveis legais e de procurações suspensos e, no responsável legal divergente, a quantidade de procurações que continuam ativas, e passar o CNPJ para o fim da fila.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php`.

### RF-PET-051: Repetir a consulta que falhou no WS

Se a consulta do CNPJ ao WS falhar, então o sistema deve registrar `erro_ws`, guardar a mensagem da causa e consultar o CNPJ mais uma vez no fim do lote. O CNPJ só vai para o fim da fila depois dessa última tentativa, e o resultado informa quantas tentativas houve.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php`.

## Suspender

### RF-PET-020: Suspender a autorrepresentação

Quando o agendamento suspender automaticamente uma autorrepresentação, o sistema deve alterar a observação do contato e desativar o usuário externo, mantendo o contato ativo.

- Verificação: teste automatizado, `fontes/sei/src/main/php/sei/web/modulos/peticionamento/tests/suspensao_identidade_test.php`.

### RF-PET-052: Gerar o documento de suspensão automática do responsável legal

Quando o agendamento suspender o responsável legal, conforme a RN-PET-004 ou a RN-PET-005, o sistema deve gerar no processo da vinculação, sem assinatura, o documento do tipo configurado em `MODULO_PETICIONAMENTO_ID_SERIE_VINC_SUSPENSAO_AUTOMATICA`, "Suspensão de Vinculação à Pessoa Jurídica Automática".

- Verificação: teste automatizado com banco real, `tests/integracao/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php`.

## Avisar o resultado

### RF-PET-053: Enviar o resultado da execução ao administrador

Quando o agendamento de consulta de CNPJ processar ao menos um CNPJ, o sistema deve gravar o resumo no log do SEI e enviá-lo por e-mail ao endereço de `SEI_EMAIL_ADMINISTRADOR`, com remetente `SEI_EMAIL_SISTEMA`. O resumo traz a quantidade de CNPJs por resultado, com rótulo descritivo; os totais de responsáveis legais suspensos, de procurações eletrônicas suspensas, de procurações mantidas ativas nos casos de responsável legal divergente, de documentos de suspensão gerados e de e-mails de notificação não enviados, com a causa; a explicação dos motivos de suspensão da RN-PET-004 e da RN-PET-005; e, para cada CNPJ com suspensão, falha ou aviso, a situação cadastral devolvida pela Receita Federal, o motivo, o que foi suspenso, os documentos e a causa da falha.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php`.
