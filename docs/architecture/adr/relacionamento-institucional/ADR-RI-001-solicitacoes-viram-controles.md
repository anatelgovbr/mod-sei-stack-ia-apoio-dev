# ADR-RI-001: Solicitações passam a ser Controles sobre a Demanda

- Status: descontinuada
- Data: 2026-12-01
- Proprietário: desenvolvedor responsável pela versão 3.1.0 do Controle de Demandas
- Participantes afetados: área de negócio do Controle de Demandas, usuários internos que registram Solicitações e respostas, administradores do SEI que aplicam a release do módulo, equipe que executa o SQL de atualização na produção da Anatel
- Escopo: módulo `relacionamento-institucional` (Controle de Demandas), versão 3.1.0: tabelas `md_ri_rel_reit_doc`, `md_ri_rel_reit_unid`, `md_ri_resposta_reiteracao`, `md_ri_tipo_reiteracao`, `md_ri_ctrl_demanda`, `md_ri_rel_ctrl_dem_unid`, `md_ri_tipo_demanda`, `md_ri_rel_cad_doc` e `md_ri_resposta`; coluna `md_ri_tp_ctrl_demanda.sin_ocultar_solicitacoes` e checkbox Solicitações do cadastro do Tipo de Controle de Demandas; `instalarv310()` do script SEI; botão e telas de Solicitação de `md_ri_cadastro.php`; SQL de atualização da produção da Anatel. O módulo não tem pasta em `docs/requisitos-ancorados/`, então nenhum requisito ancorado é afetado.
- Substitui: nenhuma
- Substituída por: ADR-RI-002

## Contexto

Na versão 3.0.0, uma Demanda (`md_ri_cadastro`) tem duas estruturas para acompanhar o que precisa ser respondido. O Controle sobre a Demanda (`md_ri_ctrl_demanda`) tem Tipo de Demanda, prazo, unidades responsáveis, respostas em `md_ri_resposta` e conclusão. A Solicitação (`md_ri_rel_reit_doc`, chamada de reiteração no legado) é um documento ligado a um Controle pai, com Tipo de Solicitação próprio (`md_ri_tipo_reiteracao`), prazo, unidades próprias (`md_ri_rel_reit_unid`) e respostas em outra tabela (`md_ri_resposta_reiteracao`). As duas estruturas têm telas, gravação e leitura de situação separadas.

Em 2026-11-30, o proprietário decidiu que as Solicitações deixam de existir e que toda Solicitação vira Controle sobre a Demanda na versão 3.1.0, a mesma que remove as tabelas legadas da 3.0.0 e passa a ocultar botões por Tipo de Controle. A produção da Anatel e a sustentação estão na 3.0.0. Na sustentação, em 2026-11-30, havia 5759 Solicitações, com 6070 respostas; 5731 delas tinham unidade própria, e só 3157 dos 6834 pares de unidade coincidiam com as unidades do Controle pai.

A decisão é arquitetural porque muda qual estrutura do módulo responde pelo acompanhamento de uma solicitação recebida e porque migra dados de produção: desfazer depois exige separar de novo os Controles gerados, as respostas copiadas e os documentos incluídos na Demanda. Há também uma restrição externa: a produção da Anatel não executa o script PHP de atualização, só um SQL equivalente.

## Critérios da decisão

- Toda Solicitação existente continua visível, com documento, prazo, respostas e situação, depois da 3.1.0.
- A Demanda passa a ter uma única estrutura de acompanhamento, com uma tela, uma gravação e um cálculo de situação.
- A release 3.1.0 é a mesma para todas as bases que usam o módulo; o que é exclusivo da Anatel fica fora do script PHP.
- O SQL da produção da Anatel produz o mesmo resultado do script PHP, mais os passos exclusivos dela.
- A migração não perde a origem: cada dado copiado pode ser ligado à Solicitação de onde veio enquanto as tabelas de Solicitação existirem.

## Alternativas consideradas e tradeoffs

### A. Manter as Solicitações como estrutura separada

Não exige migração nem mudança de tela. Mantém duas estruturas paralelas de acompanhamento, com telas, gravação, respostas e cálculo de situação duplicados. O checkbox que oculta o botão de Solicitações por Tipo de Controle, previsto para a 3.1.0, só esconderia a tela, sem mudar os dados existentes nem a duplicidade. Rejeitada por decisão do proprietário em 2026-11-30.

### B. Converter cada Solicitação em Controle sobre a Demanda na 3.1.0

Cada Solicitação gera um Controle no mesmo cadastro, com o documento dela como documento principal, o Tipo de Solicitação convertido em Tipo de Demanda do mesmo Tipo de Controle, o prazo, o usuário e as respostas. A tela passa a ter uma só estrutura. Exige migração no script e no SQL de produção e muda o conjunto de documentos da Demanda. Adotada.

### C. Na conversão, copiar as unidades próprias da Solicitação no script PHP

Preservaria as unidades de `md_ri_rel_reit_unid` em todas as bases. Rejeitada por decisão do proprietário em 2026-11-30: no script PHP, a Solicitação com unidade própria gera Controle sem Unidades Responsáveis, e só a Solicitação sem unidade própria herda as do Controle pai. A cópia das unidades próprias fica só no SQL da produção da Anatel.

### D. Copiar as Informações Complementares da Demanda para o Detalhamento no script PHP

Levaria o campo `md_ri_cadastro.informacoes_complementares`, que deixa de ser usado, para o Detalhamento do Controle criado pela 3.0.0 em todas as bases. Rejeitada por decisão do proprietário em 2026-11-30: a cópia fica só no SQL da produção da Anatel.

## Decisão e justificativa

Na versão 3.1.0, toda Solicitação passa a ser um Controle sobre a Demanda. O `instalarv310()` do script SEI cria, para cada registro de `md_ri_rel_reit_doc`, um Controle em `md_ri_ctrl_demanda` no mesmo cadastro, com:

- o documento da Solicitação como documento principal, incluído também nos Documentos da Demanda (`md_ri_rel_cad_doc`);
- o Tipo de Demanda correspondente ao Tipo de Solicitação, no mesmo Tipo de Controle;
- o prazo e a data final de resposta da Solicitação;
- a identificação "Solicitação do documento" seguida do número SEI do documento;
- o usuário da Solicitação;
- conclusão quando a Solicitação tem resposta, com a data da última resposta;
- Resumo, Detalhamento, Unidade Coordenadora e Situação vazios;
- as unidades do Controle pai quando a Solicitação não tem unidade própria, e nenhuma unidade quando tem.

As respostas de `md_ri_resposta_reiteracao` são copiadas para `md_ri_resposta`, ligadas ao novo Controle. O botão e as telas de Solicitação saem da 3.1.0, junto com as leituras que ainda consultam as tabelas de Solicitação. Essas tabelas ficam sem uso até a versão seguinte, porque são a origem do SQL da produção da Anatel. O checkbox Solicitações do cadastro do Tipo de Controle de Demandas e a coluna `md_ri_tp_ctrl_demanda.sin_ocultar_solicitacoes` também saem da 3.1.0, porque o botão que eles ocultavam deixa de existir; o checkbox Referências continua.

A produção da Anatel recebe um SQL que repete o que os scripts SIP e SEI da 3.1.0 fazem e acrescenta dois passos exclusivos dela, executados logo após a migração das Solicitações e antes de qualquer remoção de tabela de Solicitação: a cópia de `md_ri_rel_reit_unid` para as unidades do Controle gerado e a cópia das Informações Complementares para o Detalhamento do Controle criado pela 3.0.0.

A decisão atende aos critérios porque preserva cada Solicitação como Controle, com documento, prazo, respostas e situação, deixa a Demanda com uma única estrutura de acompanhamento e mantém o script PHP igual para todas as bases, com os passos exclusivos da Anatel só no SQL dela. O mapeamento campo a campo e a ordem dos passos ficam na documentação do módulo e no dicionário de dados.

## Consequências

### Favoráveis

- A Demanda tem uma só estrutura de acompanhamento, e o código de Solicitação sai do módulo.
- Respostas, prazos e conclusão das Solicitações passam a entrar no mesmo cálculo de situação dos Controles.
- O script PHP fica igual para todas as bases.

### Desfavoráveis

- Nas bases que usam o script PHP, a Solicitação com unidade própria vira Controle sem Unidades Responsáveis.
- Os documentos das Solicitações entram nos Documentos da Demanda, e os demandantes deles passam a ser conferidos no Salvar. Na sustentação, isso soma 3139 demandantes em 2515 cadastros.
- Até o SQL rodar na produção da Anatel, cada Salvar de Demanda legada apaga as Informações Complementares. O defeito não será corrigido, porque o campo deixa de ser usado.
- O SQL da produção da Anatel precisa acompanhar cada mudança dos scripts SIP e SEI da 3.1.0.
- A conversão não é desfeita por script: voltar atrás exige restaurar o banco anterior à 3.1.0.

## Verificação

A decisão é aceita com estas evidências: testes PHPUnit da migração em `tests/unit/`, vistos falhando com uma cópia quebrada e passando com o código real; o script PHP executado numa cópia do banco local e o SQL de produção executado em outra cópia, com o resultado comparado tabela a tabela e as contagens conferidas contra os números da sustentação; e smoke em tela pelo usuário, com uma Demanda que tinha Solicitações respondidas e sem resposta. Os resultados ficam no merge request da versão 3.1.0, que cita esta ADR.

## Gatilhos de revisão

- Base com Solicitação sem Controle pai ou com Tipo de Solicitação sem Tipo de Controle.
- Pedido de outra instituição para preservar as unidades próprias das Solicitações.
- Pedido para manter o histórico das Solicitações como estrutura própria.
- Remoção das tabelas de Solicitação na versão seguinte à 3.1.0.

## Referências

- Dicionário de dados do módulo: [tabelas](../../../dicionario_dados/controle-de-demandas/dicionario_tabelas.md) e [colunas](../../../dicionario_dados/controle-de-demandas/dicionario_colunas.md).
- [README do módulo](../../../../fontes/sei/src/main/php/sei/web/modulos/relacionamento-institucional/README.md).
- Script SEI do módulo: [`sei_atualizar_versao_modulo_relacionamento_institucional.php`](../../../../fontes/sei/src/main/php/sei/scripts/sei_atualizar_versao_modulo_relacionamento_institucional.php), método `instalarv310()`.
- Passos exclusivos da produção da Anatel: passo 10 de `docs/planos/relacionamento-institucional/sql-producao-anatel-v310-sei.sql`.
