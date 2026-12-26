<?php

use PHPUnit\Framework\TestCase;

/**
 * Base dos testes de integração do Peticionamento: RN real, banco real e servidor de e-mail real.
 *
 * Cada teste fotografa o banco inteiro e os e-mails antes da ação e compara depois. O teste de falha sempre termina com
 * a nova tentativa sem falha, que prova que a RN grava de verdade: sem ela, "nada sobrou" não provaria nada.
 */
abstract class BaseIntegracaoTest extends TestCase
{
    use ValidacaoHelper;
    use FalhaHelper;
    use UploadExternoHelper;

    protected const USUARIO_A = 'e2e.usuario.externo@exemplo.gov.br';
    protected const USUARIO_B = 'e2e.usuario.b@exemplo.gov.br';
    protected const CPF_A = '111.444.777-35';
    protected const CPF_B = '529.982.247-25';
    protected const PARAMETRO_SERIE_RECIBO = 'MODULO_PETICIONAMENTO_ID_SERIE_RECIBO_PETICIONAMENTO';
    protected const TIPO_DE_DOCUMENTO_INEXISTENTE = '999999';
    protected const PROCESSO_NA_MENSAGEM = '/\d{5}\.\d{6}\/\d{4}-\d{2}/';
    protected const UNIDADE = 110000001;
    private const TABELAS_FORA_DA_COMPARACAO = ['infra_log', 'infra_auditoria', 'infra_navegacao', 'infra_erro_php', 'infra_captcha', 'infra_captcha_tentativa', 'infra_sequencia', 'serie_escolha'];
    private const PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    /** @var array<string, int> */
    private array $arrFoto = [];

    private int $numEmailsNaFoto = 0;

    /** @var array<string, string> parâmetros trocados pelo teste, com o valor original */
    private array $arrParametrosOriginais = [];

    private bool $bolEnvioDeProcessoDesligado = false;

    protected function setUp(): void
    {
        parent::setUp();
        SessaoSEIExterna::getInstance();
        new MdPetProcessoRN();
        SessaoSEI::getInstance(false);
        $this->garantirConexao();
        semearUsuarioExterno(self::USUARIO_B, 'E2E Usuario B', self::CPF_B, 'teste2026');
        $this->garantirConexao();
        // O agendamento do SEI grava a autorrepresentação do usuário novo: sem isso, a linha pode cair entre as duas fotos
        (new MdPetAgendamentoAutomaticoRN())->atualizarAutorrepresentacaoUsuarioExterno();
        $this->garantirConexao();
    }

    protected function tearDown(): void
    {
        $this->restaurarParametros();

        if ($this->bolEnvioDeProcessoDesligado) {
            $this->executar("update unidade set sin_envio_processo='S' where id_unidade=" . self::UNIDADE);
        }

        parent::tearDown();
    }

    protected function garantirConexao(): void
    {
        if (BancoSEI::getInstance()->getIdConexao() === null) {
            BancoSEI::getInstance()->abrirConexao();
        }
    }

    /** @return list<array<string, mixed>> */
    protected function linhas(string $strSql): array
    {
        $this->garantirConexao();
        return BancoSEI::getInstance()->consultarSql($strSql);
    }

    protected function executar(string $strSql): void
    {
        $this->garantirConexao();
        BancoSEI::getInstance()->executarSql($strSql);
    }

    protected function logarUsuarioExterno(string $strSigla): void
    {
        $objUsuarioDTO = new UsuarioDTO();
        $objUsuarioDTO->retNumIdUsuario();
        $objUsuarioDTO->setStrSigla($strSigla);
        $objUsuarioDTO->setStrStaTipo(UsuarioRN::$TU_EXTERNO);
        SessaoSEIExterna::getInstance()->logar((new UsuarioRN())->consultarRN0489($objUsuarioDTO));
    }

    protected function obterIdContatoDoUsuario(string $strSigla): int
    {
        return (int) $this->linhas("select id_contato as c from usuario where sigla='" . $strSigla . "'")[0]['c'];
    }

    protected function trocarParametro(string $strNome, string $strValor): void
    {
        $this->arrParametrosOriginais[$strNome] ??= (string) $this->linhas("select valor as v from infra_parametro where nome='" . $strNome . "'")[0]['v'];
        $this->executar("update infra_parametro set valor='" . $strValor . "' where nome='" . $strNome . "'");
    }

    protected function restaurarParametros(): void
    {
        foreach ($this->arrParametrosOriginais as $strNome => $strValor) {
            $this->executar("update infra_parametro set valor='" . $strValor . "' where nome='" . $strNome . "'");
        }
        $this->arrParametrosOriginais = [];
    }

    /** Fecha a unidade para o envio de processos até o fim do teste. */
    protected function desligarEnvioDeProcessoNaUnidade(): void
    {
        $this->executar("update unidade set sin_envio_processo='N' where id_unidade=" . self::UNIDADE);
        $this->bolEnvioDeProcessoDesligado = true;
    }

    protected function simularUsuarioInterno(): void
    {
        $numIdUsuario = (int) $this->linhas("select id_usuario as u from usuario where sigla='teste' and sta_tipo='0' limit 1")[0]['u'];
        SessaoSEI::getInstance()->simularLogin(null, null, $numIdUsuario, self::UNIDADE);
    }

    protected function concluirProcessoNaUnidade(float $dblIdProcesso): void
    {
        $this->simularUsuarioInterno();
        $objEntradaConcluirProcessoAPI = new EntradaConcluirProcessoAPI();
        $objEntradaConcluirProcessoAPI->setIdProcedimento($dblIdProcesso);
        (new SeiRN())->concluirProcesso($objEntradaConcluirProcessoAPI);
        $this->garantirConexao();
    }

    protected function anexarProcesso(float $dblIdAnexador, float $dblIdAnexado): void
    {
        $this->simularUsuarioInterno();
        $objEntradaAnexarProcessoAPI = new EntradaAnexarProcessoAPI();
        $objEntradaAnexarProcessoAPI->setIdProcedimentoPrincipal($dblIdAnexador);
        $objEntradaAnexarProcessoAPI->setIdProcedimentoAnexado($dblIdAnexado);
        (new SeiRN())->anexarProcesso($objEntradaAnexarProcessoAPI);
        $this->garantirConexao();
    }

    /** Fotografa as linhas de cada tabela e a quantidade de e-mails. */
    protected function fotografar(): void
    {
        $this->arrFoto = $this->contarTabelas();
        $this->numEmailsNaFoto = count($this->listarAssuntosDeEmail());
    }

    /** O que mudou no banco desde a foto, ou NADA. */
    protected function listarSobras(): string
    {
        $arrDiferencas = [];

        foreach ($this->contarTabelas() as $strTabela => $numLinhas) {
            $numDiferenca = $numLinhas - ($this->arrFoto[$strTabela] ?? 0);
            if ($numDiferenca !== 0 && !in_array($strTabela, self::TABELAS_FORA_DA_COMPARACAO, true)) {
                $arrDiferencas[] = $strTabela . sprintf('%+d', $numDiferenca);
            }
        }

        return count($arrDiferencas) > 0 ? implode(' ', $arrDiferencas) : 'NADA';
    }

    /** @return list<string> assuntos dos e-mails que chegaram ao servidor de teste desde a foto */
    protected function listarEmailsNovos(): array
    {
        return array_values(array_map(
            static fn(string $strAssunto): string => (string) preg_replace('/\d{5}\.\d{6}\/\d{4}-\d{2}/', '<processo>', $strAssunto),
            array_slice($this->listarAssuntosDeEmail(), $this->numEmailsNaFoto)
        ));
    }

    /** @return list<string> */
    private function listarAssuntosDeEmail(): array
    {
        $arrMensagens = json_decode((string) file_get_contents('http://smtp:1080/messages'), true);
        $arrAssuntos = array_map(static fn(array $arrMensagem): string => iconv('UTF-8', 'ISO-8859-1//TRANSLIT', (string) $arrMensagem['subject']), $arrMensagens);
        return array_values(array_filter($arrAssuntos, static fn(string $strAssunto): bool => strpos($strAssunto, 'Teste Agendamento') === false));
    }

    /** @return array<string, int> */
    private function contarTabelas(): array
    {
        $arrContagem = [];
        foreach ($this->linhas("select table_name as t from information_schema.tables where table_schema=database() and table_type='BASE TABLE' and table_name not like 'seq\\_%'") as $arrTabela) {
            $arrContagem[$arrTabela['t']] = (int) $this->linhas('select count(*) as n from ' . $arrTabela['t'])[0]['n'];
        }
        return $arrContagem;
    }

    /**
     * Mensagens da exceção e das causas encadeadas: prova que a falha veio do ponto do cenário, e não de outro lugar.
     */
    protected static function lerCausas(Throwable $objErro): string
    {
        $arrMensagens = [];
        $arrFila = [$objErro];

        while ($arrFila !== []) {
            $objAtual = array_shift($arrFila);
            if ($objAtual === null) {
                continue;
            }
            $arrMensagens[] = $objAtual->getMessage();
            $arrFila[] = $objAtual->getPrevious();
            if ($objAtual instanceof InfraException) {
                $arrMensagens = array_merge($arrMensagens, self::listarValidacoes($objAtual));
                $arrFila[] = $objAtual->getObjException();
            }
        }

        return implode(' | ', $arrMensagens);
    }

    protected function montarCnpj(int $numSufixo): string
    {
        $strBase = sprintf('11999%03d0001', $numSufixo);
        foreach ([[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $arrPesos) {
            $numSoma = 0;
            foreach ($arrPesos as $numIndice => $numPeso) {
                $numSoma += (int) $strBase[$numIndice] * $numPeso;
            }
            $numResto = $numSoma % 11;
            $strBase .= $numResto < 2 ? '0' : (string) (11 - $numResto);
        }
        return substr($strBase, 0, 2) . '.' . substr($strBase, 2, 3) . '.' . substr($strBase, 5, 3) . '/' . substr($strBase, 8, 4) . '-' . substr($strBase, 12, 2);
    }

    /** Grava um PDF na pasta temporária, como o upload da tela, e devolve o nome. */
    protected function gravarArquivoTemporario(string $strConteudo = self::PDF): string
    {
        $strArquivo = 'integracao_' . getmypid() . '_' . random_int(1000, 9999) . '.pdf';
        file_put_contents(DIR_SEI_TEMP . '/' . $strArquivo, $strConteudo);
        return $strArquivo;
    }

    /**
     * Dados da conclusão da Vinculação, como a tela envia, com o contato da empresa já salvo.
     *
     * @return array<string, mixed>
     */
    protected function montarDadosDaVinculacao(int $numSufixo, string $strRazaoSocial, string $strTipoDocumento, string $strConteudoArquivo, string $strNomeArquivo): array
    {
        $dados = $this->montarPostDaVinculacao($numSufixo, $strRazaoSocial, $strTipoDocumento, $strConteudoArquivo, $strNomeArquivo);
        $dados['idContato'] = (new MdPetVinculoUsuExtRN())->salvarDadosContatoCnpj($dados);
        $this->garantirConexao();

        return $dados;
    }

    /**
     * Dados da Vinculação como a tela envia, antes de salvar o contato da empresa.
     *
     * @return array<string, mixed>
     */
    protected function montarPostDaVinculacao(int $numSufixo, string $strRazaoSocial, string $strTipoDocumento, string $strConteudoArquivo, string $strNomeArquivo): array
    {
        $arrCidade = $this->linhas('select id_uf, id_cidade from cidade order by id_cidade limit 1')[0];
        $arrTipoContato = $this->linhas("select id_tipo_contato from tipo_contato where nome like 'Usu%rios Externos' limit 1")[0];
        $strSeparador = chr(0xB1);
        $arrDocumento = array_fill(0, 15, '');
        $arrDocumento[1] = $strTipoDocumento;
        $arrDocumento[2] = 'Contrato social';
        $arrDocumento[7] = $this->gravarArquivoTemporario($strConteudoArquivo);
        $arrDocumento[9] = $strNomeArquivo;
        $arrDocumento[13] = 'P' . chr(0xFA) . 'blico';

        $_POST = [
            'txtNumeroCnpj' => $this->montarCnpj($numSufixo),
            'hdnInformacaoPj' => implode($strSeparador, [$strRazaoSocial, '', '', 'Rua A 10', '10', 'Sala 1', 'Centro', $arrCidade['id_uf'], $arrCidade['id_cidade'], '70000-000']),
            'slTipoInteressado' => $arrTipoContato['id_tipo_contato'],
            'hdnTbDocumento' => implode($strSeparador, $arrDocumento),
            'hdnTbUsuarioProcuracao' => '',
            'chkDeclaracao' => 'S',
            'hdnIdContatoNovo' => '',
            'hdnIdVinculo' => '',
            'hdnIdContato' => '',
            'hdnNumeroSei' => '',
            'selCargo' => '',
            'selCargoFuncao' => 'Responsavel Legal',
            'txtNumeroCpfResponsavel' => self::CPF_A,
            'pwdsenhaSEI' => '***********',
            'hdnIsWebServiceHabilitado' => 0,
            'txtMotivo' => 'Troca do responsavel',
        ];

        return $_POST;
    }

    protected function obterIdTipoDeDocumentoExterno(): string
    {
        return (string) $this->linhas("select id_serie from serie where sta_aplicabilidade in ('T','E') and sin_ativo='S' order by id_serie limit 1")[0]['id_serie'];
    }

    /**
     * Vincula a empresa com o usuário A, pela RN real, e devolve o contato, o vínculo e o processo.
     *
     * @return array{contato: int, vinculo: int, processo: float}
     */
    protected function vincularEmpresa(int $numSufixo): array
    {
        $this->logarUsuarioExterno(self::USUARIO_A);
        $dados = $this->montarDadosDaVinculacao($numSufixo, 'Empresa Integracao ' . $numSufixo . ' Ltda', $this->obterIdTipoDeDocumentoExterno(), self::PDF, 'contrato.pdf');
        (new MdPetVinculoUsuExtRN())->gerarProcedimentoVinculo($dados);
        $arrVinculo = $this->linhas('select id_md_pet_vinculo as v, id_procedimento as p from md_pet_vinculo where id_contato=' . (int) $dados['idContato'])[0];

        return ['contato' => (int) $dados['idContato'], 'vinculo' => (int) $arrVinculo['v'], 'processo' => (float) $arrVinculo['p']];
    }

    /**
     * Parâmetros da conclusão do Processo Novo, como a tela envia, com o Documento Principal do editor.
     *
     * @param list<string> $arrArquivosComplementares arquivos já gravados na pasta temporária
     * @return array<string, mixed>
     */
    protected function montarParametrosDoProcessoNovo(string $strIdTipo, array $arrArquivosComplementares = []): array
    {
        $objTipo = new MdPetTipoProcessoDTO();
        $objTipo->retTodos();
        $objTipo->setNumIdTipoProcessoPeticionamento($strIdTipo);
        $objTipo = (new MdPetTipoProcessoRN())->consultar($objTipo);
        $strTentativa = MdPetDocPrincipalINT::iniciar($objTipo);
        $strConteudo = '<p>Texto do documento principal.</p>';
        MdPetDocPrincipalINT::salvar($strTentativa, $strConteudo);
        self::registrarUploadExterno(...$arrArquivosComplementares);

        $_POST = [
            'selCargo' => '1', 'pwdsenhaSEI' => base64_encode(md5('teste2026')), 'txtEspecificacaoDocPrincipal' => 'Teste de integracao',
            'nivelAcessoDocPrincipal' => '0', 'grauSigiloDocPrincipal' => '0', 'hdnListaInteressados' => '', 'hdnListaInteressadosIndicados' => '',
            'hipoteseLegalDocPrincipal' => '', 'hipoteseLegalDocEssencial' => '', 'hipoteseLegalDocComplementar' => '', 'id_tipo_procedimento' => $strIdTipo,
            'hdnDocPrincipal' => '', 'hdnDocEssencial' => '', 'hdnDocComplementar' => $this->montarDocumentosDoProcessoNovo($arrArquivosComplementares),
            'hdnIdUnidadeMultiplaSelecionada' => '', MdPetDocPrincipalINT::PARAMETRO => $strTentativa, 'docPrincipalConteudoHTML' => $strConteudo,
        ];

        return $_POST;
    }

    /** @param list<string> $arrArquivos */
    private function montarDocumentosDoProcessoNovo(array $arrArquivos): string
    {
        $arrLinhas = [];
        foreach ($arrArquivos as $strArquivo) {
            $arrLinhas[] = implode(chr(0xB1), ['anexo.pdf', InfraData::getStrDataHoraAtual(), '1 Kb', '', 'P' . chr(0xFA) . 'blico', '', 'Nato-digital', '', $strArquivo, $this->obterIdTipoDeDocumentoExterno(), 'Anexo', '']);
        }
        return implode(chr(0xA5), $arrLinhas);
    }

    /**
     * Abre um processo pelo Processo Novo real, com o usuário A.
     *
     * @return array{id: float, tipo: int}
     */
    /**
     * Abre o Processo Novo no tipo de peticionamento cujo nome termina com o texto informado. O id do tipo depende da ordem
     * em que o seed grava os tipos, então o tipo é localizado pelo nome.
     */
    protected function abrirProcessoNovo(string $strFimDoNomeDoTipo): array
    {
        $this->logarUsuarioExterno(self::USUARIO_A);
        $arrRetorno = (new MdPetProcessoRN())->gerarProcedimento($this->montarParametrosDoProcessoNovo($this->obterIdTipoDePeticionamento($strFimDoNomeDoTipo)));

        return ['id' => (float) $arrRetorno[1]->getDblIdProcedimento(), 'tipo' => (int) $this->linhas('select id_tipo_procedimento as t from procedimento where id_procedimento=' . (float) $arrRetorno[1]->getDblIdProcedimento())[0]['t']];
    }

    /**
     * Parâmetros da conclusão do Intercorrente e da Resposta a Intimação, com os arquivos na pasta temporária.
     *
     * @param array{id: float, tipo: int} $arrProcesso
     * @return array<string, mixed>
     */
    /** Id do tipo de peticionamento do seed cujo nome termina com o texto informado, que deve ser único. */
    protected function obterIdTipoDePeticionamento(string $strFimDoNome): string
    {
        $arrLinhas = $this->linhas("select tp.id_md_pet_tipo_processo as id from md_pet_tipo_processo tp join tipo_procedimento t on t.id_tipo_procedimento=tp.id_tipo_procedimento where t.nome like '%" . $strFimDoNome . "'");
        self::assertCount(1, $arrLinhas, 'Tipo de peticionamento do seed terminado em "' . $strFimDoNome . '"');

        return (string) $arrLinhas[0]['id'];
    }

    protected function montarParametrosDoIntercorrente(array $arrProcesso, int $numDocumentos, string $strTipoDocumento): array
    {
        $arrLinhas = [];
        for ($numDocumento = 1; $numDocumento <= $numDocumentos; $numDocumento++) {
            $arrLinhas[] = implode(chr(0xB1), ['', $strTipoDocumento, 'Complemento', '0', '', 'Nato-digital', '', $this->gravarArquivoTemporario(), '1 Kb', 'documento' . $numDocumento . '.pdf', '', '', '', '', '']);
        }

        return [
            'pwdsenhaSEI' => base64_encode(md5('teste2026')), 'hdnTbDocumento' => implode(chr(0xA5), $arrLinhas), 'selCargo' => '1',
            'id_procedimento' => $arrProcesso['id'], 'id_tipo_procedimento' => $arrProcesso['tipo'],
        ];
    }
}
