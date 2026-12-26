<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegClienteRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegRestRN.php';

/**
 * Cliente REST da integração (ADR-PET-011) contra um serviço simulado no servidor PHP embutido: montagem da chamada pelo
 * local de cada parâmetro e pelos headers fixos, conversão dos textos para ISO-8859-1, falhas no formato do cliente SOAP,
 * inclusive o erro que o serviço da Receita devolve com HTTP 200, certificado não confiável recusado e tempo limite.
 */
#[CoversClass(MdPetIntegRestRN::class)]
final class MdPetIntegRestRNTest extends BaseTest
{
    use ServidorLocalHelper;

    private const SERVICO = __DIR__ . '/fixtures/servico-rest-simulado.php';

    protected function tearDown(): void
    {
        $this->pararServidores();
        parent::tearDown();
    }

    /**
     * @param array{metodo: string, caminho: string, locais: array<string, string>, headers: array<string, string>, parametros: array<string, mixed>} $preparar
     * @param array{resposta: array<string, mixed>} $resultadoEsperado
     */
    #[DataProvider('chamadas')]
    public function testConsultarMontaAChamadaPeloLocalDeCadaParametro(array $preparar, array $resultadoEsperado): void
    {
        $objCliente = new MdPetIntegRestRN($this->subirServidorPhp(self::SERVICO), $preparar['metodo'], $preparar['caminho'], $preparar['locais'], $preparar['headers']);

        $arrResposta = $objCliente->consultar('operacao', ['operacao' => $preparar['parametros']]);

        self::assertSame($resultadoEsperado['resposta'], $arrResposta);
    }

    public static function chamadas(): iterable
    {
        yield 'parâmetros sem local vão na query' => [
            'preparar' => ['metodo' => 'GET', 'caminho' => '/obterPessoaJuridica', 'locais' => [], 'headers' => [],
                'parametros' => ['cnpj' => '11222333000181', 'cpfUsuario' => '52998224725', 'origem' => 'USUARIO_PETICIONAMENTO', 'mesesExpiraCache' => 60]],
            'resultadoEsperado' => ['resposta' => ['metodo' => 'GET', 'caminho' => '/obterPessoaJuridica',
                'query' => ['cnpj' => '11222333000181', 'cpfUsuario' => '52998224725', 'origem' => 'USUARIO_PETICIONAMENTO', 'mesesExpiraCache' => '60'],
                'headers' => ['accept' => 'application/json'], 'corpo' => null, 'cidade' => 'São Paulo']],
        ];
        yield 'parâmetro no caminho e header fixo' => [
            'preparar' => ['metodo' => 'GET', 'caminho' => '/empresa/{cnpj}', 'locais' => ['cnpj' => 'C'], 'headers' => ['x-origem' => 'SEI'],
                'parametros' => ['cnpj' => '11222333000181']],
            'resultadoEsperado' => ['resposta' => ['metodo' => 'GET', 'caminho' => '/empresa/11222333000181', 'query' => [],
                'headers' => ['accept' => 'application/json', 'x-origem' => 'SEI'], 'corpo' => null, 'cidade' => 'São Paulo']],
        ];
        yield 'parâmetro em header' => [
            'preparar' => ['metodo' => 'GET', 'caminho' => '/empresa', 'locais' => ['x-cpf-usuario' => 'H'], 'headers' => [],
                'parametros' => ['x-cpf-usuario' => '52998224725']],
            'resultadoEsperado' => ['resposta' => ['metodo' => 'GET', 'caminho' => '/empresa', 'query' => [],
                'headers' => ['accept' => 'application/json', 'x-cpf-usuario' => '52998224725'], 'corpo' => null, 'cidade' => 'São Paulo']],
        ];
        yield 'parâmetros no corpo JSON' => [
            'preparar' => ['metodo' => 'POST', 'caminho' => '/consulta', 'locais' => ['listaCpf' => 'B', 'tema' => 'B'], 'headers' => [],
                'parametros' => ['listaCpf' => ['52998224725'], 'tema' => 'cadastro']],
            'resultadoEsperado' => ['resposta' => ['metodo' => 'POST', 'caminho' => '/consulta', 'query' => [],
                'headers' => ['accept' => 'application/json', 'content-type' => 'application/json'],
                'corpo' => ['listaCpf' => ['52998224725'], 'tema' => 'cadastro'], 'cidade' => 'São Paulo']],
        ];
    }

    /**
     * @param array{servidor: string, caminho: string, segundos: int} $preparar
     * @param array{mensagem: string} $resultadoEsperado início da mensagem de falha
     */
    #[DataProvider('falhas')]
    public function testConsultarDevolveAFalhaNoFormatoDoClienteSoap(array $preparar, array $resultadoEsperado): void
    {
        $strBase = $preparar['servidor'] === 'tls' ? $this->subirServidorTlsAutoassinado() : $this->subirServidorPhp(self::SERVICO);
        $objCliente = new MdPetIntegRestRN($strBase, 'GET', $preparar['caminho'], [], [], $preparar['segundos']);

        $arrResposta = $objCliente->consultar('operacao', ['operacao' => ['cnpj' => '11222333000181']]);

        self::assertSame(['faultcode ', 'faultstring '], array_keys($arrResposta));
        self::assertSame('env:Server', $arrResposta['faultcode ']);
        self::assertStringStartsWith($resultadoEsperado['mensagem'], $arrResposta['faultstring ']);
    }

    public static function falhas(): iterable
    {
        yield 'erro E01 com HTTP 200' => [
            'preparar' => ['servidor' => 'php', 'caminho' => '/erro-e01', 'segundos' => 5],
            'resultadoEsperado' => ['mensagem' => 'Não foi possível obter os dados na Receita Federal. Entre em contato com o administrador do SEI.'],
        ];
        yield 'HTTP 500' => [
            'preparar' => ['servidor' => 'php', 'caminho' => '/http-500', 'segundos' => 5],
            'resultadoEsperado' => ['mensagem' => 'O serviço REST respondeu com o código HTTP 500.'],
        ];
        yield 'resposta que não é JSON' => [
            'preparar' => ['servidor' => 'php', 'caminho' => '/json-invalido', 'segundos' => 5],
            'resultadoEsperado' => ['mensagem' => 'A resposta do serviço REST não é um JSON válido.'],
        ];
        yield 'tempo limite esgotado' => [
            'preparar' => ['servidor' => 'php', 'caminho' => '/lento', 'segundos' => 1],
            'resultadoEsperado' => ['mensagem' => 'Falha na chamada ao serviço REST: Operation timed out'],
        ];
        yield 'certificado autoassinado' => [
            'preparar' => ['servidor' => 'tls', 'caminho' => '/', 'segundos' => 5],
            'resultadoEsperado' => ['mensagem' => 'Falha na chamada ao serviço REST: SSL certificate problem'],
        ];
    }

    /**
     * Erro que o serviço devolve no campo "erro": a tela recebe o texto para o usuário externo, que cita o cache quando a
     * consulta foi online, e o log do SEI guarda o código e o texto do serviço.
     *
     * @param array{parametros: array<string, mixed>} $preparar
     * @param array{mensagem: string} $resultadoEsperado
     */
    #[DataProvider('errosDoServico')]
    public function testConsultarTrocaOErroDoServicoPelaMensagemAoUsuario(array $preparar, array $resultadoEsperado): void
    {
        $objCliente = new MdPetIntegRestRN($this->subirServidorPhp(self::SERVICO), 'GET', '/erro-e01');

        $arrResposta = $objCliente->consultar('operacao', ['operacao' => $preparar['parametros']]);

        self::assertSame($resultadoEsperado['mensagem'], $arrResposta['faultstring ']);
        self::assertStringContainsString('E01 - CPF do usuário não informado', serialize($this->objBanco->arrComandos));
    }

    public static function errosDoServico(): iterable
    {
        yield 'consulta online, sem cache' => [
            ['parametros' => ['cnpj' => '11222333000181', 'mesesExpiraCache' => 0]],
            ['mensagem' => 'Não foi possível obter os dados na Receita Federal. A integração está configurada sem cache, e a consulta online falhou. Entre em contato com o administrador do SEI.'],
        ];
        yield 'consulta com cache' => [
            ['parametros' => ['cnpj' => '11222333000181', 'mesesExpiraCache' => 60]],
            ['mensagem' => 'Não foi possível obter os dados na Receita Federal. Entre em contato com o administrador do SEI.'],
        ];
        yield 'sem o parâmetro de cache' => [
            ['parametros' => ['cnpj' => '11222333000181']],
            ['mensagem' => 'Não foi possível obter os dados na Receita Federal. Entre em contato com o administrador do SEI.'],
        ];
    }

    /**
     * @param array{resposta: array<string, mixed>, caminho: string|null} $preparar
     * @param array{valor: mixed} $resultadoEsperado
     */
    #[DataProvider('caminhos')]
    public function testLerDadoSegueOCaminhoSemMudarAPrimeiraChave(array $preparar, array $resultadoEsperado): void
    {
        $objCliente = new MdPetIntegRestRN('http://127.0.0.1', 'GET', '/');

        $varValor = $objCliente->lerDado($preparar['resposta'], $preparar['caminho']);

        self::assertSame($resultadoEsperado['valor'], $varValor);
    }

    public static function caminhos(): iterable
    {
        $arrResposta = ['situacaoCadastral' => ['codigo' => '02'], 'responsavel' => ['cpf' => '52998224725'], 'sociedade' => [['nome' => 'SOCIO UM'], ['nome' => 'SOCIO DOIS']]];

        yield 'dois níveis' => [['resposta' => $arrResposta, 'caminho' => 'situacaoCadastral - codigo'], ['valor' => '02']];
        yield 'primeiro item da lista' => [['resposta' => $arrResposta, 'caminho' => 'sociedade[] - nome'], ['valor' => 'SOCIO UM']];
        yield 'resposta que é lista' => [['resposta' => [['cpf' => '52998224725']], 'caminho' => '[] - cpf'], ['valor' => '52998224725']];
        yield 'lista vazia' => [['resposta' => ['sociedade' => []], 'caminho' => 'sociedade[] - nome'], ['valor' => null]];
        yield 'primeira chave com inicial maiúscula do SOAP' => [['resposta' => $arrResposta, 'caminho' => 'SituacaoCadastral - codigo'], ['valor' => null]];
        yield 'campo ausente' => [['resposta' => $arrResposta, 'caminho' => 'responsavel - nome'], ['valor' => null]];
        yield 'sem caminho mapeado' => [['resposta' => $arrResposta, 'caminho' => null], ['valor' => null]];
    }

    /**
     * @param array{resposta: array<string, mixed>} $preparar
     * @param array{possui: bool} $resultadoEsperado
     */
    #[DataProvider('respostas')]
    public function testPossuiDadosSoComRespostaSemFalha(array $preparar, array $resultadoEsperado): void
    {
        $objCliente = new MdPetIntegRestRN('http://127.0.0.1', 'GET', '/');

        $bolPossui = $objCliente->possuiDados($preparar['resposta'], 'PessoaJuridica');

        self::assertSame($resultadoEsperado['possui'], $bolPossui);
    }

    public static function respostas(): iterable
    {
        yield 'dados sem o nível raiz do SOAP' => [['resposta' => ['cnpj' => '11222333000181']], ['possui' => true]];
        yield 'falha do serviço' => [['resposta' => ['faultcode ' => 'env:Server', 'faultstring ' => 'E01']], ['possui' => false]];
        yield 'resposta vazia' => [['resposta' => []], ['possui' => false]];
    }
}
