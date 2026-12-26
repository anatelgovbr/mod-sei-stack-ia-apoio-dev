<?php

/**
 * Seed do módulo Peticionamento nos testes e2e. Carregado pelo tests/e2e/seed.php, que chama primeiro a
 * instalação de todos os módulos e depois os cadastros de cada um.
 */

/**
 * Instala o módulo pelos scripts oficiais de versão do SIP e do SEI.
 */
function instalarPeticionamento(): void
{
    instalarModulo('Peticionamento', [
        'printf "%s\n%s\n\n" "$SIP_DATABASE_USER_SCRIPT" "$SIP_DATABASE_PASSWORD_SCRIPT" | php /opt/sip/scripts/sip_atualizar_versao_modulo_peticionamento.php',
        'printf "%s\n%s\n\n" "$SEI_DATABASE_USER_SCRIPT" "$SEI_DATABASE_PASSWORD_SCRIPT" | php /opt/sei/scripts/sei_atualizar_versao_modulo_peticionamento.php',
    ]);
}

/**
 * Cadastra os registros que os testes do módulo leem.
 */
function semearPeticionamento(): void
{
    echo 'Seed: usuario externo do Peticionamento ' . semearUsuarioExterno('e2e.usuario.externo@exemplo.gov.br', 'E2E Usuario Externo', '111.444.777-35', 'teste2026') . ".\n";
    echo 'Seed: segundo usuario externo, que pede a alteracao do responsavel legal ' . semearUsuarioExterno('e2e.usuario.externo2@exemplo.gov.br', 'E2E Usuario Externo Dois', '123.456.789-09', 'teste2026') . ".\n";
    echo 'Seed: vinculacao sem documento ' . semearVinculacaoSemDocumento('E2E Empresa Vinculada Ltda', '11.222.333/0001-81', 'Usuários Externos', 'e2e.usuario.externo@exemplo.gov.br') . ".\n";
    echo 'Seed: procuracao revogada de outorgante desativado ' . semearProcuracaoDeOutorganteDesativado('E2E Outorgante Desativado', '529.982.247-25', 'Usuários Externos', 'e2e.usuario.externo@exemplo.gov.br') . ".\n";
    echo 'Seed: tipo para peticionamento ' . semearTipoProcessoPeticionamento('Acompanhamento Legislativo: Senado Federal', 'TESTE', 'Despacho') . ".\n";
    echo 'Seed: tipo para peticionamento com interessado indicado por CPF ou CNPJ ' . semearTipoProcessoPeticionamento('Acompanhamento Legislativo: Estadual/Distrital', 'TESTE', 'Despacho', true) . ".\n";
    echo 'Seed: tipo de contato para selecao de interessado ' . semearTipoContatoSelecaoInteressado('Usuários Externos') . ".\n";
    echo 'Seed: orientacoes do Processo Novo ' . semearOrientacoesPeticionamento() . ".\n";
    echo 'Seed: tipo para peticionamento interno ' . semearTipoProcessoPeticionamentoInterno('Acompanhamento Legislativo: Congresso Nacional', 'TESTE', 'Despacho', 'E2E Formulario Peticionamento Interno', 'E2E Observacao') . ".\n";
    echo 'Seed: tipo para peticionamento sem criterio proprio do Intercorrente ' . semearTipoProcessoPeticionamento('Acompanhamento Legislativo: Câmara dos Deputados', 'TESTE', 'Despacho') . ".\n";
    echo 'Seed: tipo A com formulario externo ' . semearTipoProcessoComFormularioExterno('E2E Formulario Externo A', 'E2E Campo A', 'e2e_campo_a') . ".\n";
    echo 'Seed: tipo B com formulario externo ' . semearTipoProcessoComFormularioExterno('E2E Formulario Externo B', 'E2E Campo B', 'e2e_campo_b') . ".\n";
    echo 'Seed: criterio padrao do Intercorrente ' . semearCriterioIntercorrente('Acompanhamento Legislativo: Senado Federal', 'S') . ".\n";
    echo 'Seed: criterio do Intercorrente do tipo para peticionamento ' . semearCriterioIntercorrente('Acompanhamento Legislativo: Senado Federal', 'N') . ".\n";
    echo 'Seed: extensao PDF dos documentos nao principais ' . semearExtensaoPeticionamento('pdf', 'N') . ".\n";
    echo 'Seed: documento complementar do tipo para peticionamento ' . semearDocumentoComplementarPeticionamento('Acompanhamento Legislativo: Câmara dos Deputados', 'Ato') . ".\n";
    echo 'Seed: configuracao da Vinculacao de Responsavel Legal ' . semearConfiguracaoVinculacao('Acompanhamento Legislativo: Senado Federal', 'TESTE', 'Usuários Externos', 'Ato') . ".\n";
    echo 'Seed: hipoteses legais permitidas no Peticionamento ' . semearHipotesesLegaisPeticionamento() . ".\n";
    echo 'Seed: tipo de intimacao com resposta ' . semearTipoIntimacaoComResposta('E2E Exigência', 'E2E Regularização do Processo') . ".\n";
    echo 'Seed: tipo de documento para intimacao eletronica ' . semearSerieIntimacao('Ofício') . ".\n";
}

/**
 * Usuário externo liberado, com o termo de uso e a política de privacidade aceitos, que o teste do Peticionamento
 * usa para peticionar. O núcleo só grava a senha no cadastro do usuário pendente, que envia e-mail; a liberação vem depois.
 */
function semearUsuarioExterno(string $strEmail, string $strNome, string $strCpf, string $strSenha): string
{
    $objUsuarioRN = new UsuarioRN();

    $objUsuarioDTO = new UsuarioDTO();
    $objUsuarioDTO->setBolExclusaoLogica(false);
    $objUsuarioDTO->retNumIdUsuario();
    $objUsuarioDTO->setStrSigla($strEmail);
    $objUsuarioDTO->setStrStaTipo([UsuarioRN::$TU_EXTERNO, UsuarioRN::$TU_EXTERNO_PENDENTE], InfraDTO::$OPER_IN);
    if ($objUsuarioRN->consultarRN0489($objUsuarioDTO) !== null) {
        return 'ja existia';
    }

    $objOrgaoDTO = new OrgaoDTO();
    $objOrgaoDTO->retNumIdOrgao();
    $objOrgaoDTO->setStrSigla('ABC');
    $objOrgaoDTO = (new OrgaoRN())->consultarRN1352($objOrgaoDTO);

    $objUsuarioDTO = new UsuarioDTO();
    $objUsuarioDTO->setNumIdUsuario(null);
    $objUsuarioDTO->setStrStaTipo(UsuarioRN::$TU_EXTERNO_PENDENTE);
    $objUsuarioDTO->setNumIdOrgao($objOrgaoDTO->getNumIdOrgao());
    $objUsuarioDTO->setStrIdOrigem(null);
    $objUsuarioDTO->setStrSigla($strEmail);
    $objUsuarioDTO->setStrNome($strNome);
    $objUsuarioDTO->setDblCpfContato(InfraUtil::retirarFormatacao($strCpf));
    $objUsuarioDTO->setStrSenha($strSenha);
    $objUsuarioDTO->setStrSinAtivo('S');
    $objUsuarioDTO = $objUsuarioRN->cadastrarRN0487($objUsuarioDTO);

    $objUsuarioLiberadoDTO = new UsuarioDTO();
    $objUsuarioLiberadoDTO->setNumIdUsuario($objUsuarioDTO->getNumIdUsuario());
    $objUsuarioLiberadoDTO->setStrStaTipo(UsuarioRN::$TU_EXTERNO);
    $objUsuarioLiberadoDTO->setDthTermoUso(InfraData::getStrDataHoraAtual());
    $objUsuarioLiberadoDTO->setDthPoliticaPrivacidade(InfraData::getStrDataHoraAtual());
    $objUsuarioRN->alterarRN0488($objUsuarioLiberadoDTO);
    return 'cadastrado';
}

/**
 * Tipo para peticionamento que o teste do usuário externo usa: processo aberto em uma unidade, com o próprio
 * usuário externo como interessado, nível de acesso público e documento principal gerado no editor. Com
 * $bolIndicacaoPorCpfCnpj, o usuário externo indica os interessados por CPF ou CNPJ.
 */
function semearTipoProcessoPeticionamento(string $strTipoProcedimento, string $strSiglaUnidade, string $strSerie, bool $bolIndicacaoPorCpfCnpj = false): string
{
    $objTipoProcedimentoDTO = new TipoProcedimentoDTO();
    $objTipoProcedimentoDTO->retNumIdTipoProcedimento();
    $objTipoProcedimentoDTO->setStrNome($strTipoProcedimento);
    $objTipoProcedimentoDTO = (new TipoProcedimentoRN())->consultarRN0267($objTipoProcedimentoDTO);

    $objMdPetTipoProcessoRN = new MdPetTipoProcessoRN();

    $objMdPetTipoProcessoDTO = new MdPetTipoProcessoDTO();
    $objMdPetTipoProcessoDTO->retNumIdTipoProcessoPeticionamento();
    $objMdPetTipoProcessoDTO->setNumIdProcedimento($objTipoProcedimentoDTO->getNumIdTipoProcedimento());
    $objMdPetTipoProcessoDTO->setNumMaxRegistrosRetorno(1);
    if ($objMdPetTipoProcessoRN->listar($objMdPetTipoProcessoDTO) !== []) {
        return 'ja existia';
    }

    $objUnidadeDTO = new UnidadeDTO();
    $objUnidadeDTO->retNumIdUnidade();
    $objUnidadeDTO->setStrSigla($strSiglaUnidade);
    $objUnidadeDTO = (new UnidadeRN())->consultarRN0125($objUnidadeDTO);

    $objSerieDTO = new SerieDTO();
    $objSerieDTO->retNumIdSerie();
    $objSerieDTO->retStrStaAplicabilidade();
    $objSerieDTO->setStrNome($strSerie);
    $objSerieDTO = (new SerieRN())->consultarRN0644($objSerieDTO);

    $objMdPetTipoProcessoDTO = new MdPetTipoProcessoDTO();
    $objMdPetTipoProcessoDTO->setNumIdTipoProcessoPeticionamento(null);
    $objMdPetTipoProcessoDTO->setNumIdProcedimento($objTipoProcedimentoDTO->getNumIdTipoProcedimento());
    $objMdPetTipoProcessoDTO->setStrOrientacoes('Gravado pelo seed dos testes e2e.');
    $objMdPetTipoProcessoDTO->setStrSinIIProprioUsuarioExterno($bolIndicacaoPorCpfCnpj ? 'N' : 'S');
    $objMdPetTipoProcessoDTO->setStrSinIIIndicacaoDireta($bolIndicacaoPorCpfCnpj ? 'S' : 'N');
    $objMdPetTipoProcessoDTO->setStrSinIIIndicacaoDiretaCpfCnpj($bolIndicacaoPorCpfCnpj ? 'S' : 'N');
    $objMdPetTipoProcessoDTO->setStrSinIIIndicacaoDiretaContato('N');
    $objMdPetTipoProcessoDTO->setStrSinNaUsuarioExterno('N');
    $objMdPetTipoProcessoDTO->setStrSinNaPadrao('S');
    $objMdPetTipoProcessoDTO->setStrStaNivelAcesso(ProtocoloRN::$NA_PUBLICO);
    $objMdPetTipoProcessoDTO->setNumIdHipoteseLegal(null);
    $bolFormulario = $objSerieDTO->getStrStaAplicabilidade() === SerieRN::$TA_FORMULARIO;
    $objMdPetTipoProcessoDTO->setStrSinDocGerado($bolFormulario ? 'N' : 'S');
    $objMdPetTipoProcessoDTO->setStrSinDocExterno('N');
    $objMdPetTipoProcessoDTO->setStrSinDocFormulario($bolFormulario ? 'S' : 'N');
    $objMdPetTipoProcessoDTO->setNumIdSerie($objSerieDTO->getNumIdSerie());
    $objMdPetTipoProcessoDTO->setStrSinAtivo('S');
    $objMdPetTipoProcessoDTO = $objMdPetTipoProcessoRN->cadastrar($objMdPetTipoProcessoDTO);

    $objMdPetRelTpProcessoUnidDTO = new MdPetRelTpProcessoUnidDTO();
    $objMdPetRelTpProcessoUnidDTO->setNumIdTipoProcessoPeticionamento($objMdPetTipoProcessoDTO->getNumIdTipoProcessoPeticionamento());
    $objMdPetRelTpProcessoUnidDTO->setNumIdUnidade($objUnidadeDTO->getNumIdUnidade());
    $objMdPetRelTpProcessoUnidDTO->setStrStaTipoUnidade(MdPetTipoProcessoRN::$UNIDADE_UNICA);
    (new MdPetRelTpProcessoUnidRN())->cadastrar($objMdPetRelTpProcessoUnidDTO);
    return 'cadastrado';
}

/**
 * Orientações gerais dos tipos para peticionamento, com o menu Processo Novo exibido no acesso externo, como a tela
 * de administração grava. Sem elas, o usuário externo não vê o Processo Novo.
 */
function semearOrientacoesPeticionamento(): string
{
    $objMdPetTpProcessoOrientacoesRN = new MdPetTpProcessoOrientacoesRN();

    $objMdPetTpProcessoOrientacoesDTO = new MdPetTpProcessoOrientacoesDTO();
    $objMdPetTpProcessoOrientacoesDTO->retNumIdTipoProcessoOrientacoesPet();
    $objMdPetTpProcessoOrientacoesDTO->setNumIdTipoProcessoOrientacoesPet(MdPetTpProcessoOrientacoesRN::$ID_FIXO_TP_PROCESSO_ORIENTACOES);
    if ($objMdPetTpProcessoOrientacoesRN->listar($objMdPetTpProcessoOrientacoesDTO) !== []) {
        return 'ja existia';
    }

    $objConjuntoEstilosDTO = new ConjuntoEstilosDTO();
    $objConjuntoEstilosDTO->retNumIdConjuntoEstilos();
    $objConjuntoEstilosDTO->setStrSinUltimo('S');
    $objConjuntoEstilosDTO = (new ConjuntoEstilosRN())->consultar($objConjuntoEstilosDTO);

    $objMdPetTpProcessoOrientacoesDTO = new MdPetTpProcessoOrientacoesDTO();
    $objMdPetTpProcessoOrientacoesDTO->setNumIdTipoProcessoOrientacoesPet(MdPetTpProcessoOrientacoesRN::$ID_FIXO_TP_PROCESSO_ORIENTACOES);
    $objMdPetTpProcessoOrientacoesDTO->setStrOrientacoesGerais('<p>Gravado pelo seed dos testes e2e.</p>');
    $objMdPetTpProcessoOrientacoesDTO->setNumIdConjuntoEstilos($objConjuntoEstilosDTO->getNumIdConjuntoEstilos());
    $objMdPetTpProcessoOrientacoesDTO->setStrSinAtivoMenuExt('S');
    $objMdPetTpProcessoOrientacoesRN->cadastrar($objMdPetTpProcessoOrientacoesDTO);
    return 'cadastrado';
}

/**
 * Vinculação de pessoa jurídica com o usuário externo do seed como responsável legal ativo e sem documento de
 * vinculação, que o teste da tela Vinculações e Procurações Eletrônicas lista. Sem o documento, a tela encerrava com
 * erro ao montar o link de consulta.
 */
function semearVinculacaoSemDocumento(string $strRazaoSocial, string $strCnpj, string $strTipoContato, string $strEmailResponsavel): string
{
    $objContatoRN = new ContatoRN();

    $objContatoDTO = new ContatoDTO();
    $objContatoDTO->setBolExclusaoLogica(false);
    $objContatoDTO->retNumIdContato();
    $objContatoDTO->setStrCnpj(InfraUtil::retirarFormatacao($strCnpj));
    $objContatoDTO->setNumMaxRegistrosRetorno(1);
    if ($objContatoRN->consultarRN0324($objContatoDTO) !== null) {
        return 'ja existia';
    }

    $objUsuarioDTO = new UsuarioDTO();
    $objUsuarioDTO->retNumIdContato();
    $objUsuarioDTO->setStrSigla($strEmailResponsavel);
    $objUsuarioDTO->setStrStaTipo(UsuarioRN::$TU_EXTERNO);
    $objUsuarioDTO = (new UsuarioRN())->consultarRN0489($objUsuarioDTO);

    $objTipoContatoDTO = new TipoContatoDTO();
    $objTipoContatoDTO->retNumIdTipoContato();
    $objTipoContatoDTO->setStrNome($strTipoContato);
    $objTipoContatoDTO = (new TipoContatoRN())->consultarRN0336($objTipoContatoDTO);

    $objContatoPessoaJuridicaDTO = new ContatoDTO();
    $objContatoPessoaJuridicaDTO->setNumIdContato(null);
    $objContatoPessoaJuridicaDTO->setNumIdTipoContato($objTipoContatoDTO->getNumIdTipoContato());
    $objContatoPessoaJuridicaDTO->setStrNome($strRazaoSocial);
    $objContatoPessoaJuridicaDTO->setStrSigla($strCnpj);
    $objContatoPessoaJuridicaDTO->setStrCnpj(InfraUtil::retirarFormatacao($strCnpj));
    $objContatoPessoaJuridicaDTO->setStrStaNatureza(ContatoRN::$TN_PESSOA_JURIDICA);
    $objContatoPessoaJuridicaDTO->setStrSinEnderecoAssociado('N');
    $objContatoPessoaJuridicaDTO->setStrSinAtivo('S');
    $objContatoPessoaJuridicaDTO = $objContatoRN->cadastrarRN0322($objContatoPessoaJuridicaDTO);

    $objMdPetVinculoDTO = new MdPetVinculoDTO();
    $objMdPetVinculoDTO->setNumIdContato($objContatoPessoaJuridicaDTO->getNumIdContato());
    $objMdPetVinculoDTO->setDblIdProtocolo(null);
    $objMdPetVinculoDTO->setStrSinValidado('S');
    $objMdPetVinculoDTO->setStrSinWebService('N');
    $objMdPetVinculoDTO->setStrTpVinculo('J');
    $objMdPetVinculoDTO->setDthDataUltimaConsultaRFB(InfraData::getStrDataHoraAtual());
    $objMdPetVinculoDTO = (new MdPetVinculoRN())->cadastrar($objMdPetVinculoDTO);

    $objMdPetVincRepresentantDTO = new MdPetVincRepresentantDTO();
    $objMdPetVincRepresentantDTO->setNumIdMdPetVinculo($objMdPetVinculoDTO->getNumIdMdPetVinculo());
    $objMdPetVincRepresentantDTO->setNumIdContato($objUsuarioDTO->getNumIdContato());
    $objMdPetVincRepresentantDTO->setNumIdContatoOutorg($objUsuarioDTO->getNumIdContato());
    $objMdPetVincRepresentantDTO->setStrTipoRepresentante(MdPetVincRepresentantRN::$PE_RESPONSAVEL_LEGAL);
    $objMdPetVincRepresentantDTO->setStrStaEstado(MdPetVincRepresentantRN::$RP_ATIVO);
    $objMdPetVincRepresentantDTO->setDthDataCadastro(InfraData::getStrDataHoraAtual());
    (new MdPetVincRepresentantRN())->cadastrar($objMdPetVincRepresentantDTO);
    return 'cadastrado';
}

/**
 * Tipo de contato na lista de seleção de interessado, como a tela Tipos de Contatos Permitidos grava. O Validar da
 * indicação de interessado por CPF ou CNPJ procura o contato nos tipos dessa lista; a instalação não grava nenhum, e
 * sem ele a consulta falha.
 */
function semearTipoContatoSelecaoInteressado(string $strTipoContato): string
{
    $objTipoContatoDTO = new TipoContatoDTO();
    $objTipoContatoDTO->retNumIdTipoContato();
    $objTipoContatoDTO->setStrNome($strTipoContato);
    $objTipoContatoDTO = (new TipoContatoRN())->consultarRN0336($objTipoContatoDTO);

    $objMdPetTpCtxContatoRN = new MdPetTpCtxContatoRN();

    $objMdPetRelTpCtxContatoDTO = new MdPetRelTpCtxContatoDTO();
    $objMdPetRelTpCtxContatoDTO->retNumIdTipoContextoContato();
    $objMdPetRelTpCtxContatoDTO->setNumIdTipoContextoContato($objTipoContatoDTO->getNumIdTipoContato());
    $objMdPetRelTpCtxContatoDTO->setStrSinCadastroInteressado('N');
    $objMdPetRelTpCtxContatoDTO->setStrSinSelecaoInteressado('S');
    if ($objMdPetTpCtxContatoRN->listar($objMdPetRelTpCtxContatoDTO) !== []) {
        return 'ja existia';
    }

    // Como a tela: a lista de seleção vai com 'cadastro' => 'N'
    $objMdPetTpCtxContatoRN->cadastrarMultiplo([[$objTipoContatoDTO->getNumIdTipoContato(), 'cadastro' => 'N']]);
    return 'cadastrado';
}

/**
 * Procuração eletrônica especial revogada, de uma pessoa física para o usuário externo do seed, com o contato do
 * outorgante desativado depois da revogação. A desativação passa pela RN do núcleo e pela regra do módulo, que só
 * barra o contato com procuração ativa. A tela Procurações Eletrônicas do acesso externo encerrava com "Call to a
 * member function getStrCnpj() on null" (issue 261 do mod-sei-peticionamento).
 */
function semearProcuracaoDeOutorganteDesativado(string $strNomeOutorgante, string $strCpfOutorgante, string $strTipoContato, string $strEmailOutorgado): string
{
    $objContatoRN = new ContatoRN();

    $objContatoDTO = new ContatoDTO();
    $objContatoDTO->setBolExclusaoLogica(false);
    $objContatoDTO->retNumIdContato();
    $objContatoDTO->setDblCpf(InfraUtil::retirarFormatacao($strCpfOutorgante));
    $objContatoDTO->setNumMaxRegistrosRetorno(1);
    if ($objContatoRN->consultarRN0324($objContatoDTO) !== null) {
        return 'ja existia';
    }

    $objUsuarioDTO = new UsuarioDTO();
    $objUsuarioDTO->retNumIdContato();
    $objUsuarioDTO->setStrSigla($strEmailOutorgado);
    $objUsuarioDTO->setStrStaTipo(UsuarioRN::$TU_EXTERNO);
    $objUsuarioDTO = (new UsuarioRN())->consultarRN0489($objUsuarioDTO);

    $objTipoContatoDTO = new TipoContatoDTO();
    $objTipoContatoDTO->retNumIdTipoContato();
    $objTipoContatoDTO->setStrNome($strTipoContato);
    $objTipoContatoDTO = (new TipoContatoRN())->consultarRN0336($objTipoContatoDTO);

    $objContatoOutorganteDTO = new ContatoDTO();
    $objContatoOutorganteDTO->setNumIdContato(null);
    $objContatoOutorganteDTO->setNumIdTipoContato($objTipoContatoDTO->getNumIdTipoContato());
    $objContatoOutorganteDTO->setStrNome($strNomeOutorgante);
    $objContatoOutorganteDTO->setStrSigla($strCpfOutorgante);
    $objContatoOutorganteDTO->setDblCpf(InfraUtil::retirarFormatacao($strCpfOutorgante));
    $objContatoOutorganteDTO->setStrStaNatureza(ContatoRN::$TN_PESSOA_FISICA);
    $objContatoOutorganteDTO->setStrSinEnderecoAssociado('N');
    $objContatoOutorganteDTO->setStrSinAtivo('S');
    $objContatoOutorganteDTO = $objContatoRN->cadastrarRN0322($objContatoOutorganteDTO);

    $objMdPetVinculoDTO = new MdPetVinculoDTO();
    $objMdPetVinculoDTO->setNumIdContato($objContatoOutorganteDTO->getNumIdContato());
    $objMdPetVinculoDTO->setDblIdProtocolo(null);
    $objMdPetVinculoDTO->setStrSinValidado('S');
    $objMdPetVinculoDTO->setStrSinWebService('N');
    $objMdPetVinculoDTO->setStrTpVinculo('F');
    $objMdPetVinculoDTO = (new MdPetVinculoRN())->cadastrar($objMdPetVinculoDTO);

    $objMdPetVincRepresentantDTO = new MdPetVincRepresentantDTO();
    $objMdPetVincRepresentantDTO->setNumIdMdPetVinculo($objMdPetVinculoDTO->getNumIdMdPetVinculo());
    $objMdPetVincRepresentantDTO->setNumIdContato($objUsuarioDTO->getNumIdContato());
    $objMdPetVincRepresentantDTO->setNumIdContatoOutorg($objContatoOutorganteDTO->getNumIdContato());
    $objMdPetVincRepresentantDTO->setStrTipoRepresentante(MdPetVincRepresentantRN::$PE_PROCURADOR_ESPECIAL);
    $objMdPetVincRepresentantDTO->setStrStaEstado(MdPetVincRepresentantRN::$RP_REVOGADA);
    $objMdPetVincRepresentantDTO->setDthDataCadastro(InfraData::getStrDataHoraAtual());
    $objMdPetVincRepresentantDTO->setDthDataEncerramento(InfraData::getStrDataHoraAtual());
    (new MdPetVincRepresentantRN())->cadastrar($objMdPetVincRepresentantDTO);

    $objContatoDesativadoDTO = new ContatoDTO();
    $objContatoDesativadoDTO->setNumIdContato($objContatoOutorganteDTO->getNumIdContato());
    $objContatoRN->desativarRN0451([$objContatoDesativadoDTO]);
    return 'cadastrado';
}

/**
 * Tipo de processo do Peticionamento Interno que o teste do usuário interno usa: disponível na unidade, com o próprio
 * usuário como interessado e Documento Principal do tipo formulário, com um campo de texto e nível de acesso público.
 * O banco do SEI não traz tipo de documento de formulário, então o seed cria o formulário, o campo e o tipo de documento,
 * copiado do tipo de documento informado para herdar as demais opções do core.
 */
function semearTipoProcessoPeticionamentoInterno(string $strTipoProcedimento, string $strSiglaUnidade, string $strSerieBase, string $strNomeFormulario, string $strRotuloCampo): string
{
    $objTipoProcedimentoDTO = new TipoProcedimentoDTO();
    $objTipoProcedimentoDTO->retNumIdTipoProcedimento();
    $objTipoProcedimentoDTO->setStrNome($strTipoProcedimento);
    $objTipoProcedimentoDTO = (new TipoProcedimentoRN())->consultarRN0267($objTipoProcedimentoDTO);

    $objMdPetPiTpProcessoRN = new MdPetPiTpProcessoRN();

    $objMdPetPiTpProcessoDTO = new MdPetPiTpProcessoDTO();
    $objMdPetPiTpProcessoDTO->retNumIdMdPetPiTpProcesso();
    $objMdPetPiTpProcessoDTO->setNumIdTipoProcedimento($objTipoProcedimentoDTO->getNumIdTipoProcedimento());
    if ($objMdPetPiTpProcessoRN->listar($objMdPetPiTpProcessoDTO) !== []) {
        return 'ja existia';
    }

    $objSerieDTO = semearSerieFormulario($strSerieBase, $strNomeFormulario, $strRotuloCampo, 'e2e_observacao');

    $objUnidadeDTO = new UnidadeDTO();
    $objUnidadeDTO->retNumIdUnidade();
    $objUnidadeDTO->setStrSigla($strSiglaUnidade);
    $objUnidadeDTO = (new UnidadeRN())->consultarRN0125($objUnidadeDTO);

    $objMdPetPiDocPrincDTO = new MdPetPiDocPrincDTO();
    $objMdPetPiDocPrincDTO->setStrStaAplicabilidade(MdPetPiTpProcessoRN::$DOC_FORMULARIO);
    $objMdPetPiDocPrincDTO->setNumIdSerie($objSerieDTO->getNumIdSerie());
    $objMdPetPiDocPrincDTO->setDblIdProtocoloModelo(null);
    $objMdPetPiDocPrincDTO->setStrStaTipoNivelAcesso(MdPetPiTpProcessoRN::$TNA_PADRAO);
    $objMdPetPiDocPrincDTO->setStrStaNivelAcesso(ProtocoloRN::$NA_PUBLICO);
    $objMdPetPiDocPrincDTO->setNumIdHipoteseLegal(null);

    $objMdPetPiRelUnidadeDTO = new MdPetPiRelUnidadeDTO();
    $objMdPetPiRelUnidadeDTO->setNumIdUnidade($objUnidadeDTO->getNumIdUnidade());

    $objMdPetPiTpProcessoDTO = new MdPetPiTpProcessoDTO();
    $objMdPetPiTpProcessoDTO->setNumIdMdPetPiTpProcesso(null);
    $objMdPetPiTpProcessoDTO->setNumIdTipoProcedimento($objTipoProcedimentoDTO->getNumIdTipoProcedimento());
    $objMdPetPiTpProcessoDTO->setStrOrientacoes('<p>Gravado pelo seed dos testes e2e.</p>');
    $objMdPetPiTpProcessoDTO->setStrOrientacoesPosPet(null);
    $objMdPetPiTpProcessoDTO->setStrStaIndicacaoInteressado(MdPetPiTpProcessoRN::$II_INTERESSE_PESSOAL);
    $objMdPetPiTpProcessoDTO->setNumIdConjuntoEstilos(null);
    $objMdPetPiTpProcessoDTO->setStrSinAtivo('S');
    $objMdPetPiTpProcessoDTO->setObjObjMdPetPiDocPrincDTO($objMdPetPiDocPrincDTO);
    $objMdPetPiTpProcessoDTO->setArrObjMdPetPiAnexoObrigDTO([]);
    $objMdPetPiTpProcessoDTO->setArrObjMdPetPiDocAutoDTO([]);
    $objMdPetPiTpProcessoDTO->setArrObjMdPetPiRelOrgaoDTO([]);
    $objMdPetPiTpProcessoDTO->setArrObjMdPetPiRelUnidadeDTO([$objMdPetPiRelUnidadeDTO]);
    $objMdPetPiTpProcessoRN->cadastrar($objMdPetPiTpProcessoDTO);
    return 'cadastrado';
}

function semearTipoProcessoComFormularioExterno(string $strNome, string $strRotuloCampo, string $strNomeCampo): string
{
    $objTipoRN = new TipoProcedimentoRN();
    $objTipoDTO = new TipoProcedimentoDTO();
    $objTipoDTO->retNumIdTipoProcedimento();
    $objTipoDTO->setStrNome($strNome);
    if ($objTipoRN->consultarRN0267($objTipoDTO) === null) {
        $objTipoDTO = new TipoProcedimentoDTO();
        $objTipoDTO->retTodos();
        $objTipoDTO->setStrNome('Acompanhamento Legislativo: Senado Federal');
        $objTipoDTO = $objTipoRN->consultarRN0267($objTipoDTO);
        $objAssuntoDTO = new RelTipoProcedimentoAssuntoDTO();
        $objAssuntoDTO->retNumIdAssunto();
        $objAssuntoDTO->retNumSequencia();
        $objAssuntoDTO->setNumIdTipoProcedimento($objTipoDTO->getNumIdTipoProcedimento());
        $arrAssuntos = (new RelTipoProcedimentoAssuntoRN())->listarRN0192($objAssuntoDTO);

        $objTipoDTO->setNumIdTipoProcedimento(null);
        $objTipoDTO->setStrNome($strNome);
        $objTipoDTO->setArrObjRelTipoProcedimentoAssuntoDTO($arrAssuntos);
        $objTipoDTO->setArrObjTipoProcedRestricaoDTO([]);
        $objNivelDTO = new NivelAcessoPermitidoDTO();
        $objNivelDTO->setStrStaNivelAcesso(ProtocoloRN::$NA_PUBLICO);
        $objTipoDTO->setArrObjNivelAcessoPermitidoDTO([$objNivelDTO]);
        $objTipoRN->cadastrarRN0265($objTipoDTO);
    }

    semearSerieFormulario('Despacho', $strNome, $strRotuloCampo, $strNomeCampo);
    return semearTipoProcessoPeticionamento($strNome, 'TESTE', $strNome);
}

function semearSerieFormulario(string $strSerieBase, string $strNomeFormulario, string $strRotuloCampo, string $strNomeCampo): SerieDTO
{
    $objSerieRN = new SerieRN();
    $objSerieDTO = new SerieDTO();
    $objSerieDTO->retNumIdSerie();
    $objSerieDTO->setStrNome($strNomeFormulario);
    $objSerieDTO = $objSerieRN->consultarRN0644($objSerieDTO);
    if ($objSerieDTO !== null) {
        return $objSerieDTO;
    }

    $objTipoFormularioDTO = new TipoFormularioDTO();
    $objTipoFormularioDTO->setNumIdTipoFormulario(null);
    $objTipoFormularioDTO->setStrNome($strNomeFormulario);
    $objTipoFormularioDTO->setStrDescricao('Gravado pelo seed dos testes e2e.');
    $objTipoFormularioDTO->setStrSinAtivo('S');
    $objTipoFormularioDTO = (new TipoFormularioRN())->cadastrar($objTipoFormularioDTO);

    $objAtributoDTO = new AtributoDTO();
    $objAtributoDTO->setNumIdAtributo(null);
    $objAtributoDTO->setNumIdTipoFormulario($objTipoFormularioDTO->getNumIdTipoFormulario());
    $objAtributoDTO->setStrNome($strNomeCampo);
    $objAtributoDTO->setStrRotulo($strRotuloCampo);
    $objAtributoDTO->setStrStaTipo(AtributoRN::$TA_TEXTO_SIMPLES);
    $objAtributoDTO->setStrSinObrigatorio('N');
    $objAtributoDTO->setStrValorMinimo(null);
    $objAtributoDTO->setStrValorMaximo(null);
    $objAtributoDTO->setStrValorPadrao(null);
    $objAtributoDTO->setNumTamanho(250);
    $objAtributoDTO->setNumLinhas(null);
    $objAtributoDTO->setNumDecimais(null);
    $objAtributoDTO->setStrMascara(null);
    $objAtributoDTO->setNumOrdem(1);
    $objAtributoDTO->setStrSinAtivo('S');
    $objAtributoDTO->setArrObjDominioDTO([]);
    (new AtributoRN())->cadastrarRN0113($objAtributoDTO);

    $objSerieDTO = new SerieDTO();
    $objSerieDTO->retTodos();
    $objSerieDTO->setStrNome($strSerieBase);
    $objSerieDTO = $objSerieRN->consultarRN0644($objSerieDTO);
    $objSerieDTO->setNumIdSerie(null);
    $objSerieDTO->setStrNome($strNomeFormulario);
    $objSerieDTO->setStrDescricao('Gravado pelo seed dos testes e2e.');
    $objSerieDTO->setStrStaAplicabilidade(SerieRN::$TA_FORMULARIO);
    $objSerieDTO->setNumIdTipoFormulario($objTipoFormularioDTO->getNumIdTipoFormulario());
    $objSerieDTO->setNumIdModelo(null);
    $objSerieDTO->setNumIdModeloEdoc(null);
    $objSerieDTO->setArrObjRelSerieAssuntoDTO([]);
    $objSerieDTO->setArrObjSerieRestricaoDTO([]);
    $objSerieDTO->setArrObjRelSerieVeiculoPublicacaoDTO([]);
    return $objSerieRN->cadastrarRN0642($objSerieDTO);
}

/**
 * Critério para Intercorrente do tipo de processo, com o nível de acesso indicado pelo usuário externo entre os
 * permitidos. Com critério próprio ('N'), o Intercorrente entra no processo indicado; o critério padrão ('S') vale para
 * os tipos sem critério próprio e abre um processo relacionado deste tipo.
 */
function semearCriterioIntercorrente(string $strTipoProcedimento, string $strSinCriterioPadrao): string
{
    $objTipoProcedimentoDTO = new TipoProcedimentoDTO();
    $objTipoProcedimentoDTO->retNumIdTipoProcedimento();
    $objTipoProcedimentoDTO->setStrNome($strTipoProcedimento);
    $objTipoProcedimentoDTO = (new TipoProcedimentoRN())->consultarRN0267($objTipoProcedimentoDTO);

    $objMdPetCriterioRN = new MdPetCriterioRN();

    $objMdPetCriterioDTO = new MdPetCriterioDTO();
    $objMdPetCriterioDTO->retNumIdCriterioIntercorrentePeticionamento();
    $objMdPetCriterioDTO->setNumIdTipoProcedimento($objTipoProcedimentoDTO->getNumIdTipoProcedimento());
    $objMdPetCriterioDTO->setStrSinCriterioPadrao($strSinCriterioPadrao);
    $objMdPetCriterioDTO->setNumMaxRegistrosRetorno(1);
    if ($objMdPetCriterioRN->listar($objMdPetCriterioDTO) !== []) {
        return 'ja existia';
    }

    $objMdPetCriterioDTO = new MdPetCriterioDTO();
    $objMdPetCriterioDTO->setNumIdCriterioIntercorrentePeticionamento(null);
    $objMdPetCriterioDTO->setNumIdTipoProcedimento($objTipoProcedimentoDTO->getNumIdTipoProcedimento());
    $objMdPetCriterioDTO->setStrStaNivelAcesso('1');
    $objMdPetCriterioDTO->setStrStaTipoNivelAcesso(null);
    $objMdPetCriterioDTO->setNumIdHipoteseLegal(null);
    $objMdPetCriterioDTO->setStrSinIntercorrenteSigiloso('S');
    $objMdPetCriterioDTO->setStrSinAtivo('S');

    // Como a administração: o cadastrar grava sempre o critério próprio; o padrão só pelo cadastrarPadrao
    if ($strSinCriterioPadrao === 'S') {
        $objMdPetCriterioRN->cadastrarPadrao($objMdPetCriterioDTO);
        return 'cadastrado';
    }

    $objMdPetCriterioRN->cadastrar($objMdPetCriterioDTO);
    return 'cadastrado';
}

/**
 * Extensão de arquivo que o usuário externo pode enviar, no Documento Principal ('S') ou nos demais documentos ('N'),
 * como a tela de administração grava.
 */
function semearExtensaoPeticionamento(string $strExtensao, string $strSinPrincipal): string
{
    $objArquivoExtensaoDTO = new ArquivoExtensaoDTO();
    $objArquivoExtensaoDTO->retNumIdArquivoExtensao();
    $objArquivoExtensaoDTO->setStrExtensao($strExtensao);
    $objArquivoExtensaoDTO = (new ArquivoExtensaoRN())->consultar($objArquivoExtensaoDTO);

    $objMdPetExtensoesArquivoRN = new MdPetExtensoesArquivoRN();

    $objMdPetExtensoesArquivoDTO = new MdPetExtensoesArquivoDTO();
    $objMdPetExtensoesArquivoDTO->retNumIdExtensaoArquivoPerm();
    $objMdPetExtensoesArquivoDTO->setNumIdArquivoExtensao($objArquivoExtensaoDTO->getNumIdArquivoExtensao());
    $objMdPetExtensoesArquivoDTO->setStrSinPrincipal($strSinPrincipal);
    if ($objMdPetExtensoesArquivoRN->listar($objMdPetExtensoesArquivoDTO) !== []) {
        return 'ja existia';
    }

    $objMdPetExtensoesArquivoDTO = new MdPetExtensoesArquivoDTO();
    $objMdPetExtensoesArquivoDTO->setNumIdExtensaoArquivoPerm(null);
    $objMdPetExtensoesArquivoDTO->setNumIdArquivoExtensao($objArquivoExtensaoDTO->getNumIdArquivoExtensao());
    $objMdPetExtensoesArquivoDTO->setStrSinPrincipal($strSinPrincipal);
    $objMdPetExtensoesArquivoDTO->setStrSinAtivo('S');
    $objMdPetExtensoesArquivoRN->cadastrar([$objMdPetExtensoesArquivoDTO]);
    return 'cadastrado';
}

/**
 * Tipo de documento que o usuário externo anexa como Documento Complementar no tipo para peticionamento informado, como
 * a tela de administração grava. Sem ele, o Processo Novo não mostra a área de Documentos Complementares.
 */
function semearDocumentoComplementarPeticionamento(string $strTipoProcedimento, string $strSerie): string
{
    $objTipoProcedimentoDTO = new TipoProcedimentoDTO();
    $objTipoProcedimentoDTO->retNumIdTipoProcedimento();
    $objTipoProcedimentoDTO->setStrNome($strTipoProcedimento);
    $objTipoProcedimentoDTO = (new TipoProcedimentoRN())->consultarRN0267($objTipoProcedimentoDTO);

    $objMdPetTipoProcessoDTO = new MdPetTipoProcessoDTO();
    $objMdPetTipoProcessoDTO->retNumIdTipoProcessoPeticionamento();
    $objMdPetTipoProcessoDTO->setNumIdProcedimento($objTipoProcedimentoDTO->getNumIdTipoProcedimento());
    $objMdPetTipoProcessoDTO = (new MdPetTipoProcessoRN())->listar($objMdPetTipoProcessoDTO)[0];

    $objMdPetRelTpProcSerieRN = new MdPetRelTpProcSerieRN();

    $objMdPetRelTpProcSerieDTO = new MdPetRelTpProcSerieDTO();
    $objMdPetRelTpProcSerieDTO->retNumIdRelTipoProcessoSeriePeticionamento();
    $objMdPetRelTpProcSerieDTO->setNumIdTipoProcessoPeticionamento($objMdPetTipoProcessoDTO->getNumIdTipoProcessoPeticionamento());
    $objMdPetRelTpProcSerieDTO->setStrStaTipoDoc(MdPetRelTpProcSerieRN::$DOC_COMPLEMENTAR);
    if ($objMdPetRelTpProcSerieRN->listar($objMdPetRelTpProcSerieDTO) !== []) {
        return 'ja existia';
    }

    $objSerieDTO = new SerieDTO();
    $objSerieDTO->retNumIdSerie();
    $objSerieDTO->setStrNome($strSerie);
    $objSerieDTO = (new SerieRN())->consultarRN0644($objSerieDTO);

    $objMdPetRelTpProcSerieDTO = new MdPetRelTpProcSerieDTO();
    $objMdPetRelTpProcSerieDTO->setNumIdRelTipoProcessoSeriePeticionamento(null);
    $objMdPetRelTpProcSerieDTO->setNumIdTipoProcessoPeticionamento($objMdPetTipoProcessoDTO->getNumIdTipoProcessoPeticionamento());
    $objMdPetRelTpProcSerieDTO->setNumIdSerie($objSerieDTO->getNumIdSerie());
    $objMdPetRelTpProcSerieDTO->setStrStaTipoDoc(MdPetRelTpProcSerieRN::$DOC_COMPLEMENTAR);
    $objMdPetRelTpProcSerieRN->cadastrar($objMdPetRelTpProcSerieDTO);
    return 'cadastrado';
}

/**
 * Configuração da Vinculação de Responsável Legal, como a tela de administração grava: tipo de processo da pessoa jurídica
 * e da pessoa física, consulta de CNPJ sem webservice, tipo de interessado e tipo de documento dos atos constitutivos.
 * Sem ela, o usuário externo não vê o menu da Vinculação nem preenche o formulário.
 */
function semearConfiguracaoVinculacao(string $strTipoProcedimento, string $strSiglaUnidade, string $strTipoContato, string $strSerie): string
{
    $objMdPetVincTpProcessoRN = new MdPetVincTpProcessoRN();

    $objMdPetVincTpProcessoDTO = new MdPetVincTpProcessoDTO();
    $objMdPetVincTpProcessoDTO->retNumIdMdPetVincTpProcesso();
    $objMdPetVincTpProcessoDTO->setNumMaxRegistrosRetorno(1);
    if ($objMdPetVincTpProcessoRN->listar($objMdPetVincTpProcessoDTO) !== []) {
        return 'ja existia';
    }

    $objTipoProcedimentoDTO = new TipoProcedimentoDTO();
    $objTipoProcedimentoDTO->retNumIdTipoProcedimento();
    $objTipoProcedimentoDTO->setStrNome($strTipoProcedimento);
    $objTipoProcedimentoDTO = (new TipoProcedimentoRN())->consultarRN0267($objTipoProcedimentoDTO);

    $objUnidadeDTO = new UnidadeDTO();
    $objUnidadeDTO->retNumIdUnidade();
    $objUnidadeDTO->setStrSigla($strSiglaUnidade);
    $objUnidadeDTO = (new UnidadeRN())->consultarRN0125($objUnidadeDTO);

    foreach (['J' => '@razao_social@ (@cnpj@)', 'F' => '@nome@'] as $strTipoVinculo => $strEspecificacao) {
        $objMdPetVincTpProcessoDTO = new MdPetVincTpProcessoDTO();
        $objMdPetVincTpProcessoDTO->setNumIdTipoProcedimento($objTipoProcedimentoDTO->getNumIdTipoProcedimento());
        $objMdPetVincTpProcessoDTO->setNumIdUnidade($objUnidadeDTO->getNumIdUnidade());
        $objMdPetVincTpProcessoDTO->setNumIdHipoteseLegal(null);
        $objMdPetVincTpProcessoDTO->setStrOrientacoes('Gravado pelo seed dos testes e2e.');
        $objMdPetVincTpProcessoDTO->setStrSinNaUsuarioExterno('N');
        $objMdPetVincTpProcessoDTO->setStrSinNaPadrao('S');
        $objMdPetVincTpProcessoDTO->setStrStaNivelAcesso(ProtocoloRN::$NA_PUBLICO);
        $objMdPetVincTpProcessoDTO->setStrSinAtivo('S');
        $objMdPetVincTpProcessoDTO->setStrEspecificacao($strEspecificacao);
        $objMdPetVincTpProcessoDTO->setStrTipoVinculo($strTipoVinculo);
        $objMdPetVincTpProcessoRN->cadastrar($objMdPetVincTpProcessoDTO);
    }

    $objMdPetIntegracaoDTO = new MdPetIntegracaoDTO();
    $objMdPetIntegracaoDTO->setNumIdMdPetIntegracao(null);
    $objMdPetIntegracaoDTO->setNumIdMdPetIntegFuncionalid(MdPetIntegFuncionalidRN::$ID_FUNCIONALIDADE_CNPJ_RECEITA_FEDERAL);
    $objMdPetIntegracaoDTO->setStrNome('E2E Consulta de CNPJ');
    $objMdPetIntegracaoDTO->setStrStaUtilizarWs('N');
    $objMdPetIntegracaoDTO->setStrSinAtivo('S');
    (new MdPetIntegracaoRN())->cadastrar($objMdPetIntegracaoDTO);

    $objTipoContatoDTO = new TipoContatoDTO();
    $objTipoContatoDTO->retNumIdTipoContato();
    $objTipoContatoDTO->setStrNome($strTipoContato);
    $objTipoContatoDTO = (new TipoContatoRN())->consultarRN0336($objTipoContatoDTO);

    $objMdPetRelTpCtxContatoDTO = new MdPetRelTpCtxContatoDTO();
    $objMdPetRelTpCtxContatoDTO->setNumIdTipoContextoPeticionamento(null);
    $objMdPetRelTpCtxContatoDTO->setNumIdTipoContextoContato($objTipoContatoDTO->getNumIdTipoContato());
    $objMdPetRelTpCtxContatoDTO->setStrSinCadastroInteressado('S');
    $objMdPetRelTpCtxContatoDTO->setStrSinSelecaoInteressado('S');
    (new MdPetTpCtxContatoRN())->cadastrar([$objMdPetRelTpCtxContatoDTO]);

    $objSerieDTO = new SerieDTO();
    $objSerieDTO->retNumIdSerie();
    $objSerieDTO->setStrNome($strSerie);
    $objSerieDTO = (new SerieRN())->consultarRN0644($objSerieDTO);

    $objMdPetVincRelSerieDTO = new MdPetVincRelSerieDTO();
    $objMdPetVincRelSerieDTO->setNumIdMdPetVincRelSerie(null);
    $objMdPetVincRelSerieDTO->setNumIdMdPetVincTpProcesso(MdPetVincTpProcessoRN::$ID_FIXO_MD_PET_VINCULO_USU_EXT);
    $objMdPetVincRelSerieDTO->setNumIdSerie($objSerieDTO->getNumIdSerie());
    $objMdPetVincRelSerieDTO->setStrSinObrigatorio('S');
    (new MdPetVincRelSerieRN())->cadastrar([$objMdPetVincRelSerieDTO]);
    return 'cadastrado';
}

/**
 * Hipóteses legais que o usuário externo pode escolher para documento Restrito, como a tela Hipóteses Legais Permitidas
 * grava: todas as hipóteses ativas do nível Restrito. Sem elas, a lista de hipóteses do peticionamento fica vazia.
 */
function semearHipotesesLegaisPeticionamento(): string
{
    $objMdPetHipoteseLegalRN = new MdPetHipoteseLegalRN();
    if ($objMdPetHipoteseLegalRN->contar(new MdPetHipoteseLegalDTO()) > 0) {
        return 'ja existia';
    }

    $objHipoteseLegalDTO = new HipoteseLegalDTO();
    $objHipoteseLegalDTO->retNumIdHipoteseLegal();
    $objHipoteseLegalDTO->setStrStaNivelAcesso(ProtocoloRN::$NA_RESTRITO);
    $objHipoteseLegalDTO->setStrSinAtivo('S');

    $arrObjMdPetHipoteseLegalDTO = [];
    foreach ((new HipoteseLegalRN())->listar($objHipoteseLegalDTO) as $objHipoteseLegalRestritoDTO) {
        $objMdPetHipoteseLegalDTO = new MdPetHipoteseLegalDTO();
        $objMdPetHipoteseLegalDTO->setNumIdHipoteseLegalPeticionamento($objHipoteseLegalRestritoDTO->getNumIdHipoteseLegal());
        $arrObjMdPetHipoteseLegalDTO[] = $objMdPetHipoteseLegalDTO;
    }

    $objMdPetHipoteseLegalRN->cadastrar($arrObjMdPetHipoteseLegalDTO);
    return 'cadastrado';
}

/**
 * Tipo de intimação que exige resposta, com um tipo de resposta de 15 dias corridos, como as telas Tipos de Resposta e
 * Tipos de Intimação Eletrônica gravam. O usuário interno escolhe os dois ao gerar a intimação para o usuário externo.
 */
function semearTipoIntimacaoComResposta(string $strTipoIntimacao, string $strTipoResposta): string
{
    $objMdPetIntTipoIntimacaoRN = new MdPetIntTipoIntimacaoRN();

    $objMdPetIntTipoIntimacaoDTO = new MdPetIntTipoIntimacaoDTO();
    $objMdPetIntTipoIntimacaoDTO->retNumIdMdPetIntTipoIntimacao();
    $objMdPetIntTipoIntimacaoDTO->setStrNome($strTipoIntimacao);
    if ($objMdPetIntTipoIntimacaoRN->listar($objMdPetIntTipoIntimacaoDTO) !== []) {
        return 'ja existia';
    }

    $objMdPetIntTipoRespDTO = new MdPetIntTipoRespDTO();
    $objMdPetIntTipoRespDTO->setNumIdMdPetIntTipoResp(null);
    $objMdPetIntTipoRespDTO->setStrNome($strTipoResposta);
    $objMdPetIntTipoRespDTO->setStrTipoPrazoExterno('D');
    $objMdPetIntTipoRespDTO->setNumValorPrazoExterno(15);
    $objMdPetIntTipoRespDTO->setStrTipoDia('C');
    $objMdPetIntTipoRespDTO->setStrTipoRespostaAceita('E');
    $objMdPetIntTipoRespDTO->setStrSinAtivo('S');
    // A RN confere o tipo de dia no formulário da tela, e não no DTO
    $_POST['rdTipoDia'] = 'C';
    $objMdPetIntTipoRespDTO = (new MdPetIntTipoRespRN())->cadastrar($objMdPetIntTipoRespDTO);
    unset($_POST['rdTipoDia']);

    $objMdPetIntTipoIntimacaoDTO = new MdPetIntTipoIntimacaoDTO();
    $objMdPetIntTipoIntimacaoDTO->setNumIdMdPetIntTipoIntimacao(null);
    $objMdPetIntTipoIntimacaoDTO->setStrNome($strTipoIntimacao);
    $objMdPetIntTipoIntimacaoDTO->setStrTipoRespostaAceita('E');
    $objMdPetIntTipoIntimacaoDTO->setStrSinAtivo('S');
    $objMdPetIntTipoIntimacaoDTO->setArrObjRelIntRespostaDTO([$objMdPetIntTipoRespDTO->getNumIdMdPetIntTipoResp()]);
    $objMdPetIntTipoIntimacaoRN->cadastrar($objMdPetIntTipoIntimacaoDTO);
    return 'cadastrado';
}

/**
 * Tipo de documento que o usuário interno pode usar como Documento Principal de intimação eletrônica, como a tela Tipos
 * de Documentos para Intimação Eletrônica grava. Sem ele, o documento assinado não mostra a ação Gerar Intimação
 * Eletrônica.
 */
function semearSerieIntimacao(string $strSerie): string
{
    $objSerieDTO = new SerieDTO();
    $objSerieDTO->retNumIdSerie();
    $objSerieDTO->setStrNome($strSerie);
    $objSerieDTO = (new SerieRN())->consultarRN0644($objSerieDTO);

    $objMdPetIntSerieRN = new MdPetIntSerieRN();

    $objMdPetIntSerieDTO = new MdPetIntSerieDTO();
    $objMdPetIntSerieDTO->retNumIdSerie();
    $objMdPetIntSerieDTO->setNumIdSerie($objSerieDTO->getNumIdSerie());
    if ($objMdPetIntSerieRN->listar($objMdPetIntSerieDTO) !== []) {
        return 'ja existia';
    }

    $objMdPetIntSerieDTO = new MdPetIntSerieDTO();
    $objMdPetIntSerieDTO->setNumIdSerie($objSerieDTO->getNumIdSerie());
    $objMdPetIntSerieRN->cadastrar([$objMdPetIntSerieDTO]);
    return 'cadastrado';
}
