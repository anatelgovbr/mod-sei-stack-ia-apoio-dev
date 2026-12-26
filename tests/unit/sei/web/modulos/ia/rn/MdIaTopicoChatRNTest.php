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
 * Termo da pesquisa de tópicos: exige letras ou números suficientes, para que % e _ do LIKE não tragam
 * todos os tópicos. O banco e a sessão são test doubles.
 */
#[CoversClass(MdIaTopicoChatRN::class)]
final class MdIaTopicoChatRNTest extends BaseTest
{
    /**
     * @param string $strPalavrasPesquisa
     */
    #[DataProvider('termosSemLetrasOuNumerosSuficientes')]
    public function testPesquisarRecusaTermoSemLetrasOuNumerosSuficientes(string $strPalavrasPesquisa): void
    {
        // Arrange
        $objMdIaTopicoChatDTO = self::criarPesquisa($strPalavrasPesquisa);

        // Act
        $e = self::capturarInfraException(fn() => (new MdIaTopicoChatRN())->pesquisar($objMdIaTopicoChatDTO));

        // Assert
        self::assertSame(['Informe ao menos 3 letras ou números para pesquisar tópicos.'], self::listarValidacoes($e));
        self::assertSame([], $this->listarConsultas());
    }

    /** @return iterable<string, array{0: string}> */
    public static function termosSemLetrasOuNumerosSuficientes(): iterable
    {
        yield 'somente percentual' => ['%%%'];
        yield 'somente sublinhado' => ['___'];
        yield 'duas letras entre curingas' => ['a %_ b'];
        yield 'somente pontuação' => ['...'];
    }

    /**
     * @param string $strPalavrasPesquisa
     */
    #[DataProvider('termosComLetrasOuNumerosSuficientes')]
    public function testPesquisarAceitaTermoComLetrasOuNumerosSuficientes(string $strPalavrasPesquisa): void
    {
        // Arrange
        $objMdIaTopicoChatDTO = self::criarPesquisa($strPalavrasPesquisa);

        // Act
        $arrResultado = (new MdIaTopicoChatRN())->pesquisar($objMdIaTopicoChatDTO);

        // Assert
        self::assertSame([], $arrResultado);
        $arrConsultas = $this->listarConsultas();
        self::assertCount(2, $arrConsultas);
        $strFiltroInteracoes = strstr($arrConsultas[1], ' WHERE ');
        self::assertIsString($strFiltroInteracoes);
        foreach (['id_usuario', 'id_unidade', 'sin_ativo'] as $strColuna) {
            self::assertStringContainsString('md_ia_topico_chat.' . $strColuna . '=?', $strFiltroInteracoes);
        }
    }

    /** @return iterable<string, array{0: string}> */
    public static function termosComLetrasOuNumerosSuficientes(): iterable
    {
        yield 'palavra acentuada' => ['opção'];
        yield 'número com curinga' => ['%12a'];
    }

    private static function criarPesquisa(string $strPalavrasPesquisa): MdIaTopicoChatDTO
    {
        $objMdIaTopicoChatDTO = new MdIaTopicoChatDTO();
        $objMdIaTopicoChatDTO->retNumIdMdIaTopicoChat();
        $objMdIaTopicoChatDTO->setStrPalavrasPesquisa($strPalavrasPesquisa);
        return $objMdIaTopicoChatDTO;
    }
}
