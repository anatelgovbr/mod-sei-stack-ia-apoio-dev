<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/IntegracaoIaHelper.php';

/**
 * Chave de Acesso do web service do SEI IA com banco real (ADR-IA-004). O teste gera a Chave de Acesso do Serviço
 * consultarDocumentoExternoIA pelo próprio SEI e chama o web service. No fim, o Serviço volta ao estado do seed.
 */
#[CoversClass(MdIaUtilWS::class)]
final class MdIaUtilWSTest extends TestCase
{
    use IntegracaoIaHelper;

    private int $numIdServico = 0;

    /** @var array<string, mixed> */
    private array $arrServicoOriginal = [];

    /** @var array<string, mixed> */
    private array $arrServidorAnterior = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->arrServidorAnterior = $_SERVER;
        $this->simularUsuarioInterno();
        $this->arrServicoOriginal = $this->linhas("select id_servico, sin_chave_acesso, chave_acesso, crc from servico where identificacao='consultarDocumentoExternoIA'")[0];
        $this->numIdServico = (int) $this->arrServicoOriginal['id_servico'];
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->arrServidorAnterior;
        $arrColunas = [];
        foreach (['sin_chave_acesso', 'chave_acesso', 'crc'] as $strColuna) {
            $varValor = $this->arrServicoOriginal[$strColuna];
            $arrColunas[] = $strColuna . '=' . ($varValor === null ? 'null' : "'" . $varValor . "'");
        }
        $this->executar('update servico set ' . implode(', ', $arrColunas) . ' where id_servico=' . $this->numIdServico);
        parent::tearDown();
    }

    private function gerarChaveDeAcesso(): string
    {
        $objServicoDTO = new ServicoDTO();
        $objServicoDTO->setNumIdServico($this->numIdServico);
        $strChave = (new ServicoRN())->gerarChaveAcesso($objServicoDTO)->getStrChaveCompleta();
        $this->garantirConexao();

        return $strChave;
    }

    /**
     * O SEI do e2e responde no serviço httpd, porta 8000, na rede do compose, com Apache e PHP-FPM: o teste confere
     * também que o Apache repassa o cabeçalho Authorization ao PHP.
     */
    #[DataProvider('formasDeEnviarAChave')]
    public function testWebServiceAceitaAChaveNoCabecalhoAuthorizationBearer(?string $strCabecalho, bool $bolNaUrl, bool $bolChaveCorreta, int $numCodigoEsperado): void
    {
        // Arrange
        $strChave = $this->gerarChaveDeAcesso();
        $strEnviada = $bolChaveCorreta ? $strChave : substr($strChave, 0, 8) . str_repeat('f', strlen($strChave) - 8);
        $strUrl = 'http://httpd:8000/sei/controlador_ws.php?servico=md_ia_lista_tipo_documento&SiglaSistema=Usuario_IA' . ($bolNaUrl ? '&IdentificacaoServico=' . $strChave : '');
        $objCurl = curl_init($strUrl);
        curl_setopt($objCurl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($objCurl, CURLOPT_HTTPHEADER, $strCabecalho === null ? [] : [sprintf($strCabecalho, $strEnviada)]);

        // Act
        $strCorpo = (string) curl_exec($objCurl);
        $numCodigo = curl_getinfo($objCurl, CURLINFO_HTTP_CODE);
        curl_close($objCurl);

        // Assert
        self::assertSame($numCodigoEsperado, $numCodigo, $strCorpo);
    }

    /** @return iterable<string, array{?string, bool, bool, int}> */
    public static function formasDeEnviarAChave(): iterable
    {
        $strBearer = 'Authorization: Bearer %s';
        yield 'chave no Authorization Bearer e nada na URL' => [$strBearer, false, true, 200];
        yield 'chave errada no Authorization Bearer' => [$strBearer, false, false, 401];
        yield 'chave errada no Authorization prevalece sobre a correta na URL' => [$strBearer, true, false, 401];
        yield 'chave na URL durante a transição' => [null, true, true, 200];
        yield 'chave no cabeçalho X-Identificacao-Servico não é aceita' => ['X-Identificacao-Servico: %s', false, true, 401];
        yield 'sem chave' => [null, false, true, 401];
    }
}
