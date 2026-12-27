---
name: sei-gerador-scripts-release
description: Usar para editar `fontes/sei/src/main/php/sei/scripts/*`, criar `instalarv*`, adicionar tabelas, colunas, indices, sequences, DDL, seeds ou sincronizar `getVersao()` em scripts de release do modulo SEI.
---

# Skill: Script de Release SEI

## Quando ativar

Ative esta skill quando a demanda envolver o banco ou o script de release do SEI:
- novas tabelas do modulo
- novas colunas, PKs, FKs ou indices
- sequences de PK nativa
- seed tecnico ou negocial no SEI
- cadastro de tarefa de andamento (`TarefaDTO` ou `INSERT INTO tarefa`)
- ajuste de `instalarv*`, `switch`, historico de versoes ou `getVersao()`

## Quando nao ativar

- recursos, perfis, menus e auditoria do SIP sem impacto no SEI
- criacao de modulo novo sem script existente, antes da fase de estrutura do modulo

## Input minimo

Receba do desenvolvedor:

```text
modulo: <nome>
versao_de: X.Y.Z
versao_para: X.Y.Z
artefatos: [tabelas | colunas | FKs | indices | sequences | seeds | ambos]
referencia_estrutural: [padrao-ia | outra referencia explicita]
```

Se houver nova tabela, exija especificacao suficiente de colunas, PK, FKs, sequence e seed inicial. Se faltar contrato minimo, pergunte antes de gerar.

## Padrao estrutural

- Padrao primario de estrutura: `fontes/sei/src/main/php/sei/scripts/sei_atualizar_versao_modulo_ia.php`
- Referencia secundaria de validacao: `fontes/sei/src/main/php/sei/scripts/sei_atualizar_versao_modulo_relacionamento_institucional.php`
- Variante estrutural existente no repositorio: `fontes/sei/src/main/php/sei/scripts/md_julgar_atualizacao_sei.php`
- Se o desenvolvedor informar outra referencia explicita, essa referencia passa a ser obrigatoria para a estrutura do script.
- Nao tratar referencia estrutural como exemplo ilustrativo. Tratar como restricao de implementacao.

### Escolha da familia estrutural

- Script novo: familia `*AtualizadorSeiRN extends InfraRN` do modulo IA, com a estrutura e os bloqueios abaixo.
- Script existente que estende `InfraScriptVersao`: preserve essa familia, com metodos `versao_X_Y_Z` registrados em `setArrVersoes()` e `setStrClasseModulo()` apontando para a classe de integracao; nele, a estrutura e os bloqueios abaixo valem so para DDL, sequence e seed.

### Estrutura esperada do arquivo

- `require_once dirname(__FILE__) . '/../web/SEI.php';`
- classe `*AtualizadorSeiRN extends InfraRN`
- propriedades de classe para versao atual, nome do modulo, nome do parametro e historico de versoes
- `inicializarObjInfraIBanco()` retornando `BancoSEI::getInstance()`
- metodos `inicializar()`, `logar()`, `finalizar()`
- metodo principal `atualizarVersaoConectado()`
- conferencia da base `X.Y` de `getVersao()` da classe de integracao contra `$versaoAtualDesteModulo` em `atualizarVersaoConectado()`, antes do teste de permissao de DDL, conforme `.agents/references/padrao-scripts-release.md`, secao "Classe de integração do módulo"; os scripts de referencia nao tem esse bloco, e acrescenta-lo nao e desvio da referencia
- `switch` com `fallthrough` sobre a versao instalada
- metodos incrementais `instalarv*()`
- bootstrap final do script com `SessaoSEI::getInstance(false)`, `BancoSEI::getInstance()->setBolScript(true)`, checagem de configuracao do modulo no SEI, `class_exists(*Integracao)`, autenticacao via `InfraScriptVersao::solicitarAutenticacao()` e chamada a `$objVersaoSeiRN->atualizarVersao()`

### Bloqueios estruturais

- Bloquear se script novo usar `InfraScriptVersao` como classe base sem autorizacao explicita do desenvolvedor.
- Bloquear se faltar `atualizarVersaoConectado()`.
- Bloquear se faltar `switch` incremental com `fallthrough`.
- Bloquear se faltar qualquer um dos metadados de versao: versao atual, nome do modulo, nome do parametro ou historico de versoes.
- Bloquear se houver chamada a helper/metodo que nao exista no proprio arquivo, na classe pai ou no core confirmado.
- Bloquear se a estrutura final divergir da referencia estrutural escolhida sem desvio aprovado explicitamente.

## Regras de guarda

1. Se o modulo estiver mapeado em `.agents/references/mapa-modulos-scripts.md`, nao crie script novo; atualize o script SEI existente.
2. Nao gere tabela ou coluna com nome acima de 26 caracteres.
3. Nao gere sequence para tabela N:N com PK composta.
4. Nao gere chamadas com assinatura nao confirmada do core, como `tipoNumero(2)`.
5. Use SQL bruto apenas para `CREATE TABLE` ou quando nao houver helper equivalente no core.

## Execucao

### 1. Carregar referencias

Leia nesta ordem:
- `.agents/references/padrao-modelagem-dados.md`
- `.agents/references/padrao-scripts-release.md`
- `references/sei-update-script-rules.md`
- `fontes/sei/src/main/php/sei/scripts/sei_atualizar_versao_modulo_ia.php`
- `fontes/sei/src/main/php/sei/scripts/sei_atualizar_versao_modulo_relacionamento_institucional.php`

### 2. Validar naming antes de gerar

- Verifique tabela e colunas até 26 caracteres. Com PK gerada `id_<tabela>`, a tabela cabe em 23. Calcule os nomes efetivos de PK, FK, AK, índices e sequências, cada um com até 30 bytes. Documente abreviações.
- `len(nome_tabela) > 26` -> bloquear e pedir correcao
- Para N:N com PK composta, dispense a sequência. Confira os dois vínculos e a exceção de conceito forte em DB02.

### 3. Gerar ou ajustar `instalarv*`

- Use `CREATE TABLE` com tipos vindos de `InfraMetaBD::tipo*()`.
- Use `InfraMetaBD` para PK, FK, indices e alteracao de coluna.
- Crie sequence com `criarSequencialNativa()`, inclusive em script que ja ramifica por banco para sequence.
- Use RN/DTO/BD do core para seed e parametros quando a abstracao ja existir.
- Leia e grave dados no script conforme `.agents/references/padrao-scripts-release.md`, secao "Leitura e gravação de dados no script".
- Em `instalarv100()`, siga o padrao do modulo IA para inserir o parametro inicial de versao em `infra_parametro`.
- Em upgrades posteriores, so use helper local de atualizacao de versao se ele existir e seguir o padrao do script de referencia.

### 4. Atualizar metadados

- Na familia `InfraScriptVersao`, acrescente o metodo `versao_X_Y_Z`, registre-o em `setArrVersoes()`, atualize `setStrVersaoAtual()` e mantenha `setStrClasseModulo()`, que confere a base `X.Y` com o subnivel padrao, conforme `.agents/references/padrao-scripts-release.md`, secao "Classe de integração do módulo"; os tres itens seguintes valem para a familia `InfraRN`.
- Atualize `case '<versao_anterior>'` no `switch` com `fallthrough` incremental.
- Atualize `$versaoAtualDesteModulo`.
- Atualize `$historicoVersoes` adicionando a nova versao ao final.
- Sincronize a base `X.Y` de `getVersao()` na classe `*Integracao.php`. Entrega só de código muda apenas o terceiro número da classe e dispensa esta skill.
- Preserve os nomes e a ordem estrutural dos blocos do script de referencia, salvo desvio aprovado.

### 5. Validar saida

- Rode `php -l` no script SEI alterado.
- Rode `python3 .agents/skills/sei-verificacao-banco-dados/audit.py --input <script_sei> --mode release_check` no script PHP gerado/alterado.
- Rode `python3 .agents/skills/sei-verificacao-tarefa/audit.py --input <script_sei> --exit-code` quando o script cadastrar tarefa de andamento.
- Rode os gates de modelagem aplicaveis sobre o artefato gerado, nao sobre arquivos de documentacao da skill.
- Confirme o DDL gerado contra cada padrao multibanco de `.agents/references/padrao-scripts-release.md` que se aplica a ele, para MySQL, SQL Server, Oracle e PostgreSQL.
- Confira a opcao de nulidade de `adicionarColuna` e `alterarColuna` nas linhas que a mudanca adicionou. Saida vazia passa; cada linha listada usa opcao fora de `'null'` ou `'not null'`, e a chamada quebrada em mais de uma linha aparece para conferencia manual:

  ```bash
  # script ja versionado
  git diff -U0 -- <script_sei> | grep -a '^+' | grep -a -E '(adicionar|alterar)Coluna\(' | grep -a -v -E "'(null|not null)'\s*\)\s*;"
  # script novo, ainda fora do Git
  grep -a -n -E '(adicionar|alterar)Coluna\(' <script_sei> | grep -a -v -E "'(null|not null)'\s*\)\s*;"
  ```

- Confirme que o script final continua no padrao estrutural da referencia escolhida.
- Confirme que o bootstrap final contem as checagens de modulo configurado e `class_exists(*Integracao)` quando aplicavel ao lado SEI.
- Classifique o delta do release e aplique o [Gate R7](../../references/gates-de-implementacao.md#gate-r7) antes de concluir.

## Checklist

- [ ] script-alvo SEI correto localizado
- [ ] padrao estrutural do script definido e confirmado
- [ ] nomes dentro dos limites 26/30
- [ ] classe base `InfraRN` preservada (familia `InfraRN`)
- [ ] `atualizarVersaoConectado()` presente (familia `InfraRN`)
- [ ] `switch` incremental com `fallthrough` presente (familia `InfraRN`)
- [ ] bootstrap final do script alinhado ao modulo IA
- [ ] `CREATE TABLE` com `InfraMetaBD::tipo*()`
- [ ] PK/FK/indice com helper do core
- [ ] DDL conferido contra cada padrao multibanco de `.agents/references/padrao-scripts-release.md` que se aplica a ele
- [ ] opcao de nulidade `'null'` ou `'not null'` nas linhas adicionadas, pelo comando da etapa 5
- [ ] conferencia da base `X.Y` de `getVersao()` presente em `atualizarVersaoConectado()`, ou feita por `setStrClasseModulo()` na familia `InfraScriptVersao`
- [ ] sequence coerente com `TIPO_PK_NATIVA`
- [ ] seed idempotente
- [ ] `sei-verificacao-banco-dados` executado no script SEI gerado/alterado
- [ ] `sei-verificacao-tarefa` executado quando o script cadastrar tarefa de andamento
- [ ] `switch`, historico e base `X.Y` de `getVersao()` sincronizados
- [ ] literais e checagens de bootstrap validados contra a referencia escolhida

## Dependências de registros do core

Ao criar ou alterar referência ao core no script de release, encaminhe sua política de ciclo de vida antes da entrega. Aplicar, com `sei-guardrails-modulo`, a [matriz de proteção](../sei-mod-api-eventos/references/protecao-dependencias-core.md) também a protocolos e dependências funcionais sem FK.
