<?php

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Todo arquivo PHP do Centraliza Módulos abre com <?php. Com short_open_tag=Off, o arquivo que abre com <? não
 * é executado e o código sai como texto na resposta.
 */
#[CoversNothing]
final class MdCentralizaModulosAberturaPhpTest extends BaseTest
{
    private const PASTA_MODULO = '/opt/sei/web/modulos/centraliza-modulos';

    #[DataProvider('arquivosDoModulo')]
    public function testArquivoPhpDoModuloAbreComTagCompleta(string $strArquivo): void
    {
        $strInicio = (string) file_get_contents($strArquivo, false, null, 0, 6);

        $bolTagCompleta = preg_match('/^<\?php\s/', $strInicio) === 1;

        self::assertTrue($bolTagCompleta, $strArquivo . ' abre com ' . json_encode($strInicio));
    }

    /** @return iterable<string, array{string}> */
    public static function arquivosDoModulo(): iterable
    {
        $objIterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::PASTA_MODULO, FilesystemIterator::SKIP_DOTS));
        foreach ($objIterador as $objArquivo) {
            if ($objArquivo->getExtension() === 'php') {
                $strCaminho = $objArquivo->getPathname();
                yield substr($strCaminho, strlen(self::PASTA_MODULO) + 1) => [$strCaminho];
            }
        }
    }
}
