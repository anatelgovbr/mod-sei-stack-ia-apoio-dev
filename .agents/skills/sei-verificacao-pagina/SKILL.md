---
name: sei-verificacao-pagina
description: >
  Skill padrao de validacao para paginas PHP SEI/SIP. Audita controles de
  pagina documentados no manual do SEI e guardrails locais do projeto:
  `validarLink`, `validarPermissao`, `assinarLink`, `verificarPermissao`,
  `PaginaSEI::tratarHTML`, compatibilidade de encoding com `.gitattributes`,
  heuristicas complementares de entrada/saida HTTP e teclas de atalho
  (`accesskey`). Gate obrigatorio para qualquer pagina `*_lista.php` ou
  `*_cadastro.php`.

  Use quando:
  - nova pagina PHP criada ou alterada no modulo
  - code review de paginas existentes
  - gate automatico disparado por `sei-guardrails-modulo`
  - levantamento ou correcao das teclas de atalho de um modulo
---

# sei-verificacao-pagina

## Escopo Padrao

- paginas `*_lista.php`, `*_cadastro.php`, `controlador.php`, `index.php`
- link assinado e permissao em pagina
- entrada HTTP e saida HTML no contexto da pagina
- compatibilidade de encoding do arquivo PHP

## Regras SEI Explicitas (bloqueantes)

| ID | Regra | Severidade | Base |
|---|---|---|---|
| P1 | `validarLink()` presente na entrada da pagina | **Erro** | `references/padroes-seguranca.md` |
| P2 | `validarPermissao()` presente na entrada da pagina interna; na externa, filtro pelo usuario externo | **Erro** | `references/padroes-seguranca.md` |
| P3 | arquivo sem BOM e compativel com conversao Latin-1 | **Erro** | `AGENTS.md` + `.gitattributes` |
| P4 | links de ação em HTML/JS e `<form action="...?acao=...">` usam `assinarLink()` | **Erro** | `references/padroes-seguranca.md` |

## Guardrails Locais do Projeto

| ID | Regra | Severidade | Base |
|---|---|---|---|
| P5 | uso confirmado de `$_REQUEST` em pagina | **Erro** | `AGENTS.md` + G5 |
| P6 | `$_GET`/`$_POST` diretos exigem normalizacao explicita | **Erro** em pagina nova, **Aviso** em preexistente | `AGENTS.md` + G5 |
| P7 | UI condicional usa `verificarPermissao()` quando aplicavel | **Aviso** | `references/padroes-seguranca.md` |
| P8 | saida HTML dinamica usa `PaginaSEI::tratarHTML()` ou tratamento documentado | **Erro** em pagina nova, **Aviso** em preexistente | `references/padroes-seguranca.md` + G7 |
| P9 | fonte dinamica alcanca `innerHTML` / `document.write` sem tratamento | **Erro** | hardening web complementar + G7 |
| P10 | mutacao de estado confirmada via GET | **Erro** | hardening complementar + G9 |

P6 e P8 pesam conforme o contexto da acao, informado por `--pagina`:

| Contexto | Quando usar | Efeito em P6 e P8 |
|---|---|---|
| `nova` | a pagina esta sendo criada nesta mudanca | Erro, bloqueia |
| `existente` | a pagina ja existia e esta sendo alterada | Aviso, nao bloqueia |
| flag ausente | contexto da acao nao informado na chamada | equivale a `existente` |

P1 e P2 cobrem cada ação nessa ordem. Antes do `switch`, valide a assinatura da requisição e a permissão da ação recebida. A ação normalmente corresponde ao recurso cadastrado (C4). Quando o recurso literal difere da ação do ramo, o auditor devolve aviso em leitura, para confirmar a associação no SIP, e erro em escrita. A guarda dentro de um `try` vale depois dele quando todo `catch` encerra a página. Confira cada ramo, inclusive saídas e chamadas delegadas. O auditor separa PHP de JavaScript e ignora declarações de funções na entrada. Em P4, confira a URL efetivamente usada em cada destino, inclusive alteração por JavaScript.

Página de usuário externo entra por `controlador_externo.php?acao=` e usa `SessaoSEIExterna::getInstance()` em `validarLink()` e `assinarLink()`. `SessaoSEIExterna::validarPermissao` sempre devolve verdadeiro, então não autoriza nada: em P2, comprove que cada ação filtra os dados por `getNumIdUsuarioExterno()` ou `getNumIdAcessoExterno()`, ou que o dado é público. O auditor devolve aviso quando encontra o filtro e erro quando não encontra.

P7 permanece contextual. Em P9, um sink sem fluxo dinamico confirmado gera
`WARN`; fonte dinamica ligada ao sink gera `BLOCK`.

## Teclas de atalho

A regra vem de `.agents/references/padrao-interacao-telas-sei.md`, seções "Teclas de atalho" e "Barras de comandos". O auditor lê cada `<button>`, `<label>` e `<input>` de tipo `button`, `submit` ou `reset` do arquivo, inclusive HTML montado em string PHP ou JS, e ignora os que estão em comentário.

| ID | Regra | Severidade |
|---|---|---|
| P11 | `accesskey` fora das letras testadas de A a Z ou presente na lista de exclusão de teclas de atalho de botões | **Erro** em pagina nova, **Aviso** em preexistente |
| P12 | `accesskey` com mais de um caractere, que o navegador ignora | **Erro** em pagina nova, **Aviso** em preexistente |
| P13 | letra do `accesskey` diferente da letra em `<span class="infraTeclaAtalho">`, inclusive na caixa, ou um sem o outro; texto montado em PHP sem letra destacada e `<input>`, que não aceita destaque, ficam fora | **Erro** em pagina nova, **Aviso** em preexistente |
| P14 | botão da tabela de comandos com letra diferente da padrão (Cancelar e Fechar `a`, Excluir `x`, Gerar Planilha `G`, Validar `V` e as demais da referência) | **Erro** em pagina nova, **Aviso** em preexistente |
| P15 | `montarBarraComandosInferior($arrComandos)` sem `preg_replace` que retire o `accesskey`, quando algum comando de `$arrComandos` tem tecla | **Erro** em pagina nova, **Aviso** em preexistente |
| P16 | Mesma letra, sem distinção de caixa, em elementos que podem estar visíveis e habilitados ao mesmo tempo no mesmo modo. Vale para botões de mesmo texto, de textos diferentes e rótulos. | **Aviso** |

Dois `if` independentes podem executar juntos. Compare as condições de cada botão, inclusive os ramos externos, e confira o conteúdo final de `$arrComandos`. A P16 reconhece alternativas de `if/elseif/else`, condições booleanas opostas, ações distintas comparadas à mesma variável ou a `PaginaSEI::GET('acao')`, e `case` separados por saída do ramo. Sem `break`, dois `case` podem executar em sequência. A análise considera atribuições booleanas literais, a reconstrução da barra com `[]` ou `array()` e os atributos estáticos `hidden`, `disabled`, `display: none` e `visibility: hidden` no próprio elemento.

Confirme a colisão quando dois elementos acionáveis compartilham a letra no mesmo estado da tela. Para cada modo, registre a ação, as permissões, as condições simultaneamente verdadeiras, os botões e os rótulos visíveis e habilitados. Confira também os estados alterados por JavaScript e CSS. Quando a visibilidade ou a habilitação depender da execução, verifique no navegador e registre a pendência se faltar acesso.

Rótulo de campo sem tecla, sem o atributo ou com `accesskey=""`, não gera achado: o core faz assim na maioria dos rótulos, e a tecla no rótulo é opcional. Compare os botões fora da tabela com os de mesmo texto nos demais módulos. Confira também os botões sem tecla e registre a exceção que justifica a ausência. O auditor só aplica P14 a botões com tecla declarada.

## Verificação visual complementar

Quando a página tiver apresentação visual criada ou alterada, aplique `.agents/references/padrao-acessibilidade-cores-sei.md`. O `audit.py` não mede contraste nem verifica esquemas no navegador; seu `PASS` não cobre essa verificação.

Quando a página tiver filtro, formulário, barra de comandos ou grid criado ou alterado, aplique também `.agents/references/padrao-interacao-telas-sei.md` e registre o resultado da seção "Verificação" dessa referência. O `audit.py` não verifica foco inicial, botão padrão do Enter, presença da barra inferior, ordenação de grid nem o acionamento real das teclas no navegador.

## Referencias Autoritativas

- `references/padroes-seguranca.md` (cobre P1-P10; curado dos cap. 3, 4 e 9 do manual)
- `AGENTS.md`

## Exemplo Aderente ao Manual

```php
try {
    SessaoSEI::getInstance()->validarLink();
    $strAcao = PaginaSEI::GET('acao');
    SessaoSEI::getInstance()->validarPermissao($strAcao);

    if (SessaoSEI::getInstance()->verificarPermissao('md_abc_acao')) {
        $strLink = SessaoSEI::getInstance()->assinarLink('controlador.php?acao=md_abc_acao');
    }
} catch (Exception $e) {
    PaginaSEI::getInstance()->processarExcecao($e);
}
```

## Como Rodar

Rode sempre sobre as paginas no escopo da acao, nunca sobre a arvore inteira.

```bash
# pagina sendo criada nesta mudanca
python3 audit.py --input md_abc_item_lista.php --pagina nova --format markdown

# pagina que ja existia e esta sendo alterada
python3 audit.py --input md_abc_item_lista.php --pagina existente --format markdown

# varias paginas do mesmo escopo, separadas por virgula
python3 audit.py --input md_abc_item_lista.php,md_abc_item_cadastro.php --pagina existente

# retrato de um modulo inteiro, quando a demanda for revisao e nao alteracao
python3 audit.py --input fontes/sei/src/main/php/sei/web/modulos/<inst>/<modulo>/ --pagina existente

# teclas de atalho de um modulo inteiro: o modo diretorio le so *_lista e *_cadastro
# da raiz, entao passe todo PHP do modulo que monta botao ou rotulo
python3 audit.py --input "$(grep -a -rl -i -E 'accesskey|infraTeclaAtalho|montarBarraComandos|<label' <pasta do modulo> --include=*.php | paste -sd, -)" --format json
```

Para o retrato de cobertura, rode o auditor no escopo que interessa e leia o resumo.
Nao gravar contagem nesta skill.

## Exit Codes (`--exit-code`)

| Code | Significado |
|---|---|
| 0 | PASS, com ao menos uma pagina analisada |
| 1 | WARN |
| 2 | BLOCK, inclusive entrada inexistente, incompatível, vazia ou sem extracao |

---

## Testes

```bash
cd .agents/skills/sei-verificacao-pagina && python3 -m unittest test_audit
```

Os testes de `audit.py` são independentes. O arquivo não importa helper de
outra skill nem de pasta compartilhada. A duplicacao de andaime e o preco de a skill
poder ser levada inteira para outro lugar.

Dois deles garantem **fail closed**: entrada inexistente, incompativel, vazia, ou
elegivel da qual o parser nada extraiu, tem de devolver BLOCK. Detector falha verde, e
sem essa garantia o auditor passa por cima do que nao conseguiu ler e ninguem percebe.

O resto se divide em dois grupos. Um fixa que cada regra realmente barra, com o codigo
de saida e a linha certa. O outro impede falso positivo, e cada um desses e um caso que
ja aconteceu. Falso positivo importa porque auditor que grita a toa e desligado pela
equipe, e ai o gate para de proteger tudo, nao so o caso barulhento.

Os testes de P1, P2 e P4 cobrem comentários, ordem, ações e destinos. Confirme manualmente os caminhos condicionais, valores dinâmicos e alterações de destino em JavaScript. A leitura estática não prova o fluxo completo.

`test_page_p6_and_p8_severity_follows_action_context` fixa as duas severidades de P6 e
P8 e o padrao aplicado quando a flag nao vem.

O teste `test_p16_confronta_condicoes_e_botoes_acionaveis` verifica a linha do aviso e os casos de coexistência, exclusão, reconstrução da barra, alteração de condições e visibilidade.

O teste `test_shortcut_catalog_matches_reference` confere as duas listas da referência com o auditor. Os três testes `test_page_shortcut_*` fixam P11 a P15 pelo contexto da acao, P16
sempre em aviso e a pagina no padrao sem achado de atalho. A pagina no padrao guarda os
falsos positivos ja vistos: Fechar e Cancelar com o mesmo `a`, o mesmo botao repetido por
modo, rotulo quebrado em varias linhas, rotulo sem tecla ou com `accesskey=""`, como no
core, e `<?= ?>` dentro da tag. O caso `p14_onclick_php` guarda o `->` de PHP
dentro do `onclick`, que antes encerrava a tag e escondia o texto do botao.

## Contrato da pagina e da InfraPagina

**Parametro `acao`.** A URL de uma pagina contem pelo menos o parametro obrigatorio `acao`, e o valor segue o formato `<entidade>_<acao>`, que normalmente corresponde ao recurso cadastrado no SIP. A página interna entra sempre por `controlador.php?acao=`; a de usuário externo, por `controlador_externo.php?acao=`.

**Submissão de `<form>`.** Todo `<form>` submete para a própria página ou para `controlador.php?acao=...` com a URL assinada por `SessaoSEI::getInstance()->assinarLink(...)`. Na página de usuário externo, o destino é `controlador_externo.php` e a assinatura vem de `SessaoSEIExterna`. Confira a assinatura do destino final depois de montar os parâmetros. Alterações posteriores na URL exigem nova assinatura.

**Nome do arquivo.** `<nome da entidade>_lista.php` para listagem ou pesquisa, `<nome da entidade>_cadastro.php` para cadastro, alteração e consulta, e `int/<Entidade>INT.php` (`InfraINT`) para elementos compartilhados de interface.

**Sequência de montagem.** Siga C4, 202–297. Abra com `<?php`, carregue o SEI e a sessão, valide link e permissão da ação, processe o caso e trate exceções com `PaginaSEI::getInstance()->processarExcecao($e)`. Leia entradas com `PaginaSEI::GET/POST`. Monte doctype, HTML, head, metadados, título, estilos e JavaScript. Feche o head e abra o body. No formulário assinado, monte a barra superior, a área de validação quando aplicável, abra e feche a área de dados, monte a tabela quando houver listagem e repita os comandos no rodapé. Feche formulário, body e HTML. Use o cadastro para consulta e INT para controles comuns.

**Classes CSS.** A montagem da interface usa as classes CSS do proprio SEI, com prefixo `infra`. Nao criar classe equivalente no CSS do modulo quando a do core existir; ver o `AGENTS.md` sobre nao criar `css/` novo quando ja houver.

Selecione a classe pelo controle conforme C4, 299–321. Use `infraButton` para botões, `infraLabelOpcional` ou `infraLabelObrigatorio` para rótulos, `infraFieldset` com `infraLegendOpcional` ou `infraLegendObrigatorio` para grupos e `infraTeclaAtalho` para a letra destacada. Aplique `infraForm`, `infraText`, `infraPassword`, `infraCheckbox`, `infraRadio`, `infraTextarea` e `infraSelect` aos controles correspondentes. Em resultados use `infraTable`, `infraCaption`, `infraTh` e alterne `infraTrClara` e `infraTrEscura`. A folha `infra/infra_css/infra-global-esquema.css`, linha 390, confirma `infraTrEscura` para a linha escura citada como `infraTrEscula` no manual.

**`InfraPagina`.** A classe monta elementos padronizados de interface. Prefira seus metodos a HTML escrito a mao e verifique a apresentação renderizada, inclusive o contraste, sem presumir que o componente do core esteja acessível em todo esquema.
