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

Quando a Receita Federal devolver os dados do CNPJ, o sistema deve gravar, antes de decidir a suspensão, o nome, o endereço e a cidade em cada contato de pessoa jurídica com esse CNPJ que tem vinculação, com o texto recebido sem escape de HTML e sem os espaços nas pontas do nome, do logradouro, do número, do bairro e do complemento.

- Verificação: teste automatizado do retorno entregue sem alteração e da gravação sem os espaços nas pontas, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetIntegracaoRNTest.php`, e da gravação do contato com banco real, `tests/integracao/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php`.

### RF-PET-050: Registrar a situação de cada CNPJ consultado

Quando o agendamento processar um CNPJ, o sistema deve registrar no resultado da execução uma destas situações: `cnpj_invalido`, `regular`, `suspenso`, `no_vinc_ativo`, `resp_diver_susp`, `erro_ws` ou `erro_suspensao`, com a situação cadastral devolvida pela Receita Federal, a quantidade de responsáveis legais e de procurações suspensos e, no responsável legal divergente, a quantidade de procurações que continuam ativas, e passar o CNPJ para o fim da fila.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php`.

### RF-PET-051: Repetir a consulta que falhou no WS

Se a consulta do CNPJ ao WS falhar, então o sistema deve registrar `erro_ws`, guardar a mensagem da causa e consultar o CNPJ mais uma vez no fim do lote. O CNPJ só vai para o fim da fila depois dessa última tentativa, e o resultado informa quantas tentativas houve.

O agendamento de CPF também repete a consulta que falhou uma única vez no fim do lote e só atualiza a data da última consulta depois da tentativa final. Resposta sem código cadastral válido conta como falha, não como situação regular. O código `0` continua válido.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php`.

## Suspender

### RF-PET-020: Suspender os vínculos e desativar o usuário externo pelo CPF

Quando a consulta à Receita Federal retornar um dos códigos configurados para suspensão de CPF, o agendamento deve suspender as autorrepresentações ativas, os vínculos ativos de responsável legal, as procurações eletrônicas ativas expedidas pelo CPF como titular e as recebidas como procurador de pessoa física ou jurídica.

O agendamento deve suspender os demais vínculos e desativar o usuário externo mesmo sem autorrepresentação ativa. O sistema deve registrar o motivo na observação do contato sem desativar o contato.

No documento de suspensão de uma ou mais procurações eletrônicas, a justificativa deve apresentar a descrição da situação cadastral devolvida pela Receita Federal em negrito e o código, com pelo menos dois algarismos, entre parênteses. Exemplo: Suspensão ocorrida automaticamente em razão da situação cadastral do CPF na Receita Federal como **Titular Falecido** (código 03), diferente de "Ativa". Se a descrição vier vazia ou ausente, a justificativa deve informar apenas o código da situação.

O documento automático de suspensão de uma ou mais procurações por CPF segue a mesma apresentação prevista no RF-PET-052.

- Verificação: teste automatizado com banco real, `tests/integracao/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php`; teste automatizado da justificativa nos documentos de procuração, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetVincRepresentantRNTest.php`.

### RF-PET-052: Gerar o documento de suspensão automática do responsável legal

Quando o agendamento suspender o responsável legal, conforme a RN-PET-004 ou a RN-PET-005, o sistema deve gerar no processo da vinculação, sem assinatura, o documento do tipo configurado em `MODULO_PETICIONAMENTO_ID_SERIE_VINC_SUSPENSAO_AUTOMATICA`, "Suspensão de Vinculação à Pessoa Jurídica Automática".

No documento do responsável legal gerado pelo agendamento de CNPJ, o motivo da suspensão aparece no campo “Justificativa”.

O documento de suspensão automática de uma ou mais procurações usa a apresentação do documento automático do responsável legal: “Data e Horário” e “Número do Processo” no início, rótulos dos dados em negrito e motivo no campo “Justificativa”, após a identificação do representado e dos procuradores. Os títulos “Dados da Suspensão de Procuração Eletrônica”, “Representado”, “Representante” e, quando presente, “Dados da Procuração Eletrônica” não ficam em negrito. A suspensão manual mantém seu próprio modelo.

O documento automático de suspensão de uma ou mais procurações termina com os mesmos dois parágrafos. No primeiro, “SEI-” é seguido pela sigla do órgão cadastrado e o representado é identificado como Pessoa Física ou Pessoa Jurídica conforme o vínculo. O segundo é fixo e informa que a existência do instrumento, do processo e dos documentos indicados pode ser conferida no portal da Agência Nacional de Telecomunicações.

O documento de suspensão do responsável legal e o das procurações gerados pelo agendamento de consulta de CNPJ trazem a justificativa do motivo. Na RN-PET-004, a justificativa é "Suspensão ocorrida automaticamente em razão de a consulta à Receita Federal retornar a situação cadastral da Pessoa Jurídica como <situação devolvida pela Receita Federal>, diferente de "Ativa".", com a descrição e o código da situação, como "Baixada (código 08)". Na RN-PET-005, a justificativa é "Suspensão ocorrida automaticamente em razão de a consulta à Receita Federal indicar como Responsável Legal da Pessoa Jurídica pessoa diferente do Responsável Legal vinculado.", sem o nome nem o CPF do responsável informado pela Receita Federal.

- Verificação: teste automatizado com banco real, `tests/integracao/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php`; teste automatizado da justificativa de cada motivo e dos documentos, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php` e `tests/unit/sei/web/modulos/peticionamento/rn/MdPetVincRepresentantRNTest.php`.

## Avisar o resultado

### RF-PET-053: Enviar o resultado da execução ao administrador

O agendamento de consulta de CNPJ deve gravar o relatório em texto simples no log do SEI, com linhas numeradas e separadores entre o resumo e os blocos de detalhamento. Somente se pelo menos um CNPJ terminar com `erro_suspensao`, o agendamento deve enviar o relatório completo em um único e-mail ao endereço de `SEI_EMAIL_ADMINISTRADOR`, com remetente `SEI_EMAIL_SISTEMA`. Falhas de consulta e ressalvas após a confirmação da suspensão não disparam esse e-mail. O resumo compara o total processado com `QtConsulta`, sem contar CNPJs inválidos ou novas tentativas como CNPJs processados. Informa os totais de responsáveis legais e procurações suspensos, procurações mantidas por divergência, documentos gerados, falhas por etapa e tentativas de envio de notificação malsucedidas. CNPJs regulares ou sem vínculo ativo contam em “Sem alteração”.

O detalhamento apresenta um bloco por CNPJ com suspensão ou falha. Cada bloco informa, quando aplicável, a situação cadastral, o motivo da suspensão (RN-PET-004 ou RN-PET-005), os vínculos suspensos e mantidos, os documentos, as tentativas de consulta e a causa da falha. CNPJs inválidos aparecem como falhas de validação, sem reproduzir valores fora do formato de CNPJ. Uma falha depois do commit mantém a suspensão e os documentos nos totais e aparece como ressalva. O relatório distingue envio não tentado de tentativa de envio malsucedida e só informa desfazimento se houver confirmação. Ao final, informa o tempo total de execução em segundos com três casas decimais.

O agendamento de CPF usa a mesma estrutura de linhas numeradas, separadores, resumo e detalhamento. O resumo compara os CPFs processados com `QtConsulta`, sem contar CPFs inválidos nem novas tentativas, e informa quantos ficaram sem alteração. Inclui os totais de autorrepresentações, responsáveis legais e procurações suspensos, usuários externos desativados, documentos gerados e falhas. O detalhamento só lista suspensões, falhas e ressalvas, por posição no lote, sem divulgar CPF, nome, e-mail ou a trilha da exceção.

Na suspensão confirmada de CPF, o detalhamento exibe `RFB 02 (Inativa); Documentos SEI: 0001234`, por exemplo, sem o número de tentativas. O código tem pelo menos dois algarismos e a descrição vem do campo de saída mapeado na integração. Se a descrição vier vazia ou ausente, o relatório mostra apenas o código da situação. Se houver mais de um documento, separa os números por vírgula; se não houver documento, omite `Documentos SEI`. Nas falhas de consulta ou suspensão, mantém o número de tentativas.

Na suspensão confirmada de CPF, o log do SEI inclui o ID de cada usuário externo desativado naquela execução, para localizar o cadastro. Se nenhuma conta tiver sido desativada, o log omite o campo.

Na falha de suspensão, o log do SEI inclui os IDs dos usuários externos cadastrados para o CPF consultado, quando localizados. Esses usuários não entram no total de desativações. Se a busca dos IDs falhar, o log indica que a identificação está indisponível e o aviso administrativo continua a ser enviado.

O agendamento de CPF sempre grava o relatório no log do SEI e só envia uma cópia sem os IDs dos usuários externos a `SEI_EMAIL_ADMINISTRADOR` se houver `erro_suspensao`. Falha de consulta ou ressalva após a confirmação da suspensão não dispara esse aviso.

- Verificação: testes automatizados, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php` e `tests/integracao/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRNTest.php`.
