# Conferência de DB03, DB07 e DB09

## Delimitação e percursos

1. Registre módulo, commit, base e destino quando houver comparação, lado, versão pretendida e sistemas de banco aplicáveis. Confira o mapa em `.agents/references/mapa-modulos-scripts.md`. Resolva a tabela física pelo DTO, confirme BD, SQL próprio, RN e integrações. Separe alias, relacionamento lógico e coluna da tabela. Preserve declarações incompatíveis com arquivo e linha.
2. Execute o auditor habitual. Para cada lado, rode o rastreamento desde a instalação. Repita com a versão de origem de cada percurso suportado. Comandos a partir da raiz, substituindo os exemplos pelo alvo.

```bash
python .agents/skills/sei-verificacao-banco-dados/rastrear.py fontes/sei/src/main/php/sei/web/modulos/correios --lado sei --detalhar
python .agents/skills/sei-verificacao-banco-dados/rastrear.py fontes/sei/src/main/php/sei/web/modulos/correios --lado sip --detalhar
python .agents/skills/sei-verificacao-banco-dados/rastrear.py fontes/sei/src/main/php/sei/scripts/sei_atualizar_versao_modulo_correios.php --origem 2.4.0 --detalhar
```

3. Confira a ordem do `switch` cumulativo ou de `setArrVersoes`, auxiliares chamados, interrupções, parâmetros, filtros, versão registrada e condições por banco. Use a chave do roteiro, inclusive curingas literais quando houver. Em `versoes`, preserve etapas sem DDL. Em `operacoes`, acompanhe nomes antes e depois, linha, versão, condição e dependentes. Com `--origem`, `estado_origem` mostra a fotografia no fim da versão indicada e a trilha passa a conter as etapas seguintes. Para inspecionar outra fotografia, repita com a respectiva origem. Consulte o histórico do Git quando faltar a criação inicial.
4. Trate a saída como reconstrução estática. O extrator reconhece o subconjunto de SQL e chamadas InfraPHP dos roteiros cobertos pelos testes. Ele não interpreta PHP arbitrário. Abra cada `lacuna` e cada condição relevante na origem. Separe caminhos alternativos, confira saltos e métodos sem suporte e descarte comandos inalcançáveis com prova. Verifique efeitos de renomeações, colisões e remoções em cascata no banco alvo. Sem base, registre o intervalo coberto. Uma ausência no extrator não comprova ausência na estrutura.
5. Confira `limites` em cada etapa alcançável, inclusive objetos temporários e depois excluídos. Na análise vigente use `vigente` e `colunas_longas`. Um passo incompatível continua relevante se o percurso passar por ele. Não conte a coluna removida como atual.

## Fontes físicas

Use somente acesso de leitura já autorizado, no esquema identificado. Registre data, produto, versão, compatibilidade, codificação, esquema lógico e visibilidade. Separe versão declarada no parâmetro de instalação, versão inferida da estrutura e versão pretendida. Preserve grafia e regras de comparação do alvo. Analise cada lado e esquema em separado.

- Para dump fornecido, acrescente `--dump estrutura.sql --esquema nome`. Leia como texto. Registre origem, data, dialeto, versão e `dump_sha256`. Confira alterações posteriores à criação, delimitadores, troca de esquema e `lacunas_dump`. Nunca restaure ou execute conteúdo. Use apenas dump estrutural, sem dados ou segredos.
- Para catálogo, acrescente `--catalogo` e envie pela entrada padrão um array JSON de linhas estruturais. Cada linha contém tipo, tabela dona, nome físico, colunas em ordem, tabela de destino e colunas de destino em ordem. As listas podem vir como arrays ou como texto separado por vírgulas. Para sequências, informe a tabela associada. Mantenha objetos homônimos de tipos distintos. Exemplo de formato parcial.

```json
[["tabela","t","t",[],"",[]],["coluna","t","id",[],"",[]],["fk","t","fk_t","id","p","id"],["indice","t","fk_t",["id"],"",[]]]
```

- Em MySQL 8, use o SELECT de `references/catalogo-mysql.sql` com o cliente já autorizado, no esquema selecionado. Transmita o resultado em memória como JSON, sem imprimir o catálogo bruto. Confira limites de `GROUP_CONCAT`, avisos de truncamento, índices invisíveis, expressões e prefixos. O marcador de coluna `!` exige conferência manual. Confira separadamente restrições CHECK, objetos de outros esquemas e geradores fora da convenção `seq_`. Para outros bancos, levante metadados equivalentes. Consulte `InfraMetaBD.php` nos métodos `obterTabelas`, `obterColunasTabela`, `obterConstraints`, `obterColunasConstraints`, `obterIndices` e `obterSequencias` e confirme o que esses métodos omitem ou normalizam.
- Confirme estado, ordem e posição dos componentes, inclusive FKs de entrada externas, índices automáticos e explícitos, chaves alternativas e nomes gerados. Nunca consulte dados de negócio. Não persista catálogo bruto, dump, credenciais ou host. Relate apenas estrutura saneada relevante.
- Quando houver duas fontes, passe ambas e confronte cada uma em `comparacao` e, com versão de origem, `comparacao_origem`. Investigue divergências sem escolher a fonte mais favorável. Confira também tabelas retiradas do módulo e objetos fora das tabelas reconhecidas. Falta de visibilidade, dump parcial ou ausência de uma coluna em `ausente_em` requer registro da limitação. Sem fonte física, restrinja a conclusão ao DDL demonstrado.

## Decisão por objeto

**DB03.** A tabela funcional e a coluna admitem até 26 caracteres. Confira também cada nome efetivo até 30 bytes na codificação do destino. Compare `acima_de_30` com o histórico mesmo quando a coluna for curta. Não fabrique nomes por concatenação. Em `colunas_longas`, confira os vínculos de cada fonte e as sequências associadas à tabela. Só a segunda passada da revisão pode conceder ressalva a coluna ASCII de 27 a 30 bytes comprovadamente legada, sem agravamento, colisão ou excesso relacionado. Se a prova necessária estiver incompleta, identifique a lacuna.

**DB07.** Confira o nome declarado da chave primária na sua própria linha contra `pk_<tabela>`, inclusive após renomeação. DB01 é independente. Quando o catálogo expõe apenas `PRIMARY`, confira as colunas em ordem e use o DDL para o nome.

**DB09.** Compare `cobertura_fk` por fonte. Em `InfraMetaBD::adicionarChaveEstrangeira`, o sexto argumento omitido ou verdadeiro prevê índice homônimo. Falso exige outra prova. Valor dinâmico exige rastreamento. Confira tabelas incluídas, FKs ignoradas e comparação com a PK em `processarIndicesChavesEstrangeiras`. Siga reaproveitamento, renomeação e exclusão de redundantes em `criarIndice`. A ordenação interna de `prepararColunasComparacao` não demonstra a ordem física. Exija todas as colunas da FK na sequência inicial do índice e confira as regras do banco. Separe cobertura de nome convencional. Uma lista vazia representa cobertura não demonstrada até conferir a visibilidade da fonte e os caminhos de geração.

### Relações de DTO e versões

Consulte `relacoes_db09` e `W001` na auditoria do módulo. Para `inversa`, confirme a FK da tabela relacionada e o índice na proprietária. Para `logica_no_ddl`, exija ambas as tabelas e colunas no roteiro e ausência de FK correspondente nos dois sentidos. Uma FK da mesma coluna para outro destino não comprova esse vínculo. Inclua destinos externos e tabelas sem o prefixo do módulo. Preserve o aviso bruto e documente a decisão por fonte. Falta de prova não justifica criar um índice.

Em `CREATE TABLE` e `ALTER TABLE ... ADD`, confira também `REFERENCES` na coluna. Uma declaração sem nome continua identificável pelas extremidades e pela ocorrência. Confirme se o produto e a versão aplicam a restrição. Só o catálogo ou dump suficiente permite concluir sobre o estado físico. Aplique a mesma análise de nome e cobertura a FKs encontradas apenas na estrutura observada.

Para cada fonte, informe `--banco mysql`, `oracle`, `postgresql` ou `sqlserver` conforme o produto identificado. Execute separadamente se os produtos divergirem. A seleção resolve desvios simples `if ... instanceof Infra...` com `else` direto. Inspecione condições aninhadas, indiretas e métodos auxiliares. Sem produto identificado, confira `alternativas` e `lacunas`. A origem ambígua não gera marco.

Em `vigente` e `estado_origem`, separe `criacao`, `ultima_alteracao` e `nome_desde`. Renomear mantém a origem, mas muda a data do par físico. Excluir e recriar inicia outra ocorrência. Em `marcos`, `versao` e `linha` identificam a introdução do par atual confirmado na fonte, não a última alteração de tipo. A revisão usa esses dados em `versoes.py`. A presença de um objeto não comprova a aplicação integral da etapa nem a execução do DML do SIP.
