<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Autocompletar dos campos de extensão da tela Extensão de Arquivos Permitidos (MdPetArquivoExtensaoINT), chamado pelo
 * Ajax md_pet_arquivo_extensao_listar_todos. O MdPetArquivoExtensaoDTO estende o ArquivoExtensaoDTO do núcleo, e uma
 * assinatura incompatível com a do núcleo encerra o PHP ao carregar a classe; por isso cada caso roda em um processo
 * separado. O banco e a sessão são test doubles.
 */
final class MdPetArquivoExtensaoINTTest extends BaseTest
{
    private const DIR_MODULO = '/opt/sei/web/modulos/peticionamento';

    /**
     * @param array{palavras_pesquisa: string, linhas_do_banco: list<array<string, mixed>>, recurso_negado: string|null} $preparar
     * @param array{extensoes: list<string>, erro: string|null} $resultadoEsperado
     */
    #[DataProvider('pesquisas')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAutoCompletarExtensao(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        require_once self::DIR_MODULO . '/dto/MdPetArquivoExtensaoDTO.php';
        require_once self::DIR_MODULO . '/rn/MdPetArquivoExtensaoRN.php';
        require_once self::DIR_MODULO . '/int/MdPetArquivoExtensaoINT.php';
        $this->objBanco->responder('/ FROM arquivo_extensao /', $preparar['linhas_do_banco']);
        $this->negarRecurso($preparar['recurso_negado']);

        // Act
        $arrResultado = self::autoCompletarCapturandoErro($preparar['palavras_pesquisa']);

        // Assert
        self::assertSame($resultadoEsperado, $arrResultado);
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function pesquisas(): iterable
    {
        yield 'extensao encontrada' => [
            'preparar' => [
                'palavras_pesquisa' => 'pd',
                'linhas_do_banco' => [['idarquivoextensao' => 1, 'extensao' => 'pdf', 'descricao' => 'Documento PDF']],
                'recurso_negado' => null,
            ],
            'resultadoEsperado' => ['extensoes' => ['pdf'], 'erro' => null],
        ];
        yield 'nenhuma extensao encontrada' => [
            'preparar' => [
                'palavras_pesquisa' => 'xyz',
                'linhas_do_banco' => [],
                'recurso_negado' => null,
            ],
            'resultadoEsperado' => ['extensoes' => [], 'erro' => null],
        ];
        yield 'sem permissao de listar extensoes' => [
            'preparar' => [
                'palavras_pesquisa' => 'pd',
                'linhas_do_banco' => [['idarquivoextensao' => 1, 'extensao' => 'pdf', 'descricao' => 'Documento PDF']],
                'recurso_negado' => 'arquivo_extensao_listar',
            ],
            'resultadoEsperado' => ['extensoes' => [], 'erro' => 'Acesso negado a este recurso (arquivo_extensao_listar)'],
        ];
    }

    /**
     * Nega o recurso na sessão, quando o caso informa um.
     *
     * @param string|null $strRecurso
     * @return void
     */
    private function negarRecurso(?string $strRecurso): void
    {
        if ($strRecurso === null) {
            return;
        }

        $this->objSessao->negarPermissao($strRecurso);
    }

    /**
     * Chama o autocompletar e devolve as extensões encontradas e a mensagem da InfraException lançada, se houver.
     *
     * @param string $strPalavrasPesquisa
     * @return array{extensoes: list<string>, erro: string|null}
     */
    private static function autoCompletarCapturandoErro(string $strPalavrasPesquisa): array
    {
        try {
            $arrObjMdPetArquivoExtensaoDTO = MdPetArquivoExtensaoINT::autoCompletarExtensao($strPalavrasPesquisa);
        } catch (InfraException $objInfraExceptionPesquisaRecusada) {
            return ['extensoes' => [], 'erro' => $objInfraExceptionPesquisaRecusada->getMessage()];
        }

        return ['extensoes' => InfraArray::converterArrInfraDTO($arrObjMdPetArquivoExtensaoDTO, 'Extensao'), 'erro' => null];
    }
}
