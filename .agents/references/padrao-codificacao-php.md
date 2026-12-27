# Padrão de Codificação PHP — Convenções SEI/TRF4

Convenções específicas do ecossistema SEI adotadas pelo TRF4, inclusive a indentação prevista no Manual 6.

---

## Disposição dos Elementos

Todo arquivo PHP do SEI deve seguir esta ordem de seções:

1. Bloco de identificação, quando exigido pela instituição
2. Seção de *includes*
3. Declarações de classe ou interface
4. Instanciação de classes e processamentos
5. Liberação de recursos (conexão, resultset, arrays...)
6. Geração de HTML

---

## Bloco de Identificação

Quando a instituição exigir cabeçalho, mantenha o bloco de identificação no início do arquivo. O exemplo abaixo usa o formato do TRF4.

```php
/*

* TRIBUNAL REGIONAL FEDERAL DA 4ª REGIÃO
* 99/99/9999 – criado por SSS
* 99/99/9999 - Alterado por SSS: (descrição resumida...)

*/
```

> **Nota CRUD generator:** não sintetize este bloco em arquivos gerados automaticamente
> a menos que o artefato de origem realmente o exija ou haja solicitação explícita.

---

## Nomenclatura de Classes de Módulo SEI

Para classes novas, use `Md` seguido da sigla da instituição e do nome em PascalCase (capítulo 6). A sigla do módulo usada no SIP pode ser diferente. Confira o recurso no cadastro, não apenas pelo nome da classe.

```
MdAbcPedido
MdRiClassificacao
```

### Nome do arquivo igual ao nome da classe

Cada classe e interface ocupa um arquivo com nome e caixa idênticos à declaração. O capítulo 2 exemplifica `AbcExemploIntegracao.php`. Na árvore local, `abc/exemplo` usa `MdAbcExemploIntegracao.php`. O carregador exige a classe configurada e seu arquivo homônimo, não o prefixo `Md`. Para uma RN, `MdAbcPedidoRN` fica em `MdAbcPedidoRN.php`.

Vale para toda classe do módulo, não só para a de integração. Em servidor Linux o sistema de arquivos diferencia maiúsculas de minúsculas, então divergência de caixa quebra o carregamento em produção mesmo funcionando em ambiente local com sistema de arquivos insensível.

---

## Prefixo de Instâncias

Instâncias de classe usam o prefixo `obj` seguido do nome da classe:

```
objMdAbcPedido
objProcedimentoAPI
```

Múltiplas instâncias da mesma classe usam sufixo descritivo em camelCase (sem sublinhado):

```
objMdAbcPedidoOriginal
objMdAbcPedidoReclassificado
```

---

## Prefixos de Atributos e Variáveis Locais

O tipo do dado determina o prefixo da variável (atributos de classe e variáveis locais seguem
a mesma convenção):

| Tipo             | Prefixo | Exemplo              |
|------------------|---------|----------------------|
| Número           | `num`   | `numIdade`           |
| Valor monetário  | `din`   | `dinSalario`         |
| String           | `str`   | `strNome`            |
| Data             | `dta`   | `dtaNascimento`      |
| Data/Hora        | `dth`   | `dthEntrega`         |
| Array            | `arr`   | `arrObjProcessos`    |
| Booleano         | `bol`   | `bolEntregue`        |

---

## Atributos de Sessão

O módulo grava e lê dados de sessão pelo `SessaoSEI`, sem acessar o array `$_SESSION`. O nome do atributo fica em maiúsculas, com o prefixo `MD_<SIGLA>_`, para não colidir com atributo de outro módulo:

```php
SessaoSEI::getInstance()->setAtributo('MD_ABC_ATRIBUTO_SESSAO', $strValor);
$strValor = SessaoSEI::getInstance()->getAtributo('MD_ABC_ATRIBUTO_SESSAO');
```

`isSetAtributo` e `removerAtributo` completam o conjunto. Os atributos gravados aparecem em **Infra > Atributos de Sessão**.

---

## Sintaxe Moderna de Arrays

Em codigo PHP novo ou alterado, nao usar `array()`.
Use sempre a sintaxe curta `[]`, compativel com o baseline atual do projeto em PHP 8.2.

Exemplos:

```php
$arrItens = [];
$arrItens = ['a', 'b'];
```

Evitar:

```php
$arrItens = array();
$arrItens = array('a', 'b');
```

Regra de migracao:

- Ao editar um trecho, normalizar `array()` para `[]` quando a alteracao for local e segura.
- Nao fazer refatoracao massiva apenas para trocar sintaxe sem necessidade funcional.

---

## Tipagem Segura

Em codigo PHP novo ou alterado, preferir tipagem explicita quando o contrato for
claro e a compatibilidade com a heranca estiver confirmada.

Aplicar por ordem de seguranca:

1. propriedades com atribuicoes estaveis e previsiveis
2. metodos `private` e helpers locais
3. construtores
4. metodos `public`/`protected` sem heranca relevante
5. overrides de classes do core, apenas apos confirmar compatibilidade da assinatura

Regras:

- Em overrides, verificar primeiro a assinatura no core (`SeiIntegracao`, `InfraRN`,
  `InfraDTO` ou classe pai concreta) antes de adicionar ou estreitar tipos.
- Tipo de retorno pode ser adicionado quando o contrato estiver claro e permanecer
  compativel com a heranca.
- Nao adicionar tipo de parametro em override quando o metodo pai estiver sem tipo
  ou quando isso estreitar a assinatura de forma incompativel.
- Preferir tipos nativos (`string`, `int`, `bool`, `float`, `array`, `?Tipo`,
  `int|float`) antes de anotacoes ambiguas.
- Nao introduzir `declare(strict_types=1)` sem solicitacao explicita do desenvolvedor.
- Nao fazer refatoracao estrutural apenas para forcar tipagem.

Paginas procedurais `*_lista.php` e `*_cadastro.php` ficam fora do escopo padrao de
tipagem. So extrair helpers/funcoes para tipar quando o desenvolvedor pedir essa
refatoracao explicitamente.

---

## PHPDoc Breve em Metodos

Metodos PHP novos ou alterados devem receber PHPDoc breve quando a leitura do
comportamento nao for trivial ou quando houver ganho claro de manutencao.

Regras:

- Comecar com uma frase curta explicando o que o metodo faz.
- Incluir `@param`, `@return` e `@throws` quando agregarem contexto util.
- Em arrays, complementar com tipo em PHPDoc quando o tipo interno importar
  (ex.: `string[]`, `MdAptAssocEtapaModeloDTO[]`).
- Evitar comentarios redundantes ou mecanicos, como "Retorna o valor" ou
  "Inicializa a variavel" sem contexto adicional.
- Nao criar blocos longos em funcoes triviais so para repetir a assinatura.

---

## Early Return

Em código PHP novo e nas linhas que a demanda já altera, prefira sair cedo da condição a aninhar `if`/`else`. Mantenha o `if`/`else` quando ele escolhe entre alternativas do mesmo nível e o código continua depois dele, como o SQL por SGBD nos scripts de release.

| Situação | Forma preferida |
|---|---|
| Entrada inválida ou caso que encerra o método | Cláusula de guarda no início, com `return` ou `throw` |
| Um resultado por caso | Um `return` por caso, com o caso final no fim do método |
| `if` que envolve todo o corpo de um laço | `continue` no início do laço |
| Instância única criada sob demanda | `return self::$instance ??= new Classe();` |

Exemplos:

```php
public function obterRotulo(?string $strTipo): string
{
    if ($strTipo === null) {
        return 'Sem tipo';
    }
    return 'Tipo ' . $strTipo;
}

foreach ($arrObjDTO as $objDTO) {
    if ($objDTO->getNumIdUnidade() != $numIdUnidade) {
        continue;
    }
    $arrObjResultado[] = $objDTO;
}
```

Evitar:

```php
public function obterRotulo(?string $strTipo): string
{
    if ($strTipo === null) {
        $strRotulo = 'Sem tipo';
    } else {
        $strRotulo = 'Tipo ' . $strTipo;
    }
    return $strRotulo;
}
```

Regra de migração:

- Código que a demanda não altera fica como está, mesmo com `if`/`else`.

---

## SOLID

Em código PHP novo e nas linhas que a demanda já altera, aplique os princípios SOLID onde couberem, na medida do problema e dentro da regra "Simplicidade primeiro" do `AGENTS.md`.

Exemplo: dependência por parâmetro tipado (inversão de dependência).

- A função recebe por parâmetro tipado a dependência que usa, como `InfraParametro` ou `LogSEI`.
- Quem chama cria a instância no ponto da chamada, com `getInstance()` nos singletons:

```php
MdPetIntimacaoRN::deveOcultarAcessoIntegral(new InfraParametro(BancoSEI::getInstance()), LogSEI::getInstance());
```

- Método `*Conectado` ou `*Controlado`: a `InfraRN` repassa a ele um argumento só, ou um segundo do tipo `InfraException`. A dependência nasce dentro do método e desce por parâmetro aos métodos auxiliares.
- Hook do `*Integracao` chamado pelo core e página PHP: a assinatura é fixa ou ninguém chama por cima. A dependência nasce dentro deles e desce por parâmetro.

## Prefixos de Elementos HTML

Elementos HTML em páginas SEI seguem a tabela abaixo:

| Elemento                    | Prefixo |
|-----------------------------|---------|
| `<input type="text">`       | `txt`   |
| `<input type="password">`   | `pwd`   |
| `<input type="checkbox">`   | `chk`   |
| `<input type="radio">`      | `rdo`   |
| `<input type="submit">`     | `sbm`   |
| `<input type="reset">`      | `rst`   |
| `<input type="file">`       | `fil`   |
| `<input type="hidden">`     | `hdn`   |
| `<input type="image">`      | `img`   |
| `<input type="button">`     | `btn`   |
| `<form>`                    | `frm`   |
| `<div>`                     | `div`   |
| `<table>`                   | `tbl`   |
| `<frame>`                   | `fra`   |
| `<iframe>`                  | `ifr`   |
| `<textarea>`                | `txa`   |
| `<label>`                   | `lbl`   |
| `<select>`                  | `sel`   |

Exemplo:

```
btnFechar
tblAcordaosPublicados
txtNomeParte
```

Em C6, a tabela indica `ifr` e o exemplo usa `ifrmArvore`. Use `ifrArvore` como em `sei/web/arvore_visualizar.php`. A grafia do exemplo por si só não justifica bloqueio. Os prefixos `fra`, `rst` e `lbl` complementam o quadro do manual na convenção local.

Distinga o ID do controle, como `hdnIdCidade`, da chave HTTP exigida pelo contrato, como `id_cidade`, e da coluna física, como `id_md_abc_cidade`. Preserve identificadores técnicos fixos, assinaturas herdadas e nomes de integração exigidos pelo core.

## Diagnostico de acento quebrado

Antes de mexer no conteudo do arquivo, conferir as duas causas possiveis, nesta ordem:

1. **Codificacao do arquivo.** Arquivos PHP e assets textuais proprios de modulo (`.js` e `.css` sob `modulos/**`) sao ISO-8859-1, sem BOM e sem caractere fora de Latin-1: `InfraPagina::adicionarJavaScript()` emite `charset="iso-8859-1"` e `adicionarStyle()` herda `iso-8859-1` da pagina HTML. Bibliotecas de terceiros vendored em UTF-8 (ex.: `*/ws/swagger-ui/*`, carregadas com `charset="UTF-8"`) permanecem em UTF-8 e nao devem ser convertidas para Latin-1.
2. **`default_charset` do PHP.** O runtime precisa estar coerente com `ISO-8859-1`. Arquivo correto com `default_charset` divergente produz acento quebrado do mesmo jeito.

Nao assumir `UTF-8` como padrao implicito do projeto. O erro mais comum e corrigir o arquivo quando o defeito esta no runtime, ou o contrario.

## Convencoes de nomenclatura, quadro completo

| Elemento | Regra |
|---|---|
| Arquivo procedural | Letras minúsculas, números e sublinhado, mais `.php`. Exemplo `md_abc_pedido_lista.php` |
| Classe ou interface | Um arquivo por declaração, com nome e caixa exatos e extensão `.php`. Exemplos `MdAbcPedidoDTO.php`, `MdAbcPedidoInterface.php` e `MdAbcExemploIntegracao.php` |
| Indentacao | De dois a quatro espacos por nivel. **Nunca tabulacao** |
| Nome de classe | Substantivo no singular, prefixo `Md` mais a sigla da instituição, em PascalCase |
| Preposições | Suprima preposições no nome da classe, como em `MdAbcRequisicaoPagamento` |
| Constantes | Todas as letras em maiúsculo; termos compostos separados pelo caractere sublinhado (ex.: `MD_ABC_CONSUMO_MINIMO`) |
| Metodos | Verbo no infinitivo em camelCase (primeira palavra em minúsculas, segunda em diante com inicial maiúscula; sem sublinhado; ex.: cadastrar, calcularJuros) |
| Atributos e variaveis | Prefixo de tipo mais qualificador que descreve o significado, como `numIdadeMinima`, com a primeira letra em maiúscula e as demais em minúsculas; em termos compostos, primeira letra de cada termo em maiúscula e as demais em minúsculas (**não deve utilizar o caractere sublinhado**) |
| Elementos HTML | Prefixo do controle mais qualificador que descreve o propósito, como `txtNome`, `sbmSalvar` ou `hdnIdCidade`, com a primeira letra em maiúscula e as demais em minúsculas; em termos compostos, primeira letra de cada termo em maiúscula e as demais em minúsculas (**não deve utilizar o caractere sublinhado**) |

Para recursos e tabelas, use `md_<sigla>_` com a sigla do módulo. Para parâmetros (`MODULO_<NOME_DO_MODULO>_`) e cache/configuração (`MD_<instituicao/modulo>`), siga `.agents/references/padrao-classes-sistema-sei.md`; para atributos de sessão (`MD_<SIGLA>_`), siga a seção "Atributos de Sessão" acima.

## InfraException

**`try/catch` obrigatorio.** Para que o tratamento de erro ocorra de forma adequada, todo o codigo e implementado com blocos `try ... catch`, encadeando a excecao original. Ver a regra T5 em `.agents/skills/sei-verificacao-rn/references/padroes-transacao.md`.

**Validação de negócio (métodos de instância).** Use uma instância (`$objInfraException = new InfraException();`) para regras de negócio violadas, pois em `InfraPagina::processarExcecao` as validações exibem alerta amigável ao usuário em vez de registrar erro inesperado como `throw new InfraException('...', $e)`:

- `$objInfraException->lancarValidacao($strDescricao)`: lança imediatamente uma única crítica.
- `$objInfraException->adicionarValidacao($strDescricao)`: acumula uma crítica sem interromper o fluxo.
- `$objInfraException->contemValidacoes()`: indica se há críticas acumuladas.
- `$objInfraException->lancarValidacoes()`: lança todas as críticas acumuladas de uma vez. Sem críticas, retorna normalmente.

`lancarValidacao` substitui a lista anterior. Para reunir duas críticas, use `adicionarValidacao` duas vezes e finalize com `lancarValidacoes`. Encadeie a causa com `new InfraException($strDescricao, $e)` e propague até o cliente. Na página, use `PaginaSEI::getInstance()->processarExcecao($e)`. Para warnings, consulte o diagnóstico de `sei-validacao-padrao`.
