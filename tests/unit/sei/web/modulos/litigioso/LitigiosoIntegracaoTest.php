<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo não está na ConfiguracaoSEI dos testes: o diretório entra no autoload da InfraPHP só aqui.
infraAdicionarPath('/opt/sei/web/modulos/litigioso');

/**
 * Bloqueios que o Litigioso impõe a operações do SEI pelos eventos do integrador: excluir ou cancelar
 * documento ligado a uma situação do controle e desativar unidade usada em um tipo de controle.
 * O banco e a sessão são test doubles.
 */
#[CoversClass(LitigiosoIntegracao::class)]
final class LitigiosoIntegracaoTest extends BaseTest
{
    public function testControladoresIgnoramAcaoDeOutroModulo(): void
    {
        // Arrange
        $objIntegracao = new LitigiosoIntegracao();

        // Act
        $bolControlador = $objIntegracao->processarControlador('procedimento_trabalhar');
        $strAjax = $objIntegracao->processarControladorAjax('protocolo_pesquisar');

        // Assert
        self::assertFalse($bolControlador);
        self::assertNull($strAjax);
    }

    /** O texto antes da lista tem "?" no lugar de acentos no módulo; o teste confere a operação e a lista. */
    #[DataProvider('operacoesComSituacao')]
    public function testRecusaDocumentoLigadoAUmaSituacao(string $strMetodo, string $strOperacao, string $strFimEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_lit_processo_situacao\b/', [
            self::montarLinha(MdLitProcessoSituacaoDTO::class, ['IdMdLitProcessoSituacao' => 1, 'NomeFase' => 'Instrução', 'NomeSituacao' => 'Em análise', 'SinAtivo' => 'S']),
            self::montarLinha(MdLitProcessoSituacaoDTO::class, ['IdMdLitProcessoSituacao' => 2, 'NomeFase' => 'Decisão', 'NomeSituacao' => 'Multa aplicada', 'SinAtivo' => 'N']),
        ]);

        // Act
        $objExcecao = self::capturarInfraException(fn() => (new LitigiosoIntegracao())->$strMetodo(self::criarDocumento()));

        // Assert
        $arrValidacoes = self::listarValidacoes($objExcecao);
        self::assertCount(1, $arrValidacoes);
        self::assertStringContainsString('permitido ' . $strOperacao . ' este documento', $arrValidacoes[0]);
        self::assertStringEndsWith($strFimEsperado, $arrValidacoes[0]);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function operacoesComSituacao(): iterable
    {
        yield 'exclusão marca a situação do histórico oculto' => [
            'excluirDocumento', 'Excluir', '\n \n- Instrução/Em análise\n- Decisão/Multa aplicada (histórico oculto)\n',
        ];
        yield 'cancelamento lista as situações sem marcar o histórico' => [
            'cancelarDocumento', 'Cancelar', '\n \n- Instrução/Em análise\n- Decisão/Multa aplicada\n',
        ];
    }

    #[DataProvider('operacoesDeDocumento')]
    public function testAceitaDocumentoSemSituacao(string $strMetodo): void
    {
        // Arrange
        $objDocumentoAPI = self::criarDocumento();

        // Act
        $varRetorno = (new LitigiosoIntegracao())->$strMetodo($objDocumentoAPI);

        // Assert
        self::assertNull($varRetorno);
        self::assertNotSame([], preg_grep('/FROM md_lit_processo_situacao\b/', $this->listarConsultas()));
    }

    #[DataProvider('operacoesDeDocumento')]
    public function testSemPermissaoDeConsultarSituacaoNaoVerificaODocumento(string $strMetodo): void
    {
        // Arrange
        $this->objSessao->negarPermissao('md_lit_processo_situacao_consultar');
        $this->objBanco->responder('/FROM md_lit_processo_situacao\b/', [
            self::montarLinha(MdLitProcessoSituacaoDTO::class, ['IdMdLitProcessoSituacao' => 1, 'NomeFase' => 'Instrução', 'NomeSituacao' => 'Em análise', 'SinAtivo' => 'S']),
        ]);

        // Act
        $varRetorno = (new LitigiosoIntegracao())->$strMetodo(self::criarDocumento());

        // Assert
        self::assertNull($varRetorno);
        self::assertSame([], preg_grep('/FROM md_lit_processo_situacao\b/', $this->listarConsultas()));
    }

    /** @return iterable<string, array{string}> */
    public static function operacoesDeDocumento(): iterable
    {
        yield 'exclusão' => ['excluirDocumento'];
        yield 'cancelamento' => ['cancelarDocumento'];
    }

    /** O texto antes da sigla tem "?" no lugar de acento no módulo; o teste confere a sigla do tipo de controle. */
    #[DataProvider('unidadesEmUso')]
    public function testRecusaDesativarUnidadeUsadaEmTipoDeControle(string $strSigla): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_lit_rel_tp_controle_unid\b/', [
            self::montarLinha(MdLitRelTipoControleUnidadeDTO::class, ['IdUnidade' => 110000001, 'SiglaTipoControleLitigioso' => $strSigla]),
        ]);

        // Act
        $objExcecao = self::capturarInfraException(fn() => (new LitigiosoIntegracao())->desativarUnidade([self::criarUnidade()]));

        // Assert
        $arrValidacoes = self::listarValidacoes($objExcecao);
        self::assertCount(1, $arrValidacoes);
        self::assertStringEndsWith('utilizada no Tipo de Controle Litigioso: ' . $strSigla, $arrValidacoes[0]);
    }

    /** @return iterable<string, array{string}> */
    public static function unidadesEmUso(): iterable
    {
        yield 'unidade usada no tipo de controle FIGF' => ['FIGF'];
    }

    #[DataProvider('unidadesLivres')]
    public function testAceitaDesativarUnidadeForaDosTiposDeControle(int $numIdUnidade): void
    {
        // Arrange
        $arrUnidades = [self::criarUnidade($numIdUnidade)];

        // Act
        $arrRetorno = (new LitigiosoIntegracao())->desativarUnidade($arrUnidades);

        // Assert
        self::assertSame($arrUnidades, $arrRetorno);
    }

    /** @return iterable<string, array{int}> */
    public static function unidadesLivres(): iterable
    {
        yield 'unidade sem tipo de controle' => [110000002];
    }

    private static function criarDocumento(): DocumentoAPI
    {
        $objDocumentoAPI = new DocumentoAPI();
        $objDocumentoAPI->setIdDocumento(500);
        return $objDocumentoAPI;
    }

    private static function criarUnidade(int $numIdUnidade = 110000001): UnidadeAPI
    {
        $objUnidadeAPI = new UnidadeAPI();
        $objUnidadeAPI->setIdUnidade($numIdUnidade);
        return $objUnidadeAPI;
    }
}
