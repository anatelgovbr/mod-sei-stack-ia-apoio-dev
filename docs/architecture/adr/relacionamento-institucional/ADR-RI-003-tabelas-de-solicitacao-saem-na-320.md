# ADR-RI-003: Solicitações passam a ser Controles sobre a Demanda e as tabelas de Solicitação ficam até a 3.2.0

- Status: descontinuada
- Data: 2026-12-01
- Proprietário: desenvolvedor responsável pela versão 3.1.0 do Controle de Demandas
- Participantes afetados: área de negócio do Controle de Demandas, usuários internos que registram Solicitações e respostas, administradores do SEI que aplicam a release do módulo, equipe que executa o SQL de atualização na produção da Anatel
- Escopo: módulo `relacionamento-institucional` (Controle de Demandas), versões 3.1.0 e 3.2.0: tabelas `md_ri_rel_reit_doc`, `md_ri_rel_reit_unid`, `md_ri_resposta_reiteracao`, `md_ri_tipo_reiteracao`, `md_ri_ctrl_demanda`, `md_ri_rel_ctrl_dem_unid`, `md_ri_tipo_demanda`, `md_ri_rel_cad_doc` e `md_ri_resposta`; chaves estrangeiras das quatro tabelas de Solicitação; sequências `seq_md_ri_rel_reit_doc`, `seq_md_ri_rel_reit_unid`, `seq_md_ri_resposta_reiteracao` e `seq_md_ri_tipo_reiteracao`; coluna `md_ri_tp_ctrl_demanda.sin_ocultar_solicitacoes` e checkbox Solicitações do cadastro do Tipo de Controle de Demandas; botão e telas de Solicitação de `md_ri_cadastro.php`; tela de administração Tipos de Solicitação; recursos SIP dessas telas; `instalarv310()` dos scripts SEI e SIP; SQL de atualização da produção da Anatel; dicionário de dados do módulo. O módulo não tem pasta em `docs/requisitos-ancorados/`, então nenhum requisito ancorado é afetado.
- Substitui: ADR-RI-002
- Substituída por: ADR-RI-004

## Contexto

Na versão 3.0.0, uma Demanda (`md_ri_cadastro`) tem duas estruturas para acompanhar o que precisa ser respondido. O Controle sobre a Demanda (`md_ri_ctrl_demanda`) tem Tipo de Demanda, prazo, unidades responsáveis, respostas em `md_ri_resposta` e conclusão. A Solicitação (`md_ri_rel_reit_doc`, chamada de reiteração no legado) é um documento ligado a um Controle pai, com Tipo de Solicitação próprio (`md_ri_tipo_reiteracao`), prazo, unidades próprias (`md_ri_rel_reit_unid`) e respostas em outra tabela (`md_ri_resposta_reiteracao`).

Em 2026-11-30, o proprietário decidiu que toda Solicitação vira Controle sobre a Demanda na versão 3.1.0 (ADR-RI-001). Em 2026-12-01, decidiu remover as tabelas de Solicitação já na 3.1.0 (ADR-RI-002). No mesmo dia, depois da implementação, o proprietário decidiu manter as tabelas de Solicitação na 3.1.0 e removê-las na 3.2.0. Esta ADR substitui a ADR-RI-002 e repete o que dela continua valendo.

As quatro tabelas de Solicitação têm chaves estrangeiras para tabelas do módulo (`md_ri_cadastro`, `md_ri_ctrl_demanda`, `md_ri_tp_ctrl_demanda`, `md_ri_tipo_resposta` e entre si) e do core do SEI (`documento`, `unidade` e `usuario`). Na 3.0.0, o código de Solicitação tratava essas ligações antes de cada exclusão. Na 3.1.0, esse código sai do módulo. Com as chaves estrangeiras mantidas, a exclusão de um Controle pai, de um Tipo de Controle de Demandas, de um Tipo de Resposta ou de uma Demanda que tinha Solicitação falharia com erro de banco, e o mesmo valeria para a exclusão de documento, unidade ou usuário no core.

A produção da Anatel e a sustentação estão na 3.0.0. Na sustentação, em 2026-11-30, havia 5759 Solicitações, com 6070 respostas. A produção da Anatel não executa o script PHP de atualização, só um SQL equivalente.

## Critérios da decisão

- Toda Solicitação existente continua visível, com documento, prazo, respostas e situação, depois da 3.1.0.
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

### C. Converter na 3.1.0, manter as tabelas e as chaves estrangeiras e restaurar o código que trata as Solicitações nas exclusões

Mantém a integridade referencial das tabelas de Solicitação. Exige devolver ao módulo DTO, BD, RN e as verificações de exclusão de Controle, Tipo de Controle, Tipo de Resposta e Demanda, para uma estrutura que não tem mais tela. Essas verificações apagariam ou bloqueariam por causa de dados que só existem como origem da conversão. Não cobre a exclusão de documento, unidade e usuário pelo core.

### D. Converter na 3.1.0, manter as tabelas e as chaves estrangeiras, sem código de Solicitação

Não exige nenhuma remoção na 3.1.0. A exclusão de registros ligados a uma Solicitação antiga falha com erro de banco, no módulo e no core.

### E. Converter na 3.1.0, manter as tabelas e remover as chaves estrangeiras delas

As tabelas ficam como cópia somente leitura dos dados de origem, sem bloquear exclusão nenhuma. Exige remover as chaves estrangeiras das quatro tabelas na 3.1.0, e as linhas delas podem passar a apontar para registros já excluídos. A remoção das tabelas na 3.2.0 fica mais simples, porque nenhuma chave estrangeira precisa sair antes.

### F. Na conversão, copiar as unidades próprias da Solicitação no script PHP

Rejeitada por decisão do proprietário em 2026-11-30: no script PHP, a Solicitação com unidade própria gera Controle sem Unidades Responsáveis, e só a Solicitação sem unidade própria herda as do Controle pai. A cópia das unidades próprias fica só no SQL da produção da Anatel.

### G. Copiar as Informações Complementares da Demanda para o Detalhamento no script PHP

Rejeitada por decisão do proprietário em 2026-11-30: a cópia fica só no SQL da produção da Anatel.

## Decisão e justificativa

Alternativa E, por decisão do proprietário em 2026-12-01.

Na versão 3.1.0, toda Solicitação passa a ser um Controle sobre a Demanda. O `instalarv310()` do script SEI cria, para cada registro de `md_ri_rel_reit_doc`, um Controle em `md_ri_ctrl_demanda` no mesmo cadastro, com:

- o documento da Solicitação como documento principal, incluído também nos Documentos da Demanda (`md_ri_rel_cad_doc`);
- o Tipo de Demanda correspondente ao Tipo de Solicitação, no mesmo Tipo de Controle;
- o prazo e a data final de resposta da Solicitação;
- a identificação "Solicitação do documento" seguida do número SEI do documento;
- o usuário da Solicitação;
- conclusão quando a Solicitação tem resposta, com a data da última resposta;
- Resumo, Detalhamento, Unidade Coordenadora e Situação vazios;
- as unidades do Controle pai quando a Solicitação não tem unidade própria, e nenhuma unidade quando tem.

As respostas de `md_ri_resposta_reiteracao` são copiadas para `md_ri_resposta`, ligadas ao novo Controle, e as Informações Adicionais da Solicitação passam para o Controle gerado. A conversão pode rodar de novo sem duplicar.

Depois da conversão, o mesmo `instalarv310()` remove as chaves estrangeiras de `md_ri_resposta_reiteracao`, `md_ri_rel_reit_unid`, `md_ri_rel_reit_doc` e `md_ri_tipo_reiteracao`. As quatro tabelas, as chaves primárias, os dados e as sequências ficam no banco, sem uso pelo módulo, como origem consultável da conversão. A versão 3.2.0 remove as quatro tabelas e as sequências. O dicionário de dados mantém as quatro tabelas na 3.1.0, com a marcação de que saem na 3.2.0.

DTO, BD, RN, INT, telas e ícones de Solicitação continuam fora do módulo na 3.1.0. O `instalarv310()` do script SIP remove os recursos das telas que saem. O checkbox Solicitações do cadastro do Tipo de Controle de Demandas e a coluna `md_ri_tp_ctrl_demanda.sin_ocultar_solicitacoes` também saem; o checkbox Referências continua.

A produção da Anatel recebe um SQL que repete o que os scripts SIP e SEI da 3.1.0 fazem e acrescenta dois passos exclusivos dela, executados logo após a migração das Solicitações: a cópia de `md_ri_rel_reit_unid` para as unidades do Controle gerado e a cópia das Informações Complementares para o Detalhamento do Controle criado pela 3.0.0.

A decisão atende aos critérios porque preserva cada Solicitação como Controle, deixa a Demanda com uma única estrutura de acompanhamento, mantém a origem dos dados no banco durante a 3.1.0 sem bloquear exclusões e mantém o script PHP igual para todas as bases, com os passos exclusivos da Anatel só no SQL dela.

## Consequências

### Favoráveis

- A Demanda tem uma só estrutura de acompanhamento, e o código de Solicitação sai do módulo.
- Respostas, prazos e conclusão das Solicitações passam a entrar no mesmo cálculo de situação dos Controles.
- A origem de cada dado convertido continua no banco durante a 3.1.0, sem depender de backup.
- Nenhuma exclusão do módulo ou do core falha por causa das tabelas de Solicitação.

### Desfavoráveis

- Quatro tabelas e quatro sequências ficam sem uso durante a 3.1.0, e a 3.2.0 precisa removê-las.
- Sem chaves estrangeiras, linhas das tabelas de Solicitação podem apontar para documento, unidade, usuário, Controle, Tipo ou Demanda já excluídos.
- Nas bases que usam o script PHP, a Solicitação com unidade própria vira Controle sem Unidades Responsáveis.
- Os documentos das Solicitações entram nos Documentos da Demanda, e os demandantes deles passam a ser conferidos no Salvar. Na sustentação, isso soma 3139 demandantes em 2515 cadastros.
- Até o SQL rodar na produção da Anatel, cada Salvar de Demanda legada apaga as Informações Complementares. O defeito não será corrigido, porque o campo deixa de ser usado.
- O SQL da produção da Anatel precisa acompanhar cada mudança dos scripts SIP e SEI da 3.1.0.
- A conversão não é desfeita por script: voltar atrás exige restaurar o banco anterior à 3.1.0.

## Verificação

A decisão é aceita com estas evidências: testes PHPUnit da migração em `tests/unit/`, vistos falhando com uma cópia quebrada e passando com o código real; o script PHP executado numa cópia do banco local, com a conferência de que as tabelas de Solicitação continuam com os dados e sem chaves estrangeiras; o SQL de produção executado em outra cópia, com o resultado comparado tabela a tabela e as contagens conferidas contra os números da sustentação; e smoke em tela pelo usuário, com uma Demanda que tinha Solicitações respondidas e sem resposta e a exclusão do Controle pai de uma Solicitação. Os resultados ficam no merge request da versão 3.1.0, que cita esta ADR.

## Gatilhos de revisão

- Início da versão 3.2.0, que remove as tabelas de Solicitação.
- Base com Solicitação sem Controle pai ou com Tipo de Solicitação sem Tipo de Controle.
- Pedido de outra instituição para preservar as unidades próprias das Solicitações.

## Referências

- ADR substituída: `docs/architecture/adr/relacionamento-institucional/ADR-RI-002-solicitacoes-viram-controles-sem-tabelas.md`.
- Dicionário de dados do módulo: [tabelas](../../../dicionario_dados/controle-de-demandas/dicionario_tabelas.md) e [colunas](../../../dicionario_dados/controle-de-demandas/dicionario_colunas.md).
- [README do módulo](../../../../fontes/sei/src/main/php/sei/web/modulos/relacionamento-institucional/README.md).
- Script SEI do módulo: [`sei_atualizar_versao_modulo_relacionamento_institucional.php`](../../../../fontes/sei/src/main/php/sei/scripts/sei_atualizar_versao_modulo_relacionamento_institucional.php), método `instalarv310()`.
- Script SIP do módulo: [`sip_atualizar_versao_modulo_relacionamento_institucional.php`](../../../../fontes/sei/src/main/php/sip/scripts/sip_atualizar_versao_modulo_relacionamento_institucional.php), método `instalarv310()`.
- Passos exclusivos da produção da Anatel: passo 10 de `docs/planos/relacionamento-institucional/sql-producao-anatel-v310-sei.sql`.
