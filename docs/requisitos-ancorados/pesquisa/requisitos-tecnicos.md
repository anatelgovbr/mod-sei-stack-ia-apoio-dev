# Requisitos técnicos: Pesquisa Pública (PESQ)

## RT-PESQ-001: Usar a versão 4 do contrato do serviço de anonimização

O módulo deve aceitar somente resposta do serviço de anonimização na versão 4 do contrato.

- Categoria: Integração.
- Critério de aceitação: resposta do serviço com outra versão de contrato é recusada como serviço indisponível (leitura do código e teste manual).

## RT-PESQ-002: Enviar só o texto do documento no Alerta

O módulo deve enviar ao serviço de anonimização, na detecção do Alerta de Dados Pessoais, somente o texto do documento, com as quebras de linha e os espaços repetidos trocados por um espaço só, para o serviço reconhecer inteiro o dado pessoal que continua na linha seguinte.

- Categoria: Integração.
- Critério de aceitação: a chamada de detecção do agendamento leva o texto do editor ou o texto do índice do Solr, e nenhum arquivo PDF (leitura do código), e o telefone "(61)" no fim de uma linha com "90000-0000" na linha seguinte aparece no alerta como "(61) 90000-0000" (teste unitário do texto enviado e teste manual).

## RT-PESQ-003: Validar o certificado e o nome do servidor do serviço de anonimização

O módulo deve validar o certificado e o nome do servidor em cada conexão com o serviço de anonimização.

- Categoria: Segurança.
- Critério de aceitação: com certificado não confiável ou nome de servidor fora do certificado, a conexão é recusada e o Validar da Parametrização informa a falha (teste manual).

## RT-PESQ-004: Remover o conteúdo sob a tarja

O módulo deve remover do PDF tarjado o conteúdo sob cada marcação final (RF-PESQ-020).

- Categoria: Segurança.
- Critério de aceitação: no PDF entregue, o texto sob cada tarja não pode ser selecionado, copiado nem extraído por ferramenta de leitura de PDF (teste manual).

## RT-PESQ-005: Manter o PDF de origem no servidor durante a revisão

O módulo deve enviar ao navegador, na prévia, somente a imagem de cada página e a posição das palavras (RF-PESQ-007).

- Categoria: Segurança.
- Critério de aceitação: as respostas da prévia ao navegador trazem imagens de página e coordenadas, e nenhum arquivo PDF (teste manual com as ferramentas de rede do navegador).

## RT-PESQ-006: Entregar só o PDF tarjado final

O módulo deve disponibilizar para download somente o PDF tarjado final, em cada etapa do Gerar PDF Tarjado (RF-PESQ-023).

- Categoria: Segurança.
- Critério de aceitação: da configuração à geração, nenhuma resposta entrega o PDF de origem nem PDF intermediário (teste manual).

## RT-PESQ-007: Isolar a falha do serviço de anonimização

O módulo deve manter o processo web e o agendador em execução quando o serviço de anonimização está indisponível ou saturado (RF-PESQ-024, RF-PESQ-039).

- Categoria: Confiabilidade.
- Critério de aceitação: com o serviço fora do ar, a prévia e a geração informam o erro e o agendamento termina com aviso, enquanto as demais telas do SEI seguem funcionando (teste manual).

## RT-PESQ-008: Processar um documento por vez na fila de detecção

O módulo deve interromper o agendamento da fila de detecção, sem entregar documento, enquanto outro documento estiver em processamento dentro do tempo limite configurado para o serviço de anonimização.

- Categoria: Confiabilidade.
- Critério de aceitação: com um documento em processamento, o disparo seguinte do agendamento termina com erro informando que o agendamento anterior não foi finalizado, e a fila continua com os mesmos documentos (teste manual).

## RT-PESQ-009: Registrar cada PDF tarjado gerado

O módulo deve registrar, para cada PDF tarjado gerado, o usuário, a data, o documento ou os documentos, as entidades mantidas no filtro, a decisão sobre cada ocorrência automática e as marcações finais (RF-PESQ-020).

- Categoria: Rastreabilidade.
- Critério de aceitação: depois de uma geração, a consulta à operação mostra os três conjuntos ligados a ela, com a ocorrência removida na prévia registrada como removida e ausente das marcações finais (teste manual com consulta ao banco).

## RT-PESQ-010: Registrar só a geração concluída

O módulo deve registrar a operação do Gerar PDF Tarjado somente quando o PDF tarjado é entregue (RF-PESQ-023).

- Categoria: Rastreabilidade.
- Critério de aceitação: abandonar a prévia, ter a geração recusada ou ter falha do serviço não grava operação (teste manual com consulta ao banco).

## RT-PESQ-011: Registrar as falhas do agendamento da fila de detecção

O módulo deve registrar em Infra > Log cada falha do agendamento da fila de detecção (RF-PESQ-038, RF-PESQ-039, RF-PESQ-044).

- Categoria: Rastreabilidade.
- Critério de aceitação: parâmetro SitProcesso inválido, serviço indisponível e processamento além do tempo limite geram registro em Infra > Log (teste manual).

## RT-PESQ-012: Colocar os documentos existentes na fila sem repetir documento

O módulo deve colocar os documentos existentes na fila de detecção em lotes, cada lote em uma transação que bloqueia o ponto de parada da carga, de modo que execuções simultâneas do agendamento da carga não coloquem o mesmo documento duas vezes na fila (RF-PESQ-051).

- Categoria: Confiabilidade.
- Critério de aceitação: com duas execuções da carga ao mesmo tempo, a fila termina sem documento repetido e com o mesmo total de uma execução única (teste com consulta ao banco).
