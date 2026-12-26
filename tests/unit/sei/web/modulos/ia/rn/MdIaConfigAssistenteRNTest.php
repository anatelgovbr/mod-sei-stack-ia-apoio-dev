<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo IA não está na ConfiguracaoSEI.php dos testes; carrega as classes dele sob demanda.
spl_autoload_register(static function (string $strClasse): void {
    foreach (['dto', 'rn', 'bd', 'int'] as $strPasta) {
        $strArquivo = '/opt/sei/web/modulos/ia/' . $strPasta . '/' . $strClasse . '.php';
        if (is_file($strArquivo)) {
            require_once $strArquivo;
            return;
        }
    }
});

/**
 * URL do Servidor de IA lida pelo Assistente sem depender do recurso md_ia_adm_integracao_consultar,
 * que deixa de ser dado ao perfil Básico (relatório AWS B8). O banco e a sessão são test doubles.
 */
#[CoversClass(MdIaConfigAssistenteRN::class)]
final class MdIaConfigAssistenteRNTest extends BaseTest
{
    #[DataProvider('permissoesDoUsuario')]
    public function testRetornarUrlApiExigeSoAConsultaDaUrlDaIntegracao(array $arrRecursosNegados, ?string $strUrlEsperada): void
    {
        foreach ($arrRecursosNegados as $strRecurso) {
            $this->objSessao->negarPermissao($strRecurso);
        }
        $this->objBanco->responder('/FROM md_ia_adm_integracao\b/', [['operacaowsdl' => 'https://servidor-ia.exemplo']]);
        $this->objBanco->responder('/FROM md_ia_adm_url_integracao\b/', [['url' => '/feedback']]);

        try {
            $varResultado = (new MdIaConfigAssistenteRN())->retornarUrlApi()['urlBase'];
        } catch (InfraException $e) {
            $varResultado = null;
        }

        self::assertSame($strUrlEsperada, $varResultado);
        self::assertContains('md_ia_adm_integracao_url_consultar', $this->objSessao->arrRecursosValidados);
        self::assertNotContains('md_ia_adm_integracao_consultar', $this->objSessao->arrRecursosValidados);
    }

    #[DataProvider('urlsDeIntegracao')]
    public function testConsultarUrlDistingueModelosOpcionaisDeTranscricaoObrigatoria(string $strReferencia, ?string $strUrl, ?string $strEsperada): void
    {
        $arrLinhas = $strUrl === null ? [] : [['url' => $strUrl]];
        $this->objBanco->responder('/FROM md_ia_adm_url_integracao\b/', $arrLinhas);
        $objMetodo = new ReflectionMethod(MdIaConfigAssistenteRN::class, 'consultarUrlApi');
        if ($strEsperada === null) {
            $this->expectException(InfraException::class);
        }

        $strResultado = $objMetodo->invoke(new MdIaConfigAssistenteRN(), 2, $strReferencia);

        self::assertSame($strEsperada, $strResultado);
    }

    public static function urlsDeIntegracao(): iterable
    {
        yield 'modelos configurado' => ['linkModelos', ':8088/models', ':8088/models'];
        yield 'modelos ausente' => ['linkModelos', null, ''];
        yield 'modelos vazio' => ['linkModelos', ' ', ''];
        yield 'transcricao configurada' => ['linkTranscricao', ':8088/transcription', ':8088/transcription'];
        yield 'transcricao ausente' => ['linkTranscricao', null, null];
        yield 'transcricao vazia' => ['linkTranscricao', ' ', null];
        yield 'arquivos gerados configurado' => ['linkArquivosGerados', ':8088/arquivos_gerados', ':8088/arquivos_gerados'];
        yield 'arquivos gerados ausente' => ['linkArquivosGerados', null, ''];
        yield 'arquivos gerados vazio' => ['linkArquivosGerados', ' ', ''];
    }

    #[DataProvider('permissoesParaTranscrever')]
    public function testTranscreverValidaPermissaoAntesDeExaminarArquivo(bool $bolPermitido, string $strMensagem): void
    {
        if (!$bolPermitido) {
            $this->objSessao->negarPermissao('md_ia_adm_config_assist_ia_consultar');
        }
        $objRN = new MdIaConfigAssistenteRN();

        try {
            $objRN->transcreverDitado([]);
            self::fail('A transcricao deve recusar o arquivo ausente.');
        } catch (InfraException $objException) {
            $strErro = $objException->getMessage();
        }

        self::assertStringContainsString($strMensagem, $strErro);
        self::assertSame(['md_ia_adm_config_assist_ia_consultar'], $this->objSessao->arrRecursosValidados);
    }

    /** @return iterable<string, array{bool, string}> */
    public static function permissoesParaTranscrever(): iterable
    {
        yield 'permitido chega a validacao do arquivo' => [true, '5 MiB'];
        yield 'negado antes da validacao do arquivo' => [false, 'Acesso negado'];
    }

    #[DataProvider('nomesDeDownload')]
    public function testSanitizarNomeArquivoDownloadRemoveCaminhoECaracteresInvalidos(string $strEntrada, string $strEsperado): void
    {
        $strResultado = MdIaConfigAssistenteRN::sanitizarNomeArquivoDownload($strEntrada);

        self::assertSame($strEsperado, $strResultado);
    }

    /** @return iterable<string, array{string, string}> */
    public static function nomesDeDownload(): iterable
    {
        yield 'nome valido com espacos' => ['Conecta Escola - Painel regional.html', 'Conecta Escola - Painel regional.html'];
        yield 'path traversal e quebras de linha' => ["../../evil\r\n\"doc.html", 'evildoc.html'];
        yield 'nome vazio usa fallback' => ['   ', 'arquivo_gerado'];
    }

    #[DataProvider('cenariosSha256')]
    public function testValidarIntegridadeSha256ConfereManifestoEHeader(string $strConteudo, string $strShaEsperado, string $strShaHeader, bool $bolDeveFalhar): void
    {
        $strTemp = tempnam(sys_get_temp_dir(), 'mdia_sha_');
        file_put_contents($strTemp, $strConteudo);
        $bolFalhou = false;

        try {
            MdIaConfigAssistenteRN::validarIntegridadeSha256($strTemp, $strShaEsperado, $strShaHeader);
        } catch (InfraException $e) {
            $bolFalhou = true;
        } finally {
            @unlink($strTemp);
        }

        self::assertSame($bolDeveFalhar, $bolFalhou);
    }

    /** @return iterable<string, array{string, string, string, bool}> */
    public static function cenariosSha256(): iterable
    {
        $strHash = hash('sha256', 'conteudo-valido');
        yield 'manifesto e header validos' => ['conteudo-valido', $strHash, strtoupper($strHash), false];
        yield 'manifesto divergente' => ['conteudo-valido', str_repeat('a', 64), $strHash, true];
        yield 'header divergente' => ['conteudo-valido', $strHash, str_repeat('b', 64), true];
        yield 'ambos vazios nao falham' => ['conteudo-valido', '', '', false];
    }

    #[DataProvider('cenariosArquivoInexistente')]
    public function testBaixarArquivoGeradoRecusaArquivoInexistenteNaInteracao(string $strFileId, string $strTrechoErro): void
    {
        $this->objBanco->responder('/FROM md_ia_interacao_chat\b/', [['idmdiainteracaochat' => '1', 'idmdiatopicochat' => '5', 'idusuario' => '100000001', 'idunidadetopico' => '110000001']]);
        $this->objBanco->responder('/FROM md_ia_inter_arq_gerado\b/', []);
        $objRN = new MdIaConfigAssistenteRN();

        try {
            $objRN->baixarArquivoGerado(1, $strFileId);
            self::fail('Esperava excecao para arquivo inexistente na interacao.');
        } catch (InfraException $e) {
            $strErro = $e->getMessage();
        }

        self::assertStringContainsString($strTrechoErro, $strErro);
    }

    /** @return iterable<string, array{string, string}> */
    public static function cenariosArquivoInexistente(): iterable
    {
        yield 'arquivo inexistente na interacao' => ['arq-outro', 'encontrado'];
    }

    /** @return iterable<string, array{list<string>, ?string}> */
    public static function permissoesDoUsuario(): iterable
    {
        yield 'usuario basico sem consulta da integracao' => [['md_ia_adm_integracao_consultar'], 'https://servidor-ia.exemplo'];
        yield 'administrador' => [[], 'https://servidor-ia.exemplo'];
        yield 'usuario sem a consulta da url do servidor de IA' => [['md_ia_adm_integracao_url_consultar'], null];
    }

    #[DataProvider('respostasEndpointModelos')]
    public function testExtrairModelosDeRespostaApiFiltraApenasModelosDeTexto(string $strPayload, ?int $numQtdEsperada): void
    {
        // Arrange
        $arrModelos = null;
        $bolLancou = false;

        // Act
        try {
            $arrModelos = MdIaConfigAssistenteRN::extrairModelosDeRespostaApi($strPayload);
        } catch (InfraException $e) {
            $bolLancou = true;
        }

        // Assert
        if ($numQtdEsperada === null) {
            self::assertTrue($bolLancou);
        } else {
            self::assertFalse($bolLancou);
            self::assertCount($numQtdEsperada, $arrModelos);
            self::assertSame('gpt-6.1-sol', $arrModelos[0]['modelo']);
        }
    }

    /** @return iterable<string, array{string, ?int}> */
    public static function respostasEndpointModelos(): iterable
    {
        yield 'ignora modelos_imagem e retorna modelos de texto' => [
            '{"modelos":[{"modelo":"gpt-6.1-sol","padrao":true,"esforcos":[{"id":"low","nome":"Baixo"}]}],"modelos_imagem":[{"modelo":"gpt-image-2.5-flare","padrao":false}]}',
            1,
        ];
        yield 'json invalido' => ['{quebrado', null];
        yield 'sem chave modelos' => ['{"modelos_imagem":[]}', null];
        yield 'lista de modelos vazia' => ['{"modelos":[]}', null];
    }
}
