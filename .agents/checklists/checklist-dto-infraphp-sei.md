# Checklist de DTO InfraPHP SEI

Checklist operacional para revisar `*DTO.php` em modulos SEI/SIP.

## Fontes de verdade

- `.agents/references/padrao-modelagem-dados.md` - secao `DTO, PK e FK`
- `.agents/skills/sei-verificacao-banco-dados/SKILL.md` - `DB01-DB16`
- `.agents/checklists/checklist-seguranca.md` - `B5`

## Quando usar

- novo `*DTO.php`
- alteracao de atributo, PK, FK ou relacionamento
- code review de DTO existente

## Checklist operacional

| # | Item | Origem | Severidade |
|---|---|---|---|
| 1 | Em DTO persistido, `getStrNomeTabela()` reflete o nome real da tabela e respeita nomenclatura e tamanho | `DB01`, `DB03`, `DB15` | E001 e DB03 bloqueiam. W011 e DB15 avisam |
| 2 | `configurarPK()` usa a PK correta e o tipo coerente com a estrategia de sequence | `DB04`, `DB10` | E004 bloqueia. W012 e DB10 avisam |
| 3 | Cada junção tem `configurarFK()` com origem local ou em atributo relacionado. Confira o caminho e os aliases | `B5` | MEDIA |
| 4 | `adicionarAtributoTabelaRelacionada(...)` exige a configuração da junção correspondente, com `strNome` no formato `<campo><tabela relacionada>` (ex.: `NomeSerie`, `SiglaOrgao`) | `B5`, manual cap. 4 | MEDIA |
| 5 | `InfraDTO::$TIPO_FK_OBRIGATORIA` e `InfraDTO::$TIPO_FK_OPCIONAL` refletem a nulabilidade real | `padrao-modelagem-dados.md` secao `DTO, PK e FK` | MEDIA |
| 6 | DTO declara `SinAtivo` em `sin_ativo` antes de chamar `configurarExclusaoLogica()` | `DB06` | BLOQUEANTE |
| 7 | Em DTO persistido, `@table` e `@column` descrevem a tabela e cada coluna, incluindo as opções de status. Confira o `comment` físico separadamente | manual cap. 5 `Regras Gerais`, `DB12` | AVISO |
| 8 | DTO nao mascara problema estrutural de release; se o nome da tabela estoura limite ou exige novo objeto de banco, o script correspondente precisa refletir isso | `DB01`, `DB03`, `DB06` | BLOQUEANTE |
| 9 | DTO concreto implementa ou herda `getStrNomeTabela()` e `montar()` públicos, invocáveis sem argumentos | `DB16` | E009 bloqueia. W010 exige conferir a trait |

## Observacoes praticas

- `InfraDTO::$TIPO_PK_NATIVA` e o tipo correto para sequences `seq_<tabela>`.
- Atributo relacionado nao deve ser tratado como FK fisica local sem confirmar a
  modelagem real da tabela.

---

## Contrato do InfraDTO

- [ ] O DTO herda de `InfraDTO`.
- [ ] `montar()` implementado ou herdado, conforme o Manual 4 e `InfraDTO.php`, para adicionar e configurar os atributos do DTO.
- [ ] `getStrNomeTabela()` implementado ou herdado, refletindo o nome real da tabela (ou retornando `null` quando o DTO não é persistido em tabela).
- [ ] Cada atributo tem nome próprio, mesmo quando os prefixos de tipo são diferentes.
- [ ] Atributo nao persistido adicionado por `adicionarAtributo`, e nao por `adicionarAtributoTabela`.
- [ ] Constantes de prefixo de tipo usadas em vez de string literal, respeitando os formatos obrigatórios de `DTA`, `DTH`, `DIN` e `DBL` — ver [padrao-modelagem-dados.md#dto-pk-e-fk](../references/padrao-modelagem-dados.md#dto-pk-e-fk).
- [ ] Filtro com segundo parametro quando a pesquisa exigir criterio diferente de igualdade.

### Metodos gerados automaticamente

Confira os efeitos de cada método, o filtro ON ou WHERE e a ordem das colunas na seção “DTO, PK e FK” de `padrao-modelagem-dados.md`. Depois de configurar o atributo, a classe `InfraDTO` fornece automaticamente o conjunto abaixo para cada um. Nao escrever esses metodos a mao.

`set<Atributo>`, `get<Atributo>`, `unSet<Atributo>`, `isSet<Atributo>`, `ret<Atributo>`, `unRet<Atributo>`, `isRet<Atributo>`, `setOrd<Atributo>`, `getOrd<Atributo>`, `unOrd<Atributo>`, `isOrd<Atributo>`, mais `retTodos`, `unSetTodos`, `unRetTodos` e `unOrdTodos`.
