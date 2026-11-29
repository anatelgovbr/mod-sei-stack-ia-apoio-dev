# ADR-PET-001: Verificar conteúdo de PDF no upload externo

- Status: aceita
- Data: 2026-10-27
- Proprietário: desenvolvedor responsável pela demanda de verificação XSS do Peticionamento Externo
- Participantes afetados: área gestora do Peticionamento, segurança da informação, administradores do SEI que mantêm o bloco `XSS` da `ConfiguracaoSEI.php` e usuários externos
- Escopo: uploads do Peticionamento de Processo Novo, do Peticionamento Intercorrente e da Vinculação de Responsável Legal (`md_pet_usu_ext_upload_doc_principal`, `md_pet_usu_ext_upload_doc_essencial`, `md_pet_usu_ext_upload_doc_complementar`, `md_pet_usu_ext_upload_arquivo` e `md_pet_vinc_usu_ext_upload_anexo`); o módulo não tem requisitos ancorados
- Substitui: nenhuma
- Substituída por: nenhuma

## Contexto

O Peticionamento Externo passou a verificar o conteúdo enviado antes da assinatura que conclui o peticionamento, com o filtro XSS do core (`SeiINT::validarXss`). Nos uploads, o filtro só analisa o arquivo que o servidor identifica como `text/html`, a mesma regra que o core aplica na conclusão (`AnexoRN::validarConteudo`). O PDF é aceito sem nenhuma inspeção, tanto no upload quanto na conclusão, embora possa conter JavaScript e ações que abrem programas, enviam ou importam dados. O desenvolvedor pediu que o PDF também passe pela verificação.

A InfraPHP traz o `Smalot\PdfParser`, que lê o texto e os objetos do PDF, inclusive os compactados. Nenhum código do SEI, do SIP ou da InfraPHP usa essa biblioteca hoje. O parser recusa qualquer PDF criptografado, inclusive o que só tem restrição de impressão ou cópia, comum em certidões, e pode falhar em PDF com estrutura fora do padrão. A leitura carrega o arquivo inteiro na memória.

## Critérios da decisão

- Recusar o PDF com conteúdo não permitido antes da assinatura, com mensagem ao usuário.
- Seguir o nível do bloco `XSS` da `ConfiguracaoSEI.php` e as listas do filtro do core, como no editor e no HTML.
- Não recusar, por padrão, documento legítimo que o parser não consegue ler.
- Não depender de biblioteca fora da InfraPHP nem de programa instalado no servidor, e não alterar o core.

## Alternativas consideradas e tradeoffs

### A. Passar só o texto do PDF pelo filtro XSS

Aplica ao PDF o mesmo critério do editor e do HTML. Isoladamente, não detecta JavaScript nem ações do PDF, que são o risco próprio do formato, e o texto de um PDF não executa. Rejeitada como solução única.

### B. Recusar só o PDF com conteúdo ativo

Detecta JavaScript (`/JavaScript`, `/JS`) e as ações `/Launch`, `/SubmitForm` e `/ImportData`. Isoladamente, aceita o PDF cujo texto o filtro XSS acusaria, o que diverge do critério pedido pelo desenvolvedor. Rejeitada como solução única.

### C. Aplicar as duas verificações com o parser da InfraPHP

Reúne o critério do filtro XSS e a detecção de conteúdo ativo, sem dependência nova. Custa a leitura completa do PDF na memória e herda as limitações do parser. Adotada.

### D. Procurar os marcadores nos bytes do PDF, sem parser

Dispensa a biblioteca, mas o conteúdo compactado e os objetos agrupados escondem os marcadores, o que gera falsos negativos. Rejeitada.

### E. Usar programa externo, como `pdftotext` ou `qpdf`

Não existe no ambiente e criaria dependência do servidor. Rejeitada.

### F. Recusar sempre o PDF que o parser não lê

É a opção mais restritiva, mas recusaria certidões e outros documentos protegidos. Rejeitada como comportamento padrão; fica disponível por uma flag no código do módulo.

## Decisão e justificativa

Nos uploads do Peticionamento Externo, o PDF é lido com o `Smalot\PdfParser` da InfraPHP e recusado quando contém JavaScript ou ações de abrir programa, enviar ou importar dados, ou quando o filtro XSS do core acusa o texto extraído. O nível `N` do bloco `XSS` desliga as duas verificações. O PDF que o parser não consegue ler é aceito sem verificação, e uma flag no código do módulo permite recusá-lo. A decisão cobre o risco próprio do PDF e mantém o critério do filtro XSS, sem recusar por padrão os documentos protegidos e sem dependência nova.

## Consequências

### Favoráveis

- O PDF com JavaScript ou com ação perigosa é recusado antes da assinatura, com o mesmo alerta dos arquivos HTML.
- O PDF passa a seguir o mesmo nível e as mesmas listas do filtro XSS usados no editor e no HTML.
- Nenhuma biblioteca ou programa novo é instalado.

### Desfavoráveis

- O PDF protegido ou fora do padrão entra sem verificação enquanto a flag estiver ligada.
- O PDF digitalizado não tem texto, e só o conteúdo ativo dele é verificado.
- O texto legítimo que cite termos da lista básica, como `innerHTML`, recusa o PDF no nível `B`.
- A leitura do PDF inteiro na memória aumenta o tempo e o consumo de memória do upload de arquivos grandes.
- O módulo passa a depender do `Smalot\PdfParser` mantido na InfraPHP, cuja versão a equipe não controla.
- A verificação do core na conclusão continua sem analisar PDF.

## Verificação

Testes PHPUnit em `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php`, vistos falhando com cópias quebradas do integrador e passando com o código real, com PDF de texto acusado e aceito nos níveis `B` e `A`, PDF com cada ação recusada, ação em objeto separado e embutida no catálogo, nome codificado com `#xx`, objeto compactado, nível `N`, e PDF criptografado aceito e recusado conforme a flag. A homologação com usuário externo autenticado nos três fluxos completa a verificação.

## Gatilhos de revisão

- Atualização da InfraPHP que altere ou remova o `Smalot\PdfParser`.
- O core passar a verificar o conteúdo de PDF na conclusão.
- Recusa de documento legítimo ou tempo de upload que motive mudar a regra ou a flag.
- Necessidade de cobrir formulários XFA ou arquivos embutidos no PDF.

## Referências

- Seção "Verificação XSS antes da conclusão do Peticionamento Externo" do [README do módulo](../../../../fontes/sei/src/main/php/sei/web/modulos/peticionamento/README.md).
- `PeticionamentoIntegracao::validarXssUpload`, em `fontes/sei/src/main/php/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php`.
