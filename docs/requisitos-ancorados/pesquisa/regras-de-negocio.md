# Regras de negócio: Pesquisa Pública (PESQ)

Regras do módulo, agrupadas por assunto.

## Elegibilidade de documento

### RN-PESQ-001: Documento elegível ao Alerta de Dados Pessoais

O documento é elegível ao Alerta de Dados Pessoais quando tem nível de acesso público, está em processo com nível de acesso público, não está cancelado e, se for documento externo, tem arquivo que o Gerar PDF do SEI consegue gerar.

### RN-PESQ-002: Documento elegível ao Gerar PDF Tarjado

O documento é elegível ao Gerar PDF Tarjado quando o Gerar PDF do SEI consegue gerá-lo, não está cancelado e tem nível de acesso público ou restrito, ou tem nível de acesso sigiloso em processo também sigiloso. O documento interno não depende de assinatura: sem ela, entra quando é da unidade atual ou quando a unidade atual tem acesso a ele, como no bloco de assinatura disponibilizado para ela. O formulário automático entra sempre.

### RN-PESQ-009: Conteúdo usado no Gerar PDF Tarjado

O Gerar PDF Tarjado atua sobre o conteúdo do próprio documento: o arquivo, no documento externo, e o texto, nos demais. No e-mail enviado pelo SEI, o conteúdo é a mensagem, e os anexos do e-mail ficam de fora.

## Ativação

### RN-PESQ-003: Funcionalidade ligada na Parametrização

O Alerta de Dados Pessoais e o Gerar PDF Tarjado funcionam só quando estão ligados na Parametrização do módulo, cada um de forma independente, e os dois nascem desligados na instalação. Desligar o Alerta de Dados Pessoais esconde os alertas e interrompe o processamento da fila de detecção, sem impedir a entrada de documentos na fila.

### RN-PESQ-008: Fila de detecção alimentada a partir da primeira ativação

A fila de detecção de dados pessoais passa a receber documentos na primeira vez em que o Alerta de Dados Pessoais é ligado. Nessa ativação, os documentos públicos que já existiam entram na fila uma única vez. Daí em diante, enquanto o módulo estiver instalado, a fila recebe os documentos incluídos e alterados, com o Alerta ligado ou desligado.

### RN-PESQ-004: Entidade com detecção ativada

Só a entidade de dado pessoal com a detecção ativada na Legenda de Cores é procurada pelo Alerta de Dados Pessoais e oferecida no Gerar PDF Tarjado.

## Falso positivo

### RN-PESQ-005: Falso positivo preserva a ocorrência

Marcar um trecho como falso positivo registra a justificativa e mantém a ocorrência do dado pessoal, e a marcação de falso positivo pode ser removida a qualquer momento.

### RN-PESQ-006: Falso positivo do Alerta vale no Gerar PDF Tarjado

O trecho de um documento justificado como falso positivo no Alerta de Dados Pessoais deixa de receber marcação automática da mesma entidade no Gerar PDF Tarjado desse documento.

### RN-PESQ-007: Falso positivo padrão

O trecho de dado pessoal que contém um valor cadastrado como falso positivo padrão é desconsiderado no Alerta de Dados Pessoais e na marcação automática do Gerar PDF Tarjado, e os asteriscos nas pontas do valor cadastrado ficam fora da comparação.
