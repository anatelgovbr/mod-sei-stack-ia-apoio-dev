![Logotipo do SEI](imagens_manual-sei-apoio-plano-trabalho/logo-sei.svg)

# Manual de Administração do módulo Apoio a Plano de Trabalho

Público: Administradores do SEI que configuram documentos modelo para itens de etapa de planos de trabalho.

Apoio a Plano de Trabalho (APT) 1.0.0.

## Sumário

- [Finalidade administrativa](#finalidade-administrativa)
    - [Termos usados neste manual](#termos-usados-neste-manual)
- [Antes de começar](#antes-de-começar)
    - [Quem pode realizar cada tarefa](#quem-pode-realizar-cada-tarefa)
    - [Como escolher o documento modelo](#como-escolher-o-documento-modelo)
- [Como abrir a tela Apoio a Plano de Trabalho](#como-abrir-a-tela-apoio-a-plano-de-trabalho)
- [Como consultar as etapas e os itens de um plano](#como-consultar-as-etapas-e-os-itens-de-um-plano)
- [Como associar um documento modelo a um item de etapa](#como-associar-um-documento-modelo-a-um-item-de-etapa)
    - [Campos da janela de associação](#campos-da-janela-de-associação)
- [Como trocar o documento modelo de um item](#como-trocar-o-documento-modelo-de-um-item)
- [Como excluir a associação de um item](#como-excluir-a-associação-de-um-item)
- [Funcionamento prático para usuários](#funcionamento-prático-para-usuários)
- [Mensagens ao associar ou trocar o documento modelo](#mensagens-ao-associar-ou-trocar-o-documento-modelo)
    - [Mensagens ao salvar a associação](#mensagens-ao-salvar-a-associação)
    - [Mensagens de acesso negado](#mensagens-de-acesso-negado)

## Finalidade administrativa

O módulo Apoio a Plano de Trabalho (APT) permite ao Administrador associar um documento modelo a cada item de etapa de um plano de trabalho. Em um processo com plano de trabalho associado, o módulo só aplica o modelo quando o usuário inclui um documento de editor interno pelo item que tem **Protocolo Modelo** configurado.

O usuário inclui o documento pelo item do plano de trabalho e não precisa escolher o modelo. A seção [Funcionamento prático para usuários](#funcionamento-prático-para-usuários) resume esse cenário.

### Termos usados neste manual

| Termo | Significado |
|---|---|
| Plano de trabalho | Estrutura do SEI que organiza o trabalho de um processo em etapas e itens. |
| Etapa | Parte de um plano de trabalho. Cada etapa reúne itens. |
| Item de etapa | Parte de uma etapa. O plano pode prever, para cada item, os tipos de documento que o usuário inclui no processo a partir dele. |
| Documento de editor interno | Documento escrito no editor do SEI. Documento externo não é de editor interno. |
| Documento modelo | Documento de editor interno já existente no SEI que fornece o conteúdo principal para os documentos de editor interno gerados a partir do item associado. |
| Associação | Ligação entre um item de etapa e um documento modelo. Cada item tem no máximo uma associação. |
| Protocolo | Número que identifica o documento no SEI. |

## Antes de começar

### Quem pode realizar cada tarefa

O SEI verifica as permissões na unidade atual. A visibilidade dos ícones depende das permissões do módulo. A tabela também indica as permissões do SEI que cada tarefa exige, pelos nomes que o gestor de perfis vê no SIP.

| Tarefa | Quem realiza | Permissões no SEI |
|---|---|---|
| Abrir a tela e consultar as associações | Administrador | `md_apt_etapa_pl_doc_modelo_listar`, `plano_trabalho_listar`, `plano_trabalho_consultar`, `etapa_trabalho_listar` e `item_etapa_listar` |
| Associar documento modelo a um item | Administrador | `md_apt_etapa_pl_doc_modelo_cadastrar`, `md_apt_etapa_pl_doc_modelo_listar`, `plano_trabalho_listar`, `plano_trabalho_consultar`, `etapa_trabalho_listar`, `item_etapa_listar`, `item_etapa_consultar`, `documento_consultar` e `protocolo_listar` |
| Trocar o documento modelo de um item | Administrador | `md_apt_etapa_pl_doc_modelo_alterar`, `md_apt_etapa_pl_doc_modelo_listar`, `plano_trabalho_listar`, `plano_trabalho_consultar`, `etapa_trabalho_listar`, `item_etapa_listar`, `item_etapa_consultar`, `documento_consultar` e `protocolo_listar` |
| Excluir a associação de um item | Administrador | `md_apt_etapa_pl_doc_modelo_excluir`, `md_apt_etapa_pl_doc_modelo_listar`, `plano_trabalho_listar`, `plano_trabalho_consultar`, `etapa_trabalho_listar` e `item_etapa_listar` |

A instalação do módulo dá ao perfil **Administrador** as quatro permissões que começam com `md_apt_` e o item de menu do módulo. A instalação não concede as permissões do SEI sobre planos de trabalho, etapas, itens e documentos. Se faltar alguma, peça ao gestor de perfis do SIP.

### Como escolher o documento modelo

No momento em que você associa o documento, o SEI só aceita documento que cumpre todas estas condições:

- é de editor interno;
- não está cancelado;
- não é sigiloso;
- pode ser consultado pela unidade em que você está.

Quando o usuário gera um documento de editor interno pelo item com modelo associado, o módulo confere essas condições novamente na unidade atual. Se o modelo deixar de cumprir alguma delas para essa unidade, o SEI mantém o conteúdo inicial do documento gerado. Por isso, escolha um documento modelo que todas as unidades que geram documentos pelo item possam consultar.

O módulo copia somente o corpo do texto do documento modelo. Cabeçalho, rodapé e as demais partes do documento gerado continuam as do tipo de documento que o usuário escolher.

Quando aplica o modelo, o módulo copia o texto vigente no momento da geração. Se você alterar o texto do modelo, as próximas inclusões que usarem essa associação recebem o texto novo. Os documentos já gerados não mudam.

Atenção: a conferência do documento modelo conta como consulta da unidade em que a pessoa está, tanto ao salvar a associação quanto ao gerar um documento de editor interno pelo item com modelo associado. Se essa unidade não é a que gerou o documento modelo e o documento modelo já está assinado, o SEI pode bloquear o documento modelo. Com o bloqueio, a unidade que o gerou deixa de poder alterar o conteúdo, excluir o documento ou cancelar a assinatura. Considere esse efeito antes de usar como modelo um documento já assinado.

## Como abrir a tela Apoio a Plano de Trabalho

Use esta tela para ver os planos de trabalho ativos e escolher o plano cujos itens você vai configurar. É preciso ter as permissões da tarefa "Abrir a tela e consultar as associações" em [Quem pode realizar cada tarefa](#quem-pode-realizar-cada-tarefa).

1. No menu do SEI, acesse **Administração > Apoio a Plano de Trabalho**.

> **TODO: [NECESSÁRIO INSERIR IMAGEM DE PRINT DA TELA DESTA FUNCIONALIDADE]** - **caminho no sistema**: Administração > Apoio a Plano de Trabalho

2. Localize o plano na tabela **Lista de Planos de Trabalho**. A tabela mostra somente planos de trabalho ativos, em ordem alfabética, e a quantidade de registros no título.
3. Selecione o nome do plano ou o ícone **Detalhar Plano**, na coluna **Ações**.

O SEI abre as etapas e os itens do plano, como explica [Como consultar as etapas e os itens de um plano](#como-consultar-as-etapas-e-os-itens-de-um-plano).

Se nenhum plano de trabalho estiver ativo, a tela não mostra a tabela. Se o item **Apoio a Plano de Trabalho** não aparecer no menu **Administração**, confira se seu perfil na unidade atual tem a permissão `md_apt_etapa_pl_doc_modelo_listar`.

## Como consultar as etapas e os itens de um plano

Depois que você escolhe o plano, o título da tela passa a ser **Apoio a Plano de Trabalho**, seguido de um hífen e do nome do plano. A tabela **Lista de Itens** mostra as etapas ativas do plano e, abaixo de cada etapa, os itens ativos dela, na ordem definida no plano. A quantidade de registros no título da tabela conta somente os itens.

> **TODO: [NECESSÁRIO INSERIR IMAGEM DE PRINT DA TELA DESTA FUNCIONALIDADE]** - **caminho no sistema**: Administração > Apoio a Plano de Trabalho > Detalhar Plano

| Coluna | O que mostra |
|---|---|
| Nome | Nome da etapa, em negrito, ou nome do item, logo abaixo da etapa a que pertence. |
| Ordem | Posição da etapa no plano ou posição do item na etapa. |
| Protocolo Modelo | Protocolo do documento modelo associado ao item. Um traço indica item sem associação. Nas linhas de etapa, a coluna sempre mostra um traço. |
| Ações | Ícones das ações que você pode realizar no item. As linhas de etapa não têm ações. |

| Situação do item | Ícone exibido | Permissão necessária |
|---|---|---|
| Item sem documento modelo | **Associar Protocolo Modelo** | `md_apt_etapa_pl_doc_modelo_cadastrar` |
| Item com documento modelo | **Alterar Associação** | `md_apt_etapa_pl_doc_modelo_alterar` |
| Item com documento modelo | **Excluir Associação** | `md_apt_etapa_pl_doc_modelo_excluir` |

Os ícones **Associar Protocolo Modelo** e **Alterar Associação** têm o mesmo desenho. Para saber qual é qual, observe a coluna **Protocolo Modelo** ou pare o ponteiro do mouse sobre o ícone para ver o nome dele.

Quem tem a permissão de excluir vê também uma coluna de seleção, com caixa de marcação nos itens associados. Nesta versão, a tela não tem comando que use essa seleção. Para excluir, use o ícone de cada item.

Para voltar à lista de planos, selecione **Voltar**.

## Como associar um documento modelo a um item de etapa

Use esta tarefa para definir o documento modelo de um item que ainda não tem associação. É preciso ter as permissões da tarefa "Associar documento modelo a um item" em [Quem pode realizar cada tarefa](#quem-pode-realizar-cada-tarefa) e conhecer o protocolo de um documento que cumpra as condições de [Como escolher o documento modelo](#como-escolher-o-documento-modelo).

1. Abra o plano, como explica [Como consultar as etapas e os itens de um plano](#como-consultar-as-etapas-e-os-itens-de-um-plano).
2. Na linha do item, selecione o ícone **Associar Protocolo Modelo**. O SEI abre a janela **Associar Protocolo Modelo** sobre a lista.

![Janela Associar Protocolo Modelo aberta sobre a lista de itens do plano, com Plano de Trabalho, Etapa e Item de Etapa preenchidos, o campo Protocolo do Documento Modelo vazio e os botões Salvar e Cancelar](imagens_manual-sei-apoio-plano-trabalho/janela-associar-protocolo-modelo.png)

*Janela Associar Protocolo Modelo em ambiente de teste, com plano, etapa e item fictícios.*

3. Confira o plano, a etapa e o item mostrados no alto da janela.
4. Em **Protocolo do Documento Modelo**, digite o protocolo do documento modelo.
5. Selecione **Salvar**.

O SEI fecha a janela, recarrega a lista e mostra o protocolo do documento na coluna **Protocolo Modelo** do item.

Se o SEI recusar o protocolo, ele mostra um alerta com o motivo e mantém a janela aberta. Corrija o protocolo ou selecione **Cancelar**, que fecha a janela sem gravar. Os motivos estão em [Mensagens ao salvar a associação](#mensagens-ao-salvar-a-associação).

Se outra pessoa associar um modelo ao mesmo item depois que você abriu a lista, o SEI redireciona para a janela de alteração. Se você tiver permissão para alterar, a janela mostra o modelo que a outra pessoa associou. Sem essa permissão, o SEI nega o acesso à janela.

### Campos da janela de associação

O print de [Como associar um documento modelo a um item de etapa](#como-associar-um-documento-modelo-a-um-item-de-etapa) mostra estes campos.

| Campo | Como preencher | Regra |
|---|---|---|
| Plano de Trabalho | Não é editável. Mostra o plano a que o item pertence. | Preenchido pelo SEI. |
| Etapa | Não é editável. Mostra a etapa a que o item pertence. | Preenchido pelo SEI. |
| Item de Etapa | Não é editável. Mostra o item que vai receber o documento modelo. | Preenchido pelo SEI. |
| Protocolo do Documento Modelo | Digite o protocolo do documento modelo. | Obrigatório. Aceita até 50 caracteres. Se ficar vazio, o SEI mostra `Informe o protocolo do documento modelo.` |

## Como trocar o documento modelo de um item

Use esta tarefa para substituir o documento modelo de um item que já tem associação. É preciso ter as permissões da tarefa "Trocar o documento modelo de um item" em [Quem pode realizar cada tarefa](#quem-pode-realizar-cada-tarefa).

1. Abra o plano, como explica [Como consultar as etapas e os itens de um plano](#como-consultar-as-etapas-e-os-itens-de-um-plano).
2. Na linha do item, selecione o ícone **Alterar Associação**. O SEI abre a janela **Alterar Associação de Protocolo Modelo**, com o protocolo atual no campo **Protocolo do Documento Modelo**.
3. Substitua o protocolo pelo do novo documento modelo.
4. Selecione **Salvar**.

O SEI fecha a janela, recarrega a lista e mostra o novo protocolo na coluna **Protocolo Modelo**. O item continua o mesmo.

A janela de alteração tem os mesmos campos e regras descritos em [Campos da janela de associação](#campos-da-janela-de-associação). Se o SEI recusar o novo protocolo, a janela continua aberta e o item continua com o documento modelo anterior. Para desistir, selecione **Cancelar**.

## Como excluir a associação de um item

Use esta tarefa para que o item deixe de ter documento modelo. É preciso ter as permissões da tarefa "Excluir a associação de um item" em [Quem pode realizar cada tarefa](#quem-pode-realizar-cada-tarefa).

1. Abra o plano, como explica [Como consultar as etapas e os itens de um plano](#como-consultar-as-etapas-e-os-itens-de-um-plano).
2. Na linha do item, selecione o ícone **Excluir Associação**.
3. Confirme a exclusão quando o SEI perguntar `Confirma exclusão da associação do item "ITEM"?`. A mensagem mostra o nome do item no lugar de `ITEM`. Se você cancelar, a associação permanece.

O SEI mostra a mensagem `Operação realizada com sucesso.` e a coluna **Protocolo Modelo** do item passa a mostrar um traço.

A exclusão remove somente a associação. O documento modelo continua no processo dele, e os documentos já gerados não mudam. Os próximos documentos gerados a partir do item vêm com o conteúdo inicial do SEI.

## Funcionamento prático para usuários

No processo com plano de trabalho associado, o usuário abre **Plano de Trabalho** e seleciona **Incluir Documento** no item que tem documento modelo associado. Para usar o modelo, o usuário precisa gerar um documento de editor interno. Se a opção **Externo** aparecer, o usuário a deixa desmarcada. Quando o SEI solicitar, o usuário escolhe o tipo de documento e segue a inclusão até **Salvar**. Se o item só permitir um tipo e uma forma de inclusão, o SEI pode abrir diretamente o formulário do documento.

O usuário não precisa escolher o modelo nem ter as permissões administrativas do módulo. Depois que o SEI cria o documento, o módulo verifica a associação do item e revalida o modelo na unidade atual do usuário. Quando a cópia é bem-sucedida, o módulo grava uma nova versão do conteúdo principal com o texto vigente do modelo. O SEI mantém as demais partes, como cabeçalho e rodapé. Alterações posteriores no modelo não alteram documentos já gerados.

O módulo deixa o conteúdo inicial como está quando o usuário inclui o documento fora do plano de trabalho, quando o item não tem associação, quando o documento gerado não é de editor interno ou quando o modelo não passa na validação para a unidade atual. O usuário não recebe aviso do módulo quando a cópia não ocorre.

> **TODO: [NECESSÁRIO INSERIR IMAGEM DE PRINT DA TELA DESTA FUNCIONALIDADE]** - **caminho no sistema**: Plano de Trabalho > Incluir Documento > Salvar

## Mensagens ao associar ou trocar o documento modelo

### Mensagens ao salvar a associação

Estas mensagens aparecem em alerta na janela de associação ou de alteração. A janela continua aberta e nada é gravado. Nas mensagens, PROTOCOLO representa o número que você digitou e SIGLA representa a sigla da sua unidade atual.

| Mensagem | Quando aparece | Como resolver |
|---|---|---|
| `Informe o protocolo do documento modelo.` | O campo Protocolo do Documento Modelo está vazio. | Digite o protocolo do documento modelo. |
| `Documento PROTOCOLO não encontrado.` | O número não é de documento, é de processo ou é de documento sigiloso. | Confira o número digitado. Documento sigiloso não pode ser documento modelo. |
| `Documento PROTOCOLO foi cancelado.` | O documento foi cancelado. | Escolha outro documento. |
| `Unidade [SIGLA] não possui acesso ao documento [PROTOCOLO].` | Sua unidade atual não pode consultar o documento. | Escolha um documento que sua unidade possa consultar. |
| `O protocolo "PROTOCOLO" não pode ser usado como modelo (somente documentos do editor interno são aceitos).` | O documento não é de editor interno, por exemplo documento externo. | Escolha um documento de editor interno. |
| `Já existe uma associação de protocolo modelo para este item de etapa.` | Outra pessoa associou um documento modelo ao item depois que você abriu a janela. | Selecione Cancelar, atualize a tela do plano e use Alterar Associação se quiser trocar o modelo. |
| `Erro ao cadastrar associação de protocolo modelo.` | Falha inesperada ao gravar uma nova associação. | Tente de novo. Se a mensagem se repetir, informe a equipe de suporte do SEI. |
| `Erro ao alterar associação de protocolo modelo.` | Falha inesperada ao gravar a troca do documento modelo. | Tente de novo. Se a mensagem se repetir, informe a equipe de suporte do SEI. |

### Mensagens de acesso negado

| Mensagem | Quando aparece | Como resolver |
|---|---|---|
| `Acesso negado a este recurso nesta unidade (RECURSO / SIGLA).` | Seu perfil na unidade atual não tem a permissão RECURSO, exigida pela tela ou pela ação. | Peça ao gestor de perfis do SIP a permissão indicada ou acesse o SEI em uma unidade em que seu perfil já a tenha. |
