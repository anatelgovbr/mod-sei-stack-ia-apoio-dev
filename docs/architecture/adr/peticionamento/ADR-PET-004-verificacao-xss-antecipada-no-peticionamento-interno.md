# ADR-PET-004: Verificação XSS antecipada no Peticionamento Interno

- Status: descontinuada
- Data: 2026-10-28
- Proprietário: desenvolvedor responsável pela demanda de verificação XSS do Peticionamento Externo
- Participantes afetados: área gestora do Peticionamento, segurança da informação, administradores do SEI que mantêm o bloco `XSS` da `ConfiguracaoSEI.php` e usuários internos das unidades que usam o Peticionamento Interno
- Escopo: salvar do editor do Documento Principal (`md_pet_pi_peticao_editor_salvar` e `md_pet_pi_peticao_editor_montar`), uploads (`md_pet_pi_peticao_upload_principal` e `md_pet_pi_peticao_upload_anexo`) e conclusão (`MdPetPiPeticaoRN::cadastrar`) do Peticionamento Interno; o módulo não tem requisitos ancorados
- Substitui: nenhuma
- Substituída por: ADR-PET-005

## Contexto

No Peticionamento Interno, o usuário da unidade escreve o Documento Principal no editor do SEI (CKEditor 5 completo ou CKEditor 4) e envia arquivos como Documento Principal externo, Anexos Obrigatórios e Mais Anexos. O salvar do editor só confere tags críticas e imagens externas, e o upload só confere tamanho e tipo de arquivo. O conteúdo passa pelo filtro XSS do core (`SeiINT::validarXss`) apenas na inclusão do documento, dentro da transação única da conclusão, e o PDF não é verificado. A recusa do core chega à página como erro "Erro concluindo Peticionamento Interno.", sem mensagem de validação.

O Peticionamento Externo já verifica o conteúdo no salvar do editor, no upload e na conclusão, antes de abrir o processo, com o filtro XSS do core e a verificação de PDF da [ADR-PET-001](ADR-PET-001-verificacao-de-conteudo-em-pdf.md). O escopo da ADR-PET-001 e da [ADR-PET-002](ADR-PET-002-transacoes-por-etapa.md) se limita aos fluxos externos. O desenvolvedor pediu a mesma verificação antecipada no Peticionamento Interno, inclusive a de PDF, sem a conversão de exceções da [ADR-PET-003](ADR-PET-003-conversao-de-excecoes-do-core.md).

## Critérios da decisão

- Recusar o conteúdo não permitido no salvar do editor e no upload, com mensagem ao usuário, antes da assinatura que conclui o peticionamento.
- Aplicar as mesmas regras do Peticionamento Externo: nível e listas do bloco `XSS` da `ConfiguracaoSEI.php` e verificação de PDF da ADR-PET-001.
- Reaproveitar a implementação do Peticionamento Externo, sem alterar o core.
- Manter a transação da conclusão do Peticionamento Interno.

## Alternativas consideradas e tradeoffs

### A. Manter só a verificação do core na inclusão do documento

Não exige mudança, mas a recusa só aparece depois da assinatura, como página de erro, e o PDF continua sem verificação. Rejeitada.

### B. Aplicar a verificação antecipada do Peticionamento Externo, inclusive a de PDF

Usa `PeticionamentoIntegracao::validarXssEditor` no salvar dos dois editores, `validarXssUpload` no upload e `validarXssConclusao` na RN, antes de abrir o processo. Segue o mesmo comportamento do Peticionamento Externo e passa a recusar, para usuários internos, PDF com JavaScript ou com as ações `/Launch`, `/SubmitForm` e `/ImportData`. Adotada.

### C. Aplicar só o filtro XSS do core, sem a verificação de PDF

Evita recusar formulários PDF com envio de dados, que usuários internos podem anexar com frequência, mas diverge do Peticionamento Externo e aceita PDF com JavaScript. Rejeitada.

### D. Aplicar também a conversão de exceções da ADR-PET-003

Mostraria como validação a recusa do core que escapar da verificação antecipada. Não foi pedida nesta mudança. Rejeitada.

## Decisão e justificativa

O Peticionamento Interno passa a verificar o conteúdo no salvar do editor do Documento Principal, no upload dos arquivos e na conclusão, com as regras do Peticionamento Externo, inclusive a verificação de PDF da ADR-PET-001. Na conclusão, `MdPetPiPeticaoRN::validarXssDocumentos` confere o texto do editor e os arquivos enviados depois de `validarPeticionamento` e antes de abrir o processo, na transação única existente. Os campos do Documento Principal do tipo formulário não são lidos, porque o core não os submete ao filtro XSS na inclusão. A decisão recusa o conteúdo antes da assinatura e mantém um único conjunto de regras para os dois peticionamentos.

## Consequências

### Favoráveis

- O usuário interno recebe a recusa no salvar do editor ou no upload, com o texto mantido no editor e o arquivo removido da área temporária.
- A conclusão recusa com mensagem de validação, antes de abrir o processo e de tomar a numeração.
- Os dois peticionamentos aplicam as mesmas regras com o mesmo código.

### Desfavoráveis

- PDF com JavaScript ou com ação de envio, como formulário PDF preenchível, passa a ser recusado para usuários internos.
- O PDF que o parser não lê segue a flag `PeticionamentoIntegracao::$bolAceitarPdfNaoLido`, compartilhada com o Peticionamento Externo.
- A conclusão lê de novo os arquivos já verificados no upload.
- A recusa do core que escapar da verificação antecipada continua chegando como página de erro, porque a conversão da ADR-PET-003 não se aplica ao Peticionamento Interno.

## Verificação

Testes PHPUnit vistos falhando com cópias quebradas e passando com o código real: `tests/unit/sei/web/modulos/peticionamento/int/MdPetPiPeticaoINTTest.php` (seção do editor completo recusada sem gravar na sessão e seção aceita gravada) e `tests/unit/sei/web/modulos/peticionamento/rn/MdPetPiPeticaoRNTest.php` (seções, editor antigo, anexo e Documento Principal externo recusados; formulário, conteúdo comum e TXT aceitos). O salvar do editor CKEditor 4 e o upload, que dependem de página e de `move_uploaded_file`, são verificados na homologação com usuário interno autenticado; o upload usa `validarXssUpload`, coberto pelos testes do Peticionamento Externo.

## Gatilhos de revisão

- Recusa de PDF legítimo relatada por unidades que usam o Peticionamento Interno.
- Decisão de aplicar a conversão de exceções da ADR-PET-003 ao Peticionamento Interno.
- Mudança nas regras do Peticionamento Externo ou no filtro XSS do core.

## Referências

- [ADR-PET-001](ADR-PET-001-verificacao-de-conteudo-em-pdf.md), [ADR-PET-002](ADR-PET-002-transacoes-por-etapa.md) e [ADR-PET-003](ADR-PET-003-conversao-de-excecoes-do-core.md).
- Seção "Verificação XSS antecipada no Peticionamento Interno" do [README do módulo](../../../../fontes/sei/src/main/php/sei/web/modulos/peticionamento/README.md).
