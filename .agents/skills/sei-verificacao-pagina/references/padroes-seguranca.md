# Padroes de Seguranca de Pagina — Referencia Resumida

## Regras SEI Explicitas

### P1 — `validarLink()`
Base: `docs/manuais/sei/manual_md/sei_modulos_manual_dev_3_consideracoes_previas.md`, secao `SessaoSEI`.

```php
SessaoSEI::getInstance()->validarLink();
```

Sem argumento ou com `null`, `validarLink` verifica a requisição atual. Uma URL explícita valida aquele link. Em caso de hash inválido, o SEI trata o erro e redireciona para login. Confira C3, 429–447.

### P2 — `validarPermissao()`
Base: `docs/manuais/sei/manual_md/sei_modulos_manual_dev_3_consideracoes_previas.md` e
`sei_modulos_manual_dev_4_infraphp.md`.

```php
SessaoSEI::getInstance()->validarLink();
$strAcao = PaginaSEI::GET('acao');
if (!in_array($strAcao, ['md_abc_item_listar'], true)) {
    throw new InfraException('Ação inválida.');
}
SessaoSEI::getInstance()->validarPermissao($strAcao);
```

A ação normalmente corresponde ao recurso cadastrado no SIP (C4). Verifique o recurso de cada ramo e, quando o nome diferir da ação, confirme a associação no script SIP. Página de usuário externo segue a regra própria descrita em `SKILL.md`. Para elementos condicionais, `verificarPermissao` devolve um booleano. A ausência de permissão em `validarPermissao` gera erro de acesso na unidade atual.

### P3 — compatibilidade Latin-1 sem BOM
Base: guardrail do repositório + `.gitattributes`.

### P4 — `assinarLink()` em links de acao
Base: `docs/manuais/sei/manual_md/sei_modulos_manual_dev_3_consideracoes_previas.md` e exemplos do manual 9.

```php
$strLink = SessaoSEI::getInstance()->assinarLink('controlador.php?acao=md_abc_acao');
```

A assinatura vincula os parâmetros à sessão. Confira o link usado em `href`, no formulário e em navegação JavaScript. Uma chamada sobre outra URL não comprova o destino.

`PaginaSEI::getInstance()->formatarXHTML($strLink)` devolve o link recebido, sem escapar nem assinar (`InfraPagina::formatarXHTML`). Pode envolver o link assinado, mas não substitui `assinarLink()` nem `tratarHTML()`.

## Guardrails Locais do Projeto

### P5 - `$_REQUEST` e orientação de sessão
P5 bloqueia `$_REQUEST`. Evite acessar diretamente o array `$_SESSION` do PHP. Usar os metodos de sessao do `SessaoSEI`.

### P6 — normalizacao explicita de `$_GET`/`$_POST`
Base: guardrail local do projeto.

`PaginaSEI::GET('campo')` e `PaginaSEI::POST('campo')` aceitam só o nome do campo e devolvem o valor sem tratamento, ou `null` quando ele não veio (`InfraPagina::GET/POST`). A normalização fica em quem chama:

```php
$numIdItem = filter_var(PaginaSEI::GET('id_md_abc_item'), FILTER_VALIDATE_INT);
if ($numIdItem === false) {
    throw new InfraException('Item inválido.');
}
```

### P7 - `verificarPermissao()` para UI condicional
Use para botões e ícones condicionais. Na RN, aplique `validarAuditarPermissao` conforme a referência de auditoria SIP.

### P8 — `PaginaSEI::tratarHTML()` quando aplicavel
Base: exemplo oficial no manual 9.

### P9 — evitar `innerHTML` / `document.write` inseguros
Base: hardening complementar.

### P10 — mutacao de estado via GET exige revisao
Base: hardening complementar alinhado a `assinarLink()`.

### Links e sessão. `verificarLink()` como variante booleana
Faz o mesmo que `validarLink()`, porem devolve true ou false em vez de lancar erro e redirecionar para o login. Usar quando a pagina precisa decidir o fluxo em vez de abortar.

### Sessão. atributo de sessao com prefixo de modulo
Sessao e manipulada por `setAtributo`, `getAtributo`, `isSetAtributo` e `removerAtributo`. Para evitar colisao de nome entre modulos, o nome do atributo usa o prefixo `MD_<SIGLA>_`.
