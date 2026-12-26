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
 * Sinalizadores da configuração dos ODS da ONU só aceitam S ou N (relatório 12/09, IA-003). O banco e a sessão são test doubles.
 */
#[CoversClass(MdIaAdmOdsOnuRN::class)]
final class MdIaAdmOdsOnuRNTest extends BaseTest
{
    #[DataProvider('valoresDeClassificacaoExterna')]
    public function testAlterarRecusaSinClassificacaoExternoForaDosValoresPermitidos(?string $strValor, bool $bolRecusaEsperada): void
    {
        // Arrange
        $objDTO = new MdIaAdmOdsOnuDTO();
        $objDTO->setNumIdMdIaAdmOdsOnu(1);
        $objDTO->setStrSinClassificacaoExterno($strValor);

        // Act
        $strErro = '';
        try {
            (new MdIaAdmOdsOnuRN())->alterar($objDTO);
        } catch (InfraException $e) {
            $strErro = InfraException::inspecionar($e);
        }

        // Assert
        self::assertSame($bolRecusaEsperada, str_contains($strErro, 'Classificação por Usuário Externo não informada.'));
    }

    /** @return iterable<string, array{?string, bool}> */
    public static function valoresDeClassificacaoExterna(): iterable
    {
        yield 'sim' => ['S', false];
        yield 'não' => ['N', false];
        yield 'minúscula' => ['s', true];
        yield 'outro texto' => ['X', true];
        yield 'vazio' => [null, true];
    }

    #[DataProvider('valoresDeExibirAvaliacao')]
    public function testAlterarRecusaSinExibirAvaliacaoForaDosValoresPermitidos(?string $strValor, bool $bolRecusaEsperada): void
    {
        // Arrange
        $objDTO = new MdIaAdmOdsOnuDTO();
        $objDTO->setNumIdMdIaAdmOdsOnu(1);
        $objDTO->setStrSinExibirAvaliacao($strValor);

        // Act
        $strErro = '';
        try {
            (new MdIaAdmOdsOnuRN())->alterar($objDTO);
        } catch (InfraException $e) {
            $strErro = InfraException::inspecionar($e);
        }

        // Assert
        self::assertSame($bolRecusaEsperada, str_contains($strErro, 'Fase de Avaliação Especializada por Racional não informada.'));
    }

    /** @return iterable<string, array{?string, bool}> */
    public static function valoresDeExibirAvaliacao(): iterable
    {
        yield 'sim' => ['S', false];
        yield 'não' => ['N', false];
        yield 'minúscula' => ['s', true];
        yield 'outro texto' => ['X', true];
        yield 'vazio' => [null, true];
    }
}
