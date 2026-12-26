# Pesquisa Pública (sigla PESQ)

O módulo publica processos e documentos públicos do SEI para consulta pelo cidadão e ajuda o usuário interno a proteger dado pessoal: o Alerta de Dados Pessoais aponta possível dado pessoal em documento público, e o Gerar PDF Tarjado entrega uma cópia do documento com os trechos escolhidos ocultos.

Esta documentação cobre, por enquanto, o Alerta de Dados Pessoais, o Gerar PDF Tarjado e a parametrização deles. A consulta pública de processos ainda não está documentada aqui.

- Requisitos técnicos: [requisitos-tecnicos.md](requisitos-tecnicos.md)
- Dicionário de dados: [docs/dicionario_dados/pesquisa/](../../dicionario_dados/pesquisa/)
- Instalação e operação: [README do módulo](../../../fontes/sei/src/main/php/sei/web/modulos/pesquisa/README.md)
- Como manter esta documentação: [docs/requisitos-ancorados/README.md](../README.md)

## Regras de negócio

O texto de cada regra está em [regras-de-negocio.md](regras-de-negocio.md).

- Elegibilidade de documento
  - RN-PESQ-001: Documento elegível ao Alerta de Dados Pessoais
  - RN-PESQ-002: Documento elegível ao Gerar PDF Tarjado
  - RN-PESQ-009: Conteúdo usado no Gerar PDF Tarjado
- Ativação
  - RN-PESQ-003: Funcionalidade ligada na Parametrização
  - RN-PESQ-004: Entidade com detecção ativada
- Falso positivo
  - RN-PESQ-005: Falso positivo preserva a ocorrência
  - RN-PESQ-006: Falso positivo do Alerta vale no Gerar PDF Tarjado
  - RN-PESQ-007: Falso positivo padrão

## Requisitos funcionais

- [Gerar PDF Tarjado](requisitos-funcionais/gerar-pdf-tarjado.md): ação no documento e no processo, escolha das entidades e dos textos personalizados, revisão das marcações na prévia com zoom, busca e navegação por página, e geração do PDF tarjado como download.
- [Alerta de Dados Pessoais](requisitos-funcionais/alerta-de-dados-pessoais.md): entrada do documento na fila, indicador de processamento e alerta na árvore do processo, lista dos documentos com alerta e justificativa de falso positivo.
- [Fila de detecção de dados pessoais](requisitos-funcionais/fila-de-deteccao-de-dados-pessoais.md): ordem de atendimento das categorias, parâmetro SitProcesso do agendamento e tratamento das falhas do serviço de anonimização.
- [Parametrização do Alerta de Dados Pessoais e do PDF Tarjado](requisitos-funcionais/parametrizacao-do-alerta-e-do-pdf-tarjado.md): validação da URL do serviço de anonimização, legenda das entidades e cadastro do falso positivo padrão.

## Glossário

| Termo | Definição |
|---|---|
| Usuário interno | Usuário do SEI que trabalha no processo pela unidade em que está. |
| Administrador do módulo | Usuário interno com acesso a Administração > Pesquisa Pública. |
| Serviço de anonimização | Serviço externo ao SEI que procura dado pessoal em texto ou PDF, gera as imagens da prévia e remove o conteúdo sob as tarjas. |
| Entidade | Tipo de dado pessoal que o serviço de anonimização reconhece, como CPF, telefone ou endereço. |
| Legenda de Cores | Lista de entidades da Parametrização, com a cor, a legenda e a ativação da detecção de cada uma. |
| Entidade com detecção ativada | Entidade ligada na Legenda de Cores, conforme a RN-PESQ-004. |
| Ocorrência | Trecho de um documento que o serviço de anonimização apontou como uma entidade. |
| Alerta de Dados Pessoais | Aviso, na árvore do processo, de que um documento tem ocorrência sem justificativa de falso positivo. |
| Alerta pendente | Situação do documento com pelo menos uma ocorrência sem justificativa de falso positivo. |
| Documento elegível ao Alerta | Documento que cumpre as condições da RN-PESQ-001. |
| Documento elegível ao Gerar PDF Tarjado | Documento que cumpre as condições da RN-PESQ-002. |
| Falso positivo | Ocorrência que o usuário interno avaliou como não sendo dado pessoal e justificou, conforme a RN-PESQ-005. |
| Falso positivo padrão | Valor cadastrado pelo administrador do módulo cujo trecho é desconsiderado nas duas funcionalidades, conforme a RN-PESQ-007. |
| Fila de detecção | Lista de documentos que aguardam a detecção do Alerta de Dados Pessoais pelo agendamento. |
| Categoria da fila | Origem do documento na fila: recente (incluído ou alterado), de processo aberto ou de processo concluído, as duas últimas vindas da carga dos documentos existentes na primeira ativação do Alerta. |
| Prévia | Tela do Gerar PDF Tarjado que mostra as páginas como imagem, com as marcações por cima, para revisão antes da geração. |
| Marcação automática | Marcação da prévia criada a partir de uma ocorrência de entidade mantida no filtro. |
| Marcação manual | Marcação da prévia criada pelo usuário interno por texto personalizado, seleção de texto, retângulo ou busca. |
| Marcação final | Marcação que continua na prévia no momento da geração e vira tarja no PDF. |
| PDF tarjado | PDF entregue pelo Gerar PDF Tarjado, com o conteúdo sob cada marcação final removido e coberto por área preta. |
| Gerar PDF do SEI | Funcionalidade do SEI que gera o PDF de um documento ou do processo; define quais documentos podem virar PDF. |
