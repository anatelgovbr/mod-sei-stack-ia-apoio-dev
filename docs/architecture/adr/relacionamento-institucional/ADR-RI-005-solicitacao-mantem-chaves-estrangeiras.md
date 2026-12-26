# ADR-RI-005: Tabelas de Solicitação mantêm as chaves estrangeiras até a 3.2.0

- Status: aceita
- Data: 2026-12-02
- Proprietário: desenvolvedor responsável pela versão 3.1.0 do Controle de Demandas
- Participantes afetados: área de negócio do Controle de Demandas, usuários internos que registram Solicitações e respostas, administradores do SEI que aplicam a release do módulo, equipe que executa o SQL de atualização na produção da Anatel
- Escopo: módulo `relacionamento-institucional` (Controle de Demandas), versões 3.1.0 e 3.2.0: tabelas `md_ri_rel_reit_doc`, `md_ri_rel_reit_unid`, `md_ri_resposta_reiteracao`, `md_ri_tipo_reiteracao`, `md_ri_ctrl_demanda`, `md_ri_ctrl_dem_situacao`, `md_ri_rel_ctrl_dem_unid`, `md_ri_tipo_demanda`, `md_ri_rel_cad_doc` e `md_ri_resposta`; chaves estrangeiras das quatro tabelas de Solicitação; sequências `seq_md_ri_rel_reit_doc`, `seq_md_ri_rel_reit_unid`, `seq_md_ri_resposta_reiteracao` e `seq_md_ri_tipo_reiteracao`; as 8 tabelas legadas substituídas na 3.0.0 (`md_ri_crit_cad`, `md_ri_rel_crit_cad_cont`, `md_ri_rel_crit_cad_proc`, `md_ri_rel_crit_cad_serie`, `md_ri_rel_crit_cad_unid`, `md_ri_rel_cad_uf`, `md_ri_rel_cad_cidade` e `md_ri_rel_cad_localidade`); exclusão de Demanda e de Controle sobre a Demanda; coluna `md_ri_tp_ctrl_demanda.sin_ocultar_solicitacoes` e checkbox Solicitações do cadastro do Tipo de Controle de Demandas; botão e telas de Solicitação de `md_ri_cadastro.php`; tela de administração Tipos de Solicitação; recursos SIP dessas telas; `instalarv310()` dos scripts SEI e SIP; SQL de atualização da produção da Anatel; dicionário de dados do módulo. O módulo não tem pasta em `docs/requisitos-ancorados/`, então nenhum requisito ancorado é afetado.
- Substitui: ADR-RI-004
- Substituída por: nenhuma

## Contexto

A ADR-RI-004 decidiu converter toda Solicitação em Controle sobre a Demanda na 3.1.0, manter as quatro tabelas de Solicitação com os dados até a 3.2.0 e remover as chaves estrangeiras delas na 3.1.0, para que nenhuma exclusão falhe por causa de uma tabela que o módulo não usa mais. Esta ADR substitui a ADR-RI-004 e repete o que dela continua valendo.

Em 2026-12-02, o SQL de produção rodou na sustentação. Os passos de conversão terminaram, mas a remoção da primeira chave estrangeira, em `md_ri_resposta_reiteracao`, ficou parada em "Waiting for table metadata lock", também com `lock_wait_timeout` de 10 segundos. No MySQL 8, excluir uma chave estrangeira, ou uma tabela que tem chave estrangeira, exige trava exclusiva de metadados na tabela referenciada. Três das quatro tabelas de Solicitação referenciam `documento`, `unidade` e `usuario`, que a aplicação e os agendamentos usam o tempo todo. Basta uma transação aberta nessas tabelas para a remoção esperar, e enquanto ela espera, novas consultas a `documento` ficam na fila atrás dela.

No mesmo dia, o MySQL local confirmou o comportamento com uma transação aberta na tabela pai: `DROP TABLE` de tabela com chave estrangeira esperou até o tempo limite, inclusive com a tabela vazia; `DROP TABLE` de tabela sem chave estrangeira e `DELETE` de linhas na tabela com chave estrangeira passaram na hora.

A produção da Anatel aplica a 3.1.0 em horário comercial, sem janela de manutenção. O proprietário decidiu guardar os dados das Solicitações até a 3.2.0.

Sem o código de Solicitação, as chaves estrangeiras mantidas fazem falhar a exclusão de Demanda e de Controle ligados a uma Solicitação antiga. Na sustentação, em 2026-12-02, eram 2800 Demandas com Solicitação, 5757 linhas em `md_ri_rel_reit_doc`, 6832 em `md_ri_rel_reit_unid` e 6068 em `md_ri_resposta_reiteracao`.

A produção da Anatel e a sustentação estão na 3.0.0. Desenvolvimento e homologação já executaram o script PHP da 3.1.0 da ADR-RI-004 e estão sem as chaves estrangeiras e sem as tabelas legadas.

## Critérios da decisão

- Toda Solicitação existente continua visível, com documento, prazo, respostas e situação, depois da 3.1.0.
- O Controle convertido segue a mesma regra de conclusão dos demais Controles: concluído com Situação que conclui o fluxo.
- Salvar a Demanda não muda a conclusão de nenhum Controle convertido.
- A Demanda passa a ter uma única estrutura de acompanhamento, com uma tela, uma gravação e um cálculo de situação.
- A origem de cada dado convertido continua consultável no próprio banco durante a 3.1.0.
- A atualização da 3.1.0 roda em horário comercial sem travar `documento`, `unidade` e `usuario`.
- Nenhuma exclusão de Demanda ou de Controle da 3.1.0 falha por causa de uma tabela que o módulo não usa mais.
- A release 3.1.0 é a mesma para todas as bases que usam o módulo; o que é exclusivo da Anatel fica fora do script PHP.
- O SQL da produção da Anatel produz o mesmo resultado do script PHP, mais os passos exclusivos dela.

## Alternativas consideradas e tradeoffs

### A. Manter as Solicitações como estrutura separada

Não exige migração nem mudança de tela. Mantém duas estruturas paralelas de acompanhamento, com telas, gravação, respostas e cálculo de situação duplicados. Rejeitada por decisão do proprietário em 2026-11-30.

### B. Converter na 3.1.0 e remover as tabelas de Solicitação na mesma versão

Decisão da ADR-RI-002. Deixa o banco sem tabela morta, mas a origem dos dados convertidos passa a existir só no backup. Rejeitada por decisão do proprietário em 2026-12-01. Também exigiria a trava de `documento`, `unidade` e `usuario` descrita no contexto.

### C. Manter as tabelas e as chaves estrangeiras e limpar as linhas antigas nas exclusões do módulo

O módulo volta a ter acesso mínimo às três tabelas de Solicitação com chave estrangeira para Demanda ou Controle, só para apagar as linhas antigas da Demanda ou do Controle excluído. A atualização não remove estrutura com chave estrangeira para o core e roda sem travá-lo. Não cobre a exclusão de unidade e de usuário pelo core.

### D. Manter as tabelas e as chaves estrangeiras, sem código de Solicitação

A exclusão de Demanda e de Controle ligados a uma Solicitação antiga falha com erro de banco. Rejeitada por decisão do proprietário em 2026-12-01.

### E. Manter as tabelas e remover as chaves estrangeiras delas

Decisão da ADR-RI-004. Não bloqueia exclusão nenhuma, mas a remoção das chaves estrangeiras exige a trava de `documento`, `unidade` e `usuario`, que não passou na sustentação em horário comercial. Rejeitada por decisão do proprietário em 2026-12-02.

### F. Apagar na 3.1.0 os dados das tabelas de Solicitação

Resolve as exclusões só com `DELETE`, sem trava do core e sem código novo, mas a origem dos dados convertidos passa a existir só no backup. Rejeitada por decisão do proprietário em 2026-12-02.

### G. Remover as chaves estrangeiras numa janela de manutenção

Mantém a decisão da ADR-RI-004 com os agendamentos e o acesso ao SEI parados. Rejeitada por decisão do proprietário em 2026-12-02: a produção da Anatel não tem janela para a 3.1.0.

### H. Na conversão, copiar as unidades próprias da Solicitação no script PHP

Rejeitada por decisão do proprietário em 2026-11-30: a cópia das unidades próprias fica só no SQL da produção da Anatel.

### I. Copiar as Informações Complementares da Demanda para o Detalhamento no script PHP

Rejeitada por decisão do proprietário em 2026-11-30: a cópia fica só no SQL da produção da Anatel.

### J. Controle convertido concluído com a Situação vazia

Decisão da ADR-RI-003. Cria Controle concluído sem Situação, que o Salvar da Demanda reabre. Rejeitada por decisão do proprietário em 2026-12-01, depois da validação em tela.

### K. Salvar da Demanda mantém a conclusão do Controle sem Situação

Muda a regra de conclusão para todos os Controles, inclusive os futuros. Rejeitada por decisão do proprietário em 2026-12-01.

### L. Controle convertido concluído recebe a Situação que conclui o fluxo no Tipo de Controle dele

Decisão da ADR-RI-004, mantida. Segue a regra que o módulo já usa desde a 3.0.0. Depende das Situações cadastradas em cada Tipo de Controle.

## Decisão e justificativa

Alternativas C e L, por decisão do proprietário em 2026-12-02.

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

Depois da conversão, o `instalarv310()` remove só a chave estrangeira de `md_ri_tipo_reiteracao`, que referencia apenas `md_ri_tp_ctrl_demanda`, do módulo. As chaves estrangeiras de `md_ri_resposta_reiteracao`, `md_ri_rel_reit_unid` e `md_ri_rel_reit_doc` ficam no banco. As quatro tabelas, as chaves primárias, os dados e as sequências ficam sem uso pelas telas, como origem consultável da conversão. O dicionário de dados mantém as quatro tabelas na 3.1.0, com as chaves estrangeiras e a marcação de que saem na 3.2.0.

Na exclusão de Demanda e de Controle sobre a Demanda, o módulo apaga antes as linhas da Demanda ou do Controle excluído em `md_ri_resposta_reiteracao`, `md_ri_rel_reit_unid` e `md_ri_rel_reit_doc`, nessa ordem. O acesso a essas tabelas usa classes BD mínimas, sem tela, marcadas com `TODO:` de remoção na 3.2.0, e só age quando a tabela existe, porque bases que executaram o script anterior desta release já não têm as chaves estrangeiras.

O `instalarv310()` também remove as 8 tabelas legadas substituídas na 3.0.0, por decisão do proprietário em 2026-12-02. Elas não têm chave estrangeira para `documento` nem para `usuario`, mas `md_ri_rel_crit_cad_unid` referencia `unidade`, e as demais referenciam `cidade`, `uf`, `serie`, `tipo_procedimento`, `tipo_contato` e `md_ri_cadastro`. No SQL da produção da Anatel, essa remoção roda com `lock_wait_timeout` curto, depois da conversão e da versão, e pode ser repetida sozinha se o tempo limite vencer.

A versão 3.2.0 remove as quatro tabelas de Solicitação, as sequências e as classes BD mínimas. A remoção exige um momento sem transação aberta em `documento`, `unidade` e `usuario`, e roda com `lock_wait_timeout` curto e repetição.

DTO, BD, RN, INT, telas e ícones de Solicitação, fora as classes BD mínimas, continuam fora do módulo na 3.1.0. O `instalarv310()` do script SIP remove os recursos das telas que saem. O checkbox Solicitações do cadastro do Tipo de Controle de Demandas e a coluna `md_ri_tp_ctrl_demanda.sin_ocultar_solicitacoes` também saem; o checkbox Referências continua.

A produção da Anatel recebe um SQL que repete o que os scripts SIP e SEI da 3.1.0 fazem e acrescenta dois passos exclusivos dela, executados logo após a migração das Solicitações: a cópia de `md_ri_rel_reit_unid` para as unidades do Controle gerado e a cópia das Informações Complementares para o Detalhamento do Controle criado pela 3.0.0.

A decisão atende aos critérios porque preserva cada Solicitação como Controle, mantém a origem dos dados no banco durante a 3.1.0, roda a atualização sem trava exclusiva de `documento`, `unidade` e `usuario`, impede que a exclusão de Demanda e de Controle falhe pelas chaves estrangeiras mantidas e deixa o script PHP igual para todas as bases.

## Consequências

### Favoráveis

- A atualização da 3.1.0 roda em horário comercial sem travar as tabelas do core mais usadas.
- A Demanda tem uma só estrutura de acompanhamento, e as telas de Solicitação saem do módulo.
- O Controle convertido concluído mostra a Situação que explica a conclusão e não é reaberto pelo Salvar.
- A origem de cada dado convertido continua no banco durante a 3.1.0, sem depender de backup.
- Com as chaves estrangeiras mantidas, as tabelas de Solicitação não passam a apontar para registros excluídos.

### Desfavoráveis

- O módulo mantém na 3.1.0 três classes BD mínimas de uma estrutura sem tela, e a 3.2.0 precisa removê-las.
- A exclusão de unidade e de usuário pelo core, com vínculo numa Solicitação antiga, falha com erro de banco. O SEI costuma desativar esses registros em vez de excluí-los.
- A remoção das tabelas de Solicitação na 3.2.0 continua exigindo a trava de `documento`, `unidade` e `usuario`. Limpar as tabelas antes não evita a trava.
- A remoção das 8 tabelas legadas pode vencer o tempo limite em base com transação longa em `unidade` ou `md_ri_cadastro`, e então precisa ser repetida.
- Desenvolvimento e homologação ficam sem as chaves estrangeiras e sem as tabelas legadas, diferentes da produção da Anatel até a 3.2.0.
- A Situação do Controle convertido é escolhida por regra, não pela área de negócio.
- Em base cujo Tipo de Controle não tem Situação que conclui o fluxo, o Controle convertido fica concluído sem Situação e pode ser reaberto pelo Salvar.
- Nas bases que usam o script PHP, a Solicitação com unidade própria vira Controle sem Unidades Responsáveis.
- Os documentos das Solicitações entram nos Documentos da Demanda, e os demandantes deles passam a ser conferidos no Salvar.
- O SQL da produção da Anatel precisa acompanhar cada mudança dos scripts SIP e SEI da 3.1.0.
- A conversão não é desfeita por script: voltar atrás exige restaurar o banco anterior à 3.1.0.

## Verificação

A decisão é aceita com estas evidências: testes PHPUnit da exclusão de Demanda e de Controle com linhas nas tabelas de Solicitação e sem as tabelas, vistos falhando com uma cópia quebrada e passando com o código real; testes PHPUnit da migração, com as chaves estrangeiras de `md_ri_resposta_reiteracao`, `md_ri_rel_reit_unid` e `md_ri_rel_reit_doc` mantidas; o SQL de produção executado na sustentação até o fim, sem espera de trava; e a exclusão de uma Demanda com Solicitação antiga numa cópia local da sustentação. Os resultados ficam no merge request da versão 3.1.0, que cita esta ADR.

## Gatilhos de revisão

- Início da versão 3.2.0, que remove as tabelas de Solicitação e as classes BD mínimas.
- Erro de banco na exclusão de unidade ou de usuário pelo core por vínculo numa Solicitação antiga.
- Base com Tipo de Controle sem Situação que conclui o fluxo e com Solicitações respondidas.
- Pedido da área de negócio para outra Situação nos Controles convertidos.
- Pedido de outra instituição para preservar as unidades próprias das Solicitações.

## Referências

- ADR substituída: [ADR-RI-004](ADR-RI-004-controle-convertido-com-situacao.md).
- Dicionário de dados do módulo: [tabelas](../../../dicionario_dados/controle-de-demandas/dicionario_tabelas.md) e [colunas](../../../dicionario_dados/controle-de-demandas/dicionario_colunas.md).
- [README do módulo](../../../../fontes/sei/src/main/php/sei/web/modulos/relacionamento-institucional/README.md).
- Script SEI do módulo: [`sei_atualizar_versao_modulo_relacionamento_institucional.php`](../../../../fontes/sei/src/main/php/sei/scripts/sei_atualizar_versao_modulo_relacionamento_institucional.php), método `instalarv310()`.
- Script SIP do módulo: [`sip_atualizar_versao_modulo_relacionamento_institucional.php`](../../../../fontes/sei/src/main/php/sip/scripts/sip_atualizar_versao_modulo_relacionamento_institucional.php), método `instalarv310()`.
- SQL de atualização da produção da Anatel: `docs/planos/relacionamento-institucional/sql-producao-anatel-v310-sei.sql`.
