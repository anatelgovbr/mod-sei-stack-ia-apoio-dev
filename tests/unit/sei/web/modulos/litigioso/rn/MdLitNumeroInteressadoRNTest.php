<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo não está na ConfiguracaoSEI dos testes: o diretório entra no autoload da InfraPHP só aqui.
infraAdicionarPath('/opt/sei/web/modulos/litigioso');

/**
 * Geração do número complementar (Fistel) do interessado não outorgado, pedido ao SIGEC no lançamento
 * da multa (MdLitNumeroInteressadoRN::gerarNumeroComplementar).
 *
 * Requisitos: RF-LIT-002, RF-LIT-004 e RF-LIT-005.
 *
 * O banco e a sessão são test doubles. O SIGEC é um WSDL temporário cujo endereço aponta para o XML de
 * resposta de fixtures/, lido pelo cURL sem rede, ou para uma porta fechada.
 */
#[CoversClass(MdLitNumeroInteressadoRN::class)]
final class MdLitNumeroInteressadoRNTest extends BaseTest
{
    use ServicoSoapHelper;

    private const OPERACAO = 'gerarNumeroInteressado';
    private const RESPOSTA_SIGEC = __DIR__ . '/../fixtures/sigec_gerar_numero_interessado.xml';
    private const SIGEC_FORA_DO_AR = 'http://127.0.0.1:9/';

    protected function tearDown(): void
    {
        $this->removerWsdlTemporarios();
        parent::tearDown();
    }

    #[DataProvider('versoesSoap')]
    public function testGravaNoInteressadoONumeroDevolvidoPeloSigec(string $strVersaoSoap): void
    {
        // Arrange
        $this->programarIntegracao($this->criarWsdl(self::OPERACAO, 'file://' . self::RESPOSTA_SIGEC), $strVersaoSoap);

        // Act
        $objRetorno = (new MdLitNumeroInteressadoRN())->gerarNumeroComplementar(self::criarNumeroInteressado());

        // Assert
        self::assertSame('50999000123', $objRetorno->getStrNumero());
        self::assertCount(1, $this->objBanco->arrComandos);
        $arrComando = self::lerComando($this->objBanco->arrComandos[0]);
        self::assertSame('md_lit_numero_interessado', $arrComando['tabela']);
        self::assertSame('50999000123', $arrComando['colunas']['numero']);
        self::assertEquals(['id_md_lit_numero_interessado' => 30], $arrComando['filtro']);
    }

    /** @return iterable<string, array{string}> */
    public static function versoesSoap(): iterable
    {
        yield 'integração em SOAP 1.1' => ['1.1'];
        yield 'integração em SOAP 1.2' => ['1.2'];
    }

    #[DataProvider('funcionalidadesSemIntegracao')]
    public function testRecusaQuandoAFuncionalidadeNaoTemIntegracao(string $strValidacaoEsperada): void
    {
        // Arrange
        $objNumeroInteressadoDTO = self::criarNumeroInteressado();

        // Act
        $objExcecao = self::capturarInfraException(fn() => (new MdLitNumeroInteressadoRN())->gerarNumeroComplementar($objNumeroInteressadoDTO));

        // Assert
        self::assertSame([$strValidacaoEsperada], self::listarValidacoes($objExcecao));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{string}> */
    public static function funcionalidadesSemIntegracao(): iterable
    {
        yield 'Gerar Número do Interessado sem integração cadastrada' => [
            'O Número Complementar do Interessado é obrigatório para a inclusão do lançamento. Antes, é necessário que a Administração do SEI parametrize o Mapeamento da Integração correspondente à funcionalidade "Gerar Número do Interessado para Entidade não Outorgada".',
        ];
    }

    #[DataProvider('falhasDoSigec')]
    public function testNaoGravaNumeroQuandoOSigecFalha(string $strEnderecoSigec, string $strInicioMensagem): void
    {
        // Arrange
        $this->programarIntegracao($this->criarWsdl(self::OPERACAO, $strEnderecoSigec), '1.2');
        $objNumeroInteressadoDTO = self::criarNumeroInteressado();

        // Act
        $objExcecao = self::capturarInfraException(fn() => (new MdLitNumeroInteressadoRN())->gerarNumeroComplementar($objNumeroInteressadoDTO));

        // Assert
        self::assertStringStartsWith($strInicioMensagem, $objExcecao->getMessage());
        self::assertSame([], preg_grep('/md_lit_numero_interessado/', $this->listarComandos()));
    }

    /** @return iterable<string, array{string, string}> */
    public static function falhasDoSigec(): iterable
    {
        yield 'SIGEC fora do ar' => [self::SIGEC_FORA_DO_AR, 'Não foi possível realizar a integração com o Sistema de Arrecadação.'];
    }

    /**
     * Integração da funcionalidade 10, Gerar Número do Interessado para Entidade não Outorgada, com o
     * Sistema de Origem na entrada (campo 76) e o número do interessado na saída (campo 77).
     *
     * @param string $strWsdl
     * @param string $strVersaoSoap
     * @return void
     */
    private function programarIntegracao(string $strWsdl, string $strVersaoSoap): void
    {
        $this->objBanco->responder('/FROM md_lit_mapea_param_entrada\b/', [self::montarLinha(MdLitMapearParamEntradaDTO::class, [
            'IdMdLitMapearParamEntrada' => 1, 'IdMdLitIntegracao' => 7, 'IdMdLitCampoIntegracao' => 76, 'Campo' => 'sistemaOrigem',
        ])]);
        $this->objBanco->responder('/FROM md_lit_mapea_param_saida\b/', [self::montarLinha(MdLitMapearParamSaidaDTO::class, [
            'IdMdLitMapearParamSaida' => 2, 'IdMdLitIntegracao' => 7, 'IdMdLitCampoIntegracao' => 77, 'Campo' => 'numFistel',
        ])]);
        $this->objBanco->responder('/FROM md_lit_integracao\b/', [self::montarLinha(MdLitIntegracaoDTO::class, [
            'IdMdLitIntegracao' => 7, 'IdMdLitFuncionalidade' => 10, 'EnderecoWsdl' => $strWsdl,
            'OperacaWsdl' => self::OPERACAO, 'VersaoSoap' => $strVersaoSoap, 'SinAtivo' => 'S',
        ])]);
    }

    private static function criarNumeroInteressado(): MdLitNumeroInteressadoDTO
    {
        $objNumeroInteressadoDTO = new MdLitNumeroInteressadoDTO();
        $objNumeroInteressadoDTO->setNumIdMdLitNumeroInteressado(30);
        $objNumeroInteressadoDTO->setNumIdMdLitDadoInteressado(40);
        $objNumeroInteressadoDTO->setStrNumero(null);
        return $objNumeroInteressadoDTO;
    }
}
