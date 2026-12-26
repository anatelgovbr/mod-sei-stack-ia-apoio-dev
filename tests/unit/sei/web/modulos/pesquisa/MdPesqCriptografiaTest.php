<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/pesquisa/MdPesqCriptografia.php';
require_once '/opt/sei/web/modulos/pesquisa/dto/MdPesqParametroPesquisaDTO.php';
require_once '/opt/sei/web/modulos/pesquisa/bd/MdPesqParametroPesquisaBD.php';
require_once '/opt/sei/web/modulos/pesquisa/rn/MdPesqParametroPesquisaRN.php';

#[CoversClass(MdPesqCriptografia::class)]
final class MdPesqCriptografiaTest extends BaseTest
{
    protected function setUp(): void
    {
        parent::setUp();
        if (property_exists(MdPesqCriptografia::class, 'strChaveCriptografiaCache')) {
            self::definirEstatico(MdPesqCriptografia::class, 'strChaveCriptografiaCache', null);
        }
    }

    protected function tearDown(): void
    {
        if (property_exists(MdPesqCriptografia::class, 'strChaveCriptografiaCache')) {
            self::definirEstatico(MdPesqCriptografia::class, 'strChaveCriptografiaCache', null);
        }
        parent::tearDown();
    }

    /**
     * @param list<array<string, mixed>> $arrLinhasParametro
     */
    #[DataProvider('cenariosCacheChave')]
    public function testChaveCriptografiaEConsultadaApenasUmaVezPorRequisicao(
        array $arrLinhasParametro,
        string $strTextoOriginal
    ): void {
        $this->objBanco->responder('/ FROM md_pesq_parametro\b/', $arrLinhasParametro);

        $strCriptografado1 = MdPesqCriptografia::criptografa($strTextoOriginal);
        $strCriptografado2 = MdPesqCriptografia::criptografa($strTextoOriginal . '&extra=1');
        $strDescriptografado = MdPesqCriptografia::descriptografa($strCriptografado1);

        self::assertSame($strTextoOriginal, $strDescriptografado);
        self::assertNotSame($strCriptografado1, $strCriptografado2);
        self::assertCount(1, $this->objBanco->arrConsultas);
    }

    /** @return iterable<string, array{list<array<string, mixed>>, string}> */
    public static function cenariosCacheChave(): iterable
    {
        yield 'chave configurada no banco' => [
            [['nome' => 'CHAVE_CRIPTOGRAFIA', 'valor' => 'chave_customizada_123']],
            'acao_externa=documento_exibir&id_documento=101',
        ];
        yield 'chave ausente usa valor padrao' => [
            [],
            'acao_externa=documento_exibir&id_documento=202',
        ];
    }
}
