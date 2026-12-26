<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetIntegracaoDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetIntegParametroDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetSoapClienteRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegClienteRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegDescobertaRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegSoapRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegRestRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegOpenApiRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegFabricaRN.php';

/**
 * Ponto único de escolha do cliente de integração (ADR-PET-011): o REST só para o tipo "R", o SOAP para os demais
 * valores, inclusive os registros sem tipo, e o cliente REST com o local de cada parâmetro e os headers fixos gravados.
 */
#[CoversClass(MdPetIntegFabricaRN::class)]
final class MdPetIntegFabricaRNTest extends BaseTest
{
    use ServidorLocalHelper;

    protected function tearDown(): void
    {
        $this->pararServidores();
        parent::tearDown();
    }

    /**
     * @param array{tipo: string|null} $preparar
     * @param array{cliente: class-string, descoberta: class-string} $resultadoEsperado
     */
    #[DataProvider('tipos')]
    public function testEscolheOClientePeloTipoGravado(array $preparar, array $resultadoEsperado): void
    {
        $objIntegracao = self::integracao($preparar['tipo'], 'http://127.0.0.1');

        $arrClasses = [
            'cliente' => get_class(MdPetIntegFabricaRN::criarCliente($objIntegracao)),
            'descoberta' => get_class(MdPetIntegFabricaRN::criarDescoberta($preparar['tipo'], 'http://127.0.0.1/documento', '1,2')),
        ];

        self::assertSame($resultadoEsperado, $arrClasses);
    }

    public static function tipos(): iterable
    {
        yield 'SOAP' => [['tipo' => 'S'], ['cliente' => MdPetIntegSoapRN::class, 'descoberta' => MdPetIntegSoapRN::class]];
        yield 'registro sem tipo' => [['tipo' => null], ['cliente' => MdPetIntegSoapRN::class, 'descoberta' => MdPetIntegSoapRN::class]];
        yield 'REST' => [['tipo' => 'R'], ['cliente' => MdPetIntegRestRN::class, 'descoberta' => MdPetIntegOpenApiRN::class]];
    }

    /**
     * @param array{parametros: list<array{string, string, string|null, string|null, string|null}>, entrada: array<string, string>} $preparar
     * @param array{caminho: string, query: array<string, string>, headers: array<string, string>} $resultadoEsperado
     */
    #[DataProvider('mapeamentos')]
    public function testClienteRestUsaOLocalEOsHeadersDoMapeamento(array $preparar, array $resultadoEsperado): void
    {
        $objIntegracao = self::integracao('R', $this->subirServidorPhp(__DIR__ . '/fixtures/servico-rest-simulado.php'));
        $arrObjParametros = array_map([self::class, 'parametro'], $preparar['parametros']);

        $arrResposta = MdPetIntegFabricaRN::criarCliente($objIntegracao, $arrObjParametros)->consultar('GET /empresa/{cnpj}', ['GET /empresa/{cnpj}' => $preparar['entrada']]);

        self::assertSame($resultadoEsperado, ['caminho' => $arrResposta['caminho'], 'query' => $arrResposta['query'], 'headers' => $arrResposta['headers']]);
    }

    public static function mapeamentos(): iterable
    {
        yield 'caminho, header, query e header fixo' => [
            ['parametros' => [
                ['E', 'cnpjEmpresa', 'cnpj', null, 'C'],
                ['E', 'cpfUsuario', 'x-cpf-usuario', null, 'H'],
                ['E', 'identificacaoOrigem', 'origem', null, 'Q'],
                ['H', 'x-origem', null, 'SEI', null],
                ['P', 'razaoSocial', 'nomeEmpresarial', null, null],
            ], 'entrada' => ['cnpj' => '11222333000181', 'x-cpf-usuario' => '52998224725', 'origem' => 'USUARIO_PETICIONAMENTO']],
            ['caminho' => '/empresa/11222333000181', 'query' => ['origem' => 'USUARIO_PETICIONAMENTO'],
                'headers' => ['accept' => 'application/json', 'x-cpf-usuario' => '52998224725', 'x-origem' => 'SEI']],
        ];
        yield 'header restrito enviado sem a ofuscação' => [
            ['parametros' => [
                ['E', 'cnpjEmpresa', 'cnpj', null, 'C'],
                ['H', 'Authorization', null, 'Q1ZXWXlWbWNnUTNiclZtYnRRV1p0UVhaelJYWg==', null, 'S'],
                ['H', 'x-origem', null, 'SEI', null, 'N'],
            ], 'entrada' => ['cnpj' => '11222333000181']],
            ['caminho' => '/empresa/11222333000181', 'query' => [],
                'headers' => ['accept' => 'application/json', 'x-origem' => 'SEI', 'authorization' => 'Bearer token-de-teste']],
        ];
    }

    /**
     * @param array{parametros: list<array{string, string, string|null, string|null, string|null, 5?: string}>, entrada: array<string, string>} $preparar
     * @param array{metodo: string, query: array<string, string>, corpo: array<string, string>|null} $resultadoEsperado
     */
    #[DataProvider('tokensNoCorpo')]
    public function testClienteRestEnviaOTokenDoCorpoSemAOfuscacao(array $preparar, array $resultadoEsperado): void
    {
        $objIntegracao = self::integracao('R', $this->subirServidorPhp(__DIR__ . '/fixtures/servico-rest-simulado.php'));
        $objIntegracao->setStrMetodoHttp('POST');
        $arrObjParametros = array_map([self::class, 'parametro'], $preparar['parametros']);

        $arrResposta = MdPetIntegFabricaRN::criarCliente($objIntegracao, $arrObjParametros)->consultar('POST /empresa/{cnpj}', ['POST /empresa/{cnpj}' => $preparar['entrada']]);

        self::assertSame($resultadoEsperado, ['metodo' => $arrResposta['metodo'], 'query' => $arrResposta['query'], 'corpo' => $arrResposta['corpo']]);
    }

    public static function tokensNoCorpo(): iterable
    {
        yield 'token no corpo mesmo com outro local no documento' => [
            ['parametros' => [
                ['E', 'cnpjEmpresa', 'cnpj', null, 'C'],
                ['E', 'cpfUsuario', 'cpfUsuario', null, 'B'],
                ['E', 'authorization', 'token', 'PT13Y2xkbWNsUjJidFFXWnRRWFp6Ulha', 'Q', 'S'],
            ], 'entrada' => ['cnpj' => '11222333000181', 'cpfUsuario' => '52998224725']],
            ['metodo' => 'POST', 'query' => [], 'corpo' => ['cpfUsuario' => '52998224725', 'token' => 'segredo-de-teste']],
        ];
        yield 'token sem a marcação de dado restrito não é enviado' => [
            ['parametros' => [
                ['E', 'cnpjEmpresa', 'cnpj', null, 'C'],
                ['E', 'authorization', 'token', 'PT13Y2xkbWNsUjJidFFXWnRRWFp6Ulha', 'B', 'N'],
            ], 'entrada' => ['cnpj' => '11222333000181']],
            ['metodo' => 'POST', 'query' => [], 'corpo' => null],
        ];
        yield 'integração sem token segue sem corpo' => [
            ['parametros' => [
                ['E', 'cnpjEmpresa', 'cnpj', null, 'C'],
                ['H', 'Authorization', null, 'Q1ZXWXlWbWNnUTNiclZtYnRRV1p0UVhaelJYWg==', null, 'S'],
            ], 'entrada' => ['cnpj' => '11222333000181']],
            ['metodo' => 'POST', 'query' => [], 'corpo' => null],
        ];
    }

    private static function integracao(?string $strTipo, string $strEnderecoExecucao): MdPetIntegracaoDTO
    {
        $objIntegracao = new MdPetIntegracaoDTO();
        $objIntegracao->setStrTpClienteWs($strTipo);
        $objIntegracao->setStrEnderecoWsdl('http://127.0.0.1/servico?wsdl');
        $objIntegracao->setDblNuVersao('1,2');
        $objIntegracao->setStrEnderecoExecucao($strEnderecoExecucao);
        $objIntegracao->setStrMetodoHttp('GET');
        $objIntegracao->setStrCaminhoOperacao('/empresa/{cnpj}');

        return $objIntegracao;
    }

    /**
     * @param array{0: string, 1: string, 2: string|null, 3: string|null, 4: string|null, 5?: string} $arrParametro tipo, nome, campo, valor padrão, local e dado restrito
     */
    private static function parametro(array $arrParametro): MdPetIntegParametroDTO
    {
        $objParametro = new MdPetIntegParametroDTO();
        $objParametro->setStrTpParametro($arrParametro[0]);
        $objParametro->setStrNome($arrParametro[1]);
        $objParametro->setStrNomeCampo($arrParametro[2]);
        $objParametro->setStrValorPadrao($arrParametro[3]);
        $objParametro->setStrStaLocalParametro($arrParametro[4]);
        if (isset($arrParametro[5])) {
            $objParametro->setStrSinDadoConfidencial($arrParametro[5]);
        }

        return $objParametro;
    }
}
