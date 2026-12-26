# Fila de detecção de dados pessoais

O agendamento da fila de detecção envia ao serviço de anonimização os documentos que aguardam o Alerta de Dados Pessoais e grava as ocorrências encontradas. O administrador do módulo escolhe, no parâmetro do agendamento, quais categorias de documento a fila atende.

Fora do escopo: entrada do documento na fila e exibição do alerta (alerta-de-dados-pessoais.md); execução de um único documento por vez e registro das falhas em Infra > Log (requisitos-tecnicos.md).

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

## Ligar e desligar o processamento

### RF-PESQ-052: Processar a fila só com o Alerta ligado

Enquanto o Alerta de Dados Pessoais está desligado, o sistema deve manter os documentos na fila de detecção sem enviá-los ao serviço de anonimização, e retomar o processamento quando o Alerta for ligado de novo.

- Verificação: teste manual
- Cenário: RF-PESQ-052.C1 Alerta desligado
  - Dado uma fila com documentos e o Alerta desligado
  - Quando o agendamento da fila roda
  - Então os documentos continuam na fila
- Cenário: RF-PESQ-052.C2 Alerta religado
  - Dado uma fila com documentos acumulados com o Alerta desligado
  - Quando o administrador do módulo liga o Alerta de novo
  - Então o agendamento da fila volta a processar os documentos

## Escolher o próximo documento

### RF-PESQ-036: Atender as categorias na ordem de prioridade

O sistema deve entregar ao processamento primeiro o documento recente, depois o documento de processo aberto e por último o documento de processo concluído, reavaliando a ordem a cada documento.

- Verificação: teste manual
- Cenário: RF-PESQ-036.C1 Ordem das categorias
  - Dado uma fila com dois documentos de processo concluído, dois de processo aberto e dois recentes
  - Quando o agendamento processa a fila
  - Então os documentos são processados na ordem recentes, processo aberto e processo concluído
- Cenário: RF-PESQ-036.C2 Recente chega durante o processamento
  - Dado uma fila só com documentos de processo concluído
  - Quando um documento recente entra na fila durante o processamento de um deles
  - Então o documento recente é o próximo processado

### RF-PESQ-037: Limitar a fila às categorias do parâmetro

Onde o parâmetro SitProcesso do agendamento estiver preenchido, o sistema deve processar somente as categorias informadas, com R para recente, A para processo aberto e C para processo concluído.

- Verificação: teste manual
- Cenário: RF-PESQ-037.C1 Só recentes
  - Dado uma fila com um documento de cada categoria
  - Quando o agendamento roda com SitProcesso=R
  - Então só o documento recente é processado
- Cenário: RF-PESQ-037.C2 Duas categorias em qualquer ordem
  - Dado uma fila com um documento de cada categoria
  - Quando o agendamento roda com SitProcesso=AR
  - Então o documento recente e depois o de processo aberto são processados
  - E o documento de processo concluído continua na fila
- Cenário: RF-PESQ-037.C3 Sem o parâmetro
  - Dado uma fila com um documento de cada categoria
  - Quando o agendamento roda sem SitProcesso
  - Então os três documentos são processados

### RF-PESQ-038: Interromper o agendamento com parâmetro inválido

Se o parâmetro SitProcesso está vazio ou contém letra diferente de R, A e C, então o sistema deve interromper o agendamento com erro, sem processar a fila.

- Verificação: teste manual
- Cenário: RF-PESQ-038.C1 Letra inválida
  - Dado uma fila com documentos
  - Quando o agendamento roda com SitProcesso=X
  - Então o agendamento termina com erro
  - E a fila continua com os mesmos documentos

## Tratar falhas

### RF-PESQ-039: Aguardar o serviço de anonimização indisponível

Se a URL do serviço de anonimização não está configurada ou o serviço está indisponível, então o sistema deve encerrar o agendamento sem consumir a fila.

- Verificação: teste manual
- Cenário: RF-PESQ-039.C1 Serviço fora do ar
  - Dado uma fila com documentos e o serviço de anonimização fora do ar
  - Quando o agendamento roda
  - Então os documentos continuam na fila

### RF-PESQ-040: Devolver ao topo o documento recusado por saturação

Se o serviço de anonimização responde que está saturado, então o sistema deve devolver o documento ao topo da fila sem registrar erro.

- Verificação: teste manual
- Cenário: RF-PESQ-040.C1 Serviço saturado
  - Dado uma fila com três documentos
  - Quando o serviço responde saturado ao primeiro documento
  - Então o primeiro documento volta ao topo da fila sem erro

### RF-PESQ-041: Interromper o lote quando o serviço está saturado

Se o serviço de anonimização responde que está saturado, então o sistema deve deixar os demais documentos do lote para a próxima execução do agendamento.

- Verificação: teste manual
- Cenário: RF-PESQ-041.C1 Serviço saturado no primeiro documento
  - Dado uma fila com três documentos
  - Quando o serviço responde saturado ao primeiro documento
  - Então o segundo e o terceiro documentos ficam para a próxima execução

### RF-PESQ-042: Repetir a detecção após falha transitória

Se a detecção de um documento falha por motivo transitório, então o sistema deve devolver o documento à fila depois de 1 hora, até 3 tentativas.

- Verificação: teste manual
- Cenário: RF-PESQ-042.C1 Falha transitória
  - Dado um documento cuja detecção falhou por erro de comunicação com o serviço
  - Quando passa 1 hora
  - Então o documento volta à fila para a segunda tentativa
- Cenário: RF-PESQ-042.C2 Tentativas esgotadas
  - Dado um documento que falhou na terceira tentativa
  - Quando passa 1 hora
  - Então o documento continua com erro e fora da fila
  - E ele volta à fila só quando ele ou o processo for alterado, gerado ou assinado de novo

### RF-PESQ-043: Descartar o documento que deixou de ser elegível

Quando o agendamento encontra na fila um documento que deixou de ser elegível ao Alerta, o sistema deve retirá-lo da fila sem enviá-lo ao serviço de anonimização.

- Verificação: teste manual
- Cenário: RF-PESQ-043.C1 Documento passou a restrito
  - Dado um documento público na fila
  - E o documento passou a restrito antes do processamento
  - Quando o agendamento roda
  - Então o documento sai da fila sem detecção

### RF-PESQ-044: Encerrar com erro o processamento além do tempo limite

Se o processamento de um documento passa do tempo limite configurado para o serviço de anonimização, então o sistema deve marcar o documento com erro, sem devolvê-lo à fila.

- Verificação: teste manual
- Cenário: RF-PESQ-044.C1 Processamento além do tempo limite
  - Dado um documento cujo processamento foi interrompido sem terminar
  - Quando o tempo limite configurado passa
  - Então o documento fica com erro
  - E o documento fica fora da fila
