# Gerar PDF Tarjado

O usuário interno gera, a partir de um documento ou de documentos selecionados do processo, um PDF em que os trechos com dado pessoal ficam ocultos por tarjas pretas, depois de revisar as marcações em uma prévia.

Fora do escopo: detecção e julgamento de falso positivo do Alerta de Dados Pessoais (alerta-de-dados-pessoais.md); ligar a funcionalidade, Legenda de Cores e falso positivo padrão (parametrizacao-do-alerta-e-do-pdf-tarjado.md); registro da operação e remoção efetiva do conteúdo (requisitos-tecnicos.md).

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

## Acionar

### RF-PESQ-001: Exibir a ação Gerar PDF Tarjado no documento

Onde o Gerar PDF Tarjado estiver ligado, o sistema deve exibir a ação Gerar PDF Tarjado no documento elegível ao Gerar PDF Tarjado.

- Verificação: teste manual
- Cenário: RF-PESQ-001.C1 Documento restrito elegível
  - Dado que o Gerar PDF Tarjado está ligado
  - E um documento restrito, assinado, que o Gerar PDF do SEI consegue gerar
  - Quando o usuário interno com permissão abre o documento
  - Então a ação Gerar PDF Tarjado está disponível
- Cenário: RF-PESQ-001.C2 Documento externo que o SEI não gera em PDF
  - Dado um documento externo com arquivo de vídeo
  - Quando o usuário interno abre o documento
  - Então a ação Gerar PDF Tarjado não está disponível
- Cenário: RF-PESQ-001.C3 Documento cancelado
  - Dado um documento cancelado
  - Quando o usuário interno abre o documento
  - Então a ação Gerar PDF Tarjado não está disponível
- Cenário: RF-PESQ-001.C4 Sigiloso fora de processo sigiloso
  - Dado um documento sigiloso em processo público
  - Quando o usuário interno abre o documento
  - Então a ação Gerar PDF Tarjado não está disponível
- Cenário: RF-PESQ-001.C5 Funcionalidade desligada
  - Dado que o Gerar PDF Tarjado está desligado na Parametrização
  - Quando o usuário interno abre um documento elegível
  - Então a ação Gerar PDF Tarjado não está disponível
- Cenário: RF-PESQ-001.C6 Usuário sem permissão
  - Dado um usuário interno sem a permissão do Gerar PDF Tarjado
  - Quando ele abre um documento elegível
  - Então a ação Gerar PDF Tarjado não está disponível
- Cenário: RF-PESQ-001.C7 Minuta de outra unidade em bloco de assinatura
  - Dado um documento interno sem assinatura, gerado por outra unidade
  - E um bloco de assinatura com o documento, disponibilizado para a unidade atual
  - Quando o usuário interno com permissão abre o documento
  - Então a ação Gerar PDF Tarjado está disponível
- Cenário: RF-PESQ-001.C8 Minuta de outra unidade sem acesso
  - Dado um documento interno sem assinatura, gerado por outra unidade
  - E a unidade atual sem acesso ao documento
  - Quando o usuário interno abre o processo
  - Então a ação Gerar PDF Tarjado não está disponível no documento

### RF-PESQ-002: Selecionar documentos do processo

Quando o usuário interno aciona o Gerar PDF Tarjado no processo, o sistema deve oferecer a seleção de documentos do Gerar PDF do SEI limitada aos documentos elegíveis ao Gerar PDF Tarjado.

- Verificação: teste manual
- Cenário: RF-PESQ-002.C1 Documentos público e restrito
  - Dado um processo público com um documento público e um documento restrito, os dois elegíveis
  - Quando o usuário interno aciona o Gerar PDF Tarjado no processo
  - Então os dois documentos estão disponíveis para seleção
- Cenário: RF-PESQ-002.C2 Documento não elegível
  - Dado um processo com um documento cancelado
  - Quando o usuário interno aciona o Gerar PDF Tarjado no processo
  - Então o documento cancelado não está disponível para seleção

## Configurar

### RF-PESQ-003: Escolher as entidades marcadas automaticamente

Quando o usuário interno aciona o Gerar PDF Tarjado, o sistema deve apresentar uma opção por entidade com detecção ativada, cada uma inicialmente marcada.

- Verificação: teste manual
- Cenário: RF-PESQ-003.C1 Entidades oferecidas
  - Dado que CPF e Telefone estão com a detecção ativada e Passaporte está com a detecção desativada na Legenda de Cores
  - Quando o usuário interno aciona o Gerar PDF Tarjado
  - Então CPF e Telefone aparecem marcados
  - E Passaporte não aparece

### RF-PESQ-004: Marcar automaticamente só as entidades mantidas

Quando o usuário interno prossegue para a prévia, o sistema deve criar marcação automática somente para as ocorrências das entidades mantidas marcadas.

- Verificação: teste manual
- Cenário: RF-PESQ-004.C1 Entidade desmarcada
  - Dado um documento com um CPF e um telefone
  - Quando o usuário interno desmarca Telefone e prossegue
  - Então a prévia traz marcação automática no CPF
  - E o telefone fica sem marcação

### RF-PESQ-005: Marcar textos personalizados

Quando o usuário interno informa textos personalizados, um por linha, o sistema deve criar uma marcação manual em cada ocorrência de cada texto no conteúdo do documento.

- Verificação: teste manual
- Cenário: RF-PESQ-005.C1 Texto encontrado
  - Dado um documento que cita duas vezes o nome "João da Silva"
  - Quando o usuário interno informa "João da Silva" e prossegue
  - Então a prévia traz duas marcações manuais sobre o nome
- Cenário: RF-PESQ-005.C2 Texto não encontrado
  - Dado um documento que não contém o texto informado
  - Quando o usuário interno prossegue
  - Então a prévia abre sem marcação para esse texto

### RF-PESQ-006: Prosseguir sem marcação preliminar

Quando o usuário interno prossegue sem entidade marcada e sem texto personalizado, o sistema deve abrir a prévia sem marcação preliminar.

- Verificação: teste manual
- Cenário: RF-PESQ-006.C1 Só marcação manual
  - Dado que o usuário interno desmarcou todas as entidades e não informou texto
  - Quando ele prossegue
  - Então a prévia abre sem marcação
  - E ele consegue criar marcações manuais

## Revisar na prévia

### RF-PESQ-007: Exibir a prévia com as marcações preliminares

O sistema deve exibir cada página do conteúdo como imagem, com as marcações preliminares sobre os trechos e o conteúdo ainda visível.

- Verificação: teste manual
- Cenário: RF-PESQ-007.C1 Prévia sem ocultação
  - Dado um documento com um CPF detectado
  - Quando a prévia abre
  - Então o CPF aparece com a marcação por cima
  - E o texto do CPF continua legível

### RF-PESQ-008: Identificar a origem da marcação

O sistema deve exibir em cada marcação a legenda da entidade detectada, na cor da Legenda de Cores, ou o texto "Marcação manual".

- Verificação: teste manual
- Cenário: RF-PESQ-008.C1 Marcação automática e manual
  - Dado uma prévia com um telefone detectado e um retângulo desenhado pelo usuário interno
  - Quando o usuário interno observa as marcações
  - Então o telefone traz a legenda da entidade na cor configurada
  - E o retângulo traz "Marcação manual"

### RF-PESQ-009: Remover marcação

Quando o usuário interno remove uma marcação na prévia, o sistema deve retirar essa marcação do conjunto que será tarjado.

- Verificação: teste manual
- Cenário: RF-PESQ-009.C1 Marcação removida
  - Dado uma prévia com uma marcação automática
  - Quando o usuário interno remove a marcação e gera o PDF
  - Então o trecho aparece sem tarja no PDF

### RF-PESQ-010: Marcar trecho por seleção de texto

Quando o usuário interno seleciona um trecho de texto na prévia, o sistema deve criar uma marcação manual que cobre as palavras selecionadas.

- Verificação: teste manual
- Cenário: RF-PESQ-010.C1 Seleção de texto
  - Dado uma prévia de documento com texto
  - Quando o usuário interno seleciona um endereço
  - Então surge uma marcação manual sobre o endereço

### RF-PESQ-011: Marcar região por retângulo

Quando o usuário interno desenha um retângulo na prévia, o sistema deve criar uma marcação manual na região desenhada.

- Verificação: teste manual
- Cenário: RF-PESQ-011.C1 Assinatura digitalizada
  - Dado uma prévia com uma assinatura em imagem
  - Quando o usuário interno desenha um retângulo sobre a assinatura
  - Então surge uma marcação manual sobre a assinatura

### RF-PESQ-012: Marcar automaticamente documento público do processo só com alerta pendente

Enquanto a prévia reúne documentos do processo, o sistema deve criar marcação automática em documento público somente quando ele tem alerta de dados pessoais pendente.

- Verificação: teste manual
- Cenário: RF-PESQ-012.C1 Público com alerta pendente e restrito
  - Dado um processo com um documento público com alerta pendente, um documento público sem alerta e um documento restrito com CPF
  - Quando o usuário interno gera a prévia com os três documentos
  - Então o documento público com alerta e o documento restrito recebem marcação automática
  - E o documento público sem alerta fica sem marcação automática

### RF-PESQ-013: Ampliar e reduzir a prévia

O sistema deve oferecer botões de aumentar e diminuir o zoom da prévia, com a porcentagem atual visível.

- Verificação: teste manual
- Cenário: RF-PESQ-013.C1 Zoom por botões
  - Dado uma prévia aberta em 100%
  - Quando o usuário interno aumenta o zoom
  - Então as páginas e as marcações ficam maiores, na mesma posição relativa
  - E a porcentagem mostra o novo valor

### RF-PESQ-014: Restaurar o zoom

Quando o usuário interno pede para restaurar o zoom, o sistema deve voltar a prévia para 100%.

- Verificação: teste manual
- Cenário: RF-PESQ-014.C1 Restaurar
  - Dado uma prévia em 150%
  - Quando o usuário interno restaura o zoom
  - Então a prévia volta para 100%

### RF-PESQ-015: Ajustar a prévia à largura

Quando o usuário interno pede para ajustar à largura, o sistema deve escolher o zoom em que a página mais larga ocupa a largura da área da prévia.

- Verificação: teste manual
- Cenário: RF-PESQ-015.C1 Ajustar à largura
  - Dado uma prévia em 50%
  - Quando o usuário interno ajusta à largura
  - Então a página ocupa a largura da área sem rolagem horizontal

### RF-PESQ-016: Localizar texto na prévia

Quando o usuário interno procura um texto na prévia, o sistema deve destacar cada ocorrência do texto, sem diferenciar maiúsculas, minúsculas e acentos.

- Verificação: teste manual
- Cenário: RF-PESQ-016.C1 Texto com várias palavras e acento
  - Dado uma prévia que contém "Rua dos Exemplos" em duas páginas
  - Quando o usuário interno procura "rua dos exemplos"
  - Então as duas ocorrências ficam destacadas
  - E a prévia mostra a primeira ocorrência
- Cenário: RF-PESQ-016.C2 Texto ausente
  - Dado uma prévia que não contém o texto procurado
  - Quando o usuário interno procura o texto
  - Então o sistema informa que não há resultado

### RF-PESQ-017: Ir de um resultado da busca a outro

Quando o usuário interno pede o resultado seguinte ou o anterior da busca, o sistema deve mostrar na prévia o resultado pedido, em ciclo.

- Verificação: teste manual
- Cenário: RF-PESQ-017.C1 Resultado seguinte em outra página
  - Dado uma busca com dois resultados, o segundo na página 5
  - Quando o usuário interno pede o resultado seguinte
  - Então a prévia mostra a página 5 com o segundo resultado em destaque
- Cenário: RF-PESQ-017.C2 Depois do último
  - Dado que a prévia mostra o último resultado
  - Quando o usuário interno pede o resultado seguinte
  - Então a prévia volta ao primeiro resultado

### RF-PESQ-018: Tarjar todos os resultados da busca

Quando o usuário interno pede para tarjar todos os resultados da busca, o sistema deve criar uma marcação manual em cada resultado que ainda não tem marcação no mesmo lugar.

- Verificação: teste manual
- Cenário: RF-PESQ-018.C1 Tarjar todas
  - Dado uma busca com três resultados, um deles já marcado
  - Quando o usuário interno pede para tarjar todos
  - Então os dois resultados sem marcação recebem marcação manual
  - E o resultado já marcado continua com uma marcação só

### RF-PESQ-019: Navegar pelas páginas da prévia

O sistema deve permitir ir para a primeira página, a anterior, a próxima, a última e uma página escolhida da prévia.

- Verificação: teste manual
- Cenário: RF-PESQ-019.C1 Ir para a última página
  - Dado uma prévia com 14 páginas aberta na primeira
  - Quando o usuário interno vai para a última página
  - Então a prévia mostra a página 14

## Gerar

### RF-PESQ-020: Gerar o PDF tarjado com as marcações revisadas

Quando o usuário interno pede o PDF tarjado, o sistema deve tarjar as marcações mantidas e acrescentadas na prévia.

- Verificação: teste manual; caso indesejado em RF-PESQ-009, RF-PESQ-021 e RF-PESQ-022
- Cenário: RF-PESQ-020.C1 Marcação mantida e acrescentada
  - Dado uma prévia com uma marcação automática mantida e uma marcação manual acrescentada
  - Quando o usuário interno pede o PDF tarjado
  - Então os dois trechos aparecem com tarja preta no PDF

### RF-PESQ-021: Recusar a geração sem marcação

Se o usuário interno pede o PDF tarjado sem nenhuma marcação na prévia, então o sistema deve recusar a geração com o pedido de ao menos uma marcação.

- Verificação: teste manual
- Cenário: RF-PESQ-021.C1 Sem marcação
  - Dado uma prévia em que o usuário interno removeu todas as marcações
  - Quando ele pede o PDF tarjado
  - Então o sistema recusa e pede ao menos uma marcação

### RF-PESQ-022: Recusar a geração sobre conteúdo desatualizado

Se o conteúdo do documento mudou depois que a prévia foi aberta, então o sistema deve recusar a geração com o pedido de refazer a revisão.

- Verificação: teste manual
- Cenário: RF-PESQ-022.C1 Documento alterado durante a revisão
  - Dado uma prévia aberta de um documento
  - E o documento foi alterado em outra janela
  - Quando o usuário interno pede o PDF tarjado
  - Então o sistema recusa e pede para refazer a revisão

### RF-PESQ-023: Entregar o PDF tarjado como download

Quando a geração conclui, o sistema deve entregar o PDF tarjado somente como download.

- Verificação: teste manual
- Cenário: RF-PESQ-023.C1 Download
  - Dado uma prévia com marcações
  - Quando o usuário interno pede o PDF tarjado
  - Então o navegador baixa o PDF
  - E o processo continua sem documento novo
  - E a prévia continua aberta

### RF-PESQ-024: Informar a falha do serviço de anonimização na geração

Se o serviço de anonimização falha durante a prévia ou a geração, então o sistema deve exibir a mensagem de erro na própria operação. Na prévia, a mensagem é fixa, sem trilha de processamento, servidor, porta, caminho de arquivo nem request_id, que ficam em Infra > Log.

- Verificação: teste automatizado - [MdPesqAnonimizadorINTTest](../../../../tests/unit/sei/web/modulos/pesquisa/int/MdPesqAnonimizadorINTTest.php)
- Cenário: RF-PESQ-024.C1 Serviço fora do ar
  - Dado que o serviço de anonimização está fora do ar
  - Quando o usuário interno pede o PDF tarjado
  - Então o sistema exibe a mensagem de erro
  - E o restante do SEI continua funcionando
- Cenário: RF-PESQ-024.C2 Erro sem detalhe técnico na prévia
  - Dado que o serviço de anonimização está fora do ar
  - Quando o usuário interno abre a prévia
  - Então o sistema informa que o serviço está indisponível
  - E a trilha de processamento, o endereço do serviço e o request_id aparecem só em Infra > Log
