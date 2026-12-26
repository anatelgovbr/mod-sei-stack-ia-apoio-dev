<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/ia/rn/MdIaClassMetaOdsRN.php';
require_once '/opt/sei/web/modulos/ia/ws/MdIaUtilWS.php';
require_once '/opt/sei/web/modulos/ia/ws/IaWS.php';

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
 * Log de erro do web service do SEI IA: grava em Infra > Log os parâmetros recebidos por GET e POST, sem a chave do
 * serviço. O banco e o log são test doubles.
 */
#[CoversClass(IaWS::class)]
final class IaWSTest extends BaseTest
{
    private const CHAVE = 'chave-do-servico-ia';

    /** @var array<string, mixed> */
    private array $arrGetAnterior;

    protected function setUp(): void
    {
        parent::setUp();
        $this->arrGetAnterior = $_GET;
    }

    protected function tearDown(): void
    {
        $_GET = $this->arrGetAnterior;
        parent::tearDown();
    }

    /**
     * @param array<string, string> $arrGet
     * @param array<string, string> $arrPost
     * @param list<string> $arrTrechosPresentes
     * @param list<string> $arrTrechosAusentes
     */
    #[DataProvider('parametrosDaRequisicao')]
    public function testRetornoErroGravaNoLogOsParametrosDeGetEPostSemAChaveDoServico(array $arrGet, array $arrPost, array $arrTrechosPresentes, array $arrTrechosAusentes): void
    {
        $_GET = $arrGet;
        $_POST = $arrPost;

        IaWS::retornoErro('Documento não encontrado.', 404);

        $strLog = serialize($this->objBanco->arrComandos);
        foreach ($arrTrechosPresentes as $strTrecho) {
            self::assertStringContainsString($strTrecho, $strLog);
        }
        foreach ($arrTrechosAusentes as $strTrecho) {
            self::assertStringNotContainsString($strTrecho, $strLog);
        }
    }

    /** @return iterable<string, array{array<string, string>, array<string, string>, list<string>, list<string>}> */
    public static function parametrosDaRequisicao(): iterable
    {
        yield 'parametro recebido por GET' => [['IdDocumento' => '123'], [], ['[IdDocumento] => 123'], []];
        yield 'parametro recebido por POST' => [[], ['IdTopico' => '9'], ['[IdTopico] => 9'], []];
        yield 'chave do servico recebida por GET' => [['IdentificacaoServico' => self::CHAVE, 'IdDocumento' => '1'], [], ['[IdDocumento] => 1'], [self::CHAVE, 'IdentificacaoServico']];
        yield 'chave do servico recebida por POST' => [['IdDocumento' => '2'], ['IdentificacaoServico' => self::CHAVE], ['[IdDocumento] => 2'], [self::CHAVE, 'IdentificacaoServico']];
    }
    /** @param callable(IaWS, mixed): array $fnOperacao */
    #[DataProvider('identificadoresDasOperacoes')]
    public function testOperacaoRespondeCodigo400QuandoIdentificadorNaoEInteiroPositivo(callable $fnOperacao, $varId, bool $bolRecusaEsperada): void
    {
        // Arrange
        $objWs = new IaWS();

        // Act
        $arrRetorno = $fnOperacao($objWs, $varId);

        // Assert
        self::assertSame($bolRecusaEsperada, ($arrRetorno['code'] ?? null) === 400);
    }

    /** @return iterable<string, array{callable, mixed, bool}> */
    public static function identificadoresDasOperacoes(): iterable
    {
        $arrOperacoes = [
            'atualizar documento indexado' => static fn(IaWS $objWs, $varId) => $objWs->atualizarStatusDocumentoIndexado($varId),
            'atualizar processo indexado' => static fn(IaWS $objWs, $varId) => $objWs->atualizarStatusProcessoIndexado($varId),
            'remover documento cancelado' => static fn(IaWS $objWs, $varId) => $objWs->removerDocumentoIndexadoListaCancelados($varId),
            'remover processo cancelado' => static fn(IaWS $objWs, $varId) => $objWs->removerProcessoIndexadoListaCancelados($varId),
            'historico do topico' => static fn(IaWS $objWs, $varId) => $objWs->consultarHistoricoTopico($varId),
            'documentos relevantes do processo' => static fn(IaWS $objWs, $varId) => IaWS::listarDocumentosRelevantesProcesso(['IdProcedimento' => $varId]),
        ];
        $arrIdentificadores = [
            'inteiro positivo' => ['7', false],
            'notação científica' => ['1e3', true],
            'decimal' => ['1.5', true],
            'texto' => ['abc', true],
            'zero' => ['0', true],
            'ausente' => [null, true],
        ];
        foreach ($arrOperacoes as $strOperacao => $fnOperacao) {
            foreach ($arrIdentificadores as $strIdentificador => [$varId, $bolRecusa]) {
                yield $strOperacao . ', ' . $strIdentificador => [$fnOperacao, $varId, $bolRecusa];
            }
        }
    }

    #[DataProvider('listasDeDocumentos')]
    public function testConsultarDocumentoRespondeCodigo400QuandoNenhumIdentificadorEInteiroPositivo($varIdDocumentos, bool $bolRecusaEsperada): void
    {
        // Arrange
        $this->objBanco->responder('/ FROM servico\b/', [['idservico' => 1]]);
        $this->objBanco->responder('/ FROM operacao_servico\b/', [['idservico' => 1]]);
        $objWs = new IaWS();

        // Act
        $arrRetorno = $objWs->consultarDocumento(['IdDocumentos' => $varIdDocumentos]);

        // Assert
        self::assertSame($bolRecusaEsperada, ($arrRetorno['code'] ?? null) === 400);
    }

    /** @return iterable<string, array{mixed, bool}> */
    public static function listasDeDocumentos(): iterable
    {
        yield 'lista com vírgula' => ['1, 2', false];
        yield 'lista como array' => [['3'], false];
        yield 'texto' => ['abc', true];
        yield 'notação científica e decimal' => ['1e3,1.5', true];
        yield 'vazio' => ['', true];
    }

    #[DataProvider('ultimosRegistros')]
    public function testListarProcessosPendenteIndexacaoSoFiltraPeloUltimoRegistroComInteiroPositivo(string $strIdUltimoRegistro, bool $bolFiltroEsperado): void
    {
        // Arrange
        $objWs = new IaWS();

        // Act
        $objWs->listarProcessosPendenteIndexacao(['IdUltimoRegistro' => $strIdUltimoRegistro]);

        // Assert
        $bolFiltrou = false;
        foreach ($this->objBanco->arrConsultas as $arrConsulta) {
            $bolFiltrou = $bolFiltrou || (bool)preg_match('/id_procedimento\s*>/', $arrConsulta['sql']);
        }
        self::assertSame($bolFiltroEsperado, $bolFiltrou);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function ultimosRegistros(): iterable
    {
        yield 'inteiro positivo' => ['5', true];
        yield 'notação científica' => ['1e3', false];
        yield 'decimal' => ['1.5', false];
        yield 'texto' => ['abc', false];
    }

}
