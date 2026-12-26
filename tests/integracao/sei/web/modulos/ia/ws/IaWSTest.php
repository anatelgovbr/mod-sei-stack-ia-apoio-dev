<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/IntegracaoIaHelper.php';

/**
 * Web service do SEI IA com banco real (relatório 12/09, IA-003): os identificadores e a paginação enviados pelo
 * Servidor de IA chegam ao SQL só como inteiros positivos. Os processos 1, 3 e 7 são do seed do e2e.
 */
#[CoversClass(IaWS::class)]
final class IaWSTest extends TestCase
{
    use IntegracaoIaHelper;

    private const PROCESSOS = [1, 3, 7];
    private const MARCA = 'integracao';

    protected function setUp(): void
    {
        parent::setUp();
        SessaoSEI::getInstance(false);
        $this->garantirConexao();
        foreach (self::PROCESSOS as $numIdProcedimento) {
            $this->executar("insert into md_ia_proc_indexaveis (id_procedimento, hash, sin_indexado, sin_processo_aberto, sin_vetorizado) values (" . $numIdProcedimento . ", '" . self::MARCA . "', 'N', 'S', 'N')");
        }
        $this->executar('insert into md_ia_proc_index_canc (id_procedimento) values (3)');
    }

    protected function tearDown(): void
    {
        $this->executar("delete from md_ia_proc_indexaveis where hash='" . self::MARCA . "'");
        $this->executar('delete from md_ia_proc_index_canc where id_procedimento=3');
        parent::tearDown();
    }

    /**
     * @param array<string, string> $arrParametros
     * @param list<int> $arrEsperados
     */
    #[DataProvider('ultimosRegistros')]
    public function testListarProcessosPendentesSoFiltraPeloUltimoRegistroComInteiroPositivo(array $arrParametros, array $arrEsperados): void
    {
        // Arrange
        $objIaWS = new IaWS();

        // Act
        $arrRetorno = $objIaWS->listarProcessosPendenteIndexacao($arrParametros);

        // Assert
        $arrIds = array_map('intval', $arrRetorno['data']['IdProcedimentos'] ?? []);
        sort($arrIds);
        self::assertSame($arrEsperados, $arrIds);
    }

    /** @return iterable<string, array{array<string, string>, list<int>}> */
    public static function ultimosRegistros(): iterable
    {
        yield 'depois do processo 1' => [['IdUltimoRegistro' => '1'], [3, 7]];
        yield 'notação científica vale como sem filtro' => [['IdUltimoRegistro' => '1e3'], [1, 3, 7]];
        yield 'texto vale como sem filtro' => [['IdUltimoRegistro' => 'abc'], [1, 3, 7]];
    }

    /** @param array<string, string> $arrParametros */
    #[DataProvider('quantidadesDeRegistros')]
    public function testListarProcessosPendentesSoLimitaAQuantidadeComInteiroPositivo(array $arrParametros, int $numEsperado): void
    {
        // Arrange
        $objIaWS = new IaWS();

        // Act
        $arrRetorno = $objIaWS->listarProcessosPendenteIndexacao($arrParametros);

        // Assert
        self::assertSame($numEsperado, $arrRetorno['data']['QuantidadeRegistrosEntregue'] ?? null);
    }

    /** @return iterable<string, array{array<string, string>, int}> */
    public static function quantidadesDeRegistros(): iterable
    {
        yield 'dois registros' => [['QuantidadeRegistros' => '2'], 2];
        yield 'número seguido de texto vale como sem limite' => [['QuantidadeRegistros' => '2abc'], 3];
    }

    #[DataProvider('processosCancelados')]
    public function testRemoverProcessoCanceladoSoRemoveComIdentificadorInteiroPositivo(string $strIdProcedimento, string $strRespostaEsperada, int $numLinhasEsperadas): void
    {
        // Arrange
        $objIaWS = new IaWS();

        // Act
        $arrRetorno = $objIaWS->removerProcessoIndexadoListaCancelados($strIdProcedimento);

        // Assert
        self::assertSame($strRespostaEsperada, $arrRetorno['status'] === 'success' ? 'sucesso' : 'erro ' . $arrRetorno['code']);
        self::assertSame($numLinhasEsperadas, (int) $this->linhas('select count(*) as n from md_ia_proc_index_canc where id_procedimento=3')[0]['n']);
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function processosCancelados(): iterable
    {
        yield 'processo 3' => ['3', 'sucesso', 0];
        yield 'decimal' => ['3.5', 'erro 400', 1];
        yield 'texto' => ['abc', 'erro 400', 1];
    }
}
