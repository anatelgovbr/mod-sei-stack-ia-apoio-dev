# Padrões de Modelagem de Dados — Manual TRF4

Este documento consolida as 15 regras de modelagem de dados extraídas dos manuais
oficiais de desenvolvimento SEI/SIP — especificamente `sei_modulos_manual_dev_5_padrao_modelagem_de_dados.md`
e seções relevantes de `sei_modulos_manual_dev_4_infraphp.md`.

Todas as regras são quoting direto ou interpretação fiel do manual.
Cada regra inclui: identificador, severidade, base oficial, descrição e exemplo.

---

## Regras de Nomenclatura (Gerais)

### DB01: Nome de Tabela: `md_<sigla>_<entidade>`
**Severidade:** Erro
**Base:** Manual SEI MD §Tabelas (linha 25-33)

Nomes de tabelas devem:
- Usar prefixo `md_<instituicao/modulo>`
- Usar apenas substantivos (sem verbos)
- Estar no singular
- Usar minúsculas e sublinhado para separar palavras
- Suprimir preposições
- Limite de 26 caracteres

**Conforme:**
- `md_abc_pedido`
- `md_ri_restaurante`
- `md_ri_tp_ctrl_demanda`

**Não conforme:**
- `md_abc_pedidos` (plural)
- `md_abc_criar_pedido` (verbo)
- `md_abc_tipo_controle_de_demanda` (excede 26)

A `seq_tarefa` é a sequence da tabela `tarefa` do core, que o módulo recria depois de cadastrar tarefa com id calculado (K8 de `sei-verificacao-tarefa`). O auditor não a trata como tabela do módulo.

---

### DB02. Nome de relacionamento N:N

O Manual de Desenvolvimento, capítulo 5, seção Tabelas, admite duas formas. Aplique o mesmo critério no contrato, no DTO, no DDL e na segunda passada da revisão.

1. Identifique os dois papéis pelo contrato ou pelas FKs que formam a PK. Uma FK composta conta como um vínculo. Elimine aliases de consulta. Duas FKs para a mesma tabela podem ter papéis diferentes. Duas FKs isoladas ou a contagem de colunas da PK não demonstram N:N. Informe os papéis de uma relação declarada com chave substituta.
2. Aceite `md_<sigla>_rel_<a>_<b>` com as entidades sem prefixo, em qualquer ordem, como `md_abc_rel_pedido_item`. Confira nomes compostos inteiros. Documente papéis ou abreviações usados como componentes. O trecho `_rel_` em posição arbitrária não basta.
3. Para nome conceitual, exija em conjunto **termo de domínio documentado**, **efeito próprio do vínculo** e **correspondência com o nome físico**. Registre a fonte com linha ou seção, o que muda ao retirar o vínculo mantendo as entidades e como cada abreviação identifica o conceito. Consulte README, dicionário, DTO, contrato confirmado ou regra de uso. Tela, `sin_ativo`, prefixo `map_` ou declaração genérica não bastam. Não mantenha lista de exceções.
4. Aceite o conceito comprovado sem ressalva. O exemplo `md_abc_administrador_sistema` passa em DB02 quando o papel confere a administração do sistema. DB03 continua aplicável aos 28 caracteres. Um vínculo simples comprovado como `md_abc_pedido_item` gera `E002` se o nome tradicional falhar. Evidência incompleta gera `W009`. Se as fontes divergirem, suspenda a decisão e consulte o desenvolvedor.

#### Contexto em memória

O agente confere o significado e as fontes antes de chamar `audit.run_audit(caminho, mode=modo, escopo=escopo, provas=provas)` ou `audit.db02_contrato(contrato, escopo, provas)`. Use o módulo Python da skill de banco. O modo `pre_generate` aceita arquivos de modelagem. Para JSON de CRUD, use o adaptador de contrato. A execução isolada pode retornar pendência. Repita a chamada com a prova para obter a decisão final.

```python
escopo = ("abc", "sei", "1.0")
provas = {(*escopo, "md_abc_administrador_sis"): {
    "papeis": {"id_usuario": "usuario", "id_sistema": "sistema"},
    "fonte": "Manual de Desenvolvimento, capítulo 5, Tabelas. Contrato de exemplo, seção Acesso.",
    "termo": "Administrador do sistema",
    "efeito": "Retirar o vínculo revoga a administração deste sistema.",
    "nome": "administrador_sis",
    "correspondencia": "administrador designa o papel e sis abrevia sistema",
}}
```

Restrinja a prova ao módulo, lado, versão, tabela e colunas locais com seus destinos. Para associação simples, informe `papeis`, `fonte` e `simples` com a justificativa que descarta o conceito. Para abreviação tradicional, informe `papeis`, `fonte`, `nome`, `componentes` com as duas partes e `correspondencia`. Registre conflito com `divergencia=True`. Resolva a pendência antes de fechar a modelagem. Consulte `db02` por entidade para obter classe, motivo e arquivos.

---

### DB03: Limite de 26 caracteres
**Severidade:** Erro
**Base:** Manual SEI MD §Regras Gerais (linha 8-13)

Nomes de tabelas e colunas limitados a **máximo 26 caracteres**.
Reservar 4 caracteres para prefixos (`seq_`, `fk_`, `i01_`, etc.)
isso evita atingir o limite de 30 do Oracle para nomes de elementos.

**Conforme:**
- `md_ri_tp_ctrl_demanda` (22 chars)

**Não conforme:**
- `md_abc_tipo_controle_de_demanda` (34 chars)
- `md_ri_restaurante_cardapio` (28 chars)

---

### DB15: Formato do nome: minúsculas + sublinhado + sem preposições
**Severidade:** Aviso
**Base:** Manual SEI MD §Regras Gerais (linha 14-17)

- Usar apenas letras minúsculas
- Separar palavras com `_` (sublinhado)
- Suprimir preposições (de, da, do, em, etc.)

**Conforme:** `md_abc_data_vencimento`
**Não conforme:** `md_abc_data_de_vencimento`

---

## Regras de Colunas

### DB04: PK Sequencial: `id_md_<sigla>_<entidade>`
**Severidade:** Erro
**Base:** Manual SEI MD §Colunas (linha 49-52)

Chaves primárias sequenciais devem usar prefixo `id` seguido do nome
da tabela **completo** (com prefixo `md_`).

**Conforme:**
- `id_md_abc_pedido`
- `id_md_ri_restaurante`
- `id_md_ri_rel_cardapio_prato`

**Não conforme:**
- `id_pedido` (falta prefixo md_)
- `id_md_abc` (nome da tabela incompleto)

Para **PKs que usam FK** (chave composta), manter a nomenclatura
igual à chave primária de origem:
- `id_md_abc_tabela_a`
- `id_md_abc_tabela_b`

No DTO, todas as colunas da PK composta usam `TIPO_PK_INFORMADO`. A tabela
de relacionamento com PK composta não possui sequence.

---

### DB06: `sin_ativo` em entidades com exclusão lógica
**Severidade:** Erro
**Base:** Manual SEI MD §Colunas (linha 69)

Para **exclusão lógica**, utilizar o campo `sin_ativo` do tipo `char(1)`
com valor default `'S'` (ativo).

No InfraPHP, isso é configurado via `configurarExclusaoLogica('SinAtivo', 'N')`.

**Conforme:**
```php
$this->configurarExclusaoLogica('SinAtivo', 'N');
// E a coluna correspondente:
$this->adicionarAtributoTabela(InfraDTO::$PREFIXO_STR, 'SinAtivo', 'sin_ativo');
```

**Não conforme:**
- Entidade com `configurarExclusaoLogica()` mas sem coluna `sin_ativo`
- Coluna `sin_ativo` com tipo diferente de `char(1)`

---

## Regras de Constraints

### DB07: PK constraint: `pk_<nome>`
**Severidade:** Erro
**Base:** Manual SEI MD §Chave Primária (linha 94-99)

Constraint de chave primária deve usar prefixo `pk_` seguido do nome da entidade.

**Conforme:**
- `pk_md_abc_pedido`
- `pk_md_ri_restaurante`

**Não conforme:**
- `pk_md_abc` (nome incompleto)
- `PK_md_abc_pedido` (maiúscula)

---

### DB05: FK constraint: `fk_md_<sigla>_<ent>_<ref>`
**Severidade:** Erro
**Base:** Manual SEI MD §Chave Estrangeira (linha 110-114)

FK constraint deve usar prefixo `fk_md_<sigla>` seguido do nome da entidade
que possui a FK e do nome da entidade referenciada, **sem** o prefixo `md_<sigla>`
na referência.
O nome completo da constraint usa apenas letras minúsculas, números e sublinhado.

**Conforme:**
- `fk_md_abc_item_pedido` (item referencia pedido)
- `fk_md_ri_rel_cardapio_prato_restaurante`
- `fk_md_ri_rel_cardapio_prato_cardapio`

**Não conforme:**
- `fk_item_pedido` (falta prefixo md_)
- `fk_md_abc_item_md_abc_pedido` (referência tem prefixo redundante)
- `fk_md_abc_item_md_pedido` (referência tem prefixo partial)

---

### DB11: AK constraint: `ak_<nome>_<campos>`
**Severidade:** Aviso
**Base:** Manual SEI MD §Chave Alternativa (linha 102-107)

Constraints unique (chaves candidatas) devem usar prefixo `ak_` seguido do
nome da entidade e dos campos que a compõem.

**Conforme:**
- `ak_md_abc_pedido_codigo`
- `ak_md_ri_restaurante_cnpj`

**Não conforme:**
- `ak_md_abc` (sem campos)
- `unique_md_abc_pedido_codigo` (prefixo errado)

---

## Regras de Índices e Sequences

### DB09: Índice em colunas FK
**Severidade:** Aviso
**Base:** Manual SEI MD §Índices (linha 117-131)

Índices que **não** representam FKs devem usar prefixo `i(01-99)_` seguido
do nome da entidade. Para FKs, usar o mesmo nome da constraint de FK.

**Conforme:**
- `fk_md_abc_item_pedido` (índice para FK — mesmo nome)
- `i01_md_abc_pedido`
- `i02_md_abc_pedido`

**Não conforme:**
- FK sem índice correspondente
- Índice com nome diferente da constraint FK

---

### DB10: Sequence naming: `seq_<tabela_funcional>`
**Severidade:** Aviso
**Base:** Manual SEI MD §Sequências (linhas 108-138)

Toda sequence deve usar o prefixo exclusivo `seq_` seguido do **nome integral da tabela funcional associada** (`seq_<tabela_funcional>`), refletindo `InfraDTO::getStrNomeSequenciaNativa()` (`'seq_' . $this->getStrNomeTabela()`).

Como tabelas funcionais de módulo já possuem o prefixo `md_<sigla>_` (DB01) e até 26 caracteres (DB03), em módulos o resultado natural é `seq_md_<sigla>_<entidade>` (até 30 caracteres).

**Conforme:**
- `seq_md_abc_pedido` (para a tabela `md_abc_pedido`)
- `seq_md_ri_restaurante` (para a tabela `md_ri_restaurante`)
- `seq_tarefa` (para a tabela `tarefa` do core)

**Não conforme:**
- `seq_pedido` (para a tabela `md_abc_pedido`: omite parte do nome integral da tabela funcional)
- `md_abc_seq_pedido` (prefixo invertido)
- `seq_md-abc-pedido` (hífens)
- `sequence_md_abc_pedido` (prefixo incorreto)

**Importante:** O prefixo `seq_` é anteposto ao nome integral da tabela funcional e não substitui `md_<sigla>_`. As regras DB01, DB03 e DB10 são independentes e complementares. Exceções conhecidas: `seq_tarefa` do core (`SEQUENCIAS_DO_CORE`) e overrides explícitos de `getStrNomeSequenciaNativa()` em DTOs legados (ex.: abreviações `seq_md_ri_*` para caber no limite Oracle de 30 caracteres).

---

## Regras de Tipos e Comentários

### DB08: Tipos SQL-99 (sem money/text)
**Severidade:** Erro
**Base:** Manual SEI MD §Tipos de Dados (linha 71-91)

Apenas tipos definidos pelo padrão SQL-99 (SQL3). Evitar tipos proprietários.

**Tipos recomendados:**
- `integer` — inteiros com sinal
- `smallint` — inteiros pequenos
- `numeric(p,s)` — decimais com precisão fixa
- `decimal(p,s)` — precisão maior que numeric
- `varchar(n)` — tamanho variável
- `char(n)` — tamanho fixo
- `date`, `time(p)`, `timestamp(p)`
- `boolean`, `blob`, `clob`

**Proibidos:**
- `money` — tipo proprietário
- `text` — tipo variável sem limite (não padrão)
- `serial` — shortcut PostgreSQL, não portátil
- `identity` — shortcut SQL Server, não portátil

**Conforme:**
- `numeric(10,2)` para valores monetários
- `varchar(100)` para nomes

**Não conforme:**
- `money(10,2)` (não é SQL-99)
- `text` sem limite definido

Em `adicionarAtributoTabelaRelacionada(...)`, o terceiro argumento identifica
a coluna SQL. Ele deve ser um literal em snake_case, com alias também em
snake_case quando qualificado, por exemplo `item.nome`.

---

### DB12: Docblock `@table`/`@column` no DTO
**Severidade:** Aviso
**Base:** Manual SEI MD §Regras Gerais

Todas as tabelas e colunas têm descrição negocial que informa sua finalidade funcional. Se a coluna for de status multivalorado, a descrição informa também as opções e finalidades. O `InfraMetaBD` não grava `comment` de tabela nem de coluna, então a descrição fica no docblock do DTO.

**No DTO (InfraPHP), usar docblock:**
```php
/**
 * @table Restaurantes participantes do programa de alimentação
 * @column sin_ativo S=Ativo, N=Inativo
 */
class MdRiRestauranteDTO extends InfraDTO {
```

**Conforme:**
- Docblock no DTO com @table e @column

**Não conforme:**
- DTO sem docblock `@table`
- Coluna de status sem indicar opções

---

## Regras de Semântica

### DB13: Sem verbos no nome da tabela
**Severidade:** Aviso
**Base:** Manual SEI MD §Tabela (linha 25)

Não utilizar verbos para designar nomes de tabelas. Priorizar substantivos.

**Conforme:**
- `md_abc_pedido` (substantivo)
- `md_abc_item` (substantivo)

**Não conforme:**
- `md_abc_criar_pedido` (verbo)
- `md_abc_gerar_documento` (verbo)
- `md_abc_realizar_pagamento` (verbo)

---

### DB14: Singular nos nomes
**Severidade:** Aviso
**Base:** Manual SEI MD §Regras Gerais (linha 17)

Todas as tabelas e colunas devem estar no singular.

**Conforme:**
- `md_abc_pedido`
- `md_abc_item`

**Não conforme:**
- `md_abc_pedidos`
- `md_abc_itens`

---

## Matriz de Severidade Resumida

| ID | Regra | Sev | Base |
|----|-------|-----|------|
| DB01 | Nome tabela `md_<sigla>_<entidade>` | **Erro** | §Tabela |
| DB02 | N:N tradicional ou conceito comprovado conforme a seção DB02 de `references/padroes-manual-md.md` | E002 ou W009 | §Tabelas |
| DB03 | Tamanho ≤ 26 chars | **Erro** | §Regras Gerais |
| DB04 | PK gerada `id_md_<sigla>_<entidade>` | **Erro** | §Colunas |
| DB05 | FK `fk_md_<sigla>_<ent>_<ref>` | **Erro** | §Chave Estrangeira |
| DB06 | `sin_ativo` em exclusão lógica | **Erro** | §Colunas |
| DB07 | PK constraint `pk_<nome>` | **Erro** | §Chave Primária |
| DB08 | Tipos SQL-99 (sem money/text) | **Erro** | §Tipos de Dados |
| DB09 | Índice em FK | **Aviso** | §Índices |
| DB10 | Sequence `seq_<tabela_funcional>` | **Aviso** | §Sequências |
| DB11 | AK constraint `ak_<nome>_<campos>` | **Aviso** | §Chave Alternativa |
| DB12 | Docblock `@table`/`@column` no DTO | **Aviso** | §Regras Gerais |
| DB13 | Sem verbos | **Aviso** | §Tabela |
| DB14 | Singular | **Aviso** | §Regras Gerais |
| DB15 | Formato minúsculas + sublinhado | **Aviso** | §Regras Gerais |

**Erro** = bloqueante (impede conformidade)
**Aviso** = informativo (não bloqueia mas indica desvio)

---

## Prefixos de Colunas (informativos)

| Prefixo | Significado | Exemplo |
|---------|-------------|---------|
| `sin_` | Sinalizador S/N | `sin_ativo` |
| `sta_` | Status multivalorado | `sta_documento` |
| `dta_` | Data | `dta_criacao` |
| `dth_` | Data/hora | `dth_alteracao` |
| `din_` | Dinheiro | `din_valor` |

Estes são conveções de nomenclatura de colunas, não regras de auditoria.

---

## Referencias cruzadas

- **Templates DDL e InfraMetaBD**: consultar `.agents/references/padrao-scripts-release.md`
  - Contém boilerplate de criação de tabelas, sequences multi-SGBD, tipos `InfraMetaBD`
- **Regras DB01-DB15 (este arquivo)**: validação de modelagem contra padrões TRF4
