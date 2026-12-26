# Parametrização do Alerta de Dados Pessoais e do PDF Tarjado

O administrador do módulo liga e desliga o Alerta de Dados Pessoais e o Gerar PDF Tarjado, informa o serviço de anonimização, define a cor, a legenda e a detecção de cada entidade e cadastra os valores de falso positivo padrão.

Fora do escopo: uso das funcionalidades pelo usuário interno (alerta-de-dados-pessoais.md e gerar-pdf-tarjado.md); comunicação com o serviço de anonimização (requisitos-tecnicos.md).

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

## Serviço de anonimização

### RF-PESQ-045: Validar a URL do serviço de anonimização

Quando o administrador do módulo pede a validação da URL do serviço de anonimização, o sistema deve consultar o serviço nessa URL e exibir o resultado no topo da página.

- Verificação: teste manual
- Cenário: RF-PESQ-045.C1 Serviço disponível
  - Dado uma URL HTTPS de serviço de anonimização no ar
  - Quando o administrador do módulo valida a URL
  - Então o topo da página mostra "Serviço de Anonimização disponível."
- Cenário: RF-PESQ-045.C2 Serviço fora do ar
  - Dado uma URL de serviço de anonimização fora do ar
  - Quando o administrador do módulo valida a URL
  - Então o topo da página mostra a falha de comunicação

### RF-PESQ-046: Exigir a URL validada para salvar

Enquanto o Alerta de Dados Pessoais ou o Gerar PDF Tarjado está ligado, quando o administrador do módulo salva a Parametrização, o sistema deve exigir que a URL do serviço de anonimização tenha sido validada com sucesso.

- Verificação: teste manual
- Cenário: RF-PESQ-046.C1 URL alterada sem validar
  - Dado que o Gerar PDF Tarjado está ligado
  - Quando o administrador do módulo altera a URL e salva sem validar
  - Então o sistema avisa "A URL do Serviço de Anonimização foi alterada. Clique em Validar antes de salvar."
- Cenário: RF-PESQ-046.C2 URL validada sem sucesso
  - Dado que o Alerta de Dados Pessoais está ligado
  - E a validação da URL informada falhou
  - Quando o administrador do módulo salva
  - Então o sistema avisa "A URL inserida não é válida."
- Cenário: RF-PESQ-046.C3 URL validada com sucesso
  - Dado que o Alerta de Dados Pessoais está ligado
  - E a validação da URL informada teve sucesso
  - Quando o administrador do módulo salva
  - Então a Parametrização é salva

### RF-PESQ-047: Guardar a URL com as duas funcionalidades desligadas

Enquanto o Alerta de Dados Pessoais e o Gerar PDF Tarjado estão desligados, quando o administrador do módulo salva a Parametrização, o sistema deve guardar a URL e o tempo limite do serviço de anonimização sem exigir a validação.

- Verificação: teste manual
- Cenário: RF-PESQ-047.C1 Funcionalidades desligadas
  - Dado que as duas funcionalidades estão desligadas
  - Quando o administrador do módulo altera a URL e salva sem validar
  - Então a Parametrização é salva com a URL nova

## Primeira ativação do Alerta

### RF-PESQ-050: Aceitar o aviso da primeira ativação do Alerta

Enquanto o Alerta de Dados Pessoais nunca foi ligado, quando o administrador do módulo salva a Parametrização com o Alerta ligado, o sistema deve abrir, em janela modal, o Aviso de Ativação do Alerta de Dados Pessoais. O aviso informa que o agendamento da carga dos protocolos legados de documentos públicos em processos públicos na tabela de controle da fila (MdPesqFilaDadoPessRN::popularFila) será ativado automaticamente, a quantidade de documentos da carga e o tempo aproximado da carga pelo ritmo desse agendamento, e que, em paralelo, o agendamento da detecção de dados pessoais junto ao Serviço de Anonimização (MdPesqFilaDadoPessRN::processarFila) processa os documentos à medida que entram na fila, o que pode levar dias, em segundo plano. O aviso abre antes do cálculo da previsão da carga e exibe o indicador de carregamento do SEI, com o texto "Calculando a previsão", até a previsão ficar pronta. Se o cálculo falhar, o aviso informa que não foi possível calcular a previsão e o aceite continua disponível. O botão Salvar do aviso só fica disponível com a opção Aceito marcada e, ao ser acionado, salva a Parametrização. O aceite existe só na tela e não é registrado.

- Verificação: teste manual
- Cenário: RF-PESQ-050.C1 Aviso aceito
  - Dado que o Alerta nunca foi ligado
  - Quando o administrador do módulo liga o Alerta, salva, marca Aceito e clica em Salvar no aviso
  - Então a Parametrização é salva e a carga dos documentos existentes começa
- Cenário: RF-PESQ-050.C2 Aviso fechado sem aceite
  - Dado que o Alerta nunca foi ligado
  - Quando o administrador do módulo liga o Alerta, salva e fecha o aviso sem marcar Aceito
  - Então a Parametrização não é salva
- Cenário: RF-PESQ-050.C3 Ativação seguinte
  - Dado que o Alerta já foi ligado alguma vez
  - Quando o administrador do módulo liga o Alerta e salva
  - Então a Parametrização é salva sem abrir o aviso
- Cenário: RF-PESQ-050.C4 Estimativa da carga
  - Dado que o Alerta nunca foi ligado e existem 190.176 documentos públicos
  - Quando o administrador do módulo liga o Alerta e salva
  - Então o aviso informa que a carga abrange 190.176 documentos e deve durar cerca de 50 minutos
- Cenário: RF-PESQ-050.C5 Previsão em cálculo
  - Dado que o Alerta nunca foi ligado e a contagem dos documentos públicos demora
  - Quando o administrador do módulo liga o Alerta e salva
  - Então o aviso abre com o indicador de carregamento do SEI e o texto "Calculando a previsão" até a previsão aparecer
- Cenário: RF-PESQ-050.C6 Falha no cálculo da previsão
  - Dado que o Alerta nunca foi ligado e o cálculo da previsão falha
  - Quando o administrador do módulo liga o Alerta e salva
  - Então o aviso informa que não foi possível calcular a previsão da carga e permite marcar Aceito e salvar

## Legenda de Cores

### RF-PESQ-048: Exibir a legenda da entidade

O sistema deve exibir cada entidade, no Alerta de Dados Pessoais e no Gerar PDF Tarjado, com a legenda cadastrada na Legenda de Cores ou, sem legenda cadastrada, com o código da entidade.

- Verificação: teste manual
- Cenário: RF-PESQ-048.C1 Legenda cadastrada
  - Dado que a entidade TELEFONE tem a legenda "Número de Telefone"
  - Quando o usuário interno abre a prévia de um documento com telefone
  - Então a marcação mostra "Número de Telefone"
- Cenário: RF-PESQ-048.C2 Legenda vazia
  - Dado que a entidade CPF está sem legenda
  - Quando o usuário interno abre a prévia de um documento com CPF
  - Então a marcação mostra "CPF"

## Falso positivo padrão

### RF-PESQ-049: Cadastrar o falso positivo padrão

Quando o administrador do módulo cadastra um falso positivo padrão, o sistema deve aceitar o valor que tem ao menos 4 caracteres sem contar os asteriscos das pontas e que ainda não está cadastrado.

- Verificação: teste manual
- Cenário: RF-PESQ-049.C1 Valor com asteriscos
  - Dado a lista de falso positivo padrão sem o valor "@anatel.gov.br"
  - Quando o administrador do módulo cadastra "*@anatel.gov.br*"
  - Então o valor é aceito
- Cenário: RF-PESQ-049.C2 Valor curto
  - Dado a lista de falso positivo padrão
  - Quando o administrador do módulo cadastra "*abc*"
  - Então o sistema recusa o valor pelo tamanho
- Cenário: RF-PESQ-049.C3 Valor repetido sem os asteriscos
  - Dado que "@anatel.gov.br" já está cadastrado
  - Quando o administrador do módulo cadastra "*@anatel.gov.br*"
  - Então o sistema recusa o valor repetido
- Cenário: RF-PESQ-049.C4 Valor só com asteriscos
  - Dado a lista de falso positivo padrão
  - Quando o administrador do módulo cadastra "****"
  - Então o sistema recusa o valor
