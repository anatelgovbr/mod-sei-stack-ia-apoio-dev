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
 * Inclusão de arquivo avulso: o nome original entra no texto de pesquisa da interação na mesma transação.
 * O banco e a sessão são test doubles.
 */
#[CoversClass(MdIaInteracaoArqAvulsoRN::class)]
final class MdIaInteracaoArqAvulsoRNTest extends BaseTest
{
    private const ID_INTERACAO = 7;

    /**
     * @param string $strNomeOriginal
     * @param list<array{0: string, 1: string|null}> $arrComandosEsperados tabela e idx gravado
     */
    #[DataProvider('arquivosIncluidos')]
    public function testCadastrarRecompoeOIdxDaInteracaoNaMesmaTransacao(string $strNomeOriginal, array $arrComandosEsperados): void
    {
        // Arrange
        $this->responderInteracaoComArquivo($strNomeOriginal);
        $objMdIaInteracaoArqAvulsoDTO = self::criarArquivo($strNomeOriginal);

        // Act
        (new MdIaInteracaoArqAvulsoRN())->cadastrar($objMdIaInteracaoArqAvulsoDTO);

        // Assert
        self::assertSame($arrComandosEsperados, array_map(
            fn(array $arrRegistro): array => [self::lerComando($arrRegistro)['tabela'], self::lerComando($arrRegistro)['colunas']['idx_md_ia_interacao_chat'] ?? null],
            $this->objBanco->arrComandos
        ));
        self::assertSame(['abrir', 'confirmar'], $this->objBanco->arrTransacoes);
    }

    /** @return iterable<string, array{0: string, 1: list<array{0: string, 1: string|null}>}> */
    public static function arquivosIncluidos(): iterable
    {
        yield 'arquivo com acento e extensão maiúscula' => [
            'Relatório-2026.PDF',
            [
                ['md_ia_interacao_arq_avulso', null],
                ['md_ia_interacao_chat', 'como abrir? relatorio-2026.pdf'],
            ],
        ];
    }

    #[DataProvider('falhasDaRecomposicaoDoIdx')]
    public function testCadastrarSemIdxDesfazAInclusaoDoArquivo(string $strFalha): void
    {
        // Arrange
        $objBanco = new class($strFalha) extends BancoSEIFake {
            public function __construct(private string $strFalha)
            {
            }

            public function consultarSql($sql, $arrCamposBind = null): array
            {
                if (preg_match('/ FROM md_ia_interacao_chat\b/', $sql) === 1) {
                    throw new InfraException($this->strFalha);
                }
                return parent::consultarSql($sql, $arrCamposBind);
            }
        };
        self::definirEstatico(BancoSEI::class, 'instance', $objBanco);
        $objMdIaInteracaoArqAvulsoDTO = self::criarArquivo('anexo.odt');

        // Act
        $e = self::capturarInfraException(fn() => (new MdIaInteracaoArqAvulsoRN())->cadastrar($objMdIaInteracaoArqAvulsoDTO));

        // Assert
        self::assertStringContainsString($strFalha, $e->__toString());
        self::assertCount(1, $objBanco->arrComandos);
        self::assertSame(['abrir', 'cancelar'], $objBanco->arrTransacoes);
    }

    /** @return iterable<string, array{0: string}> */
    public static function falhasDaRecomposicaoDoIdx(): iterable
    {
        yield 'falha do banco ao consultar a interacao' => ['Falha simulada na consulta da interacao.'];
    }

    /**
     * @param string $strRecursoNegado
     */
    #[DataProvider('inclusoesRecusadas')]
    public function testCadastrarSemPermissaoRecusaAntesDeGravarOArquivo(string $strRecursoNegado): void
    {
        // Arrange
        $this->objSessao->negarPermissao($strRecursoNegado);
        $this->responderInteracaoComArquivo('anexo.odt');
        $objMdIaInteracaoArqAvulsoDTO = self::criarArquivo('anexo.odt');

        // Act
        $e = self::capturarInfraException(fn() => (new MdIaInteracaoArqAvulsoRN())->cadastrar($objMdIaInteracaoArqAvulsoDTO));

        // Assert
        self::assertStringContainsString('Acesso negado a este recurso (' . $strRecursoNegado . ')', $e->__toString());
        self::assertSame([], $this->objBanco->arrComandos);
        self::assertSame(['abrir', 'cancelar'], $this->objBanco->arrTransacoes);
    }

    /** @return iterable<string, array{0: string}> */
    public static function inclusoesRecusadas(): iterable
    {
        yield 'sem acesso ao Assistente' => ['md_ia_adm_config_assist_ia_consultar'];
    }

    private static function criarArquivo(string $strNomeOriginal): MdIaInteracaoArqAvulsoDTO
    {
        $objMdIaInteracaoArqAvulsoDTO = new MdIaInteracaoArqAvulsoDTO();
        $objMdIaInteracaoArqAvulsoDTO->setNumIdMdIaInteracaoChat(self::ID_INTERACAO);
        $objMdIaInteracaoArqAvulsoDTO->setStrNomeOriginal($strNomeOriginal);
        $objMdIaInteracaoArqAvulsoDTO->setStrNomeTemporario('tmp-arquivo');
        $objMdIaInteracaoArqAvulsoDTO->setDthInclusao('24/11/2026 10:00:00');
        return $objMdIaInteracaoArqAvulsoDTO;
    }

    private function responderInteracaoComArquivo(string $strNomeOriginal): void
    {
        $this->objBanco->responder('/ FROM md_ia_interacao_arq_avulso\\b/', [
            ['idmdiainteracaochat' => self::ID_INTERACAO, 'nomeoriginal' => $strNomeOriginal],
        ]);
        $this->objBanco->responder('/ FROM md_ia_interacao_chat\\b/', [
            ['idmdiainteracaochat' => self::ID_INTERACAO, 'pergunta' => 'Como abrir?', 'resposta' => null],
        ]);
    }
}
