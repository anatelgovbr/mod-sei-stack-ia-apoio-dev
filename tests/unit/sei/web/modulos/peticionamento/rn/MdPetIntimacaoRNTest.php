<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntimacaoRN.php';

/**
 * Parâmetro MODULO_PETICIONAMENTO_OCULTA_GERAR_INTIMACAO_ACESSO_INTEGRAL: só o valor 1 oculta a opção Integral da tela Gerar
 * Intimação Eletrônica, e com ele o servidor recusa o pedido de Acesso Externo Integral. Valor preenchido que o módulo não usa
 * mantém a opção e fica registrado em Infra > Log. O parâmetro vem de um stub da InfraParametro, e o log passa pelo LogSEIFake
 * até o INSERT na infra_log do BancoSEIFake.
 */
#[CoversClass(MdPetIntimacaoRN::class)]
final class MdPetIntimacaoRNTest extends BaseTest
{
    private const PARAMETRO = 'MODULO_PETICIONAMENTO_OCULTA_GERAR_INTIMACAO_ACESSO_INTEGRAL';
    private const RECUSA = 'O Tipo de Acesso Externo Integral está desabilitado nesta instalação.';

    /**
     * @param array{valor: string|null} $preparar
     * @param array{oculta: bool} $resultadoEsperado
     */
    #[DataProvider('valoresDoParametro')]
    public function testOcultaAOpcaoIntegralSoComOValor1(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objInfraParametro = $this->criarParametro($preparar['valor']);

        // Act
        $bolOculta = MdPetIntimacaoRN::deveOcultarAcessoIntegral($objInfraParametro, $this->objLog);

        // Assert
        self::assertSame($resultadoEsperado['oculta'], $bolOculta);
    }

    /** @return iterable<string, array{preparar: array{valor: string|null}, resultadoEsperado: array{oculta: bool}}> */
    public static function valoresDoParametro(): iterable
    {
        yield 'parâmetro ausente' => ['preparar' => ['valor' => null], 'resultadoEsperado' => ['oculta' => false]];
        yield 'valor vazio' => ['preparar' => ['valor' => ''], 'resultadoEsperado' => ['oculta' => false]];
        yield 'valor 0' => ['preparar' => ['valor' => '0'], 'resultadoEsperado' => ['oculta' => false]];
        yield 'valor 1' => ['preparar' => ['valor' => '1'], 'resultadoEsperado' => ['oculta' => true]];
        yield 'valor 01' => ['preparar' => ['valor' => '01'], 'resultadoEsperado' => ['oculta' => false]];
        yield 'valor 1.0' => ['preparar' => ['valor' => '1.0'], 'resultadoEsperado' => ['oculta' => false]];
        yield 'valor 1e0' => ['preparar' => ['valor' => '1e0'], 'resultadoEsperado' => ['oculta' => false]];
        yield 'valor +1' => ['preparar' => ['valor' => '+1'], 'resultadoEsperado' => ['oculta' => false]];
        yield 'valor 1 com espaço antes' => ['preparar' => ['valor' => ' 1'], 'resultadoEsperado' => ['oculta' => false]];
        yield 'valor S' => ['preparar' => ['valor' => 'S'], 'resultadoEsperado' => ['oculta' => false]];
        yield 'valor sim' => ['preparar' => ['valor' => 'sim'], 'resultadoEsperado' => ['oculta' => false]];
        yield 'valor 2' => ['preparar' => ['valor' => '2'], 'resultadoEsperado' => ['oculta' => false]];
        yield 'valor false' => ['preparar' => ['valor' => 'false'], 'resultadoEsperado' => ['oculta' => false]];
    }

    /**
     * @param array{valor: string|null} $preparar
     * @param array{logs: list<array{tipo: string, texto: string}>} $resultadoEsperado
     */
    #[DataProvider('valoresParaOLog')]
    public function testGravaAvisoNoLogSoParaValorQueOModuloNaoUsa(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objInfraParametro = $this->criarParametro($preparar['valor']);

        // Act
        MdPetIntimacaoRN::deveOcultarAcessoIntegral($objInfraParametro, $this->objLog);

        // Assert
        self::assertSame($resultadoEsperado['logs'], $this->listarLogsGravados());
    }

    /** @return iterable<string, array{preparar: array{valor: string|null}, resultadoEsperado: array{logs: list<array{tipo: string, texto: string}>}}> */
    public static function valoresParaOLog(): iterable
    {
        yield 'parâmetro ausente' => ['preparar' => ['valor' => null], 'resultadoEsperado' => ['logs' => []]];
        yield 'valor vazio' => ['preparar' => ['valor' => ''], 'resultadoEsperado' => ['logs' => []]];
        yield 'valor 0' => ['preparar' => ['valor' => '0'], 'resultadoEsperado' => ['logs' => []]];
        yield 'valor 1' => ['preparar' => ['valor' => '1'], 'resultadoEsperado' => ['logs' => []]];
        yield 'valor S' => [
            'preparar' => ['valor' => 'S'],
            'resultadoEsperado' => ['logs' => [[
                'tipo' => 'A',
                'texto' => 'Parâmetro MODULO_PETICIONAMENTO_OCULTA_GERAR_INTIMACAO_ACESSO_INTEGRAL com valor "S": a opção Integral continua exibida na tela Gerar Intimação Eletrônica, porque só o valor 1 oculta a opção',
            ]]],
        ];
        yield 'valor 01' => [
            'preparar' => ['valor' => '01'],
            'resultadoEsperado' => ['logs' => [[
                'tipo' => 'A',
                'texto' => 'Parâmetro MODULO_PETICIONAMENTO_OCULTA_GERAR_INTIMACAO_ACESSO_INTEGRAL com valor "01": a opção Integral continua exibida na tela Gerar Intimação Eletrônica, porque só o valor 1 oculta a opção',
            ]]],
        ];
    }

    /**
     * @param array{valor: string|null, opt_integral: mixed} $preparar
     * @param array{validacoes: list<string>} $resultadoEsperado
     */
    #[DataProvider('pedidosDeAcesso')]
    public function testRecusaOAcessoIntegralSoComOParametroEm1(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objInfraParametro = $this->criarParametro($preparar['valor']);

        // Act
        $arrValidacoes = $this->listarValidacoesDe(
            fn() => MdPetIntimacaoRN::validarAcessoIntegralPermitido($preparar['opt_integral'], $objInfraParametro, $this->objLog)
        );

        // Assert
        self::assertSame($resultadoEsperado['validacoes'], $arrValidacoes);
    }

    /** @return iterable<string, array{preparar: array{valor: string|null, opt_integral: mixed}, resultadoEsperado: array{validacoes: list<string>}}> */
    public static function pedidosDeAcesso(): iterable
    {
        yield 'parâmetro em 1 e pedido Integral' => [
            'preparar' => ['valor' => '1', 'opt_integral' => 'I'],
            'resultadoEsperado' => ['validacoes' => [self::RECUSA]],
        ];
        yield 'parâmetro em 1 e campo Integral enviado como lista' => [
            'preparar' => ['valor' => '1', 'opt_integral' => ['I']],
            'resultadoEsperado' => ['validacoes' => [self::RECUSA]],
        ];
        yield 'parâmetro em 1 e pedido Parcial' => [
            'preparar' => ['valor' => '1', 'opt_integral' => null],
            'resultadoEsperado' => ['validacoes' => []],
        ];
        yield 'parâmetro em 0 e pedido Integral' => [
            'preparar' => ['valor' => '0', 'opt_integral' => 'I'],
            'resultadoEsperado' => ['validacoes' => []],
        ];
        yield 'parâmetro ausente e pedido Integral' => [
            'preparar' => ['valor' => null, 'opt_integral' => 'I'],
            'resultadoEsperado' => ['validacoes' => []],
        ];
        yield 'parâmetro com valor que o módulo não usa e pedido Integral' => [
            'preparar' => ['valor' => 'S', 'opt_integral' => 'I'],
            'resultadoEsperado' => ['validacoes' => []],
        ];
    }

    /**
     * @param array{valor: string, dados_cadastro: array<string, mixed>} $preparar
     * @param array{validacoes: list<string>, comandos: list<string>} $resultadoEsperado
     */
    #[DataProvider('cadastrosComAcessoIntegral')]
    public function testCadastrarIntimacaoRecusaOAcessoIntegralAntesDeGravar(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM\s+infra_parametro\b/', [['valor' => $preparar['valor']]]);

        // Act
        $arrValidacoes = $this->listarValidacoesDe(fn() => (new MdPetIntimacaoRN())->cadastrarIntimacao($preparar['dados_cadastro']));

        // Assert
        self::assertSame($resultadoEsperado['validacoes'], $arrValidacoes);
        self::assertSame($resultadoEsperado['comandos'], $this->listarComandos());
    }

    /** @return iterable<string, array{preparar: array{valor: string, dados_cadastro: array<string, mixed>}, resultadoEsperado: array{validacoes: list<string>, comandos: list<string>}}> */
    public static function cadastrosComAcessoIntegral(): iterable
    {
        yield 'parâmetro em 1 e pedido Integral' => [
            'preparar' => ['valor' => '1', 'dados_cadastro' => ['optIntegral' => 'I', 'optParcial' => null, 'hdnIdProcedimento' => '10', 'hndIdDocumento' => '20']],
            'resultadoEsperado' => ['validacoes' => [self::RECUSA], 'comandos' => []],
        ];
    }

    /**
     * Stub da InfraParametro que só devolve o valor quando o código pede o parâmetro certo sem erro para o ausente, como
     * getValor(nome, false).
     *
     * @param string|null $strValor
     * @return InfraParametro
     */
    private function criarParametro(?string $strValor): InfraParametro
    {
        $objInfraParametro = $this->createStub(InfraParametro::class);
        $objInfraParametro->method('getValor')->willReturnMap([[self::PARAMETRO, false, null, $strValor]]);

        return $objInfraParametro;
    }

    /**
     * Mensagens de validação da InfraException lançada pela ação, ou lista vazia quando a ação termina sem exceção.
     *
     * @param callable $fnAcao
     * @return list<string>
     */
    private function listarValidacoesDe(callable $fnAcao): array
    {
        try {
            $fnAcao();
        } catch (InfraException $objInfraException) {
            return self::listarValidacoes($objInfraException);
        }

        return [];
    }

    /**
     * Tipo e texto de cada linha que o código gravou na infra_log, na ordem.
     *
     * @return list<array{tipo: string, texto: string}>
     */
    private function listarLogsGravados(): array
    {
        $arrComandosDeLog = array_filter(
            $this->objBanco->arrComandos,
            fn(array $arrComando) => str_starts_with(trim($arrComando['sql']), 'INSERT INTO infra_log ')
        );

        return array_values(array_map(function (array $arrComando): array {
            $arrColunas = self::lerComando($arrComando)['colunas'];

            return ['tipo' => $arrColunas['sta_tipo'], 'texto' => $arrColunas['texto_log']];
        }, $arrComandosDeLog));
    }
}
