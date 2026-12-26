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
 * Tipo de integração só aceita SI, RE ou SO; vazio continua aceito, como hoje (relatório 12/09, IA-003). O banco e a sessão são test doubles.
 */
#[CoversClass(MdIaAdmIntegracaoRN::class)]
final class MdIaAdmIntegracaoRNTest extends BaseTest
{
    #[DataProvider('tiposDeIntegracao')]
    public function testAlterarRecusaTipoIntegracaoForaDosValoresPermitidos(?string $strValor, bool $bolRecusaEsperada): void
    {
        // Arrange
        $objDTO = new MdIaAdmIntegracaoDTO();
        $objDTO->setNumIdMdIaAdmIntegracao(1);
        $objDTO->setStrTipoIntegracao($strValor);

        // Act
        $strErro = '';
        try {
            (new MdIaAdmIntegracaoRN())->alterar($objDTO);
        } catch (InfraException $e) {
            $strErro = InfraException::inspecionar($e);
        }

        // Assert
        self::assertSame($bolRecusaEsperada, str_contains($strErro, 'Tipo de Integração não informado.'));
    }

    /** @return iterable<string, array{?string, bool}> */
    public static function tiposDeIntegracao(): iterable
    {
        yield 'sem autenticação' => ['SI', false];
        yield 'REST' => ['RE', false];
        yield 'SOAP' => ['SO', false];
        yield 'vazio' => [null, false];
        yield 'minúscula' => ['re', true];
        yield 'outro texto' => ['XX', true];
    }
}
