---
name: sei-verificacao-tarefa
description: |
  Audita identificadores, seq_tarefa e sinalizadores S/N na criação ou revisão de cadastros de tarefa de módulo SEI (TarefaDTO passado a cadastrar ou INSERT INTO tarefa) e definições *_tarefa.php. O lançamento isolado de andamento requer revisão manual de uso, fora deste gate.
---

# sei-verificacao-tarefa

Skill de gate para validar o cadastro de tarefa de andamento de modulo SEI. Regra completa, exemplos e escolha dos sinalizadores: `references/padroes-tarefa.md`.

## Regras de auditoria

| ID | Regra | Severidade | O que verifica |
|----|-------|------------|----------------|
| K1 | `id_tarefa` >= 1000 | **Erro** | Valor numerico >= 1000; no cadastro, a 65 tambem e erro |
| K2 | `id_tarefa` < 1000 reservado | **Erro** | Bloqueia valor menor que 1000 que nao seja o lancamento da 65 |
| K3 | Prefixo de `id_tarefa_modulo` | **Erro** | Tarefa própria usa `MD_<SIGLA>_<NOME>` em maiúsculas. No lançamento da 65, o identificador de módulo é dispensado |
| K4 | Maximo 50 caracteres | **Erro** | `id_tarefa_modulo` tem ate 50 caracteres |
| K6 | Unicidade no módulo | **Erro** | Cada tarefa própria tem `id_tarefa` e `id_tarefa_modulo` únicos. Cada cadastro por sequência exige uma nova obtenção. Lançamentos da 65 podem se repetir |
| K7 | Tarefa 65 so no lancamento, com DESCRICAO | **Erro** | Na definicao `*_tarefa.php`, a entrada 65 exige `DESCRICAO` nao vazio |
| K8 | ID por `seq_tarefa` ou com realinhamento | **Erro** | ID fixo ou calculado exige chamada a `ScriptRN::atualizarSequencias()` após o cadastro ou recriação explícita de `seq_tarefa` com o próximo valor conhecido. Ajuste por SQL próprio gera aviso |
| K9 | Cinco sinalizadores explicitos | **Erro** | Cadastro define os cinco `sin_*` da tabela `tarefa`, com `S` ou `N` quando literal |

## Ranges de ID

| Range | Uso | Exemplo |
|-------|-----|---------|
| ID < 1000 | Reservado para SEI core | 1-999 |
| ID = 65 | Tarefa do core; o modulo so lanca, com DESCRICAO | Atualizacao de andamento |
| ID >= 1000 | Livre para modulo | 1000+ |

## Exit codes (`--exit-code`)

| Code | Significado |
|------|-------------|
| 0 | PASS, com ao menos uma definicao analisada |
| 1 | WARN, avisos presentes e zero erros |
| 2 | BLOCK, inclusive entrada inexistente, incompatível, vazia ou sem extracao |

## Uso

Rode o auditor sobre o script de release do módulo ou a definição `*_tarefa.php`. O script do core, `atualizar_versao_sei.php`, cadastra tarefas abaixo de 1000 e fica fora do alvo. Em diretório, o auditor lê o primeiro nível e procura cadastros ou arquivos com `tarefa` no nome.

No lançamento de andamento, confira manualmente o identificador e os atributos conforme o capítulo 3 do manual de Módulos, seção "Andamentos". Para tarefa própria, use `id_tarefa_modulo`. Para a tarefa 65, confira `DESCRICAO` com texto não vazio. O auditor exclui arquivos de mero lançamento pela API. Se a entrada não contiver cadastro ou definição analisável, `K000` bloqueia a execução. Esse resultado não avalia a conformidade do lançamento.

```bash
# Script de release do modulo
python3 audit.py --input fontes/sei/src/main/php/sei/scripts/sei_atualizar_versao_modulo_<modulo>.php --format markdown

# Definicao *_tarefa.php
python3 audit.py --input md_ri_tarefa.php --format json
```

## Output JSON

```json
{
  "skill": "sei-verificacao-tarefa",
  "version": "1.0.0",
  "file": "md_ri_tarefa.php",
  "tarefas": [
    {"id": 1001, "nome": "MD_RI_RESTAURANTE_CADASTRAR", "status": "OK"},
    {"id": 65, "nome": null, "descr": true, "status": "OK (65 + DESCRICAO)"},
    {"id": 999, "nome": "MD_RI_TESTE", "status": "ERRO (ID < 1000)"}
  ],
  "erros": [
    {"codigo": "K001", "regra": "K1", "id": 999, "mensagem": "ID 999 < 1000, reservado para SEI core"}
  ],
  "verdict": "BLOCK"
}
```

## Parser patterns

```python
# Cadastro: TarefaDTO passado a cadastrar(); setters e unSetTodos() lidos em ordem ate a chamada
$objTarefaDTO = new TarefaDTO();
$objTarefaDTO->setNumIdTarefa($numIdTarefa)
$objTarefaDTO->setStrIdTarefaModulo('MD_RI_RESTAURANTE_CADASTRAR')
$objTarefaRN->cadastrar($objTarefaDTO)

# Cadastro: cada tupla de INSERT; colunas literais ou em variavel (ultima atribuicao literal mais acrescimos .=)
INSERT INTO tarefa ($strCampos) VALUES (<valores>)

# Definicao *_tarefa.php
'id_tarefa' => 1001
'id_tarefa_modulo' => 'MD_RI_RESTAURANTE_CADASTRAR'
$objTarefaDTO->setNumIdTarefa(1001)
$objTarefaDTO->setStrIdTarefaModulo('MD_RI_RESTAURANTE_CADASTRAR')
```

O auditor agrupa os campos da mesma definição em `array()` ou `[]` independentemente da ordem. Nos setters, separa os objetos por variável, reatribuição ou `unSetTodos()`.

Devolvem BLOCK: `INSERT INTO tarefa` com lista de colunas ou de valores que o parser não interpreta, inclusive lista alterada por expressão não literal ou tupla seguinte não lida, e `cadastrar(new TarefaDTO...)`. Confira manualmente o cadastro com `TarefaDTO` em propriedade ou item de array, pois o auditor só acompanha variáveis simples.

---

## Testes

```bash
cd .agents/skills/sei-verificacao-tarefa && python3 -m unittest test_audit
```

Os testes executam o auditor pela linha de comando e conferem veredito, código de saída e linhas dos achados. Cobrem entradas sem análise, separação entre lançamentos e cadastros, limites de cada definição e uso da sequência por registro.
