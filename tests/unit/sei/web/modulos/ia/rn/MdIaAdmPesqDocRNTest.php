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
 * Sinalizador de exibição da pesquisa de documentos só aceita S ou N (relatório 12/09, IA-003). O banco e a sessão são test doubles.
 */
#[CoversClass(MdIaAdmPesqDocRN::class)]
final class MdIaAdmPesqDocRNTest extends BaseTest
{
    #[DataProvider('valoresDeExibirFuncionalidade')]
    public function testAlterarRecusaSinExibirFuncionalidadeForaDosValoresPermitidos(?string $strValor, bool $bolRecusaEsperada): void
    {
        // Arrange
        $objDTO = new MdIaAdmPesqDocDTO();
        $objDTO->setNumIdMdIaAdmPesqDoc(1);
        $objDTO->setStrSinExibirFuncionalidade($strValor);

        // Act
        $strErro = '';
        try {
            (new MdIaAdmPesqDocRN())->alterar($objDTO);
        } catch (InfraException $e) {
            $strErro = InfraException::inspecionar($e);
        }

        // Assert
        self::assertSame($bolRecusaEsperada, str_contains($strErro, 'Exibir Funcionalidade não informado.'));
    }

    /** @return iterable<string, array{?string, bool}> */
    public static function valoresDeExibirFuncionalidade(): iterable
    {
        yield 'sim' => ['S', false];
        yield 'não' => ['N', false];
        yield 'minúscula' => ['s', true];
        yield 'outro texto' => ['X', true];
        yield 'vazio' => [null, true];
    }
}
