<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo não está na ConfiguracaoSEI dos testes: o diretório entra no autoload da InfraPHP só aqui.
infraAdicionarPath('/opt/sei/web/modulos/litigioso');

/**
 * Base do fracionamento de multas em MdLitLancamentoINT: as decisões do lançamento que entram no fracionamento, o
 * valor de cada decisão, que o fracionamento soma para montar os boletos, e a validação do pedido de fracionamento. O
 * banco e a sessão são test doubles.
 * Requisito do valor de cada decisão: RF-LIT-006.
 */
#[CoversClass(MdLitLancamentoINT::class)]
final class MdLitLancamentoINTTest extends BaseTest
{
    /**
     * @param list<array<string, mixed>> $arrVinculosDaOrigem vínculos da decisão de origem com lançamentos
     * @param list<array<string, mixed>> $arrDecisoesDeOrigem
     */
    #[DataProvider('decisoes')]
    public function testCalcularValorDecisaoDescontaAMultaDaDecisaoDeOrigemAindaLancada(string $strMulta, ?int $numIdOrigem, array $arrVinculosDaOrigem, array $arrDecisoesDeOrigem, float $dblValorEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_lit_rel_decis_lancament\b/', array_map(fn(array $arrValores) => self::montarLinha(MdLitRelDecisLancamentDTO::class, $arrValores), $arrVinculosDaOrigem));
        $this->objBanco->responder('/FROM md_lit_decisao\b/', array_map(fn(array $arrValores) => self::montarLinha(MdLitDecisaoDTO::class, $arrValores), $arrDecisoesDeOrigem));
        $objDecisaoDTO = new MdLitDecisaoDTO();
        $objDecisaoDTO->setNumIdMdLitDecisao(2);
        $objDecisaoDTO->setDblMulta($strMulta);
        $objDecisaoDTO->setNumIdMdLitDecisaoOrigem($numIdOrigem);

        // Act
        $dblValor = MdLitLancamentoINT::calcularValorDecisao($objDecisaoDTO);

        // Assert
        self::assertSame($dblValorEsperado, $dblValor);
    }

    /** @return iterable<string, array{string, ?int, list<array<string, mixed>>, list<array<string, mixed>>, float}> */
    public static function decisoes(): iterable
    {
        yield 'decisão sem origem vale a multa cheia' => ['100.00', null, [], [], 100.0];
        yield 'majoração vale a diferença para a origem' => [
            '102.00', 1, [['IdMdLitDecisao' => 1, 'IdMdLitLancamento' => 9]], [['IdMdLitDecisao' => 1, 'Multa' => '100.00']], 2.0,
        ];
        yield 'redução fica negativa' => [
            '80.00', 1, [['IdMdLitDecisao' => 1, 'IdMdLitLancamento' => 9]], [['IdMdLitDecisao' => 1, 'Multa' => '100.00']], -20.0,
        ];
        yield 'origem sem lançamento vale a multa cheia' => ['102.00', 1, [], [['IdMdLitDecisao' => 1, 'Multa' => '100.00']], 102.0];
        yield 'origem sem multa vale a multa cheia' => [
            '102.00', 1, [['IdMdLitDecisao' => 1, 'IdMdLitLancamento' => 9]], [['IdMdLitDecisao' => 1, 'Multa' => null]], 102.0,
        ];
    }

    /** @param array<string, mixed> $arrDados */
    #[DataProvider('pedidosInvalidos')]
    public function testPrepararFracionarMultasRecusaPedidoInvalido(array $arrDados, string $strMensagemEsperada): void
    {
        // Arrange
        $this->expectExceptionObject(new Exception($strMensagemEsperada));

        // Act
        MdLitLancamentoINT::prepararFracionarMultas($arrDados);

        // Assert: expectExceptionObject acima
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function pedidosInvalidos(): iterable
    {
        yield 'sem lançamento inicial' => [['inicial' => [1]], 'id_lancamento_principal invalido.'];
        yield 'lançamento inicial vazio' => [['id_lancamento_inicial' => '', 'inicial' => [1]], 'id_lancamento_principal invalido.'];
        yield 'lançamento inicial não numérico' => [['id_lancamento_inicial' => 'abc', 'inicial' => [1]], 'id_lancamento_principal invalido.'];
        yield 'lançamento secundário não numérico' => [
            ['id_lancamento_inicial' => '10', 'id_lancamento_secundario' => 'x', 'inicial' => [1]], 'id_lancamento_secundario invalido.',
        ];
        yield 'sem decisões no lado inicial' => [['id_lancamento_inicial' => '10', 'inicial' => []], 'inicial invalido.'];
        yield 'lado inicial que não é lista' => [['id_lancamento_inicial' => '10', 'inicial' => '1'], 'inicial invalido.'];
    }

    /**
     * @param list<array<string, mixed>> $arrDecisoes decisões vinculadas ao lançamento, em ordem de id
     * @param list<int> $arrIdsEsperados
     */
    #[DataProvider('decisoesDoLancamento')]
    public function testRecuperarDecisoesParaFracionamentoMantemAsDecisoesAtivasDaSituacaoMaisRecenteDeCadaInfracao(array $arrDecisoes, array $arrIdsEsperados): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_lit_decisao\b/', array_map(fn(array $arrValores) => self::montarLinha(MdLitDecisaoDTO::class, $arrValores), $arrDecisoes));
        $objMetodo = new ReflectionMethod(MdLitLancamentoINT::class, 'recuperarDecisoesParaFracionamento');

        // Act
        $arrObjDecisaoDTO = $objMetodo->invoke(null, array_column($arrDecisoes, 'IdMdLitDecisao'));

        // Assert
        self::assertSame($arrIdsEsperados, array_map(fn(MdLitDecisaoDTO $objDecisaoDTO) => (int) $objDecisaoDTO->getNumIdMdLitDecisao(), $arrObjDecisaoDTO));
    }

    /** @return iterable<string, array{list<array<string, mixed>>, list<int>}> */
    public static function decisoesDoLancamento(): iterable
    {
        yield 'duas multas da mesma infração na mesma situação' => [
            [self::decisao(1, 7, 10, '70.00'), self::decisao(2, 7, 10, '31.00')], [1, 2],
        ];
        yield 'decisão recursal substitui a original' => [
            [self::decisao(1, 7, 10, '70.00'), self::decisao(2, 7, 20, '90.00')], [2],
        ];
        yield 'recursal que removeu a linha da infração' => [
            [self::decisao(1, 7, 10, '70.00'), self::decisao(2, 7, 20, '70.00', 'N')], [],
        ];
        yield 'decisão desativada na mesma situação' => [
            [self::decisao(1, 7, 10, '70.00'), self::decisao(2, 7, 10, '31.00', 'N')], [1],
        ];
        yield 'recursal sem multa' => [
            [self::decisao(1, 7, 10, '70.00'), self::decisao(2, 7, 20, null)], [],
        ];
        yield 'infrações diferentes' => [
            [self::decisao(1, 7, 10, '70.00'), self::decisao(2, 8, 10, '50.00'), self::decisao(3, 9, 20, '10.00')], [1, 2, 3],
        ];
    }

    /**
     * @param string $strPadraoOrdem expressão regular da cláusula ORDER BY esperada
     */
    #[DataProvider('ordensDoFracionamento')]
    public function testRecuperarDecisoesParaFracionamentoListaPorInfracaoENaOrdemDeCadastroDasDecisoes(string $strPadraoOrdem): void
    {
        // Arrange
        $objMetodo = new ReflectionMethod(MdLitLancamentoINT::class, 'recuperarDecisoesParaFracionamento');

        // Act
        $objMetodo->invoke(null, [1, 2, 3]);

        // Assert
        self::assertMatchesRegularExpression($strPadraoOrdem, end($this->objBanco->arrConsultas)['sql']);
    }

    /** @return iterable<string, array{string}> */
    public static function ordensDoFracionamento(): iterable
    {
        yield 'infrações na ordem do Cadastro de Decisões e, em cada uma, as decisões na ordem de cadastro' => [
            '/ORDER BY\s+\S*id_md_lit_rel_dis_nor_con_ctr ASC\s*,\s*\S*id_md_lit_decisao ASC\s*$/i',
        ];
    }

    /** @return array<string, mixed> */
    private static function decisao(int $numId, int $numIdInfracao, int $numIdSituacao, ?string $strMulta, string $strSinAtivo = 'S'): array
    {
        return [
            'IdMdLitDecisao' => $numId,
            'IdMdLitRelDisNorConCtr' => $numIdInfracao,
            'IdMdLitProcessoSituacao' => $numIdSituacao,
            'Multa' => $strMulta,
            'SinAtivo' => $strSinAtivo,
        ];
    }
}
