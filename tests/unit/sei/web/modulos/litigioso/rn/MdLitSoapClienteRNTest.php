<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo não está na ConfiguracaoSEI dos testes: o diretório entra no autoload da InfraPHP só aqui.
infraAdicionarPath('/opt/sei/web/modulos/litigioso');

/**
 * Log das chamadas de escrita no SIGEC (MdLitSoapClienteRN::enviarDadosSigecLancamento).
 *
 * Requisito: RT-LIT-001. Decisão: ADR-LIT-002.
 *
 * O banco, a sessão e o log são test doubles; o LogSEIFake guarda o log do SIGEC em arrRastro. O SIGEC é um WSDL
 * temporário cujo endereço aponta para o XML de resposta de fixtures/, lido pelo cURL sem rede, ou para uma porta fechada.
 */
#[CoversClass(MdLitSoapClienteRN::class)]
final class MdLitSoapClienteRNTest extends BaseTest
{
    use ServicoSoapHelper;

    private const OPERACAO = 'cancelarLancamentoSIGEC';
    private const RESPOSTA_SUCESSO = __DIR__ . '/../fixtures/sigec_cancelar_lancamento.xml';
    private const RESPOSTA_FALHA = __DIR__ . '/../fixtures/sigec_falha.xml';
    private const SIGEC_FORA_DO_AR = 'http://127.0.0.1:9/';
    private const RESPOSTA_VAZIA = __DIR__ . '/../fixtures/sigec_consulta_vazia.xml';
    private const AGENDAMENTO = 'MdLitAgendamentoAutomaticoRN::consultarLancamento';
    private const TITULO = 'INTEGRAÇÃO COM O SISTEMA DE ARRECADAÇÃO ACIONADA PELO MÓDULO SEI LITIGIOSO';
    private const PROCESSO = '99990.000005/2026-31';
    private const REQUISICAO ='{"lancamentoCancelar":{"numFistel":"50999000123","sequencial":"7","cnpjCpf":"12345678000190","justificativa":"Cancelamento por decisão do recurso"}}';

    protected function tearDown(): void
    {
        $this->removerWsdlTemporarios();
        parent::tearDown();
    }

    #[DataProvider('versoesSoap')]
    public function testRegistraLogDeInformacaoComOQueFoiEnviadoEORetornoNoSucesso(string $strVersaoSoap): void
    {
        // Arrange
        $strWsdl = $this->criarWsdl(self::OPERACAO, 'file://' . self::RESPOSTA_SUCESSO);
        $objCliente = new MdLitSoapClienteRN($strWsdl, ['soap_version' => $strVersaoSoap]);
        $this->objBanco->responder('/FROM protocolo\b/', [self::montarLinha(ProtocoloDTO::class, ['ProtocoloFormatado' => self::PROCESSO])]);

        // Act
        $objCliente->enviarDadosSigecLancamento(self::criarIntegracaoCancelamento(self::OPERACAO), self::criarParametrosCancelamento(), 'lancamentoCancelar', self::criarLancamento());

        // Assert
        self::assertSame([[
            'tipo' => InfraLog::$INFORMACAO,
            'texto' => implode("\n", [
                'INTEGRAÇÃO COM O SISTEMA DE ARRECADAÇÃO ACIONADA PELO MÓDULO SEI LITIGIOSO',
                'DATA/HORA INÍCIO REQUISIÇÃO: <data>',
                'URL DO SERVIÇO: ' . $strWsdl,
                'OPERAÇÃO: cancelarLancamentoSIGEC',
                'NÚMERO DO PROCESSO: ' . self::PROCESSO,
                'CPF/CNPJ: 12345678000190',
                'DADO COMPLEMENTAR: 50999000123',
                'SEQ: 7',
                'RETORNO SERVIÇO: Sucesso',
                'REQUISIÇÃO: ' . self::REQUISICAO,
                'RETORNO: {"situacao":"Cancelado"}',
                'TEMPO TOTAL DE EXECUÇÃO: <tempo> s',
                'FIM',
            ]),
        ]], $this->listarLogsNormalizados());
    }

    /** @return iterable<string, array{string}> */
    public static function versoesSoap(): iterable
    {
        yield 'integração em SOAP 1.1' => ['1.1'];
        yield 'integração em SOAP 1.2' => ['1.2'];
    }

    #[DataProvider('falhasDoSigec')]
    public function testRegistraUmUnicoLogDeErroQuandoAChamadaFalha(string $strEnderecoSigec, string $strOperacao, string $strRetornoEsperado, string $strRespostaEsperada): void
    {
        // Arrange
        $objCliente = new MdLitSoapClienteRN($this->criarWsdl(self::OPERACAO, $strEnderecoSigec), ['soap_version' => '1.1']);
        $objIntegracaoDTO = self::criarIntegracaoCancelamento($strOperacao);

        // Act
        self::capturarInfraException(fn() => $objCliente->enviarDadosSigecLancamento($objIntegracaoDTO, self::criarParametrosCancelamento(), 'lancamentoCancelar'));

        // Assert
        $arrLogs = $this->listarLogsNormalizados();
        self::assertCount(1, $arrLogs);
        self::assertSame(InfraLog::$ERRO, $arrLogs[0]['tipo']);
        $arrLinhas = explode("\n", $arrLogs[0]['texto']);
        self::assertSame('OPERAÇÃO: ' . $strOperacao, $arrLinhas[3]);
        self::assertStringStartsWith($strRetornoEsperado, $arrLinhas[7]);
        self::assertSame('REQUISIÇÃO: ' . self::REQUISICAO, $arrLinhas[8]);
        self::assertStringStartsWith($strRespostaEsperada, $arrLinhas[9]);
        self::assertSame([], $this->objBanco->arrComandos, 'O log antigo, em texto livre, não pode ser gravado junto.');
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function falhasDoSigec(): iterable
    {
        yield 'SIGEC fora do ar' => [
            self::SIGEC_FORA_DO_AR, self::OPERACAO, 'RETORNO SERVIÇO: Retorno da requisição SOAP: ', 'RETORNO: {"faultcode":"HTTP"',
        ];
        yield 'falha devolvida pelo SIGEC' => [
            'file://' . self::RESPOSTA_FALHA, self::OPERACAO, 'RETORNO SERVIÇO: Retorno da requisição SOAP: 90004', 'RETORNO: {"faultcode":"SOAP-ENV:Server","faultstring":"90004',
        ];
        yield 'operação inexistente no WSDL' => [
            'file://' . self::RESPOSTA_SUCESSO, 'operacaoInexistente', 'RETORNO SERVIÇO: Não existe ou não foi encontrado a operação: operacaoInexistente.', 'RETORNO: null',
        ];
    }

    #[DataProvider('funcionalidadesSemCamposDeIdentificacao')]
    public function testOmiteAsLinhasDosCamposQueAFuncionalidadeNaoEnvia(int $numIdFuncionalidade, int $numIdCampo, string $strCampo): void
    {
        // Arrange
        $objCliente = new MdLitSoapClienteRN($this->criarWsdl(self::OPERACAO, 'file://' . self::RESPOSTA_SUCESSO), ['soap_version' => '1.1']);
        $objIntegracaoDTO = self::criarIntegracao($numIdFuncionalidade, self::OPERACAO, [$numIdCampo => $strCampo]);

        // Act
        $objCliente->enviarDadosSigecLancamento($objIntegracaoDTO, [$strCampo => 'SEI'], 'filtro');

        // Assert
        $arrLogs = $this->listarLogsNormalizados();
        self::assertCount(1, $arrLogs);
        self::assertDoesNotMatchRegularExpression('/^(NÚMERO DO PROCESSO|CPF\/CNPJ|DADO COMPLEMENTAR|SEQ):/m', $arrLogs[0]['texto']);
        self::assertStringContainsString("\nRETORNO SERVIÇO: Sucesso\nREQUISIÇÃO: {\"filtro\":{\"sistemaOrigem\":\"SEI\"}}\n", $arrLogs[0]['texto']);
    }

    /** @return iterable<string, array{int, int, string}> */
    public static function funcionalidadesSemCamposDeIdentificacao(): iterable
    {
        yield 'Gerar Número do Interessado para Entidade não Outorgada, sem lançamento informado' => [10, 76, 'sistemaOrigem'];
    }

    #[DataProvider('consultasRegistradas')]
    public function testRegistraOLogCompletoDaConsultaNaTelaEDaFalhaNoAgendamento(?string $strAgendamento, string $strEnderecoSigec, string $strTipo, string $strUsuario, string $strRetorno, string $strResposta): void
    {
        // Arrange
        $this->usarSessaoComSiglas();
        $strWsdl = $this->criarWsdl(self::OPERACAO, $strEnderecoSigec);
        $objCliente = new MdLitSoapClienteRN($strWsdl, ['soap_version' => '1.1']);
        MdLitSoapClienteRN::definirAgendamento($strAgendamento);

        // Act
        try {
            $objCliente->enviarDadosSigecLancamento(self::criarIntegracaoConsulta(), ['sequencial' => '7']);
        } catch (InfraException) {
            // A falha da consulta é um dos casos: o que importa é o log.
        }

        // Assert
        self::assertSame([[
            'tipo' => $strTipo,
            'texto' => implode("\n", [
                self::TITULO,
                'DATA/HORA INÍCIO REQUISIÇÃO: <data>',
                'URL DO SERVIÇO: ' . $strWsdl,
                'OPERAÇÃO: cancelarLancamentoSIGEC',
                $strUsuario,
                $strRetorno,
                'REQUISIÇÃO: {"sequencial":"7"}',
                $strResposta,
                'TEMPO TOTAL DE EXECUÇÃO: <tempo> s',
                'FIM',
            ]),
        ]], $this->listarLogsNormalizados());
    }

    /** @return iterable<string, array{string|null, string, string, string, string, string}> */
    public static function consultasRegistradas(): iterable
    {
        yield 'consulta na tela com retorno' => [
            null, 'file://' . self::RESPOSTA_SUCESSO, InfraLog::$INFORMACAO, "USUÁRIO: usuario.teste\tUNIDADE: CODI", 'RETORNO SERVIÇO: Sucesso',
            'RETORNO: {"situacao":"Cancelado"}',
        ];
        yield 'falha da consulta na tela' => [
            null, self::SIGEC_FORA_DO_AR, InfraLog::$ERRO, "USUÁRIO: usuario.teste\tUNIDADE: CODI", 'RETORNO SERVIÇO: Retorno da requisição SOAP: Could not connect to host',
            'RETORNO: {"faultcode":"HTTP","faultstring":"Could not connect to host"}',
        ];
        yield 'falha da consulta no agendamento' => [
            self::AGENDAMENTO, self::SIGEC_FORA_DO_AR, InfraLog::$ERRO, "USUÁRIO: agendamento " . self::AGENDAMENTO . "\tUNIDADE: ", 'RETORNO SERVIÇO: Retorno da requisição SOAP: Could not connect to host',
            'RETORNO: {"faultcode":"HTTP","faultstring":"Could not connect to host"}',
        ];
    }

    #[DataProvider('consultasSemRegistro')]
    public function testNaoRegistraAConsultaSemRetornoNemOSucessoNoAgendamento(?string $strAgendamento, string $strResposta): void
    {
        // Arrange
        $objCliente = new MdLitSoapClienteRN($this->criarWsdl(self::OPERACAO, 'file://' . $strResposta), ['soap_version' => '1.1']);
        MdLitSoapClienteRN::definirAgendamento($strAgendamento);

        // Act
        $objCliente->enviarDadosSigecLancamento(self::criarIntegracaoConsulta(), ['sequencial' => '7']);

        // Assert
        self::assertSame([], $this->objLog->arrRastro);
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{string|null, string}> */
    public static function consultasSemRegistro(): iterable
    {
        yield 'consulta na tela sem retorno' => [null, self::RESPOSTA_VAZIA];
        yield 'consulta com sucesso no agendamento' => [self::AGENDAMENTO, self::RESPOSTA_SUCESSO];
    }

    #[DataProvider('resumosDoAgendamento')]
    public function testGravaOResumoDoAgendamentoComOsTotais(int $numSucessos, int $numFalhas): void
    {
        // Arrange
        MdLitSoapClienteRN::definirAgendamento(self::AGENDAMENTO);
        $objIntegracaoDTO = self::criarIntegracaoConsulta();
        $objIntegracaoDTO->setStrEnderecoWsdl('https://sigec.exemplo/ws?wsdl');

        // Act
        MdLitSoapClienteRN::registrarResumoAgendamento($objIntegracaoDTO, '26/11/2026 10:00:00', microtime(true), $numSucessos, $numFalhas);

        // Assert
        self::assertSame([[
            'tipo' => InfraLog::$INFORMACAO,
            'texto' => implode("\n", [
                self::TITULO . ' POR AGENDAMENTO',
                'DATA/HORA INÍCIO REQUISIÇÃO: <data>',
                'AGENDAMENTO: ' . self::AGENDAMENTO,
                'URL DO SERVIÇO: https://sigec.exemplo/ws?wsdl',
                'OPERAÇÃO: cancelarLancamentoSIGEC',
                'TOTAL LANÇAMENTOS ATUALIZADOS COM SUCESSO: ' . $numSucessos,
                'TOTAL LANÇAMENTOS CUJA ATUALIZAÇÃO FALHOU: ' . $numFalhas,
                'TEMPO TOTAL DE EXECUÇÃO: <tempo> s',
                'FIM',
            ]),
        ]], $this->listarLogsNormalizados());
    }

    /** @return iterable<string, array{int, int}> */
    public static function resumosDoAgendamento(): iterable
    {
        yield 'execução com falhas' => [12, 3];
        yield 'execução sem lançamentos' => [0, 0];
    }

    #[DataProvider('enderecosDoSigec')]
    public function testGuardaOLogDaChamadaFeitaDentroDeTransacaoSemGravar(string $strEnderecoSigec): void
    {
        // Arrange
        $objCliente = new MdLitSoapClienteRN($this->criarWsdl(self::OPERACAO, $strEnderecoSigec), ['soap_version' => '1.1']);
        $this->objBanco->abrirTransacao();

        // Act
        try {
            $objCliente->enviarDadosSigecLancamento(self::criarIntegracaoCancelamento(self::OPERACAO), self::criarParametrosCancelamento(), 'lancamentoCancelar');
        } catch (InfraException) {
            // A falha da chamada é um dos casos: o que importa é o log.
        }

        // Assert
        self::assertSame([], $this->objLog->arrRastro);
        self::assertCount(1, self::lerEstatico(MdLitSoapClienteRN::class, 'arrLogPendente'));
    }

    /** @return iterable<string, array{string}> */
    public static function enderecosDoSigec(): iterable
    {
        yield 'chamada com sucesso' => ['file://' . self::RESPOSTA_SUCESSO];
        yield 'SIGEC fora do ar' => [self::SIGEC_FORA_DO_AR];
    }

    #[DataProvider('finaisDaTransacao')]
    public function testGravaNoEncerramentoOLogGuardadoNaTransacao(bool $bolConfirmar, string $strTipoEsperado, string $strEnderecoSigec): void
    {
        // Arrange
        $objCliente = new MdLitSoapClienteRN($this->criarWsdl(self::OPERACAO, $strEnderecoSigec), ['soap_version' => '1.1']);
        $this->objBanco->abrirTransacao();
        try {
            $objCliente->enviarDadosSigecLancamento(self::criarIntegracaoCancelamento(self::OPERACAO), self::criarParametrosCancelamento(), 'lancamentoCancelar');
        } catch (InfraException) {
            // Com o SIGEC fora do ar, a operação falha e a transação é desfeita.
        }
        $bolConfirmar ? $this->objBanco->confirmarTransacao() : $this->objBanco->cancelarTransacao();

        // Act
        MdLitSoapClienteRN::gravarLogPendente();

        // Assert
        $arrLogs = $this->listarLogsNormalizados();
        self::assertCount(1, $arrLogs);
        self::assertSame($strTipoEsperado, $arrLogs[0]['tipo']);
        self::assertSame([], self::lerEstatico(MdLitSoapClienteRN::class, 'arrLogPendente'));
    }

    /** @return iterable<string, array{bool, string, string}> */
    public static function finaisDaTransacao(): iterable
    {
        yield 'depois do commit' => [true, InfraLog::$INFORMACAO, 'file://' . self::RESPOSTA_SUCESSO];
        yield 'depois do rollback' => [false, InfraLog::$ERRO, self::SIGEC_FORA_DO_AR];
    }

    /**
     * Log gravado, com a data e hora de início e o tempo de execução trocados por <data> e <tempo>.
     *
     * @return list<array{tipo: string, texto: string}>
     */
    private function listarLogsNormalizados(): array
    {
        return array_map(static fn(array $arrLog): array => [
            'tipo' => $arrLog['tipo'],
            'texto' => preg_replace(
                ['/^(DATA\/HORA INÍCIO REQUISIÇÃO: )\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}:\d{2}$/m', '/^(TEMPO TOTAL DE EXECUÇÃO: )\d+\.\d{3} s$/m'],
                ['$1<data>', '$1<tempo> s'],
                $arrLog['texto']
            ),
        ], $this->objLog->arrRastro);
    }

    /**
     * Integração da funcionalidade 4, Cancelar Lançamento, com Fistel (campo 26), Seq (27) e CNPJ/CPF (89) na entrada.
     *
     * @param string $strOperacao
     * @return MdLitIntegracaoDTO
     */
    private static function criarIntegracaoCancelamento(string $strOperacao): MdLitIntegracaoDTO
    {
        return self::criarIntegracao(MdLitIntegracaoRN::$ARRECADACAO_CANCELAR_LANCAMENTO, $strOperacao, [
            26 => 'numFistel', 27 => 'sequencial', 89 => 'cnpjCpf', 30 => 'justificativa',
        ]);
    }

    /**
     * @param int $numIdFuncionalidade
     * @param string $strOperacao
     * @param array<int, string> $arrCampos nome enviado ao SIGEC por id do campo de integração
     * @return MdLitIntegracaoDTO
     */
    private static function criarIntegracao(int $numIdFuncionalidade, string $strOperacao, array $arrCampos): MdLitIntegracaoDTO
    {
        $arrMapeamentos = [];
        foreach ($arrCampos as $numIdCampo => $strCampo) {
            $objMapearParamEntradaDTO = new MdLitMapearParamEntradaDTO();
            $objMapearParamEntradaDTO->setNumIdMdLitCampoIntegracao($numIdCampo);
            $objMapearParamEntradaDTO->setStrCampo($strCampo);
            $arrMapeamentos[] = $objMapearParamEntradaDTO;
        }

        $objIntegracaoDTO = new MdLitIntegracaoDTO();
        $objIntegracaoDTO->setNumIdMdLitFuncionalidade($numIdFuncionalidade);
        $objIntegracaoDTO->setStrOperacaWsdl($strOperacao);
        $objIntegracaoDTO->setArrObjMdLitMapearParamEntradaDTO($arrMapeamentos);
        return $objIntegracaoDTO;
    }

    private function usarSessaoComSiglas(): void
    {
        $this->objSessao = new class extends SessaoSEIFake {
            public function getStrSiglaUsuario()
            {
                return 'usuario.teste';
            }

            public function getStrSiglaUnidadeAtual()
            {
                return 'CODI';
            }
        };
        self::definirEstatico(SessaoSEI::class, 'instance', $this->objSessao);
    }

    /**
     * Integração da funcionalidade 3, Consultar Lançamento, com o Seq (campo 16) na entrada.
     *
     * @return MdLitIntegracaoDTO
     */
    private static function criarIntegracaoConsulta(): MdLitIntegracaoDTO
    {
        return self::criarIntegracao(MdLitIntegracaoRN::$ARRECADACAO_CONSULTAR_LANCAMENTO, self::OPERACAO, [16 => 'sequencial']);
    }

    private static function criarLancamento(): MdLitLancamentoDTO
    {
        $objLancamentoDTO = new MdLitLancamentoDTO();
        $objLancamentoDTO->setDblIdProcedimento(15);
        return $objLancamentoDTO;
    }

    /** @return array<string, string> */
    private static function criarParametrosCancelamento(): array
    {
        return [
            'numFistel' => '50999000123',
            'sequencial' => '7',
            'cnpjCpf' => '12345678000190',
            'justificativa' => 'Cancelamento por decisão do recurso',
        ];
    }
}
