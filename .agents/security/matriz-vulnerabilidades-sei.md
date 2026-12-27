# Matriz de Vulnerabilidades do Ecossistema SEI

Vetores de ataque específicos do SEI/InfraPHP. Cada entrada tem padrão vulnerável e seguro para detecção e correção.

Severidade do risco e estado do gate seguem `.agents/references/gates-de-implementacao.md`, regras 5 e 6.

**Gates base**: `.agents/references/gates-de-implementacao.md`
**Checklist operacional**: `.agents/checklists/checklist-seguranca.md`
**Skills**: `sei-verificacao-pagina`, `sei-verificacao-rn`, `sei-verificacao-banco-dados`, `sei-verificacao-controladores`

---

## V01: Ação PHP sem validarLink (CSRF)

**Severidade**: BLOQUEANTE | **Estado confirmado**: `BLOCK` | **Gate**: G3 | **Skill**: `sei-verificacao-pagina` P1

Arquivo PHP de ação sem `validarLink()` no início permite URLs forjadas no contexto do usuário.

```php
// VULNERÁVEL ($numId validado conforme V06)
$objDTO->setNumId($numId);

// SEGURO
SessaoSEI::getInstance()->validarLink();
SessaoSEI::getInstance()->validarPermissao('md_ri_listar');
$objDTO->setNumId($numId);
```

---

## V02: Ação PHP sem validarPermissao (Escalada de Privilégio)

**Severidade**: BLOQUEANTE | **Estado confirmado**: `BLOCK` | **Gate**: G3 | **Skill**: `sei-verificacao-pagina` P2

`validarLink()` sem `validarPermissao()` deixa o link válido executável por qualquer usuário.

Métodos `*Controlado` são `protected` e chamados sem o sufixo via `InfraRN::__call`. `cadastrar`, `alterar` e `bloquear` recebem um único DTO; `excluir`, `desativar` e `reativar` recebem um array de DTOs.

```php
// VULNERÁVEL
SessaoSEI::getInstance()->validarLink();
$objRN->excluir([$objDTO]); // sem validarPermissao

// SEGURO
SessaoSEI::getInstance()->validarLink();
SessaoSEI::getInstance()->validarPermissao('md_ri_adm_excluir');
$objRN->excluir([$objDTO]);
```

---

## V03: Ação AJAX ou WS sem autorização no caminho (Autorização Insuficiente)

**Severidade**: BLOQUEANTE | **Estado confirmado**: `BLOCK` | **Gate**: G8 | **Skill**: `sei-verificacao-controladores` CI4

O controlador global valida o link, mas não a permissão, e a autorização se comprova pela porta de entrada (ADR-SEI-011, drill em `sei-verificacao-controladores` CI4). No Ajax interno, toda chamada do `case` chega a uma RN que valida a permissão, ou o `case` valida o recurso antes de executar. No web service não há sessão, então só a credencial do sistema autoriza. No Ajax externo a permissão do SIP não vale, e o caminho filtra pelo usuário da sessão ou devolve só dado público.

```php
// VULNERÁVEL: executa sem passar por RN e sem validar
case 'md_ri_cep_consultar':
    return MdRiCorreiosWS::consultarCep(...);

// SEGURO se MdRiConsultaRN::consultarCpf chama validarAuditarPermissao; VULNERÁVEL se não chama
case 'md_ri_cpf_consultar':
    return (new MdRiConsultaRN())->consultarCpf(...);

// SEGURO: sem RN no caminho, valida o recurso no case
case 'md_ri_cep_consultar':
    SessaoSEI::getInstance()->validarPermissao('md_ri_cep_consultar');
    return MdRiCorreiosWS::consultarCep(...);
```

---

## V04: XSS via saída sem escape

**Severidade**: ALTA | **Estado confirmado**: `BLOCK` | **Gate**: G7 | **Skill**: `sei-verificacao-pagina` P8/P9

InfraPHP não faz escape automático. Saída sem `PaginaSEI::tratarHTML()` abre XSS.
P8 retorna `BLOCK` quando a saída dinâmica sem tratamento for confirmada. P9
retorna `BLOCK` somente quando fonte dinâmica e sink inseguro forem confirmados;
heurística inconclusiva retorna `WARN`.

```php
// VULNERÁVEL
echo '<td>' . $objDTO->getStrNome() . '</td>';

// SEGURO
echo '<td>' . PaginaSEI::tratarHTML($objDTO->getStrNome()) . '</td>';
```

---

## V05: SQL Injection via concatenação

**Severidade**: BLOQUEANTE | **Estado confirmado**: `BLOCK` | **Checklist**: B6

Concatenação de entrada em SQL customizado dentro de `*BD.php`.

```php
// VULNERÁVEL
$strSQL = "SELECT * FROM md_ri_cadastro WHERE str_nome LIKE '%" . $strBusca . "%'";

// SEGURO: normalizar e limitar antes de usar como critério
$strNome = PaginaSEI::GET('str_nome');
if (!is_string($strNome)) {
    throw new InfraException('Nome inválido.');
}
$strNome = substr(trim($strNome), 0, 100);
$objDTO->adicionarCriterio(['Nome'], [InfraDTO::$OPER_IGUAL], [$strNome]); // nome do atributo sem o prefixo Str

// SEGURO: SQL próprio na BD, com cada valor formatado pelo banco
$objBanco = $this->getObjInfraIBanco();
$strSQL = 'SELECT id_md_ri_cadastro FROM md_ri_cadastro WHERE str_nome = ' . $objBanco->formatarGravacaoStr($objDTO->getStrNome());
```

---

## V06: Uso de $_REQUEST

**Severidade**: ALTA | **Estado confirmado**: `BLOCK` | **Gate**: G5 | **Skill**: `sei-verificacao-pagina` P5/P6

`$_REQUEST` mescla GET/POST/COOKIE sem distinguir origem. O mesmo gate cobre
`$_GET` e `$_POST` diretos sem normalização explícita. `PaginaSEI::GET/POST` recebe só
o nome do campo e devolve o valor sem tratamento, ou `null`: quem chama converte e valida o tipo.

```php
// VULNERÁVEL
$numId = $_REQUEST['id'];

// SEGURO
$numId = filter_var(PaginaSEI::GET('id'), FILTER_VALIDATE_INT);
if ($numId === false) {
    throw new InfraException('Identificador inválido.');
}
```

---

## V07: Efeito colateral dentro de transação

**Severidade**: ALTA | **Estado confirmado**: `BLOCK` | **Gate RN**: T6 | **Skill**: `sei-verificacao-rn`

Efeitos colaterais (email, Solr, API externa) dentro do bloco transacional podem
desfazer toda a persistência. O método `*Controlado` deve conter apenas
persistência. Efeitos externos ocorrem no wrapper público somente depois do
retorno de `*Controlado`.

Exemplo vulnerável, exemplo seguro e as três técnicas do wrapper estão em `.agents/skills/sei-verificacao-rn/references/padroes-transacao.md`, regra T6, que o `AGENTS.md` nomeia como template.

---

## V08: Encoding incompatível com a conversão Latin-1 em arquivo PHP

**Severidade**: BLOQUEANTE | **Estado confirmado**: `BLOCK` | **Gate**: G1 | **Skill**: revisão de PHP alterado

SEI opera com conversão para ISO-8859-1 no blob final. BOM ou caractere fora de Latin-1
causa corrupção silenciosa de strings com acentos.

Detecção: validar ausência de BOM e ausência de caracteres fora de Latin-1 no blob final,
considerando a conversão definida em `.gitattributes`. Worktree UTF-8, por si só, não
caracteriza achado.

---

## V09: Exposição de stacktrace

**Severidade**: ALTA | **Estado sem gate bloqueante específico**: `WARN`

Exceção com `getMessage()` ou stack exibido na resposta HTTP expõe paths, classes e queries.

```php
// VULNERÁVEL
catch (Exception $e) { echo $e->getTraceAsString(); }

// SEGURO: na RN/BD, encadear a exceção e tratá-la na camada 1 com processarExcecao($e)
catch (Exception $e) {
    throw new InfraException('Erro ao processar operação.', $e);
}

// Na camada 1 (página), exibir erro tratado sem vazar stacktrace:
catch (Exception $e) {
    PaginaSEI::getInstance()->processarExcecao($e);
}

// Log explícito quando necessário (sem PII nem segredos):
LogSEI::getInstance()->gravar('Erro ao processar operação.', InfraLog::$ERRO);
```

---

## V10: Log com PII ou segredos

**Severidade**: BLOQUEANTE para segredos; ALTA para PII | **Estado**: `BLOCK` para segredo confirmado; `WARN` para PII isolada | **Checklist**: L1/L2

PII (CPF, email) ou segredos (tokens, senhas) em logs viola LGPD e cria vetor persistente.

```php
// VULNERÁVEL
LogSEI::getInstance()->gravar('Usuário ' . $strCpf . ' token ' . $strToken, InfraLog::$INFORMACAO);

// SEGURO
LogSEI::getInstance()->gravar('Operação realizada. ID: ' . $numIdInterno, InfraLog::$INFORMACAO);
```

---

## Índice por Severidade

| BLOQUEANTE | ALTA |
|---|---|
| V01 Sem validarLink | V04 XSS sem escape |
| V02 Sem validarPermissao | V06 $_REQUEST |
| V03 AJAX ou WS sem autorização no caminho | V07 Efeito colateral em transação |
| V05 SQL Injection | V09 Stacktrace exposto |
| V08 Encoding incompatível com Latin-1 | |
| V10 Log com PII/segredos | |
