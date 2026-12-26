<?php

/**
 * Carrega o SEI para os testes unitários.
 *
 * Roda no container qa do ops/docker-qa/docker-compose.yml, em que /opt é fontes/sei/src/main/php,
 * com a ConfiguracaoSEI.php dos testes por cima da sei/config/ConfiguracaoSEI.php. O SEI.php carrega a InfraPHP, o autoload das
 * classes e os módulos da ConfiguracaoSEI.php dos testes.
 */
require_once '/opt/sei/web/SEI.php';

require_once __DIR__ . '/fakes/BancoSEIFake.php';
require_once __DIR__ . '/fakes/SessaoSEIFake.php';
require_once __DIR__ . '/fakes/SessaoSEIExternaFake.php';
require_once __DIR__ . '/fakes/LogSEIFake.php';
require_once __DIR__ . '/helpers/PropriedadeEstaticaHelper.php';
require_once __DIR__ . '/helpers/ValidacaoHelper.php';
require_once __DIR__ . '/helpers/BancoHelper.php';
require_once __DIR__ . '/helpers/ServidorLocalHelper.php';
require_once __DIR__ . '/helpers/RastroHelper.php';
require_once __DIR__ . '/helpers/FalhaHelper.php';
require_once __DIR__ . '/helpers/ServicoSoapHelper.php';
require_once __DIR__ . '/helpers/UploadExternoHelper.php';
require_once __DIR__ . '/BaseTest.php';
