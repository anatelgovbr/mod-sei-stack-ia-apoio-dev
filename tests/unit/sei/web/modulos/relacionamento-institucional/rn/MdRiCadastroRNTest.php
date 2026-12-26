<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O modulo nao esta na ConfiguracaoSEI dos testes: o diretorio entra no autoload da InfraPHP so aqui.
infraAdicionarPath('/opt/sei/web/modulos/relacionamento-institucional');

/**
 * Exclusao do Cadastro do Controle de Demandas (MdRiCadastroRN::excluir).
 *
 * As tabelas legadas de UF, Cidade e Localidade sairam na versao 3.1.0: a exclusao apaga so o cadastro.
 * O banco e a sessao sao test doubles, e o teste confere os DELETE enviados ao banco.
 * Cobre tambem o tooltip de proximos prazos (MdRiCadastroRN::getBlocosPrazoTooltipProcesso).
 */
#[CoversClass(MdRiCadastroRN::class)]
final class MdRiCadastroRNTest extends BaseTest
{
    private const ID_CONTATO_DEMANDANTE = 10;

    /**
     * @param list<int> $arrIdCadastro
     * @param list<array{tabela: string, filtro: array<string, int>}> $arrComandosEsperados
     */
    #[DataProvider('cadastrosExcluidos')]
    public function testExcluirApagaSoOsCadastros(array $arrIdCadastro, array $arrComandosEsperados): void
    {
        // Arrange
        $arrObjCadastroDTO = self::criarCadastros($arrIdCadastro);

        // Act
        (new MdRiCadastroRN())->excluir($arrObjCadastroDTO);

        // Assert
        self::assertEquals($arrComandosEsperados, self::lerComandosExecutados($this->objBanco->arrComandos));
        self::assertSame([], $this->listarConsultas());
        self::assertSame(['abrir', 'confirmar'], $this->objBanco->arrTransacoes);
    }

    /** @return iterable<string, array{0: list<int>, 1: list<array<string, mixed>>}> */
    public static function cadastrosExcluidos(): iterable
    {
        yield 'um cadastro' => [
            [10],
            [
                ['tabela' => 'md_ri_cadastro', 'filtro' => ['id_md_ri_cadastro' => 10]],
            ],
        ];
        yield 'dois cadastros' => [
            [10, 11],
            [
                ['tabela' => 'md_ri_cadastro', 'filtro' => ['id_md_ri_cadastro' => 10]],
                ['tabela' => 'md_ri_cadastro', 'filtro' => ['id_md_ri_cadastro' => 11]],
            ],
        ];
    }

    /**
     * @param array{permissao_negada: string, linhas_afetadas: list<int>} $preparar
     * @param array{erro: string, comandos: list<string>} $resultadoEsperado
     */
    #[DataProvider('exclusoesRecusadas')]
    public function testExcluirRecusadoNaoApagaOCadastro(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objSessao->negarPermissao($preparar['permissao_negada']);
        $this->objBanco->afetarLinhas(...$preparar['linhas_afetadas']);
        $arrObjCadastroDTO = self::criarCadastros([10]);

        // Act
        $e = self::capturarInfraException(fn() => (new MdRiCadastroRN())->excluir($arrObjCadastroDTO));

        // Assert
        self::assertStringContainsString($resultadoEsperado['erro'], $e->getStrDescricao());
        self::assertSame($resultadoEsperado['comandos'], array_column(self::lerComandosExecutados($this->objBanco->arrComandos), 'tabela'));
        self::assertSame(['abrir', 'cancelar'], $this->objBanco->arrTransacoes);
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>}> */
    public static function exclusoesRecusadas(): iterable
    {
        yield 'sem permissao de excluir' => [
            ['permissao_negada' => 'md_ri_cadastro_excluir', 'linhas_afetadas' => []],
            ['erro' => 'Acesso negado a este recurso (md_ri_cadastro_excluir)', 'comandos' => []],
        ];
        yield 'cadastro removido por outra sessao no meio da exclusao' => [
            ['permissao_negada' => 'nenhuma', 'linhas_afetadas' => [0]],
            ['erro' => 'encontrado em md_ri_cadastro', 'comandos' => ['md_ri_cadastro']],
        ];
    }

    /**
     * A limpeza feita na alteracao do cadastro nao toca nos itens do Controle sobre a Demanda: quem decide o que entra
     * e o que sai e o salvarLote. Antes, a limpeza apagava os itens e o salvarLote os recriava com id novo.
     *
     * @param list<int> $arrIdItens
     */
    #[DataProvider('itensDoControleNaAlteracao')]
    public function testLimpezaDaAlteracaoPreservaOsItensDoControleSobreADemanda(array $arrIdItens): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_ctrl_demanda\b/', array_map(static fn(int $numIdItem) => ['idmdrictrldemanda' => $numIdItem, 'idmdricadastro' => 64], $arrIdItens));
        $objCadastroDTO = self::criarCadastros([64])[0];

        // Act
        (new MdRiCadastroRN())->limparRelacionamentosDemandaExterna($objCadastroDTO);

        // Assert
        self::assertSame([], self::listarItensDoControleExcluidos($this->objBanco->arrComandos));
    }

    /** @return iterable<string, array{0: list<int>}> */
    public static function itensDoControleNaAlteracao(): iterable
    {
        yield 'cadastro com dois itens' => [[148, 144]];
        yield 'cadastro sem item' => [[]];
    }

    /**
     * A limpeza feita no alterar do Cadastro nao apaga as Referencias: a tela de Cadastro nao as envia, e a tela de
     * Referencias grava cada uma na hora. Antes, salvar o Cadastro apagava as Referencias do processo.
     *
     * @param list<array{0: int, 1: string}> $arrReferencias id do Tipo de Referencia e Numero
     */
    #[DataProvider('referenciasNaAlteracao')]
    public function testLimpezaDaAlteracaoPreservaAsReferencias(array $arrReferencias): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_rel_cad_tp_ctrl\b/', self::montarLinhasReferencia(64, $arrReferencias));
        $objCadastroDTO = self::criarCadastros([64])[0];

        // Act
        (new MdRiCadastroRN())->limparRelacionamentosDemandaExterna($objCadastroDTO);

        // Assert
        self::assertSame([], self::listarReferenciasExcluidas($this->objBanco->arrComandos));
    }

    /** @return iterable<string, array{0: list<array{0: int, 1: string}>}> */
    public static function referenciasNaAlteracao(): iterable
    {
        yield 'cadastro com duas referencias' => [[[2, 'OF-123'], [5, '9876']]];
        yield 'cadastro sem referencia' => [[]];
    }

    /**
     * Salvar o Cadastro de novo nao troca o autor, a unidade nem a data de criacao: o UPDATE do Cadastro deixa as tres
     * colunas de fora, mesmo quando a tela as envia com o usuario, a unidade e a hora de quem salva.
     *
     * @param array{autoria: bool} $preparar
     */
    #[DataProvider('alteracoesDoCadastroComAutoria')]
    public function testAlterarMantemAutorEDataDeCriacaoDoCadastro(array $preparar): void
    {
        // Arrange
        $this->objBanco->responder('/FROM documento\b/', [['iddocumento' => 1988505, 'staprotocoloprotocolo' => 'R']]);
        $this->objBanco->responder('/FROM participante\b/', [['idprotocolo' => 1988505, 'staparticipacao' => 'R', 'idcontato' => self::ID_CONTATO_DEMANDANTE]]);
        $this->prepararValidacaoDemandante([], []);
        $objCadastroDTO = self::criarCadastroParaSalvar([1988505]);
        $objClassificacaoDTO = new MdRiRelCadastroClassificacaoTemaDTO();
        $objClassificacaoDTO->setNumIdClassificacaoTema(1);
        $objClassificacaoDTO->setNumIdSubtema(2);
        $objCadastroDTO->setArrMdRiRelCadastroClassificacaoTemaDTO([$objClassificacaoDTO]);
        if ($preparar['autoria']) {
            $objCadastroDTO->setNumIdUsuario(100000001);
            $objCadastroDTO->setNumIdUnidade(110000856);
            $objCadastroDTO->setDthDataCriacao('10/12/2026 17:15:29');
        }

        // Act
        (new MdRiCadastroRN())->alterar($objCadastroDTO);

        // Assert
        $arrUpdate = array_values(preg_grep('/^UPDATE md_ri_cadastro\b/', array_column($this->objBanco->arrComandos, 'sql')));
        self::assertCount(1, $arrUpdate);
        self::assertMatchesRegularExpression('/\bid_documento\b/', $arrUpdate[0]);
        self::assertDoesNotMatchRegularExpression('/\b(id_usuario|id_unidade|dta_criacao)\b/', $arrUpdate[0]);
    }

    /** @return iterable<string, array{0: array{autoria: bool}}> */
    public static function alteracoesDoCadastroComAutoria(): iterable
    {
        yield 'tela envia autor, unidade e data de quem salva' => [['autoria' => true]];
        yield 'alteracao sem autoria no DTO' => [['autoria' => false]];
    }

    /**
     * As duas exclusoes do cadastro apagam as Referencias dele, porque a limpeza do alterar deixou de apaga-las.
     *
     * @param string $strExclusao cadastro ou definitiva
     * @param list<array{0: int, 1: string}> $arrReferencias id do Tipo de Referencia e Numero
     */
    #[DataProvider('exclusoesDoCadastroComReferencias')]
    public function testExclusaoDoCadastroApagaAsReferencias(string $strExclusao, array $arrReferencias): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_cadastro\b/', [['idmdricadastro' => 64, 'idprocedimento' => 1988632, 'idgrupoparam' => 1, 'idtipocontroledemanda' => 3]]);
        $this->objBanco->responder('/FROM md_ri_rel_cad_tp_ctrl\b/', self::montarLinhasReferencia(64, $arrReferencias));
        $objRN = new MdRiCadastroRN();

        // Act
        $strExclusao === 'cadastro'
            ? $objRN->excluirCadastroRI([1988632, 64])
            : $objRN->excluirCadastroRIDefinitivoPorProcedimento([1988632, 64]);

        // Assert
        self::assertSame($arrReferencias, self::listarReferenciasExcluidas($this->objBanco->arrComandos));
    }

    /** @return iterable<string, array{0: string, 1: list<array{0: int, 1: string}>}> */
    public static function exclusoesDoCadastroComReferencias(): iterable
    {
        yield 'exclusao do cadastro com duas referencias' => ['cadastro', [[2, 'OF-123'], [5, '9876']]];
        yield 'exclusao definitiva com uma referencia' => ['definitiva', [[2, 'OF-123']]];
        yield 'exclusao definitiva sem referencia' => ['definitiva', []];
    }

    /**
     * A exclusao do cadastro remove os itens do Controle sobre a Demanda quando nao ha resposta; com resposta, recusa
     * apontando para o fieldset de Respostas do Cadastro, porque a tela de Respostas deixou de existir.
     *
     * @param array{respostas: int, itens: list<int>} $preparar
     * @param array{itens_excluidos: list<int>, erro: string} $resultadoEsperado
     */
    #[DataProvider('exclusoesDoCadastroComItens')]
    public function testExcluirCadastroRemoveOsItensDoControleSobreADemandaSemResposta(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_cadastro\b/', [['idmdricadastro' => 64, 'idprocedimento' => 1988632, 'idgrupoparam' => 1, 'idtipocontroledemanda' => 3]]);
        $this->objBanco->responderAntes('/COUNT.* FROM md_ri_resposta\b/', [['total' => $preparar['respostas']]]);
        $this->objBanco->responder('/FROM md_ri_ctrl_demanda\b/', array_map(static fn(int $numIdItem) => ['idmdrictrldemanda' => $numIdItem, 'idmdricadastro' => 64], $preparar['itens']));
        $strErro = '';

        // Act
        try {
            (new MdRiCadastroRN())->excluirCadastroRI([1988632, 64]);
        } catch (InfraException $e) {
            $strErro = implode("\n", array_map(static fn($v) => $v->getStrDescricao(), $e->getArrObjInfraValidacao() ?? []));
        }

        // Assert
        self::assertSame($resultadoEsperado['itens_excluidos'], self::listarItensDoControleExcluidos($this->objBanco->arrComandos));
        self::assertStringContainsString($resultadoEsperado['erro'], $strErro);
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>}> */
    public static function exclusoesDoCadastroComItens(): iterable
    {
        yield 'cadastro sem resposta remove os dois itens' => [
            ['respostas' => 0, 'itens' => [148, 144]],
            ['itens_excluidos' => [148, 144], 'erro' => ''],
        ];
        yield 'cadastro com resposta e recusado sem remover item' => [
            ['respostas' => 1, 'itens' => [148, 144]],
            ['itens_excluidos' => [], 'erro' => 'da tela "Controle de Demandas - Cadastro"'],
        ];
    }

    /**
     * Exclusao definitiva: as Solicitacoes antigas do cadastro saem antes dos Controles e do cadastro (ADR-RI-005).
     *
     * @param array{solicitacoes: list<int>} $preparar
     * @param list<string> $arrTabelasEsperadas
     */
    #[DataProvider('exclusoesDefinitivasComSolicitacao')]
    public function testExclusaoDefinitivaApagaAntesAsSolicitacoesAntigas(array $preparar, array $arrTabelasEsperadas): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_cadastro\b/', [['idmdricadastro' => 64, 'idprocedimento' => 1988632, 'idgrupoparam' => 1, 'idtipocontroledemanda' => 3]]);
        $this->objBanco->responder('/FROM md_ri_ctrl_demanda\b/', [['idmdrictrldemanda' => 148, 'idmdricadastro' => 64]]);
        $this->objBanco->responder('/FROM md_ri_rel_reit_doc\b/', array_map(static fn(int $numId) => ['idmdrirelreitdoc' => $numId], $preparar['solicitacoes']), ['64']);
        $this->objBanco->responder('/FROM md_ri_resposta_reiteracao\b/', [['idmdrirespostareiteracao' => 7]]);
        $this->objBanco->responder('/FROM md_ri_rel_reit_unid\b/', [['idmdrirelreitunid' => 3]]);

        // Act
        (new MdRiCadastroRN())->excluirCadastroRIDefinitivoPorProcedimento([1988632, 64]);

        // Assert
        $arrTabelas = array_column(self::lerComandosExecutados($this->objBanco->arrComandos), 'tabela');
        self::assertSame($arrTabelasEsperadas, array_values(array_intersect($arrTabelas, ['md_ri_resposta_reiteracao', 'md_ri_rel_reit_unid', 'md_ri_rel_reit_doc', 'md_ri_ctrl_demanda', 'md_ri_cadastro'])));
    }

    /** @return iterable<string, array{0: array<string, list<int>>, 1: list<string>}> */
    public static function exclusoesDefinitivasComSolicitacao(): iterable
    {
        yield 'cadastro com solicitacao antiga' => [
            ['solicitacoes' => [41]],
            ['md_ri_resposta_reiteracao', 'md_ri_rel_reit_unid', 'md_ri_rel_reit_doc', 'md_ri_ctrl_demanda', 'md_ri_cadastro'],
        ];
        yield 'cadastro sem solicitacao antiga' => [
            ['solicitacoes' => []],
            ['md_ri_ctrl_demanda', 'md_ri_cadastro'],
        ];
    }

    /**
     * Tooltip de proximos prazos (arvore e listagem de processos): cada linha mostra "Documento - Identificacao".
     * Os numeros dos documentos vem de uma unica consulta em lote, sem consulta por controle.
     *
     * @param array{controles: list<array<string, mixed>>, documentos: list<array<string, mixed>>} $preparar
     * @param array{linhas: list<string>, consultas_documento: int} $resultadoEsperado
     */
    #[DataProvider('prazosDosControles')]
    public function testBlocoDePrazosMostraDocumentoAntesDaIdentificacao(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_ctrl_demanda\b/', $preparar['controles']);
        $this->objBanco->responder('/FROM documento\b/', $preparar['documentos']);
        $arrObjCadastroDTO = self::criarCadastros([63]);

        // Act
        $arrBlocos = (new MdRiCadastroRN())->getBlocosPrazoTooltipProcesso($arrObjCadastroDTO);

        // Assert
        self::assertSame($resultadoEsperado['linhas'], array_slice(explode("\n", $arrBlocos[0]), 1));
        self::assertCount($resultadoEsperado['consultas_documento'], preg_grep('/FROM documento\b/', array_column($this->objBanco->arrConsultas, 'sql')));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>}> */
    public static function prazosDosControles(): iterable
    {
        $arrControle = ['idmdrictrldemanda' => 5, 'idmdricadastro' => 63, 'iddocumento' => 1988505, 'identificacao' => '1', 'datafinalresposta' => '2099-12-31', 'sinprazoresposta' => 'S'];
        $arrDocumento = ['iddocumento' => 1988505, 'protocolodocumentoformatado' => '0210873'];

        yield 'controle pendente com documento' => [
            ['controles' => [$arrControle], 'documentos' => [$arrDocumento]],
            ['linhas' => ['31/12/2099 (0210873 - 1)'], 'consultas_documento' => 1],
        ];
        yield 'dois controles de documentos diferentes em uma consulta' => [
            [
                'controles' => [$arrControle, ['idmdrictrldemanda' => 6, 'iddocumento' => 1988600, 'identificacao' => '2', 'datafinalresposta' => '2099-12-30'] + $arrControle],
                'documentos' => [$arrDocumento, ['iddocumento' => 1988600, 'protocolodocumentoformatado' => '0214289']],
            ],
            ['linhas' => ['30/12/2099 (0214289 - 2)', '31/12/2099 (0210873 - 1)'], 'consultas_documento' => 1],
        ];
        yield 'documento do controle nao encontrado mostra so a identificacao' => [
            ['controles' => [$arrControle], 'documentos' => []],
            ['linhas' => ['31/12/2099 (1)'], 'consultas_documento' => 1],
        ];
        yield 'controle sem documento nao consulta documento' => [
            ['controles' => [['iddocumento' => null] + $arrControle], 'documentos' => [$arrDocumento]],
            ['linhas' => ['31/12/2099 (1)'], 'consultas_documento' => 0],
        ];
    }

    /**
     * Icone do Controle de Demandas: as tabelas de Solicitacao ficam sem uso ate a 3.2.0 (ADR-RI-004), e o resumo do item
     * nao as consulta. A Solicitacao virou Controle sobre a Demanda e entra no resumo como os demais itens.
     *
     * @param array{respostas: int} $preparar
     * @param array{estado: string, consultas_solicitacao: list<string>} $resultadoEsperado
     */
    #[DataProvider('itensDoResumoDoIcone')]
    public function testResumoDoIconeNaoConsultaTabelasDeSolicitacao(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_ctrl_demanda\b/', [['idmdrictrldemanda' => 5, 'idmdricadastro' => 63, 'identificacao' => '1', 'datafinalresposta' => '2099-12-31', 'sinprazoresposta' => 'S']]);
        $this->objBanco->responder('/FROM md_ri_resposta\b/', array_fill(0, $preparar['respostas'], ['idmdrictrldemanda' => 5]));
        $arrObjCadastroDTO = self::criarCadastros([63]);

        // Act
        $arrResumo = (new MdRiCadastroRN())->getResumoSituacaoIconesProcesso($arrObjCadastroDTO);

        // Assert
        self::assertSame($resultadoEsperado, [
            'estado' => MdRiCadastroRN::obterEstadoSituacao($arrResumo),
            'consultas_solicitacao' => array_values(preg_grep('/\bmd_ri_(rel_reit_doc|rel_reit_unid|resposta_reiteracao|tipo_reiteracao)\b/', $this->listarConsultas())),
        ]);
    }

    /** @return iterable<string, array{0: array<string, int>, 1: array<string, mixed>}> */
    public static function itensDoResumoDoIcone(): iterable
    {
        yield 'item com resposta de merito' => [
            ['respostas' => 1],
            ['estado' => MdRiCadastroRN::SITUACAO_CONCLUIDA, 'consultas_solicitacao' => []],
        ];
        yield 'item sem resposta com prazo futuro' => [
            ['respostas' => 0],
            ['estado' => MdRiCadastroRN::SITUACAO_PENDENTE_VIGENTE, 'consultas_solicitacao' => []],
        ];
    }

    /**
     * Icone do Controle de Demandas: a Situacao do item nao muda a cor. Valem so a resposta de merito e o prazo, e o
     * item com resposta de merito acende a bolinha verde mesmo com Situacao que nao conclui o fluxo.
     * As respostas de merito de todos os itens vem de uma consulta so.
     *
     * @param array{itens: list<array<string, mixed>>, respondidos: list<int>} $preparar
     */
    #[DataProvider('itensComSituacaoNoIcone')]
    public function testResumoDoIconeIgnoraASituacaoDoItem(array $preparar, string $strEstadoEsperado): void
    {
        // Arrange
        $arrItemPadrao = ['idmdricadastro' => 63, 'identificacao' => '1', 'datafinalresposta' => '2099-12-31', 'sinprazoresposta' => 'S', 'idmdrictrldemsituacao' => null, 'sinconcluifluxosituacao' => null];
        $this->objBanco->responder('/FROM md_ri_ctrl_demanda\b/', array_map(static fn(array $arrItem) => $arrItem + $arrItemPadrao, $preparar['itens']));
        $this->objBanco->responder('/FROM md_ri_resposta\b/', array_map(static fn(int $numIdItem) => ['idmdrictrldemanda' => $numIdItem], $preparar['respondidos']));
        $arrObjCadastroDTO = self::criarCadastros([63]);

        // Act
        $arrResumo = (new MdRiCadastroRN())->getResumoSituacaoIconesProcesso($arrObjCadastroDTO);

        // Assert
        self::assertSame(
            ['estado' => $strEstadoEsperado, 'consultas_resposta' => 1],
            ['estado' => MdRiCadastroRN::obterEstadoSituacao($arrResumo), 'consultas_resposta' => count(preg_grep('/FROM md_ri_resposta\b/', $this->listarConsultas()))]
        );
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string}> */
    public static function itensComSituacaoNoIcone(): iterable
    {
        $arrConclui = ['idmdrictrldemsituacao' => 9, 'sinconcluifluxosituacao' => 'S'];
        $arrNaoConclui = ['idmdrictrldemsituacao' => 8, 'sinconcluifluxosituacao' => 'N'];

        yield 'situacao que conclui o fluxo sem resposta no prazo fica pendente' => [
            ['itens' => [['idmdrictrldemanda' => 5] + $arrConclui], 'respondidos' => []],
            MdRiCadastroRN::SITUACAO_PENDENTE_VIGENTE,
        ];
        yield 'situacao que conclui o fluxo sem resposta com o prazo vencido fica vencida' => [
            ['itens' => [['idmdrictrldemanda' => 5, 'datafinalresposta' => '2020-01-01'] + $arrConclui], 'respondidos' => []],
            MdRiCadastroRN::SITUACAO_PENDENTE_VENCIDA,
        ];
        yield 'situacao que nao conclui com resposta de merito no prazo fica respondida' => [
            ['itens' => [['idmdrictrldemanda' => 5] + $arrNaoConclui], 'respondidos' => [5]],
            MdRiCadastroRN::SITUACAO_CONCLUIDA,
        ];
        yield 'situacao que nao conclui com resposta de merito e prazo vencido fica respondida' => [
            ['itens' => [['idmdrictrldemanda' => 5, 'datafinalresposta' => '2020-01-01'] + $arrNaoConclui], 'respondidos' => [5]],
            MdRiCadastroRN::SITUACAO_CONCLUIDA,
        ];
        yield 'situacao que nao conclui sem resposta e sem prazo aguarda resposta' => [
            ['itens' => [['idmdrictrldemanda' => 5, 'datafinalresposta' => null, 'sinprazoresposta' => 'N'] + $arrNaoConclui], 'respondidos' => []],
            MdRiCadastroRN::SITUACAO_AGUARDANDO_RESPOSTA,
        ];
        yield 'item sem situacao com resposta de merito' => [
            ['itens' => [['idmdrictrldemanda' => 5]], 'respondidos' => [5]],
            MdRiCadastroRN::SITUACAO_CONCLUIDA,
        ];
        yield 'dois itens com um respondido sem situacao acende a bolinha' => [
            ['itens' => [['idmdrictrldemanda' => 5], ['idmdrictrldemanda' => 6, 'identificacao' => '2']], 'respondidos' => [5]],
            MdRiCadastroRN::SITUACAO_PARCIAL_VIGENTE,
        ];
        yield 'dois itens com o respondido em situacao que nao conclui acende a bolinha' => [
            ['itens' => [['idmdrictrldemanda' => 5] + $arrNaoConclui, ['idmdrictrldemanda' => 6, 'identificacao' => '2']], 'respondidos' => [5]],
            MdRiCadastroRN::SITUACAO_PARCIAL_VIGENTE,
        ];
    }

    /**
     * Bolinha verde do Tipo de Controle com resposta parcial so entre demandas do mesmo documento (sin_parcial_mesmo_doc):
     * acende quando um item pendente tem irma do mesmo documento com resposta de merito. Tipo sem a marcacao segue a
     * regra anterior, e o processo com Demandas de Tipos diferentes soma a bolinha de cada Demanda.
     *
     * @param array{cadastros: array<int, list<array<string, mixed>>>, tipos_parcial: list<int>, respondidos: list<int>} $preparar
     */
    #[DataProvider('itensComIrmasNoIcone')]
    public function testBolinhaDoTipoComParcialSoNoMesmoDocumento(array $preparar, string $strEstadoEsperado): void
    {
        // Arrange
        $arrItemPadrao = ['identificacao' => '1', 'datafinalresposta' => '2099-12-31', 'sinprazoresposta' => 'S', 'iddocumento' => 100, 'idtipocontroledemandacadastro' => 3];
        foreach ($preparar['cadastros'] as $numIdCadastro => $arrItens) {
            $this->objBanco->responder('/FROM md_ri_ctrl_demanda\b/', array_map(static fn(array $arrItem) => $arrItem + ['idmdricadastro' => $numIdCadastro] + $arrItemPadrao, $arrItens), [(string)$numIdCadastro]);
        }
        $this->objBanco->responder('/FROM md_ri_tp_ctrl_demanda\b/', array_map(static fn(int $numIdTipo) => ['idtipocontroledemanda' => $numIdTipo], $preparar['tipos_parcial']));
        $this->objBanco->responder('/FROM md_ri_resposta\b/', array_map(static fn(int $numIdItem) => ['idmdrictrldemanda' => $numIdItem], $preparar['respondidos']));
        $arrObjCadastroDTO = self::criarCadastros(array_keys($preparar['cadastros']));

        // Act
        $arrResumo = (new MdRiCadastroRN())->getResumoSituacaoIconesProcesso($arrObjCadastroDTO);

        // Assert
        self::assertSame($strEstadoEsperado, MdRiCadastroRN::obterEstadoSituacao($arrResumo));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string}> */
    public static function itensComIrmasNoIcone(): iterable
    {
        $arrRespondido = ['idmdrictrldemanda' => 5];
        $arrIrmaPendente = ['idmdrictrldemanda' => 6, 'identificacao' => '2'];
        $arrOutroDocumentoPendente = ['iddocumento' => 200] + $arrIrmaPendente;

        yield 'pendente com irma do mesmo documento respondida' => [
            ['cadastros' => [63 => [$arrRespondido, $arrIrmaPendente]], 'tipos_parcial' => [3], 'respondidos' => [5]],
            MdRiCadastroRN::SITUACAO_PARCIAL_VIGENTE,
        ];
        yield 'pendente vencido com irma respondida continua vermelho com bolinha' => [
            ['cadastros' => [63 => [$arrRespondido, ['datafinalresposta' => '2020-01-01'] + $arrIrmaPendente]], 'tipos_parcial' => [3], 'respondidos' => [5]],
            MdRiCadastroRN::SITUACAO_PARCIAL_VENCIDA,
        ];
        yield 'resposta de outro documento nao acende' => [
            ['cadastros' => [63 => [$arrRespondido, $arrOutroDocumentoPendente]], 'tipos_parcial' => [3], 'respondidos' => [5]],
            MdRiCadastroRN::SITUACAO_PENDENTE_VIGENTE,
        ];
        yield 'pendente sem irma nao acende' => [
            ['cadastros' => [63 => [$arrIrmaPendente]], 'tipos_parcial' => [3], 'respondidos' => []],
            MdRiCadastroRN::SITUACAO_PENDENTE_VIGENTE,
        ];
        yield 'item sem documento nao tem irma' => [
            ['cadastros' => [63 => [['iddocumento' => null] + $arrRespondido, ['iddocumento' => null] + $arrIrmaPendente]], 'tipos_parcial' => [3], 'respondidos' => [5]],
            MdRiCadastroRN::SITUACAO_PENDENTE_VIGENTE,
        ];
        yield 'tipo sem a marcacao acende com resposta de outro documento como hoje' => [
            ['cadastros' => [63 => [$arrRespondido, $arrOutroDocumentoPendente]], 'tipos_parcial' => [], 'respondidos' => [5]],
            MdRiCadastroRN::SITUACAO_PARCIAL_VIGENTE,
        ];
        yield 'tipos diferentes no processo somam a bolinha de cada demanda' => [
            [
                'cadastros' => [
                    63 => [$arrIrmaPendente],
                    64 => [['idmdrictrldemanda' => 7, 'iddocumento' => 300, 'idtipocontroledemandacadastro' => 4], ['idmdrictrldemanda' => 8, 'iddocumento' => 400, 'identificacao' => '2', 'idtipocontroledemandacadastro' => 4]],
                ],
                'tipos_parcial' => [3],
                'respondidos' => [7],
            ],
            MdRiCadastroRN::SITUACAO_PARCIAL_VIGENTE,
        ];
    }

    /**
     * Validacao de todos os Demandantes do grid antes de salvar o Cadastro (AJAX md_ri_validar_dados_demandante),
     * conforme as validacoes marcadas no Tipo de Controle de Demanda da sessao. Natureza Pessoa Juridica aceita Pessoa
     * Fisica associada a uma Pessoa Juridica; contato sem associacao tem o proprio id como associado. Cada Demandante
     * com pendencia gera uma mensagem, em ordem de nome.
     *
     * @param array{codigos: list<string>, ids: list<int>, contatos: list<array<string, mixed>>} $preparar
     * @param list<string> $arrMensagensEsperadas
     */
    #[DataProvider('demandantesValidados')]
    public function testValidarDemandantesDevolveUmaMensagemPorDemandanteComPendencia(array $preparar, array $arrMensagensEsperadas): void
    {
        // Arrange
        $this->prepararValidacaoDemandante($preparar['codigos'], ...$preparar['contatos']);

        // Act
        $arrMensagens = (new MdRiCadastroRN())->validarDemandantes($preparar['ids']);

        // Assert
        self::assertSame($arrMensagensEsperadas, $arrMensagens);
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: list<string>}> */
    public static function demandantesValidados(): iterable
    {
        $arrTodas = [
            MdRiGrupoParamRegraDTO::VALIDACAO_DEMANDANTE_CARGO,
            MdRiGrupoParamRegraDTO::VALIDACAO_DEMANDANTE_NATUREZA_PESSOA_JURIDICA,
            MdRiGrupoParamRegraDTO::VALIDACAO_DEMANDANTE_PESSOA_JURIDICA_ASSOCIADA,
            MdRiGrupoParamRegraDTO::VALIDACAO_DEMANDANTE_ENDERECO_COMPLETO,
        ];
        $arrPessoaFisicaSemPj = ['idcontatoassociado' => self::ID_CONTATO_DEMANDANTE, 'stanaturezacontatoassociado' => 'F'];
        $strCabecalho = "O cadastro do Demandante \"Fulano\" está incompleto ou incorreto. Na seção Demandante, use a ação 'Consultar/Alterar Dados do Demandante' para corrigir o cadastro e depois salve novamente.\n\nPendências:\n";

        $arrUmDemandante = ['ids' => [self::ID_CONTATO_DEMANDANTE]];
        $strPendenciaNatureza = "- A Natureza do Contato deve ser Pessoa Jurídica ou Pessoa Física associada a uma Pessoa Jurídica.\n";
        $strTipoNaoPermitido = 'O Tipo de Contato do Demandante (Cidadão) não é permitido para este Tipo de Controle de Demanda.';

        yield 'pessoa juridica sem cargo com todas as validacoes' => [
            ['codigos' => $arrTodas, 'contatos' => [['stanatureza' => 'J', 'idcontatoassociado' => self::ID_CONTATO_DEMANDANTE, 'stanaturezacontatoassociado' => 'J', 'idcargo' => null]]] + $arrUmDemandante,
            [],
        ];
        yield 'pessoa fisica associada a pessoa juridica e com cargo' => [
            ['codigos' => $arrTodas, 'contatos' => [[]]] + $arrUmDemandante,
            [],
        ];
        yield 'pessoa fisica sem pessoa juridica associada com natureza e pj associada marcadas' => [
            ['codigos' => $arrTodas, 'contatos' => [$arrPessoaFisicaSemPj]] + $arrUmDemandante,
            [$strCabecalho . $strPendenciaNatureza],
        ];
        yield 'pessoa fisica associada a outra pessoa fisica' => [
            ['codigos' => [MdRiGrupoParamRegraDTO::VALIDACAO_DEMANDANTE_PESSOA_JURIDICA_ASSOCIADA], 'contatos' => [['stanaturezacontatoassociado' => 'F']]] + $arrUmDemandante,
            [$strCabecalho . "- Pessoa Jurídica associada não informada.\n"],
        ];
        yield 'pessoa fisica sem cargo' => [
            ['codigos' => [MdRiGrupoParamRegraDTO::VALIDACAO_DEMANDANTE_CARGO], 'contatos' => [['idcargo' => null]]] + $arrUmDemandante,
            [$strCabecalho . "- Cargo não informado.\n"],
        ];
        yield 'endereco proprio sem bairro e cep' => [
            ['codigos' => [MdRiGrupoParamRegraDTO::VALIDACAO_DEMANDANTE_ENDERECO_COMPLETO], 'contatos' => [['bairro' => '', 'cep' => null]]] + $arrUmDemandante,
            [$strCabecalho . "- Endereço incompleto: faltam Bairro e CEP.\n"],
        ];
        yield 'endereco da pessoa juridica associada sem cidade' => [
            ['codigos' => [MdRiGrupoParamRegraDTO::VALIDACAO_DEMANDANTE_ENDERECO_COMPLETO], 'contatos' => [['sinenderecoassociado' => 'S', 'nomecidadecontatoassociado' => ' ']]] + $arrUmDemandante,
            [$strCabecalho . "- Endereço incompleto: falta Cidade.\n"],
        ];
        yield 'pessoa fisica sem pessoa juridica, sem cargo e sem endereco, estado e cidade' => [
            ['codigos' => $arrTodas, 'contatos' => [$arrPessoaFisicaSemPj + ['idcargo' => null, 'endereco' => '', 'siglauf' => null, 'nomecidade' => null]]] + $arrUmDemandante,
            [$strCabecalho . $strPendenciaNatureza . "- Endereço incompleto: faltam Endereço, Estado e Cidade.\n- Cargo não informado.\n"],
        ];
        yield 'tipo de contato nao permitido' => [
            ['codigos' => $arrTodas, 'contatos' => [['idtipocontato' => 9, 'nometipocontato' => 'Cidadão']]] + $arrUmDemandante,
            [$strTipoNaoPermitido],
        ];
        yield 'tres demandantes no grid: um sem pessoa juridica, um correto e um de tipo nao permitido' => [
            [
                'codigos' => [MdRiGrupoParamRegraDTO::VALIDACAO_DEMANDANTE_NATUREZA_PESSOA_JURIDICA],
                'ids' => [11, 12, 13],
                'contatos' => [
                    ['idcontato' => 11, 'nome' => 'Ana'] + $arrPessoaFisicaSemPj,
                    ['idcontato' => 12, 'nome' => 'Bruno'],
                    ['idcontato' => 13, 'nome' => 'Carla', 'idtipocontato' => 9, 'nometipocontato' => 'Cidadão'],
                ],
            ],
            [str_replace('"Fulano"', '"Ana"', $strCabecalho) . $strPendenciaNatureza, $strTipoNaoPermitido],
        ];
        yield 'tipo de controle sem validacao do demandante' => [
            ['codigos' => [], 'contatos' => [$arrPessoaFisicaSemPj]] + $arrUmDemandante,
            [],
        ];
        yield 'grid sem demandante' => [
            ['codigos' => $arrTodas, 'ids' => [], 'contatos' => [$arrPessoaFisicaSemPj]],
            [],
        ];
    }

    /**
     * Ao salvar, os Demandantes de todos os documentos da Demanda (principal e grid de documentos) sao conferidos
     * contra as validacoes do Tipo de Controle de Demanda: Remetentes dos documentos externos e Interessados dos
     * internos, sem repetir contato. Com pendencia, o salvamento e recusado sem gravar nada, com uma mensagem por
     * Demandante.
     *
     * @param array{codigos: list<string>, ids_documento: list<int>, documentos: list<array<string, mixed>>, participantes: list<array<string, mixed>>, contatos: list<array<string, mixed>>} $preparar
     * @param array{validacoes: list<string>, contatos_conferidos: list<list<string>>} $resultadoEsperado
     */
    #[DataProvider('demandantesConferidosAoSalvar')]
    public function testAlterarConfereOsDemandantesDeTodosOsDocumentosDaDemanda(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_rel_gp_regra_tp_cont\b/', []);
        $this->objBanco->responder('/FROM documento\b/', $preparar['documentos']);
        $this->objBanco->responder('/FROM participante\b/', $preparar['participantes']);
        $this->prepararValidacaoDemandante($preparar['codigos'], ...$preparar['contatos']);
        $objCadastroDTO = self::criarCadastroParaSalvar($preparar['ids_documento']);

        // Act
        $e = self::capturarInfraException(fn() => (new MdRiCadastroRN())->alterar($objCadastroDTO));

        // Assert
        self::assertSame($resultadoEsperado['validacoes'], array_values(preg_grep('/^O cadastro do Demandante /', array_map(static fn($v) => $v->getStrDescricao(), $e->getArrObjInfraValidacao() ?? []))));
        self::assertSame([], $this->objBanco->arrComandos);
        self::assertSame(['abrir', 'cancelar'], $this->objBanco->arrTransacoes);
        $arrConsultasContato = array_filter($this->objBanco->arrConsultas, static fn(array $c) => preg_match('/FROM contato\b/', $c['sql']) === 1);
        self::assertSame($resultadoEsperado['contatos_conferidos'], array_values(array_map(static fn(array $c) => array_values(array_filter(self::listarValoresLigados($c), \is_numeric(...))), $arrConsultasContato)));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>}> */
    public static function demandantesConferidosAoSalvar(): iterable
    {
        $arrNatureza = [MdRiGrupoParamRegraDTO::VALIDACAO_DEMANDANTE_NATUREZA_PESSOA_JURIDICA];
        $arrAna = ['idcontato' => 11, 'nome' => 'Ana', 'stanaturezacontatoassociado' => 'F'];
        $arrBruno = ['idcontato' => 12, 'nome' => 'Bruno'];
        $strMensagemAna = "O cadastro do Demandante \"Ana\" está incompleto ou incorreto. Na seção Demandante, use a ação 'Consultar/Alterar Dados do Demandante' para corrigir o cadastro e depois salve novamente.\n\nPendências:\n- A Natureza do Contato deve ser Pessoa Jurídica ou Pessoa Física associada a uma Pessoa Jurídica.\n";
        $arrDoisExternos = [['iddocumento' => 1988505, 'staprotocoloprotocolo' => 'R'], ['iddocumento' => 2000, 'staprotocoloprotocolo' => 'R']];

        yield 'documento principal sem outro documento' => [
            ['codigos' => $arrNatureza, 'ids_documento' => [1988505], 'documentos' => [$arrDoisExternos[0]], 'participantes' => [['idprotocolo' => 1988505, 'staparticipacao' => 'R', 'idcontato' => 11]], 'contatos' => [$arrAna]],
            ['validacoes' => [$strMensagemAna], 'contatos_conferidos' => [['11']]],
        ];
        yield 'pendencia no remetente do segundo documento' => [
            [
                'codigos' => $arrNatureza,
                'ids_documento' => [1988505, 2000],
                'documentos' => $arrDoisExternos,
                'participantes' => [['idprotocolo' => 1988505, 'staparticipacao' => 'R', 'idcontato' => 12], ['idprotocolo' => 2000, 'staparticipacao' => 'R', 'idcontato' => 11]],
                'contatos' => [$arrBruno, $arrAna],
            ],
            ['validacoes' => [$strMensagemAna], 'contatos_conferidos' => [['12', '11']]],
        ];
        yield 'interessado do documento interno' => [
            [
                'codigos' => $arrNatureza,
                'ids_documento' => [1988505, 2000],
                'documentos' => [$arrDoisExternos[0], ['iddocumento' => 2000, 'staprotocoloprotocolo' => 'G']],
                'participantes' => [
                    ['idprotocolo' => 1988505, 'staparticipacao' => 'R', 'idcontato' => 12],
                    ['idprotocolo' => 2000, 'staparticipacao' => 'R', 'idcontato' => 13],
                    ['idprotocolo' => 2000, 'staparticipacao' => 'I', 'idcontato' => 11],
                ],
                'contatos' => [$arrBruno, $arrAna],
            ],
            ['validacoes' => [$strMensagemAna], 'contatos_conferidos' => [['12', '11']]],
        ];
        yield 'contato repetido nos documentos conferido uma vez' => [
            [
                'codigos' => $arrNatureza,
                'ids_documento' => [1988505, 2000],
                'documentos' => $arrDoisExternos,
                'participantes' => [
                    ['idprotocolo' => 1988505, 'staparticipacao' => 'R', 'idcontato' => 11],
                    ['idprotocolo' => 2000, 'staparticipacao' => 'R', 'idcontato' => 11],
                    ['idprotocolo' => 2000, 'staparticipacao' => 'R', 'idcontato' => 12],
                ],
                'contatos' => [$arrAna, $arrBruno],
            ],
            ['validacoes' => [$strMensagemAna], 'contatos_conferidos' => [['11', '12']]],
        ];
        yield 'tipo de controle sem validacao do demandante nao confere' => [
            ['codigos' => [], 'ids_documento' => [1988505, 2000], 'documentos' => $arrDoisExternos, 'participantes' => [['idprotocolo' => 2000, 'staparticipacao' => 'R', 'idcontato' => 11]], 'contatos' => [$arrAna]],
            ['validacoes' => [], 'contatos_conferidos' => []],
        ];
    }

    /**
     * Ao salvar, o Tipo de Contato de todos os Demandantes do grid, Remetentes dos documentos externos e Interessados
     * dos documentos internos, e conferido contra os Tipos de Contato permitidos. Cada Demandante recusado gera uma
     * mensagem com o nome do contato. So documento externo sem Remetente gera a mensagem de nao identificado.
     *
     * @param array{ids_documento: list<int>, documentos: list<array<string, mixed>>, participantes: list<array<string, mixed>>, contatos: list<array<string, mixed>>} $preparar
     * @param array{validacoes: list<string>, contatos_conferidos: list<list<string>>} $resultadoEsperado
     */
    #[DataProvider('demandantesConferidosNoTipoDeContato')]
    public function testAlterarConfereOTipoDeContatoDeTodosOsDemandantesDoGrid(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM documento\b/', $preparar['documentos']);
        $this->objBanco->responder('/FROM participante\b/', $preparar['participantes']);
        $this->prepararValidacaoDemandante([], ...$preparar['contatos']);
        $objCadastroDTO = self::criarCadastroParaSalvar($preparar['ids_documento']);

        // Act
        $e = self::capturarInfraException(fn() => (new MdRiCadastroRN())->alterar($objCadastroDTO));

        // Assert
        $arrValidacoes = array_map(static fn($v) => $v->getStrDescricao(), $e->getArrObjInfraValidacao() ?? []);
        self::assertSame($resultadoEsperado['validacoes'], array_values(preg_grep('/^Demandante\b/', $arrValidacoes)));
        self::assertSame([], $this->objBanco->arrComandos);
        $arrConsultasContato = array_filter($this->objBanco->arrConsultas, static fn(array $c) => preg_match('/FROM contato\b/', $c['sql']) === 1);
        self::assertSame($resultadoEsperado['contatos_conferidos'], array_values(array_map(static fn(array $c) => array_values(array_filter(self::listarValoresLigados($c), \is_numeric(...))), $arrConsultasContato)));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>}> */
    public static function demandantesConferidosNoTipoDeContato(): iterable
    {
        $arrDoisExternos = [['iddocumento' => 1988505, 'staprotocoloprotocolo' => 'R'], ['iddocumento' => 2000, 'staprotocoloprotocolo' => 'R']];
        $arrBruno = ['idcontato' => 12, 'nome' => 'Bruno'];

        yield 'remetente do segundo documento com tipo nao permitido' => [
            [
                'ids_documento' => [1988505, 2000],
                'documentos' => $arrDoisExternos,
                'participantes' => [['idprotocolo' => 1988505, 'staparticipacao' => 'R', 'idcontato' => 12], ['idprotocolo' => 2000, 'staparticipacao' => 'R', 'idcontato' => 13]],
                'contatos' => [$arrBruno, ['idcontato' => 13, 'nome' => 'Carla', 'idtipocontato' => 9]],
            ],
            ['validacoes' => ['Demandante "Carla" com Tipo de Contato não permitido para o Grupo de Parametrização selecionado'], 'contatos_conferidos' => [['12', '13']]],
        ];
        yield 'interessado de documento interno com tipo nao permitido' => [
            [
                'ids_documento' => [1988505, 2000],
                'documentos' => [$arrDoisExternos[0], ['iddocumento' => 2000, 'staprotocoloprotocolo' => 'G']],
                'participantes' => [['idprotocolo' => 1988505, 'staparticipacao' => 'R', 'idcontato' => 12], ['idprotocolo' => 2000, 'staparticipacao' => 'I', 'idcontato' => 13]],
                'contatos' => [$arrBruno, ['idcontato' => 13, 'nome' => 'Carla', 'idtipocontato' => 9]],
            ],
            ['validacoes' => ['Demandante "Carla" com Tipo de Contato não permitido para o Grupo de Parametrização selecionado'], 'contatos_conferidos' => [['12', '13']]],
        ];
        yield 'documento interno sem interessado nao gera nao identificado' => [
            [
                'ids_documento' => [1988505, 2000],
                'documentos' => [$arrDoisExternos[0], ['iddocumento' => 2000, 'staprotocoloprotocolo' => 'G']],
                'participantes' => [['idprotocolo' => 1988505, 'staparticipacao' => 'R', 'idcontato' => 12]],
                'contatos' => [$arrBruno],
            ],
            ['validacoes' => [], 'contatos_conferidos' => [['12']]],
        ];
        yield 'documento externo sem remetente' => [
            [
                'ids_documento' => [1988505, 2000],
                'documentos' => $arrDoisExternos,
                'participantes' => [['idprotocolo' => 1988505, 'staparticipacao' => 'R', 'idcontato' => 12]],
                'contatos' => [$arrBruno],
            ],
            ['validacoes' => ['Demandante (Remetente do Documento Externo) não identificado'], 'contatos_conferidos' => [['12']]],
        ];
        yield 'remetente sem tipo de contato' => [
            [
                'ids_documento' => [1988505],
                'documentos' => [$arrDoisExternos[0]],
                'participantes' => [['idprotocolo' => 1988505, 'staparticipacao' => 'R', 'idcontato' => 12]],
                'contatos' => [['idtipocontato' => null] + $arrBruno],
            ],
            ['validacoes' => ['Demandante "Bruno" sem Tipo de Contato'], 'contatos_conferidos' => [['12']]],
        ];
    }

    /**
     * Grid de Demandante do Cadastro: uniao dos Remetentes dos documentos externos e dos Interessados dos documentos
     * internos de todos os documentos do grid, na ordem dos documentos e sem repetir contato. Cada tabela e
     * consultada uma vez so, em lote.
     *
     * @param array{ids_documento: list<int>, documentos: list<array<string, mixed>>, participantes: list<array<string, mixed>>, contatos: list<array<string, mixed>>} $preparar
     * @param list<array{0: int, 1: string}> $arrDemandantesEsperados id do contato e Pessoa Juridica associada
     */
    #[DataProvider('documentosDoGrid')]
    public function testPreencherDadosDemandanteUneOsDemandantesDeTodosOsDocumentos(array $preparar, array $arrDemandantesEsperados): void
    {
        // Arrange
        $this->objBanco->responder('/FROM documento\b/', $preparar['documentos']);
        $this->objBanco->responder('/FROM participante\b/', $preparar['participantes']);
        $this->objBanco->responder('/FROM contato\b/', array_map(static fn(array $arrContato) => $arrContato + self::contatoDemandantePadrao(), $preparar['contatos']));

        // Act
        $arrDemandantes = (new MdRiCadastroRN())->preencherDadosDemandante([$preparar['ids_documento'], false]);

        // Assert
        self::assertEquals($arrDemandantesEsperados, array_map(static fn(array $arrDemandante) => [$arrDemandante['idContato'], $arrDemandante['PJ']], $arrDemandantes));
        foreach (['documento', 'participante', 'contato'] as $strTabela) {
            self::assertCount(1, preg_grep('/FROM ' . $strTabela . '\b/', $this->listarConsultas()), 'consultas em ' . $strTabela);
        }
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: list<array{0: int, 1: string}>}> */
    public static function documentosDoGrid(): iterable
    {
        $arrContatos = [['idcontato' => 11], ['idcontato' => 12], ['idcontato' => 13], ['idcontato' => 14]];

        yield 'documento externo unico usa os remetentes' => [
            [
                'ids_documento' => [100],
                'documentos' => [['iddocumento' => 100, 'staprotocoloprotocolo' => 'R']],
                'participantes' => [['idprotocolo' => 100, 'staparticipacao' => 'R', 'idcontato' => 11], ['idprotocolo' => 100, 'staparticipacao' => 'I', 'idcontato' => 12]],
                'contatos' => $arrContatos,
            ],
            [[11, 'Empresa']],
        ];
        yield 'dois documentos externos com remetente repetido' => [
            [
                'ids_documento' => [100, 200],
                'documentos' => [['iddocumento' => 100, 'staprotocoloprotocolo' => 'R'], ['iddocumento' => 200, 'staprotocoloprotocolo' => 'R']],
                'participantes' => [
                    ['idprotocolo' => 100, 'staparticipacao' => 'R', 'idcontato' => 11],
                    ['idprotocolo' => 100, 'staparticipacao' => 'R', 'idcontato' => 12],
                    ['idprotocolo' => 200, 'staparticipacao' => 'R', 'idcontato' => 12],
                    ['idprotocolo' => 200, 'staparticipacao' => 'R', 'idcontato' => 13],
                ],
                'contatos' => $arrContatos,
            ],
            [[11, 'Empresa'], [12, 'Empresa'], [13, 'Empresa']],
        ];
        yield 'documento externo e documento interno na ordem do grid' => [
            [
                'ids_documento' => [200, 100],
                'documentos' => [['iddocumento' => 100, 'staprotocoloprotocolo' => 'G'], ['iddocumento' => 200, 'staprotocoloprotocolo' => 'R']],
                'participantes' => [
                    ['idprotocolo' => 100, 'staparticipacao' => 'R', 'idcontato' => 13],
                    ['idprotocolo' => 100, 'staparticipacao' => 'I', 'idcontato' => 11],
                    ['idprotocolo' => 100, 'staparticipacao' => 'I', 'idcontato' => 12],
                    ['idprotocolo' => 200, 'staparticipacao' => 'R', 'idcontato' => 12],
                    ['idprotocolo' => 200, 'staparticipacao' => 'I', 'idcontato' => 14],
                ],
                'contatos' => $arrContatos,
            ],
            [[12, 'Empresa'], [11, 'Empresa']],
        ];
        yield 'id do documento repetido e em texto' => [
            [
                'ids_documento' => ['100', 100, 0],
                'documentos' => [['iddocumento' => 100, 'staprotocoloprotocolo' => 'R']],
                'participantes' => [['idprotocolo' => 100, 'staparticipacao' => 'R', 'idcontato' => 11]],
                'contatos' => $arrContatos,
            ],
            [[11, 'Empresa']],
        ];
        yield 'contato sem pessoa juridica nao herda a do demandante anterior' => [
            [
                'ids_documento' => [100],
                'documentos' => [['iddocumento' => 100, 'staprotocoloprotocolo' => 'R']],
                'participantes' => [['idprotocolo' => 100, 'staparticipacao' => 'R', 'idcontato' => 11], ['idprotocolo' => 100, 'staparticipacao' => 'R', 'idcontato' => 12]],
                'contatos' => [['idcontato' => 11], ['idcontato' => 12, 'idcontatoassociado' => 12, 'stanatureza' => 'J']],
            ],
            [[11, 'Empresa'], [12, '']],
        ];
    }

    /**
     * Sem documento valido no grid, o grid de Demandante fica vazio e o banco nao e consultado.
     *
     * @param mixed $varIdsDocumento
     */
    #[DataProvider('documentosInvalidos')]
    public function testPreencherDadosDemandanteSemDocumentoValidoNaoConsultaOBanco(mixed $varIdsDocumento): void
    {
        // Arrange
        $this->objBanco->responder('/FROM participante\b/', [['idprotocolo' => 100, 'staparticipacao' => 'R', 'idcontato' => 11]]);

        // Act
        $arrDemandantes = (new MdRiCadastroRN())->preencherDadosDemandante([$varIdsDocumento, false]);

        // Assert
        self::assertSame([], $arrDemandantes);
        self::assertSame([], $this->objBanco->arrConsultas);
    }

    /** @return iterable<string, array{0: mixed}> */
    public static function documentosInvalidos(): iterable
    {
        yield 'lista vazia' => [[]];
        yield 'id zero' => [0];
        yield 'ids invalidos' => [['abc', -5, '0']];
    }

    /**
     * Um Demandante de Tipo de Contato fora dos permitidos no Grupo de Parametrizacao nao esconde os demais: o grid
     * recebe os permitidos, e a mensagem traz uma linha por Demandante recusado, com o nome dele.
     *
     * @param list<array{idcontato: int, nome: string}> $arrNaoPermitidos
     * @param array{ids: list<int>, mensagens: list<string>} $resultadoEsperado
     */
    #[DataProvider('demandantesDeTipoNaoPermitido')]
    public function testPreencherDadosDemandanteMantemOsPermitidosEAvisaOsNaoPermitidos(array $arrNaoPermitidos, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM documento\b/', [['iddocumento' => 100, 'staprotocoloprotocolo' => 'R'], ['iddocumento' => 200, 'staprotocoloprotocolo' => 'R'], ['iddocumento' => 300, 'staprotocoloprotocolo' => 'R']]);
        $arrParticipantes = [['idprotocolo' => 100, 'staparticipacao' => 'R', 'idcontato' => 11]];
        foreach ($arrNaoPermitidos as $numIndice => $arrContato) {
            $arrParticipantes[] = ['idprotocolo' => 200 + 100 * $numIndice, 'staparticipacao' => 'R', 'idcontato' => $arrContato['idcontato']];
        }
        $this->objBanco->responder('/FROM participante\b/', $arrParticipantes);
        $this->prepararValidacaoDemandante([], ['idcontato' => 11], ...array_map(static fn(array $arrContato) => $arrContato + ['idtipocontato' => 9, 'nometipocontato' => 'Cidadao'], $arrNaoPermitidos));

        // Act
        $arrDemandantes = (new MdRiCadastroRN())->preencherDadosDemandante([[100, 200, 300], false]);

        // Assert
        self::assertSame($resultadoEsperado, [
            'ids' => array_map('intval', array_column($arrDemandantes['demandantes'] ?? [], 'idContato')),
            'mensagens' => array_map(static fn(string $strMensagem) => strstr($strMensagem, ') n', true) . ')', explode("\n", (string)($arrDemandantes['msgErro'] ?? ''))),
        ]);
    }

    /** @return iterable<string, array{0: list<array<string, mixed>>, 1: array{ids: list<int>, mensagens: list<string>}}> */
    public static function demandantesDeTipoNaoPermitido(): iterable
    {
        yield 'um nao permitido entre os demandantes' => [
            [['idcontato' => 12, 'nome' => 'Mila']],
            ['ids' => [11], 'mensagens' => ['O Tipo de Contato do Demandante "Mila" (Cidadao)']],
        ];
        yield 'dois nao permitidos' => [
            [['idcontato' => 12, 'nome' => 'Mila'], ['idcontato' => 13, 'nome' => 'Joao']],
            ['ids' => [11], 'mensagens' => ['O Tipo de Contato do Demandante "Mila" (Cidadao)', 'O Tipo de Contato do Demandante "Joao" (Cidadao)']],
        ];
    }

    /**
     * Programa o Tipo de Controle de Demanda da sessao, com o Tipo de Contato 3 permitido e as validacoes
     * informadas, e os Demandantes: por padrao, um so, Pessoa Fisica associada a Pessoa Juridica, com cargo e
     * endereco completo.
     *
     * @param list<string> $arrCodigos
     * @param array<string, mixed> ...$arrContatos colunas que substituem as do Demandante padrao, uma lista por Demandante
     */
    private function prepararValidacaoDemandante(array $arrCodigos, array ...$arrContatos): void
    {
        $arrContatos = array_map(fn(array $arrContato) => $arrContato + self::contatoDemandantePadrao(), $arrContatos);
        $this->objSessao->setAtributo('md_ri_ctx_id_gp_param', 4);
        $this->objBanco->responder('/FROM participante\b/', array_map(static fn(array $arrContato) => ['idcontato' => $arrContato['idcontato']], $arrContatos));
        $this->objBanco->responder('/FROM md_ri_gp_param_regra\b/', [['idmdrigrupoparamregra' => 7, 'nomecamposei' => MdRiGrupoParamRegraDTO::CAMPO_TIPO_CONT_DEMANDANTE, 'sinexibir' => 'S']]);
        $this->objBanco->responder('/FROM md_ri_gp_param_regra_validacao\b/', array_map(static fn(string $strCodigo) => ['idmdrigrupoparamregra' => 7, 'codigovalidacao' => $strCodigo], $arrCodigos));
        $this->objBanco->responder('/FROM md_ri_rel_gp_regra_tp_cont\b/', [['idmdrigrupoparamregra' => 7, 'idtipocontato' => 3]]);
        $this->objBanco->responder('/FROM contato\b.*\bIN\b/s', $arrContatos);
        $this->objBanco->responder('/FROM contato\b/', [$arrContatos[0]]);
    }

    /** @return array<string, mixed> */
    private static function contatoDemandantePadrao(): array
    {
        return [
            'idcontato' => self::ID_CONTATO_DEMANDANTE,
            'nome' => 'Fulano',
            'idtipocontato' => 3,
            'nometipocontato' => 'Representante',
            'stanatureza' => 'F',
            'idcontatoassociado' => 20,
            'stanaturezacontatoassociado' => 'J',
            'nomecontatoassociado' => 'Empresa',
            'idcargo' => 5,
            'sinenderecoassociado' => 'N',
            'endereco' => 'Rua A',
            'bairro' => 'Centro',
            'siglauf' => 'DF',
            'nomecidade' => 'Brasilia',
            'cep' => '70000-000',
            'enderecocontatoassociado' => 'Rua B',
            'bairrocontatoassociado' => 'Norte',
            'siglaufcontatoassociado' => 'DF',
            'nomecidadecontatoassociado' => 'Brasilia',
            'cepcontatoassociado' => '70000-001',
        ];
    }

    /**
     * @param list<int> $arrIdCadastro
     * @return list<MdRiCadastroDTO>
     */
    private static function criarCadastros(array $arrIdCadastro): array
    {
        $arrObjDTO = [];
        foreach ($arrIdCadastro as $numIdCadastro) {
            $objDTO = new MdRiCadastroDTO();
            $objDTO->setNumIdMdRiCadastro($numIdCadastro);
            $arrObjDTO[] = $objDTO;
        }
        return $arrObjDTO;
    }

    /**
     * Cadastro alterado na tela: o documento principal na coluna legada e todos os documentos na grid de documentos.
     *
     * @param list<int> $arrIdDocumento o primeiro e o principal
     */
    private static function criarCadastroParaSalvar(array $arrIdDocumento): MdRiCadastroDTO
    {
        $objCadastroDTO = self::criarCadastros([63])[0];
        $objCadastroDTO->setNumIdGrupoParam(4);
        $objCadastroDTO->setDblIdDocumento($arrIdDocumento[0]);
        $objCadastroDTO->setStrInformacoesComplementares('');
        $objCadastroDTO->setArrMdRiRelCadastroDocumentoDTO(array_map(static function (int $numIdDocumento): MdRiRelCadastroDocumentoDTO {
            $objRelCadastroDocumentoDTO = new MdRiRelCadastroDocumentoDTO();
            $objRelCadastroDocumentoDTO->setDblIdDocumento($numIdDocumento);
            return $objRelCadastroDocumentoDTO;
        }, $arrIdDocumento));
        return $objCadastroDTO;
    }
    /**
     * @param list<array{sql: string, bind: mixed}> $arrComandos
     * @return list<array{tabela: string, filtro: array<string, mixed>}>
     */
    private static function lerComandosExecutados(array $arrComandos): array
    {
        $arrResultado = [];
        foreach ($arrComandos as $arrComando) {
            $arrLido = self::lerComando($arrComando);
            $arrFiltro = $arrLido['filtro'];
            ksort($arrFiltro);
            $arrResultado[] = ['tabela' => $arrLido['tabela'], 'filtro' => $arrFiltro];
        }
        return $arrResultado;
    }

    /**
     * Ids dos itens do Controle sobre a Demanda apagados, na ordem dos DELETE.
     *
     * @param list<array{sql: string, bind: mixed}> $arrComandos
     * @return list<int>
     */
    private static function listarItensDoControleExcluidos(array $arrComandos): array
    {
        $arrComandosItem = array_filter(self::lerComandosExecutados($arrComandos), static fn(array $arrComando) => $arrComando['tabela'] === 'md_ri_ctrl_demanda');
        return array_values(array_map(static fn(array $arrComando) => (int)$arrComando['filtro']['id_md_ri_ctrl_demanda'], $arrComandosItem));
    }

    /**
     * Linhas de md_ri_rel_cad_tp_ctrl do cadastro, como o InfraBD le com retTodos(true).
     *
     * @param list<array{0: int, 1: string}> $arrReferencias id do Tipo de Referencia e Numero
     * @return list<array<string, mixed>>
     */
    private static function montarLinhasReferencia(int $numIdCadastro, array $arrReferencias): array
    {
        return array_map(static fn(array $arrReferencia) => self::montarLinha(MdRiRelCadastroTipoControleDTO::class, [
            'IdMdRiCadastro' => $numIdCadastro,
            'IdTipoControleRelacionamentoInstitucional' => $arrReferencia[0],
            'Numero' => $arrReferencia[1],
        ]), $arrReferencias);
    }

    /**
     * Referencias apagadas, na ordem dos DELETE: id do Tipo de Referencia e Numero.
     *
     * @param list<array{sql: string, bind: mixed}> $arrComandos
     * @return list<array{0: int, 1: string}>
     */
    private static function listarReferenciasExcluidas(array $arrComandos): array
    {
        $arrComandosReferencia = array_filter(self::lerComandosExecutados($arrComandos), static fn(array $arrComando) => $arrComando['tabela'] === 'md_ri_rel_cad_tp_ctrl');
        return array_values(array_map(static fn(array $arrComando) => [(int)$arrComando['filtro']['id_md_ri_tipo_controle'], (string)$arrComando['filtro']['numero']], $arrComandosReferencia));
    }
}
