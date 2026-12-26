<?php

/**
 * Seed dos testes e2e: grava no banco do SEI do e2e os dados que os testes leem.
 *
 * Ponto de entrada: o seed de cada módulo fica em tests/e2e/seeds/<pasta do módulo>/seed.php, com o mesmo nome da
 * pasta do módulo em fontes e em tests/e2e/sei/web/modulos. Para um módulo novo, crie a pasta com o seed.php e acrescente
 * aqui o require e as chamadas de instalar e semear.
 *
 * Roda no serviço seed do ops/docker-e2e/docker-compose.yml, que o pw espera terminar antes do pytest.
 * Só grava o que ainda não existe e nunca altera nem apaga registro que não criou. Os registros
 * do seed levam o prefixo E2E no nome. Sai com código diferente de zero na falha, e a suíte não roda.
 */

// Antes de qualquer saída: o SEI.php muda configuração de sessão, e o PHP recusa a mudança depois da saída.
require_once '/opt/sei/web/SEI.php';

/**
 * Escreve no terminal em UTF-8: este arquivo e a saída dos instaladores são Latin-1.
 *
 * @param resource $objSaida STDOUT ou STDERR
 */
function escreverSeed($objSaida, string $strTexto): void
{
    fwrite($objSaida, mb_convert_encoding($strTexto, 'UTF-8', 'ISO-8859-1'));
}

/**
 * Roda os scripts oficiais de versão do módulo, que só avisam quando a versão já está instalada. O usuário e a senha do
 * banco vêm do .env do ambiente. A saída de cada script, com milhares de linhas de SQL, fica fora do terminal: aparece
 * uma linha com o tempo e, na falha, as últimas 40 linhas. Na falha, sai com código 1 e a suíte não roda.
 *
 * @param string $strModulo nome do módulo nas mensagens
 * @param string[] $arrComandos comandos de instalação do SIP e do SEI, nessa ordem
 */
function instalarModulo(string $strModulo, array $arrComandos): void
{
    foreach ($arrComandos as $strComandoInstalacao) {
        $strScript = basename(explode(' ', (string) strstr($strComandoInstalacao, '/opt/'))[0]);
        $arrSaida = [];
        $numInicio = microtime(true);
        exec($strComandoInstalacao . ' 2>&1', $arrSaida, $numCodigoSaida);
        $strTempo = number_format(microtime(true) - $numInicio, 1, ',', '');

        if ($numCodigoSaida !== 0) {
            escreverSeed(STDERR, "\nSeed: falha na instalação do " . $strModulo . ' pelo ' . $strScript . ', código ' . $numCodigoSaida . ". Últimas linhas da saída:\n" . implode("\n", array_slice($arrSaida, -40)) . "\n");
            exit(1);
        }

        escreverSeed(STDOUT, 'Seed: ' . $strScript . ' em ' . $strTempo . ' s (' . number_format(count($arrSaida), 0, ',', '.') . " linhas de saída).\n");
    }
}

$numInicioSeed = microtime(true);

require_once __DIR__ . '/seeds/apoio-plano-trabalho/seed.php';
require_once __DIR__ . '/seeds/peticionamento/seed.php';
require_once __DIR__ . '/seeds/relacionamento-institucional/seed.php';
require_once __DIR__ . '/seeds/ia/seed.php';
require_once __DIR__ . '/seeds/litigioso/seed.php';

instalarApoioPlanoTrabalho();
instalarPeticionamento();
instalarControleDemandas();
instalarIa();
instalarLitigioso();

SessaoSEI::getInstance(false);

try {
    semearApoioPlanoTrabalho();
    semearPeticionamento();
    semearControleDemandas();
    semearIa();
    semearLitigioso();
} catch (Exception $objException) {
    escreverSeed(STDERR, InfraException::inspecionar($objException));
    exit(1);
}

escreverSeed(STDOUT, 'Seed: concluído em ' . number_format(microtime(true) - $numInicioSeed, 1, ',', '') . " s.\n");
