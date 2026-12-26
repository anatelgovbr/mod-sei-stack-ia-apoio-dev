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
 * Texto de pesquisa da interação (idx_md_ia_interacao_chat): gravado na mesma transação da pergunta, da gravação
 * final da resposta e dos arquivos avulsos. O banco e a sessão são test doubles.
 */
#[CoversClass(MdIaInteracaoChatRN::class)]
final class MdIaInteracaoChatRNTest extends BaseTest
{
    private const ID_INTERACAO = 7;

    /**
     * @param array{0: string, 1: int|string} $arrCampoAlterado atributo do DTO e valor
     * @param list<array{tabela: string, colunas: array<string, mixed>, filtro: array<string, mixed>}> $arrComandosEsperados
     */
    #[DataProvider('alteracoesDaInteracao')]
    public function testAlterarRecompoeOIdxNaMesmaTransacaoDaGravacaoFinal(array $arrCampoAlterado, array $arrComandosEsperados): void
    {
        // Arrange
        $this->responderInteracaoComArquivo();
        $objMdIaInteracaoChatDTO = new MdIaInteracaoChatDTO();
        $objMdIaInteracaoChatDTO->setNumIdMdIaInteracaoChat(self::ID_INTERACAO);
        $objMdIaInteracaoChatDTO->set($arrCampoAlterado[0], $arrCampoAlterado[1]);

        // Act
        (new MdIaInteracaoChatRN())->alterar($objMdIaInteracaoChatDTO);

        // Assert
        self::assertSame($arrComandosEsperados, array_map(self::lerComando(...), $this->objBanco->arrComandos));
        self::assertSame(['abrir', 'confirmar'], $this->objBanco->arrTransacoes);
    }

    /** @return iterable<string, array{0: array{0: string, 1: int|string}, 1: list<array<string, mixed>>}> */
    public static function alteracoesDaInteracao(): iterable
    {
        $arrFiltro = ['id_md_ia_interacao_chat' => '7'];
        yield 'gravação final com o estado da requisição' => [
            ['StatusRequisicao', 200],
            [
                ['tabela' => 'md_ia_interacao_chat', 'colunas' => ['status_requisicao' => '200'], 'filtro' => $arrFiltro],
                ['tabela' => 'md_ia_interacao_chat', 'colunas' => ['idx_md_ia_interacao_chat' => 'como abrir? use a opcao. relatorio-2026.pdf'], 'filtro' => $arrFiltro],
            ],
        ];
        yield 'trecho da resposta durante o streaming' => [
            ['Resposta', 'Use a'],
            [
                ['tabela' => 'md_ia_interacao_chat', 'colunas' => ['resposta' => 'Use a'], 'filtro' => $arrFiltro],
            ],
        ];
    }

    /**
     * @param string $strRecursoNegado
     */
    #[DataProvider('alteracoesRecusadas')]
    public function testAlterarRecusadoNaoGravaOIdx(string $strRecursoNegado): void
    {
        // Arrange
        $this->objSessao->negarPermissao($strRecursoNegado);
        $this->responderInteracaoComArquivo();
        $objMdIaInteracaoChatDTO = new MdIaInteracaoChatDTO();
        $objMdIaInteracaoChatDTO->setNumIdMdIaInteracaoChat(self::ID_INTERACAO);
        $objMdIaInteracaoChatDTO->setNumStatusRequisicao(200);

        // Act
        $e = self::capturarInfraException(fn() => (new MdIaInteracaoChatRN())->alterar($objMdIaInteracaoChatDTO));

        // Assert
        self::assertStringContainsString('Acesso negado a este recurso (' . $strRecursoNegado . ')', $e->__toString());
        self::assertSame([], $this->objBanco->arrComandos);
        self::assertSame(['abrir', 'cancelar'], $this->objBanco->arrTransacoes);
    }

    /** @return iterable<string, array{0: string}> */
    public static function alteracoesRecusadas(): iterable
    {
        yield 'sem acesso ao Assistente' => ['md_ia_adm_config_assist_ia_consultar'];
    }

    /**
     * @param string $strPergunta
     * @param string|null $strIdxEsperado
     */
    #[DataProvider('perguntasCadastradas')]
    public function testCadastrarGravaOIdxDaPerguntaNoMesmoInsert(string $strPergunta, ?string $strIdxEsperado): void
    {
        // Arrange
        $objMdIaInteracaoChatDTO = new MdIaInteracaoChatDTO();
        $objMdIaInteracaoChatDTO->setNumIdMdIaTopicoChat(3);
        $objMdIaInteracaoChatDTO->setStrPergunta($strPergunta);
        $objMdIaInteracaoChatDTO->setDthCadastro('24/11/2026 10:00:00');

        // Act
        (new MdIaInteracaoChatRN())->cadastrar($objMdIaInteracaoChatDTO);

        // Assert
        self::assertSame($strIdxEsperado, self::lerComando(end($this->objBanco->arrComandos))['colunas']['idx_md_ia_interacao_chat']);
        self::assertSame(['abrir', 'confirmar'], $this->objBanco->arrTransacoes);
    }

    /** @return iterable<string, array{0: string, 1: string|null}> */
    public static function perguntasCadastradas(): iterable
    {
        yield 'pergunta com entidades html' => ['Qual a op&ccedil;&atilde;o do processo?', 'qual a opcao do processo?'];
        yield 'pergunta vazia' => ['', null];
    }

    private function responderInteracaoComArquivo(): void
    {
        $this->objBanco->responder('/ FROM md_ia_interacao_arq_avulso\\b/', [
            ['idmdiainteracaochat' => self::ID_INTERACAO, 'nomeoriginal' => 'Relatório-2026.PDF'],
        ]);
        $this->objBanco->responder('/ FROM md_ia_interacao_chat\\b/', [
            ['idmdiainteracaochat' => self::ID_INTERACAO, 'pergunta' => 'Como abrir?', 'resposta' => 'Use a op&ccedil;&atilde;o.'],
        ]);
    }
}
