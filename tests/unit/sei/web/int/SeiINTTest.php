<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class SeiINTTest extends TestCase
{
    #[DataProvider('casosIntervalo')]
    public function testCalculaIntervaloSemCorromperBytes(?string $range, int $tamanho, array $esperado): void
    {
        $entrada = $range;

        $resultado = SeiINT::calcularIntervaloMidia($entrada, $tamanho);

        self::assertSame($esperado, $resultado);
    }

    public static function casosIntervalo(): iterable
    {
        yield 'integral' => [null, 10, [200, 0, 9]];
        yield 'fechado' => ['bytes=2-4', 10, [206, 2, 4]];
        yield 'aberto' => ['bytes=7-', 10, [206, 7, 9]];
        yield 'sufixo' => ['bytes=-3', 10, [206, 7, 9]];
        yield 'fim limitado' => ['bytes=2-99', 10, [206, 2, 9]];
        yield 'sufixo maior' => ['bytes=-99', 10, [206, 0, 9]];
        yield 'fora' => ['bytes=10-', 10, [416, 0, 0]];
        yield 'sufixo zero' => ['bytes=-0', 10, [416, 0, 0]];
        yield 'vazio' => [null, 0, [200, 0, 0]];
        yield 'intervalo vazio' => ['bytes=0-', 0, [416, 0, 0]];
        yield 'inverso ignorado' => ['bytes=5-2', 10, [200, 0, 9]];
        yield 'multiplo ignorado' => ['bytes=0-1,4-5', 10, [200, 0, 9]];
        yield 'invalido ignorado' => ['bytes=abc', 10, [200, 0, 9]];
        yield 'unidade invalida' => ['items=0-1', 10, [200, 0, 9]];
        yield 'overflow inicio' => ['bytes=999999999999999999999999-', 10, [416, 0, 0]];
        yield 'overflow fim' => ['bytes=2-999999999999999999999999', 10, [206, 2, 9]];
        yield 'overflow sufixo' => ['bytes=-999999999999999999999999', 10, [206, 0, 9]];
        yield 'zeros iniciais' => ['bytes=0002-0004', 10, [206, 2, 4]];
    }

    #[DataProvider('casosModo')]
    public function testMantemPrecedenciaDoOriginal(mixed $modo, bool $download, bool $original, ?string $esperado): void
    {
        $entrada = $modo;

        $resultado = SeiINT::normalizarModoVisualizacao($entrada, $download, $original);

        self::assertSame($esperado, $resultado);
    }

    public static function casosModo(): iterable
    {
        yield 'legado' => [null, false, false, null];
        yield 'markdown' => ['markdown', false, false, 'markdown'];
        yield 'video' => ['video', false, false, 'video'];
        yield 'midia' => ['midia', false, false, 'midia'];
        yield 'download prevalece' => ['video', true, false, null];
        yield 'original prevalece' => ['markdown', false, true, null];
        yield 'download ignora modo invalido' => [[], true, false, null];
    }

    #[DataProvider('modosInvalidos')]
    public function testRecusaModoInvalido(mixed $modo): void
    {
        self::expectException(InfraException::class);

        SeiINT::normalizarModoVisualizacao($modo);
    }

    public static function modosInvalidos(): iterable
    {
        yield 'vazio' => [''];
        yield 'array' => [[]];
        yield 'desconhecido' => ['html'];
    }

    #[DataProvider('casosIfRange')]
    public function testConfereIfRangeSemAceitarValidadorFraco(?string $valor, bool $esperado): void
    {
        $etag = '"abc"';
        $fusoAnterior = date_default_timezone_get();
        date_default_timezone_set('America/Sao_Paulo');

        try {
            $resultado = SeiINT::verificarIfRange($valor, $etag, 0);
        } finally {
            date_default_timezone_set($fusoAnterior);
        }

        self::assertSame($esperado, $resultado);
    }

    public static function casosIfRange(): iterable
    {
        yield 'ausente' => [null, true];
        yield 'forte igual' => ['"abc"', true];
        yield 'forte divergente' => ['"outro"', false];
        yield 'fraco' => ['W/"abc"', false];
        yield 'data igual' => ['Thu, 01 Jan 1970 00:00:00 GMT', true];
        yield 'data diferente' => ['Thu, 01 Jan 1970 00:00:01 GMT', false];
        yield 'asctime usa GMT independente do servidor' => ['Thu Jan  1 00:00:00 1970', true];
        yield 'data nao HTTP' => ['1970-01-01', false];
    }

    #[DataProvider('casosMarkdown')]
    public function testConverteMarkdownComConteudoPassivo(string $conteudo, string $esperado): void
    {
        $entrada = $conteudo;

        $resultado = SeiINT::converterMarkdown($entrada);

        self::assertStringContainsString($esperado, html_entity_decode($resultado, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function casosMarkdown(): iterable
    {
        yield 'titulo' => ["# Manual\n", '<h1>Manual</h1>'];
        yield 'tabela' => ["| A | B |\n|---|---|\n| 1 | 2 |", '<table>'];
        yield 'html misto' => ['<table><tr><td>Texto</td></tr></table>', '<td>Texto</td>'];
        yield 'estilo' => ['<style>table{color:red}</style>', 'table{color:red}'];
        yield 'vazio' => ['', 'Documento vazio.'];
        yield 'latin1' => ["# A\xe7\xe3o", "A\xc3\xa7\xc3\xa3o"];
        yield 'utf8' => ["# A\xc3\xa7\xc3\xa3o", "A\xc3\xa7\xc3\xa3o"];
    }

    #[DataProvider('conteudosComPoliticaNativa')]
    public function testPreservaHtmlParaVerificacaoNativa(string $conteudo, string $esperado): void
    {
        $entrada = $conteudo;

        $resultado = SeiINT::converterMarkdown($entrada);

        self::assertStringContainsString($esperado, strtolower($resultado));
    }

    public static function conteudosComPoliticaNativa(): iterable
    {
        yield 'evento' => ['<img src="x" onerror="alert(1)">', 'onerror='];
        yield 'formulario' => ['<form><input name="x"></form>', '<form'];
    }

    #[DataProvider('limitesAninhamento')]
    public function testLimitaAninhamentoAExatamenteCem(int $niveis, int $esperado): void
    {
        $entrada = str_repeat('> ', $niveis).'Texto';

        $resultado = SeiINT::converterMarkdown($entrada);

        self::assertSame($esperado, substr_count($resultado, '<blockquote>'));
    }

    public static function limitesAninhamento(): iterable
    {
        yield 'abaixo do limite' => [99, 99];
        yield 'limite aceito' => [100, 100];
        yield 'acima limitado' => [101, 100];
    }

    #[DataProvider('limitesDelimitadores')]
    public function testLimitaDelimitadoresAExatamenteMil(int $pares, int $esperado): void
    {
        $entrada = str_repeat('*a* ', $pares);

        $resultado = SeiINT::converterMarkdown($entrada);

        self::assertSame($esperado, substr_count($resultado, '<em>'));
    }

    public static function limitesDelimitadores(): iterable
    {
        yield '998 delimitadores' => [499, 499];
        yield '1000 delimitadores' => [500, 500];
        yield '1002 delimitadores' => [501, 500];
    }

    #[DataProvider('estilosLeitura')]
    public function testAplicaEstiloDeLeituraAntesDoConteudo(string $regra): void
    {
        $entrada = "# Manual\n";

        $resultado = SeiINT::converterMarkdown($entrada);

        $cabecalho = strstr($resultado, '<body>', true);
        self::assertMatchesRegularExpression('/<style>[^<]*'.preg_quote($regra, '/').'[^<]*<\/style>/', $cabecalho);
    }

    public static function estilosLeitura(): iterable
    {
        yield 'tabela com borda simples' => ['th,td{padding:6px 13px;border-right:1px solid #d1d9e0;border-bottom:1px solid #d1d9e0}'];
        yield 'codigo inline com fundo' => ['code{padding:.2em .4em;background-color:#eff1f3;border-radius:6px}'];
        yield 'bloco de codigo com fundo' => ['pre{padding:1rem;line-height:1.45;background-color:#f6f8fa;border-radius:6px}'];
        yield 'citacao com barra lateral' => ['blockquote{margin:0 0 1rem;padding:0 1em;color:#59636e;border-left:.25em solid #d1d9e0}'];
        yield 'rolagem interna so na tela' => ['@media screen{@supports (position:sticky){'];
        yield 'cabecalho fixo na rolagem' => ['thead th{position:sticky;top:0;z-index:1}'];
    }

    #[DataProvider('tabelasRolagem')]
    public function testEnvolveCadaTabelaEmConteinerDeRolagem(string $conteudo, int $esperado): void
    {
        $entrada = $conteudo;

        $resultado = SeiINT::converterMarkdown($entrada);

        self::assertSame($esperado, substr_count($resultado, '<div class="infraTabelaMarkdown"><table>'));
        self::assertSame($esperado, substr_count($resultado, '<table>'));
    }

    public static function tabelasRolagem(): iterable
    {
        yield 'tabela markdown' => ["| A | B |\n|---|---|\n| 1 | 2 |", 1];
        yield 'tabela html' => ['<table><tr><td>Texto</td></tr></table>', 1];
        yield 'duas tabelas' => ["| A |\n|---|\n| 1 |\n\ntexto\n\n| B |\n|---|\n| 2 |", 2];
        yield 'sem tabela' => ["# Manual\n", 0];
    }

    #[DataProvider('conteudosPassivos')]
    public function testEstiloDeLeituraNaoAcionaVerificacaoXss(string $conteudo): void
    {
        $html = SeiINT::converterMarkdown($conteudo);

        $resultado = SeiINT::validarXss($html, true, false, null, null, null, 'utf-8');

        self::assertFalse($resultado);
    }

    public static function conteudosPassivos(): iterable
    {
        yield 'tabela' => ["| A | B |\n|---|---|\n| 1 | 2 |"];
        yield 'codigo e citacao' => ["Texto `x`\n\n> citado\n\n```php\necho 1;\n```"];
    }

    #[DataProvider('apresentacoes')]
    public function testMontaApresentacaoSemDuplicarDownload(string $modo, string $marcador, bool $downloadVisivel): void
    {
        $nome = 'Documento <x>"';

        $resultado = SeiINT::montarVisualizacaoAnexo($nome, '10 Kb', $modo, 'controlador.php?a=1&b=2', 'controlador.php?c=1&d=2');

        self::assertSame($downloadVisivel, str_contains($resultado, 'class="infraDownloadOriginal"'));
        self::assertStringContainsString($marcador, $resultado);
        self::assertStringNotContainsString('autoplay', $resultado);
        self::assertStringNotContainsString('<x>', $resultado);
        self::assertSame($modo === 'video' ? 1 : 0, substr_count($resultado, '<script>'));
        self::assertDoesNotMatchRegularExpression('/<script\\b[^>]*\\bsrc=/i', $resultado);
        $posicaoDownload = strpos($resultado, 'class="infraDownloadOriginal"');
        self::assertSame($downloadVisivel, $posicaoDownload !== false && $posicaoDownload < strpos($resultado, $marcador));
    }

    public static function apresentacoes(): iterable
    {
        yield 'markdown' => ['markdown', '<iframe', true];
        yield 'video com download nativo' => ['video', '<video', false];
    }

    #[DataProvider('assinaturaDownload')]
    public function testPreservaArgumentosEAcrescentaModoAoFinal(array $esperado): void
    {
        $metodo = new ReflectionMethod(SeiINT::class, 'download');

        $parametros = $metodo->getParameters();

        self::assertSame($esperado, array_combine(
            array_map(static fn(ReflectionParameter $p): string => $p->getName(), $parametros),
            array_map(static fn(ReflectionParameter $p): mixed => $p->getDefaultValue(), $parametros)
        ));
    }

    public static function assinaturaDownload(): iterable
    {
        yield 'argumentos legados preservados' => [[
            'objAnexoDTO' => null,
            'varConteudo' => null,
            'strNomeArquivoTemporario' => null,
            'strNomeArquivoDownload' => null,
            'strContentDisposition' => 'inline',
            'strIdentificacao' => null,
            'dblIdDocumento' => null,
            'bolOriginal' => false,
            'bolMarcarLinksSei' => false,
            'strJavascript' => null,
            'strVisualizacao' => null,
        ]];
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[DataProvider('downloadsSemParser')]
    public function testDownloadLegadoNaoCarregaParser(string $nome, string $conteudo, string $disposition, bool $original, ?string $modo): void
    {
        self::expectOutputString($conteudo);

        SeiINT::download(null, $conteudo, null, $nome, $disposition, null, null, $original, false, null, $modo);

        self::assertSame([], array_values(array_filter(
            get_included_files(),
            static fn(string $arquivo): bool => str_contains($arquivo, '/sei/bin/markdown/vendor/')
        )));
    }

    public static function downloadsSemParser(): iterable
    {
        yield 'texto legado' => ['arquivo.txt', 'Texto original', 'inline', false, null];
        yield 'download markdown' => ['arquivo.md', '# Original', 'attachment', false, 'markdown'];
        yield 'original markdown' => ['arquivo.md', '# Original', 'inline', true, 'markdown'];
    }
}
