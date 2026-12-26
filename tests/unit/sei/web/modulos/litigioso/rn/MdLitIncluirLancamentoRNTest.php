<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo não está na ConfiguracaoSEI dos testes: o diretório entra no autoload da InfraPHP só aqui.
infraAdicionarPath('/opt/sei/web/modulos/litigioso');

/**
 * Número do interessado enviado ao SIGEC na inclusão do lançamento de multa
 * (MdLitIncluirLancamentoRN::montarParametroEntradaIncluirLancamento, privado, chamado por reflexão).
 * Requisitos: RF-LIT-001 e RF-LIT-003.
 *
 * Sem Fistel no lançamento, o número é gerado no SIGEC antes do envio; sem ele, o SIGEC recusa o débito
 * com NumFistel nulo. O banco e a sessão são test doubles; o SIGEC é um WSDL temporário que responde com
 * o XML de fixtures/, lido pelo cURL sem rede.
 */
#[CoversClass(MdLitIncluirLancamentoRN::class)]
final class MdLitIncluirLancamentoRNTest extends BaseTest
{
    use ServicoSoapHelper;

    private const OPERACAO_GERAR_NUMERO = 'gerarNumeroInteressado';
    private const RESPOSTA_GERAR_NUMERO = __DIR__ . '/../fixtures/sigec_gerar_numero_interessado.xml';

    protected function tearDown(): void
    {
        $this->removerWsdlTemporarios();
        parent::tearDown();
    }

    #[DataProvider('lancamentos')]
    public function testEnviaAoSigecONumeroDoInteressado(?string $strNumeroLancamento, string $strSinExigeComplemento, string $strNumeroEnviado, ?string $strNumeroFinalLancamento): void
    {
        // Arrange
        $this->programarInteressado($strSinExigeComplemento);
        $this->programarIntegracaoGerarNumero($this->criarWsdl(self::OPERACAO_GERAR_NUMERO, 'file://' . self::RESPOSTA_GERAR_NUMERO));
        $objLancamentoDTO = new MdLitLancamentoDTO();
        $objLancamentoDTO->setNumIdMdLitNumeroInteressado(30);
        $objLancamentoDTO->setStrNumeroInteressado($strNumeroLancamento);

        // Act
        $arrParametros = (new ReflectionMethod(MdLitIncluirLancamentoRN::class, 'montarParametroEntradaIncluirLancamento'))
            ->invoke(new MdLitIncluirLancamentoRN(), self::criarIntegracaoLancamento(), 5, $objLancamentoDTO);

        // Assert
        self::assertSame(['numeroInteressado' => $strNumeroEnviado], $arrParametros);
        self::assertSame($strNumeroFinalLancamento, $objLancamentoDTO->getStrNumeroInteressado());
    }

    /** @return iterable<string, array{?string, string, string, ?string}> */
    public static function lancamentos(): iterable
    {
        yield 'lançamento sem Fistel, controle exige complemento' => [null, 'S', '50999000123', '50999000123'];
        yield 'lançamento com Fistel, controle exige complemento' => ['50111222333', 'S', '50111222333', '50111222333'];
        yield 'controle sem complemento envia o CNPJ' => [null, 'N', '12345678000199', null];
    }

    /**
     * Interessado 30, do dado 40, com CNPJ e sem número, no tipo de controle 5.
     *
     * @param string $strSinExigeComplemento
     * @return void
     */
    private function programarInteressado(string $strSinExigeComplemento): void
    {
        $this->objBanco->responder('/FROM md_lit_numero_interessado\b/', [self::montarLinha(MdLitNumeroInteressadoDTO::class, [
            'IdMdLitNumeroInteressado' => 30, 'IdMdLitDadoInteressado' => 40, 'Numero' => null,
        ])]);
        $this->objBanco->responder('/FROM md_lit_dado_interessado\b/', [self::montarLinha(MdLitDadoInteressadoDTO::class, [
            'IdMdLitDadoInteressado' => 40, 'Cnpj' => '12345678000199',
        ])]);
        $this->objBanco->responder('/FROM md_lit_tipo_controle\b/', [self::montarLinha(MdLitTipoControleDTO::class, [
            'IdTipoControleLitigioso' => 5, 'SinParamModalComplInteressado' => $strSinExigeComplemento,
        ])]);
    }

    /**
     * Integração da funcionalidade 10, Gerar Número do Interessado para Entidade não Outorgada, com o
     * Sistema de Origem na entrada (campo 76) e o número do interessado na saída (campo 77).
     *
     * @param string $strWsdl
     * @return void
     */
    private function programarIntegracaoGerarNumero(string $strWsdl): void
    {
        $this->objBanco->responder('/FROM md_lit_mapea_param_entrada\b/', [self::montarLinha(MdLitMapearParamEntradaDTO::class, [
            'IdMdLitMapearParamEntrada' => 1, 'IdMdLitIntegracao' => 7, 'IdMdLitCampoIntegracao' => 76, 'Campo' => 'sistemaOrigem',
        ])]);
        $this->objBanco->responder('/FROM md_lit_mapea_param_saida\b/', [self::montarLinha(MdLitMapearParamSaidaDTO::class, [
            'IdMdLitMapearParamSaida' => 2, 'IdMdLitIntegracao' => 7, 'IdMdLitCampoIntegracao' => 77, 'Campo' => 'numFistel',
        ])]);
        $this->objBanco->responder('/FROM md_lit_integracao\b/', [self::montarLinha(MdLitIntegracaoDTO::class, [
            'IdMdLitIntegracao' => 7, 'IdMdLitFuncionalidade' => 10, 'EnderecoWsdl' => $strWsdl,
            'OperacaWsdl' => self::OPERACAO_GERAR_NUMERO, 'VersaoSoap' => '1.2', 'SinAtivo' => 'S',
        ])]);
    }

    /**
     * Integração do lançamento de crédito com só o Número do Interessado (campo 1) na entrada.
     *
     * @return MdLitIntegracaoDTO
     */
    private static function criarIntegracaoLancamento(): MdLitIntegracaoDTO
    {
        $objMapearParamEntradaDTO = new MdLitMapearParamEntradaDTO();
        $objMapearParamEntradaDTO->setNumIdMdLitCampoIntegracao(1);
        $objMapearParamEntradaDTO->setStrCampo('numeroInteressado');

        $objIntegracaoDTO = new MdLitIntegracaoDTO();
        $objIntegracaoDTO->setArrObjMdLitMapearParamEntradaDTO([$objMapearParamEntradaDTO]);
        return $objIntegracaoDTO;
    }
}
