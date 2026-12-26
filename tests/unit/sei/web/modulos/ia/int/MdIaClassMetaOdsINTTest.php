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
 * Identificadores recebidos pelas chamadas Ajax da classificação ODS do processo, convertidos para inteiro antes do
 * acesso ao processo e da gravação (relatório 12/09, IA-003). O banco e a sessão são test doubles.
 */
#[CoversClass(MdIaClassMetaOdsINT::class)]
final class MdIaClassMetaOdsINTTest extends BaseTest
{
    #[DataProvider('identificadoresDaClassificacao')]
    public function testSalvarClassificacaoOdsRecusaIdentificadorQueNaoEInteiroPositivo(string $strIdProcedimento, string $strIdObjetivo, string $strMensagemEsperada): void
    {
        // Arrange
        $arrDados = ['hdnIdProcedimento' => $strIdProcedimento, 'hdnIdObjetivo' => $strIdObjetivo, 'hdnHistoricoSelecionados' => '', 'hdnInfraItensSelecionados' => '', 'hdnItensSugeridos' => ''];

        // Act
        $objExcecao = self::capturarInfraException(fn() => MdIaClassMetaOdsINT::salvarClassificacaoOds($arrDados));

        // Assert
        self::assertStringContainsString($strMensagemEsperada, InfraException::inspecionar($objExcecao));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function identificadoresDaClassificacao(): iterable
    {
        yield 'processo e objetivo validos seguem para a verificacao de acesso' => ['20', '1', 'Processo não encontrado.'];
        yield 'processo com texto' => ['abc', '1', 'Processo não informado.'];
        yield 'processo decimal' => ['1.5', '1', 'Processo não informado.'];
        yield 'processo vazio' => ['', '1', 'Processo não informado.'];
        yield 'objetivo com texto' => ['20', 'abc', 'Objetivo ODS não informado.'];
    }
}
