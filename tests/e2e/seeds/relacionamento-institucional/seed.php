<?php

/**
 * Seed do módulo Controle de Demandas nos testes e2e. Carregado pelo tests/e2e/seed.php, que chama primeiro a
 * instalação de todos os módulos e depois os cadastros de cada um.
 */

/**
 * Instala o módulo pelos scripts oficiais de versão do SIP e do SEI.
 */
function instalarControleDemandas(): void
{
    instalarModulo('Controle de Demandas', [
        'printf "%s\n%s\n\n" "$SIP_DATABASE_USER_SCRIPT" "$SIP_DATABASE_PASSWORD_SCRIPT" | php /opt/sip/scripts/sip_atualizar_versao_modulo_relacionamento_institucional.php',
        'printf "%s\n%s\n\n" "$SEI_DATABASE_USER_SCRIPT" "$SEI_DATABASE_PASSWORD_SCRIPT" | php /opt/sei/scripts/sei_atualizar_versao_modulo_relacionamento_institucional.php',
    ]);
}

/**
 * Cadastra os registros que os testes do módulo leem.
 */
function semearControleDemandas(): void
{
    echo 'Seed: Controle de Demandas ' . semearCadastroControleDemandas('E2E Controle de Demandas', 'teste', 'TESTE', 'Acompanhamento Legislativo: Senado Federal', 'Despacho') . ".\n";
}

/**
 * Controle de Demandas que os testes do módulo abrem: Tipo de Controle de Demanda na unidade, no tipo de processo e
 * na série, Classificação por Tema e processo com um documento já cadastrado no Controle de Demandas. O número do
 * processo é gerado na hora, e o teste acha o processo pela especificação, que é o nome do Tipo de Controle.
 */
function semearCadastroControleDemandas(string $strNome, string $strSiglaUsuario, string $strSiglaUnidade, string $strTipoProcedimento, string $strSerie): string
{
    $objTipoControleDemandaRN = MdRiTipoControleDemandaRN::getInstance();

    $objTipoControleDemandaDTO = new MdRiTipoControleDemandaDTO();
    $objTipoControleDemandaDTO->retNumIdTipoControleDemanda();
    $objTipoControleDemandaDTO->setStrNome($strNome);
    if ($objTipoControleDemandaRN->listar($objTipoControleDemandaDTO) !== []) {
        return 'ja existia';
    }

    $objUsuarioDTO = new UsuarioDTO();
    $objUsuarioDTO->retNumIdUsuario();
    $objUsuarioDTO->setStrSigla($strSiglaUsuario);
    $objUsuarioDTO->setStrStaTipo(UsuarioRN::$TU_SIP);
    $objUsuarioDTO = (new UsuarioRN())->consultarRN0489($objUsuarioDTO);

    $objUnidadeDTO = new UnidadeDTO();
    $objUnidadeDTO->retNumIdUnidade();
    $objUnidadeDTO->setStrSigla($strSiglaUnidade);
    $objUnidadeDTO = (new UnidadeRN())->consultarRN0125($objUnidadeDTO);

    $objTipoProcedimentoDTO = new TipoProcedimentoDTO();
    $objTipoProcedimentoDTO->retNumIdTipoProcedimento();
    $objTipoProcedimentoDTO->setStrNome($strTipoProcedimento);
    $objTipoProcedimentoDTO = (new TipoProcedimentoRN())->consultarRN0267($objTipoProcedimentoDTO);

    $objSerieDTO = new SerieDTO();
    $objSerieDTO->retNumIdSerie();
    $objSerieDTO->setStrNome($strSerie);
    $objSerieDTO = (new SerieRN())->consultarRN0644($objSerieDTO);

    // O processo e o cadastro levam o usuário e a unidade do teste.
    SessaoSEI::getInstance()->simularLogin(null, null, $objUsuarioDTO->getNumIdUsuario(), $objUnidadeDTO->getNumIdUnidade());

    $objRelUnidadeDTO = new MdRiRelTipoControleDemandaUnidadeDTO();
    $objRelUnidadeDTO->setNumIdUnidade($objUnidadeDTO->getNumIdUnidade());
    $objRelProcessoDTO = new MdRiRelTipoControleDemandaProcessoDTO();
    $objRelProcessoDTO->setNumIdTipoProcedimento($objTipoProcedimentoDTO->getNumIdTipoProcedimento());
    $objRelDocumentoDTO = new MdRiRelTipoControleDemandaDocumentoDTO();
    $objRelDocumentoDTO->setNumIdSerie($objSerieDTO->getNumIdSerie());

    $objTipoControleDemandaDTO = new MdRiTipoControleDemandaDTO();
    $objTipoControleDemandaDTO->setNumIdTipoControleDemanda(null);
    $objTipoControleDemandaDTO->setStrNome($strNome);
    $objTipoControleDemandaDTO->setStrDescricao('Gravado pelo seed dos testes e2e.');
    // A tela de administração exige a Data de Corte.
    $objTipoControleDemandaDTO->setDthDataCorte('01/01/2020 00:00:00');
    $objTipoControleDemandaDTO->setStrSinAtivo('S');
    $objTipoControleDemandaDTO->setStrExibirPendencia('S');
    $objTipoControleDemandaDTO->setArrObjUnidadesDTO([$objRelUnidadeDTO]);
    $objTipoControleDemandaDTO->setArrObjProcessosDTO([$objRelProcessoDTO]);
    $objTipoControleDemandaDTO->setArrObjDocumentosDTO([$objRelDocumentoDTO]);
    $objTipoControleDemandaDTO->setArrObjGestoresDTO([]);
    $objTipoControleDemandaDTO->setArrObjContatosDTO([]);
    $numIdTipoControleDemanda = (int)$objTipoControleDemandaRN->cadastrar($objTipoControleDemandaDTO)->getNumIdTipoControleDemanda();

    // A Classificação por Tema é obrigatória no cadastro.
    $objClassificacaoTemaDTO = new MdRiClassificacaoTemaDTO();
    $objClassificacaoTemaDTO->setNumIdClassificacaoTemaRelacionamentoInstitucional(null);
    $objClassificacaoTemaDTO->setNumIdTipoControleDemanda($numIdTipoControleDemanda);
    $objClassificacaoTemaDTO->setStrClassificacaoTema('E2E Tema');
    $objClassificacaoTemaDTO->setArrObjRelSubtemaDTO([]);
    $objClassificacaoTemaDTO = (new MdRiClassificacaoTemaRN())->cadastrar($objClassificacaoTemaDTO);

    $objProcedimentoAPI = new ProcedimentoAPI();
    $objProcedimentoAPI->setIdTipoProcedimento($objTipoProcedimentoDTO->getNumIdTipoProcedimento());
    $objProcedimentoAPI->setEspecificacao($strNome);
    $objProcedimentoAPI->setAssuntos([]);
    $objProcedimentoAPI->setInteressados([]);
    $objProcedimentoAPI->setNivelAcesso(ProtocoloRN::$NA_PUBLICO);

    $objDocumentoAPI = new DocumentoAPI();
    $objDocumentoAPI->setTipo(ProtocoloRN::$TP_DOCUMENTO_GERADO);
    $objDocumentoAPI->setIdSerie($objSerieDTO->getNumIdSerie());
    $objDocumentoAPI->setConteudo(base64_encode('<p>Gravado pelo seed dos testes e2e.</p>'));
    $objDocumentoAPI->setNivelAcesso(ProtocoloRN::$NA_PUBLICO);

    $objEntradaGerarProcedimentoAPI = new EntradaGerarProcedimentoAPI();
    $objEntradaGerarProcedimentoAPI->setProcedimento($objProcedimentoAPI);
    $objEntradaGerarProcedimentoAPI->setDocumentos([$objDocumentoAPI]);
    $objSaidaGerarProcedimentoAPI = (new SeiRN())->gerarProcedimento($objEntradaGerarProcedimentoAPI);
    $dblIdDocumento = $objSaidaGerarProcedimentoAPI->getRetornoInclusaoDocumentos()[0]->getIdDocumento();

    $objRelDocumentoCadastroDTO = new MdRiRelCadastroDocumentoDTO();
    $objRelDocumentoCadastroDTO->setDblIdDocumento($dblIdDocumento);
    $objRelTemaCadastroDTO = new MdRiRelCadastroClassificacaoTemaDTO();
    $objRelTemaCadastroDTO->setNumIdClassificacaoTema($objClassificacaoTemaDTO->getNumIdClassificacaoTemaRelacionamentoInstitucional());
    $objRelTemaCadastroDTO->setNumIdSubtema(null);

    $objCadastroDTO = new MdRiCadastroDTO();
    $objCadastroDTO->setNumIdMdRiCadastro(null);
    $objCadastroDTO->setDthDataCriacao(InfraData::getStrDataHoraAtual());
    $objCadastroDTO->setDblIdProcedimento($objSaidaGerarProcedimentoAPI->getIdProcedimento());
    $objCadastroDTO->setDblIdDocumento($dblIdDocumento);
    $objCadastroDTO->setNumIdUsuario($objUsuarioDTO->getNumIdUsuario());
    $objCadastroDTO->setNumIdUnidade($objUnidadeDTO->getNumIdUnidade());
    $objCadastroDTO->setDtaDataPrazo(null);
    $objCadastroDTO->setStrInformacoesComplementares(null);
    $objCadastroDTO->setNumIdTipoControleDemanda($numIdTipoControleDemanda);
    $objCadastroDTO->setNumIdGrupoParam(MdRiGrupoParametrizacaoRN::getInstance()->consultarGrupoPadrao($numIdTipoControleDemanda)->getNumIdMdRiGrupoParametrizacao());
    $objCadastroDTO->setArrMdRiRelCadastroDocumentoDTO([$objRelDocumentoCadastroDTO]);
    $objCadastroDTO->setArrMdRiRelCadastroClassificacaoTemaDTO([$objRelTemaCadastroDTO]);
    (new MdRiCadastroRN())->cadastrar($objCadastroDTO);
    return 'cadastrado no processo ' . $objSaidaGerarProcedimentoAPI->getProcedimentoFormatado();
}
