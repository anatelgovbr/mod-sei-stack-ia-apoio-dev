# ADR-PET-003: Converter exceções conhecidas do core em mensagem de validação no peticionamento externo

- Status: descontinuada
- Data: 2026-10-28
- Proprietário: desenvolvedor responsável pela demanda de verificação XSS do Peticionamento Externo
- Participantes afetados: área gestora do Peticionamento, equipe de suporte que consulta o log de erros do SEI e usuários externos
- Escopo: páginas de conclusão do Peticionamento de Processo Novo, do Peticionamento Intercorrente, da Vinculação de Responsável Legal e da emissão, revogação ou renúncia de procuração eletrônica (`md_pet_usu_ext_concluir.php`, `md_pet_intercorrente_usu_ext_concluir.php`, `md_pet_vinc_usu_externo_concluir.php`, `md_pet_vinc_pe_usu_externo_concluir.php`, `md_pet_vinc_pe_desvinculo_concluir.php` e `md_pet_procuracao_especial_cadastro.php`) e as RNs que interrompiam o script (`MdPetVinculoUsuExtRN`, `MdPetVinUsuExtProcRN` e `MdPetIntCertidaoRN`); o módulo não tem requisitos ancorados
- Substitui: nenhuma
- Substituída por: ADR-PET-006

## Contexto

`InfraPagina::processarExcecao` exibe alerta ao usuário só quando a exceção contém validação. Nos demais casos, grava o log, monta a página de erro e encerra o script. O filtro XSS do core (`SeiINT`) lança `InfraException` sem validação quando recusa conteúdo, e o usuário externo vê a página de erro em vez de uma mensagem que explique o motivo. A verificação antecipada no editor, no upload e na conclusão (ADR-PET-001 e ADR-PET-002) reduz esses casos, mas não cobre os documentos que o próprio módulo monta a partir de modelos, como o formulário de vinculação e as procurações.

Algumas RNs do módulo tratavam a falha de `EditorRN::adicionarVersao` com `die` ou com `PaginaSEI::processarExcecao` dentro da transação. O script terminava antes do rollback compensatório da etapa, e a Vinculação de Responsável Legal ficava com processo, vínculo e recibo sem o formulário. `MdPetIntCertidaoRN::gerarCertidaoExterna` chamava `PaginaSEIExterna::processarExcecao` dentro da RN.

## Critérios da decisão

- Mostrar ao usuário externo uma mensagem que explique a recusa, sem expor detalhes técnicos.
- Manter no log a exceção original com os detalhes do core.
- Deixar a exceção chegar ao rollback antes de qualquer mensagem.
- Não alterar o core.

## Alternativas consideradas e tradeoffs

### A. Lista de exceções conhecidas do core, cada uma com mensagem própria

Converte só as exceções cuja mensagem do core está na lista, com texto escrito para o usuário externo. A exceção fora da lista continua na página de erro. Exige revisar a lista a cada atualização do SEI. Adotada.

### B. Mensagem genérica para toda exceção sem validação

Evita a página de erro em qualquer caso, mas apresenta falhas de sistema, como banco indisponível, com o mesmo texto de uma recusa de conteúdo e esconde do usuário a necessidade de acionar o suporte. Rejeitada.

### C. Somente antecipar as verificações

Mantém o tratamento atual e depende de prever cada recusa antes da conclusão. Não cobre os documentos montados pelo módulo nem uma mudança de nível XSS depois do envio. Rejeitada como solução única; as verificações antecipadas continuam valendo.

### D. Alterar o core para lançar validação

Resolveria na origem, mas o AGENTS.md exige proposta documentada para mudança no core, e a alteração seria perdida na atualização do SEI. Rejeitada.

## Decisão e justificativa

A classe `MdPetExcecaoINT` mantém a lista de exceções conhecidas do core, identificadas por trecho da mensagem, e converte a exceção encontrada na própria exceção ou nas encadeadas nela em validação com a mensagem da lista, anexando a original. As páginas do escopo aplicam o conversor no `catch` final, depois do rollback, antes de `processarExcecao`. Validação e exceção fora da lista seguem sem mudança. A lista inicial contém a recusa do filtro XSS do core (`SeiINT::$MSG_ERRO_XSS`). As RNs do escopo deixam de encerrar o script e repassam a exceção. A decisão mostra a mensagem ao usuário e mantém o log completo, porque `processarExcecao` grava a exceção anexada à validação.

## Consequências

### Favoráveis

- O usuário externo recebe alerta com o motivo da recusa e permanece na tela.
- O log mantém a mensagem e os detalhes originais do core.
- A falha na montagem do formulário da Vinculação chega ao rollback compensatório da etapa, sem vínculo parcial.
- A falha na montagem das procurações e da revogação ou renúncia desfaz a transação e mostra a mensagem.

### Desfavoráveis

- A lista depende do texto das mensagens do core e precisa de revisão a cada atualização do SEI.
- Exceção do core fora da lista continua na página de erro.
- No aceite da intimação (`MdPetIntAceiteRN`), uma validação na geração da certidão deixava o aceite seguir sem certidão; agora a falha sobe e desfaz o aceite.

## Verificação

Testes PHPUnit em `tests/unit/sei/web/modulos/peticionamento/int/MdPetExcecaoINTTest.php`, vistos falhando com cópias quebradas e passando com o código real: recusa XSS do core direta e encadeada convertida em validação com a original anexada, validação devolvida sem mudança e exceção fora da lista devolvida sem mudança. O alerta nas páginas e o rollback são verificados na homologação com usuário externo autenticado.

## Gatilhos de revisão

- Atualização do SEI que altere `SeiINT::$MSG_ERRO_XSS` ou a forma de lançar a recusa XSS.
- Nova exceção do core que chegue ao usuário externo como página de erro.
- O core passar a lançar a recusa XSS como validação.

## Fora do escopo

Rotinas de suspensão e restabelecimento, executadas pela administração, que ainda encerram o script: `MdPetVinUsuExtProcRN::gerarDocumentoSuspensaoControlado` e `gerarDocumentoRestabelecimentoControlado`, e `MdPetVincRepresentantRN::realizarProcessoSuspensaoRestabelecimentoVinculoControlado`, `restabelecerProcuracaoPFeAutorepresentacaoControlado`, `restabelecerProcuracaoControlado`, `suspenderProcuracaoConectado` e `realizarProcessoSuspensaoRestabelecimentoProcuradorControlado`.

## Referências

- [ADR-PET-001](ADR-PET-001-verificacao-de-conteudo-em-pdf.md) e [ADR-PET-002](ADR-PET-002-transacoes-por-etapa.md).
- `InfraPagina::processarExcecao` e `InfraException::lancarValidacao` (InfraPHP).
- `SeiINT::$MSG_ERRO_XSS` e o tratamento por trecho de mensagem em `SeiINT` (core).
- Seção "Conversão de exceções conhecidas do core" do [README do módulo](../../../../fontes/sei/src/main/php/sei/web/modulos/peticionamento/README.md).
