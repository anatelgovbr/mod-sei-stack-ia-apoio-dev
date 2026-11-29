# ADR-PET-002: Manter transação por etapa no peticionamento externo

- Status: aceita
- Data: 2026-10-27
- Proprietário: desenvolvedor responsável pela demanda de verificação XSS do Peticionamento Externo
- Participantes afetados: área gestora do Peticionamento, administradores do banco de dados do SEI e unidades que abrem processos na mesma numeração do órgão
- Escopo: conclusão do Peticionamento de Processo Novo (`MdPetProcessoRN`), do Peticionamento Intercorrente e da Vinculação de Responsável Legal (`MdPetVinculoUsuExtRN` e `MdPetVincRepresentantRN`); o módulo não tem requisitos ancorados
- Substitui: nenhuma
- Substituída por: nenhuma

## Contexto

A conclusão dos peticionamentos externos abre o processo, inclui os documentos enviados e finaliza recibo, andamentos e acessos externos. Essas etapas usam transações próprias, com rollback compensatório quando uma etapa posterior falha, no Processo Novo desde dezembro de 2025 e no Intercorrente e na Vinculação desde março de 2026. Em outubro de 2026, o Processo Novo passou a abrir o processo e incluir os documentos numa única transação, para que uma recusa do filtro XSS do core na inclusão dos documentos não deixasse processo vazio.

Nessa transação única, a numeração do processo trava a linha da sequência anual do órgão ou da unidade em `infra_sequencia` até o commit final, porque o método `Controlado` aninhado não abre transação nova. Enquanto os documentos são copiados, conferidos e assinados, nenhum outro processo é aberto na mesma sequência, inclusive por usuários internos. A ADR-PET-001 e a verificação XSS no editor e no upload passaram a recusar o conteúdo antes da conclusão, o que reduz as falhas na inclusão dos documentos.

## Critérios da decisão

- Não reter o bloqueio da numeração do processo durante a inclusão dos documentos.
- Não deixar processo aberto quando o conteúdo é recusado pelas regras XSS do módulo.
- Seguir o mesmo desenho nos três fluxos de peticionamento externo.
- Repetir na RN as validações feitas nas telas, conforme a regra T11 dos padrões de transação do projeto.

## Alternativas consideradas e tradeoffs

### A. Abrir o processo e incluir os documentos na mesma transação

Desfaz tudo pelo banco e reaproveita o número do processo, mas mantém a sequência da numeração travada durante toda a inclusão dos documentos e diverge do desenho do Intercorrente e da Vinculação. Rejeitada.

### B. Transação por etapa, com rollback compensatório

Libera a numeração no fim da primeira etapa e segue o desenho dos três fluxos. Quando uma etapa posterior falha, o processo é excluído pelo rollback compensatório, o número fica sem uso e, se a compensação falhar, o processo fica vazio e o erro é registrado em log. Adotada com a alternativa C.

### C. Conferir o conteúdo na RN antes da primeira etapa

Aplica ao texto do editor e aos arquivos temporários citados no pedido as mesmas regras do salvar no editor e do upload (filtro XSS do core e ADR-PET-001) antes de abrir o processo. Fecha o caminho de arquivos enviados por outra ação ou com nível XSS alterado depois do envio. Não cobre os campos do documento principal do tipo formulário, que o core não submete ao filtro XSS na inclusão. Adotada com a alternativa B.

## Decisão e justificativa

Os peticionamentos externos mantêm uma transação por etapa, com rollback compensatório, e conferem o conteúdo na RN antes da primeira etapa com as regras XSS do módulo. No Processo Novo, a abertura do processo e a inclusão dos documentos voltam a ter transações próprias. A decisão libera a numeração do processo no fim da primeira etapa e evita, pela conferência prévia, a abertura de processo cujo conteúdo o módulo recusaria.

## Consequências

### Favoráveis

- A sequência da numeração do processo fica travada só durante a primeira etapa.
- O conteúdo recusado pelas regras XSS do módulo não abre processo, mesmo quando o arquivo chega por outra ação.
- Os três fluxos seguem o mesmo desenho.

### Desfavoráveis

- A falha de outra natureza na inclusão dos documentos, como arquivo ausente ou erro de assinatura, abre e exclui o processo, deixando o número sem uso.
- Se o rollback compensatório falhar, o processo fica vazio e depende de exclusão manual a partir do log.
- Entre a primeira e a segunda etapa, o processo existe sem documentos por alguns segundos.
- A conclusão lê de novo os arquivos HTML e PDF já verificados no upload.

## Verificação

Testes PHPUnit em `tests/unit/sei/web/modulos/peticionamento/`, vistos falhando com cópias quebradas e passando com o código real: conferência do editor e dos arquivos com recusa e aceitação, arquivo inexistente e fora do diretório, recusa no Processo Novo sem comando no banco nem transação aberta e leitura da tabela de documentos da Vinculação. A fronteira das transações e o rollback compensatório são verificados na homologação com usuário externo autenticado.

## Gatilhos de revisão

- O core passar a reservar a numeração do processo fora da transação ou a aceitar transação longa sem bloqueio.
- Ocorrência de processo vazio registrada em log.
- O core passar a submeter os campos de formulário ao filtro XSS na inclusão do documento.

## Referências

- [ADR-PET-001](ADR-PET-001-verificacao-de-conteudo-em-pdf.md).
- Commits `66d9242f9`, `4191c8d6e`, `1f8dca5bb`, `e29c23e1c` e `3980df219`.
- Regras T9 e T11 de `.agents/skills/sei-verificacao-rn/references/padroes-transacao.md`.
- Seção "Verificação XSS antes da conclusão do Peticionamento Externo" do [README do módulo](../../../../fontes/sei/src/main/php/sei/web/modulos/peticionamento/README.md).
