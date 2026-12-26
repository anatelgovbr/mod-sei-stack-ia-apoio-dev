<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O modulo nao esta na ConfiguracaoSEI dos testes: o diretorio entra no autoload da InfraPHP so aqui.
infraAdicionarPath('/opt/sei/web/modulos/relacionamento-institucional');

/**
 * Salvar da Demanda regrava os Controles: o Controle que ja estava concluido mantem a data de conclusao.
 *
 * Na exclusao, as Solicitacoes antigas do Controle saem antes dele.
 *
 * O banco e a sessao sao test doubles: o teste programa o Controle gravado e confere o UPDATE enviado ao banco.
 */
#[CoversClass(MdRiCtrlDemandaRN::class)]
final class MdRiCtrlDemandaRNTest extends BaseTest
{
    /**
     * @param array{sin_concluido: string, data_conclusao: ?string} $arrGravado
     */
    #[DataProvider('controlesComSituacaoQueConclui')]
    public function testSalvarLoteMantemADataDeConclusaoDoControleJaConcluido(array $arrGravado, string $strDiaEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_ctrl_demanda\b/', [[
            'idmdrictrldemanda' => 5, 'idmdricadastro' => 63, 'iddocumento' => 1988505, 'identificacao' => '1',
            'sinconcluido' => $arrGravado['sin_concluido'], 'dataconclusao' => $arrGravado['data_conclusao'],
            'idmdrictrldemsituacao' => 3, 'sinprazoresposta' => 'S', 'sinativo' => 'S',
        ]]);
        $this->objBanco->responder('/FROM md_ri_ctrl_dem_situacao\b/', [['sinconcluifluxo' => 'S']]);
        $arrTemporario = ['5' => ['id' => 5, 'identificacao' => '1', 'idDocumento' => 1988505, 'idSituacao' => 3, 'sinPrazoResposta' => 'S']];

        // Act
        MdRiCtrlDemandaRN::getInstance()->salvarLote(63, $arrTemporario);

        // Assert
        self::assertSame($strDiaEsperado, substr((string)self::lerDataConclusaoGravada($this->objBanco->arrComandos), 0, 10));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string}> */
    public static function controlesComSituacaoQueConclui(): iterable
    {
        yield 'concluido com data mantem a data' => [['sin_concluido' => 'S', 'data_conclusao' => '2025-11-11 10:20:30'], '2025-11-11'];
        yield 'aberto que passa a concluido recebe a data atual' => [['sin_concluido' => 'N', 'data_conclusao' => null], date('Y-m-d')];
        yield 'concluido sem data recebe a data atual' => [['sin_concluido' => 'S', 'data_conclusao' => null], date('Y-m-d')];
    }

    /**
     * As tabelas de Solicitacao mantem as FKs ate a 3.2.0 (ADR-RI-005): a Solicitacao antiga sai antes do Controle.
     *
     * @param array{acao: string, solicitacoes: list<int>} $preparar
     * @param list<string> $arrTabelasEsperadas
     */
    #[DataProvider('exclusoesDeControle')]
    public function testExclusaoApagaAntesAsSolicitacoesAntigasDoControle(array $preparar, array $arrTabelasEsperadas): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_ctrl_demanda\b/', [['idmdrictrldemanda' => 5, 'idmdricadastro' => 63]]);
        $this->objBanco->responder('/FROM md_ri_rel_reit_doc\b/', array_map(static fn(int $numId) => ['idmdrirelreitdoc' => $numId], $preparar['solicitacoes']));
        $this->objBanco->responder('/FROM md_ri_resposta_reiteracao\b/', [['idmdrirespostareiteracao' => 7]]);
        $this->objBanco->responder('/FROM md_ri_rel_reit_unid\b/', [['idmdrirelreitunid' => 3]]);
        $objControleDTO = new MdRiCtrlDemandaDTO();
        $objControleDTO->setNumIdMdRiCtrlDemanda(5);

        // Act
        match ($preparar['acao']) {
            'excluir' => MdRiCtrlDemandaRN::getInstance()->excluir([$objControleDTO]),
            'excluirPorCadastro' => MdRiCtrlDemandaRN::getInstance()->excluirPorCadastro(63),
        };

        // Assert
        self::assertSame($arrTabelasEsperadas, array_column(array_map([self::class, 'lerComando'], $this->objBanco->arrComandos), 'tabela'));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: list<string>}> */
    public static function exclusoesDeControle(): iterable
    {
        $arrComSolicitacao = ['md_ri_resposta_reiteracao', 'md_ri_rel_reit_unid', 'md_ri_rel_reit_doc', 'md_ri_ctrl_demanda'];
        yield 'controle pai de solicitacao' => [['acao' => 'excluir', 'solicitacoes' => [41]], $arrComSolicitacao];
        yield 'controle sem solicitacao' => [['acao' => 'excluir', 'solicitacoes' => []], ['md_ri_ctrl_demanda']];
        yield 'controles do cadastro com solicitacao' => [['acao' => 'excluirPorCadastro', 'solicitacoes' => [41]], $arrComSolicitacao];
    }

    /**
     * Resposta de merito grava a Situacao no Controle. Com Situacao parametrizada no Tipo de Controle, so a resposta nova
     * grava, sempre com a Situacao parametrizada; sem ela, vale a Situacao indicada na resposta.
     *
     * @param array{automatica: list<array<string, int>>, resposta: array<string, mixed>} $preparar
     */
    #[DataProvider('respostasQueGravamSituacao')]
    public function testRespostaDeMeritoGravaASituacaoDoControle(array $preparar, ?int $numSituacaoEsperada): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_tipo_resposta\b/', [self::montarLinha(MdRiTipoRespostaDTO::class, ['IdTipoRespostaRelacionamentoInstitucional' => 2])]);
        $this->objBanco->responder('/FROM md_ri_ctrl_demanda\b/', [['idmdrictrldemanda' => 5, 'idtipocontroledemandacadastro' => 3]]);
        $this->objBanco->responder('/FROM md_ri_ctrl_dem_situacao\b.*WHERE.*\bsin_resposta_automatica\b/s', $preparar['automatica']);
        $this->objBanco->responder('/FROM md_ri_ctrl_dem_situacao\b/', [['idmdrictrldemsituacao' => 8, 'sinconcluifluxo' => 'N'], ['idmdrictrldemsituacao' => 9, 'sinconcluifluxo' => 'S']]);

        // Act
        MdRiCtrlDemandaRN::getInstance()->alterarSituacaoRespostaMerito([['idCtrlDemanda' => 5] + $preparar['resposta']]);

        // Assert
        $varGravado = self::lerValorGravado($this->objBanco->arrComandos, 'id_md_ri_ctrl_dem_situacao');
        self::assertSame($numSituacaoEsperada, $varGravado === null ? null : (int)$varGravado);
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: ?int}> */
    public static function respostasQueGravamSituacao(): iterable
    {
        $arrAutomatica = [['idtipocontroledemanda' => 3, 'idmdrictrldemsituacao' => 9]];
        $arrRespostaNova = ['idTipoResposta' => 2, 'idSituacao' => 8, 'bolNova' => true];

        yield 'sem situacao parametrizada grava a situacao indicada' => [['automatica' => [], 'resposta' => $arrRespostaNova], 8];
        yield 'situacao parametrizada grava na resposta nova no lugar da indicada' => [['automatica' => $arrAutomatica, 'resposta' => $arrRespostaNova], 9];
        yield 'situacao parametrizada nao regrava a resposta ja existente' => [['automatica' => $arrAutomatica, 'resposta' => ['bolNova' => false] + $arrRespostaNova], null];
        yield 'resposta que nao e de merito nao grava' => [['automatica' => $arrAutomatica, 'resposta' => ['idTipoResposta' => 4] + $arrRespostaNova], null];
        yield 'sem situacao parametrizada e sem situacao indicada nao grava' => [['automatica' => [], 'resposta' => ['idSituacao' => 0] + $arrRespostaNova], null];
    }

    /**
     * Grupo de Parametrizacao com o Tipo de Demanda obrigatorio: o Salvar recusa Controle novo sem Tipo de Demanda e
     * Controle que perdeu o Tipo, antes de gravar. Controle antigo que ja estava sem Tipo passa, para nao travar as
     * Demandas antigas.
     *
     * @param array{grupo: ?int, regra: list<array<string, string>>, gravado: ?int, antigo: string, novo: ?string} $preparar
     * @param array{mensagens: list<string>, gravou: bool} $arrEsperado
     */
    #[DataProvider('controlesConformeObrigatoriedadeDoTipoDeDemanda')]
    public function testSalvarLoteExigeTipoDeDemandaConformeOGrupoDeParametrizacao(array $preparar, array $arrEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_cadastro\b/', [['idmdricadastro' => 63, 'idgrupoparam' => $preparar['grupo']]]);
        $this->objBanco->responder('/FROM md_ri_gp_param_regra\b/', $preparar['regra']);
        $this->objBanco->responder('/FROM md_ri_ctrl_demanda\b/', [[
            'idmdrictrldemanda' => 5, 'idmdricadastro' => 63, 'iddocumento' => 1988505, 'identificacao' => '1',
            'idtipodemanda' => $preparar['gravado'], 'sinprazoresposta' => 'N', 'sinativo' => 'S',
        ]]);
        $arrItemPadrao = ['idDocumento' => 1988505, 'sinPrazoResposta' => 'N'];
        $arrTemporario = ['5' => ['id' => 5, 'identificacao' => '1', 'idTipoDemanda' => $preparar['antigo']] + $arrItemPadrao];
        if ($preparar['novo'] !== null) {
            $arrTemporario['tmp_1'] = ['identificacao' => '2', 'idTipoDemanda' => $preparar['novo']] + $arrItemPadrao;
        }

        // Act
        $arrMensagens = [];
        try {
            MdRiCtrlDemandaRN::getInstance()->salvarLote(63, $arrTemporario);
        } catch (InfraException $e) {
            $arrMensagens = self::listarValidacoes($e);
        }

        // Assert
        self::assertSame($arrEsperado, ['mensagens' => $arrMensagens, 'gravou' => count($this->objBanco->arrComandos) > 0]);
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: array{mensagens: list<string>, gravou: bool}}> */
    public static function controlesConformeObrigatoriedadeDoTipoDeDemanda(): iterable
    {
        $arrObriga = [['idmdrigrupoparamregra' => 1, 'nomecamposei' => 'tipoDemanda', 'sinexibir' => 'S', 'sinobrigatorio' => 'S']];
        $arrNaoObriga = [['idmdrigrupoparamregra' => 1, 'nomecamposei' => 'tipoDemanda', 'sinexibir' => 'S', 'sinobrigatorio' => 'N']];
        $arrAceito = ['mensagens' => [], 'gravou' => true];
        $arrPadrao = ['grupo' => 7, 'regra' => $arrObriga, 'gravado' => 2, 'antigo' => '2', 'novo' => null];

        yield 'regra que obriga recusa controle novo sem tipo' => [
            ['novo' => ''] + $arrPadrao,
            ['mensagens' => ['Informe o Tipo de Demanda do Controle sobre a Demanda 2.'], 'gravou' => false],
        ];
        yield 'regra que obriga recusa controle antigo que perdeu o tipo' => [
            ['antigo' => ''] + $arrPadrao,
            ['mensagens' => ['Informe o Tipo de Demanda do Controle sobre a Demanda 1.'], 'gravou' => false],
        ];
        yield 'regra que obriga aceita controle novo com tipo' => [['novo' => '3'] + $arrPadrao, $arrAceito];
        yield 'regra que obriga aceita controle antigo que ja estava sem tipo' => [['gravado' => null, 'antigo' => ''] + $arrPadrao, $arrAceito];
        yield 'regra que nao obriga aceita controle novo sem tipo' => [['regra' => $arrNaoObriga, 'novo' => ''] + $arrPadrao, $arrAceito];
        yield 'grupo sem regra do tipo de demanda aceita controle novo sem tipo' => [['regra' => [], 'novo' => ''] + $arrPadrao, $arrAceito];
        yield 'demanda sem grupo aceita controle novo sem tipo' => [['grupo' => null, 'novo' => ''] + $arrPadrao, $arrAceito];
    }

    /**
     * Valor ligado a coluna no primeiro UPDATE de md_ri_ctrl_demanda que grava essa coluna.
     *
     * @param list<array{sql: string, bind: mixed}> $arrComandos
     */
    private static function lerValorGravado(array $arrComandos, string $strColuna): mixed
    {
        foreach ($arrComandos as $arrComando) {
            $arrLido = self::lerComando($arrComando);
            if ($arrLido['tabela'] !== 'md_ri_ctrl_demanda') {
                continue;
            }
            foreach ($arrLido['colunas'] as $strColunaGravada => $varValor) {
                $arrNome = explode('.', $strColunaGravada);
                if (end($arrNome) === $strColuna) {
                    return $varValor;
                }
            }
        }
        return null;
    }

    /**
     * Valor ligado a dth_conclusao no UPDATE de md_ri_ctrl_demanda.
     *
     * @param list<array{sql: string, bind: mixed}> $arrComandos
     */
    private static function lerDataConclusaoGravada(array $arrComandos): ?string
    {
        foreach ($arrComandos as $arrComando) {
            $arrLido = self::lerComando($arrComando);
            if ($arrLido['tabela'] !== 'md_ri_ctrl_demanda') {
                continue;
            }
            foreach ($arrLido['colunas'] as $strColuna => $strValor) {
                $arrNome = explode('.', $strColuna);
                if (end($arrNome) === 'dth_conclusao') {
                    return $strValor;
                }
            }
        }
        return null;
    }
}
