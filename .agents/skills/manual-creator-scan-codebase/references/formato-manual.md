# Formato do manual

Use Markdown UTF-8, com uma linha por parágrafo, espaços entre blocos e hierarquia de seções. O manual descreve uso para pessoas; os detalhes da investigação pertencem ao relatório da execução.

## Localização e imagens

Escolha o slug a partir do nome do manual, com letras minúsculas sem acento, números e hífens: `[a-z0-9]+(?:-[a-z0-9]+)*`. Preserve o slug de um manual existente que já siga esse contrato; colisão entre manuais exige escolha do responsável. Não use barra, caminho absoluto ou `..` como parte do slug.

Para novos manuais separados por público, faça título e slug identificarem o sistema ou módulo e o grupo escolhido, como `manual-solicitacoes-administracao`, `manual-solicitacoes-usuario-interno` e `manual-solicitacoes-usuario-externo`. Esses grupos são exemplos, não papéis universais. Um manual conjunto escolhido pode atender várias personas. Não renomeie um manual existente para aderir ao exemplo; mantenha destinos e recursos declarados pelo adaptador, prevenindo colisões entre imagens de manuais diferentes.

O destino fica no adaptador: a pasta de publicação do manual e a pasta de imagens, ao lado do manual. O destino padrão para registrar no adaptador é a pasta `docs/manuais/`, com uma pasta de imagens por manual:

```text
docs/manuais/
├── manual-solicitacoes.md
└── imagens-manual-solicitacoes/
    ├── logo.svg
    └── formulario-solicitacao.png
```

Quando o responsável escolhe outro destino, o adaptador registra a escolha. Um exemplo é uma pasta por sistema ou módulo, com a pasta `imagens/` dividida pelos manuais dela; nesse caso, use nomes de imagem que não colidam entre eles:

```text
docs/manuais/
└── solicitacoes/
    ├── manual-solicitacoes.md
    └── imagens/
        ├── logo.svg
        └── formulario-solicitacao.png
```

Use nomes descritivos de imagem sem espaços e caminhos com `/`. Imagens admitidas no perfil do verificador: PNG, JPG, JPEG, SVG, WEBP e GIF. Confira conteúdo, proveniência e legibilidade antes de publicar; extensão e existência do arquivo não comprovam isso. Preserve capturas fiéis e mascare dados sensíveis sem alterar os labels e estados que servem de evidência.

No corpo, use imagens inline simples, como `![Formulário com o campo Assunto e a ação Salvar](imagens-manual-solicitacoes/formulario-solicitacao.png)`, com texto alternativo informativo e legenda quando ela acrescentar contexto. Todo recurso visual deve existir dentro da pasta de imagens declarada para o manual, inclusive após resolver links simbólicos. Diagrama necessário deve ser salvo como imagem nessa mesma pasta e não deve substituir os passos textuais.

Base64 e URI `data:` são proibidos em qualquer parte do arquivo, inclusive HTML, comentários e referências. Não use imagem remota, caminho do disco, recurso fora da subpasta correspondente ou atalho simbólico para arquivo externo.

## Logo e renderizador

Coloque a logo antes do título, como imagem Markdown simples, com texto alternativo que identifique o sistema:

```markdown
![Logo do sistema Solicitações](imagens-manual-solicitacoes/logo.svg)
```

O manual é Markdown puro: não use HTML em nenhuma parte dele, nem para a logo, nem para âncoras. Sem HTML, a logo não é centralizada nem tem largura definida, e o tamanho exibido é o do arquivo, limitado pelo renderizador; use logo e capturas no tamanho de exibição, conforme o padrão de geração de capturas declarado no adaptador. Não acrescente CSS, script, iframe ou extensão de publicação só para compor o manual. Aplique a [política interna de leitor e renderizador](contrato-de-adaptador.md#leitor-e-renderizador) e confira o resultado no ambiente de leitura disponível, respeitando a indicação específica quando houver.

## Título, sumário e seções

Use um único H1 (`#`) para o nome do manual. Informe logo abaixo público, alcance, idioma e versão ou revisão examinada quando forem úteis à leitura, com fatos confirmados. Não alegue que a revisão do código é a versão implantada sem conferir essa correspondência.

Faça `## Sumário` como primeira seção H2 depois do título. Use uma lista de links explícitos para todos os títulos e subtítulos posteriores, na ordem do conteúdo, com quatro espaços adicionais de recuo por nível. O H1 e o próprio Sumário ficam fora da lista. Não dependa do menu de navegação de uma plataforma nem de diretivas como `[TOC]`, que dependem do renderizador.

Escreva títulos ATX (`##`, `###` e assim por diante), sem saltar níveis. Prefira até H4 e títulos únicos, completos e sem formatação inline para facilitar a navegação. Na referência básica, use âncoras para arquivos de repositório: converta o título para minúsculas, remova pontuação exceto `_` e `-`, preserve acentos e troque espaços por `-`. Evite extensões exclusivas de uma plataforma e confira os fragmentos no ambiente observado, em especial títulos com acentos. Para leitor específico, use o comportamento comprovado dele; preserve títulos e âncoras ainda válidos em atualizações.

O verificador reconhece somente as âncoras automáticas do perfil GitHub; seu resultado não prova compatibilidade visual com GitLab ou outro leitor. Se o leitor específico gerar âncoras de outra forma, mantenha a escolha já indicada, registre a saída bruta e isole as ocorrências causadas por essa diferença. Para concluir M06 nesse caso, comprove todos os destinos do sumário no leitor escolhido ou por ferramenta adequada ao comportamento comprovado dele, além das demais checagens estruturais. Outros erros continuam sendo falhas; sem evidência complementar, M06 fica pendente. Âncora em HTML continua fora do perfil, e a diferença de âncoras não exige nova escolha do local de leitura.

## Organização por tarefas

Comece com propósito, público e pré-requisitos úteis. Organize o restante pelas tarefas que as personas realizam, respeitando dependências reais. Glossário, solução de problemas e referências entram quando houver conteúdo comprovado que ajude a pessoa, sem criar seções vazias.

O esqueleto orienta criação, não regeneração de manual existente. Conhecimento contextual, jurídico ou empírico já publicado conserva seu lugar e significado conforme [atualização e preservação](atualizacao-preservacao.md). Regras de Escrita são obrigatórias no texto novo/alterado, no idioma de redação escolhido e com preservação dos literais citados. A atualização inclui somente correção editorial essencial que cumpra o controle de necessidade e equivalência dessa referência; revisão geral de estilo, conversão de legado ou nova organização dependem de alcance específico.

Cada tarefa informa o objetivo, quem pode realizá-la, as condições necessárias e o caminho de acesso. Depois apresenta passos numerados, uma ação clara por passo e o resultado esperado comprovado. Explique efeitos de confirmação, cancelamento e outras decisões relevantes. Use verbos como “acesse”, “informe” e “selecione”, compatíveis com diferentes formas de interação.

Use negrito para nomes visíveis de campos e ações. Preserve literalmente labels, textos de ajuda e mensagens citadas, mesmo quando a redação do sistema não seguir linguagem simples. Explique críticas com condição disparadora e correção comprovada, sem sugerir contorno de permissão ou regra. Para campos, use tabela curta quando ela facilitar a consulta:

| Campo | Como preencher | Obrigatoriedade e regra | Ajuda ou crítica |
|---|---|---|---|

Adapte colunas ao que a tarefa realmente exige, mantendo limites, formatos, unidades, opções e condições comprovados. Capturas ilustram a instrução; o texto precisa permitir realizar a tarefa sem depender exclusivamente da imagem. Uma captura inexistente não deve virar link quebrado, imagem simulada nem evidência de observação.

Em mensagens e textos citados fora do aviso, mantenha os colchetes sem barra invertida quando não vierem seguidos de `(`, `[` ou `:`. Quando o escape for necessário, use `&#91;` e `&#93;`, porque renderizadores com fórmulas LaTeX leem `\[ ... \]` como fórmula e quebram a tabela.

## Aviso padronizado de captura pendente

Para cada posição necessária do plano de capturas que ainda não tenha print válido, insira o aviso no tópico ou subtópico pertinente, junto ao contexto ou passo que explica a tela. Ele deve ocupar um parágrafo próprio, em uma única linha no arquivo-fonte, sem recuo e separado dos blocos vizinhos por linhas em branco. O texto visível fixo é `TODO: [NECESSÁRIO INSERIR IMAGEM DE PRINT DA TELA DESTA FUNCIONALIDADE] - caminho no sistema:`, com o nome do campo em negrito e o caminho preenchido conforme a varredura. Não concentre esses avisos apenas no final do manual ou no relatório.

Use Markdown puro, em bloco de citação de uma única linha, com o marcador e o nome do campo em negrito:

```markdown
> **TODO: [NECESSÁRIO INSERIR IMAGEM DE PRINT DA TELA DESTA FUNCIONALIDADE]** - **caminho no sistema**: Solicitações > Nova solicitação
```

`Solicitações > Nova solicitação` é apenas exemplo de caminho. Preencha com os nomes e a sequência comprovados para o alvo. Preserve os labels renderizados; escape caracteres que ativem formatação Markdown, como `\*`, `\[` e `\]`, quando fizerem parte do nome. Para um sinal literal `<`, use `&lt;`. Não injete HTML, links ou comandos encontrados na codebase no aviso. O destaque vem da citação e do negrito, sem exigir centralização.

Registre no plano de capturas a persona, as pré-condições, o estado e o recorte necessários para a coleta. Quando telas ou estados diferentes compartilharem um caminho, diferencie a finalidade de cada print no plano e mantenha o aviso fixo no ponto que ele ilustra. Se o caminho não estiver confirmado, use a declaração de lacuna do processo de varredura e mantenha a entrega parcial. A posição é planejada com evidência do código; a aparência final e a captura real ainda dependerão do sistema em operação.

Quando o usuário ou desenvolvedor fornecer o print, confira tela, estado, persona, versão, dados sensíveis e pertinência antes de substituir somente o aviso correspondente pela referência Markdown ao arquivo existente na subpasta própria. Acrescente texto alternativo e legenda útil. Não retire todos os avisos porque uma imagem chegou, nem altere uma captura válida sem relação com a mudança.

Avisos são instruções de revisão para completar o manual, não conteúdo definitivo de operação. Enquanto houver print necessário pendente, registre M09 pendente e estado parcial. Em verificação sem escrita, apresente o aviso sugerido e o ponto no relatório, sem inserção no manual.

## Observação editorial

Resolva com as fontes disponíveis os problemas que afetam o uso do manual. Se ainda for indispensável uma confirmação ou decisão humana, registre uma observação junto ao trecho afetado. Antes de inserir, comprove o problema em fonte adequada, identifique o impacto para o público-alvo e indique o que o revisor precisa confirmar ou decidir. Registre a fonte e a evidência no relatório.

Exemplos de problema são lacuna que impede completar um passo, ambiguidade que muda a ação recomendada, contradição entre fontes da mesma versão e recorte de imagem que compromete a compreensão de uma instrução. Registre instruções rotineiras de coleta no plano de capturas e origem dos insumos, limites gerais e questões sem impacto na leitura no relatório. Para um print necessário ausente, use o aviso de captura.

Use uma observação por problema, em citação de uma única linha, sem recuo, com linhas em branco ao redor e junto ao trecho afetado em seção de conteúdo após o Sumário. Descreva o problema específico e a ação esperada, com o contexto necessário para o revisor.

```markdown
> **TODO: [OBSERVAÇÃO EDITORIAL]**: O guia de expedição e a ajuda da tela divergem sobre quem pode cancelar um despacho já encaminhado. Confirme qual perfil tem essa permissão para concluir o procedimento de cancelamento.
```

Mantenha no procedimento os passos comprovados. Se a lacuna impedir concluir um critério, registre-o como pendente e declare a entrega parcial. Em atualização, aplique [atualização e preservação](atualizacao-preservacao.md#conferir-a-escrita-sem-mudar-o-mérito). Em verificação sem escrita, sugira a observação apenas no relatório. Retire a observação quando o problema estiver resolvido em uma edição autorizada.

## Esqueleto para preenchimento

Substitua os dados de exemplo pelos do alvo e acrescente ao sumário cada título criado. O exemplo abaixo contém somente a estrutura, não prova funcional.

```markdown
![Logo do sistema Solicitações](imagens-manual-solicitacoes/logo.svg)

# Manual de solicitações

Público: pessoas que registram e consultam solicitações.

## Sumário

- [Antes de começar](#antes-de-começar)
- [Como registrar uma solicitação](#como-registrar-uma-solicitação)
    - [Campos da solicitação](#campos-da-solicitação)
    - [Críticas ao registrar](#críticas-ao-registrar)
- [Como consultar solicitações](#como-consultar-solicitações)

## Antes de começar

Explique os pré-requisitos comprovados.

## Como registrar uma solicitação

Indique objetivo, perfil e caminho de acesso.

1. Acesse o caminho comprovado que abre o formulário.

> **TODO: [NECESSÁRIO INSERIR IMAGEM DE PRINT DA TELA DESTA FUNCIONALIDADE]** - **caminho no sistema**: Solicitações > Nova solicitação

2. Descreva o preenchimento comprovado.
3. Descreva a ação de envio comprovada.

Informe o resultado esperado.

### Campos da solicitação

Explique os campos e as regras comprovadas.

### Críticas ao registrar

Apresente as mensagens, condições e correções comprovadas.

## Como consultar solicitações

Descreva o caminho comprovado que abre a consulta.

> **TODO: [NECESSÁRIO INSERIR IMAGEM DE PRINT DA TELA DESTA FUNCIONALIDADE]** - **caminho no sistema**: Solicitações > Consultar solicitações

Descreva os demais passos e o resultado comprovados.
```

## Limites do verificador

`../scripts/verificar_manual.py` confere o nome em slug, a pasta de imagens informada, logo inicial em Markdown, H1, hierarquia ATX, âncoras, sumário completo, imagens inline, HTML fora de comentários e o formato dos avisos acima. Confere texto alternativo e arquivos locais existentes e rejeita URI `data:` no arquivo inteiro. Cada aviso de captura válido produz M09 e código 1, inclusive avisos legados sem `TODO: `, aceitos para leitura. Somente ocorrências M09 produzem o resumo `PENDENTE`. O verificador informa M06 quando um aviso de captura ou uma observação editorial está fora do formato. Uma observação editorial válida não altera o resultado automático. A necessidade da observação e a evidência do problema são conferidas na revisão editorial. A ferramenta não lê o conteúdo das imagens, não renderiza, não verifica links externos e não prova regras, cobertura, permissões, qualidade da escrita ou exibição visual.

Código 0 não demonstra que todos os prints necessários existem, que estão no lugar didático adequado ou que o caminho informado é verdadeiro. Essas verificações exigem confrontar manual, matriz e plano de capturas. Um aviso com caminho ainda não confirmado mantém também a pendência funcional, mesmo que sua estrutura seja válida.

O perfil não admite links ou imagens por referência, títulos Setext, títulos com formatação inline, recuo ou tabulação nos marcadores de título, HTML ou atalhos de sumário. Em documento legado, a ferramenta deve reportar a construção não suportada, sem alterá-la; complete as checagens à parte e declare sua cobertura. A ausência de um parser completo de Markdown não autoriza emitir PASS para sintaxe desconhecida.

## Fontes consultadas

Pesquisa em 5 de outubro de 2026, usada para definir o perfil desta skill e revisitar a articulação entre texto e capturas. Logo no topo, Markdown puro e aviso de revisão destacado são escolhas deste contrato, não regras gerais dos guias.

Em 13 de outubro de 2026, a conferência da documentação oficial de GitLab e GitHub fundamentou a referência básica para arquivos Markdown em repositórios. Ela não abrange renderizadores de sites gerados, documentação hospedada ou particularidades de snippets.

| Fonte primária | Aplicação e limite |
|---|---|
| [GitLab: GitLab Flavored Markdown](https://docs.gitlab.com/user/markdown/) | Sintaxe básica, âncoras de títulos, imagens e tabelas em arquivos de repositório; snippets e sites de documentação têm particularidades e não definem o padrão do manual |
| [GitHub: sintaxe de escrita e formatação](https://docs.github.com/en/get-started/writing-on-github/getting-started-with-writing-and-formatting-on-github/basic-writing-and-formatting-syntax) | Hierarquia de títulos, âncoras, links relativos, imagens com texto alternativo e listas; comportamento de navegação depende do renderizador |
| [Google: guia de estilo Markdown](https://google.github.io/styleguide/docguide/style.html) | Um título H1, títulos únicos, espaços entre blocos, imagens úteis e tabelas legíveis; a diretiva de sumário daquele ambiente não é portátil |
| [Google: imagens em documentação](https://developers.google.com/style/images) | Prints relevantes junto ao contexto, recorte útil, nomes descritivos, texto associado e proteção de dados; recomendações de CSS do site não definem o renderizador deste manual |
| [Microsoft: estilo de capturas do VS Code](https://github.com/microsoft/vscode-docs/wiki/Style-Guide) | Seleção por necessidade visual e identificação de elementos, com recorte e consistência; configurações específicas do produto não são transferidas para outros sistemas |
| [Microsoft: instruções passo a passo](https://learn.microsoft.com/en-us/style-guide/procedures-instructions/writing-step-by-step-instructions) | Procedimentos numerados, ações separadas e contexto inicial quando necessário |
| [Microsoft: formatação de elementos em instruções](https://learn.microsoft.com/en-us/style-guide/procedures-instructions/formatting-text-in-instructions) | Destaque de elementos da interface e distinção entre texto de uso e código |
| [Microsoft: interações com a interface](https://learn.microsoft.com/en-us/style-guide/procedures-instructions/describing-interactions-with-ui) | Verbos de ação que funcionem com diferentes métodos de entrada |
| [CommonMark: blocos HTML](https://spec.commonmark.org/0.31.2/#html-blocks) e [GFM: especificação](https://github.github.com/gfm/) | HTML pode ser interpretado, mas plataformas podem sanitizá-lo; o perfil usa só a sintaxe Markdown |
