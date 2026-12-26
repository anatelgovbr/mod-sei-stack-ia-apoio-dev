<?php

/**
 * Seed do módulo Apoio a Plano de Trabalho (APT) nos testes e2e. Carregado pelo tests/e2e/seed.php, que chama primeiro a
 * instalação de todos os módulos e depois os cadastros de cada um.
 */

/**
 * Instala o módulo pelos scripts oficiais de versão do SIP e do SEI.
 */
function instalarApoioPlanoTrabalho(): void
{
    instalarModulo('APT', [
        'printf "%s\n%s\n\n" "$SIP_DATABASE_USER_SCRIPT" "$SIP_DATABASE_PASSWORD_SCRIPT" | php /opt/sip/scripts/sip_atualizar_versao_modulo_apt.php',
        'printf "%s\n%s\n\n" "$SEI_DATABASE_USER_SCRIPT" "$SEI_DATABASE_PASSWORD_SCRIPT" | php /opt/sei/scripts/sei_atualizar_versao_modulo_apt.php',
    ]);
}

/**
 * Cadastra os registros que os testes do módulo leem.
 */
function semearApoioPlanoTrabalho(): void
{
    $strNomePlano = 'E2E Plano de Trabalho';
    echo 'Seed: plano de trabalho "' . $strNomePlano . '" ' . semearPlanoTrabalhoApt($strNomePlano) . ".\n";
}

/**
 * Plano de trabalho ativo que o teste do APT abre e detalha.
 */
function semearPlanoTrabalhoApt(string $strNome): string
{
    $objPlanoTrabalhoRN = new PlanoTrabalhoRN();

    $objPlanoTrabalhoDTO = new PlanoTrabalhoDTO();
    $objPlanoTrabalhoDTO->setBolExclusaoLogica(false);
    $objPlanoTrabalhoDTO->retNumIdPlanoTrabalho();
    $objPlanoTrabalhoDTO->retStrSinAtivo();
    $objPlanoTrabalhoDTO->setStrNome($strNome);
    $objPlanoTrabalhoDTO = $objPlanoTrabalhoRN->consultar($objPlanoTrabalhoDTO);

    if ($objPlanoTrabalhoDTO === null) {
        $objPlanoTrabalhoDTO = new PlanoTrabalhoDTO();
        $objPlanoTrabalhoDTO->setNumIdPlanoTrabalho(null);
        $objPlanoTrabalhoDTO->setStrNome($strNome);
        $objPlanoTrabalhoDTO->setStrDescricao('Gravado pelo seed dos testes e2e.');
        $objPlanoTrabalhoDTO->setStrSinAtivo('S');
        $objPlanoTrabalhoRN->cadastrar($objPlanoTrabalhoDTO);
        return 'cadastrado';
    }

    if ($objPlanoTrabalhoDTO->getStrSinAtivo() === 'S') {
        return 'ja existia';
    }

    $objPlanoTrabalhoRN->reativar([$objPlanoTrabalhoDTO]);
    return 'reativado';
}
