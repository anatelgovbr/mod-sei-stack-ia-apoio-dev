# Alerta de Dados Pessoais

O módulo procura possível dado pessoal nos documentos públicos de processos públicos e avisa o usuário interno na árvore do processo, para que ele avalie o trecho e, se for o caso, o justifique como falso positivo. O alerta é só uma indicação e não altera o nível de acesso do documento nem do processo.

Fora do escopo: agendamento que processa a fila de detecção (fila-de-deteccao-de-dados-pessoais.md); ligar a funcionalidade, Legenda de Cores e falso positivo padrão (parametrizacao-do-alerta-e-do-pdf-tarjado.md); geração do PDF com tarjas (gerar-pdf-tarjado.md).

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

## Solicitar a detecção

### RF-PESQ-025: Colocar o documento elegível na fila de detecção

Onde o Alerta de Dados Pessoais já tiver sido ligado alguma vez, quando um documento elegível ao Alerta é incluído, tem o conteúdo alterado ou é salvo no editor, o sistema deve colocar o documento na fila de detecção, com o Alerta ligado ou desligado.

- Verificação: teste manual
- Cenário: RF-PESQ-025.C1 Minuta salva
  - Dado um processo público
  - Quando o usuário interno salva uma minuta pública sem assinar
  - Então o documento entra na fila de detecção
- Cenário: RF-PESQ-025.C2 Documento restrito
  - Dado um processo público
  - Quando o usuário interno inclui um documento restrito
  - Então o documento não entra na fila de detecção
- Cenário: RF-PESQ-025.C3 Externo que o SEI não gera em PDF
  - Dado um processo público
  - Quando o usuário interno inclui um documento externo público com arquivo Markdown
  - Então o documento não entra na fila de detecção
- Cenário: RF-PESQ-025.C4 Alerta nunca ligado
  - Dado que o Alerta de Dados Pessoais nunca foi ligado
  - Quando o usuário interno inclui um documento elegível
  - Então o documento não entra na fila de detecção
- Cenário: RF-PESQ-025.C5 Alerta desligado depois da primeira ativação
  - Dado que o Alerta de Dados Pessoais foi ligado e depois desligado
  - Quando o usuário interno inclui um documento elegível
  - Então o documento entra na fila de detecção

### RF-PESQ-051: Colocar na fila os documentos existentes uma única vez

Quando o Alerta de Dados Pessoais é ligado pela primeira vez, o sistema deve colocar na fila de detecção, aos poucos e uma única vez, os documentos elegíveis ao Alerta que já existiam, com a categoria de processo aberto ou de processo concluído, e pular o documento que já está na fila ou que já foi processado.

- Verificação: teste manual
- Cenário: RF-PESQ-051.C1 Primeira ativação
  - Dado um SEI com documentos elegíveis e o Alerta nunca ligado
  - Quando o administrador do módulo liga o Alerta pela primeira vez
  - Então os documentos elegíveis entram na fila nas execuções seguintes do agendamento da carga
- Cenário: RF-PESQ-051.C2 Documento que já entrou como recente
  - Dado que um documento entrou na fila como recente depois da primeira ativação
  - Quando a carga chega a esse documento
  - Então o documento continua na fila uma única vez, como recente
- Cenário: RF-PESQ-051.C3 Religar depois da carga concluída
  - Dado que a carga dos documentos existentes terminou
  - Quando o administrador do módulo desliga e liga o Alerta de novo
  - Então a carga não recomeça

### RF-PESQ-053: Manter a detecção ao mudar o nível de acesso

Quando o nível de acesso de um documento com detecção concluída, ou do processo dele, é alterado, o sistema deve manter as ocorrências e as justificativas de falso positivo do documento, e só refazer a detecção quando o conteúdo do documento mudar.

- Verificação: teste automatizado - [PesquisaIntegracaoTest](../../../../tests/unit/sei/web/modulos/pesquisa/PesquisaIntegracaoTest.php)
- Cenário: RF-PESQ-053.C1 Documento restrito que volta a público
  - Dado um documento público com alerta e uma justificativa de falso positivo
  - Quando o usuário interno altera o documento para restrito e depois para público
  - Então o alerta e a justificativa voltam a aparecer
  - E o documento não entra na fila de detecção
- Cenário: RF-PESQ-053.C2 Processo restrito que volta a público
  - Dado um processo público com um documento público com alerta
  - Quando o usuário interno altera o processo para restrito e depois para público
  - Então o alerta volta a aparecer sem nova detecção
- Cenário: RF-PESQ-053.C3 Conteúdo alterado enquanto restrito
  - Dado um documento com detecção concluída que passou a restrito
  - E o conteúdo do documento foi alterado
  - Quando o usuário interno altera o documento para público
  - Então o documento entra na fila de detecção

### RF-PESQ-054: Reaproveitar as justificativas ao refazer a detecção

Quando a detecção de um documento é refeita porque o conteúdo mudou, o sistema deve manter a justificativa de falso positivo, com o autor, a unidade e a data originais, de cada trecho que continua no documento com a mesma entidade e o mesmo texto, sem considerar a posição, as maiúsculas e os espaços.

- Verificação: teste automatizado - [MdPesqOcorrDadoPessRNTest](../../../../tests/unit/sei/web/modulos/pesquisa/rn/MdPesqOcorrDadoPessRNTest.php)
- Cenário: RF-PESQ-054.C1 Trecho mudou de posição
  - Dado um documento com um trecho justificado como falso positivo
  - Quando o usuário interno inclui um parágrafo com outro dado pessoal antes desse trecho
  - Então o trecho continua justificado
  - E o dado pessoal novo fica pendente
- Cenário: RF-PESQ-054.C2 Texto do trecho alterado
  - Dado um documento com o trecho "João" justificado como falso positivo
  - Quando o trecho passa a ser "João Souza"
  - Então o trecho fica pendente
- Cenário: RF-PESQ-054.C3 Mais repetições de um trecho todo justificado
  - Dado um documento com duas repetições de um trecho, as duas justificadas
  - Quando o documento passa a ter quatro repetições do trecho
  - Então as quatro repetições ficam justificadas
- Cenário: RF-PESQ-054.C4 Trecho justificado só em parte
  - Dado um documento com três repetições de um trecho, só a segunda justificada
  - Quando o documento passa a ter cinco repetições do trecho
  - Então só a segunda repetição fica justificada
- Cenário: RF-PESQ-054.C5 Documento salvo sem mudar o conteúdo
  - Dado um documento com detecção concluída e justificativas de falso positivo
  - Quando o usuário interno salva o documento no editor sem mudar o conteúdo
  - Então o alerta e as justificativas voltam a aparecer sem nova detecção
- Cenário: RF-PESQ-054.C6 Falha na nova detecção
  - Dado um documento com justificativas de falso positivo e o conteúdo alterado
  - Quando o serviço de anonimização falha
  - Então o alerta não aparece
  - E as justificativas são reaproveitadas na próxima detecção concluída

### RF-PESQ-026: Priorizar o documento alterado que já está na fila

Quando um documento que já está na fila de detecção é alterado, o sistema deve passá-lo para o topo da fila.

- Verificação: teste manual
- Cenário: RF-PESQ-026.C1 Documento alterado na fila
  - Dado uma fila com dez documentos, e o documento A na última posição
  - Quando o usuário interno altera o documento A
  - Então o documento A passa a ser o próximo da fila

### RF-PESQ-027: Excluir o alerta do documento cancelado

Quando um documento é cancelado, o sistema deve excluir o alerta, as ocorrências sem justificativa de falso positivo e o pedido de detecção desse documento, e manter gravadas, sem exibição no alerta, as ocorrências justificadas como falso positivo, com as justificativas, para o treinamento da inteligência artificial.

- Verificação: teste automatizado - [PesquisaIntegracaoTest](../../../../tests/unit/sei/web/modulos/pesquisa/PesquisaIntegracaoTest.php)
- Cenário: RF-PESQ-027.C1 Documento com alerta cancelado
  - Dado um documento com alerta pendente
  - Quando o usuário interno cancela o documento
  - Então o documento deixa de ter alerta
- Cenário: RF-PESQ-027.C2 Documento com falso positivo cancelado
  - Dado um documento com um trecho justificado como falso positivo e outro sem justificativa
  - Quando o usuário interno cancela o documento
  - Então o documento deixa de ter alerta
  - E o trecho justificado continua gravado com a justificativa, o usuário, a unidade e a data
  - E o trecho sem justificativa é excluído

### RF-PESQ-028: Manter o alerta ao cancelar a assinatura

Quando a assinatura de um documento com alerta é cancelada, o sistema deve manter o alerta e as justificativas de falso positivo do documento.

- Verificação: teste manual
- Cenário: RF-PESQ-028.C1 Assinatura cancelada
  - Dado um documento assinado com alerta e uma justificativa de falso positivo
  - Quando o usuário interno cancela a assinatura
  - Então o alerta e a justificativa continuam no documento

## Acompanhar na árvore do processo

### RF-PESQ-029: Indicar o documento em processamento

Enquanto um documento elegível ao Alerta aguarda ou está em detecção, o sistema deve exibir, na árvore do processo, um indicador animado no documento e no processo.

- Verificação: teste manual
- Cenário: RF-PESQ-029.C1 Documento na fila
  - Dado um documento público recém-incluído em processo público
  - Quando o usuário interno abre o processo
  - Então a árvore mostra o indicador animado no documento e no processo

### RF-PESQ-030: Atualizar o indicador sem recarregar a árvore

Quando a detecção de um documento termina com a árvore aberta, o sistema deve trocar o indicador de processamento pelo resultado da detecção, sem recarregar a árvore.

- Verificação: teste manual
- Cenário: RF-PESQ-030.C1 Detecção com dado pessoal
  - Dado um processo aberto com o indicador de processamento em um documento
  - Quando a detecção encontra dado pessoal no documento
  - Então a árvore passa a mostrar o alerta no documento e no processo
  - E a barra de comandos do documento passa a ter o alerta
- Cenário: RF-PESQ-030.C2 Detecção sem dado pessoal
  - Dado um processo aberto com o indicador de processamento em um documento
  - Quando a detecção termina sem dado pessoal
  - Então o indicador some do documento

### RF-PESQ-031: Exibir o alerta pendente

Enquanto um documento público de processo público tem ocorrência de dado pessoal sem justificativa de falso positivo, o sistema deve exibir o alerta no documento e no processo, na árvore.

- Verificação: teste manual
- Cenário: RF-PESQ-031.C1 Ocorrência pendente
  - Dado um documento com uma ocorrência de CPF sem justificativa
  - Quando o usuário interno abre o processo
  - Então a árvore mostra o alerta no documento e no processo
- Cenário: RF-PESQ-031.C2 Todas as ocorrências justificadas
  - Dado um documento com todas as ocorrências justificadas como falso positivo
  - Quando o usuário interno abre o processo
  - Então a árvore não mostra alerta no documento
- Cenário: RF-PESQ-031.C3 Documento que passou a restrito
  - Dado um documento com alerta pendente que passou a restrito
  - Quando o usuário interno abre o processo
  - Então a árvore não mostra alerta no documento

### RF-PESQ-032: Avisar no processo com link para os alertas

Enquanto o processo tem documento com alerta pendente, o sistema deve exibir no processo um aviso com link para a lista de Alertas de Dados Pessoais.

- Verificação: teste manual
- Cenário: RF-PESQ-032.C1 Aviso no processo
  - Dado um processo com um documento com alerta pendente
  - Quando o usuário interno abre o processo
  - Então o processo mostra o aviso com o link "Ver Alertas de Dados Pessoais"

## Avaliar os alertas

### RF-PESQ-033: Listar os documentos com alerta

O sistema deve listar os documentos do processo com alerta, com o número SEI, o tipo do documento, a data, a unidade e a situação com a quantidade de ocorrências pendentes, contando uma única vez o trecho com a mesma entidade e o mesmo texto que se repete no documento.

- Verificação: teste manual
- Cenário: RF-PESQ-033.C1 Lista do processo
  - Dado um processo com dois documentos com alerta, um com uma ocorrência e outro com duas
  - Quando o usuário interno abre os Alertas de Dados Pessoais
  - Então a lista mostra os dois documentos como Pendente, com 1 e 2 ocorrências
- Cenário: RF-PESQ-033.C2 Trecho repetido
  - Dado um documento com 96 repetições do mesmo endereço e 96 do mesmo telefone, todas pendentes
  - Quando o usuário interno abre os Alertas de Dados Pessoais
  - Então a lista mostra o documento como Pendente, com 2 ocorrências

### RF-PESQ-034: Justificar trecho como falso positivo

Quando o usuário interno marca um ou mais trechos de um documento como falso positivo e informa a justificativa, o sistema deve registrar a justificativa em todas as repetições de cada trecho marcado no documento. O trecho com a mesma entidade e o mesmo texto, sem diferenciar maiúsculas e espaços, aparece uma única vez na lista do documento.

- Verificação: teste automatizado - [MdPesqJustFalsoPosRNTest](../../../../tests/unit/sei/web/modulos/pesquisa/rn/MdPesqJustFalsoPosRNTest.php)
- Cenário: RF-PESQ-034.C1 Dois trechos com uma justificativa
  - Dado um documento com três ocorrências pendentes
  - Quando o usuário interno marca duas ocorrências como falso positivo e informa a justificativa
  - Então as duas ocorrências ficam justificadas
  - E o documento continua com uma ocorrência pendente
- Cenário: RF-PESQ-034.C2 Sem justificativa
  - Dado um documento com ocorrência pendente
  - Quando o usuário interno marca a ocorrência como falso positivo sem informar a justificativa
  - Então o sistema pede a justificativa
  - E a ocorrência continua pendente
- Cenário: RF-PESQ-034.C3 Trecho repetido
  - Dado um documento com 96 repetições do mesmo endereço, todas pendentes
  - Quando o usuário interno marca a única linha do endereço e informa a justificativa
  - Então as 96 repetições ficam justificadas
- Cenário: RF-PESQ-034.C4 Trecho com só parte das repetições justificada
  - Dado um documento com 96 repetições do mesmo endereço, só 2 justificadas
  - Quando o usuário interno abre a lista, que mostra a linha do endereço marcada com a justificativa existente, e salva sem mudar o texto
  - Então as 94 repetições pendentes recebem a mesma justificativa
  - E as 2 já justificadas mantêm o texto, o autor, a unidade e a data originais

### RF-PESQ-035: Remover a marcação de falso positivo

Quando o usuário interno remove a marcação de falso positivo de um trecho, o sistema deve voltar todas as repetições do trecho no documento para pendente.

- Verificação: teste automatizado - [MdPesqJustFalsoPosRNTest](../../../../tests/unit/sei/web/modulos/pesquisa/rn/MdPesqJustFalsoPosRNTest.php)
- Cenário: RF-PESQ-035.C1 Marcação removida
  - Dado um trecho justificado como falso positivo
  - Quando o usuário interno remove a marcação de falso positivo
  - Então o trecho volta a ser uma ocorrência pendente
  - E o documento volta a ter alerta
