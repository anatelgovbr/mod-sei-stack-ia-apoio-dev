<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/pesquisa/MdPesqPesquisaUtil.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetIntRelDestinatarioDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetIntRelDestinatarioBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntRelDestinatarioRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetIntAceiteDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetIntAceiteBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntAceiteRN.php';

#[CoversClass(MdPesqPesquisaUtil::class)]
final class MdPesqPesquisaUtilTest extends BaseTest
{
    /**
     * @param list<int> $arrIdsDocumentos
     * @param list<array<string, mixed>> $arrLinhasAtributo
     * @param array<string, string> $arrEsperado
     */
    #[DataProvider('cenariosDatasRecebimento')]
    public function testListarDatasRecebimentoDocumentos(
        array $arrIdsDocumentos,
        array $arrLinhasAtributo,
        array $arrEsperado,
        int $numConsultasEsperadas
    ): void {
        $this->objBanco->responder('/ FROM atributo_andamento\b/', $arrLinhasAtributo);

        $arrResultado = MdPesqPesquisaUtil::listarDatasRecebimentoDocumentos(1000, $arrIdsDocumentos);

        self::assertSame($arrEsperado, $arrResultado);
        self::assertCount($numConsultasEsperadas, $this->objBanco->arrConsultas);
    }

    /** @return iterable<string, array{list<int>, list<array<string, mixed>>, array<string, string>, int}> */
    public static function cenariosDatasRecebimento(): iterable
    {
        yield 'lista vazia nao consulta banco' => [[], [], [], 0];
        yield 'carrega datas em lote preservando primeiro registro por documento' => [
            [10, 20, 30],
            [
                ['idorigem' => '10', 'aberturaatividade' => '2026-03-05 14:22:01'],
                ['idorigem' => '10', 'aberturaatividade' => '2026-03-06 09:00:00'],
                ['idorigem' => '20', 'aberturaatividade' => '2026-03-07 11:15:30'],
            ],
            ['10' => '05/03/2026', '20' => '07/03/2026'],
            1,
        ];
    }

    /**
     * @param list<int> $arrIdsDocumentos
     * @param list<array<string, mixed>> $arrLinhasAssinatura
     * @param array<string, string> $arrEsperado
     */
    #[DataProvider('cenariosDatasPrimeiraAssinatura')]
    public function testListarDatasPrimeiraAssinaturaDocumentos(
        array $arrIdsDocumentos,
        array $arrLinhasAssinatura,
        array $arrEsperado,
        int $numConsultasEsperadas
    ): void {
        $this->objBanco->responder('/ FROM assinatura\b/', $arrLinhasAssinatura);

        $arrResultado = MdPesqPesquisaUtil::listarDatasPrimeiraAssinaturaDocumentos($arrIdsDocumentos);

        self::assertSame($arrEsperado, $arrResultado);
        self::assertCount($numConsultasEsperadas, $this->objBanco->arrConsultas);
    }

    /** @return iterable<string, array{list<int>, list<array<string, mixed>>, array<string, string>, int}> */
    public static function cenariosDatasPrimeiraAssinatura(): iterable
    {
        yield 'lista vazia nao consulta banco' => [[], [], [], 0];
        yield 'retorna data da primeira assinatura de cada documento em lote' => [
            [101, 102, 103],
            [
                ['iddocumento' => '101', 'aberturaatividade' => '2026-02-01 08:10:00'],
                ['iddocumento' => '101', 'aberturaatividade' => '2026-02-02 17:45:00'],
                ['iddocumento' => '102', 'aberturaatividade' => '2026-02-03 10:00:00'],
            ],
            ['101' => '01/02/2026', '102' => '03/02/2026'],
            1,
        ];
        yield 'assinatura sem data de abertura preserva data vazia' => [
            [104],
            [['iddocumento' => '104', 'aberturaatividade' => null]],
            ['104' => ''],
            1,
        ];
    }

    /**
     * @param list<int> $arrIdsProtocolos
     * @param list<array<string, mixed>> $arrLinhasProtocolo
     * @param list<array<string, mixed>> $arrLinhasHipotese
     * @param array<string, string> $arrEsperado
     */
    #[DataProvider('cenariosHipotesesLegais')]
    public function testListarHipotesesLegaisPorProtocolo(
        array $arrIdsProtocolos,
        array $arrLinhasProtocolo,
        array $arrLinhasHipotese,
        array $arrEsperado,
        int $numConsultasEsperadas
    ): void {
        $this->objBanco->responder('/ FROM protocolo\b/', $arrLinhasProtocolo);
        $this->objBanco->responder('/ FROM hipotese_legal\b/', $arrLinhasHipotese);

        $arrResultado = MdPesqPesquisaUtil::listarHipotesesLegaisPorProtocolo($arrIdsProtocolos);

        self::assertSame($arrEsperado, $arrResultado);
        self::assertCount($numConsultasEsperadas, $this->objBanco->arrConsultas);
    }

    /** @return iterable<string, array{list<int>, list<array<string, mixed>>, list<array<string, mixed>>, array<string, string>, int}> */
    public static function cenariosHipotesesLegais(): iterable
    {
        yield 'lista vazia nao consulta banco' => [[], [], [], [], 0];
        yield 'protocolos sem hipotese legal evitam segunda consulta' => [
            [501],
            [['idprotocolo' => '501', 'idhipoteselegal' => null]],
            [],
            [],
            1,
        ];
        yield 'carrega hipoteses legais de varios protocolos em duas consultas' => [
            [501, 502, 503],
            [
                ['idprotocolo' => '501', 'idhipoteselegal' => '7'],
                ['idprotocolo' => '502', 'idhipoteselegal' => '7'],
                ['idprotocolo' => '503', 'idhipoteselegal' => null],
            ],
            [
                ['idhipoteselegal' => '7', 'nome' => 'Informacao Pessoal', 'baselegal' => 'Art. 31 da Lei 12.527/2011'],
            ],
            [
                '501' => 'Informacao Pessoal (Art. 31 da Lei 12.527/2011)',
                '502' => 'Informacao Pessoal (Art. 31 da Lei 12.527/2011)',
            ],
            2,
        ];
    }

    /**
     * @param list<int> $arrIdsDocumentos
     * @param list<array<string, mixed>> $arrLinhasRelDest
     * @param list<array<string, mixed>> $arrLinhasAceite
     * @param array<string, bool> $arrEsperado
     */
    #[DataProvider('cenariosIntimacoesNaoCumpridas')]
    public function testListarDocumentosComIntimacaoNaoCumprida(
        array $arrIdsDocumentos,
        array $arrLinhasRelDest,
        array $arrLinhasAceite,
        array $arrEsperado,
        int $numConsultasEsperadas
    ): void {
        $this->objBanco->responder('/ FROM md_pet_int_rel_dest\b/', $arrLinhasRelDest);
        $this->objBanco->responder('/ FROM md_pet_int_aceite\b/', $arrLinhasAceite);

        $arrResultado = MdPesqPesquisaUtil::listarDocumentosComIntimacaoNaoCumprida($arrIdsDocumentos);

        self::assertSame($arrEsperado, $arrResultado);
        self::assertCount($numConsultasEsperadas, $this->objBanco->arrConsultas);
    }

    /** @return iterable<string, array{list<int>, list<array<string, mixed>>, list<array<string, mixed>>, array<string, bool>, int}> */
    public static function cenariosIntimacoesNaoCumpridas(): iterable
    {
        yield 'lista vazia nao consulta banco' => [[], [], [], [], 0];
        yield 'nenhum documento com intimacao evita consulta de aceite' => [[10, 20], [], [], [], 1];
        yield 'bloqueia apenas documentos com aceites menores que intimacoes' => [
            [10, 20, 30],
            [
                ['idprotocolo' => '10', 'idmdpetintreldestinatario' => '1'],
                ['idprotocolo' => '10', 'idmdpetintreldestinatario' => '2'],
                ['idprotocolo' => '20', 'idmdpetintreldestinatario' => '3'],
            ],
            [
                ['idmdpetintreldestinatario' => '1'],
                ['idmdpetintreldestinatario' => '3'],
            ],
            ['10' => true],
            2,
        ];
    }

    /**
     * @param list<int> $arrIdsAtividades
     * @param list<array<string, mixed>> $arrLinhasAtributo
     * @param list<array<string, mixed>> $arrLinhasDocumento
     * @param list<array<string, mixed>> $arrLinhasAssinatura
     * @param array<int, bool> $arrEsperado
     */
    #[DataProvider('cenariosAtividadesDocumentoNaoAssinado')]
    public function testListarAtividadesComDocumentoNaoAssinado(
        array $arrIdsAtividades,
        array $arrLinhasAtributo,
        array $arrLinhasDocumento,
        array $arrLinhasAssinatura,
        array $arrEsperado,
        int $numConsultasEsperadas
    ): void {
        $this->objBanco->responder('/ FROM atributo_andamento\b/', $arrLinhasAtributo);
        $this->objBanco->responder('/ FROM documento\b/', $arrLinhasDocumento);
        $this->objBanco->responder('/ FROM assinatura\b/', $arrLinhasAssinatura);

        $arrResultado = MdPesqPesquisaUtil::listarAtividadesComDocumentoNaoAssinado($arrIdsAtividades);

        self::assertSame($arrEsperado, $arrResultado);
        self::assertCount($numConsultasEsperadas, $this->objBanco->arrConsultas);
    }

    /** @return iterable<string, array{list<int>, list<array<string, mixed>>, list<array<string, mixed>>, list<array<string, mixed>>, array<int, bool>, int}> */
    public static function cenariosAtividadesDocumentoNaoAssinado(): iterable
    {
        yield 'lista vazia nao consulta banco' => [[], [], [], [], [], 0];
        yield 'atividades sem atributo DOCUMENTO evitam consultas extras' => [[1, 2], [], [], [], [], 1];
        yield 'ignora apenas atividades de documentos gerados sem assinatura' => [
            [1, 2, 3, 4],
            [
                ['idatividade' => '1', 'idorigem' => '100'],
                ['idatividade' => '2', 'idorigem' => '200'],
                ['idatividade' => '3', 'idorigem' => '300'],
            ],
            [
                ['iddocumento' => '100', 'staprotocoloprotocolo' => ProtocoloRN::$TP_DOCUMENTO_GERADO],
                ['iddocumento' => '200', 'staprotocoloprotocolo' => ProtocoloRN::$TP_DOCUMENTO_GERADO],
                ['iddocumento' => '300', 'staprotocoloprotocolo' => ProtocoloRN::$TP_DOCUMENTO_RECEBIDO],
            ],
            [
                ['iddocumento' => '200'],
            ],
            [1 => true],
            3,
        ];
        yield 'id de origem com espaco ou zero a esquerda casa com o documento' => [
            [5, 6],
            [
                ['idatividade' => '5', 'idorigem' => ' 0500'],
                ['idatividade' => '6', 'idorigem' => 'abc'],
            ],
            [
                ['iddocumento' => '500', 'staprotocoloprotocolo' => ProtocoloRN::$TP_DOCUMENTO_GERADO],
            ],
            [],
            [5 => true],
            3,
        ];
    }
}
