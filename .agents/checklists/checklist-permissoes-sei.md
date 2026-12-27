# Checklist de Permissões SEI

Checklist operacional para revisar autenticação, autorização, link assinado e
recursos SIP em módulos SEI.

## Fontes de verdade

- `.agents/references/gates-de-implementacao.md` - `G3`, `G4`, `G8`, `G9`, `D1`
- `.agents/security/matriz-vulnerabilidades-sei.md` - `V01`, `V02`, `V03`
- `.agents/checklists/checklist-seguranca.md` - seções `1.1`, `1.2`, `1.4`, `1.6`
- `.agents/skills/sei-verificacao-pagina/SKILL.md`
- `.agents/skills/sei-verificacao-controladores/SKILL.md`

## Quando usar

- páginas `*_lista.php`, `*_cadastro.php`
- handlers de salvar, excluir, desativar e reativar
- `*Integracao.php` com AJAX ou WebServices
- revisão de recursos SIP e menus internos

## Checklist operacional

| # | Item | Origem | Severidade |
|---|---|---|---|
| 1 | A página inicia com `validarLink()` | `V01`, `G3`, `P1` | BLOQUEANTE |
| 2 | A página inicia com `validarPermissao()` ou `validarAuditarPermissao()` após `validarLink()`. Página de usuário externo: cada ação filtra pelo usuário externo ou só mostra dado público | `V02`, `G3`, `P2` | BLOQUEANTE |
| 3 | Toda ação de escrita usa link assinado com `assinarLink()` | `G4`, `P4` | BLOQUEANTE |
| 4 | UI condicional usa `verificarPermissao()` para esconder ações não autorizadas | `P7` | ALTA |
| 5 | Cada ação de `processarControladorAjax*()` e cada serviço de `processarControladorWebServices()` comprova a autorização pela porta de entrada: RN que valida ou recurso validado no `case` no Ajax interno, credencial do sistema no web service, filtro pelo usuário da sessão ou dado público no Ajax externo | `V03`, `G8`, `A2`, `A5`, `CI4` | BLOQUEANTE |
| 6 | `tratarLinkSemAssinatura()` usa regra restritiva e não abre rota arbitrária | `G8`, `A3`, `CI1` | BLOQUEANTE |
| 7 | Fluxos de escrita não dependem apenas da tela; a camada executora mantém validação de permissão quando aplicável | nota `P2`, `L3` | ALTA |
| 8 | Recurso SIP correspondente existe e o nome segue `md_<sigla>_<acao>` | `D1` | BLOQUEANTE |
| 9 | Escrita via GET está ausente ou fortemente justificada; preferir POST assinado | `G9`, `P10` | ALTA |

## Evidências que costumam aparecer

- página interna com `validarLink()` mas sem `validarPermissao()`
- página com permissão comentada
- handler `*_salvar.php` validando apenas link
- RN de escrita com `validarAuditarPermissao()` comentado ou ausente
- ação de AJAX ou serviço de WS cuja autorização o drill da CI4 não comprova
