<?php

/**
 * Seed do módulo SEI IA nos testes e2e. Carregado pelo tests/e2e/seed.php, que chama primeiro a instalação de todos
 * os módulos e depois os cadastros de cada um.
 */

/**
 * Instala o módulo pelos scripts oficiais de versão do SIP e do SEI.
 */
function instalarIa(): void
{
    instalarModulo('SEI IA', [
        'printf "%s\n%s\n\n" "$SIP_DATABASE_USER_SCRIPT" "$SIP_DATABASE_PASSWORD_SCRIPT" | php /opt/sip/scripts/sip_atualizar_versao_modulo_ia.php',
        'printf "%s\n%s\n\n" "$SEI_DATABASE_USER_SCRIPT" "$SEI_DATABASE_PASSWORD_SCRIPT" | php /opt/sei/scripts/sei_atualizar_versao_modulo_ia.php',
    ]);
}

/**
 * Cadastra os registros que os testes do módulo leem.
 */
function semearIa(): void
{
    echo 'Seed: Assistente IA ' . habilitarAssistenteIa() . ".\n";
}

/**
 * Assistente IA exibido na tela, que o instalador do módulo grava desligado. Os testes do chat simulam as respostas
 * do Servidor de IA no navegador.
 */
function habilitarAssistenteIa(): string
{
    $objMdIaAdmConfigAssistIARN = new MdIaAdmConfigAssistIARN();

    $objMdIaAdmConfigAssistIADTO = new MdIaAdmConfigAssistIADTO();
    $objMdIaAdmConfigAssistIADTO->retNumIdMdIaAdmConfigAssistIA();
    $objMdIaAdmConfigAssistIADTO->retStrSinExibirFuncionalidade();
    $objMdIaAdmConfigAssistIADTO->setNumMaxRegistrosRetorno(1);
    $objMdIaAdmConfigAssistIADTO = $objMdIaAdmConfigAssistIARN->consultar($objMdIaAdmConfigAssistIADTO);

    if ($objMdIaAdmConfigAssistIADTO === null) {
        throw new InfraException('Configuração do Assistente IA não encontrada.');
    }

    if ($objMdIaAdmConfigAssistIADTO->getStrSinExibirFuncionalidade() === 'S') {
        return 'ja estava exibido';
    }

    $objMdIaAdmConfigAssistIADTO->setStrSinExibirFuncionalidade('S');
    $objMdIaAdmConfigAssistIARN->alterar($objMdIaAdmConfigAssistIADTO);
    return 'exibido';
}
