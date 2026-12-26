<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo não está na ConfiguracaoSEI dos testes: o diretório entra no autoload da InfraPHP só aqui.
infraAdicionarPath('/opt/sei/web/modulos/litigioso');

/**
 * Log da consulta de lançamentos pelo agendamento (MdLitAgendamentoAutomaticoRN::consultarLancamento).
 *
 * Requisito: RT-LIT-002. Decisão: ADR-LIT-002.
 *
 * O banco, a sessão e o log são test doubles; o LogSEIFake guarda o log do SIGEC em arrRastro. O SIGEC é um WSDL
 * temporário que aponta para uma porta fechada. Sem o parâmetro SEI_EMAIL_SISTEMA, o agendamento não envia e-mail.
 */
#[CoversClass(MdLitAgendamentoAutomaticoRN::class)]
final class MdLitAgendamentoAutomaticoRNTest extends BaseTest
{
    use ServicoSoapHelper;

    private const OPERACAO = 'consultarLancamentoSIGEC';
    private const AGENDAMENTO = 'MdLitAgendamentoAutomaticoRN::consultarLancamento';
    private const SIGEC_FORA_DO_AR = 'http://127.0.0.1:9/';

    protected function tearDown(): void
    {
        $this->removerWsdlTemporarios();
        InfraDebug::getInstance()->setBolLigado(false);
        SessaoInfra::setObjInfraSessao(null);
        parent::tearDown();
    }

    #[DataProvider('execucoes')]
    public function testRegistraCadaFalhaEOResumoComOsTotaisDaExecucao(int $numLancamentos): void
    {
        // Arrange
        $this->programarAgendamento($this->criarWsdl(self::OPERACAO, self::SIGEC_FORA_DO_AR), $numLancamentos);
        (new MdLitAgendamentoAutomaticoRN())->consultarLancamento();

        // Act
        MdLitSoapClienteRN::gravarLogPendente();

        // Assert
        $arrLogs = $this->objLog->arrRastro;
        self::assertCount($numLancamentos + 1, $arrLogs);
        foreach (array_slice($arrLogs, 0, $numLancamentos) as $arrLog) {
            self::assertSame(InfraLog::$ERRO, $arrLog['tipo']);
            self::assertStringContainsString("\nUSUÁRIO: agendamento " . self::AGENDAMENTO . "\tUNIDADE: \n", $arrLog['texto']);
        }
        $arrResumo = end($arrLogs);
        self::assertSame(InfraLog::$INFORMACAO, $arrResumo['tipo']);
        self::assertStringStartsWith('INTEGRAÇÃO COM O SISTEMA DE ARRECADAÇÃO ACIONADA PELO MÓDULO SEI LITIGIOSO POR AGENDAMENTO', $arrResumo['texto']);
        self::assertStringContainsString("\nAGENDAMENTO: " . self::AGENDAMENTO . "\n", $arrResumo['texto']);
        self::assertStringContainsString("\nTOTAL LANÇAMENTOS ATUALIZADOS COM SUCESSO: 0\nTOTAL LANÇAMENTOS CUJA ATUALIZAÇÃO FALHOU: " . $numLancamentos . "\n", $arrResumo['texto']);
        self::assertNull(self::lerEstatico(MdLitSoapClienteRN::class, 'strAgendamento'));
    }

    /** @return iterable<string, array{int}> */
    public static function execucoes(): iterable
    {
        yield 'dois lançamentos com o SIGEC fora do ar' => [2];
        yield 'nenhum lançamento acompanhado' => [0];
    }

    /**
     * Integração da funcionalidade 3, Consultar Lançamento, com o número do interessado (campo 15) na entrada e a
     * situação na saída; situação de lançamento acompanhada pelo agendamento; os lançamentos; o agendamento sem e-mail
     * de erro; e o parâmetro SEI_EMAIL_SISTEMA vazio.
     *
     * @param string $strWsdl
     * @param int $numLancamentos
     * @return void
     */
    private function programarAgendamento(string $strWsdl, int $numLancamentos): void
    {
        $this->objBanco->responder('/FROM md_lit_mapea_param_entrada\b/', [self::montarLinha(MdLitMapearParamEntradaDTO::class, [
            'IdMdLitMapearParamEntrada' => 1, 'IdMdLitIntegracao' => 3, 'IdMdLitCampoIntegracao' => 15, 'Campo' => 'numFistel',
        ])]);
        $this->objBanco->responder('/FROM md_lit_mapea_param_saida\b/', [self::montarLinha(MdLitMapearParamSaidaDTO::class, [
            'IdMdLitMapearParamSaida' => 2, 'IdMdLitIntegracao' => 3, 'IdMdLitCampoIntegracao' => 18, 'Campo' => 'situacao',
        ])]);
        $this->objBanco->responder('/FROM md_lit_integracao\b/', [self::montarLinha(MdLitIntegracaoDTO::class, [
            'IdMdLitIntegracao' => 3, 'IdMdLitFuncionalidade' => 3, 'EnderecoWsdl' => $strWsdl,
            'OperacaWsdl' => self::OPERACAO, 'VersaoSoap' => '1.1', 'SinAtivo' => 'S',
        ])]);
        $this->objBanco->responder('/FROM md_lit_situacao_lancamento\b/', [self::montarLinha(MdLitSituacaoLancamentoDTO::class, [
            'IdMdLitSituacaoLancamento' => 99,
        ])]);
        // A consulta de cada lançamento, pelo id no bind, antes da listagem, que filtra pela situação 99.
        $arrLancamentos = [];
        for ($i = 1; $i <= $numLancamentos; $i++) {
            $arrLancamento = self::montarLinha(MdLitLancamentoDTO::class, [
                'IdMdLitLancamento' => $i, 'NumeroInteressado' => '5099900012' . $i, 'Sequencial' => (string) $i, 'SinRenunciaRecorrer' => 'N',
            ]);
            $this->objBanco->responder('/FROM md_lit_lancamento\b/', [$arrLancamento], [$i]);
            $this->objBanco->responder('/FROM md_lit_lancamento\b/', [$arrLancamento], [(string) $i]);
            $arrLancamentos[] = $arrLancamento;
        }
        $this->objBanco->responder('/FROM md_lit_lancamento\b/', $arrLancamentos);
        // A consulta do agendamento, no core, valida a permissão pela SessaoInfra.
        SessaoInfra::setObjInfraSessao($this->objSessao);
        $this->objBanco->responder('/FROM infra_agendamento_tarefa\b/', [self::montarLinha(InfraAgendamentoTarefaDTO::class, ['EmailErro' => null])]);
        $this->objBanco->responder('/FROM infra_parametro\b/', [self::montarLinha(InfraParametroDTO::class, ['Valor' => ''])]);
    }
}
