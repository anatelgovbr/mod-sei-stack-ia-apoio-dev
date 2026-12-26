<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O modulo nao esta na ConfiguracaoSEI dos testes: o diretorio entra no autoload da InfraPHP so aqui.
infraAdicionarPath('/opt/sei/web/modulos/relacionamento-institucional');

// Ao ser incluido, o script roda a atualizacao e encerra o processo. O teste carrega so a classe, lida por tokens.
(static function (): void {
    if (class_exists('MdRiAtualizadorSeiRN', false)) {
        return;
    }

    $arrTokens = token_get_all((string) file_get_contents('/opt/sei/scripts/sei_atualizar_versao_modulo_relacionamento_institucional.php'));
    $strCodigo = '';
    $numNivel = 0;
    foreach ($arrTokens as $mixToken) {
        if ($strCodigo === '' && !(is_array($mixToken) && $mixToken[0] === T_CLASS)) {
            continue;
        }

        $strTexto = is_array($mixToken) ? $mixToken[1] : $mixToken;
        $strCodigo .= $strTexto;
        if ($strTexto === '{' || (is_array($mixToken) && in_array($mixToken[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
            $numNivel++;
        }
        if ($strTexto === '}' && --$numNivel === 0) {
            break;
        }
    }

    eval($strCodigo);
})();

/**
 * Conversao das Solicitacoes em Controle sobre a Demanda na versao 3.1.0 do Controle de Demandas (ADR-RI-005).
 *
 * Cobre MdRiAtualizadorSeiRN::_migrarSolicitacoesParaControleDemanda e MdRiAtualizadorSeiRN::_excluirChavesEstrangeirasSolicitacao.
 * O banco e o InfraMetaBD sao test doubles, e o teste confere o SQL enviado ao banco.
 */
#[CoversClass(MdRiAtualizadorSeiRN::class)]
final class sei_atualizar_versao_modulo_relacionamento_institucionalTest extends BaseTest
{
    private const IDENTIFICACAO = '0210873-1';

    /**
     * @param array<string, list<array<string, mixed>>> $preparar linhas devolvidas por consulta
     * @param list<array{tabela: string, colunas: array<string, mixed>, filtro: array<string, mixed>}> $arrComandosEsperados
     */
    #[DataProvider('solicitacoesConvertidas')]
    public function testMigracaoConverteCadaSolicitacaoEmControleSobreADemanda(array $preparar, array $arrComandosEsperados): void
    {
        // Arrange
        $this->programarDadosDaMigracao($preparar);
        $objAtualizador = new MdRiAtualizadorSeiRN($this->objBanco, $this->criarMetaBD(['md_ri_rel_reit_doc'], []));

        // Act
        self::invocar($objAtualizador, '_migrarSolicitacoesParaControleDemanda');

        // Assert
        self::assertSame(['comandos' => $arrComandosEsperados, 'transacoes' => ['abrir', 'confirmar']], [
            'comandos' => array_map(static function (array $arrRegistro): array {
                $arrComando = self::lerComando($arrRegistro);
                unset($arrComando['colunas']['dth_atualizacao']);
                return $arrComando;
            }, $this->objBanco->arrComandos),
            'transacoes' => $this->objBanco->arrTransacoes,
        ]);
    }

    /** @return iterable<string, array{0: array<string, list<array<string, mixed>>>, 1: list<array<string, mixed>>}> */
    public static function solicitacoesConvertidas(): iterable
    {
        // Situacoes que concluem o fluxo, na ordem da consulta: Tipo de Controle e ordem.
        $arrSituacoes = [
            ['id_md_ri_ctrl_dem_situacao' => 12, 'id_md_ri_tp_ctrl_demanda' => 3],
            ['id_md_ri_ctrl_dem_situacao' => 11, 'id_md_ri_tp_ctrl_demanda' => 3],
            ['id_md_ri_ctrl_dem_situacao' => 20, 'id_md_ri_tp_ctrl_demanda' => 4],
        ];
        $arrRespondida = [
            'unidades_pai' => [['id_md_ri_ctrl_demanda' => 5, 'id_unidade' => 110000001]],
            'respostas' => [['id_md_ri_rel_reit_doc' => 41, 'id_md_ri_cadastro' => 63, 'id_documento' => 1988600, 'id_unidade' => 110000001, 'id_md_ri_tipo_resposta' => 2, 'id_usuario' => 100000001, 'dta_insercao' => '2026-11-26 09:00:00']],
            'ultima_resposta' => [['id_md_ri_rel_reit_doc' => 41, 'dta_ultima' => '2026-11-26 09:00:00']],
            'info_add' => [['id_md_ri_cad_info_add_reg' => 90001, 'chave_registro' => '41']],
        ];
        $fnComandosRespondida = static fn(?string $strIdSituacao): array => [
            ['tabela' => 'md_ri_tipo_demanda', 'colunas' => ['id_md_ri_tp_ctrl_demanda' => '3', 'id_md_ri_tipo_demanda' => '1', 'sin_ativo' => 'S', 'tipo_demanda' => 'Pedido de informacao'], 'filtro' => []],
            ['tabela' => 'md_ri_ctrl_demanda', 'colunas' => [
                'dth_cadastro' => '2026-11-20 10:30:00',
                'dth_conclusao' => '2026-11-26 09:00:00',
                'dta_final_resposta' => '2026-12-15 00:00:00',
                'id_documento' => '1988505',
                'id_md_ri_cadastro' => '63',
                'id_md_ri_ctrl_dem_situacao' => $strIdSituacao,
                'id_md_ri_ctrl_demanda' => '2',
                'id_md_ri_tipo_demanda' => '1',
                'id_usuario' => '100000001',
                'identificacao' => self::IDENTIFICACAO,
                'sin_ativo' => 'S',
                'sin_concluido' => 'S',
                'sin_prazo_resposta' => 'S',
            ], 'filtro' => []],
            ['tabela' => 'md_ri_rel_cad_doc', 'colunas' => ['id_documento' => '1988505', 'id_md_ri_cadastro' => '63'], 'filtro' => []],
            ['tabela' => 'md_ri_rel_ctrl_dem_unid', 'colunas' => ['id_md_ri_ctrl_demanda' => '2', 'id_unidade' => '110000001'], 'filtro' => []],
            ['tabela' => 'md_ri_resposta', 'colunas' => [
                'dta_insercao' => '2026-11-26',
                'id_documento' => '1988600',
                'id_md_ri_cadastro' => '63',
                'id_md_ri_ctrl_demanda' => '2',
                'id_md_ri_resposta' => '3',
                'id_md_ri_tipo_resposta' => '2',
                'id_unidade' => '110000001',
                'id_usuario' => '100000001',
            ], 'filtro' => []],
            ['tabela' => 'md_ri_cad_info_add_reg', 'colunas' => ['fieldset' => 'INFO_ADICIONAL_CONTROLE_SOBRE_DEMANDA', 'chave_registro' => '2'], 'filtro' => ['id_md_ri_cad_info_add_reg' => '90001']],
        ];

        yield 'respondida, sem unidade propria e com tipo de solicitacao sem tipo de demanda' => [
            $arrRespondida + ['situacoes' => $arrSituacoes],
            $fnComandosRespondida('12'),
        ];
        yield 'respondida em tipo de controle sem situacao que conclui o fluxo' => [
            $arrRespondida + ['situacoes' => [$arrSituacoes[2]]],
            $fnComandosRespondida(null),
        ];
        yield 'pendente, com unidade propria, documento no cadastro e tipo de demanda de mesmo nome' => [
            [
                'tipos_demanda' => [['id_md_ri_tipo_demanda' => 7, 'id_md_ri_tp_ctrl_demanda' => 3, 'tipo_demanda' => 'PEDIDO DE INFORMACAO ']],
                'documentos' => [['id_md_ri_cadastro' => 63, 'id_documento' => 1988505]],
                'com_unidade' => [['id_md_ri_rel_reit_doc' => 41]],
                'unidades_pai' => [['id_md_ri_ctrl_demanda' => 5, 'id_unidade' => 110000001]],
                'situacoes' => $arrSituacoes,
            ],
            [
                ['tabela' => 'md_ri_ctrl_demanda', 'colunas' => [
                    'dth_cadastro' => '2026-11-20 10:30:00',
                    'dth_conclusao' => null,
                    'dta_final_resposta' => '2026-12-15 00:00:00',
                    'id_documento' => '1988505',
                    'id_md_ri_cadastro' => '63',
                    'id_md_ri_ctrl_dem_situacao' => null,
                    'id_md_ri_ctrl_demanda' => '1',
                    'id_md_ri_tipo_demanda' => '7',
                    'id_usuario' => '100000001',
                    'identificacao' => self::IDENTIFICACAO,
                    'sin_ativo' => 'S',
                    'sin_concluido' => 'N',
                    'sin_prazo_resposta' => 'S',
                ], 'filtro' => []],
            ],
        ];
        yield 'ja convertida em execucao anterior' => [
            ['controles' => [['id_md_ri_cadastro' => 63, 'id_documento' => 1988505, 'identificacao' => self::IDENTIFICACAO]]],
            [],
        ];
    }

    /**
     * @param list<string> $arrTabelasExistentes
     */
    #[DataProvider('bancosSemTabelaDeSolicitacao')]
    public function testMigracaoSemTabelaDeSolicitacaoNaoConsultaNemGrava(array $arrTabelasExistentes): void
    {
        // Arrange
        $this->programarDadosDaMigracao([]);
        $objAtualizador = new MdRiAtualizadorSeiRN($this->objBanco, $this->criarMetaBD($arrTabelasExistentes, []));

        // Act
        self::invocar($objAtualizador, '_migrarSolicitacoesParaControleDemanda');

        // Assert
        self::assertSame(['consultas' => [], 'comandos' => [], 'transacoes' => []], [
            'consultas' => $this->listarConsultas(),
            'comandos' => $this->listarComandos(),
            'transacoes' => $this->objBanco->arrTransacoes,
        ]);
    }

    /** @return iterable<string, array{0: list<string>}> */
    public static function bancosSemTabelaDeSolicitacao(): iterable
    {
        yield 'banco sem a tabela md_ri_rel_reit_doc' => [['md_ri_ctrl_demanda']];
    }

    #[DataProvider('falhasDoBanco')]
    public function testFalhaNoLoteCancelaATransacaoERelancaAExcecao(string $strMensagem): void
    {
        // Arrange
        $objBanco = new class extends BancoSEIFake {
            public string $strMensagemFalha = '';

            public function executarSql($sql, $arrCamposBind = null): int
            {
                parent::executarSql($sql, $arrCamposBind);
                throw new InfraException($this->strMensagemFalha);
            }
        };
        $objBanco->strMensagemFalha = $strMensagem;
        $this->objBanco = $objBanco;
        $this->programarDadosDaMigracao([]);
        $objAtualizador = new MdRiAtualizadorSeiRN($objBanco, $this->criarMetaBD(['md_ri_rel_reit_doc'], []));

        // Act
        $objFalha = null;
        try {
            self::invocar($objAtualizador, '_migrarSolicitacoesParaControleDemanda');
        } catch (Exception $e) {
            $objFalha = $e;
        }

        // Assert
        self::assertSame(['falha' => $strMensagem, 'transacoes' => ['abrir', 'cancelar']], [
            'falha' => $objFalha?->getMessage(),
            'transacoes' => $objBanco->arrTransacoes,
        ]);
    }

    /** @return iterable<string, array{0: string}> */
    public static function falhasDoBanco(): iterable
    {
        yield 'falha ao gravar o primeiro registro do lote' => ['Falha simulada do banco'];
    }

    /**
     * @param array<string, list<array{constraint_name: string, constraint_type: string}>> $arrConstraintsPorTabela
     * @param list<string> $arrFksEsperadas tabela.fk excluidas, na ordem
     */
    #[DataProvider('chavesEstrangeirasDeSolicitacao')]
    public function testExclusaoApagaSoAFkDoTipoDeSolicitacaoEMantemAsFksDasOutrasTabelas(array $arrConstraintsPorTabela, array $arrFksEsperadas): void
    {
        // Arrange
        $arrFksExcluidas = [];
        $objAtualizador = new MdRiAtualizadorSeiRN($this->objBanco, $this->criarMetaBD(array_keys($arrConstraintsPorTabela), [], $arrConstraintsPorTabela, $arrFksExcluidas));

        // Act
        self::invocar($objAtualizador, '_excluirChavesEstrangeirasSolicitacao');

        // Assert
        self::assertSame(['fks' => $arrFksEsperadas, 'comandos' => []], ['fks' => $arrFksExcluidas, 'comandos' => $this->listarComandos()]);
    }

    /** @return iterable<string, array{0: array<string, list<array{constraint_name: string, constraint_type: string}>>, 1: list<string>}> */
    public static function chavesEstrangeirasDeSolicitacao(): iterable
    {
        $fnFk = static fn(string $strNome): array => ['constraint_name' => $strNome, 'constraint_type' => 'foreign key'];
        $fnPk = static fn(string $strNome): array => ['constraint_name' => $strNome, 'constraint_type' => 'primary key'];

        yield 'so a fk do tipo de solicitacao sai, as tres com fk para o core ficam' => [
            [
                'md_ri_tipo_reiteracao' => [$fnPk('pk_md_ri_tipo_reiteracao'), $fnFk('fk_ri_reit_ctrl')],
                'md_ri_rel_reit_doc' => [$fnFk('fk_documento_1'), $fnFk('fk_md_ri_cadastro_1'), $fnPk('pk_md_ri_rel_reit_doc')],
                'md_ri_rel_reit_unid' => [$fnFk('fk_md_ri_rel_reit_unid_2'), $fnFk('fk_md_ri_rel_reit_unid_3'), $fnPk('pk_md_ri_rel_reit_unid')],
                'md_ri_resposta_reiteracao' => [$fnFk('fk_md_ri_resposta_reiteracao_7'), $fnPk('pk_md_ri_resposta_reiteracao')],
            ],
            ['md_ri_tipo_reiteracao.fk_ri_reit_ctrl'],
        ];
        yield 'execucao anterior ja excluiu as fks' => [
            ['md_ri_rel_reit_doc' => [$fnPk('pk_md_ri_rel_reit_doc')], 'md_ri_tipo_reiteracao' => [$fnPk('pk_md_ri_tipo_reiteracao')]],
            [],
        ];
        yield 'banco sem as tabelas de solicitacao' => [[], []];
    }

    /**
     * Programa as consultas da migracao: uma Solicitacao do cadastro 63, com prazo, e as linhas informadas por consulta.
     *
     * @param array<string, list<array<string, mixed>>> $arrLinhas
     */
    private function programarDadosDaMigracao(array $arrLinhas): void
    {
        $this->objBanco->responder('/^SELECT rr\.id_md_ri_rel_reit_doc\b/', [[
            'ID_MD_RI_REL_REIT_DOC' => 41,
            'ID_MD_RI_CADASTRO' => 63,
            'ID_DOCUMENTO' => 1988505,
            'ID_MD_RI_CTRL_DEMANDA' => 5,
            'DTA_OPERACAO' => '2026-11-20 10:30:00',
            'DTA_CERTA' => '2026-12-15',
            'SIN_PRAZO_RESPOSTA' => 'S',
            'ID_USUARIO' => 100000001,
            'ID_TP_CTRL_CADASTRO' => 3,
            'ID_TP_CTRL_TIPO' => 3,
            'TIPO_REITERACAO' => ' Pedido de informacao ',
            'SIN_ATIVO_TIPO' => 'S',
            'PROTOCOLO_FORMATADO' => '0210873',
        ]]);
        $arrPadroes = [
            'controles' => '/FROM md_ri_ctrl_demanda ctrl\b/',
            'documentos' => '/FROM md_ri_rel_cad_doc doc\b/',
            'tipos_demanda' => '/FROM md_ri_tipo_demanda ORDER BY\b/',
            'com_unidade' => '/FROM md_ri_rel_reit_unid\b/',
            'unidades_pai' => '/FROM md_ri_rel_ctrl_dem_unid u\b/',
            'respostas' => '/FROM md_ri_resposta_reiteracao\s+ORDER BY\b/',
            'ultima_resposta' => '/MAX\(dta_insercao\)/',
            'info_add' => '/FROM md_ri_cad_info_add_reg\b/',
            'situacoes' => '/FROM md_ri_ctrl_dem_situacao\b/',
        ];
        foreach ($arrPadroes as $strChave => $strPadrao) {
            $this->objBanco->responder($strPadrao, $arrLinhas[$strChave] ?? []);
        }
    }

    /**
     * @param list<string> $arrTabelas tabelas que o banco tem
     * @param list<string> $arrSequences sequences que o banco tem
     * @param array<string, list<array{constraint_name: string, constraint_type: string}>> $arrConstraintsPorTabela constraints que o banco tem, por tabela
     * @param list<string> $arrFksExcluidas recebe tabela.fk de cada excluirChaveEstrangeira
     */
    private function criarMetaBD(array $arrTabelas, array $arrSequences, array $arrConstraintsPorTabela = [], array &$arrFksExcluidas = []): InfraMetaBD
    {
        $objMetaBD = $this->createStub(InfraMetaBD::class);
        $objMetaBD->method('obterTabelas')->willReturnCallback(
            static fn(string $strTabela): array => in_array($strTabela, $arrTabelas, true) ? [['table_name' => $strTabela]] : []
        );
        $objMetaBD->method('obterSequencias')->willReturn(array_map(static fn(string $strSequence): array => ['table_name' => $strSequence], $arrSequences));
        $objMetaBD->method('obterConstraints')->willReturnCallback(
            static fn(string $strTabela): array => array_map(
                static fn(array $arrConstraint): array => $arrConstraint + ['table_name' => $strTabela],
                $arrConstraintsPorTabela[$strTabela] ?? []
            )
        );
        $objMetaBD->method('excluirChaveEstrangeira')->willReturnCallback(
            static function (string $strTabela, string $strFk) use (&$arrFksExcluidas): void {
                $arrFksExcluidas[] = $strTabela . '.' . $strFk;
            }
        );

        return $objMetaBD;
    }

    private static function invocar(MdRiAtualizadorSeiRN $objAtualizador, string $strMetodo): void
    {
        (new ReflectionMethod($objAtualizador, $strMetodo))->invoke($objAtualizador);
    }
}
