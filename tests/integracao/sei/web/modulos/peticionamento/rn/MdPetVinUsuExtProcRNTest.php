<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Procurações eletrônicas com banco real: gerar, revogar e renunciar rodam em uma transação, e o e-mail só sai depois do
 * commit. Na falha, o banco volta inteiro e nenhum e-mail sai; a nova tentativa conclui.
 */
#[CoversClass(MdPetVinUsuExtProcRN::class)]
final class MdPetVinUsuExtProcRNTest extends BaseIntegracaoTest
{
    /**
     * Gerar procuração: especial da pessoa jurídica, simples da pessoa jurídica e simples da pessoa física.
     *
     * @param array{sufixo: int, tipo: string, outorgante: string, ponto: string} $preparar
     * @param array{emails_da_conclusao: int} $resultadoEsperado
     */
    #[DataProvider('geracoes')]
    public function testFalhaAoGerarNaoGravaNemEnviaEmail(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrVinculo = $this->vincularEmpresa($preparar['sufixo']);
        $dados = $this->montarDadosDaGeracao($arrVinculo, $preparar['tipo'], $preparar['outorgante']);
        $this->fotografar();
        $objRN = new MdPetVinUsuExtProcRNComFalha([$preparar['ponto']]);

        // Act
        $objErro = self::capturarInfraException(fn() => $objRN->gerarProcedimentoVinculoProcuracao($dados));

        // Assert
        self::assertStringContainsString('Falha forcada', $objErro->getMessage() . InfraException::inspecionar($objErro));
        self::assertSame('NADA', $this->listarSobras());
        self::assertSame([], $this->listarEmailsNovos());

        // Act: nova tentativa, sem falha
        $this->fotografar();
        (new MdPetVinUsuExtProcRN())->gerarProcedimentoVinculoProcuracao($dados);

        // Assert
        self::assertStringContainsString('documento+2', $this->listarSobras());
        self::assertCount($resultadoEsperado['emails_da_conclusao'], $this->listarEmailsNovos());
    }

    /** @return iterable<string, array{preparar: array{sufixo: int, tipo: string, outorgante: string, ponto: string}, resultadoEsperado: array{emails_da_conclusao: int}}> */
    public static function geracoes(): iterable
    {
        yield 'especial, início da gravação' => ['preparar' => ['sufixo' => 301, 'tipo' => 'E', 'outorgante' => 'PJ', 'ponto' => 'gravacao inicio'], 'resultadoEsperado' => ['emails_da_conclusao' => 2]];
        yield 'especial, fim da gravação' => ['preparar' => ['sufixo' => 302, 'tipo' => 'E', 'outorgante' => 'PJ', 'ponto' => 'gravacao fim'], 'resultadoEsperado' => ['emails_da_conclusao' => 2]];
        yield 'simples da pessoa jurídica, fim da gravação' => ['preparar' => ['sufixo' => 303, 'tipo' => 'S', 'outorgante' => 'PJ', 'ponto' => 'gravacao fim'], 'resultadoEsperado' => ['emails_da_conclusao' => 2]];
        yield 'simples da pessoa física, fim da gravação' => ['preparar' => ['sufixo' => 304, 'tipo' => 'S', 'outorgante' => 'PF', 'ponto' => 'gravacao fim'], 'resultadoEsperado' => ['emails_da_conclusao' => 2]];
    }

    /**
     * Revogar e renunciar: a procuração continua ativa depois da falha.
     *
     * @param array{sufixo: int, acao: string, usuario: string, ponto: string} $preparar
     * @param array{emails_da_conclusao: int} $resultadoEsperado
     */
    #[DataProvider('desvinculos')]
    public function testFalhaAoDesvincularNaoGravaNemEnviaEmail(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrVinculo = $this->vincularEmpresa($preparar['sufixo']);
        (new MdPetVinUsuExtProcRN())->gerarProcedimentoVinculoProcuracao($this->montarDadosDaGeracao($arrVinculo, 'E', 'PJ'));
        $this->garantirConexao();
        $this->logarUsuarioExterno($preparar['usuario']);
        $dados = $this->montarDadosDoDesvinculo($arrVinculo, $preparar['acao']);
        $this->fotografar();
        $objRN = new MdPetVinUsuExtProcRNComFalha([$preparar['ponto']]);

        // Act
        $objErro = self::capturarInfraException(fn() => $objRN->gerarProcedimentoVinculoProcuracaoMotivo($dados));

        // Assert
        self::assertStringContainsString('Falha forcada', $objErro->getMessage() . InfraException::inspecionar($objErro));
        self::assertSame('NADA', $this->listarSobras());
        self::assertSame([], $this->listarEmailsNovos());

        // Act: nova tentativa, sem falha
        $this->fotografar();
        (new MdPetVinUsuExtProcRN())->gerarProcedimentoVinculoProcuracaoMotivo($dados);

        // Assert
        self::assertStringContainsString('documento+2', $this->listarSobras());
        self::assertCount($resultadoEsperado['emails_da_conclusao'], $this->listarEmailsNovos());
    }

    /** @return iterable<string, array{preparar: array{sufixo: int, acao: string, usuario: string, ponto: string}, resultadoEsperado: array{emails_da_conclusao: int}}> */
    public static function desvinculos(): iterable
    {
        yield 'revogar, início da gravação' => ['preparar' => ['sufixo' => 311, 'acao' => 'revogar', 'usuario' => self::USUARIO_A, 'ponto' => 'gravacao inicio'], 'resultadoEsperado' => ['emails_da_conclusao' => 2]];
        yield 'revogar, fim da gravação' => ['preparar' => ['sufixo' => 312, 'acao' => 'revogar', 'usuario' => self::USUARIO_A, 'ponto' => 'gravacao fim'], 'resultadoEsperado' => ['emails_da_conclusao' => 2]];
        yield 'renunciar, início da gravação' => ['preparar' => ['sufixo' => 313, 'acao' => 'renunciar', 'usuario' => self::USUARIO_B, 'ponto' => 'gravacao inicio'], 'resultadoEsperado' => ['emails_da_conclusao' => 2]];
        yield 'renunciar, fim da gravação' => ['preparar' => ['sufixo' => 314, 'acao' => 'renunciar', 'usuario' => self::USUARIO_B, 'ponto' => 'gravacao fim'], 'resultadoEsperado' => ['emails_da_conclusao' => 2]];
    }

    /**
     * Procuração já gravada: a falha no envio do e-mail vai para o log e não desfaz a operação.
     *
     * @param array{sufixo: int} $preparar
     * @param array{sobra_esperada: string} $resultadoEsperado
     */
    #[DataProvider('falhasNoEnvio')]
    public function testFalhaNoEnvioDoEmailNaoDesfazAProcuracao(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrVinculo = $this->vincularEmpresa($preparar['sufixo']);
        $dados = $this->montarDadosDaGeracao($arrVinculo, 'E', 'PJ');
        $this->fotografar();
        $this->trocarParametro('SEI_EMAIL_SISTEMA', 'remetente-invalido');

        // Act
        (new MdPetVinUsuExtProcRN())->gerarProcedimentoVinculoProcuracao($dados);

        // Assert
        $this->restaurarParametros();
        self::assertStringContainsString($resultadoEsperado['sobra_esperada'], $this->listarSobras());
        self::assertSame([], $this->listarEmailsNovos());
    }

    /** @return iterable<string, array{preparar: array{sufixo: int}, resultadoEsperado: array{sobra_esperada: string}}> */
    public static function falhasNoEnvio(): iterable
    {
        yield 'remetente inválido' => ['preparar' => ['sufixo' => 321], 'resultadoEsperado' => ['sobra_esperada' => 'documento+2']];
    }

    /**
     * Gerar procuração com a unidade fechada para o envio de processos ou com o processo concluído na unidade.
     *
     * @param array{sufixo: int, processo_concluido: bool, unidade_sem_envio: bool} $preparar
     * @param array{emails_da_conclusao: int, unidades_abertas: int} $resultadoEsperado
     */
    #[DataProvider('situacoesAoGerar')]
    public function testGerarConcluiConformeASituacaoDaUnidade(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrVinculo = $this->vincularEmpresa($preparar['sufixo']);
        $dados = $this->montarDadosDaGeracao($arrVinculo, 'E', 'PJ');
        $this->prepararSituacaoDaUnidade($arrVinculo['processo'], $preparar);
        $this->fotografar();

        // Act
        (new MdPetVinUsuExtProcRN())->gerarProcedimentoVinculoProcuracao($dados);

        // Assert
        $strSobras = $this->listarSobras();
        self::assertStringContainsString('documento+2', $strSobras);
        self::assertStringContainsString('md_pet_vinculo_represent+1', $strSobras);
        self::assertCount($resultadoEsperado['emails_da_conclusao'], $this->listarEmailsNovos());
        self::assertSame($resultadoEsperado['unidades_abertas'], $this->contarUnidadesAbertas($arrVinculo['processo']));
    }

    /** @return iterable<string, array{preparar: array{sufixo: int, processo_concluido: bool, unidade_sem_envio: bool}, resultadoEsperado: array{emails_da_conclusao: int, unidades_abertas: int}}> */
    public static function situacoesAoGerar(): iterable
    {
        yield 'unidade sem envio de processo' => ['preparar' => ['sufixo' => 331, 'processo_concluido' => false, 'unidade_sem_envio' => true], 'resultadoEsperado' => ['emails_da_conclusao' => 2, 'unidades_abertas' => 1]];
        yield 'processo concluído na unidade' => ['preparar' => ['sufixo' => 332, 'processo_concluido' => true, 'unidade_sem_envio' => false], 'resultadoEsperado' => ['emails_da_conclusao' => 2, 'unidades_abertas' => 1]];
        yield 'processo concluído e unidade sem envio de processo' => ['preparar' => ['sufixo' => 333, 'processo_concluido' => true, 'unidade_sem_envio' => true], 'resultadoEsperado' => ['emails_da_conclusao' => 2, 'unidades_abertas' => 1]];
    }

    /**
     * Revogar e renunciar com a unidade fechada para o envio de processos ou com o processo concluído na unidade.
     *
     * @param array{sufixo: int, acao: string, usuario: string, processo_concluido: bool, unidade_sem_envio: bool} $preparar
     * @param array{estado: string, emails_da_conclusao: int, unidades_abertas: int} $resultadoEsperado
     */
    #[DataProvider('situacoesAoDesvincular')]
    public function testDesvincularConcluiConformeASituacaoDaUnidade(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrVinculo = $this->vincularEmpresa($preparar['sufixo']);
        (new MdPetVinUsuExtProcRN())->gerarProcedimentoVinculoProcuracao($this->montarDadosDaGeracao($arrVinculo, 'E', 'PJ'));
        $this->garantirConexao();
        $this->logarUsuarioExterno($preparar['usuario']);
        $dados = $this->montarDadosDoDesvinculo($arrVinculo, $preparar['acao']);
        $this->prepararSituacaoDaUnidade($arrVinculo['processo'], $preparar);
        $this->fotografar();

        // Act
        (new MdPetVinUsuExtProcRN())->gerarProcedimentoVinculoProcuracaoMotivo($dados);

        // Assert
        self::assertStringContainsString('documento+2', $this->listarSobras());
        self::assertSame($resultadoEsperado['estado'], $this->linhas('select sta_estado as e from md_pet_vinculo_represent where id_md_pet_vinculo_represent=' . (int) $dados['hdnIdVinculacao'])[0]['e']);
        self::assertCount($resultadoEsperado['emails_da_conclusao'], $this->listarEmailsNovos());
        self::assertSame($resultadoEsperado['unidades_abertas'], $this->contarUnidadesAbertas($arrVinculo['processo']));
    }

    /** @return iterable<string, array{preparar: array{sufixo: int, acao: string, usuario: string, processo_concluido: bool, unidade_sem_envio: bool}, resultadoEsperado: array{estado: string, emails_da_conclusao: int, unidades_abertas: int}}> */
    public static function situacoesAoDesvincular(): iterable
    {
        yield 'revogar, unidade sem envio de processo' => ['preparar' => ['sufixo' => 341, 'acao' => 'revogar', 'usuario' => self::USUARIO_A, 'processo_concluido' => false, 'unidade_sem_envio' => true], 'resultadoEsperado' => ['estado' => 'R', 'emails_da_conclusao' => 2, 'unidades_abertas' => 1]];
        yield 'renunciar, unidade sem envio de processo' => ['preparar' => ['sufixo' => 342, 'acao' => 'renunciar', 'usuario' => self::USUARIO_B, 'processo_concluido' => false, 'unidade_sem_envio' => true], 'resultadoEsperado' => ['estado' => 'C', 'emails_da_conclusao' => 2, 'unidades_abertas' => 1]];
        yield 'revogar, processo concluído na unidade' => ['preparar' => ['sufixo' => 343, 'acao' => 'revogar', 'usuario' => self::USUARIO_A, 'processo_concluido' => true, 'unidade_sem_envio' => false], 'resultadoEsperado' => ['estado' => 'R', 'emails_da_conclusao' => 2, 'unidades_abertas' => 1]];
        yield 'renunciar, processo concluído e unidade sem envio de processo' => ['preparar' => ['sufixo' => 344, 'acao' => 'renunciar', 'usuario' => self::USUARIO_B, 'processo_concluido' => true, 'unidade_sem_envio' => true], 'resultadoEsperado' => ['estado' => 'C', 'emails_da_conclusao' => 2, 'unidades_abertas' => 1]];
    }

    /**
     * Processo anexado: o core recusa o documento da procuração antes de qualquer gravação.
     *
     * @param array{sufixo: int} $preparar
     * @param array{causa: string} $resultadoEsperado
     */
    #[DataProvider('geracoesEmProcessoAnexado')]
    public function testGerarEmProcessoAnexadoRecusaSemGravar(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrAnexador = $this->vincularEmpresa($preparar['sufixo']);
        $arrVinculo = $this->vincularEmpresa($preparar['sufixo'] + 1);
        $this->anexarProcesso($arrAnexador['processo'], $arrVinculo['processo']);
        $dados = $this->montarDadosDaGeracao($arrVinculo, 'E', 'PJ');
        $this->fotografar();

        // Act
        $objErro = self::capturarInfraException(fn() => (new MdPetVinUsuExtProcRN())->gerarProcedimentoVinculoProcuracao($dados));

        // Assert
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objErro));
        self::assertSame('NADA', $this->listarSobras());
        self::assertSame([], $this->listarEmailsNovos());
    }

    /** @return iterable<string, array{preparar: array{sufixo: int}, resultadoEsperado: array{causa: string}}> */
    public static function geracoesEmProcessoAnexado(): iterable
    {
        yield 'especial' => ['preparar' => ['sufixo' => 351], 'resultadoEsperado' => ['causa' => 'anexado']];
    }

    /**
     * Processo anexado: o core recusa o documento da revogação e da renúncia antes de qualquer gravação.
     *
     * @param array{sufixo: int, acao: string, usuario: string} $preparar
     * @param array{causa: string, estado: string} $resultadoEsperado
     */
    #[DataProvider('desvinculosEmProcessoAnexado')]
    public function testDesvincularEmProcessoAnexadoRecusaSemGravar(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrAnexador = $this->vincularEmpresa($preparar['sufixo']);
        $arrVinculo = $this->vincularEmpresa($preparar['sufixo'] + 1);
        (new MdPetVinUsuExtProcRN())->gerarProcedimentoVinculoProcuracao($this->montarDadosDaGeracao($arrVinculo, 'E', 'PJ'));
        $this->garantirConexao();
        $this->anexarProcesso($arrAnexador['processo'], $arrVinculo['processo']);
        $this->logarUsuarioExterno($preparar['usuario']);
        $dados = $this->montarDadosDoDesvinculo($arrVinculo, $preparar['acao']);
        $this->fotografar();

        // Act
        $objErro = self::capturarInfraException(fn() => (new MdPetVinUsuExtProcRN())->gerarProcedimentoVinculoProcuracaoMotivo($dados));

        // Assert
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objErro));
        self::assertSame('NADA', $this->listarSobras());
        self::assertSame($resultadoEsperado['estado'], $this->linhas('select sta_estado as e from md_pet_vinculo_represent where id_md_pet_vinculo_represent=' . (int) $dados['hdnIdVinculacao'])[0]['e']);
        self::assertSame([], $this->listarEmailsNovos());
    }

    /** @return iterable<string, array{preparar: array{sufixo: int, acao: string, usuario: string}, resultadoEsperado: array{causa: string, estado: string}}> */
    public static function desvinculosEmProcessoAnexado(): iterable
    {
        yield 'revogar' => ['preparar' => ['sufixo' => 353, 'acao' => 'revogar', 'usuario' => self::USUARIO_A], 'resultadoEsperado' => ['causa' => 'anexado', 'estado' => 'A']];
        yield 'renunciar' => ['preparar' => ['sufixo' => 355, 'acao' => 'renunciar', 'usuario' => self::USUARIO_B], 'resultadoEsperado' => ['causa' => 'anexado', 'estado' => 'A']];
    }

    /** @param array{processo_concluido: bool, unidade_sem_envio: bool} $preparar */
    private function prepararSituacaoDaUnidade(float $dblIdProcesso, array $preparar): void
    {
        if ($preparar['processo_concluido']) {
            $this->concluirProcessoNaUnidade($dblIdProcesso);
        }

        if ($preparar['unidade_sem_envio']) {
            $this->desligarEnvioDeProcessoNaUnidade();
        }
    }

    private function contarUnidadesAbertas(float $dblIdProcesso): int
    {
        return (int) $this->linhas("select count(distinct id_unidade) as n from atividade where dth_conclusao is null and id_protocolo=$dblIdProcesso")[0]['n'];
    }

    /**
     * @param array{contato: int, vinculo: int, processo: float} $arrVinculo
     * @return array<string, mixed>
     */
    private function montarDadosDaGeracao(array $arrVinculo, string $strTipo, string $strOutorgante): array
    {
        $this->logarUsuarioExterno(self::USUARIO_A);
        $numIdContatoA = $this->obterIdContatoDoUsuario(self::USUARIO_A);
        $numIdContatoB = $this->obterIdContatoDoUsuario(self::USUARIO_B);
        $_POST = [
            'selTipoProcuracao' => $strTipo, 'selPessoaJuridica' => $arrVinculo['contato'], 'hdnSelPJSimples' => $arrVinculo['contato'], 'hdnOutorgante' => $strOutorgante,
            'hdnIdUsuario' => $numIdContatoB, 'hdnTbUsuarioProcuracao' => implode(chr(0xB1), [$numIdContatoB, self::CPF_B, 'E2E Usuario B']),
            'hdnTbProcessos' => '', 'hdnTipoPoder' => '', 'chkDeclaracao' => 'S', 'hdnIdContExterno' => $numIdContatoA, 'selCargo' => '1',
        ];

        return $_POST + ['idContato' => $arrVinculo['contato'], 'idContatoExterno' => $numIdContatoA];
    }

    /**
     * @param array{contato: int, vinculo: int, processo: float} $arrVinculo
     * @return array<string, mixed>
     */
    private function montarDadosDoDesvinculo(array $arrVinculo, string $strAcao): array
    {
        $numIdContatoB = $this->obterIdContatoDoUsuario(self::USUARIO_B);
        $numIdRepresentante = (int) $this->linhas("select id_md_pet_vinculo_represent as r from md_pet_vinculo_represent where id_md_pet_vinculo={$arrVinculo['vinculo']} and id_contato=$numIdContatoB and sta_estado='A' order by 1 desc limit 1")[0]['r'];
        $dblIdProcuracao = $this->linhas("select id_documento as d from md_pet_vinculo_documento where id_md_pet_vinculo_represent=$numIdRepresentante order by 1 limit 1")[0]['d'];
        $_POST = [
            'hdnTpDocumento' => $strAcao, 'tpVinc' => 'J', 'tpProc' => 'E', 'hdnTpVinculo' => 'J', 'hdnTpProcuracao' => 'E', 'txtJustificativa' => 'Motivo do teste',
            'hdnIdContatoVinc' => $arrVinculo['contato'], 'hdnIdVinculacao' => $numIdRepresentante, 'hdnIdProcedimento' => $arrVinculo['processo'], 'hdnIdProcuracao' => $dblIdProcuracao,
            'selCargo' => '1', 'selPessoaJuridica' => $arrVinculo['contato'], 'hdnIdContExterno' => $this->obterIdContatoDoUsuario(self::USUARIO_A), 'hdnIdUsuario' => $numIdContatoB,
        ];

        return $_POST + ['idContato' => $arrVinculo['contato'], 'chkDeclaracao' => 'S', 'idContatoExterno' => $this->obterIdContatoDoUsuario(self::USUARIO_A)];
    }
}
