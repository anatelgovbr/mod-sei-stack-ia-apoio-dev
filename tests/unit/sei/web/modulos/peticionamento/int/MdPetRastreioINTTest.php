<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/int/MdPetRastreioINT.php';

/**
 * Rastro da conclusão do Peticionamento Externo (RT-PET-020): cada linha leva o UUID da requisição, no nível de
 * informação; o passo de uma transação cancelada é gravado de novo depois dela; a linha de falha leva o motivo informado
 * ao usuário e o local da causa (ADR-PET-009); os passos do rollback são numerados; e a falha no log não interrompe o
 * fluxo.
 */
#[CoversClass(MdPetRastreioINT::class)]
final class MdPetRastreioINTTest extends BaseTest
{
    private const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';
    private const VINCULACAO = 'Vinculação de Responsável Legal';

    /** @param array{passo: string} $preparar */
    #[DataProvider('passos')]
    public function testRegistrarGravaOPassoNoNivelDeInformacaoComOUuid(array $preparar): void
    {
        // Act
        MdPetRastreioINT::registrar($preparar['passo']);

        // Assert
        self::assertSame([['tipo' => 'I', 'texto' => '[pet=' . MdPetRastreioINT::obterUuid() . '] ' . $preparar['passo']]], $this->objLog->arrRastro);
    }

    /** @return iterable<string, array{preparar: array{passo: string}}> */
    public static function passos(): iterable
    {
        yield 'marco de etapa' => ['preparar' => ['passo' => self::VINCULACAO . ', etapa 1 de 3 (abertura do processo): iniciada.']];
    }

    /** @param array{erro: string} $preparar */
    #[DataProvider('falhasNoLog')]
    public function testRegistrarNaoInterrompeOFluxoQuandoOLogFalha(array $preparar): void
    {
        // Arrange
        $this->objLog->falharCom(new InfraException($preparar['erro']));

        // Act
        MdPetRastreioINT::registrar(self::VINCULACAO . ', etapa 1 de 3 (abertura do processo): iniciada.');

        // Assert
        self::assertSame([], $this->objLog->arrRastro);
    }

    /** @return iterable<string, array{preparar: array{erro: string}}> */
    public static function falhasNoLog(): iterable
    {
        yield 'banco fora do ar' => ['preparar' => ['erro' => 'Banco fora do ar.']];
    }

    /**
     * @param array{passo: string} $preparar
     * @param array{rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('transacoesCanceladas')]
    public function testRegistrarFalhaRegravaOPassoDaTransacaoCancelada(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->abrirTransacao();
        MdPetRastreioINT::registrar($preparar['passo']);
        $this->objBanco->cancelarTransacao();

        // Act
        MdPetRastreioINT::registrarFalha(self::VINCULACAO . ': o rollback falhou.', new RuntimeException('Falha.'));

        // Assert
        self::assertSame($resultadoEsperado['rastro'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{passo: string}, resultadoEsperado: array{rastro: list<string>}}> */
    public static function transacoesCanceladas(): iterable
    {
        yield 'passo dentro do rollback' => [
            'preparar' => ['passo' => self::VINCULACAO . ', rollback passo 1: recibo 1 excluído.'],
            'resultadoEsperado' => ['rastro' => [
                self::VINCULACAO . ', rollback passo 1: recibo 1 excluído.',
                'Passo das HH:MM:SS cancelado pelo banco junto com a transação que falhou: ' . self::VINCULACAO . ', rollback passo 1: recibo 1 excluído.',
                self::VINCULACAO . ': o rollback falhou. Local técnico: RuntimeException em <local>.',
            ]],
        ];
    }

    /**
     * @param array{passo: string} $preparar
     * @param array{rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('transacoesConfirmadas')]
    public function testRegistrarFalhaNaoRegravaOPassoDaTransacaoConfirmada(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->abrirTransacao();
        MdPetRastreioINT::registrar($preparar['passo']);
        $this->objBanco->confirmarTransacao();
        MdPetRastreioINT::registrar(self::VINCULACAO . ', etapa 2 de 3 (documentos): concluída.');

        // Act
        MdPetRastreioINT::registrarFalha(self::VINCULACAO . ': a etapa em andamento falhou.', new RuntimeException('Falha.'));

        // Assert
        self::assertSame($resultadoEsperado['rastro'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{passo: string}, resultadoEsperado: array{rastro: list<string>}}> */
    public static function transacoesConfirmadas(): iterable
    {
        yield 'passo de etapa confirmada' => [
            'preparar' => ['passo' => self::VINCULACAO . ': formulário gerado como documento 2.'],
            'resultadoEsperado' => ['rastro' => [
                self::VINCULACAO . ': formulário gerado como documento 2.',
                self::VINCULACAO . ', etapa 2 de 3 (documentos): concluída.',
                self::VINCULACAO . ': a etapa em andamento falhou. Local técnico: RuntimeException em <local>.',
            ]],
        ];
    }

    /**
     * Sem motivo, a linha de falha leva só o local da causa, e a mensagem da causa, que pode ter dado pessoal, fica fora.
     *
     * @param array{mensagem_da_causa: string} $preparar
     */
    #[DataProvider('causasComDadoPessoal')]
    public function testRegistrarFalhaSemMotivoGravaOLocalDaCausaSemAMensagem(array $preparar): void
    {
        // Arrange
        $objCausa = new RuntimeException($preparar['mensagem_da_causa']);

        // Act
        MdPetRastreioINT::registrarFalha(self::VINCULACAO . ': a etapa em andamento falhou.', new Exception('Falha na etapa.', 0, $objCausa));

        // Assert
        $strLinha = $this->objLog->arrRastro[0]['texto'];
        self::assertStringEndsWith(self::VINCULACAO . ': a etapa em andamento falhou. Local técnico: RuntimeException em MdPetRastreioINTTest.php:' . $objCausa->getLine() . '.', $strLinha);
        self::assertStringNotContainsString($preparar['mensagem_da_causa'], $strLinha);
    }

    /** @return iterable<string, array{preparar: array{mensagem_da_causa: string}}> */
    public static function causasComDadoPessoal(): iterable
    {
        yield 'mensagem com CPF' => ['preparar' => ['mensagem_da_causa' => 'CPF 111.444.777-35 recusado.']];
    }

    /**
     * ADR-PET-009: a linha de falha leva o motivo que o usuário recebeu, em uma linha e terminado por ponto, antes do local
     * da causa.
     *
     * @param array{motivo: string|null} $preparar
     * @param array{rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('motivos')]
    public function testRegistrarFalhaGravaOMotivoInformadoAoUsuario(array $preparar, array $resultadoEsperado): void
    {
        // Act
        MdPetRastreioINT::registrarFalha(self::VINCULACAO . ': a etapa em andamento falhou.', new RuntimeException('Falha.'), $preparar['motivo']);

        // Assert
        self::assertSame($resultadoEsperado['rastro'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{motivo: string|null}, resultadoEsperado: array{rastro: list<string>}}> */
    public static function motivos(): iterable
    {
        $strInicio = self::VINCULACAO . ': a etapa em andamento falhou.';
        $strFim = ' Local técnico: RuntimeException em <local>.';

        yield 'motivo terminado por ponto' => [
            'preparar' => ['motivo' => 'O tamanho máximo permitido para arquivos PDF é 1Mb.'],
            'resultadoEsperado' => ['rastro' => [$strInicio . ' Motivo informado ao usuário: O tamanho máximo permitido para arquivos PDF é 1Mb.' . $strFim]],
        ];
        yield 'motivo sem ponto e com quebra de linha' => [
            'preparar' => ['motivo' => "Informe o tipo\n de documento"],
            'resultadoEsperado' => ['rastro' => [$strInicio . ' Motivo informado ao usuário: Informe o tipo de documento.' . $strFim]],
        ];
        yield 'motivo vazio' => [
            'preparar' => ['motivo' => '  '],
            'resultadoEsperado' => ['rastro' => [$strInicio . $strFim]],
        ];
        yield 'sem motivo' => [
            'preparar' => ['motivo' => null],
            'resultadoEsperado' => ['rastro' => [$strInicio . $strFim]],
        ];
    }

    /**
     * Os passos do rollback são numerados, e a contagem recomeça a cada rollback.
     *
     * @param array{rollbacks: list<list<string>>} $preparar
     * @param array{rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('rollbacks')]
    public function testRegistrarPassoDoRollbackNumeraOsPassosDesdeOInicioDoRollback(array $preparar, array $resultadoEsperado): void
    {
        // Act
        foreach ($preparar['rollbacks'] as $arrPassos) {
            MdPetRastreioINT::registrarInicioDoRollback(self::VINCULACAO . ': rollback iniciado.');
            foreach ($arrPassos as $strPasso) {
                MdPetRastreioINT::registrarPassoDoRollback(self::VINCULACAO, $strPasso);
            }
        }

        // Assert
        self::assertSame($resultadoEsperado['rastro'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{rollbacks: list<list<string>>}, resultadoEsperado: array{rastro: list<string>}}> */
    public static function rollbacks(): iterable
    {
        yield 'um rollback com dois passos' => [
            'preparar' => ['rollbacks' => [['recibo 1 excluído.', 'processo 2 excluído.']]],
            'resultadoEsperado' => ['rastro' => [
                self::VINCULACAO . ': rollback iniciado.',
                self::VINCULACAO . ', rollback passo 1: recibo 1 excluído.',
                self::VINCULACAO . ', rollback passo 2: processo 2 excluído.',
            ]],
        ];
        yield 'dois rollbacks na mesma requisição' => [
            'preparar' => ['rollbacks' => [['recibo 1 excluído.'], ['representante 3 restaurado.']]],
            'resultadoEsperado' => ['rastro' => [
                self::VINCULACAO . ': rollback iniciado.',
                self::VINCULACAO . ', rollback passo 1: recibo 1 excluído.',
                self::VINCULACAO . ': rollback iniciado.',
                self::VINCULACAO . ', rollback passo 1: representante 3 restaurado.',
            ]],
        ];
    }

    /**
     * @param array{id: int, formatado: string|null} $preparar
     * @param array{descricao: string} $resultadoEsperado
     */
    #[DataProvider('processos')]
    public function testDescreverProcessoUsaONumeroFormatadoQuandoEleExiste(array $preparar, array $resultadoEsperado): void
    {
        // Act
        $strDescricao = MdPetRastreioINT::descreverProcesso($preparar['id'], $preparar['formatado']);

        // Assert
        self::assertSame($resultadoEsperado['descricao'], $strDescricao);
    }

    /** @return iterable<string, array{preparar: array{id: int, formatado: string|null}, resultadoEsperado: array{descricao: string}}> */
    public static function processos(): iterable
    {
        yield 'número formatado conhecido' => [
            'preparar' => ['id' => 18573189, 'formatado' => '53500.154925/2026-42'],
            'resultadoEsperado' => ['descricao' => 'processo 53500.154925/2026-42 (id 18573189)'],
        ];
        yield 'número formatado ainda desconhecido' => [
            'preparar' => ['id' => 18573189, 'formatado' => null],
            'resultadoEsperado' => ['descricao' => 'processo 18573189'],
        ];
        yield 'número formatado vazio' => [
            'preparar' => ['id' => 18573189, 'formatado' => ''],
            'resultadoEsperado' => ['descricao' => 'processo 18573189'],
        ];
    }

    /** @param array{chave_do_post: string} $preparar */
    #[DataProvider('chavesDoPost')]
    public function testObterUuidDevolveOMesmoUuidNaRequisicaoEOGravaNoPost(array $preparar): void
    {
        // Act
        $strUuid = MdPetRastreioINT::obterUuid();

        // Assert
        self::assertMatchesRegularExpression(self::UUID_V4, $strUuid);
        self::assertSame($strUuid, MdPetRastreioINT::obterUuid());
        self::assertSame($strUuid, $_POST[$preparar['chave_do_post']]);
    }

    /** @return iterable<string, array{preparar: array{chave_do_post: string}}> */
    public static function chavesDoPost(): iterable
    {
        yield 'chave lida no log de erro do core' => ['preparar' => ['chave_do_post' => 'mdPetRastreio']];
    }
}
