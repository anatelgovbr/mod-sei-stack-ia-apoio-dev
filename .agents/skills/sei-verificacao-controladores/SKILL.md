---
name: sei-verificacao-controladores
description: >
  Skill padrão de validação para controladores de integração SEI em
  `*Integracao.php`. Audita dispatch e autorização comprovada de cada ação/serviço,
  com drill até a RN, em `processarControladorAjax`, `processarControladorAjaxExterno`,
  `processarControladorWebServices` e `tratarLinkSemAssinatura`, mais o endpoint SOAP
  do módulo, as ações sem login, a entrada e a saída no caminho do controlador e um
  aviso sobre payload sensível. Não assume responsabilidades do controlador central
  do SEI.

  Use quando:
  - alterar métodos de controlador em `*Integracao.php`
  - revisar dispatch de AJAX interno/externo do módulo
  - revisar roteamento de WebServices do módulo
  - revisar `tratarLinkSemAssinatura`
  - revisar endpoint SOAP do módulo (arquivo com `SoapServer`)
---

# sei-verificacao-controladores

## Aplicabilidade

O capítulo 2, item b, de `docs/manuais/sei/manual_md/sei_modulos_manual_dev_2_criacao_e_ativacao.md` admite uma integração sem controlador. `aplicabilidade.py` reconhece o arquivo da classe homônima que estende diretamente `SeiIntegracao` e contém apenas `getNome`, `getVersao` e `getInstituicao`, públicos, sem argumentos e com retorno literal de texto.

Confira também os endpoints SOAP do módulo (CI8). Sem porta de entrada, registre `NOT_APPLICABLE`, não `PASS`. Com endpoint, aplique CI8 mesmo sem controlador na classe. Se o arquivo estiver incompleto, usar herança indireta ou trait, ou contiver método que o analisador não conseguiu extrair, mantenha `CI000` em vez de presumir ausência.

## Regras de validação

| ID | Regra | Severidade | Base |
|---|---|---|---|
| CI1 | `tratarLinkSemAssinatura()` usa `preg_match` restritivo | **Erro** | `references/padroes-controladores.md` CI1 |
| CI2 | `processarControladorWebServices()` faz dispatch explícito por serviço | **Erro** | `references/padroes-controladores.md` CI2 |
| CI3 | `processarControladorAjax*()` faz dispatch explícito por ação | **Erro** | `references/padroes-controladores.md` CI3 |
| CI4 | autorização comprovada em cada ação/serviço, pela regra da porta de entrada | **Erro** no Ajax interno e no web service, **Aviso** no Ajax externo | `references/padroes-controladores.md` CI4, `.agents/security/matriz-vulnerabilidades-sei.md` V03 |
| CI5 | evitar payload sensível em retorno de controlador | **Aviso** | hardening do projeto |
| CI8 | endpoint SOAP do módulo passa toda operação pelo gateway `__call` | **Erro**; **Aviso** para `...Monitorado` público | `references/padroes-controladores.md` CI8 |
| CI9 | ação sem login aparece para o agente justificar | **Aviso** | `references/padroes-controladores.md` CI9 |
| CI10 | entrada normalizada e saída codificada no controlador e nos métodos do drill | **Erro** na entrada, **Aviso** na saída | `references/padroes-controladores.md` CI10 |

Cada regra é avaliada somente no método correspondente. CI1 não aceita um
`preg_match` de outro método, CI2 não aceita um `switch` fora do controlador de
WebServices e CI3 valida separadamente cada `processarControladorAjax*()`.

CI4 nega por padrão (ADR-SEI-011). O auditor faz o drill de cada `case`, no módulo, em outros módulos e no core, com mediação completa: o resultado do `case` é o pior entre as chamadas. Função do PHP fora da lista de funções sem efeito e SQL direto pelo `BancoSEI` contam como execução sem RN. A prova aceita depende da porta de entrada, porque a permissão do SIP só vale no Ajax interno; as tabelas das portas e do drill estão em `references/padroes-controladores.md` CI4. A classe de cada objeto se resolve por evidência: tipo declarado no atributo, no parâmetro ou no retorno, ou instanciação na classe. O nome da variável e o PHPDoc não provam a classe. O CI004 mostra cada caminho sem prova, como `drill: MdXxxItemINT::montar -> MdXxxItemRN::listar (RN sem validação de permissão)`. CI5 apenas sinaliza payload potencialmente sensível e não substitui a autorização de CI4.

Procedimento do agente para cada CI004, CI8 e CI9:

1. Seguir o caminho do CI004 e registrar cada salto com arquivo e linha.
2. `classe não comprovada`: a correção é declarar o tipo do atributo, do parâmetro ou do retorno. No legado, localizar onde o objeto foi instanciado e registrar a classe encontrada como hipótese.
3. `RN sem validação de permissão`, `função do PHP fora de RN` ou `SQL direto fora de RN`: validar na RN com `validarAuditarPermissao` (gate `sei-verificacao-rn`), levando para a RN a operação feita fora dela, ou validar o recurso no `case`.
4. Ação que recebe id de registro: conferir que a RN filtra pelo acesso do usuário ao registro, como unidade, processo restrito ou dono do dado externo. A permissão do recurso não cobre o registro.
5. Ajax externo e ação sem login: conferir que o dado devolvido é público ou que o caminho filtra pelo usuário de `SessaoSEIExterna`.
6. Ação ou serviço novo ou alterado: exigir teste negativo de autorização, com usuário sem o recurso, usuário externo pedindo dado de outra pessoa ou sistema sem credencial. Sem teste automatizavel, o teste entra na resposta como pendente.
7. Relatar como achado só o que tiver o caminho do dado com arquivo e linha; o resto é hipótese.

Origem: em `case` que a mudança não toca, o BLOCK é passivo preexistente e segue a regra de origem da `sei-revisao-tecnica`, que o rebaixa a WARN quando o delta não o agrava. Ação ou serviço novo ou alterado precisa passar.

## Referências Autoritativas

- `references/padroes-controladores.md` (cobre CI1-CI10)
- `docs/architecture/adr/sei/ADR-SEI-011-autorizacao-controladores-integracao.md`
- `.agents/security/matriz-vulnerabilidades-sei.md`
- `fontes/sei/src/main/php/sei/web/SeiIntegracao.php`
- `fontes/sei/src/main/php/sei/web/controlador_ajax.php`
- `fontes/sei/src/main/php/sei/web/controlador_ajax_externo.php`
- `fontes/sei/src/main/php/sei/web/controlador_ws.php`
- `fontes/sei/src/main/php/sei/web/SessaoSEIExterna.php`

## Exit Codes (`--exit-code`)

| Code | Significado |
|---|---|
| 0 | `PASS` com controlador ou endpoint analisado, ou `NOT_APPLICABLE` quando todas as integrações forem mínimas sem porta de entrada |
| 1 | WARN |
| 2 | BLOCK, inclusive entrada inexistente, incompatível, vazia ou inconclusiva |

---

## Testes

```bash
cd .agents/skills/sei-verificacao-controladores && python3 -m unittest test_audit
```

Os testes distinguem o exemplo do manual de uma análise incompleta e verificam o endpoint SOAP separado. Em lote, uma integração mínima não altera o resultado das demais entradas: prevalece `BLOCK`, depois `WARN` e depois `PASS`.

O resto se divide em dois grupos. Um fixa que cada regra realmente barra, com o código
de saída e a linha certa. O outro impede falso positivo, e cada um desses é um caso que
já aconteceu. Falso positivo importa porque auditor que grita à toa é desligado pela
equipe, e aí o gate para de proteger tudo, não só o caso barulhento.
