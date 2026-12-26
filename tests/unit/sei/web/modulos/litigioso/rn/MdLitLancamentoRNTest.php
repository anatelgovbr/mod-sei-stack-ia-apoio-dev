<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo não está na ConfiguracaoSEI dos testes: o diretório entra no autoload da InfraPHP só aqui.
infraAdicionarPath('/opt/sei/web/modulos/litigioso');

/**
 * Datas do lançamento majorado criado pelas decisões alteradas: o majorado nasce da nova decisão, com a data e a
 * situação dela, e fica sem intimação, decurso do prazo para recurso e recurso até a intimação dessa decisão ser
 * cadastrada. O banco e a sessão são test doubles.
 */
#[CoversClass(MdLitLancamentoRN::class)]
final class MdLitLancamentoRNTest extends BaseTest
{
    /**
     * @param array<string, mixed>|null $arrSituacaoDecisao nova situação decisória (id e data)
     * @param array<string, mixed> $arrEsperado
     */
    #[DataProvider('situacoesDecisorias')]
    public function testPrepararDatasLancamentoMajoradoUsaANovaDecisaoEEsvaziaAIntimacao(?array $arrSituacaoDecisao, array $arrEsperado): void
    {
        // Arrange
        $objLancamentoDTO = new MdLitLancamentoDTO();
        $objLancamentoDTO->setDtaDecisao('20/01/2022');
        $objLancamentoDTO->setNumIdSituacaoDecisao(114552);
        $objLancamentoDTO->setDtaIntimacao('09/02/2022');
        $objLancamentoDTO->setNumIdSituacaoIntimacao(115415);
        $objLancamentoDTO->setDtaDecursoPrazoRecurso('19/02/2022');
        $objLancamentoDTO->setDtaApresentacaoRecurso('21/02/2022');
        $objLancamentoDTO->setNumIdSituacaoRecurso(116161);
        $objSituacaoDecisaoDTO = null;
        if ($arrSituacaoDecisao !== null) {
            $objSituacaoDecisaoDTO = new MdLitProcessoSituacaoDTO();
            $objSituacaoDecisaoDTO->setNumIdMdLitProcessoSituacao($arrSituacaoDecisao['id']);
            $objSituacaoDecisaoDTO->setDtaData($arrSituacaoDecisao['data']);
        }
        $objMetodo = new ReflectionMethod(MdLitLancamentoRN::class, 'prepararDatasLancamentoMajorado');

        // Act
        $objMetodo->invoke(new MdLitLancamentoRN(), $objLancamentoDTO, $objSituacaoDecisaoDTO);

        // Assert
        self::assertSame($arrEsperado, [
            'decisao' => $objLancamentoDTO->getDtaDecisao(),
            'situacao_decisao' => $objLancamentoDTO->getNumIdSituacaoDecisao(),
            'intimacao' => $objLancamentoDTO->getDtaIntimacao(),
            'situacao_intimacao' => $objLancamentoDTO->getNumIdSituacaoIntimacao(),
            'decurso_prazo_recurso' => $objLancamentoDTO->getDtaDecursoPrazoRecurso(),
            'apresentacao_recurso' => $objLancamentoDTO->getDtaApresentacaoRecurso(),
            'situacao_recurso' => $objLancamentoDTO->getNumIdSituacaoRecurso(),
        ]);
    }

    /** @return iterable<string, array{array<string, mixed>|null, array<string, mixed>}> */
    public static function situacoesDecisorias(): iterable
    {
        $arrSemIntimacaoNemRecurso = ['intimacao' => null, 'situacao_intimacao' => null, 'decurso_prazo_recurso' => null, 'apresentacao_recurso' => null, 'situacao_recurso' => null];
        yield 'majorado da nova decisão' => [
            ['id' => 196888, 'data' => '16/10/2026'],
            ['decisao' => '16/10/2026', 'situacao_decisao' => 196888] + $arrSemIntimacaoNemRecurso,
        ];
        yield 'sem situação decisória gravada mantém a decisão de origem' => [
            null,
            ['decisao' => '20/01/2022', 'situacao_decisao' => 114552] + $arrSemIntimacaoNemRecurso,
        ];
    }

    /**
     * @param string $strPadraoSql expressão regular que a consulta da situação deve atender
     */
    #[DataProvider('criteriosDaSituacaoDecisoria')]
    public function testConsultarUltimaSituacaoDecisoriaBuscaADecisoriaMaisRecente(string $strPadraoSql): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_lit_processo_situacao\b/', []);
        $objMetodo = new ReflectionMethod(MdLitLancamentoRN::class, 'consultarUltimaSituacaoDecisoria');

        // Act
        $objMetodo->invoke(new MdLitLancamentoRN(), 900);

        // Assert
        self::assertMatchesRegularExpression($strPadraoSql, end($this->objBanco->arrConsultas)['sql']);
    }

    /** @return iterable<string, array{string}> */
    public static function criteriosDaSituacaoDecisoria(): iterable
    {
        yield 'só situação decisória' => ['/sin_decisoria\s*=\s*\?/i'];
        yield 'a mais recente' => ['/ORDER BY\s+\S*id_md_lit_processo_situacao DESC/i'];
    }
}
