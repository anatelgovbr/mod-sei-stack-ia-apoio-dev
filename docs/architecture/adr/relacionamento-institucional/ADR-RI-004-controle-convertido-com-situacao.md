# ADR-RI-004: Solicitações passam a ser Controles sobre a Demanda com Situação, e as tabelas de Solicitação ficam até a 3.2.0

- Status: descontinuada
- Data: 2026-12-01
- Proprietário: desenvolvedor responsável pela versão 3.1.0 do Controle de Demandas
- Participantes afetados: área de negócio do Controle de Demandas, usuários internos que registram Solicitações e respostas, administradores do SEI que aplicam a release do módulo, equipe que executa o SQL de atualização na produção da Anatel
- Escopo: módulo `relacionamento-institucional` (Controle de Demandas), versões 3.1.0 e 3.2.0: tabelas `md_ri_rel_reit_doc`, `md_ri_rel_reit_unid`, `md_ri_resposta_reiteracao`, `md_ri_tipo_reiteracao`, `md_ri_ctrl_demanda`, `md_ri_ctrl_dem_situacao`, `md_ri_rel_ctrl_dem_unid`, `md_ri_tipo_demanda`, `md_ri_rel_cad_doc` e `md_ri_resposta`; chaves estrangeiras das quatro tabelas de Solicitação; sequências `seq_md_ri_rel_reit_doc`, `seq_md_ri_rel_reit_unid`, `seq_md_ri_resposta_reiteracao` e `seq_md_ri_tipo_reiteracao`; coluna `md_ri_tp_ctrl_demanda.sin_ocultar_solicitacoes` e checkbox Solicitações do cadastro do Tipo de Controle de Demandas; botão e telas de Solicitação de `md_ri_cadastro.php`; tela de administração Tipos de Solicitação; recursos SIP dessas telas; `instalarv310()` dos scripts SEI e SIP; SQL de atualização da produção da Anatel; dicionário de dados do módulo. O módulo não tem pasta em `docs/requisitos-ancorados/`, então nenhum requisito ancorado é afetado.
- Substitui: ADR-RI-003
- Substituída por: ADR-RI-005

## Contexto

Na versão 3.0.0, uma Demanda (`md_ri_cadastro`) tem duas estruturas para acompanhar o que precisa ser respondido. O Controle sobre a Demanda (`md_ri_ctrl_demanda`) tem Tipo de Demanda, prazo, unidades responsáveis, respostas em `md_ri_resposta`, Situação e conclusão. A Solicitação (`md_ri_rel_reit_doc`, chamada de reiteração no legado) é um documento ligado a um Controle pai, com Tipo de Solicitação próprio (`md_ri_tipo_reiteracao`), prazo, unidades próprias (`md_ri_rel_reit_unid`) e respostas em outra tabela (`md_ri_resposta_reiteracao`).

Em 2026-11-30, o proprietário decidiu que toda Solicitação vira Controle sobre a Demanda na versão 3.1.0 (ADR-RI-001). Em 2026-12-01, decidiu remover as tabelas de Solicitação na 3.1.0 (ADR-RI-002) e, no mesmo dia, mantê-las até a 3.2.0 sem chaves estrangeiras (ADR-RI-003). A ADR-RI-003 define que o Controle gerado de Solicitação respondida nasce concluído, com a Situação vazia.

Na validação em tela de 2026-12-01, com a cópia da sustentação, o primeiro Salvar de uma Demanda reabriu os Controles convertidos concluídos. A tela grava a conclusão a partir da Situação do Controle: sem Situação que conclua o fluxo (`md_ri_ctrl_dem_situacao.sin_conclui_fluxo = 'S'`), o Controle passa a não concluído e perde a data de conclusão. Na sustentação, os 164 Controles concluídos da 3.0.0 têm todos uma Situação que conclui o fluxo; a conversão seria a única origem de Controle concluído sem Situação. Esta ADR substitui a ADR-RI-003 e repete o que dela continua valendo.

As quatro tabelas de Solicitação têm chaves estrangeiras para tabelas do módulo e do core do SEI (`documento`, `unidade` e `usuario`). Sem o código de Solicitação, essas chaves estrangeiras fariam falhar a exclusão de registros ligados a uma Solicitação antiga, no módulo e no core.

A produção da Anatel e a sustentação estão na 3.0.0. Na sustentação, em 2026-12-01, havia 5757 Solicitações, 5739 delas respondidas. Dos 4 Tipos de Controle de Demandas, cada um tem ao menos uma Situação ativa que conclui o fluxo; o "Demandas Institucionais (antigo MRI-SEI)", com 5735 das Solicitações respondidas, tem só uma ("Concluída"). A produção da Anatel não executa o script PHP de atualização, só um SQL equivalente.

## Critérios da decisão

- Toda Solicitação existente continua visível, com documento, prazo, respostas e situação, depois da 3.1.0.
- O Controle convertido segue a mesma regra de conclusão dos demais Controles: concluído com Situação que conclui o fluxo.
- Salvar a Demanda não muda a conclusão de nenhum Controle convertido.
- A Demanda passa a ter uma única estrutura de acompanhamento, com uma tela, uma gravação e um cálculo de situação.
- A origem de cada dado convertido continua consultável no próprio banco durante a 3.1.0.
- Nenhuma tela ou exclusão da 3.1.0 falha por causa de uma tabela que o módulo não usa mais.
- A release 3.1.0 é a mesma para todas as bases que usam o módulo; o que é exclusivo da Anatel fica fora do script PHP.
- O SQL da produção da Anatel produz o mesmo resultado do script PHP, mais os passos exclusivos dela.

## Alternativas consideradas e tradeoffs

### A. Manter as Solicitações como estrutura separada

Não exige migração nem mudança de tela. Mantém duas estruturas paralelas de acompanhamento, com telas, gravação, respostas e cálculo de situação duplicados. Rejeitada por decisão do proprietário em 2026-11-30.

### B. Converter na 3.1.0 e remover as tabelas de Solicitação na mesma versão

Decisão da ADR-RI-002. Deixa o banco sem tabela morta, mas a origem dos dados convertidos passa a existir só no backup. Rejeitada por decisão do proprietário em 2026-12-01.

### C. Manter as tabelas e as chaves estrangeiras e restaurar o código que trata as Solicitações nas exclusões

Exige devolver ao módulo DTO, BD, RN e verificações de exclusão para uma estrutura que não tem mais tela, e não cobre a exclusão de documento, unidade e usuário pelo core. Rejeitada por decisão do proprietário em 2026-12-01.

### D. Manter as tabelas e as chaves estrangeiras, sem código de Solicitação

A exclusão de registros ligados a uma Solicitação antiga falha com erro de banco, no módulo e no core. Rejeitada por decisão do proprietário em 2026-12-01.

### E. Manter as tabelas e remover as chaves estrangeiras delas

Decisão da ADR-RI-003, mantida. As tabelas ficam como cópia somente leitura dos dados de origem, sem bloquear exclusão nenhuma, e as linhas delas podem passar a apontar para registros já excluídos.

### F. Na conversão, copiar as unidades próprias da Solicitação no script PHP

Rejeitada por decisão do proprietário em 2026-11-30: a cópia das unidades próprias fica só no SQL da produção da Anatel.

### G. Copiar as Informações Complementares da Demanda para o Detalhamento no script PHP

Rejeitada por decisão do proprietário em 2026-11-30: a cópia fica só no SQL da produção da Anatel.

### H. Controle convertido concluído com a Situação vazia

Decisão da ADR-RI-003. Não depende das Situações cadastradas, mas cria Controle concluído sem Situação, que o Salvar da Demanda reabre e que aparece concluído sem motivo visível. Rejeitada por decisão do proprietário em 2026-12-01, depois da validação em tela.

### I. Salvar da Demanda mantém a conclusão do Controle sem Situação

Corrige o sintoma na tela sem mudar a migração. Muda a regra de conclusão para todos os Controles, inclusive os futuros: limpar a Situação de um Controle concluído deixaria de reabri-lo. Mantém Controles concluídos sem Situação visível. Rejeitada por decisão do proprietário em 2026-12-01.

### J. Controle convertido concluído recebe a Situação que conclui o fluxo no Tipo de Controle dele

Segue a regra que o módulo já usa desde a 3.0.0 e não muda a tela. Depende das Situações cadastradas em cada Tipo de Controle: com mais de uma que conclui o fluxo, precisa de regra de escolha; sem nenhuma, o Controle fica sem Situação.

## Decisão e justificativa

Alternativas E e J, por decisão do proprietário em 2026-12-01.

Na versão 3.1.0, toda Solicitação passa a ser um Controle sobre a Demanda. O `instalarv310()` do script SEI cria, para cada registro de `md_ri_rel_reit_doc`, um Controle em `md_ri_ctrl_demanda` no mesmo cadastro, com:

- o documento da Solicitação como documento principal, incluído também nos Documentos da Demanda (`md_ri_rel_cad_doc`);
- o Tipo de Demanda correspondente ao Tipo de Solicitação, no mesmo Tipo de Controle;
- o prazo e a data final de resposta da Solicitação;
- a identificação "Solicitação do documento" seguida do número SEI do documento;
- o usuário da Solicitação;
- quando a Solicitação tem resposta: conclusão com a data da última resposta e a Situação ativa que conclui o fluxo, de menor ordem, no Tipo de Controle da Demanda; sem Situação desse tipo no Tipo de Controle, o Controle fica concluído sem Situação e o caso vai para o log da atualização;
- quando a Solicitação não tem resposta: Controle aberto, com a Situação vazia;
- Resumo, Detalhamento e Unidade Coordenadora vazios;
- as unidades do Controle pai quando a Solicitação não tem unidade própria, e nenhuma unidade quando tem.

As respostas de `md_ri_resposta_reiteracao` são copiadas para `md_ri_resposta`, ligadas ao novo Controle, e as Informações Adicionais da Solicitação passam para o Controle gerado. A conversão pode rodar de novo sem duplicar.

Depois da conversão, o mesmo `instalarv310()` remove as chaves estrangeiras de `md_ri_resposta_reiteracao`, `md_ri_rel_reit_unid`, `md_ri_rel_reit_doc` e `md_ri_tipo_reiteracao`. As quatro tabelas, as chaves primárias, os dados e as sequências ficam no banco, sem uso pelo módulo, como origem consultável da conversão. A versão 3.2.0 remove as quatro tabelas e as sequências. O dicionário de dados mantém as quatro tabelas na 3.1.0, com a marcação de que saem na 3.2.0.

DTO, BD, RN, INT, telas e ícones de Solicitação continuam fora do módulo na 3.1.0. O `instalarv310()` do script SIP remove os recursos das telas que saem. O checkbox Solicitações do cadastro do Tipo de Controle de Demandas e a coluna `md_ri_tp_ctrl_demanda.sin_ocultar_solicitacoes` também saem; o checkbox Referências continua.

A produção da Anatel recebe um SQL que repete o que os scripts SIP e SEI da 3.1.0 fazem, inclusive a Situação do Controle convertido concluído, e acrescenta dois passos exclusivos dela, executados logo após a migração das Solicitações: a cópia de `md_ri_rel_reit_unid` para as unidades do Controle gerado e a cópia das Informações Complementares para o Detalhamento do Controle criado pela 3.0.0.

A decisão atende aos critérios porque preserva cada Solicitação como Controle, dá ao Controle convertido concluído a mesma regra de conclusão dos demais, o que impede o Salvar de reabri-lo, mantém a origem dos dados no banco durante a 3.1.0 sem bloquear exclusões e mantém o script PHP igual para todas as bases, com os passos exclusivos da Anatel só no SQL dela.

## Consequências

### Favoráveis

- A Demanda tem uma só estrutura de acompanhamento, e o código de Solicitação sai do módulo.
- O Controle convertido concluído mostra a Situação que explica a conclusão e não é reaberto pelo Salvar.
- Respostas, prazos e conclusão das Solicitações passam a entrar no mesmo cálculo de situação dos Controles.
- A origem de cada dado convertido continua no banco durante a 3.1.0, sem depender de backup.
- Nenhuma exclusão do módulo ou do core falha por causa das tabelas de Solicitação.

### Desfavoráveis

- A Situação do Controle convertido é escolhida por regra, não pela área de negócio: no Tipo de Controle com mais de uma Situação que conclui o fluxo, a de menor ordem pode não ser a mais adequada para cada caso.
- Em base cujo Tipo de Controle não tem Situação que conclui o fluxo, o Controle convertido fica concluído sem Situação e pode ser reaberto pelo Salvar.
- Quatro tabelas e quatro sequências ficam sem uso durante a 3.1.0, e a 3.2.0 precisa removê-las.
- Sem chaves estrangeiras, linhas das tabelas de Solicitação podem apontar para documento, unidade, usuário, Controle, Tipo ou Demanda já excluídos.
- Nas bases que usam o script PHP, a Solicitação com unidade própria vira Controle sem Unidades Responsáveis.
- Os documentos das Solicitações entram nos Documentos da Demanda, e os demandantes deles passam a ser conferidos no Salvar. Na sustentação, isso soma 3139 demandantes em 2515 cadastros.
- Até o SQL rodar na produção da Anatel, cada Salvar de Demanda legada apaga as Informações Complementares. O defeito não será corrigido, porque o campo deixa de ser usado.
- O SQL da produção da Anatel precisa acompanhar cada mudança dos scripts SIP e SEI da 3.1.0.
- A conversão não é desfeita por script: voltar atrás exige restaurar o banco anterior à 3.1.0.

## Verificação

A decisão é aceita com estas evidências: testes PHPUnit da migração em `tests/unit/`, vistos falhando com uma cópia quebrada e passando com o código real, inclusive para a escolha da Situação; o script PHP executado numa cópia do banco local, com a conferência de que nenhum Controle concluído fica sem Situação que conclui o fluxo quando o Tipo de Controle tem uma e de que as tabelas de Solicitação continuam com os dados e sem chaves estrangeiras; o SQL de produção executado em outra cópia, com o resultado comparado tabela a tabela; e validação em tela, comparada com a sustentação, com Salvar da Demanda sem mudar a conclusão dos Controles convertidos. Os resultados ficam no merge request da versão 3.1.0, que cita esta ADR.

## Gatilhos de revisão

- Início da versão 3.2.0, que remove as tabelas de Solicitação.
- Base com Tipo de Controle sem Situação que conclui o fluxo e com Solicitações respondidas.
- Pedido da área de negócio para outra Situação nos Controles convertidos.
- Base com Solicitação sem Controle pai ou com Tipo de Solicitação sem Tipo de Controle.
- Pedido de outra instituição para preservar as unidades próprias das Solicitações.

## Referências

- ADR substituída: `docs/architecture/adr/relacionamento-institucional/ADR-RI-003-tabelas-de-solicitacao-saem-na-320.md`.
- Dicionário de dados do módulo: [tabelas](../../../dicionario_dados/controle-de-demandas/dicionario_tabelas.md) e [colunas](../../../dicionario_dados/controle-de-demandas/dicionario_colunas.md).
- [README do módulo](../../../../fontes/sei/src/main/php/sei/web/modulos/relacionamento-institucional/README.md).
- Script SEI do módulo: [`sei_atualizar_versao_modulo_relacionamento_institucional.php`](../../../../fontes/sei/src/main/php/sei/scripts/sei_atualizar_versao_modulo_relacionamento_institucional.php), método `instalarv310()`.
- Script SIP do módulo: [`sip_atualizar_versao_modulo_relacionamento_institucional.php`](../../../../fontes/sei/src/main/php/sip/scripts/sip_atualizar_versao_modulo_relacionamento_institucional.php), método `instalarv310()`.
- Passos exclusivos da produção da Anatel: passo 10 de `docs/planos/relacionamento-institucional/sql-producao-anatel-v310-sei.sql`.
