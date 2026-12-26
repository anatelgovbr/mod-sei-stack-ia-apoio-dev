<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/ia/ws/MdIaUtilWS.php';
require_once '/opt/sei/web/modulos/ia/ws/MdIaControladorWS.php';

#[CoversClass(MdIaControladorWS::class)]
final class MdIaControladorWSTest extends BaseTest
{
    /** @var array<string, mixed> */
    private array $arrGetAnterior;

    protected function setUp(): void
    {
        parent::setUp();
        $this->arrGetAnterior = $_GET;
    }

    protected function tearDown(): void
    {
        $_GET = $this->arrGetAnterior;
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $arrGet
     * @param list<string> $arrChavesPermitidas
     * @param array<string, mixed> $arrEsperado
     */
    #[DataProvider('cenariosDeExtracaoGet')]
    public function testExtrairParametrosGetRetornaSomenteChavesPermitidas(array $arrGet, array $arrChavesPermitidas, array $arrEsperado): void
    {
        $_GET = $arrGet;

        $arrExtraido = MdIaControladorWS::extrairParametrosGet($arrChavesPermitidas);

        self::assertSame($arrEsperado, $arrExtraido);
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>, array<string, mixed>}> */
    public static function cenariosDeExtracaoGet(): iterable
    {
        yield 'descarta parametros extras e credenciais de GET' => [
            [
                'SiglaSistema' => 'SEI_IA',
                'IdentificacaoServico' => 'chave-secreta',
                'IdDocumento' => '12345',
                'IdAnexo' => '99',
                'ParametroInjetado' => '1 OR 1=1',
            ],
            ['IdDocumento', 'IdAnexo'],
            ['IdDocumento' => '12345', 'IdAnexo' => '99'],
        ];

        yield 'preenche chaves permitidas ausentes com null' => [
            ['IdDocumentos' => '10,20'],
            ['IdDocumentos', 'SinFiltraBloqueados', 'SinFiltraAtivos', 'SinFiltraDocumentosRelevantes'],
            [
                'IdDocumentos' => '10,20',
                'SinFiltraBloqueados' => null,
                'SinFiltraAtivos' => null,
                'SinFiltraDocumentosRelevantes' => null,
            ],
        ];

        yield 'lista de chaves permitidas vazia descarta tudo' => [
            ['IdDocumento' => '123', 'Outro' => 'abc'],
            [],
            [],
        ];
    }
}
