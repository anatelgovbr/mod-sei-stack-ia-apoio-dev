# Padrões de Controladores de Integração: Referência Resumida

Padrões e decisões do projeto para os controladores de `*Integracao.php`.

## CI1 - `tratarLinkSemAssinatura()`

Deve usar `preg_match` restritivo sobre o link recebido, com a ação e o formato de cada parâmetro.
Nunca aceitar qualquer string sem validação de formato. O método só decide se o core assina o link e redireciona; não executa a ação.

```php
public function tratarLinkSemAssinatura($strLink) {
    return preg_match('/^controlador\.php\?acao=md_<sigla>_item_consultar&id_md_<sigla>_item=[0-9]+$/', $strLink) === 1;
}
```

## CI2 - `processarControladorWebServices()`

Dispatch explícito por serviço: cada serviço mapeado individualmente.
Nunca usar call dinâmico ou `eval`. O método devolve o caminho do WSDL (arquivo que descreve o serviço), que o core lê e entrega.

```php
public function processarControladorWebServices($strServico) {
    switch ($strServico) {
        case 'md_<sigla>_servico_a':
            return __DIR__ . '/ws/md_<sigla>_servico_a.wsdl';
        case 'md_<sigla>_servico_b':
            return __DIR__ . '/ws/md_<sigla>_servico_b.wsdl';
    }

    return null;
}
```

**Ação ou serviço de outro módulo.** O core chama cada módulo ativo até receber um retorno diferente de `null` (`controlador_ws.php` e `controlador_ajax.php`, ramo `default`). O nome não reconhecido pode ser de outro módulo: devolva `null`. Exceção nesse ponto interrompe a busca e derruba os módulos seguintes. A assinatura mantém o parâmetro de `SeiIntegracao`; sem ele, o PHP 8.2 encerra com erro fatal.

## CI3 - `processarControladorAjax()` / `processarControladorAjaxExterno()`

Dispatch explícito por ação: cada ação mapeada em um `case` próprio. A autorização de cada ação segue CI4.

```php
public function processarControladorAjax($strAcaoAjax) {
    $xml = null;

    switch ($strAcaoAjax) {
        case 'md_<sigla>_item_auto_completar':
            $xml = MdXxxItemINT::autoCompletar(PaginaSEI::POST('palavras_pesquisa'));
            break;
    }

    return $xml;
}
```

## CI4 - Autorização comprovada em cada ação ou serviço

Padrão: a permissão do usuário é validada na RN, que tem validador próprio, o gate `sei-verificacao-rn`. Na sessão externa e no web service a `SessaoSEI` sobe desabilitada (`SessaoSEIExterna.php:23` e `controlador_ws.php:9`), e nesse estado `verificarPermissao` devolve `true` (`InfraSessao.php:902`). `SessaoSEIExterna::validarPermissao` também devolve `true` (`SessaoSEIExterna.php:308`). Por isso a permissão do SIP só autoriza no Ajax interno.

Decisão (ADR-SEI-011): negar por padrão. Cada `case` passa pelo drill, e a autorização se comprova pela regra da porta de entrada:

| Porta | O que o core garante | Prova que o `case` precisa ter | Sem prova |
|---|---|---|---|
| `processarControladorAjax` | link assinado e sessão do usuário | valida o recurso no `case` antes de executar, ou toda chamada chega a uma RN que valida a permissão ou não executa regra de negócio | BLOCK |
| `processarControladorWebServices` | nenhuma sessão de usuário | só devolve o caminho do WSDL, ou valida a credencial do sistema, como `$objMdXxxWS->validarPermissao()`, antes de executar | BLOCK |
| `processarControladorAjaxExterno` | link assinado da sessão externa | o caminho filtra pelo usuário de `SessaoSEIExterna` (`getNumIdUsuarioExterno`, `getNumIdAcessoExterno`) ou devolve só dado público | WARN, para o agente confirmar |
| ação de `obterAcoesAjaxExternasSemLogin` | nenhuma sessão | devolve só dado público | WARN (CI9) |

O drill classifica cada chamada:

| Chamada encontrada no drill | Resultado |
|---|---|
| Método de RN que valida a permissão, nele ou em método que ele chama, inclusive nas variantes `Conectado`, `Controlado` e `Interno` | O drill para: chamada comprovada no Ajax interno |
| Método de RN sem validação | `RN sem validação de permissão` |
| Classe `*INT`, WS ou outra classe do módulo, de outro módulo ou do core, ou método da própria classe | O drill entra no método, inclusive herdado, e continua, até 6 níveis |
| `SessaoSEI`, `PaginaSEI`, `BancoSEI`, `ConfiguracaoSEI`, `LogSEI`, `CacheSEI`, `Infra*`, DTO, API, exceções e classes nativas de data e XML | Não executa regra de negócio |
| `executarSql`, `consultarSql` ou `paginarSql` do `BancoSEI` | `SQL direto fora de RN` |
| Função do PHP sem efeito fora da requisição: texto, lista, número, tipo, data, JSON, codificação e cabeçalho da resposta | Não executa regra de negócio |
| Leitura de arquivo fixo, sem variável nos argumentos, como a documentação do módulo ou o corpo da requisição em `php://input` | Não executa regra de negócio |
| Qualquer outra função, inclusive função global do módulo: arquivo, rede, processo, banco, e-mail ou código que o drill não segue, como `eval` e `call_user_func` | `função do PHP fora de RN` |
| Classe `*BD`, classe ou método que o drill não encontra, ou mais de 6 níveis | `BD`, `classe não encontrada`, `método não encontrado` ou `mais de 6 níveis` |
| Objeto cuja classe a evidência não comprova, inclusive `InfraRN` ou `InfraBD` sem a classe concreta | `classe não comprovada` |

Mediação completa: o resultado do `case` é o pior entre as chamadas, e uma chamada sem prova basta para o `case` não passar.

A classe de cada objeto se resolve por evidência, nesta ordem:

1. `new` na própria expressão ou atribuição à variável no mesmo método.
2. Tipo declarado no parâmetro, na propriedade ou no construtor com promoção.
3. Atribuição ao atributo em algum método da classe ou da classe-mãe.
4. Retorno do método que cria o objeto: `getInstance()`, tipo de retorno declarado ou expressão de cada `return`.

O nome da variável e o PHPDoc não provam a classe, porque o PHP não os confere. Método de acesso do InfraDTO (`get`, `set`, `ret`, `is`, `unSet`, `adicionarCriterio` e afins) em objeto sem classe comprovada não conta, porque o InfraDTO não executa regra de negócio.

```php
// Passa: o drill chega a MdXxxItemRN::listar, que valida a permissão
case 'md_<sigla>_item_auto_completar':
    $xml = MdXxxItemINT::autoCompletar(PaginaSEI::POST('palavras_pesquisa'));
    break;

// Passa: o atributo tem tipo declarado, e o drill segue MdXxxItemRN
private MdXxxItemRN $objMdXxxItemRN;

case 'md_<sigla>_item_listar':
    $xml = $this->objMdXxxItemRN->listar($objMdXxxItemDTO);
    break;

// Sem RN no caminho (serviço externo): valida o recurso antes de executar
case 'md_<sigla>_cep_consultar':
    SessaoSEI::getInstance()->validarPermissao('md_<sigla>_cep_consultar');
    $xml = MdXxxCorreiosWS::consultarCep(PaginaSEI::POST('cep'));
    break;

// Ajax externo: o caminho filtra pelo usuário da sessão
case 'md_<sigla>_procuracao_listar':
    $xml = MdXxxProcuracaoINT::listar(SessaoSEIExterna::getInstance()->getNumIdUsuarioExterno());
    break;
```

## CI5 - Payload sensível em retorno

Evitar retornar em AJAX campos sensíveis (senhas, tokens, chaves) mesmo que
o usuário tenha permissão para a ação.

## CI6 - Contrato de entrada e saída de cada controlador

O dispatch de CI2 e CI3 depende de receber o parâmetro certo, então o nome do parâmetro faz parte da regra.

| Método | Parâmetro recebido | Origem |
|---|---|---|
| `processarControlador()` | `$strAcao`, ação recebida na URL | manual 9, processarControlador |
| `processarControladorExterno()` | `$strAcao`, ação recebida na URL | manual 9, processarControladorExterno |
| `processarControladorPublicacoes()` | `$strAcao`, ação recebida na URL | manual 9, processarControladorPublicacoes |
| `processarControladorAjax()` | `$strAcaoAjax`, ação ajax recebida na URL | manual 9, processarControladorAjax |
| `processarControladorAjaxExterno()` | `$strAcaoAjax`, ação ajax recebida na URL | manual 9, processarControladorAjaxExterno |
| `processarControladorWebServices()` | `$strServico`, serviço recebido na URL | manual 9, processarControladorWebServices |
| `tratarLinkSemAssinatura()` | `$strLink`, link sem assinatura para redirecionamento automático | manual 9, tratarLinkSemAssinatura |
| `validarLoginUsuarioExterno()` | `$objUsuarioAPI` com IdUsuario, Sigla, Nome e StaTipo | manual 9, validarLoginUsuarioExterno |

Retornos obrigatórios:

- `tratarLinkSemAssinatura()` devolve `$bolValido`, booleano true ou false. Não devolve o link tratado.
- `validarLoginUsuarioExterno()` devolve booleano.

## CI7 - URL de referência do WSDL

O WebService do módulo é publicado em `https://[servidor]/sei/controlador_ws.php?servico=[nome do serviço do módulo]`.

O nome do serviço na URL é o mesmo valor que `processarControladorWebServices()` recebe em `$strServico`, então o dispatch de CI2 precisa cobrir exatamente os nomes publicados.

## CI8 - Endpoint SOAP do módulo

O WSDL que `processarControladorWebServices` devolve aponta para o arquivo do módulo que cria o `SoapServer`, e a chamada SOAP chega a esse arquivo sem passar pelo `*Integracao.php`. Padrão do core (`SeiWS`): a classe do `setClass` herda um gateway `__call`, que valida sistema, serviço e endereço, e cada operação fica em um método `protected` chamado `<operacao>Monitorado`.

| Situação | Resultado |
|---|---|
| Classe do `setClass` sem `__call`, nela ou na classe-mãe | BLOCK |
| Operação do WSDL que é método público da classe | BLOCK: a chamada SOAP pula o `__call` |
| `SoapServer` sem WSDL (`null`) com método público | BLOCK: sem WSDL, todo método público vira operação |
| `...Monitorado` público | WARN: só o conteúdo do WSDL impede a chamada direta; declarar `protected` |

## CI9 - Ação sem login

Ação listada em `obterAcoesAjaxExternasSemLogin` ou `obterAcoesExternasSemLogin` roda sem usuário na sessão e é superfície pública. O auditor lista cada uma (WARN), e o agente confirma que ela só devolve dado público.

## CI10 - Entrada e saída no caminho do controlador

Vale para o corpo dos métodos controladores e para cada método que o drill percorre fora de RN e BD.

| Situação | Resultado |
|---|---|
| `$_REQUEST` | BLOCK |
| `$_GET` ou `$_POST` lido direto, salvo a chave `acao` | BLOCK: usar `PaginaSEI::POST` ou `PaginaSEI::GET` e normalizar o tipo |
| Texto com tag XML ou HTML concatenado com variável | WARN: o agente confere se o valor foi codificado |
| `echo` ou `print` com variável | WARN: a resposta sai fora do retorno do controlador |
