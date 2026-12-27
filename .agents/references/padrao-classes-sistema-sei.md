# Classes de Sistema do SEI

Classes utilitarias do core que o modulo consome.

Todas seguem o mesmo cuidado: **chave global exige prefixo do modulo**, senao um modulo sobrescreve o valor de outro na mesma instalacao. O prefixo e `MD_<instituicao/modulo>` no CacheSEI e no ConfiguracaoSEI, e `MODULO_<NOME_DO_MODULO>_` no InfraParametro.

## SessaoSEI

Use `SessaoSEI::getInstance()`. Consulte os dados pelo contexto correto.

- Usuário no SIP: `getNumIdUsuario`, `getStrIdOrigemUsuario`, `getStrSiglaUsuario`, `getStrNomeUsuario`.
- Órgão do usuário: `getNumIdOrgaoUsuario`, `getStrSiglaOrgaoUsuario`, `getStrDescricaoOrgaoUsuario`.
- Unidade atual: `getNumIdUnidadeAtual`, `getStrIdOrigemUnidadeAtual`, `getStrSiglaUnidadeAtual`, `getStrDescricaoUnidadeAtual`.
- Órgão da unidade: `getNumIdOrgaoUnidadeAtual`, `getStrSiglaOrgaoUnidadeAtual`, `getStrDescricaoOrgaoUnidadeAtual`.

O ID de origem identifica o registro no sistema de origem. Para atributos, siga “Atributos de Sessão” em `padrao-codificacao-php.md`. `isSetAtributo` usa `isset` e distingue vazio de ausência ou nulo. `getAtributo` devolve `''` quando ausente. Consulte Infra/Atributos de Sessão e Infra/Cache em Memória com permissão do perfil Informática. Para links e permissão, veja `sei-verificacao-pagina/references/padroes-seguranca.md`.

## CacheSEI

Acesso ao servidor de cache em memoria, memcache.

| Item | Regra |
|---|---|
| Nome do atributo | Usar o prefixo `MD_<instituicao/modulo>` para evitar nome duplicado |
| Tempo de expiracao | Usar `CacheSEI::getInstance()->getNumTempo()` para obter o valor configurado, com padrão de 3600 segundos se faltar `CacheSEI/Tempo` |
| Acesso | Singleton, por `getInstance()` |
| Valor | Diferente de `null` e `false` (divergência do Manual Cap. 3 L524: em `InfraCache.php:113,126`, `getAtributo` retorna `null` só quando o cache está desabilitado/desconectado e `false` em cache miss com Memcache/Redis ativo; teste `=== null` ou `=== false` para preservar zero e string vazia) |

```php
CacheSEI::getInstance()->setAtributo(
    'MD_ABC_LISTA_TIPOS',
    $arrTipos,
    CacheSEI::getInstance()->getNumTempo()
);
```

Leia com `CacheSEI::getInstance()->getAtributo($strChave)`. Reserve `null` e `false` para indicar indisponibilidade ou ausência.

## InfraParametro

Le e grava parametros na tabela `infra_parametro`, visiveis no menu Infra/Parametros.

| Item | Regra |
|---|---|
| Construcao | Quem chama cria `new InfraParametro(BancoSEI::getInstance())` e passa o objeto por parametro tipado para a funcao que le o parametro (secao "SOLID" de `padrao-codificacao-php.md`) |
| Nome do parametro | Usar o prefixo `MODULO_<NOME_DO_MODULO>_`, como `MODULO_PETICIONAMENTO_`. Diferenca consciente em relacao ao manual (cap. 3), que pede `MD_<instituicao/modulo>`. O parametro de versao do script de release fica `VERSAO_MODULO_<NOME_DO_MODULO>` |
| Gravacao | Se o parametro nao existir sera criado; se existir sera atualizado |
| `getValor($nome)` | Lanca `InfraException` com "Parametro <nome> nao encontrado." quando o parametro nao existe |
| `getValor($nome, false)` | Devolve `null` quando o parametro nao existe |
| Tipo do valor | Texto (`string`) ou `null`: a coluna `valor` e texto e o DTO usa `Str`; a tela Infra/Parametros grava o valor vazio como `null` |

A assinatura completa é `getValor($strNome, $bolErroNaoEncontrado = true, $strValorPadrao = null)`. O terceiro argumento vale para ausência com o segundo em `false`. `isSetValor($strNome)` testa existência, inclusive com valor vazio. O cache converte `null` em `''`, por isso a leitura repetida pode devolver string vazia. Trate ambos como vazio após comprovar a existência.

`listarValores($arrNomes = null, $bolErroNaoEncontrado = true)` retorna valores por nome. Lista nula ou vazia consulta todos. Com nomes específicos, o padrão lança exceção por ausência. Com `false`, omite os ausentes. O valor nulo vem como `''`.

### Tipo do parametro de modulo

| Tipo | Quem controla | Exemplo | Parametro ausente, vazio ou com valor nao aceito |
|---|---|---|---|
| Controle do modulo | Script de instalacao e o proprio modulo | `VERSAO_MODULO_<MODULO>`, ID de serie criado pelo script | Interromper a operacao com `InfraException` que cita o nome do parametro |
| Funcional | O orgao, em Infra/Parametros; o orgao pode deixar sem configurar | `MODULO_PETICIONAMENTO_OCULTA_GERAR_INTIMACAO_ACESSO_INTEGRAL` | Manter o comportamento padrao do modulo |

### Parametro funcional

Cada estado tem comportamento definido no plano e nos requisitos tecnicos do modulo:

| Estado | Comportamento |
|---|---|
| Parametro nao existe no banco | Comportamento padrao |
| Parametro existe com valor vazio (`null` ou `''`) | Comportamento padrao |
| Valor padrao gravado pelo script (ex.: `0`) | Comportamento padrao |
| Cada valor aceito (ex.: `1`) | Comportamento definido para o valor |
| Valor nao aceito (ex.: `S`, `01`, `2`) | Comportamento padrao e aviso em Infra/Log (`InfraLog::$AVISO`) com o nome do parametro e o valor encontrado |

Implementacao:

- Ler em um metodo por parametro, com retorno tipado, que recebe `InfraParametro` e `LogSEI` por parametro; metodo booleano com nome em portugues, como `deveOcultarAcessoIntegral`.
- Ler com `getValor($nome, false)`.
- Guardar o nome e os valores aceitos em `public const` da RN.
- Comparar o texto com `===` e as constantes.
- Escrever o aviso com o nome, o valor encontrado e o comportamento mantido, sem chamar o valor de invalido.
- No script de release, criar o parametro com o valor padrao so quando ele nao existe (`isSetValor` + `setValor`), com as constantes da RN.
- Documentar os estados so nos requisitos tecnicos do modulo.

Teste:

- Cobrir cada estado no data provider: ausente (`null`), vazio, valor padrao, cada valor aceito e valores nao aceitos.
- Stub: `$this->createStub(InfraParametro::class)` com `willReturnMap([[NOME, false, null, $valor]])`; o stub devolve `null` quando o codigo pede outro nome.
- Log: `LogSEI::gravar` passa pelo `__call` da `InfraRN`; conferir o `INSERT INTO infra_log` no `BancoSEIFake`, com o `LogSEIFake` da `BaseTest`.
- Exemplo: `tests/unit/sei/web/modulos/peticionamento/rn/MdPetIntimacaoRNTest.php`.

## InfraDebug

Lê e grava informações de debug, armazenando os registros na sessão. Singleton: acesse sempre por `InfraDebug::getInstance()`.

As opções persistem em sessão. Leia o estado inicial com `isBolLigado()`, `isBolDebugInfra()` e `isBolEcho()`. `setBolLigado` controla `gravar`, `setBolDebugInfra` inclui registros da infraestrutura e `setBolEcho` imprime o conteúdo. `limpar()` apaga registros, preservando os flags. `getStrDebug()` recupera o texto. Para diagnóstico autorizado, confira o estado inicial, limpe registros, habilite só as opções necessárias e visualize com `PaginaSEI::getInstance()->montarAreaDebug()`. Restaure as opções em `finally`, inclusive após exceção.

Debug ligado para depurar nao chega a entrega. Conferencia na secao "Debug desligado" de `sei-validacao-padrao`.

## ConfiguracaoSEI

Lê informações do arquivo de configurações do sistema `ConfiguracaoSEI.php`. Singleton: acesse sempre por `ConfiguracaoSEI::getInstance()`.

| Item | Regra |
|---|---|
| Nome do grupo | Usar o prefixo `MD_<instituicao/modulo>` para evitar nome duplicado |
| Leitura | Permitida pelo modulo |
| `getValor($strGrupo, $strChave = null, $bolErroNaoEncontrado = true, $strValorPadrao = null)` | Lança `InfraException` por padrão quando o grupo ou a chave não existe; para chaves opcionais, passar `false` e o `$strValorPadrao` |
| `isSetValor($strGrupo, $strChave = null)` | Verifica apenas se a chave existe na configuração (e não é `null`), não se o valor está vazio |
| Escrita no arquivo | Ver o guardrail de Core no `AGENTS.md`: o agente nao edita por conta propria, e a edicao para registrar o modulo na chave `Modulos` exige autorizacao explicita do desenvolvedor |

Em `getValor`, chave omitida ou vazia devolve o grupo. Em `isSetValor`, testa a presença do grupo.

## BancoSEI

Use `BancoSEI::getInstance()`. Para conexão e transação, siga T7 e T10 de `sei-verificacao-rn/references/padroes-transacao.md`. `getIdConexao()` devolve identificador ou nulo. Em SQL próprio da BD, `consultarSql` retorna linhas e `executarSql($strSql, $arrCamposBind = null)` retorna a quantidade afetada. O capítulo 3, linhas 767–779, descreve o bind de CLOB no Oracle. Confira os adaptadores e a seção “Bind de campos CLOB” de `padrao-modelagem-dados.md` antes de escrever SQL próprio.

## LogSEI

Grava registros na tabela `infra_log`, visiveis no menu Infra/Log. Singleton.

```php
LogSEI::getInstance()->gravar('texto do log', InfraLog::$INFORMACAO);
```

Assinatura: `gravar($strTexto, $strStaTipo = 'E')`. O parâmetro `$strTexto` deve ser não vazio (string vazia lança `InfraException`). Tipos válidos em `InfraLog`: `InfraLog::$ERRO` (`'E'`, padrão), `InfraLog::$AVISO` (`'A'`), `InfraLog::$INFORMACAO` (`'I'`) e `InfraLog::$DEBUG` (`'D'`). Nunca gravar segredo nem dado pessoal no log.
