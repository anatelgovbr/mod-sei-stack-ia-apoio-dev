# Andamentos (histórico), regras para módulos

## Regras “hard”
- `id_tarefa` é numérico. Valores menores que 1000 são reservados do SEI.
- Módulo só pode lançar a exceção `id_tarefa=65` com o atributo `DESCRICAO`.
- `id_tarefa_modulo` é textual, tem até 50 caracteres e usa o prefixo `MD_<SIGLA>_`.
- `id_tarefa` e `id_tarefa_modulo` não podem ter duplicidade em suas dimensões.
- Para portabilidade entre instalações, prefira `id_tarefa_modulo` quando a operação aceitar esse contrato.

## Variáveis no texto
- Texto pode conter `@VAR@`. O valor é preenchido por `AtributoAndamentoAPI` (`Nome`/`Valor`/`IdOrigem`).
- Antes de lançar, confira cada nome, valor e origem na tabela do capítulo 3, linhas 355–375 de `docs/manuais/sei/manual_md/sei_modulos_manual_dev_3_consideracoes_previas.md`. Preserve o campo vazio de `VISUALIZACAO` e os domínios de origem. Em `DOCUMENTOS` e `USUARIOS`, use valor e origem nulos e envie um atributo individual por documento ou usuário. Nomes com sigla usam o separador `¥`. Confira formatos de data e os IDs de atividade nos casos de sigilo.
- Confira os 19 nomes. `DOCUMENTO` e `PROCESSO` usam número e ID. `DOCUMENTOS` e `USUARIOS` agrupam os atributos individuais. `NIVEL_ACESSO`, `GRAU_SIGILO`, `HIPOTESE_LEGAL` e `TIPO_CONFERENCIA` usam valor nulo e origem conforme a tabela. Em `VISUALIZACAO`, confira I/P/N na origem. Para `USUARIO`, `UNIDADE`, `ORGAO` e `INTERESSADO`, confira sigla, descrição e ID, inclusive o ID do participante. `USUARIO_ANULACAO` e `DATA_HORA` usam o ID da atividade nos casos de sigilo. `DATA_AUTUACAO` usa data brasileira e origem nula. `BLOCO` usa ID em ambos os campos. `LOCALIZADOR` e `ANEXO` usam identificação ou nome e ID.
- Para `@PREDIO@` e `@SALA@`, crie dois objetos `AtributoAndamentoAPI` com `setNome('PREDIO')` e `setNome('SALA')`, valores em `setValor` e origem opcional em `setIdOrigem`. No `EntradaLancarAndamentoAPI`, use `setIdProcedimento`, `setIdTarefaModulo` e `setAtributos`. Chame `SeiRN::lancarAndamento`. Se informar os dois identificadores de tarefa, eles devem corresponder.
- Para a 65, use `setIdTarefa(65)` e atributo `DESCRICAO` com texto não vazio. Confira K7 e K9 em `sei-verificacao-tarefa/references/padroes-tarefa.md`. A revisão do lançamento é manual.

## Cadastro de tarefa do módulo (quando necessário)
- Inserir registro em `tarefa` com `id_tarefa >= 1000`.
- Com id calculado fora da sequence, recriar `seq_tarefa` pelo K8 de `padroes-tarefa.md`; os comandos de ajuste do manual colidem com o id gravado.
- Regras completas, inclusive a escolha dos sinalizadores `sin_*`: `.agents/skills/sei-verificacao-tarefa/references/padroes-tarefa.md`. O cadastro passa pelo gate `sei-verificacao-tarefa`.

> Para o lançamento de andamento, consulte o manual SEI‑Módulos v5.0 (seção Andamentos); para o ajuste de `seq_tarefa`, vale o K8.
