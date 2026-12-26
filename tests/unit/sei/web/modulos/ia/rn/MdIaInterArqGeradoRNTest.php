<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/ia/dto/MdIaInterArqGeradoDTO.php';
require_once '/opt/sei/web/modulos/ia/bd/MdIaInterArqGeradoBD.php';
require_once '/opt/sei/web/modulos/ia/rn/MdIaInterArqGeradoRN.php';

#[CoversClass(MdIaInterArqGeradoRN::class)]
final class MdIaInterArqGeradoRNTest extends BaseTest
{
    /** @param array<int, mixed> $arrEntrada */
    #[DataProvider('arquivosGeradosEntrada')]
    public function testNormalizarArquivosGeradosFiltraItensInvalidosEPreservaMetadados(array $arrEntrada, int $numQtdEsperada, ?string $strShaEsperado): void
    {
        $arrResultado = MdIaInterArqGeradoRN::normalizarArquivosGerados($arrEntrada);

        self::assertCount($numQtdEsperada, $arrResultado);
        if ($numQtdEsperada > 0) {
            self::assertSame($strShaEsperado, $arrResultado[0]['sha256']);
        }
    }

    /** @return iterable<string, array{array<int, mixed>, int, ?string}> */
    public static function arquivosGeradosEntrada(): iterable
    {
        $strSha = '2e5138b9f4fc7398e018e12dad4a2ece8662caedc16c6a15844dd61cf47b403e';
        yield 'arquivo valido' => [[
            ['id' => '592671b0-1bc8-462a-95e4-b7980b255bc8', 'nome' => 'Painel.html', 'mime' => 'text/html', 'tamanho_bytes' => 112122, 'sha256' => $strSha],
        ], 1, $strSha];
        yield 'id com path traversal e rejeitado' => [[
            ['id' => '../segredo', 'nome' => 'Painel.html'],
        ], 0, null];
        yield 'sem nome e rejeitado' => [[
            ['id' => 'abc-123', 'nome' => ''],
        ], 0, null];
        yield 'sha256 invalido e descartado' => [[
            ['id' => 'abc-123', 'nome' => 'Painel.html', 'sha256' => 'invalido'],
        ], 1, ''];
    }

    #[DataProvider('cenariosExpiracao60Minutos')]
    public function testFormatarParaExibicaoCalculaExpiracao60MinutosEConverteNomeParaUtf8(string $strNomeLatin1, string $strSinBaixado, string $strDthGeracao, int $numAgora, bool $bolExpiradoEsperado, bool $bolBaixadoEsperado): void
    {
        $objDTO = new MdIaInterArqGeradoDTO();
        $objDTO->setStrIdArquivoServidor('arq-1');
        $objDTO->setStrNomeArquivo($strNomeLatin1);
        $objDTO->setStrMimeType('application/pdf');
        $objDTO->setDblTamanhoBytes(4096);
        $objDTO->setStrSha256(null);
        $objDTO->setStrSinBaixado($strSinBaixado);
        $objDTO->setDthGeracao($strDthGeracao);

        $arrItem = MdIaInterArqGeradoRN::formatarParaExibicao($objDTO, $numAgora);

        self::assertSame($bolExpiradoEsperado, $arrItem['expirado']);
        self::assertSame($bolBaixadoEsperado, $arrItem['baixado']);
        self::assertTrue(mb_check_encoding($arrItem['nome'], 'UTF-8'));
    }

    /** @return iterable<string, array{string, string, string, int, bool, bool}> */
    public static function cenariosExpiracao60Minutos(): iterable
    {
        $dt = DateTimeImmutable::createFromFormat('d/m/Y H:i:s', '16/12/2026 10:00:00');
        $ts = $dt->getTimestamp();
        yield 'dentro dos 60 minutos sem download' => ['Nota técnica.pdf', 'N', '16/12/2026 10:00:00', $ts + 1800, false, false];
        yield 'dentro dos 60 minutos ja baixado' => ['Nota técnica.pdf', 'S', '16/12/2026 10:00:00', $ts + 3599, false, true];
        yield 'expirado apos 60 minutos sem download' => ['Painel.html', 'N', '16/12/2026 10:00:00', $ts + 3600, true, false];
        yield 'expirado apos 60 minutos ja baixado' => ['Painel.html', 'S', '16/12/2026 10:00:00', $ts + 7200, true, true];
    }

    /**
     * @param int[] $arrIds
     * @param array<int, array<string, mixed>> $arrLinhasBanco
     */
    #[DataProvider('cenariosListagemEmLote')]
    public function testListarArquivosGeradosPorInteracoesAgrupaPorInteracaoEmUmaUnicaConsulta(array $arrIds, array $arrLinhasBanco, int $numTotalGruposEsperado): void
    {
        $this->objBanco->responder('/FROM md_ia_inter_arq_gerado\b/', $arrLinhasBanco);
        $objRN = new MdIaInterArqGeradoRN();

        $arrResultado = $objRN->listarArquivosGeradosPorInteracoes($arrIds);

        self::assertCount($numTotalGruposEsperado, $arrResultado);
    }

    /** @return iterable<string, array{int[], array<int, array<string, mixed>>, int}> */
    public static function cenariosListagemEmLote(): iterable
    {
        yield 'lista vazia nao consulta banco' => [[], [], 0];
        yield 'duas interacoes agrupadas em lote' => [
            [10, 20],
            [
                ['idmdiainterarqgerado' => '1', 'idmdiainteracaochat' => '10', 'idarquivoservidor' => 'a1', 'nomearquivo' => 'a.html', 'mimetype' => 'text/html', 'tamanhobytes' => '100', 'sha256' => '', 'sinbaixado' => 'N', 'dthgeracao' => '16/12/2026 10:00:00'],
                ['idmdiainterarqgerado' => '2', 'idmdiainteracaochat' => '20', 'idarquivoservidor' => 'a2', 'nomearquivo' => 'b.pdf', 'mimetype' => 'application/pdf', 'tamanhobytes' => '200', 'sha256' => '', 'sinbaixado' => 'S', 'dthgeracao' => '16/12/2026 10:00:00'],
            ],
            2,
        ];
    }

    #[DataProvider('leiturasDeArquivosGerados')]
    public function testLeituraExigeSomenteAPermissaoDoAssistente(string $strOperacao, ?string $strRecursoNegado, bool $bolRecusaEsperada): void
    {
        if ($strRecursoNegado !== null) {
            $this->objSessao->negarPermissao($strRecursoNegado);
        }
        $objDTO = new MdIaInterArqGeradoDTO();
        $objDTO->setNumIdMdIaInteracaoChat(10);
        $objDTO->retNumIdMdIaInterArqGerado();

        $strErro = '';
        try {
            (new MdIaInterArqGeradoRN())->$strOperacao($objDTO);
        } catch (InfraException $e) {
            $strErro = $e->__toString();
        }

        self::assertSame($bolRecusaEsperada, str_contains($strErro, 'Acesso negado a este recurso (md_ia_adm_config_assist_ia_consultar)'));
        self::assertCount($bolRecusaEsperada ? 0 : 1, $this->objBanco->arrConsultas);
        self::assertSame(['md_ia_adm_config_assist_ia_consultar'], $this->objSessao->arrRecursosValidados);
    }

    /** @return iterable<string, array{string, ?string, bool}> */
    public static function leiturasDeArquivosGerados(): iterable
    {
        foreach (['consultar', 'listar', 'contar'] as $strOperacao) {
            yield $strOperacao . ' com a permissao' => [$strOperacao, null, false];
            yield $strOperacao . ' sem a permissao' => [$strOperacao, 'md_ia_adm_config_assist_ia_consultar', true];
        }
    }
}
