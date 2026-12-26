<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Smoke test dos módulos: instancia o integrador de cada módulo de sei/web/modulos do mesmo jeito que
 * o SEI.php, para achar logo erro de sintaxe ou classe incompatível com a SeiIntegracao do núcleo.
 *
 * Cada módulo roda em um processo PHP separado, porque um erro de compilação encerra o processo e
 * derrubaria a suíte inteira. O banco e a sessão são test doubles.
 */
#[Group('smoke')]
final class SmokeTest extends BaseTest
{
    private const DIR_MODULOS = '/opt/sei/web/modulos';

    /** SEI.php: adiciona as pastas do módulo, carrega o arquivo do integrador e instancia a classe. */
    #[DataProvider('integradores')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testInstanciaOIntegrador(string $strPasta, string $strClasse): void
    {
        $strDir = self::DIR_MODULOS . '/' . $strPasta;
        infraAdicionarPath($strDir);
        infraAdicionarPath($strDir . '/api');
        require_once $strDir . '/' . $strClasse . '.php';

        $objIntegracao = (new ReflectionClass($strClasse))->newInstance();

        self::assertInstanceOf(SeiIntegracao::class, $objIntegracao);
    }

    /**
     * Integradores dos módulos: arquivo <Classe>.php na pasta do módulo ou em uma subpasta dele, com a
     * classe de mesmo nome estendendo SeiIntegracao.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function integradores(): iterable
    {
        $arrArquivos = array_merge(glob(self::DIR_MODULOS . '/*/*.php') ?: [], glob(self::DIR_MODULOS . '/*/*/*.php') ?: []);
        sort($arrArquivos);
        foreach ($arrArquivos as $strArquivo) {
            $strClasse = basename($strArquivo, '.php');
            $strPadrao = '/\bclass\s+' . preg_quote($strClasse, '/') . '\s+extends\s+SeiIntegracao\b/';
            if (preg_match($strPadrao, (string) file_get_contents($strArquivo)) !== 1) {
                continue;
            }
            $strPasta = substr(dirname($strArquivo), strlen(self::DIR_MODULOS) + 1);
            yield $strPasta => [$strPasta, $strClasse];
        }
    }
}
