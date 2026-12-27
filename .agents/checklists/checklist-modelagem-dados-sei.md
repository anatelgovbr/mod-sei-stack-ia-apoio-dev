# Checklist de Modelagem de Dados SEI

Checklist transversal para revisar modelagem de dados, naming, limites Oracle,
portabilidade multi-SGBD e impacto de release.

## Fontes de verdade

- `.agents/references/padrao-modelagem-dados.md`
- `.agents/references/padrao-scripts-release.md`
- `.agents/references/gates-de-implementacao.md` - `R1`, `R3`, `R5`, `R6`
- `.agents/skills/sei-verificacao-banco-dados/SKILL.md` - `DB01-DB16`

## Quando usar

- review de modelagem antes de implementar
- review de modulo completo
- auditoria de DTO, BD, DDL ou script de release

## Checklist operacional

| # | Item | Origem | Severidade |
|---|---|---|---|
| 1 | Nome de tabela segue o padrão do módulo. Confira a origem de siglas com mais de três letras | `DB01`, `DB03`, `DB15` | E001 e DB03 bloqueiam. W011 e DB15 avisam |
| 2 | Relacionamento N:N usa tabela `md_<sigla>_rel_<a>_<b>` ou conceito comprovado segundo `sei-verificacao-banco-dados/references/padroes-manual-md.md`, seção DB02 | `DB02` | E002 bloqueia. W009 exige triagem |
| 3 | Tabelas e colunas ficam em ate `26` caracteres; indices, FKs e sequences em ate `30` | `DB03`, `DB05`, `B3`, `B4` | BLOQUEANTE |
| 4 | PK, FK, AK e sequence seguem naming coerente e portavel | `DB04`, `DB05`, `DB07`, `DB10`, `DB11` | DB07, E004 e E005 bloqueiam. DB10, DB11, W012 (papéis na PK) e W001 (abreviação de FK) avisam |
| 5 | Tipos SQL são portáveis entre MySQL, SQL Server, Oracle e PostgreSQL. Toda nova coluna `numeric` declara precisão e escala | `DB08`, `B1` | BLOQUEANTE |
| 6 | FKs têm cobertura comprovada. Índices comuns usam i01 a i99 e o nome da tabela | `DB09` | AVISO |
| 7 | Confira separadamente o `comment` físico e o DocBlock do DTO (`@table` e `@column`) para cada tabela e coluna, incluindo opções e significados dos status | manual cap. 5 `Regras Gerais`, `DB12` | AVISO |
| 8 | Mudanca estrutural em modulo mapeado atualiza script existente, nao cria duplicata | `R1`, `R6` | BLOQUEANTE |
| 9 | Base `X.Y` de `getVersao()` e scripts SEI/SIP ficam sincronizados | `R3` | BLOQUEANTE |
| 10 | DTO concreto herda de `InfraDTO` e oferece `getStrNomeTabela()` e `montar()` públicos, invocáveis sem argumentos | `DB16` | E009 bloqueia. W010 exige conferir a trait |

## Recortes complementares

- Para `*DTO.php`: `checklist-dto-infraphp-sei.md`
- Para `*BD.php`, DDL e scripts: `checklist-bd-ddl-sei.md`
