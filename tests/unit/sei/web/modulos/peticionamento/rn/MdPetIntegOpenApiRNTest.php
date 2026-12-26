<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegClienteRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegDescobertaRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegRestRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegOpenApiRN.php';

/**
 * Descoberta REST pelo documento OpenAPI (ADR-PET-011), com um Swagger 2.0 sintético no formato da Receita_API interna e
 * um OpenAPI 3.0 sintético com caminho parametrizado, header por referência, allOf, corpo JSON e resposta em lista.
 */
#[CoversClass(MdPetIntegOpenApiRN::class)]
final class MdPetIntegOpenApiRNTest extends BaseTest
{
    use ServidorLocalHelper;

    private const SWAGGER2 = __DIR__ . '/fixtures/consulta-cadastral-swagger2.json';
    private const OPENAPI3 = __DIR__ . '/fixtures/consulta-empresa-openapi3.json';

    protected function tearDown(): void
    {
        $this->pararServidores();
        parent::tearDown();
    }

    /**
     * @param array{documento: string} $preparar
     * @param array{operacoes: list<string>} $resultadoEsperado
     */
    #[DataProvider('documentos')]
    public function testListarOperacoesDevolveMetodoECaminho(array $preparar, array $resultadoEsperado): void
    {
        $objDescoberta = MdPetIntegOpenApiRN::deJson((string) file_get_contents($preparar['documento']));

        $arrOperacoes = $objDescoberta->listarOperacoes();

        self::assertSame($resultadoEsperado['operacoes'], $arrOperacoes);
    }

    public static function documentos(): iterable
    {
        yield 'Swagger 2.0' => [['documento' => self::SWAGGER2], ['operacoes' => ['GET /obterPessoaFisica', 'GET /obterPessoaJuridica']]];
        yield 'OpenAPI 3.0' => [['documento' => self::OPENAPI3], ['operacoes' => ['GET /empresa/{cnpj}', 'POST /consulta']]];
    }

    /**
     * @param array{documento: string, operacao: string, tipo: string} $preparar
     * @param array{campos: list<array{campo: string, local: string|null}>} $resultadoEsperado
     */
    #[DataProvider('operacoes')]
    public function testListarCamposDevolveOCaminhoEOLocalDeCadaCampo(array $preparar, array $resultadoEsperado): void
    {
        $objDescoberta = MdPetIntegOpenApiRN::deJson((string) file_get_contents($preparar['documento']));

        $arrCampos = $objDescoberta->listarCampos($preparar['operacao'], $preparar['tipo']);

        self::assertSame($resultadoEsperado['campos'], $arrCampos);
    }

    public static function operacoes(): iterable
    {
        yield 'entrada na query do Swagger 2.0' => [
            ['documento' => self::SWAGGER2, 'operacao' => 'GET /obterPessoaJuridica', 'tipo' => 'e'],
            ['campos' => self::campos(['cnpj', 'cpfUsuario', 'mesesExpiraCache', 'origem'], 'Q')],
        ];
        yield 'saída com objetos e listas do Swagger 2.0' => [
            ['documento' => self::SWAGGER2, 'operacao' => 'GET /obterPessoaJuridica', 'tipo' => 's'],
            ['campos' => self::campos([
                'cnpj', 'nomeEmpresarial', 'situacaoCadastral - codigo', 'situacaoCadastral - valor', 'situacaoCadastral - dataAlteracao',
                'cnaeSecundario[]', 'endereco - logradouro', 'endereco - numero', 'endereco - cep', 'endereco - codigoMunicipio', 'endereco - uf',
                'responsavel - cpf', 'responsavel - nome', 'sociedade[] - nome', 'sociedade[] - numero', 'resultado', 'erro',
            ], null)],
        ];
        yield 'entrada no caminho e em header por referência do OpenAPI 3.0' => [
            ['documento' => self::OPENAPI3, 'operacao' => 'GET /empresa/{cnpj}', 'tipo' => 'e'],
            ['campos' => [['campo' => 'cnpj', 'local' => 'C'], ['campo' => 'x-cpf-usuario', 'local' => 'H']]],
        ];
        yield 'saída com allOf do OpenAPI 3.0' => [
            ['documento' => self::OPENAPI3, 'operacao' => 'GET /empresa/{cnpj}', 'tipo' => 's'],
            ['campos' => self::campos(['ni', 'nomeEmpresarial', 'situacao - codigo', 'situacao - data', 'socios[] - cpf', 'socios[] - qualificacao'], null)],
        ];
        yield 'entrada no corpo JSON do OpenAPI 3.0' => [
            ['documento' => self::OPENAPI3, 'operacao' => 'POST /consulta', 'tipo' => 'e'],
            ['campos' => self::campos(['listaCpf', 'tema'], 'B')],
        ];
        yield 'saída em lista do OpenAPI 3.0' => [
            ['documento' => self::OPENAPI3, 'operacao' => 'POST /consulta', 'tipo' => 's'],
            ['campos' => self::campos(['[] - cpf', '[] - nome'], null)],
        ];
    }

    /**
     * @param array{documento: string, endereco: string} $preparar
     * @param array{sugestao: string|null} $resultadoEsperado
     */
    #[DataProvider('enderecos')]
    public function testSugerirEnderecoExecucaoCompletaComOEnderecoDoDocumento(array $preparar, array $resultadoEsperado): void
    {
        $objDescoberta = MdPetIntegOpenApiRN::deJson((string) file_get_contents($preparar['documento']));

        $strSugestao = $objDescoberta->sugerirEnderecoExecucao($preparar['endereco']);

        self::assertSame($resultadoEsperado['sugestao'], $strSugestao);
    }

    public static function enderecos(): iterable
    {
        yield 'Swagger 2.0 sem host' => [
            ['documento' => self::SWAGGER2, 'endereco' => 'https://appsds.exemplo.gov.br/Consulta_API/rest/consulta/swagger.json'],
            ['sugestao' => 'https://appsds.exemplo.gov.br/Consulta_API/rest/consulta'],
        ];
        yield 'OpenAPI 3.0 com servidor relativo' => [
            ['documento' => self::OPENAPI3, 'endereco' => 'https://servicos.exemplo.gov.br:8443/docs/openapi.json'],
            ['sugestao' => 'https://servicos.exemplo.gov.br:8443/consulta-empresa/v2'],
        ];
    }

    /**
     * @param array{json: string, operacao: string} $preparar
     * @param array{mensagem: string} $resultadoEsperado
     */
    #[DataProvider('documentosRecusados')]
    public function testDocumentoForaDoSuportadoERecusado(array $preparar, array $resultadoEsperado): void
    {
        $fnDescobrir = fn() => MdPetIntegOpenApiRN::deJson($preparar['json'])->listarCampos($preparar['operacao'], 's');

        $objExcecao = self::capturarInfraException($fnDescobrir);

        self::assertSame($resultadoEsperado['mensagem'], $objExcecao->getMessage());
    }

    public static function documentosRecusados(): iterable
    {
        yield 'JSON que não é OpenAPI' => [
            ['json' => '{"paths": {}}', 'operacao' => 'GET /'],
            ['mensagem' => 'O conteúdo não é um documento OpenAPI 2.0 ou 3.x.'],
        ];
        yield 'referência a outro arquivo' => [
            ['json' => '{"swagger": "2.0", "paths": {"/a": {"get": {"responses": {"200": {"schema": {"$ref": "outro.json#/definitions/A"}}}}}}}', 'operacao' => 'GET /a'],
            ['mensagem' => 'Referência não suportada no documento OpenAPI: outro.json#/definitions/A.'],
        ];
        yield 'operação inexistente' => [
            ['json' => '{"swagger": "2.0", "paths": {"/a": {"get": {}}}}', 'operacao' => 'POST /a'],
            ['mensagem' => 'A operação POST /a não existe no documento OpenAPI.'],
        ];
    }

    /**
     * @param array{caminho: string} $preparar
     * @param array{operacoes: list<string>} $resultadoEsperado
     */
    #[DataProvider('enderecosPublicados')]
    public function testDescobertaPeloEnderecoBaixaODocumentoPublicado(array $preparar, array $resultadoEsperado): void
    {
        $objDescoberta = new MdPetIntegOpenApiRN($this->subirServidorPhp(__DIR__ . '/fixtures/servico-rest-simulado.php') . $preparar['caminho']);

        $arrOperacoes = $objDescoberta->listarOperacoes();

        self::assertSame($resultadoEsperado['operacoes'], $arrOperacoes);
    }

    public static function enderecosPublicados(): iterable
    {
        yield 'documento publicado' => [['caminho' => '/swagger.json'], ['operacoes' => ['GET /obterPessoaFisica', 'GET /obterPessoaJuridica']]];
    }

    /**
     * A falha ao baixar o documento vira a mensagem que a tela mostra.
     *
     * @param array{caminho: string} $preparar
     * @param array{mensagem: string} $resultadoEsperado
     */
    #[DataProvider('enderecosComFalha')]
    public function testFalhaAoBaixarODocumentoViraMensagemDaTela(array $preparar, array $resultadoEsperado): void
    {
        $objDescoberta = new MdPetIntegOpenApiRN($this->subirServidorPhp(__DIR__ . '/fixtures/servico-rest-simulado.php') . $preparar['caminho']);

        $objExcecao = self::capturarInfraException(fn() => $objDescoberta->listarOperacoes());

        self::assertSame($resultadoEsperado['mensagem'], $objDescoberta->descreverFalha($objExcecao));
    }

    public static function enderecosComFalha(): iterable
    {
        yield 'erro HTTP' => [['caminho' => '/http-500'], ['mensagem' => 'Erro na leitura do documento OpenAPI: O serviço REST respondeu com o código HTTP 500.']];
        yield 'conteúdo que não é OpenAPI' => [['caminho' => '/json-invalido'], ['mensagem' => 'Erro na leitura do documento OpenAPI: O conteúdo não é um documento OpenAPI 2.0 ou 3.x.']];
    }

    /**
     * @param list<string> $arrCampos
     * @return list<array{campo: string, local: string|null}>
     */
    private static function campos(array $arrCampos, ?string $strLocal): array
    {
        return array_map(static fn(string $strCampo): array => ['campo' => $strCampo, 'local' => $strLocal], $arrCampos);
    }
}
