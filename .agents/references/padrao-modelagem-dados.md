# Padrão de Modelagem de Dados SEI

Referência consolidada para nomenclatura, tipos, chaves, sequências e regras
comuns de scripts de atualização/instalação em módulos SEI/SIP.
Combina o manual SEI-Módulos v5.0 com orientações adicionais do projeto.

---

## Naming e limites

- **Limite para tabelas e colunas**: **26 caracteres** (limite absoluto — os 4 chars restantes
  até o cap Oracle de 30 são reservados para prefixos de objetos derivados: `seq_`, `fk_`, `iNN_`).
- **Limite físico**. Confira cada identificador, inclusive índices, constraints e sequências, em até 30 bytes na codificação do banco.
- Usar apenas letras minúsculas, números e sublinhado.
- Usar singular; suprimir preposições; separar termos por sublinhado.
- O capítulo 5 exige descrição negocial da tabela e de cada coluna no metadado `comment`. Confira o catálogo ou um dump com metadados. `InfraMetaBD` não grava esse campo. O projeto exige também `@table` e `@column` no DTO persistido. Essas tags não comprovam o metadado físico (DB12).
  - Colunas de status multi-valorado: documentar as opções (ex.: `P=Processo, G=Doc. Gerado`).

---

## Tabelas

| Padrão | Uso |
|--------|-----|
| `md_<sigla>_<funcao>` | tabela funcional comum |
| `md_<sigla>_adm_<funcao>` | tabela de administração |
| `md_<sigla>_rel_<entidade_a>_<entidade_b>` | relacionamento N:N |
| `md_<sigla>_tipo_<entidade>` | conjunto de valores (lookup) |
| `seq_md_<sigla>_<funcao>` | controle de sequencial (nome derivado por `InfraDTO::getStrNomeSequenciaNativa()`; criada no script com `criarSequencialNativa()`) |

- `<sigla>`: identifica o módulo — **até três letras** em novos nomes (ex: `ri`, `pet`, `lit`).
- C1, linha 15, recomenda `md` seguido de até três letras. A stack aplica esse padrão a novos artefatos. Para sigla atípica de módulo existente, confirme a convenção e a evidência de legado antes de exigir renomeação. Números podem integrar o nome da entidade. Preserve abreviações documentadas. O prefixo vale para tabela criada pelo módulo: DTO do módulo pode projetar tabela do core.
- Use substantivos, sem verbos. Em conjuntos de valores, indique o tipo de conjunto antes da entidade, como `tipo_pedido`. O prefixo `adm_` é convenção local. Confira singular e preposições por termo. O final em s pede revisão semântica, como em `pais`.
- Para N:N, o padrao e `md_<sigla>_rel_<entidade_a>_<entidade_b>`.
- Se a tabela representar um conceito forte do dominio, o nome pode refletir esse conceito em vez do formato `rel_*_*`, desde que permaneça claro e dentro do limite de tamanho. Antes de nomear ou revisar, aplique DB02 de `sei-verificacao-banco-dados/references/padroes-manual-md.md`.

Exemplos:
- `md_ri_cadastro`, `md_ri_tipo_resposta`, `md_ri_rel_cad_cidade`, `seq_md_ri_cadastro`

---

## Colunas

C5, linhas 46–51, recomenda `sin_`, `sta_`, `dta_`, `dth_` e `din_`. Os prefixos `dbl_`, `str_` e `num_` são convenção local opcional: coluna de texto ou número pode usar só o nome do campo, como `nome` e `codigo`.

| Prefixo semântico | Significado | Valores |
|-------------------|-------------|---------|
| `sin_` | sinalizador booleano | `S` / `N` |
| `sta_` | status multi-valorado | documentar opções |
| `dta_` | data | — |
| `dth_` | data/hora | — |
| `din_` | dinheiro | `Din` |
| `dbl_` | decimal sem milhar, quando adotado pelo módulo | `Dbl` |
| `str_` | texto | — |
| `num_` | número inteiro | — |

- **PK gerada por sequência nativa ou InfraSequencia**: `id_<nome_tabela_completo>` (ex.: `md_ri_restaurante` -> `id_md_ri_restaurante`)
- **PK também FK**. Repita o nome da PK de origem em cada posição da chave, salvo papéis distintos documentados. Para FK simples fora da PK, a repetição é convenção local. Confira a referência real.
- **Limite derivado**. Para PK gerada, `id_<tabela>` também cabe em 26 caracteres. A tabela nesse caso cabe em 23. Confira cada nome físico em até 30 bytes.
- **N:N**. Use nome tradicional ou conceitual conforme DB02 e prefira PK composta pelas duas FKs de origem. O capítulo 5, linhas 31–33, admite o conceito forte comprovado. Valide o tamanho separadamente.
- **Exclusão lógica**. Use `sin_ativo char(1)` com `S`/`N`. O default `S` é convenção local. A presença da coluna sozinha não comprova configuração de exclusão lógica.
- **Busca textual**: para modelar ou alterar uma coluna `idx_<entidade>`, aplique a seção [Coluna derivada para busca textual](padrao-metodos-crud-infraphp.md#coluna-derivada-para-busca-textual).

## DTO, PK e FK

Implemente ou herde `getStrNomeTabela()` e `montar()` públicos e invocáveis sem argumentos conforme `InfraDTO.php`, 140–146. Retorne `null` para DTO não persistido. Na montagem, use `adicionarAtributo(prefixo, nome)` para valor transitório, `adicionarAtributoTabela(prefixo, nome, coluna)` para coluna própria e `adicionarAtributoTabelaRelacionada(prefixo, nome, colunaRelacionada, tabelaRelacionada)` para projeção de outra tabela.

Confira a unicidade de `nome` entre os atributos, inclusive os relacionados. O prefixo de tipo não distingue dois atributos chamados `Inicio`. Declare `SinAtivo` na coluna `sin_ativo` antes de configurar a exclusão lógica.

Declare `configurarPK(atributo, tipo)` sobre um atributo da tabela. Use `TIPO_PK_INFORMADO` para ID fornecido, `TIPO_PK_SEQUENCIAL` para InfraSequencia e `TIPO_PK_NATIVA` para sequência nativa. Para exclusão lógica, `configurarExclusaoLogica('SinAtivo', 'N')` equivale à chamada sem argumentos. Em `configurarFK(atributo, tabela, coluna, tipo, filtro)`, use um atributo já declarado. O capítulo 4, linhas 106–116, cita `adicionarAtributo` e `adicionarAtributoTabelaRelacionada`. No exemplo do próprio capítulo, a FK parte de uma coluna da tabela principal declarada com `adicionarAtributoTabela`. Para gerar a junção, confira a coluna SQL da origem. Um atributo transitório declarado apenas com `adicionarAtributo` carece dessa coluna. Confira a tabela e o alias exatos em ambas as chamadas. O vínculo de consulta por si só não comprova FK física. Em dúvida, aplique B5 de `checklist-seguranca.md`.

```php
$this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdSerie', 'id_serie');
$this->adicionarAtributoTabelaRelacionada(InfraDTO::$PREFIXO_STR, 'NomeSerie', 'nome', 'serie');
$this->configurarFK('IdSerie', 'serie', 'id_serie', InfraDTO::$TIPO_FK_OPCIONAL, InfraDTO::$FILTRO_FK_ON);
```

A FK obrigatória padrão gera INNER JOIN. A opcional gera LEFT JOIN. Com filtro ON padrão, o registro principal permanece quando a série falta ou não atende ao filtro. Com WHERE, um predicado como `serie.nome = 'Ofício'` elimina também registros sem série. Em dois papéis, qualifique cada campo e use o mesmo alias na projeção e na FK.

**Junção encadeada.** C4, linhas 99–116, permite usar um atributo relacionado como origem da próxima junção. Em `trf4/julgamento/dto/ColegiadoComposicaoDTO.php`, linhas 30, 40, 41 e 56–57, `IdCargo` liga a tabela principal a `cargo`. O campo `IdTituloCargo` de `cargo` liga a `titulo`. A projeção de `AbreviaturaTitulo` usa esse caminho. Confira cada origem até a tabela principal. Em `InfraDTO.php`, linhas 405–440, a montagem carrega as dependências de cada junção.

```php
$this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdCargo', 'id_cargo');
$this->adicionarAtributoTabelaRelacionada(InfraDTO::$PREFIXO_NUM, 'IdTituloCargo', 'id_titulo', 'cargo');
$this->adicionarAtributoTabelaRelacionada(InfraDTO::$PREFIXO_STR, 'AbreviaturaTitulo', 'abreviatura', 'titulo');
$this->configurarFK('IdCargo', 'cargo', 'id_cargo', InfraDTO::$TIPO_FK_OPCIONAL);
$this->configurarFK('IdTituloCargo', 'titulo', 'id_titulo', InfraDTO::$TIPO_FK_OPCIONAL);
```

### Valores, projeção e ordenação

`set<Atributo>` define o valor para INSERT, SET de UPDATE ou WHERE de consulta. `get` lê o valor, `isSet` verifica a configuração e `unSet` a desfaz. `unSetTodos()` limpa todos os valores. Em consulta, o segundo argumento usa uma constante de `InfraDTO`. Igualdade é padrão.

- `InfraDTO::$OPER_IGUAL`, `InfraDTO::$OPER_DIFERENTE`, `InfraDTO::$OPER_LIKE`, `InfraDTO::$OPER_NOT_LIKE`.
- `InfraDTO::$OPER_MAIOR`, `InfraDTO::$OPER_MENOR`, `InfraDTO::$OPER_MAIOR_IGUAL`, `InfraDTO::$OPER_MENOR_IGUAL`.
- `InfraDTO::$OPER_IN` e `InfraDTO::$OPER_NOT_IN` exigem arrays não vazios. Para autocomplete e índice de busca, consulte `padrao-metodos-crud-infraphp.md`.

`ret` seleciona o atributo para retorno, `isRet` verifica e `unRet` remove. `retTodos()` exclui relacionados por padrão, salvo DTO composto. `retTodos(true)` inclui relacionados. `unRetTodos()` limpa a projeção. Em scripts antigos, declare os retornos explicitamente.

`setOrd` define a ordem na sequência de configuração. `getOrd` lê a direção, `isOrd` verifica a configuração e `unOrd` a remove. `unOrdTodos()` limpa a ordenação. Coloque o critério principal primeiro.

```php
$objDocumentoDTO->setNumIdSerie([18, 20], InfraDTO::$OPER_IN);
$objDocumentoDTO->retStrNomeSerie();
$objDocumentoDTO->retStrNumero();
$objDocumentoDTO->setOrdStrNomeSerie(InfraDTO::$TIPO_ORDENACAO_ASC);
$objDocumentoDTO->setOrdStrNumero(InfraDTO::$TIPO_ORDENACAO_DESC);
```

Antes de usar `consultar`, demonstre os três resultados em teste. Zero registros retorna `null`, um retorna o DTO e múltiplos geram exceção. Use `listar` quando houver vários resultados esperados.

### Regras de vínculo

- Em DTOs InfraPHP, `adicionarAtributoTabelaRelacionada(...)` deve vir acompanhado da configuracao explicita da FK correspondente com `configurarFK(...)`, e o parametro `strNome` segue o formato `<campo><tabela relacionada>` (ex.: `NomeSerie`, `SiglaOrgao`), conforme Manual SEI Cap. 4.
- Use `InfraDTO::$TIPO_FK_OBRIGATORIA` quando a relacao for obrigatoria e `InfraDTO::$TIPO_FK_OPCIONAL` quando a relacao puder ser nula.
- Use `InfraDTO::$FILTRO_FK_ON` como padrao; reserve `InfraDTO::$FILTRO_FK_WHERE` para casos em que o filtro deva ser aplicado apos o join.

### Prefixos de atributo (`InfraDTO::$PREFIXO_*`) e formatos obrigatórios

Use sempre as constantes de `InfraDTO` (nunca strings literais) ao adicionar atributos. As 10 constantes declaradas em `fontes/sei/src/main/php/infra/infra_php/InfraDTO.php` (linhas 95–104) são:

| Constante | Valor | Uso | Formato obrigatório |
|---|---|---|---|
| `InfraDTO::$PREFIXO_NUM` | `'Num'` | Número inteiro | — |
| `InfraDTO::$PREFIXO_STR` | `'Str'` | Texto | — |
| `InfraDTO::$PREFIXO_DTA` | `'Dta'` | Data | `dd/mm/aaaa` |
| `InfraDTO::$PREFIXO_DTH` | `'Dth'` | Data e hora | `dd/mm/aaaa hh:mm:ss` |
| `InfraDTO::$PREFIXO_BOL` | `'Bol'` | Booleano | — |
| `InfraDTO::$PREFIXO_DBL` | `'Dbl'` | Decimal (sem milhar) | `999999,99` |
| `InfraDTO::$PREFIXO_DIN` | `'Din'` | Monetário (com milhar) | `999.999,99` |
| `InfraDTO::$PREFIXO_BIN` | `'Bin'` | Binário | — |
| `InfraDTO::$PREFIXO_OBJ` | `'Obj'` | Objeto (ex.: DTO relacionado) | — |
| `InfraDTO::$PREFIXO_ARR` | `'Arr'` | Array | — |

**Por que os formatos de data e número são obrigatórios:** o core espera padrão brasileiro e converte por manipulação de string sem detectar formato ISO/US.
- `InfraMySqli::gravarData()` (`InfraMySqli.php`, linhas 957–981) exige comprimento 10 (`DTA`) ou 19 (`DTH`) e fatia por posição fixa (`substr`); uma data ISO como `2026-12-26` tem 10 caracteres, passa na validação e é corrompida silenciosamente para `2-26-6--20`.
- `InfraUtil::prepararDin()` (`InfraUtil.php`, linhas 380–385) remove todos os `.` e troca `,` por `.`; enviar `100.50` remove o ponto e grava `10050` silenciosamente (multiplica por 100).
- `InfraUtil::prepararDbl()` (`InfraUtil.php`, linhas 370–373) apenas troca `,` por `.`; por isso `DBL` não admite separador de milhar com ponto.

---

## Tipos (portabilidade multi-SGBD)

C5, 62–75, recomenda tipos SQL-99 para portabilidade. Confira os limites dos helpers em `padrao-scripts-release.md` e o subconjunto da v1 em `sei-gerador-crud/references/mapeamento-tipos-e-widgets.md`.

| Tipo | Uso e condições |
|---|---|
| `integer`, `smallint` | Inteiros com sinal, normalmente de 32 e 16 bits |
| `numeric(p,s)`, `decimal(p,s)` | Ao criar `numeric`, informe a precisão total p e a escala s, mesmo quando s for zero. Use numeric para dinheiro. Decimal admite precisão maior |
| `float(p)`, `double` | Ponto flutuante simples e duplo, com faixa e precisão dependentes do banco. Double tem precisão igual ou superior |
| `blob`, `clob` | Dados binários e caracteres, com unidade de tamanho dependente do banco |
| `char(n)`, `varchar(n)` | Texto fixo e variável. Evite char acima de 1000. Os helpers locais limitam a 255 e 4000 |
| `date`, `time(p)`, `timestamp(p)` | Data física YYYY-MM-DD, hora hh:mm:ss.nnn e combinação das duas. Frações normalmente de 0 a 6 casas. Na entrada do DTO, use os formatos brasileiros acima |
| `boolean` | Verdadeiro ou falso. Para sinalizadores SEI use S/N |

Evite tipos proprietários como `money` e `text` no DDL manual. O helper de texto grande escolhe o equivalente por banco. Para PK grande, confira a coluna da própria chave e use `true` no terceiro argumento de `criarSequencialNativa`.
---

## Chaves e índices (naming)

| Objeto | Padrão | Exemplo |
|--------|--------|---------|
| Chave primária | `pk_<tabela>` | `pk_md_ri_filme` |
| Chave estrangeira | `fk_<tabela_filha>_<referencia>`, sem o prefixo `md_<sigla>_` na referência | `fk_md_ri_rel_fa_filme` |
| Chave alternativa | `ak_<tabela>_<campo(s)>` | `ak_md_ri_filme_titulo` |
| Índice que não representa FK | `iNN_<tabela>`, com `NN` de `01` a `99` | `i01_md_ri_filme` |
| Índice que representa FK | o nome da FK | `fk_md_ri_rel_fa_filme` |

- Use abreviações quando necessário para manter nomes de FK e índice em até 30 caracteres e 30 bytes na codificação do banco. A proprietária e a referência podem ser abreviadas, e a correspondência fica documentada: em `fk_md_ri_rel_fa_filme`, `fa` abrevia `filme_ator`.
- Com duas FKs para a mesma tabela, acrescente o papel da coluna local, como `fk_md_abc_item_unidade_orig`.

---

## Sequências / auto-incremento

O InfraPHP usa o padrao `seq_<tabela_funcional>` para sequences nativas.
Para PK nativa, comprove a criação da sequência correspondente. Para PK sequencial via InfraSequencia, confira o controle em `infra_sequencia`.
**Tabelas N:N com PK composta não usam sequence.**

DTOs que usam `seq_<tabela_funcional>` devem configurar a PK com
`InfraDTO::$TIPO_PK_NATIVA`. `InfraDTO::$TIPO_PK_SEQUENCIAL` consulta a tabela
`infra_sequencia` pelo nome da tabela sem o prefixo `seq_`, portanto nao e o
tipo correto para o padrao `seq_<tabela>`.

No script SEI, a sequence é criada com `BancoSEI::getInstance()->criarSequencialNativa('seq_md_xx_entidade', 1)`, que funciona nos quatro bancos. Criar, remover e ajustar o próximo valor: `.agents/references/padrao-scripts-release.md`, seções "Sequence / auto-incremento", "Remover sequence" e "Ajustar o próximo valor de uma sequence".

---

## Tipos InfraMetaBD (para DDL em scripts)

Os métodos `tipo*()` da `InfraMetaBD`, o tipo que cada um gera em cada banco e o limite de tamanho de cada um estão em `.agents/references/padrao-scripts-release.md`, seções "Objeto obrigatório" e "Criar tabela".

---

## Scripts de atualização/instalação SEI/SIP

### Princípios gerais

- Gere scripts incrementais por versão. Não pule versões sem rota explícita de migração.
- Atualize apenas scripts já mapeados para módulos existentes em `.agents/references/mapa-modulos-scripts.md`.
- Mantenha idempotência sempre que possível: consulte antes de criar relações, recursos, menus, seeds e parâmetros.
- `atualizarNumeroVersao()` deve ser a última ação funcional de cada `instalarv*`.

### Naming aplicado a scripts

- As seções `Naming e limites` e `Chaves e índices (naming)` acima são a fonte única para nomes e limites de tabela, coluna, índice, FK e sequence.

### Regras multibanco e helpers do core

- Prefira os tipos de `InfraMetaBD::tipo*()` para manter portabilidade entre MySQL, SQL Server, Oracle e PostgreSQL.
- Use `InfraMetaBD` para alterar colunas, criar/remover PK, FK e índices.
- Use SQL bruto apenas quando o core não oferecer abstração equivalente. O caso principal é `CREATE TABLE`.
- Crie sequence com `criarSequencialNativa()`, inclusive em script que já ramifica por banco para sequence.
- Siga os padrões multibanco de `.agents/references/padrao-scripts-release.md` para tipo da coluna de FK, FK nas colunas da PK, coluna `NOT NULL` em tabela com dados, alteração ou exclusão de coluna com FK ou índice, troca de tipo de coluna com dados, remoção e ajuste de sequence, checagem de existência, índice único, opção de nulidade em minúsculas, `setBolValidarIdentificador(true)` e leitura e gravação de dados no script.

### Preferência por funções do core

- Prefira `adicionarColuna`, `alterarColuna`, `adicionarChavePrimaria`, `adicionarChaveEstrangeira`, `criarIndice` e `processarIndicesChavesEstrangeiras`.
- Prefira RN/DTO/BD do core para seed inicial e atualização de parâmetros quando a abstração já existir.
- Prefira `consultar` ou `contar` antes de cadastrar qualquer dado que precise ser idempotente.

### Guardrails de geração

- Não use SQL bruto para `ALTER TABLE`, PK, FK ou índice quando houver helper do core.
- Não gere sequence para tabela N:N com PK composta.
- Não duplique índice de FK quando `adicionarChaveEstrangeira()` já o cria por padrão.
- Gere `tipoNumero()` e `tipoNumeroGrande()` sem argumento: os dois métodos não recebem parâmetro.
- Para efeitos colaterais e transação, seguir `AGENTS.md` na seção `Padrão Transacional Obrigatório`.

### Responsabilidade por lado

- Script SEI: DDL, schema, sequence, seed técnico, parâmetros e integrações internas.
- Script SIP: recursos, perfis, menus, auditoria, vínculos e parâmetros do SIP.
- Não leve validações de ativação do SEI para `sip/scripts/*`.
- Não use script SIP para DDL estrutural do módulo SEI fora de casos explicitamente previstos.

### Checklist antes de gerar scripts

- Confirmar módulo, versão atual e versão alvo.
- Confirmar se o impacto é SEI, SIP ou ambos.
- Confirmar nomes de tabela, coluna, FK, PK, índice e sequence dentro dos limites.
- Confirmar se a tabela precisa ou não de sequence.
- Confirmar seeds iniciais e sua idempotência.
- Confirmar se há parâmetros, recursos, perfis, menus ou auditoria envolvidos.
- Confirmar o helper do core mais específico disponível.

### Checklist após gerar scripts

- Rodar `php -l` no(s) script(s) alterado(s).
- Rodar `python3 .agents/skills/sei-verificacao-banco-dados/audit.py --input <script> --mode release_check` no artefato PHP gerado/alterado quando houver DDL.
- Revisar se o `switch` incremental ficou correto.
- Revisar se `atualizarNumeroVersao()` é a última ação funcional.
- Validar naming e modelagem com as ferramentas do projeto.
- Conferir o DDL gerado contra cada padrão multibanco de `.agents/references/padrao-scripts-release.md` que se aplica a ele.

### Pontos a confirmar antes de automatizar mais

- Existência de helper superior ao SQL direto para vinculação de auditoria no SIP.

> Para padrões completos de código dos métodos `instalarv*` (DDL, FKs, boilerplate SIP),
> consultar: `.agents/references/padrao-scripts-release.md`

> Para regras de auditoria de modelagem (DB01–DB15 no DDL e DB01–DB16 com DTO), com verificações automáticas e manuais,
> consultar: `.agents/skills/sei-verificacao-banco-dados/references/padroes-manual-md.md`


## Portabilidade entre bancos

Regras do manual que valem para todo script de instalação e atualização. Erro aqui passa no banco de desenvolvimento e quebra o release no banco do cliente.

- **Comprimento de coluna**: `tipoTextoVariavel(n)` vai até **4000** e `tipoTextoFixo(n)` até **255**; texto maior usa `tipoTextoGrande()`. Acima desses valores, pelo menos um dos quatro bancos recusa a coluna; o limite de cada banco está em `.agents/references/padrao-scripts-release.md`, seção "Criar tabela".
- **Sequences**: são usadas quando o DTO declara o tipo de chave primária nativa. Dependendo do banco, a sequence é implementada como tabela ou como sequence real, então o script não pode assumir uma das duas formas.
- **Funções de banco**: em script de instalação e atualização, usar os métodos da `InfraMetaBD` e o `criarSequencialNativa` do `BancoSEI` em vez de DDL escrita à mão, conforme a seção "Regras multibanco e helpers do core". O manual (cap. 5) cita `/infra/InfraBD.php`, mas os métodos de DDL ficam na `InfraMetaBD`; a `InfraBD` é a classe base das BDs, com o acesso por DTO.

### Bind de campos CLOB em `executarSql`

A assinatura é `executarSql($strSql, $arrCamposBind = null)` nos quatro bancos, e devolve o número de registros afetados. O formato do segundo parâmetro e a marcação do campo no SQL mudam de um banco para outro: no Oracle, o array é indexado pelo nome do marcador, como `[':txt' => $strTexto]` para `values (:txt)`.

No Oracle, texto com mais de 4000 bytes escrito direto no SQL falha (ORA-01704), e a gravação em coluna `tipoTextoGrande()` exige bind. MySQL, SQL Server e PostgreSQL aceitam esse texto direto no SQL.

Para gravar texto longo no script, use DTO e BD: a `InfraBD` monta o bind de cada banco. Em SQL escrito à mão, ramifique por banco, com bind no ramo Oracle.

## Nomenclatura de tabela, regras do manual

- **Sem verbos.** Nao usar verbo para designar nome de tabela. Priorizar substantivo, com o prefixo do modulo.
- **Clareza dentro de 26 caracteres.** O nome representa a entidade de forma clara dentro do limite. Abreviar so quando o nome completo nao couber, e de forma consistente entre tabelas do mesmo modulo.
- **Conjunto de valores.** Tabela que representa conjunto de valores relacionados a uma entidade recebe prefixo proprio, para distingui-la da tabela da entidade.
