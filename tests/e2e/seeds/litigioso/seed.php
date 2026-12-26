<?php

/**
 * Seed do módulo Controle Litigioso nos testes e2e. Carregado pelo tests/e2e/seed.php, que chama primeiro a
 * instalação de todos os módulos e depois os cadastros de cada um.
 *
 * Cada teste grava no próprio processo, que nenhum outro teste usa: o módulo não tem tela para excluir um controle,
 * e o banco do e2e é recriado a cada rodada do executar_testes_e2e. O teste acha o processo pela especificação.
 */

/** Sigla do Tipo de Controle do seed; os registros do Litigioso levam o prefixo E2E. */
const E2E_LIT_SIGLA_TIPO_CONTROLE = 'E2E_LIT';

/**
 * Instala o módulo pelos scripts oficiais de versão do SIP e do SEI.
 */
function instalarLitigioso(): void
{
    instalarModulo('Controle Litigioso', [
        'printf "%s\n%s\n\n" "$SIP_DATABASE_USER_SCRIPT" "$SIP_DATABASE_PASSWORD_SCRIPT" | php /opt/sip/scripts/sip_atualizar_versao_modulo_litigioso.php',
        'printf "%s\n%s\n\n" "$SEI_DATABASE_USER_SCRIPT" "$SEI_DATABASE_PASSWORD_SCRIPT" | php /opt/sei/scripts/sei_atualizar_versao_modulo_litigioso.php',
    ]);
}

/**
 * Cadastra os registros que os testes do módulo leem.
 */
function semearLitigioso(): void
{
    // Pela escreverSeed: os nomes dos processos têm acento, e este arquivo é Latin-1.
    escreverSeed(STDOUT, 'Seed: Controle Litigioso ' . semearControleLitigioso('teste', 'teste', 'TESTE', 'Ética: Processo de Apuração Ética') . ".\n");
}

/**
 * Parametrização e processos dos testes, na unidade e no tipo de processo do teste.
 *
 * Processos, com o interessado e um documento assinado de cada série (Nota Técnica, Parecer e Despacho Decisório):
 * - E2E Litigioso Cadastro: sem controle, para o teste do cadastro do controle;
 * - E2E Litigioso Situação: com controle, para o teste do cadastro de situação;
 * - E2E Litigioso Decisão: com controle, para o teste do cadastro de decisões;
 * - E2E Litigioso Log SIGEC: com controle e também um Ofício assinado, para o teste do log da integração com o SIGEC;
 * - E2E Litigioso Multas na Mesma Infração: com controle e também um Ofício assinado, para o teste das duas decisões da
 *   mesma infração no Cadastro de Decisões.
 */
function semearControleLitigioso(string $strSiglaUsuario, string $strSenhaUsuario, string $strSiglaUnidade, string $strTipoProcedimento): string
{
    $objUsuarioDTO = new UsuarioDTO();
    $objUsuarioDTO->retNumIdUsuario();
    $objUsuarioDTO->setStrSigla($strSiglaUsuario);
    $objUsuarioDTO->setStrStaTipo(UsuarioRN::$TU_SIP);
    $objUsuarioDTO = (new UsuarioRN())->consultarRN0489($objUsuarioDTO);

    $objUnidadeDTO = new UnidadeDTO();
    $objUnidadeDTO->retNumIdUnidade();
    $objUnidadeDTO->setStrSigla($strSiglaUnidade);
    $objUnidadeDTO = (new UnidadeRN())->consultarRN0125($objUnidadeDTO);

    // Antes da consulta: o listar do Tipo de Controle confere no SIP se o usuário da sessão é administrador.
    SessaoSEI::getInstance()->simularLogin(null, null, $objUsuarioDTO->getNumIdUsuario(), $objUnidadeDTO->getNumIdUnidade());

    $objTipoControleDTO = new MdLitTipoControleDTO();
    $objTipoControleDTO->retNumIdTipoControleLitigioso();
    $objTipoControleDTO->setStrSigla(E2E_LIT_SIGLA_TIPO_CONTROLE);
    if ((new MdLitTipoControleRN())->listar($objTipoControleDTO) !== []) {
        return 'ja existia';
    }

    $objTipoProcedimentoDTO = new TipoProcedimentoDTO();
    $objTipoProcedimentoDTO->retNumIdTipoProcedimento();
    $objTipoProcedimentoDTO->setStrNome($strTipoProcedimento);
    $numIdTipoProcedimento = (int)(new TipoProcedimentoRN())->consultarRN0267($objTipoProcedimentoDTO)->getNumIdTipoProcedimento();

    $arrIdSerie = [
        consultarIdSerieLitigioso('Nota Técnica'),
        consultarIdSerieLitigioso('Parecer'),
        consultarIdSerieLitigioso('Despacho Decisório'),
    ];
    $numIdSerieIntimacao = consultarIdSerieLitigioso('Ofício');

    $arrParametrizacao = cadastrarParametrizacaoLitigioso($objUsuarioDTO->getNumIdUsuario(), $objUnidadeDTO->getNumIdUnidade(), $numIdTipoProcedimento, $arrIdSerie, $numIdSerieIntimacao);
    $numIdInteressado = cadastrarInteressadoLitigioso('E2E Empresa Autuada Ltda', '44.555.666/0001-81', 'Usuários Externos');

    $arrProcessos = [];
    foreach (['E2E Litigioso Cadastro' => false, 'E2E Litigioso Situação' => true, 'E2E Litigioso Decisão' => true] as $strEspecificacao => $bolComControle) {
        $arrProcesso = gerarProcessoLitigioso($numIdTipoProcedimento, $strEspecificacao, $arrIdSerie, $numIdInteressado, $strSenhaUsuario);
        if ($bolComControle) {
            cadastrarControleLitigioso($arrProcesso, $arrParametrizacao, $numIdInteressado);
        }
        $arrProcessos[] = $strEspecificacao . ' ' . $arrProcesso['protocolo'];
    }

    // Com o Ofício da intimação: a decisão de multa exige o decurso do prazo para defesa, contado da intimação.
    foreach (['E2E Litigioso Log SIGEC', 'E2E Litigioso Multas na Mesma Infração'] as $strEspecificacao) {
        $arrProcesso = gerarProcessoLitigioso($numIdTipoProcedimento, $strEspecificacao, [...$arrIdSerie, $numIdSerieIntimacao], $numIdInteressado, $strSenhaUsuario);
        cadastrarControleLitigioso($arrProcesso, $arrParametrizacao, $numIdInteressado);
        $arrProcessos[] = $strEspecificacao . ' ' . $arrProcesso['protocolo'];
    }

    return 'cadastrado nos processos ' . implode(', ', $arrProcessos);
}

/**
 * Tipo de Controle com o usuário do teste como gestor, fase, situações, dispositivo normativo com conduta, tipo de
 * decisão com uma espécie sem gestão de multa, que não chama o SIGEC, e outra com gestão de multa pela integração, e a
 * integração da inclusão do lançamento com o SIGEC fora do ar.
 *
 * Situações, na ordem: E2E Instauração (série da Nota Técnica), E2E Análise, livre (série do Parecer), E2E Intimação,
 * opcional (série do Ofício), E2E Decisão, decisória (série do Despacho Decisório), e E2E Defesa (série do Parecer, com prazo de
 * 10 dias corridos).
 *
 * @param int[] $arrIdSerie séries da instauração, da análise e da decisão
 * @param int $numIdSerieIntimacao série da intimação
 * @return array{tipo_controle: int, dispositivo: int, conduta: int}
 */
function cadastrarParametrizacaoLitigioso(int $numIdUsuario, int $numIdUnidade, int $numIdTipoProcedimento, array $arrIdSerie, int $numIdSerieIntimacao): array
{
    // O usuário do teste é gestor: a fase e a situação só são gravadas por administrador ou gestor do tipo de controle.
    $objRelGestorDTO = new MdLitRelTipoControleUsuarioDTO();
    $objRelGestorDTO->setNumIdUsuario($numIdUsuario);
    $objRelUnidadeDTO = new MdLitRelTipoControleUnidadeDTO();
    $objRelUnidadeDTO->setNumIdUnidade($numIdUnidade);
    $objRelTipoProcedimentoDTO = new MdLitRelTipoControleTipoProcedimentoDTO();
    $objRelTipoProcedimentoDTO->setNumIdTipoProcedimento($numIdTipoProcedimento);

    $objTipoControleDTO = new MdLitTipoControleDTO();
    $objTipoControleDTO->setNumIdTipoControleLitigioso(null);
    $objTipoControleDTO->setStrSigla(E2E_LIT_SIGLA_TIPO_CONTROLE);
    $objTipoControleDTO->setStrDescricao('E2E Tipo de Controle gravado pelo seed dos testes e2e.');
    $objTipoControleDTO->setDtaDtaCorte('01/01/2020');
    $objTipoControleDTO->setNumPrazoDiasSugVenc(30);
    $objTipoControleDTO->setNumPrazoDiasCritVencMin(0);
    $objTipoControleDTO->setStrSinParamModalComplInteressado('N');
    $objTipoControleDTO->setArrObjRelTipoControleLitigiosoUsuarioDTO([$objRelGestorDTO]);
    $objTipoControleDTO->setArrObjRelTipoControleLitigiosoMotivoDTO([]);
    $objTipoControleDTO->setArrObjRelTipoControleLitigiosoTipoProcedimentoDTO([$objRelTipoProcedimentoDTO]);
    $objTipoControleDTO->setArrObjRelTipoControleLitigiosoUnidadeDTO([$objRelUnidadeDTO]);
    $objTipoControleDTO->setArrObjRelTipoControleLitigiosoTipoProcedimentoSobrestadoDTO([]);
    $numIdTipoControle = (int)(new MdLitTipoControleRN())->cadastrar($objTipoControleDTO)->getNumIdTipoControleLitigioso();

    $objFaseDTO = new MdLitFaseDTO();
    $objFaseDTO->setNumIdFaseLitigioso(null);
    $objFaseDTO->setNumIdTipoControleLitigioso($numIdTipoControle);
    $objFaseDTO->setStrNome('E2E Instrução');
    $objFaseDTO->setStrDescricao('Gravada pelo seed dos testes e2e.');
    $numIdFase = (int)(new MdLitFaseRN())->cadastrar($objFaseDTO)->getNumIdFaseLitigioso();

    cadastrarSituacaoLitigioso($numIdTipoControle, $numIdFase, 'E2E Instauração', $arrIdSerie[0], 'SinInstauracao');
    cadastrarSituacaoLitigioso($numIdTipoControle, $numIdFase, 'E2E Análise', $arrIdSerie[1], null);
    // Opcional: os testes que gravam a decisão logo depois da instauração pulam a intimação.
    cadastrarSituacaoLitigioso($numIdTipoControle, $numIdFase, 'E2E Intimação', $numIdSerieIntimacao, 'SinIntimacao', null, true);
    cadastrarSituacaoLitigioso($numIdTipoControle, $numIdFase, 'E2E Decisão', $arrIdSerie[2], 'SinDecisoria');
    // Depois da decisão, para a tela não exigir a defesa logo após a intimação. A Gestão de Multa calcula o decurso do
    // prazo para defesa pelo prazo desta situação, contado da primeira intimação.
    cadastrarSituacaoLitigioso($numIdTipoControle, $numIdFase, 'E2E Defesa', $arrIdSerie[1], 'SinDefesa', '10');

    $objCondutaDTO = new MdLitCondutaDTO();
    $objCondutaDTO->setNumIdCondutaLitigioso(null);
    $objCondutaDTO->setStrNome('E2E Conduta');
    $numIdConduta = (int)(new MdLitCondutaRN())->cadastrar($objCondutaDTO)->getNumIdCondutaLitigioso();

    $objRelCondutaDTO = new MdLitRelDispositivoNormativoCondutaDTO();
    $objRelCondutaDTO->setNumIdConduta($numIdConduta);
    $objRelDispositivoTipoControleDTO = new MdLitRelDispositivoNormativoTipoControleDTO();
    $objRelDispositivoTipoControleDTO->setNumIdTipoControle($numIdTipoControle);

    $objDispositivoDTO = new MdLitDispositivoNormativoDTO();
    $objDispositivoDTO->setNumIdDispositivoNormativoLitigioso(null);
    $objDispositivoDTO->setStrNorma('E2E Norma');
    $objDispositivoDTO->setStrUrl(null);
    $objDispositivoDTO->setStrDispositivo('Art. 1º');
    $objDispositivoDTO->setStrDescricao('Gravado pelo seed dos testes e2e.');
    $objDispositivoDTO->setArrObjRelDispositivoNormativoCondutaDTO([$objRelCondutaDTO]);
    $objDispositivoDTO->setArrObjRelDispositivoNormativoTipoControleDTO([$objRelDispositivoTipoControleDTO]);
    $objDispositivoDTO->setArrObjRelMdLitRelDispositivoNormativoRevogadoDTO([]);
    $numIdDispositivo = (int)(new MdLitDispositivoNormativoRN())->cadastrar($objDispositivoDTO)->getNumIdDispositivoNormativoLitigioso();

    // Espécie sem gestão de multa, sem prazo e sem obrigação: a decisão não chama o SIGEC.
    $objEspecieDTO = new MdLitEspecieDecisaoDTO();
    $objEspecieDTO->setNumIdEspecieLitigioso(null);
    $objEspecieDTO->setStrNome('E2E Advertência');
    $objEspecieDTO->setStrSinGestaoMulta('N');
    $objEspecieDTO->setStrSinIndicacaoPrazo('N');
    $objEspecieDTO->setStrSinIndicacaoObrigacoes('N');
    $objEspecieDTO->setStrStaTipoIndicacaoMulta(null);
    $objEspecieDTO->setStrSinIndicacaoValor('N');
    $objEspecieDTO->setArrObjRelEspecieLitigiosoDTO([]);
    $numIdEspecie = (int)(new MdLitEspecieDecisaoRN())->cadastrar($objEspecieDTO)->getNumIdEspecieLitigioso();

    // Espécie com gestão de multa pela integração: a decisão abre a Gestão de Multa, que inclui o lançamento no SIGEC.
    $objEspecieMultaDTO = new MdLitEspecieDecisaoDTO();
    $objEspecieMultaDTO->setNumIdEspecieLitigioso(null);
    $objEspecieMultaDTO->setStrNome('E2E Multa');
    $objEspecieMultaDTO->setStrSinGestaoMulta('S');
    $objEspecieMultaDTO->setStrSinIndicacaoPrazo('N');
    $objEspecieMultaDTO->setStrSinIndicacaoObrigacoes('N');
    $objEspecieMultaDTO->setStrStaTipoIndicacaoMulta(MdLitEspecieDecisaoDTO::$TIPO_MULTA_INTEGRACAO);
    $objEspecieMultaDTO->setStrSinIndicacaoValor('N');
    $objEspecieMultaDTO->setArrObjRelEspecieLitigiosoDTO([]);
    $numIdEspecieMulta = (int)(new MdLitEspecieDecisaoRN())->cadastrar($objEspecieMultaDTO)->getNumIdEspecieLitigioso();

    $objRelEspecieDTO = new MdLitRelTipoEspecieDecisaoDTO();
    $objRelEspecieDTO->setNumIdEspecieDecisaoLitigioso($numIdEspecie);
    $objRelEspecieMultaDTO = new MdLitRelTipoEspecieDecisaoDTO();
    $objRelEspecieMultaDTO->setNumIdEspecieDecisaoLitigioso($numIdEspecieMulta);

    $objTipoDecisaoDTO = new MdLitTipoDecisaoDTO();
    $objTipoDecisaoDTO->setNumIdTipoDecisaoLitigioso(null);
    $objTipoDecisaoDTO->setStrNome('E2E Sanção');
    $objTipoDecisaoDTO->setStrDescricao('Gravado pelo seed dos testes e2e.');
    $objTipoDecisaoDTO->setArrObjRelEspecieLitigiosoDTO([$objRelEspecieDTO, $objRelEspecieMultaDTO]);
    $numIdTipoDecisao = (int)(new MdLitTipoDecisaoRN())->cadastrar($objTipoDecisaoDTO)->getNumIdTipoDecisaoLitigioso();

    $objRelTipoDecisaoDTO = new MdLitRelTipoControleTipoDecisaoDTO();
    $objRelTipoDecisaoDTO->setNumIdTipoControleLitigioso($numIdTipoControle);
    $objRelTipoDecisaoDTO->setNumIdTipoDecisaoLitigioso($numIdTipoDecisao);
    $objRelTipoDecisaoDTO->setNumIdMdLitEspecieDecisao($numIdEspecie);
    $objRelTipoDecisaoMultaDTO = new MdLitRelTipoControleTipoDecisaoDTO();
    $objRelTipoDecisaoMultaDTO->setNumIdTipoControleLitigioso($numIdTipoControle);
    $objRelTipoDecisaoMultaDTO->setNumIdTipoDecisaoLitigioso($numIdTipoDecisao);
    $objRelTipoDecisaoMultaDTO->setNumIdMdLitEspecieDecisao($numIdEspecieMulta);
    (new MdLitRelTipoControleTipoDecisaoRN())->cadastrar([$objRelTipoDecisaoDTO, $objRelTipoDecisaoMultaDTO]);

    cadastrarIntegracaoLancamentoLitigioso();

    return ['tipo_controle' => $numIdTipoControle, 'dispositivo' => $numIdDispositivo, 'conduta' => $numIdConduta];
}

/**
 * Integração Lançamento de Crédito com o SIGEC fora do ar: o WSDL de sigec/, montado no httpd do e2e, aponta para uma
 * porta fechada, e a inclusão do lançamento falha na conexão. A entrada leva o CNPJ/CPF, o valor e o número do processo.
 */
function cadastrarIntegracaoLancamentoLitigioso(): void
{
    $arrCampos = [
        MdLitMapearParamEntradaRN::$ID_PARAM_LANCAMENTO_CREDITO['CNPJ_CPF'] => 'cnpjCpf',
        MdLitMapearParamEntradaRN::$ID_PARAM_LANCAMENTO_CREDITO['VALOR_RECEITA'] => 'valorReceita',
        MdLitMapearParamEntradaRN::$ID_PARAM_LANCAMENTO_CREDITO['NUM_PROCESSO'] => 'numProcesso',
    ];
    $arrObjMapearParamEntradaDTO = [];
    foreach ($arrCampos as $numIdCampo => $strCampo) {
        $objMapearParamEntradaDTO = new MdLitMapearParamEntradaDTO();
        $objMapearParamEntradaDTO->setNumIdMdLitMapearParamEntrada(null);
        $objMapearParamEntradaDTO->setNumIdMdLitNomeFuncional(null);
        $objMapearParamEntradaDTO->setNumIdMdLitCampoIntegracao($numIdCampo);
        $objMapearParamEntradaDTO->setStrCampo($strCampo);
        $objMapearParamEntradaDTO->setStrChaveUnica('N');
        $arrObjMapearParamEntradaDTO[] = $objMapearParamEntradaDTO;
    }

    $objIntegracaoDTO = new MdLitIntegracaoDTO();
    $objIntegracaoDTO->setNumIdMdLitIntegracao(null);
    $objIntegracaoDTO->setNumIdMdLitFuncionalidade(MdLitIntegracaoRN::$ARRECADACAO_LANCAMENTO_CREDITO);
    $objIntegracaoDTO->setStrNome('E2E Lançamento de Crédito');
    $objIntegracaoDTO->setStrEnderecoWsdl('/e2e/litigioso/sigec/sigec_fora_do_ar.wsdl');
    $objIntegracaoDTO->setStrOperacaWsdl('incluirLancamentoSIGEC');
    $objIntegracaoDTO->setStrSinVincularLancamento('N');
    $objIntegracaoDTO->setStrTipoClienteWs('SOAP');
    $objIntegracaoDTO->setStrVersaoSoap('1.1');
    $objIntegracaoDTO->setArrObjMdLitMapearParamEntradaDTO($arrObjMapearParamEntradaDTO);
    $objIntegracaoDTO->setArrObjMdLitMapearParamSaidaDTO([]);
    (new MdLitIntegracaoRN())->cadastrar($objIntegracaoDTO);
}

/**
 * Situação da fase ligada à série que mostra o botão de situações no documento, com a marca informada ligada;
 * sem marca, a situação é livre. Com prazo, em dias corridos. A situação opcional pode ser pulada no processo.
 */
function cadastrarSituacaoLitigioso(int $numIdTipoControle, int $numIdFase, string $strNome, int $numIdSerie, ?string $strMarca, ?string $strPrazo = null, bool $bolOpcional = false): void
{
    $objRelSerieDTO = new MdLitRelSituacaoSerieDTO();
    $objRelSerieDTO->setNumIdSerie($numIdSerie);

    $objSituacaoDTO = new MdLitSituacaoDTO();
    $objSituacaoDTO->setNumIdSituacaoLitigioso(null);
    $objSituacaoDTO->setNumIdFaseLitigioso($numIdFase);
    $objSituacaoDTO->setNumIdTipoControleLitigioso($numIdTipoControle);
    $objSituacaoDTO->setStrNome($strNome);
    foreach (['SinInstauracao', 'SinConclusiva', 'SinDecisoria', 'SinIntimacao', 'SinDefesa', 'SinRecursal', 'SinOpcional', 'SinObrigatoria', 'SinAlegacoes'] as $strAtributo) {
        $objSituacaoDTO->{'setStr' . $strAtributo}($strAtributo === $strMarca || ($strAtributo === 'SinOpcional' && $bolOpcional) ? 'S' : 'N');
    }
    $objSituacaoDTO->setStrPrazo($strPrazo);
    $objSituacaoDTO->setStrTipoPrazo($strPrazo === null ? null : MdLitSituacaoRN::$DIAS_CORRIDOS);
    $objSituacaoDTO->setNumOrdem(null);
    $objSituacaoDTO->setArrObjRelSituacaoLitigiosoSerieDTO([$objRelSerieDTO]);

    $objSituacaoRN = new MdLitSituacaoRN();
    $objSituacaoDTO = $objSituacaoRN->cadastrarComTipoControle(['objSituacaoLitigiosoDTO' => $objSituacaoDTO, 'idTipoControle' => $numIdTipoControle]);

    // Como a tela de cadastro: a ordem recebe o id, e a situação nova fica no fim da lista.
    $objOrdemDTO = new MdLitSituacaoDTO();
    $objOrdemDTO->setNumIdSituacaoLitigioso($objSituacaoDTO->getNumIdSituacaoLitigioso());
    $objOrdemDTO->setNumOrdem($objSituacaoDTO->getNumIdSituacaoLitigioso());
    $objSituacaoRN->parametrizarComTipoDeControle([$objOrdemDTO], $numIdTipoControle);
}

function consultarIdSerieLitigioso(string $strNome): int
{
    $objSerieDTO = new SerieDTO();
    $objSerieDTO->retNumIdSerie();
    $objSerieDTO->setStrNome($strNome);
    return (int)(new SerieRN())->consultarRN0644($objSerieDTO)->getNumIdSerie();
}

/**
 * Pessoa jurídica com CNPJ e endereço: o cadastro do controle exige interessado fora dos tipos Órgãos, Sistemas e
 * Temporário, com endereço, bairro, cidade e CEP preenchidos.
 */
function cadastrarInteressadoLitigioso(string $strRazaoSocial, string $strCnpj, string $strTipoContato): int
{
    $objTipoContatoDTO = new TipoContatoDTO();
    $objTipoContatoDTO->retNumIdTipoContato();
    $objTipoContatoDTO->setStrNome($strTipoContato);
    $objTipoContatoDTO = (new TipoContatoRN())->consultarRN0336($objTipoContatoDTO);

    $objCidadeDTO = new CidadeDTO();
    $objCidadeDTO->retNumIdCidade();
    $objCidadeDTO->retNumIdUf();
    $objCidadeDTO->retNumIdPais();
    $objCidadeDTO->setStrNome('Brasília');
    $objCidadeDTO = (new CidadeRN())->consultarRN0409($objCidadeDTO);

    $objContatoDTO = new ContatoDTO();
    $objContatoDTO->setNumIdContato(null);
    $objContatoDTO->setNumIdTipoContato($objTipoContatoDTO->getNumIdTipoContato());
    $objContatoDTO->setStrNome($strRazaoSocial);
    $objContatoDTO->setStrSigla($strCnpj);
    $objContatoDTO->setStrCnpj(InfraUtil::retirarFormatacao($strCnpj));
    $objContatoDTO->setStrStaNatureza(ContatoRN::$TN_PESSOA_JURIDICA);
    $objContatoDTO->setStrEndereco('SAUS Quadra 6');
    $objContatoDTO->setStrBairro('Asa Sul');
    $objContatoDTO->setNumIdCidade($objCidadeDTO->getNumIdCidade());
    $objContatoDTO->setNumIdUf($objCidadeDTO->getNumIdUf());
    $objContatoDTO->setNumIdPais($objCidadeDTO->getNumIdPais());
    $objContatoDTO->setStrCep('70070-940');
    $objContatoDTO->setStrSinEnderecoAssociado('N');
    $objContatoDTO->setStrSinAtivo('S');
    return (int)(new ContatoRN())->cadastrarRN0322($objContatoDTO)->getNumIdContato();
}

/**
 * Processo aberto na unidade da sessão, com o interessado e um documento gerado e assinado de cada série, na ordem.
 *
 * @param int[] $arrIdSerie
 * @return array{protocolo: string, id_procedimento: string, id_documento: string[]}
 */
function gerarProcessoLitigioso(int $numIdTipoProcedimento, string $strEspecificacao, array $arrIdSerie, int $numIdInteressado, string $strSenhaUsuario): array
{
    $objInteressadoAPI = new InteressadoAPI();
    $objInteressadoAPI->setIdContato($numIdInteressado);

    $objProcedimentoAPI = new ProcedimentoAPI();
    $objProcedimentoAPI->setIdTipoProcedimento($numIdTipoProcedimento);
    $objProcedimentoAPI->setEspecificacao($strEspecificacao);
    $objProcedimentoAPI->setAssuntos([]);
    $objProcedimentoAPI->setInteressados([$objInteressadoAPI]);
    $objProcedimentoAPI->setNivelAcesso(ProtocoloRN::$NA_PUBLICO);

    $arrObjDocumentoAPI = [];
    foreach ($arrIdSerie as $numIdSerie) {
        $objDocumentoAPI = new DocumentoAPI();
        $objDocumentoAPI->setTipo(ProtocoloRN::$TP_DOCUMENTO_GERADO);
        $objDocumentoAPI->setIdSerie($numIdSerie);
        $objDocumentoAPI->setConteudo(base64_encode('<p>Gravado pelo seed dos testes e2e.</p>'));
        $objDocumentoAPI->setNivelAcesso(ProtocoloRN::$NA_PUBLICO);
        $arrObjDocumentoAPI[] = $objDocumentoAPI;
    }

    $objEntradaGerarProcedimentoAPI = new EntradaGerarProcedimentoAPI();
    $objEntradaGerarProcedimentoAPI->setProcedimento($objProcedimentoAPI);
    $objEntradaGerarProcedimentoAPI->setDocumentos($arrObjDocumentoAPI);
    $objSaidaGerarProcedimentoAPI = (new SeiRN())->gerarProcedimento($objEntradaGerarProcedimentoAPI);

    $arrIdDocumento = [];
    foreach ($objSaidaGerarProcedimentoAPI->getRetornoInclusaoDocumentos() as $objRetornoInclusaoDocumentoAPI) {
        $arrIdDocumento[] = $objRetornoInclusaoDocumentoAPI->getIdDocumento();
    }
    assinarDocumentosLitigioso($arrIdDocumento, $strSenhaUsuario);

    return [
        'protocolo' => $objSaidaGerarProcedimentoAPI->getProcedimentoFormatado(),
        'id_procedimento' => $objSaidaGerarProcedimentoAPI->getIdProcedimento(),
        'id_documento' => $arrIdDocumento,
    ];
}

/**
 * Assina com a senha do usuário da sessão, como a tela de assinatura: o Litigioso só aceita documento gerado assinado.
 *
 * @param string[] $arrIdDocumento
 */
function assinarDocumentosLitigioso(array $arrIdDocumento, string $strSenhaUsuario): void
{
    $objUsuarioDTO = new UsuarioDTO();
    $objUsuarioDTO->setNumIdUsuario(SessaoSEI::getInstance()->getNumIdUsuario());
    $arrObjCargoFuncaoDTO = (new UsuarioRN())->listarCargoFuncao($objUsuarioDTO);

    $objAssinaturaDTO = new AssinaturaDTO();
    $objAssinaturaDTO->setStrStaFormaAutenticacao(AssinaturaRN::$TA_SENHA);
    $objAssinaturaDTO->setNumIdOrgaoUsuario(SessaoSEI::getInstance()->getNumIdOrgaoUsuario());
    $objAssinaturaDTO->setNumIdUsuario(SessaoSEI::getInstance()->getNumIdUsuario());
    $objAssinaturaDTO->setStrSenhaUsuario($strSenhaUsuario);
    $objAssinaturaDTO->setStrCargoFuncao($arrObjCargoFuncaoDTO[0]->getStrCargoFuncao());
    $objAssinaturaDTO->setArrObjDocumentoDTO(InfraArray::gerarArrInfraDTO('DocumentoDTO', 'IdDocumento', $arrIdDocumento));
    (new DocumentoRN())->assinar($objAssinaturaDTO);
}

/**
 * Controle do processo pela mesma RN da tela de cadastro, com os campos que a tela envia: a Nota Técnica como
 * documento instaurador, o interessado e uma infração por dispositivo com conduta e data específica. A RN registra a
 * situação de instauração.
 *
 * As tabelas dinâmicas da tela separam colunas com ± e linhas com ¥; a RN lê só as colunas usadas abaixo.
 *
 * @param array{protocolo: string, id_procedimento: string, id_documento: string[]} $arrProcesso
 * @param array{tipo_controle: int, dispositivo: int, conduta: int} $arrParametrizacao
 */
function cadastrarControleLitigioso(array $arrProcesso, array $arrParametrizacao, int $numIdInteressado): void
{
    // A RN lê os motivos de instauração direto do $_POST; o tipo de controle do seed não tem motivo.
    $_POST['hdnMotivos'] = '';

    (new MdLitControleRN())->cadastrarCompleto([
        'idProcedimento' => $arrProcesso['id_procedimento'],
        'hdnIdMdLitTipoControle' => $arrParametrizacao['tipo_controle'],
        'txtDtInstauracao' => '01/11/2026',
        // Oito colunas; a RN usa a segunda, o id do documento.
        'hdnListaDocInstauradores' => implode('±', ['1', $arrProcesso['id_documento'][0], '', '', '', '', '', '']),
        // A RN usa a primeira coluna, o id do contato.
        'hdnTbInteressado' => (string)$numIdInteressado,
        // Doze colunas; a RN usa a 1ª (novo_), a 2ª (dispositivo-conduta) e da 9ª à 12ª (datas e tipo da data).
        'hdnListaDIIndicados' => implode('±', [
            'novo_1', $arrParametrizacao['dispositivo'] . '-' . $arrParametrizacao['conduta'], '', '', '', '', '', '',
            '15/10/2026', 'null', 'null', MdLitRelDispositivoNormativoCondutaControleRN::$TA_ESPECIFICA,
        ]),
        'hdnIdsInfracoesExcluidas' => '',
        'hdnListaPSIndicados' => '',
    ]);
}
