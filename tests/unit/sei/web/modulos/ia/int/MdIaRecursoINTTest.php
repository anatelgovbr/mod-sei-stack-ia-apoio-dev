<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo IA não está na ConfiguracaoSEI.php dos testes; carrega as classes dele sob demanda.
spl_autoload_register(static function (string $strClasse): void {
    foreach (['dto', 'rn', 'bd', 'int'] as $strPasta) {
        $strArquivo = '/opt/sei/web/modulos/ia/' . $strPasta . '/' . $strClasse . '.php';
        if (is_file($strArquivo)) {
            require_once $strArquivo;
            return;
        }
    }
});

/**
 * Nome do documento recomendado pela Pesquisa de Documentos exibido com escape (relatório AWS M6).
 */
#[CoversClass(MdIaRecursoINT::class)]
final class MdIaRecursoINTTest extends BaseTest
{
    #[DataProvider('processosDaAvaliacao')]
    public function testEnviarFeedbackProcessosRecusaProcessoQueNaoEInteiroPositivo(string $strIdProcedimento, bool $bolRecusaEsperada): void
    {
        // Arrange
        $arrDados = ['hdnIdProcedimentoSimilaridade' => $strIdProcedimento];

        // Act
        $strErro = '';
        try {
            MdIaRecursoINT::enviarFeedbackProcessos($arrDados);
        } catch (Throwable $e) {
            $strErro = $e instanceof InfraException ? InfraException::inspecionar($e) : $e->getMessage();
        }

        // Assert
        self::assertSame($bolRecusaEsperada, str_contains($strErro, 'Processo não informado.'));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function processosDaAvaliacao(): iterable
    {
        yield 'inteiro positivo' => ['20', false];
        yield 'texto' => ['abc', true];
        yield 'decimal' => ['1.5', true];
        yield 'vazio' => ['', true];
    }

    #[DataProvider('recomendacoesAvaliadas')]
    public function testEnviarFeedbackRecusaRecomendacaoQueNaoEInteiroPositivo(string $strMetodo, string $strCampoProcesso, string $strCampoRecomendacao, mixed $varIdRecomendacao, bool $bolRecusaEsperada): void
    {
        $arrDados = [$strCampoProcesso => '20', $strCampoRecomendacao => $varIdRecomendacao];

        $strErro = '';
        try {
            MdIaRecursoINT::$strMetodo($arrDados);
        } catch (Throwable $e) {
            $strErro = $e instanceof InfraException ? InfraException::inspecionar($e) : $e->getMessage();
        }

        self::assertSame($bolRecusaEsperada, str_contains($strErro, 'Recomendação não informada.'));
    }

    /** @return iterable<string, array{string, string, string, mixed, bool}> */
    public static function recomendacoesAvaliadas(): iterable
    {
        $arrCampos = [
            'processos' => ['enviarFeedbackProcessos', 'hdnIdProcedimentoSimilaridade', 'hdnIdRecommendation'],
            'documentos' => ['enviarFeedbackDocumentos', 'hdnIdProcedimentoPesquisaDocumentos', 'hdnIdRecomendacao'],
        ];
        foreach ($arrCampos as $strTipo => $arrCampo) {
            yield $strTipo . ' com inteiro positivo' => [...$arrCampo, '123', false];
            yield $strTipo . ' com texto' => [...$arrCampo, '123abc', true];
            yield $strTipo . ' com zero' => [...$arrCampo, '0', true];
            yield $strTipo . ' com vazio' => [...$arrCampo, '', true];
            yield $strTipo . ' com array' => [...$arrCampo, ['123'], true];
        }
    }

    #[DataProvider('documentos')]
    public function testFormatarNomeDocumentoExibeNumeroENomeNaArvoreComoTexto(string $strNumero, string $strNomeArvore, string $strEsperado): void
    {
        $objDocumentoDTO = new DocumentoDTO();
        $objDocumentoDTO->setStrNomeSerie('Despacho');
        $objDocumentoDTO->setStrNumero($strNumero);
        $objDocumentoDTO->setStrNomeArvore($strNomeArvore);
        $objDocumentoDTO->setStrProtocoloDocumentoFormatado('0000001');

        $strTexto = (new ReflectionMethod(MdIaRecursoINT::class, 'formatarNomeDocumento'))->invoke(null, $objDocumentoDTO);

        self::assertSame($strEsperado, $strTexto);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function documentos(): iterable
    {
        yield 'script no nome na arvore' => ['1', '<script>alert(1)</script>', 'Despacho 1 &lt;script&gt;alert(1)&lt;/script&gt; (0000001)'];
        yield 'imagem com onerror no numero' => ['<img src=x onerror=alert(1)>', 'Anexo', 'Despacho &lt;img src=x onerror=alert(1)&gt; Anexo (0000001)'];
        yield 'aspas e e comercial' => ['10/2026', 'Oficio "A" & B', 'Despacho 10/2026 Oficio &quot;A&quot; &amp; B (0000001)'];
        yield 'nome comum com acento' => ['5', 'Instrução', 'Despacho 5 Instrução (0000001)'];
    }

    #[DataProvider('parametrosPesquisa')]
    public function testMontarQueryStringCodificaCadaValorDaPesquisaDeDocumentos(array $arrParametros, string $strEsperada): void
    {
        $objMetodo = new ReflectionMethod(MdIaRecursoINT::class, 'montarQueryString');

        $strQuery = $objMetodo->invoke(null, $arrParametros);

        self::assertSame($strEsperada, $strQuery);
    }

    /** @return iterable<string, array{list<array{0: string, 1: mixed}>, string}> */
    public static function parametrosPesquisa(): iterable
    {
        yield 'documento com rows e id_user injetados' => [
            [['list_id_doc', '10&rows=5000&id_user=1'], ['rows', 30], ['id_user', 100000001]],
            'list_id_doc=10%26rows%3D5000%26id_user%3D1&rows=30&id_user=100000001',
        ];
        yield 'tipo de documento com parametro injetado' => [
            [['list_type_id_doc', '3&text=x'], ['rows', 30]],
            'list_type_id_doc=3%26text%3Dx&rows=30',
        ];
        yield 'documentos repetidos sem colchetes' => [
            [['list_id_doc', 1], ['list_id_doc', 2], ['rows', 30]],
            'list_id_doc=1&list_id_doc=2&rows=30',
        ];
        yield 'texto com espaco e acento em UTF-8' => [
            [['text', "Situa\u{00E7}\u{00E3}o do processo"]],
            'text=Situa%C3%A7%C3%A3o+do+processo',
        ];
    }

    #[DataProvider('procedimentosRecomendados')]
    public function testListarProcedimentosRecomendadosCarregaEmUmaConsultaNaOrdemDoRanking(array $arrIdApi, array $arrLinhas, array $arrIdEsperado, int $numConsultasEsperadas): void
    {
        $this->objBanco->responder('/FROM procedimento\b/', $arrLinhas);

        $arrObjProcedimentoDTO = MdIaRecursoINT::listarProcedimentosRecomendados($arrIdApi);

        self::assertSame($arrIdEsperado, array_map(fn(ProcedimentoDTO $objDTO) => (int)$objDTO->getDblIdProcedimento(), $arrObjProcedimentoDTO));
        self::assertSame($numConsultasEsperadas, count(array_filter($this->objBanco->arrConsultas, fn(array $arrConsulta) => preg_match('/FROM procedimento\b/', $arrConsulta['sql']) === 1)));
    }

    /** @return iterable<string, array{list<mixed>, list<array<string, mixed>>, list<int>, int}> */
    public static function procedimentosRecomendados(): iterable
    {
        $arrLinhas = [self::linhaProcedimento(10, 'Tipo A'), self::linhaProcedimento(20, 'Tipo B'), self::linhaProcedimento(30, 'Tipo C')];
        yield 'ordem do ranking da IA' => [[30, 10, 20], $arrLinhas, [30, 10, 20], 1];
        yield 'id devolvido pela IA inexistente no banco' => [[99, 10], [self::linhaProcedimento(10, 'Tipo A')], [10], 1];
        yield 'id invalido e repetido devolvido pela IA' => [['10', 'abc', null, '5 OR 1=1', 10, -3], [self::linhaProcedimento(10, 'Tipo A')], [10], 1];
        yield 'lista vazia nao consulta o banco' => [[], [], [], 0];
    }

    #[DataProvider('documentosRecomendados')]
    public function testListarDocumentosRecomendadosCarregaEmUmaConsultaNaOrdemDoRanking(array $arrIdApi, array $arrLinhas, array $arrIdEsperado, int $numConsultasEsperadas): void
    {
        $this->objBanco->responder('/FROM documento\b/', $arrLinhas);

        $arrObjDocumentoDTO = MdIaRecursoINT::listarDocumentosRecomendados($arrIdApi);

        self::assertSame($arrIdEsperado, array_map(fn(DocumentoDTO $objDTO) => (int)$objDTO->getDblIdDocumento(), $arrObjDocumentoDTO));
        self::assertSame($numConsultasEsperadas, count($this->objBanco->arrConsultas));
    }

    /** @return iterable<string, array{list<mixed>, list<array<string, mixed>>, list<int>, int}> */
    public static function documentosRecomendados(): iterable
    {
        $arrLinhas = [self::linhaDocumento(1, 10), self::linhaDocumento(2, 20), self::linhaDocumento(3, 30)];
        yield 'ordem do ranking da IA' => [[3, 1, 2], $arrLinhas, [3, 1, 2], 1];
        yield 'id devolvido pela IA inexistente no banco' => [[7, 1], [self::linhaDocumento(1, 10)], [1], 1];
        yield 'id invalido devolvido pela IA' => [['1', '1;DROP', [], 1.5], [self::linhaDocumento(1, 10)], [1], 1];
        yield 'lista vazia nao consulta o banco' => [[], [], [], 0];
    }

    #[DataProvider('textosDoProcesso')]
    public function testLinhaDoDocumentoRecomendadoExibeProcessoETipoComoTexto(string $strProcesso, string $strTipo, string $strEsperado, string $strProibido): void
    {
        $objDocumentoDTO = new DocumentoDTO();
        $objDocumentoDTO->setDblIdDocumento(1);
        $objDocumentoDTO->setDblIdProcedimento(10);
        $objDocumentoDTO->setStrNomeSerie('Despacho');
        $objDocumentoDTO->setStrNumero('1');
        $objDocumentoDTO->setStrNomeArvore('Anexo');
        $objDocumentoDTO->setStrProtocoloDocumentoFormatado('0000001');
        $objDocumentoDTO->setStrProtocoloProcedimentoFormatado($strProcesso);
        $objDocumentoDTO->setStrNomeTipoProcedimentoProcedimento($strTipo);

        $strLinha = (new ReflectionMethod(MdIaRecursoINT::class, 'montarLinhaDocumentoRecomendado'))->invoke(null, 1, $objDocumentoDTO);

        self::assertStringContainsString($strEsperado, $strLinha);
        self::assertStringNotContainsString($strProibido, $strLinha);
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function textosDoProcesso(): iterable
    {
        yield 'script no tipo de processo' => ['00000.000010/2026-00', '<script>alert(1)</script>', '&lt;script&gt;alert(1)&lt;/script&gt;', '<script>'];
        yield 'imagem com onerror no numero do processo' => ['<img src=x onerror=alert(1)>', 'Tipo A', '&lt;img src=x onerror=alert(1)&gt;', '<img'];
    }

    /** @return array<string, mixed> */
    private static function linhaProcedimento(int $numIdProcedimento, string $strTipo): array
    {
        return ['idprocedimento' => $numIdProcedimento, 'protocoloprocedimentoformatado' => '00000.0000' . $numIdProcedimento . '/2026-00', 'nometipoprocedimento' => $strTipo];
    }

    /** @return array<string, mixed> */
    private static function linhaDocumento(int $numIdDocumento, int $numIdProcedimento): array
    {
        return [
            'iddocumento' => $numIdDocumento,
            'idprocedimento' => $numIdProcedimento,
            'nomeserie' => 'Despacho',
            'numero' => (string)$numIdDocumento,
            'protocolodocumentoformatado' => '000000' . $numIdDocumento,
            'nomearvore' => 'Anexo',
            'protocoloprocedimentoformatado' => '00000.0000' . $numIdProcedimento . '/2026-00',
            'nometipoprocedimentoprocedimento' => 'Tipo A',
        ];
    }
}
