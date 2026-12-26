<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo não está na ConfiguracaoSEI dos testes: o diretório entra no autoload da InfraPHP só aqui.
infraAdicionarPath('/opt/sei/web/modulos/litigioso');

/**
 * Lançamento que recebe a Data da Intimação da Decisão de Aplicação da Multa quando a tela inclui uma situação de
 * Intimação: o lançamento inicial mais recente do processo, se ainda estiver sem a data. Cada decisão com multa gera um
 * lançamento (principal ou majorado), e a intimação dessa decisão preenche a data dele. O banco e a sessão são test
 * doubles.
 */
#[CoversClass(MdLitProcessoSituacaoINT::class)]
final class MdLitProcessoSituacaoINTTest extends BaseTest
{
    /**
     * @param list<array<string, mixed>> $arrLancamentos lançamento devolvido pela consulta
     */
    #[DataProvider('lancamentosMaisRecentes')]
    public function testRecuperarLancamentoSemDataIntimacaoDevolveOLancamentoMaisRecenteSemData(array $arrLancamentos, string $strXmlEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_lit_lancamento\b/', array_map(fn(array $arrValores) => self::montarLinha(MdLitLancamentoDTO::class, $arrValores), $arrLancamentos));

        // Act
        $strXml = MdLitProcessoSituacaoINT::recuperarLancamentoSemDataIntimacao(900);

        // Assert
        self::assertSame($strXmlEsperado, $strXml);
    }

    /** @return iterable<string, array{list<array<string, mixed>>, string}> */
    public static function lancamentosMaisRecentes(): iterable
    {
        yield 'majorado mais recente sem data de intimação' => [[['IdMdLitLancamento' => 7402, 'Intimacao' => null]], "<idLancamento>7402</idLancamento>\n"];
        yield 'lançamento mais recente já com data de intimação' => [[['IdMdLitLancamento' => 7402, 'Intimacao' => '05/11/2026']], ''];
        yield 'processo sem lançamento' => [[], ''];
    }

    /**
     * @param string $strPadraoSql expressão regular que a consulta do lançamento deve atender
     */
    #[DataProvider('criteriosDaConsulta')]
    public function testRecuperarLancamentoSemDataIntimacaoConsultaOLancamentoInicialMaisRecente(string $strPadraoSql): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_lit_lancamento\b/', []);

        // Act
        MdLitProcessoSituacaoINT::recuperarLancamentoSemDataIntimacao(900);

        // Assert
        self::assertMatchesRegularExpression($strPadraoSql, end($this->objBanco->arrConsultas)['sql']);
    }

    /** @return iterable<string, array{string}> */
    public static function criteriosDaConsulta(): iterable
    {
        yield 'o lançamento mais recente, e não o primeiro' => ['/ORDER BY\s+\S*id_md_lit_lancamento DESC/i'];
        yield 'só lançamento inicial, sem boleto secundário de fracionamento' => ['/id_md_lit_lancamento_inicial IS NULL/i'];
    }
}
