<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/int/MdPetIntercorrenteINT.php';

/**
 * Documentos que o Peticionamento Intercorrente e a Resposta a Intimação enviam ao SEI (MdPetIntercorrenteINT). A
 * hipótese legal só vai com documento Restrito: com outro nível, o SEI recusava a resposta inteira com "Hipótese Legal não
 * aplicável ao protocolo" (RT-PET-025). A sessão e a página são test doubles.
 */
#[CoversClass(MdPetIntercorrenteINT::class)]
final class MdPetIntercorrenteINTTest extends BaseTest
{
    private string $strDiretorio;

    protected function setUp(): void
    {
        parent::setUp();
        self::definirEstatico(PaginaSEIExterna::class, 'instance', (new ReflectionClass(PaginaSEIExterna::class))->newInstanceWithoutConstructor());
        $this->strDiretorio = sys_get_temp_dir() . '/md-pet-ic-int-' . getmypid();
        if (!is_dir($this->strDiretorio)) {
            mkdir($this->strDiretorio);
        }
        file_put_contents($this->strDiretorio . '/tmp-documento', 'conteudo do documento');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->strDiretorio . '/*') ?: [] as $strCaminhoArquivo) {
            unlink($strCaminhoArquivo);
        }
        rmdir($this->strDiretorio);
        self::definirEstatico(PaginaSEIExterna::class, 'instance', null);
        parent::tearDown();
    }

    /**
     * @param array{nivel_acesso: string, hipotese_legal: string} $preparar
     * @param array{nivel_acesso: string, hipotese_legal: string|null} $resultadoEsperado
     */
    #[DataProvider('documentosDaLista')]
    public function testMontarArrDocumentoAPIEnviaAHipoteseSoComDocumentoRestrito(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $strTabelaDocumentos = implode("\xB1", ['1', '46', 'Contrato social', $preparar['nivel_acesso'], $preparar['hipotese_legal'], 'N', 'null', 'tmp-documento', '21', 'Contrato.pdf']);

        // Act
        $arrDocumentoAPI = MdPetIntercorrenteINT::montarArrDocumentoAPI(1000, $strTabelaDocumentos, $this->strDiretorio);

        // Assert
        self::assertSame($resultadoEsperado, [
            'nivel_acesso' => $arrDocumentoAPI[0]->getNivelAcesso(),
            'hipotese_legal' => $arrDocumentoAPI[0]->getIdHipoteseLegal(),
        ]);
    }

    /** @return iterable<string, array{preparar: array{nivel_acesso: string, hipotese_legal: string}, resultadoEsperado: array{nivel_acesso: string, hipotese_legal: string|null}}> */
    public static function documentosDaLista(): iterable
    {
        yield 'restrito_com_hipotese_leva_a_hipotese' => [
            'preparar' => ['nivel_acesso' => '1', 'hipotese_legal' => '23'],
            'resultadoEsperado' => ['nivel_acesso' => '1', 'hipotese_legal' => '23'],
        ];
        yield 'publico_com_hipotese_escondida_vai_sem_hipotese' => [
            'preparar' => ['nivel_acesso' => '0', 'hipotese_legal' => '23'],
            'resultadoEsperado' => ['nivel_acesso' => '0', 'hipotese_legal' => null],
        ];
        yield 'publico_sem_hipotese_vai_sem_hipotese' => [
            'preparar' => ['nivel_acesso' => '0', 'hipotese_legal' => ''],
            'resultadoEsperado' => ['nivel_acesso' => '0', 'hipotese_legal' => null],
        ];
        yield 'nivel_vazio_com_hipotese_vai_sem_hipotese' => [
            'preparar' => ['nivel_acesso' => '', 'hipotese_legal' => '23'],
            'resultadoEsperado' => ['nivel_acesso' => '', 'hipotese_legal' => null],
        ];
    }
}
