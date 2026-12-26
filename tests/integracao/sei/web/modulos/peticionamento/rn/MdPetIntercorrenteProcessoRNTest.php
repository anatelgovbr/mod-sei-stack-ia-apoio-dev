<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Peticionamento Intercorrente e Resposta a Intimação com banco real (ADR-PET-002, ADR-PET-007 e ADR-PET-008): qualquer
 * falha depois da primeira etapa tira os documentos e o processo relacionado, devolve o processo reaberto à situação
 * anterior, mostra o resultado ao usuário, avisa o administrador do SEI e não manda e-mail ao usuário; a nova tentativa
 * conclui.
 */
#[CoversClass(MdPetIntercorrenteProcessoRN::class)]
final class MdPetIntercorrenteProcessoRNTest extends BaseIntegracaoTest
{
    // Fim do nome dos tipos de processo do seed: o tipo com critério próprio do Intercorrente e o tipo sem ele
    private const COM_CRITERIO_PROPRIO = 'Senado Federal';
    private const SEM_CRITERIO_PROPRIO = 'dos Deputados';
    private const MSG_INTERCORRENTE = 'Não foi possível concluir o Peticionamento Intercorrente, e nenhum documento foi incluído. Tente novamente. Se o erro continuar, entre em contato com a gestão do SEI deste órgão.';
    private const MSG_RESPOSTA = 'Não foi possível concluir a Resposta a Intimação, e nenhum documento foi incluído. Tente novamente. Se o erro continuar, entre em contato com a gestão do SEI deste órgão.';
    private const MSG_NAO_DESFEITO = 'Não foi possível concluir o Peticionamento Intercorrente. Não tente novamente. Entre em contato com a gestão do SEI deste órgão e informe o processo <processo>.';
    private const AVISO_INTERCORRENTE = 'SEI Peticionamento: rollback acionado (Peticionamento Intercorrente)';
    private const AVISO_RESPOSTA = 'SEI Peticionamento: rollback acionado (Resposta a Intimação)';
    private const AVISO_FALHOU = 'SEI Peticionamento: rollback falhou (Peticionamento Intercorrente)';

    /**
     * RT-PET-018, RT-PET-019 e RT-PET-021: no processo indicado ficam só os andamentos, porque ele continua existindo; o
     * processo relacionado sai inteiro.
     *
     * @param array{tipo: string, pontos: list<string>, serie_do_recibo: string, documentos: int} $preparar
     * @param array{sobras: string, causa: string} $resultadoEsperado
     */
    #[DataProvider('falhasDoIntercorrente')]
    public function testFalhaNoIntercorrenteDesfazTudoEANovaTentativaConclui(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrProcesso = $this->abrirProcessoNovo($preparar['tipo']);
        $strTipoDocumento = $this->obterIdTipoDeDocumentoExterno();
        $parametros = $this->montarParametrosDoIntercorrente($arrProcesso, $preparar['documentos'], $strTipoDocumento) + ['isRespostaIntercorrente' => true];
        $_POST = $parametros;
        $this->trocarSerieDoReciboSePedido($preparar['serie_do_recibo']);
        $this->fotografar();
        $objRN = new MdPetIntercorrenteProcessoRNComFalha($preparar['pontos']);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->cadastrar($parametros));

        // Assert
        $this->restaurarParametros();
        self::assertSame([self::MSG_INTERCORRENTE], self::listarValidacoes($objValidacao));
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objValidacao));
        self::assertSame($resultadoEsperado['sobras'], $this->listarSobras());
        self::assertSame([self::AVISO_INTERCORRENTE], $this->listarEmailsNovos());

        // Act: nova tentativa, sem falha
        $this->fotografar();
        $resultado = (new MdPetIntercorrenteProcessoRN())->cadastrar($this->montarParametrosDoIntercorrente($arrProcesso, $preparar['documentos'], $strTipoDocumento) + ['isRespostaIntercorrente' => true]);

        // Assert
        self::assertNotNull($resultado['recibo']->getNumIdReciboPeticionamento());
        self::assertStringContainsString('md_pet_rel_recibo_protoc+1', $this->listarSobras());
    }

    /** @return iterable<string, array{preparar: array{tipo: string, pontos: list<string>, serie_do_recibo: string, documentos: int}, resultadoEsperado: array{sobras: string, causa: string}}> */
    public static function falhasDoIntercorrente(): iterable
    {
        $arrIndicado = ['tipo' => self::COM_CRITERIO_PROPRIO, 'pontos' => [], 'serie_do_recibo' => '', 'documentos' => 1];
        $arrRelacionado = ['tipo' => self::SEM_CRITERIO_PROPRIO] + $arrIndicado;
        yield 'processo indicado, início da etapa 2' => ['preparar' => ['pontos' => ['etapa 2 inicio']] + $arrIndicado, 'resultadoEsperado' => ['sobras' => 'NADA', 'causa' => 'Falha forcada em etapa 2 inicio']];
        yield 'processo indicado, fim da etapa 2' => ['preparar' => ['pontos' => ['etapa 2 fim']] + $arrIndicado, 'resultadoEsperado' => ['sobras' => 'NADA', 'causa' => 'Falha forcada em etapa 2 fim']];
        yield 'processo indicado, início da etapa 3' => ['preparar' => ['pontos' => ['etapa 3 inicio']] + $arrIndicado, 'resultadoEsperado' => ['sobras' => 'anexo+1 atividade+6 atributo_andamento+15 lixeira+1 protocolo_idx+1', 'causa' => 'Falha forcada em etapa 3 inicio']];
        yield 'processo indicado, fim da etapa 3' => ['preparar' => ['pontos' => ['etapa 3 fim']] + $arrIndicado, 'resultadoEsperado' => ['sobras' => 'anexo+1 atividade+6 atributo_andamento+15 lixeira+1 protocolo_idx+1', 'causa' => 'Falha forcada em etapa 3 fim']];
        yield 'processo indicado, core recusa o recibo' => ['preparar' => ['serie_do_recibo' => self::TIPO_DE_DOCUMENTO_INEXISTENTE] + $arrIndicado, 'resultadoEsperado' => ['sobras' => 'anexo+1 atividade+6 atributo_andamento+15 lixeira+1 protocolo_idx+1', 'causa' => 'Tipo de documento [999999]']];
        yield 'processo indicado, três documentos' => ['preparar' => ['pontos' => ['etapa 3 fim'], 'documentos' => 3] + $arrIndicado, 'resultadoEsperado' => ['sobras' => 'anexo+3 atividade+18 atributo_andamento+45 lixeira+3 protocolo_idx+3', 'causa' => 'Falha forcada em etapa 3 fim']];
        yield 'processo relacionado, fim da etapa 2' => ['preparar' => ['pontos' => ['etapa 2 fim']] + $arrRelacionado, 'resultadoEsperado' => ['sobras' => 'protocolo_idx+1', 'causa' => 'Falha forcada em etapa 2 fim']];
        yield 'processo relacionado, fim da etapa 3' => ['preparar' => ['pontos' => ['etapa 3 fim']] + $arrRelacionado, 'resultadoEsperado' => ['sobras' => 'anexo+1 lixeira+1 protocolo_idx+2', 'causa' => 'Falha forcada em etapa 3 fim']];
        yield 'processo relacionado, core recusa o recibo' => ['preparar' => ['serie_do_recibo' => self::TIPO_DE_DOCUMENTO_INEXISTENTE] + $arrRelacionado, 'resultadoEsperado' => ['sobras' => 'anexo+1 lixeira+1 protocolo_idx+2', 'causa' => 'Tipo de documento [999999]']];
    }

    /**
     * RT-PET-018: nos estados que o módulo desvia para outro processo, a falha também desfaz tudo.
     *
     * @param array{estado: string} $preparar
     * @param array{sobras: string, causa: string} $resultadoEsperado
     */
    #[DataProvider('processosComEstado')]
    public function testFalhaEmProcessoSobrestadoOuBloqueadoDesfazOProcessoRelacionado(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrProcesso = $this->abrirProcessoNovo(self::COM_CRITERIO_PROPRIO);
        $this->executar("update protocolo set sta_estado='" . $preparar['estado'] . "' where id_protocolo=" . $arrProcesso['id']);
        $parametros = $this->montarParametrosDoIntercorrente($arrProcesso, 1, $this->obterIdTipoDeDocumentoExterno()) + ['isRespostaIntercorrente' => true];
        $_POST = $parametros;
        $this->fotografar();
        $objRN = new MdPetIntercorrenteProcessoRNComFalha(['etapa 3 fim']);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->cadastrar($parametros));

        // Assert
        self::assertSame([self::MSG_INTERCORRENTE], self::listarValidacoes($objValidacao));
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objValidacao));
        self::assertSame($resultadoEsperado['sobras'], $this->listarSobras());
        self::assertSame([self::AVISO_INTERCORRENTE], $this->listarEmailsNovos());
    }

    /** @return iterable<string, array{preparar: array{estado: string}, resultadoEsperado: array{sobras: string, causa: string}}> */
    public static function processosComEstado(): iterable
    {
        yield 'sobrestado' => ['preparar' => ['estado' => '1'], 'resultadoEsperado' => ['sobras' => 'anexo+1 lixeira+1 protocolo_idx+2', 'causa' => 'Falha forcada em etapa 3 fim']];
        yield 'bloqueado' => ['preparar' => ['estado' => '4'], 'resultadoEsperado' => ['sobras' => 'anexo+1 lixeira+1 protocolo_idx+2', 'causa' => 'Falha forcada em etapa 3 fim']];
    }

    /**
     * RT-PET-018: no processo sigiloso, o desfazimento usa a credencial provisória da inclusão, e nenhuma credencial fica
     * concedida.
     *
     * @param array{ponto: string} $preparar
     * @param array{sobras: string, causa: string} $resultadoEsperado
     */
    #[DataProvider('processosSigilosos')]
    public function testFalhaEmProcessoSigilosoDesfazTudo(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrProcesso = $this->abrirProcessoNovo(self::COM_CRITERIO_PROPRIO);
        $this->executar("update protocolo set sta_nivel_acesso_global='2', sta_nivel_acesso_local='2' where id_protocolo=" . $arrProcesso['id']);
        $this->concederCredencial($arrProcesso);
        $parametros = $this->montarParametrosDoIntercorrente($arrProcesso, 1, $this->obterIdTipoDeDocumentoExterno()) + ['isRespostaIntercorrente' => true];
        $_POST = $parametros;
        $this->fotografar();
        $objRN = new MdPetIntercorrenteProcessoRNComFalha([$preparar['ponto']]);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->cadastrar($parametros));

        // Assert
        self::assertSame([self::MSG_INTERCORRENTE], self::listarValidacoes($objValidacao));
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objValidacao));
        self::assertSame($resultadoEsperado['sobras'], $this->listarSobras());
        self::assertSame([self::AVISO_INTERCORRENTE], $this->listarEmailsNovos());
    }

    /** @return iterable<string, array{preparar: array{ponto: string}, resultadoEsperado: array{sobras: string, causa: string}}> */
    public static function processosSigilosos(): iterable
    {
        yield 'fim da etapa 2' => ['preparar' => ['ponto' => 'etapa 2 fim'], 'resultadoEsperado' => ['sobras' => 'NADA', 'causa' => 'Falha forcada em etapa 2 fim']];
        yield 'fim da etapa 3' => ['preparar' => ['ponto' => 'etapa 3 fim'], 'resultadoEsperado' => ['sobras' => 'anexo+1 atividade+9 atributo_andamento+16 lixeira+1 protocolo_idx+1', 'causa' => 'Falha forcada em etapa 3 fim']];
    }

    /**
     * RT-PET-018: processo anexado: o peticionamento vai para o processo anexador, e a falha desfaz tudo nele.
     *
     * @param array{ponto: string} $preparar
     * @param array{sobras: string, causa: string} $resultadoEsperado
     */
    #[DataProvider('processosAnexados')]
    public function testFalhaEmProcessoAnexadoDesfazTudoNoAnexador(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrAnexador = $this->abrirProcessoNovo(self::COM_CRITERIO_PROPRIO);
        $arrAnexado = $this->abrirProcessoNovo(self::COM_CRITERIO_PROPRIO);
        $this->anexarProcesso($arrAnexador['id'], $arrAnexado['id']);
        $this->logarUsuarioExterno(self::USUARIO_A);
        $parametros = $this->montarParametrosDoIntercorrente($arrAnexado, 1, $this->obterIdTipoDeDocumentoExterno()) + ['isRespostaIntercorrente' => true];
        $_POST = $parametros;
        $this->fotografar();
        $objRN = new MdPetIntercorrenteProcessoRNComFalha([$preparar['ponto']]);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->cadastrar($parametros));

        // Assert
        self::assertSame([self::MSG_INTERCORRENTE], self::listarValidacoes($objValidacao));
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objValidacao));
        self::assertSame($resultadoEsperado['sobras'], $this->listarSobras());
        self::assertSame([self::AVISO_INTERCORRENTE], $this->listarEmailsNovos());
    }

    /** @return iterable<string, array{preparar: array{ponto: string}, resultadoEsperado: array{sobras: string, causa: string}}> */
    public static function processosAnexados(): iterable
    {
        yield 'fim da etapa 3' => ['preparar' => ['ponto' => 'etapa 3 fim'], 'resultadoEsperado' => ['sobras' => 'anexo+1 atividade+6 atributo_andamento+15 lixeira+1 protocolo_idx+1', 'causa' => 'Falha forcada em etapa 3 fim']];
    }

    /**
     * RT-PET-018: o processo que a primeira etapa reabriu volta a ficar concluído depois do desfazimento.
     *
     * @param array{ponto: string} $preparar
     * @param array{unidades_abertas: int, causa: string} $resultadoEsperado
     */
    #[DataProvider('processosConcluidos')]
    public function testFalhaDevolveOProcessoConcluidoASituacaoAnterior(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrProcesso = $this->abrirProcessoNovo(self::COM_CRITERIO_PROPRIO);
        $this->concluirProcessoNaUnidade($arrProcesso['id']);
        $this->logarUsuarioExterno(self::USUARIO_A);
        $parametros = $this->montarParametrosDoIntercorrente($arrProcesso, 1, $this->obterIdTipoDeDocumentoExterno()) + ['isRespostaIntercorrente' => true];
        $_POST = $parametros;
        $objRN = new MdPetIntercorrenteProcessoRNComFalha([$preparar['ponto']]);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->cadastrar($parametros));

        // Assert
        self::assertSame([self::MSG_INTERCORRENTE], self::listarValidacoes($objValidacao));
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objValidacao));
        self::assertSame($resultadoEsperado['unidades_abertas'], $this->contarAtividadesAbertas($arrProcesso));
    }

    /** @return iterable<string, array{preparar: array{ponto: string}, resultadoEsperado: array{unidades_abertas: int, causa: string}}> */
    public static function processosConcluidos(): iterable
    {
        yield 'fim da etapa 2' => ['preparar' => ['ponto' => 'etapa 2 fim'], 'resultadoEsperado' => ['unidades_abertas' => 0, 'causa' => 'Falha forcada em etapa 2 fim']];
        yield 'fim da etapa 3' => ['preparar' => ['ponto' => 'etapa 3 fim'], 'resultadoEsperado' => ['unidades_abertas' => 0, 'causa' => 'Falha forcada em etapa 3 fim']];
    }

    /**
     * RT-PET-018: o processo sigiloso concluído reabre para quem tem credencial, e o desfazimento o conclui de novo.
     *
     * @param array{ponto: string} $preparar
     * @param array{unidades_abertas: int, causa: string} $resultadoEsperado
     */
    #[DataProvider('processosSigilososConcluidos')]
    public function testFalhaDevolveOProcessoSigilosoConcluidoASituacaoAnterior(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrProcesso = $this->abrirProcessoNovo(self::COM_CRITERIO_PROPRIO);
        $this->executar("update protocolo set sta_nivel_acesso_global='2', sta_nivel_acesso_local='2' where id_protocolo=" . $arrProcesso['id']);
        $this->concederCredencial($arrProcesso);
        $this->executar('update atividade set dth_conclusao=now() where dth_conclusao is null and id_protocolo=' . $arrProcesso['id']);
        $parametros = $this->montarParametrosDoIntercorrente($arrProcesso, 1, $this->obterIdTipoDeDocumentoExterno()) + ['isRespostaIntercorrente' => true];
        $_POST = $parametros;
        $objRN = new MdPetIntercorrenteProcessoRNComFalha([$preparar['ponto']]);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->cadastrar($parametros));

        // Assert
        self::assertSame([self::MSG_INTERCORRENTE], self::listarValidacoes($objValidacao));
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objValidacao));
        self::assertSame($resultadoEsperado['unidades_abertas'], $this->contarAtividadesAbertas($arrProcesso));
    }

    /** @return iterable<string, array{preparar: array{ponto: string}, resultadoEsperado: array{unidades_abertas: int, causa: string}}> */
    public static function processosSigilososConcluidos(): iterable
    {
        yield 'fim da etapa 3' => ['preparar' => ['ponto' => 'etapa 3 fim'], 'resultadoEsperado' => ['unidades_abertas' => 0, 'causa' => 'Falha forcada em etapa 3 fim']];
    }

    /**
     * RT-PET-019: com o desfazimento recusado, a mensagem pede o contato com a gestão do SEI, e o administrador recebe o
     * aviso da falha.
     *
     * @param array{pontos: list<string>} $preparar
     * @param array{sobras: string, causa: string} $resultadoEsperado
     */
    #[DataProvider('falhasAoDesfazer')]
    public function testFalhaAoDesfazerPedeContatoEAvisaOAdministrador(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrProcesso = $this->abrirProcessoNovo(self::COM_CRITERIO_PROPRIO);
        $parametros = $this->montarParametrosDoIntercorrente($arrProcesso, 1, $this->obterIdTipoDeDocumentoExterno()) + ['isRespostaIntercorrente' => true];
        $_POST = $parametros;
        $this->fotografar();
        $objRN = new MdPetIntercorrenteProcessoRNComFalha($preparar['pontos']);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->cadastrar($parametros));

        // Assert
        self::assertSame([self::MSG_NAO_DESFEITO], preg_replace(self::PROCESSO_NA_MENSAGEM, '<processo>', self::listarValidacoes($objValidacao)));
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objValidacao));
        self::assertSame($resultadoEsperado['sobras'], $this->listarSobras());
        self::assertSame([self::AVISO_FALHOU], $this->listarEmailsNovos());
    }

    /** @return iterable<string, array{preparar: array{pontos: list<string>}, resultadoEsperado: array{sobras: string, causa: string}}> */
    public static function falhasAoDesfazer(): iterable
    {
        yield 'falha na etapa 3 e no desfazimento' => ['preparar' => ['pontos' => ['etapa 3 fim', 'desfazimento fim']], 'resultadoEsperado' => ['sobras' => 'anexo+1 assinatura+1 atividade+5 atributo_andamento+14 documento+1 documento_conteudo+1 participante+1 protocolo+1 protocolo_idx+1 rel_protocolo_protocolo+1', 'causa' => 'Falha forcada em desfazimento fim']];
    }

    /**
     * RT-PET-018, RT-PET-019 e RT-PET-021: a resposta sai do processo, a intimação continua sem resposta e a nova tentativa
     * conclui e muda a situação para respondida.
     *
     * @param array{sufixo: int, pontos: list<string>, serie_do_recibo: string, documentos: int} $preparar
     * @param array{sobras: string, causa: string} $resultadoEsperado
     */
    #[DataProvider('falhasDaResposta')]
    public function testFalhaNaRespostaDesfazTudoEANovaTentativaConclui(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrVinculo = $this->vincularEmpresa($preparar['sufixo']);
        $arrProcesso = ['id' => $arrVinculo['processo'], 'tipo' => (int) $this->linhas('select id_tipo_procedimento as t from procedimento where id_procedimento=' . $arrVinculo['processo'])[0]['t']];
        $numIdIntimacao = $this->semearIntimacao($arrProcesso, $preparar['sufixo']);
        $parametros = $this->montarParametrosDaResposta($arrProcesso, $numIdIntimacao, $preparar['documentos']);
        $_POST = $parametros;
        $this->trocarSerieDoReciboSePedido($preparar['serie_do_recibo']);
        $this->fotografar();
        $objRN = new MdPetIntercorrenteProcessoRNComFalha($preparar['pontos']);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->cadastrar($parametros));

        // Assert
        $this->restaurarParametros();
        self::assertSame([self::MSG_RESPOSTA], self::listarValidacoes($objValidacao));
        self::assertStringContainsString($resultadoEsperado['causa'], self::lerCausas($objValidacao));
        self::assertSame($resultadoEsperado['sobras'], $this->listarSobras());
        self::assertSame([self::AVISO_RESPOSTA], $this->listarEmailsNovos());
        self::assertSame('2', $this->lerSituacaoDaIntimacao($numIdIntimacao));

        // Act: nova tentativa, sem falha
        $this->fotografar();
        $resultado = (new MdPetIntercorrenteProcessoRN())->cadastrar($this->montarParametrosDaResposta($arrProcesso, $numIdIntimacao, $preparar['documentos']));

        // Assert
        self::assertNotNull($resultado['recibo']->getNumIdReciboPeticionamento());
        self::assertSame('4', $this->lerSituacaoDaIntimacao($numIdIntimacao));
    }

    /** @return iterable<string, array{preparar: array{sufixo: int, pontos: list<string>, serie_do_recibo: string, documentos: int}, resultadoEsperado: array{sobras: string, causa: string}}> */
    public static function falhasDaResposta(): iterable
    {
        $arrBase = ['pontos' => [], 'serie_do_recibo' => '', 'documentos' => 1];
        yield 'fim da etapa 2' => ['preparar' => ['sufixo' => 401, 'pontos' => ['etapa 2 fim']] + $arrBase, 'resultadoEsperado' => ['sobras' => 'NADA', 'causa' => 'Falha forcada em etapa 2 fim']];
        yield 'fim da etapa 3' => ['preparar' => ['sufixo' => 402, 'pontos' => ['etapa 3 fim']] + $arrBase, 'resultadoEsperado' => ['sobras' => 'anexo+1 atividade+6 atributo_andamento+15 lixeira+1 protocolo_idx+1', 'causa' => 'Falha forcada em etapa 3 fim']];
        yield 'core recusa o recibo' => ['preparar' => ['sufixo' => 403, 'serie_do_recibo' => self::TIPO_DE_DOCUMENTO_INEXISTENTE] + $arrBase, 'resultadoEsperado' => ['sobras' => 'anexo+1 atividade+6 atributo_andamento+15 lixeira+1 protocolo_idx+1', 'causa' => 'Tipo de documento [999999]']];
        yield 'três documentos' => ['preparar' => ['sufixo' => 404, 'pontos' => ['etapa 3 fim'], 'documentos' => 3] + $arrBase, 'resultadoEsperado' => ['sobras' => 'anexo+3 atividade+18 atributo_andamento+45 lixeira+3 protocolo_idx+3', 'causa' => 'Falha forcada em etapa 3 fim']];
    }

    /**
     * RT-PET-020: no Intercorrente que conclui, o rastro cita cada processo com o número e o id do mesmo processo, que é o
     * que recebe os documentos: o indicado ou o relacionado que a etapa 1 criou. A conclusão da etapa 1 diz qual dos dois.
     *
     * @param array{tipo: string} $preparar
     * @param array{processo_dos_documentos: string, conclusao_da_etapa_1: string} $resultadoEsperado
     */
    #[DataProvider('processosQueRecebemOsDocumentos')]
    public function testRastroCitaONumeroEOIdDoProcessoQueRecebeOsDocumentos(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrProcesso = $this->abrirProcessoNovo($preparar['tipo']);
        $parametros = $this->montarParametrosDoIntercorrente($arrProcesso, 1, $this->obterIdTipoDeDocumentoExterno()) + ['isRespostaIntercorrente' => true];
        $_POST = $parametros;
        $numUltimaLinhaDoLog = (int) $this->linhas('select max(id_infra_log) as m from infra_log')[0]['m'];

        // Act
        (new MdPetIntercorrenteProcessoRN())->cadastrar($parametros);

        // Assert
        $numIdIndicado = (int) $arrProcesso['id'];
        $numIdDosDocumentos = $resultadoEsperado['processo_dos_documentos'] === 'indicado' ? $numIdIndicado : (int) $this->linhas('select max(id_procedimento) as m from procedimento')[0]['m'];
        $strProcesso = 'processo ' . $this->linhas('select protocolo_formatado as p from protocolo where id_protocolo=' . $numIdDosDocumentos)[0]['p'] . ' (id ' . $numIdDosDocumentos . ')';
        $arrRastro = array_column($this->linhas("select texto_log as t from infra_log where id_infra_log > $numUltimaLinhaDoLog and texto_log like '%Peticionamento Intercorrente%' order by id_infra_log"), 't');
        preg_match_all('/processo \S+ \(id \d+\)/', implode("\n", $arrRastro), $arrCitacoes);
        self::assertSame([$strProcesso], array_values(array_unique($arrCitacoes[0])));
        $strConclusao = str_replace(['<processo>', '<indicado>'], [$strProcesso, (string) $numIdIndicado], $resultadoEsperado['conclusao_da_etapa_1']);
        self::assertContains('Peticionamento Intercorrente, etapa 1 de 3 (conferência dos dados, critério e reabertura do processo): ' . $strConclusao, array_map(static fn(string $strLinha): string => (string) preg_replace('/^\[pet=[^\]]+\] /', '', $strLinha), $arrRastro));
    }

    /** @return iterable<string, array{preparar: array{tipo: string}, resultadoEsperado: array{processo_dos_documentos: string, conclusao_da_etapa_1: string}}> */
    public static function processosQueRecebemOsDocumentos(): iterable
    {
        yield 'documentos no processo indicado' => ['preparar' => ['tipo' => self::COM_CRITERIO_PROPRIO], 'resultadoEsperado' => ['processo_dos_documentos' => 'indicado', 'conclusao_da_etapa_1' => 'concluída no <processo>.']];
        yield 'documentos no processo relacionado' => ['preparar' => ['tipo' => self::SEM_CRITERIO_PROPRIO], 'resultadoEsperado' => ['processo_dos_documentos' => 'relacionado', 'conclusao_da_etapa_1' => 'concluída. Os documentos vão para o <processo>, criado nesta etapa e relacionado ao processo <indicado>.']];
    }

    /**
     * Dados mínimos de uma intimação já cumprida, que aceita resposta, com o usuário A como destinatário.
     *
     * @param array{id: float, tipo: int} $arrProcesso
     */
    private function semearIntimacao(array $arrProcesso, int $numSufixo): int
    {
        $numId = 9000 + $numSufixo;
        $numIdContato = $this->obterIdContatoDoUsuario(self::USUARIO_A);
        $numIdUsuario = (int) $this->linhas("select id_usuario as u from usuario where sigla='" . self::USUARIO_A . "'")[0]['u'];
        $dblIdDocumento = $this->linhas('select id_documento as d from documento where id_procedimento=' . $arrProcesso['id'] . ' order by 1 limit 1')[0]['d'];
        $numIdAcesso = $this->linhas("select a.id_acesso_externo as a from acesso_externo a inner join participante p on p.id_participante=a.id_participante where p.id_contato=$numIdContato and p.id_protocolo={$arrProcesso['id']} order by 1 desc limit 1")[0]['a'];
        $this->executar("insert into md_pet_int_tipo_resp (id_md_pet_int_tipo_resp,tipo_prazo_externo,valor_prazo_externo,nome,tipo_resposta_aceita,sin_ativo,tipo_dia) values ($numId,'N',null,'Resposta do teste','F','S',null)");
        $this->executar("insert into md_pet_int_tipo_intimacao (id_md_pet_int_tipo_intimacao,nome,tipo_resposta_aceita,sin_ativo) values ($numId,'Intimacao do teste','F','S')");
        $this->executar("insert into md_pet_intimacao (id_md_pet_intimacao,id_md_pet_int_tipo_intimacao,sin_tipo_acesso_processo) values ($numId,$numId,'I')");
        $this->executar("insert into md_pet_int_protocolo (id_md_pet_int_protocolo,sin_principal,id_md_pet_intimacao,id_protocolo) values ($numId,'S',$numId,$dblIdDocumento)");
        $this->executar("insert into md_pet_int_rel_dest (id_md_pet_int_rel_dest,sin_ativo,sin_pessoa_juridica,id_md_pet_intimacao,id_contato,id_unidade,data_cadastro,sta_situacao_intimacao,dta_prazo_tacito) values ($numId,'S','N',$numId,$numIdContato," . self::UNIDADE . ",now(),'2',null)");
        $this->executar("insert into md_pet_int_aceite (id_md_pet_int_aceite,ip,data,data_consulta_direta,id_md_pet_int_rel_dest,id_documento_certidao,tipo_aceite,id_usuario) values ($numId,'127.0.0.1',now(),now(),$numId,null,'M',$numIdUsuario)");
        $this->executar("insert into md_pet_int_rel_tipo_resp (id_md_pet_int_rel_tipo_resp,sin_ativo,id_md_pet_intimacao,id_md_pet_int_tipo_resp) values ($numId,'S',$numId,$numId)");
        $this->executar("insert into md_pet_rel_int_dest_extern (id_md_pet_int_rel_dest,id_acesso_externo) values ($numId,$numIdAcesso)");

        return $numId;
    }

    /**
     * @param array{id: float, tipo: int} $arrProcesso
     * @return array<string, mixed>
     */
    private function montarParametrosDaResposta(array $arrProcesso, int $numIdIntimacao, int $numDocumentos): array
    {
        return $this->montarParametrosDoIntercorrente($arrProcesso, $numDocumentos, $this->obterIdTipoDeDocumentoExterno()) + [
            'id_aceite' => $numIdIntimacao, 'id_intimacao' => $numIdIntimacao, 'id_tipo_resposta' => $numIdIntimacao, 'id_int_rel_dest' => $numIdIntimacao,
            'id_contato' => $this->obterIdContatoDoUsuario(self::USUARIO_A), 'isRespostaIntimacao' => true,
        ];
    }

    private function lerSituacaoDaIntimacao(int $numIdIntimacao): string
    {
        return (string) $this->linhas('select sta_situacao_intimacao as s from md_pet_int_rel_dest where id_md_pet_int_rel_dest=' . $numIdIntimacao)[0]['s'];
    }

    /** @param array{id: float, tipo: int} $arrProcesso */
    private function contarAtividadesAbertas(array $arrProcesso): int
    {
        return (int) $this->linhas('select count(*) as n from atividade where dth_conclusao is null and id_protocolo=' . $arrProcesso['id'])[0]['n'];
    }

    /**
     * Credencial do processo sigiloso, com o andamento aberto em nome do usuário, como o SEI grava no processo sigiloso.
     *
     * @param array{id: float, tipo: int} $arrProcesso
     */
    private function concederCredencial(array $arrProcesso): void
    {
        $numIdUsuario = (int) $this->linhas("select id_usuario as u from usuario where sigla='teste' and sta_tipo='0' limit 1")[0]['u'];
        $numIdAcesso = 900000 + (int) ($arrProcesso['id'] % 1000);
        $this->executar("update atividade set id_usuario=$numIdUsuario where dth_conclusao is null and id_protocolo={$arrProcesso['id']}");
        $this->executar("insert into acesso (id_acesso,id_usuario,id_unidade,id_protocolo,sta_tipo) values ($numIdAcesso,$numIdUsuario," . self::UNIDADE . ",{$arrProcesso['id']},'S')");
    }

    private function trocarSerieDoReciboSePedido(string $strSerie): void
    {
        if ($strSerie !== '') {
            $this->trocarParametro(self::PARAMETRO_SERIE_RECIBO, $strSerie);
        }
    }
}
