<?php

/**
 * Carrega o SEI para os testes de integraзгo, com a ConfiguracaoSEI.php do e2e: banco e servidor de e-mail reais.
 *
 * Roda no serviзo integracao do ops/docker-e2e/docker-compose.yml, depois do seed do e2e.
 */
require_once '/opt/sei/web/SEI.php';

session_start();
// Erro fatal aparece, inclusive o de compilaзгo, como a assinatura incompatнvel de um test double.
error_reporting(E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR);
$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'integracao';
$_SERVER['REQUEST_URI'] = '/sei/controlador_externo.php';
$_SERVER['SERVER_NAME'] = 'localhost';

require_once '/testes/e2e/seeds/peticionamento/seed.php';
require_once '/testes/unit/helpers/ValidacaoHelper.php';
require_once '/testes/unit/helpers/FalhaHelper.php';
require_once '/testes/unit/helpers/UploadExternoHelper.php';
require_once __DIR__ . '/doubles/RNsComFalha.php';
require_once __DIR__ . '/BaseIntegracaoTest.php';
