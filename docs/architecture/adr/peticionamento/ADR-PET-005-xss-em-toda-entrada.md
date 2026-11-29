# ADR-PET-005: Verificar toda entrada do usuário com o filtro XSS no Peticionamento

- Status: aceita
- Data: 2026-11-03
- Proprietário: desenvolvedor responsável pela demanda de verificação XSS do Peticionamento
- Participantes afetados: área gestora do Peticionamento, segurança da informação, administradores do SEI que mantêm o bloco `XSS` da `ConfiguracaoSEI.php`, usuários internos das unidades que usam o Peticionamento Interno e usuários externos
- Escopo: telas e RNs em que o usuário interno ou externo digita texto, preenche formulário, escreve no editor ou envia arquivo no Peticionamento Interno, no Peticionamento de Processo Novo, no Peticionamento Intercorrente, na Resposta a Intimação, na Vinculação de Responsável Legal, na emissão, revogação e renúncia de procuração eletrônica e no cadastro de interessado pelo usuário externo; as telas de administração do módulo ficam fora; o módulo não tem requisitos ancorados
- Substitui: ADR-PET-004
- Substituída por: nenhuma

## Contexto

O Peticionamento passa parte das entradas do usuário pelo filtro XSS do core (`SeiINT::validarXss`). No Peticionamento Externo, o filtro roda no salvar do editor do Processo Novo, nos uploads do Processo Novo, do Intercorrente e da Vinculação de Responsável Legal e na conferência que a RN do Processo Novo e a da Vinculação fazem antes de abrir o processo ([ADR-PET-001](ADR-PET-001-verificacao-de-conteudo-em-pdf.md) e [ADR-PET-002](ADR-PET-002-transacoes-por-etapa.md)). No Peticionamento Interno, roda no editor, no upload e na conclusão ([ADR-PET-004](ADR-PET-004-verificacao-xss-antecipada-no-peticionamento-interno.md)).

Ficam sem o filtro: os campos do Documento Principal do tipo formulário, nos dois peticionamentos, por decisão da ADR-PET-004 e por limitação aceita na ADR-PET-002; os textos digitados fora do documento, como a especificação do processo, o complemento do tipo de documento e o nome do arquivo enviado; os textos que o módulo insere no HTML dos documentos que ele mesmo monta, como os dados da pessoa jurídica no formulário de vinculação, a abrangência e a validade da procuração e a justificativa da revogação ou da renúncia; o upload e a conclusão da Resposta a Intimação; e a conferência na RN do Intercorrente. O core não filtra esses valores na inclusão do documento. O formulário só passa pelo filtro na exibição, quando `SeiINT::download` converte em PDF o HTML que o filtro acusa. O resultado é conteúdo não permitido que vira protocolo e só aparece depois, como formulário exibido em PDF.

A área gestora definiu que toda entrada do usuário passa pelo filtro XSS antes de avançar: ao salvar o editor, o formulário e os anexos, no upload que leva o arquivo à grade de documentos e de novo antes de criar o protocolo. Essa verificação de retaguarda segue o padrão de desenvolvimento do SEI.

No core, a verificação XSS de retaguarda fica nos métodos de validação da RN. `TextoPadraoInternoRN::validarStrConteudo`, `SecaoModeloRN::validarStrConteudo` e `ContatoRN::verificarXss` são chamados dentro do método `Controlado`, registram a recusa como validação do campo na `InfraException` e lançam as validações antes de gravar.

## Critérios da decisão

- Nenhum valor informado pelo usuário vira protocolo, documento ou registro do módulo sem passar pelo filtro XSS do core.
- Recusar no momento em que o usuário informa o valor, com mensagem que cite o campo, mantendo na tela o que ele preencheu.
- Repetir a verificação na RN, porque a tela não é o único caminho até ela.
- Seguir o padrão das RNs do SEI e o nível e as listas do bloco `XSS` da `ConfiguracaoSEI.php`.
- Não alterar o core nem a fronteira de transação dos fluxos.

## Alternativas consideradas e tradeoffs

### A. Manter o escopo atual

Não exige mudança. O formulário e os textos fora do documento continuam entrando sem filtro, e a Resposta a Intimação e o Intercorrente continuam sem conferência na RN. Rejeitada.

### B. Verificar só o conteúdo dos documentos

Cobre editor, formulário e arquivos e deixa de fora a especificação, o complemento, o nome do arquivo e os textos da vinculação e das procurações. Esses textos aparecem na árvore do processo, no recibo e nas telas do SEI. Contraria a regra de verificar toda entrada. Rejeitada.

### C. Verificar toda entrada no momento da entrada e de novo na RN

Avisa o usuário cedo e mantém a RN protegida quando chamada por outro caminho. Cada campo do escopo passa a ter duas chamadas ao filtro, uma na tela e outra na RN, e campo novo precisa entrar nas duas. Adotada.

### D. Verificar só na RN

Uma única verificação por fluxo. O usuário só descobre a recusa na conclusão, depois de preencher tudo, e o arquivo recusado já está na grade. Rejeitada.

### E. Verificar só na tela

Avisa cedo, mas deixa a RN sem a verificação, contra o padrão do SEI de repetir na RN as validações da tela. Valor guardado na sessão antes de uma mudança do nível XSS, ou enviado por outro caminho, chega ao protocolo. Rejeitada.

### F. Fazer a retaguarda fora do método da RN

Uma chamada na página, antes da RN, deixaria a verificação fora da transação. Foge do padrão do SEI e não protege a RN chamada por outro caminho. Rejeitada.

### G. Limpar o conteúdo e seguir

O filtro do core consegue devolver o texto limpo. Isso alteraria em silêncio o que o usuário escreveu e depois assina, e o próprio core recusa em vez de limpar. Rejeitada.

### H. Alterar o core

Filtrar formulário e textos na inclusão do documento resolveria a origem para todos os módulos, mas depende de proposta de mudança no core e se perde na atualização do SEI. Rejeitada.

## Decisão e justificativa

Toda entrada do usuário interno ou externo nos fluxos do escopo passa pelo filtro XSS do core em dois momentos. O primeiro é o momento da entrada: salvar do editor, salvar do formulário, upload antes de o arquivo entrar na grade e envio das demais telas. O segundo é a retaguarda, no método da RN que recebe os dados para gravar, antes de qualquer gravação, no padrão do SEI: uma validação por campo, que registra a recusa na `InfraException` com o nome do campo, e o lançamento das validações antes de gravar.

Passam pelo filtro o texto livre, o nome de arquivo, o HTML do editor e o valor de cada campo de formulário. O conteúdo de arquivo segue a regra do upload: o HTML passa pelo filtro e o PDF segue a ADR-PET-001. Valor tipado, como identificador, opção de lista, data, CPF ou CNPJ, é normalizado pelo tipo e não passa pelo filtro. Valor que a RN usa como texto sem normalizar conta como texto livre e passa pelo filtro. No cadastro de interessado, a RN que grava é a `ContatoRN` do core, que já filtra os campos de texto do contato, e o módulo não cria RN própria para repetir essa verificação. A senha de assinatura não passa pelo filtro, porque não é gravada nem exibida. O filtro de pesquisa das telas de listagem, que não é gravado, também fica fora.

Continuam valendo da ADR-PET-004: a verificação do editor, do upload e da conclusão do Peticionamento Interno, com a regra de PDF e a flag `PeticionamentoIntegracao::$bolAceitarPdfNaoLido` compartilhadas com o Peticionamento Externo; a transação única da conclusão do Peticionamento Interno; e a conversão de exceções da [ADR-PET-003](ADR-PET-003-conversao-de-excecoes-do-core.md) restrita ao Peticionamento Externo. A transação por etapa da ADR-PET-002 não muda.

A decisão cumpre a regra da área gestora com o mecanismo que o core já usa nas próprias RNs, sem tocar no core.

## Consequências

### Favoráveis

- O formulário com conteúdo não permitido é recusado ao salvar e não vira protocolo.
- Especificação, complemento, nome de arquivo e textos da vinculação e das procurações passam a ter o mesmo critério dos documentos.
- A Resposta a Intimação e o Intercorrente passam a recusar o conteúdo antes de abrir ou alterar o processo.
- A retaguarda segue o mesmo desenho das RNs do core, o que facilita a revisão.

### Desfavoráveis

- Texto legítimo com termo da lista do nível `B`, como `innerHTML`, passa a ser recusado também na especificação, no complemento, no nome de arquivo e no formulário.
- Nome de arquivo com sinal de marcação, como `<` ou `>`, pode ser recusado, e o usuário precisa renomear o arquivo antes de enviar.
- Cada campo novo nas telas do escopo precisa entrar nas duas verificações, e o esquecimento só aparece em revisão.
- Cada campo ganha duas chamadas ao filtro, com custo pequeno por chamada.
- No Peticionamento Interno, a recusa do core que escapar da verificação antecipada continua chegando como página de erro.
- No cadastro de interessado, o CEP e a Matrícula OAB só passam pelo filtro na tela, porque a `ContatoRN` do core não os filtra.

## Verificação

Testes PHPUnit com data provider para cada entrada do escopo, com casos aceitos e recusados nos níveis `N`, `B` e `A`, vistos falhando com cópia quebrada do código e passando com o código real. Teste de navegador do Peticionamento Interno com formulário e anexo recusados. Homologação com usuário interno e usuário externo autenticados nos fluxos do escopo. Os resultados ficam nos próprios testes e no README do módulo.

## Gatilhos de revisão

- O core passar a submeter formulário ou textos ao filtro XSS na inclusão do documento.
- Atualização do SEI que altere `SeiINT::validarXss` ou `SeiINT::$MSG_ERRO_XSS`.
- Recusa de conteúdo legítimo relatada pelas unidades ou pelos usuários externos.
- Decisão de estender a regra às telas de administração do módulo.

## Referências

- [ADR-PET-001](ADR-PET-001-verificacao-de-conteudo-em-pdf.md), [ADR-PET-002](ADR-PET-002-transacoes-por-etapa.md), [ADR-PET-003](ADR-PET-003-conversao-de-excecoes-do-core.md) e [ADR-PET-004](ADR-PET-004-verificacao-xss-antecipada-no-peticionamento-interno.md).
- `TextoPadraoInternoRN::validarStrConteudo`, `SecaoModeloRN::validarStrConteudo` e `ContatoRN::verificarXss` (core).
- `SeiINT::download`, que converte em PDF o HTML acusado pelo filtro na exibição (core).
- Regra T11 de `.agents/skills/sei-verificacao-rn/references/padroes-transacao.md`.
- Seções "Verificação XSS antes da conclusão do Peticionamento Externo" e "Verificação XSS antecipada no Peticionamento Interno" do [README do módulo](../../../../fontes/sei/src/main/php/sei/web/modulos/peticionamento/README.md).
