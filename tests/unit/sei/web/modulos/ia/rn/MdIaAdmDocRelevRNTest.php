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
 * Aplicabilidade do documento relevante só aceita I (interno) ou E (externo) (relatório 12/09, IA-003). O banco e a sessão são test doubles.
 */
#[CoversClass(MdIaAdmDocRelevRN::class)]
final class MdIaAdmDocRelevRNTest extends BaseTest
{
    #[DataProvider('aplicabilidades')]
    public function testCadastrarRecusaAplicabilidadeForaDosValoresPermitidos(?string $strValor, bool $bolRecusaEsperada): void
    {
        // Arrange
        $objDTO = new MdIaAdmDocRelevDTO();
        $objDTO->setNumIdSerie(10);
        $objDTO->setStrAplicabilidade($strValor);

        // Act
        $strErro = '';
        try {
            (new MdIaAdmDocRelevRN())->cadastrar($objDTO);
        } catch (InfraException $e) {
            $strErro = InfraException::inspecionar($e);
        }

        // Assert
        self::assertSame($bolRecusaEsperada, str_contains($strErro, 'Aplicabilidade não informada.'));
    }

    /** @return iterable<string, array{?string, bool}> */
    public static function aplicabilidades(): iterable
    {
        yield 'interno' => ['I', false];
        yield 'externo' => ['E', false];
        yield 'minúscula' => ['i', true];
        yield 'outro texto' => ['X', true];
        yield 'vazio' => [null, true];
    }
}
