<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo Centraliza Módulos não está na ConfiguracaoSEI.php dos testes; carrega as classes dele sob demanda.
spl_autoload_register(static function (string $strClasse): void {
    foreach (['dto', 'rn', 'bd', 'int', 'ws'] as $strPasta) {
        $strArquivo = '/opt/sei/web/modulos/centraliza-modulos/' . $strPasta . '/' . $strClasse . '.php';
        if (is_file($strArquivo)) {
            require_once $strArquivo;
            return;
        }
    }
});

/**
 * Geração de chave de acesso pelo web service do Centraliza Módulos: o IP de origem gravado na instalação, usado no
 * controle de uma geração por IP e URL a cada 30 dias, e o IP registrado no log. O banco e o log são test doubles.
 */
#[CoversClass(MdCentralizaModulosControladorWS::class)]
final class MdCentralizaModulosControladorWSTest extends BaseTest
{
    private const DOMINIO_PERMITIDO = 'sei.orgao.gov.br';

    /** @var array<string, mixed> */
    private array $arrServerAnterior;

    protected function setUp(): void
    {
        parent::setUp();
        $this->arrServerAnterior = $_SERVER;
        unset($_SERVER['HTTP_CLIENT_IP'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['REMOTE_ADDR']);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->arrServerAnterior;
        parent::tearDown();
    }

    #[DataProvider('origensDaRequisicao')]
    public function testGerarChaveAcessoGravaNaInstalacaoOIpDeOrigemDoCliente(?string $strXForwardedFor, string $strRemoteAddr, string $strIpEsperado): void
    {
        $this->prepararRequisicao($strXForwardedFor, $strRemoteAddr);
        $this->objBanco->responder('/FROM md_central_mds_white_url/i', [['url' => self::DOMINIO_PERMITIDO]]);

        $arrResposta = $this->executarGerarChaveAcesso();

        self::assertSame('success', $arrResposta['status'] ?? null, (string) ($arrResposta['message'] ?? ''));
        self::assertSame($strIpEsperado, $this->lerIpGravadoNaInstalacao());
    }

    /** @return iterable<string, array{?string, string, string}> */
    public static function origensDaRequisicao(): iterable
    {
        yield 'sem X-Forwarded-For usa o IP da conexao' => [null, '200.10.20.30', '200.10.20.30'];
        yield 'X-Forwarded-For com um IP usa o IP do cabecalho' => ['200.1.1.1', '10.100.100.241', '200.1.1.1'];
        yield 'X-Forwarded-For com varios proxies usa o primeiro IP' => ['200.1.1.1, 10.4.1.8, 200.186.60.37', '10.100.100.241', '200.1.1.1'];
        yield 'cadeia de proxies acima de 50 caracteres nao impede a geracao' => [
            '200.1.1.1, 10.4.1.8, 200.186.60.37, 10.20.30.40, 172.16.0.1',
            '10.100.100.241',
            '200.1.1.1',
        ];
    }

    #[DataProvider('origensDaRequisicaoRecusada')]
    public function testGerarChaveAcessoRecusadaRegistraNoLogOIpDeOrigemEOIpDaConexao(string $strXForwardedFor, string $strRemoteAddr, string $strIpOrigem): void
    {
        $this->prepararRequisicao($strXForwardedFor, $strRemoteAddr);

        $arrResposta = $this->executarGerarChaveAcesso();

        self::assertSame('error', $arrResposta['status'] ?? null);
        $strLog = serialize($this->objBanco->arrComandos);
        self::assertStringContainsString('"IpOrigem":"' . $strIpOrigem . '"', $strLog);
        self::assertStringContainsString('"IpConexao":"' . $strRemoteAddr . '"', $strLog);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function origensDaRequisicaoRecusada(): iterable
    {
        yield 'URL fora da lista de dominios permitidos' => ['200.1.1.1, 10.4.1.8', '10.100.100.241', '200.1.1.1'];
    }

    private function prepararRequisicao(?string $strXForwardedFor, string $strRemoteAddr): void
    {
        if ($strXForwardedFor !== null) {
            $_SERVER['HTTP_X_FORWARDED_FOR'] = $strXForwardedFor;
        }
        $_SERVER['REMOTE_ADDR'] = $strRemoteAddr;
        $_SERVER['QUERY_STRING'] = http_build_query([
            'SiglaOrgao' => 'ORGAO',
            'VersaoSei' => '5.0.4',
            'Url' => 'https://' . self::DOMINIO_PERMITIDO,
            'EmailAdministrador' => 'admin@orgao.gov.br',
            'TipoBancoDados' => 'MySql',
        ]);
    }

    /** @return array<string, mixed> */
    private function executarGerarChaveAcesso(): array
    {
        ob_start();
        try {
            MdCentralizaModulosControladorWS::gerarChaveAcesso();
        } finally {
            $strSaida = (string) ob_get_clean();
        }

        return (array) json_decode($strSaida, true);
    }

    private function lerIpGravadoNaInstalacao(): ?string
    {
        foreach ($this->objBanco->arrComandos as $arrComando) {
            $arrLido = self::lerComando($arrComando);
            if ($arrLido['tabela'] === 'md_central_mds_instal') {
                return $arrLido['colunas']['ip'] ?? null;
            }
        }

        return null;
    }
}
