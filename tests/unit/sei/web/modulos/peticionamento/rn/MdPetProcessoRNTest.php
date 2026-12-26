<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetProcessoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetRelTpProcessoUnidDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetRelTpProcessoUnidBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetRelTpProcessoUnidRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetTamanhoArquivoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/int/MdPetRastreioINT.php';
require_once '/opt/sei/web/modulos/peticionamento/int/MdPetDocPrincipalINT.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetAvisoRollbackRN.php';
require_once '/opt/sei/web/modulos/peticionamento/int/MdPetExcecaoINT.php';

/**
 * Conclusão do Peticionamento de Processo Novo: a conferência XSS roda antes da etapa 1, que abre o processo
 * (ADR-PET-002), e passa pelo filtro a especificação, o nome e o complemento dos arquivos e os campos do formulário,
 * que também são conferidos ao salvar a janela do formulário (ADR-PET-005). O banco e a sessão são test doubles.
 */
#[CoversClass(MdPetProcessoRN::class)]
final class MdPetProcessoRNTest extends BaseTest
{
    use UploadExternoHelper;

    private const PREFIXO_CAMPO = 'A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo ';
    private const SUFIXO_CAMPO = '. Revise o que está inserindo e tente novamente.';
    private const ID_ATRIBUTO = 11;
    private const ROTULO_ATRIBUTO = 'Observação';
    private const MSG_NAO_CONCLUIDO = 'Não foi possível concluir o Peticionamento de Processo Novo, e nenhum processo foi criado. Tente novamente. Se o erro continuar, entre em contato com a gestão do SEI deste órgão.';
    private const MSG_NAO_DESFEITO = 'Não foi possível concluir o Peticionamento de Processo Novo. Não tente novamente. Entre em contato com a gestão do SEI deste órgão e informe o processo 53500.000001/2026-01.';

    private string $strDiretorio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->responderParametrosDeEmail();
        // A página real lê o grupo SessaoSEI, que a configuração dos testes não tem; a grade só precisa do parser
        self::definirEstatico(PaginaSEI::class, 'instance', (new ReflectionClass(PaginaSEI::class))->newInstanceWithoutConstructor());
        $this->strDiretorio = sys_get_temp_dir() . '/md-pet-pn-xss-' . getmypid();
        if (!is_dir($this->strDiretorio)) {
            mkdir($this->strDiretorio);
        }
    }

    protected function tearDown(): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', null);
        foreach (glob($this->strDiretorio . '/*') ?: [] as $strArquivo) {
            unlink($strArquivo);
        }
        rmdir($this->strDiretorio);
        self::definirEstatico(PaginaSEI::class, 'instance', null);
        self::definirEstatico(SessaoSEIExterna::class, 'instance', null);
        self::definirEstatico(FeedSEIProtocolos::class, 'instance', null);
        parent::tearDown();
    }

    private function desligarFeeds(): void
    {
        // O construtor do FeedSEIProtocolos lê o grupo Solr, que a configuração dos testes não tem; sem feed, nada é indexado
        $objFeeds = (new ReflectionClass(FeedSEIProtocolos::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(FeedSEIProtocolos::class, 'arrObjInfraIFeed'))->setValue($objFeeds, []);
        self::definirEstatico(FeedSEIProtocolos::class, 'instance', $objFeeds);
    }

    /** RN com a etapa 1 concluída e falha na etapa 2; o desfazimento fica a cargo de cada teste. */
    private function montarRNComFalhaNaSegundaEtapa(int $numIdProcesso, ?Throwable $objFalha = null): MdPetProcessoRN&\PHPUnit\Framework\MockObject\MockObject
    {
        $this->desligarFeeds();
        $objProcedimentoDTO = new ProcedimentoDTO();
        $objProcedimentoDTO->setDblIdProcedimento($numIdProcesso);
        $objProcedimentoDTO->setStrProtocoloProcedimentoFormatado('53500.000001/2026-01');
        $objRN = $this->getMockBuilder(MdPetProcessoRN::class)
            ->onlyMethods(['gerarProcedimentoInternoControlado', 'incluirDocumentosNoProcedimentoControlado', 'reverterProcedimentoPeticionamentoControlado'])
            ->getMock();
        $objRN->method('gerarProcedimentoInternoControlado')->willReturn(['parametrosEmail' => [[], null, $objProcedimentoDTO, [], null], 'idsContatos' => []]);
        $objRN->method('incluirDocumentosNoProcedimentoControlado')->willThrowException($objFalha ?? new InfraException('Falha na etapa.'));

        return $objRN;
    }

    #[DataProvider('textosAcusados')]
    public function testGerarProcedimentoRecusaTextoDoEditorSemAbrirProcesso(string $strNivel, string $strConteudo): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);

        $e = self::capturarInfraException(fn() => (new MdPetProcessoRN())->gerarProcedimento(['docPrincipalConteudoHTML' => $strConteudo]));

        self::assertSame(['A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança. Revise o que está inserindo e tente novamente.'], self::listarValidacoes($e));
        self::assertSame([], $this->objBanco->arrComandos);
        self::assertSame([], $this->objBanco->arrTransacoes);
    }

    /** @return iterable<string, array{string, string}> */
    public static function textosAcusados(): iterable
    {
        yield 'termo da lista básica no nível B' => ['B', '<p>Registro: document.cookie</p>'];
    }

    /**
     * @param array<string, mixed> $arrParametros
     * @param list<string> $arrMensagens
     */
    #[DataProvider('textosDaPeticaoAcusados')]
    public function testGerarProcedimentoRecusaTextoDaPeticaoSemAbrirProcesso(string $strNivel, array $arrParametros, array $arrMensagens): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $this->responderFormularioComCampoDeTexto();
        self::registrarUploadExterno('tmp-arquivo');

        $e = self::capturarInfraException(fn() => (new MdPetProcessoRN())->gerarProcedimento($arrParametros));

        self::assertSame($arrMensagens, self::listarValidacoes($e));
        self::assertSame([], $this->objBanco->arrComandos);
        self::assertSame([], $this->objBanco->arrTransacoes);
    }

    /** @return iterable<string, array{string, array<string, mixed>, list<string>}> */
    public static function textosDaPeticaoAcusados(): iterable
    {
        yield 'especificação acusada' => ['B', ['txtEspecificacaoDocPrincipal' => 'Registro: document.cookie'], ['A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Especificação. Revise o que está inserindo e tente novamente.']];
        yield 'nome do arquivo acusado' => ['B', ['hdnDocEssencial' => self::montarTabela('Registro document.cookie.pdf', 'Contrato social')], [self::PREFIXO_CAMPO . 'Nome de arquivo enviado' . self::SUFIXO_CAMPO]];
        yield 'complemento do tipo de documento acusado' => ['B', ['hdnDocComplementar' => self::montarTabela('Contrato.pdf', 'Registro: innerHTML')], ['A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Complemento do Tipo de Documento. Revise o que está inserindo e tente novamente.']];
        yield 'campo do formulário acusado' => ['A', ['docPrincipalConteudoHTML' => ['txtAtributo' . self::ID_ATRIBUTO => '<script>alert(1)</script>']], [self::PREFIXO_CAMPO . '"' . self::ROTULO_ATRIBUTO . '"' . self::SUFIXO_CAMPO]];
    }

    /**
     * RT-PET-042: o Peticionamento de Processo Novo recusa, antes de abrir o processo, o arquivo que a sessão externa não
     * enviou. O arquivo da própria sessão segue para a conferência XSS, que recusa o nome acusado.
     *
     * @param array{da_sessao: bool} $preparar
     * @param array{validacoes: list<string>} $resultadoEsperado
     */
    #[DataProvider('arquivosDoProcessoNovoPorSessao')]
    public function testGerarProcedimentoRecusaArquivoQueASessaoExternaNaoEnviouSemAbrirProcesso(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');
        $this->responderFormularioComCampoDeTexto();
        if ($preparar['da_sessao']) {
            self::registrarUploadExterno('tmp-arquivo');
        }
        $arrParametros = ['hdnDocEssencial' => self::montarTabela('Registro document.cookie.pdf', 'Contrato social')];

        // Act
        $objValidacao = self::capturarInfraException(fn() => (new MdPetProcessoRN())->gerarProcedimento($arrParametros));

        // Assert
        self::assertSame($resultadoEsperado['validacoes'], self::listarValidacoes($objValidacao));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{preparar: array{da_sessao: bool}, resultadoEsperado: array{validacoes: list<string>}}> */
    public static function arquivosDoProcessoNovoPorSessao(): iterable
    {
        yield 'arquivo enviado por outra sessao' => [
            'preparar' => ['da_sessao' => false],
            'resultadoEsperado' => ['validacoes' => [PeticionamentoIntegracao::MSG_ARQUIVO_INDISPONIVEL]],
        ];
        yield 'arquivo enviado pela propria sessao' => [
            'preparar' => ['da_sessao' => true],
            'resultadoEsperado' => ['validacoes' => [self::PREFIXO_CAMPO . 'Nome de arquivo enviado' . self::SUFIXO_CAMPO]],
        ];
    }

    /** @param array<string, mixed> $arrParametros */
    /**
     * RT-PET-020 e RT-PET-021: a falha depois da etapa 1 registra onde parou, o fim do desfazimento e o aviso ao
     * administrador do SEI.
     *
     * @param array{processo: int} $preparar
     * @param array{rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('rastrosDoDesfazimentoConcluido')]
    public function testFalhaDepoisDaPrimeiraEtapaRegistraODesfazimentoConcluido(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objRN = $this->montarRNComFalhaNaSegundaEtapa($preparar['processo']);
        $objRN->method('reverterProcedimentoPeticionamentoControlado')->willReturn(true);

        // Act
        self::capturarInfraException(fn() => $objRN->gerarProcedimento([]));

        // Assert
        self::assertSame($resultadoEsperado['rastro'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{processo: int}, resultadoEsperado: array{rastro: list<string>}}> */
    public static function rastrosDoDesfazimentoConcluido(): iterable
    {
        yield 'desfazimento até o fim' => [
            'preparar' => ['processo' => 18513324],
            'resultadoEsperado' => ['rastro' => [
                'Peticionamento de Processo Novo, etapa 1 de 3 (abertura do processo): iniciada.',
                'Peticionamento de Processo Novo, etapa 1 de 3 (abertura do processo): concluída. Criado o processo 53500.000001/2026-01 (id 18513324).',
                'Peticionamento de Processo Novo, etapa 2 de 3 (inclusão dos documentos): iniciada no processo 53500.000001/2026-01 (id 18513324).',
                'Peticionamento de Processo Novo: a etapa em andamento falhou no processo 53500.000001/2026-01 (id 18513324). Motivo informado ao usuário: ' . self::MSG_NAO_CONCLUIDO . ' Local técnico: InfraException em <local>.',
                'Peticionamento de Processo Novo: rollback iniciado para apagar o processo 53500.000001/2026-01 (id 18513324) e tudo o que as etapas gravaram nele.',
                'Peticionamento de Processo Novo: rollback concluído com sucesso. O processo 53500.000001/2026-01 (id 18513324) e tudo o que a tentativa gravou foram apagados.',
                'Aviso enviado por e-mail ao administrador do SEI: rollback acionado.',
            ]],
        ];
    }

    /**
     * RT-PET-020 e RT-PET-021: a falha no desfazimento também fica no rastro, com o local do erro e o aviso ao
     * administrador do SEI.
     *
     * @param array{processo: int} $preparar
     * @param array{rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('rastrosDaFalhaAoDesfazer')]
    public function testFalhaAoDesfazerFicaNoRastro(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objRN = $this->montarRNComFalhaNaSegundaEtapa($preparar['processo']);
        $objRN->method('reverterProcedimentoPeticionamentoControlado')->willThrowException(new InfraException('Falha ao desfazer.'));

        // Act
        self::capturarInfraException(fn() => $objRN->gerarProcedimento([]));

        // Assert
        self::assertSame($resultadoEsperado['rastro'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{processo: int}, resultadoEsperado: array{rastro: list<string>}}> */
    public static function rastrosDaFalhaAoDesfazer(): iterable
    {
        yield 'núcleo recusa o desfazimento' => [
            'preparar' => ['processo' => 18513324],
            'resultadoEsperado' => ['rastro' => [
                'Peticionamento de Processo Novo, etapa 1 de 3 (abertura do processo): iniciada.',
                'Peticionamento de Processo Novo, etapa 1 de 3 (abertura do processo): concluída. Criado o processo 53500.000001/2026-01 (id 18513324).',
                'Peticionamento de Processo Novo, etapa 2 de 3 (inclusão dos documentos): iniciada no processo 53500.000001/2026-01 (id 18513324).',
                'Peticionamento de Processo Novo: a etapa em andamento falhou no processo 53500.000001/2026-01 (id 18513324). Motivo informado ao usuário: ' . self::MSG_NAO_CONCLUIDO . ' Local técnico: InfraException em <local>.',
                'Peticionamento de Processo Novo: rollback iniciado para apagar o processo 53500.000001/2026-01 (id 18513324) e tudo o que as etapas gravaram nele.',
                'Peticionamento de Processo Novo: o rollback falhou no processo 53500.000001/2026-01 (id 18513324), e o banco manteve tudo como estava antes dele. O processo precisa de correção manual. Local técnico: InfraException em <local>.',
                'Aviso enviado por e-mail ao administrador do SEI: rollback falhou.',
            ]],
        ];
    }

    /**
     * RT-PET-019: com o desfazimento terminado, a falha técnica diz que nenhum processo foi criado, e a validação e a
     * recusa XSS da etapa mantêm a mensagem própria, que diz o que corrigir.
     *
     * @param array{criar_falha: Closure(): Throwable, processo_excluido: bool} $preparar
     * @param array{mensagens: list<string>} $resultadoEsperado
     */
    #[DataProvider('falhasDesfeitas')]
    public function testFalhaDesfeitaMostraOResultadoAoUsuario(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objRN = $this->montarRNComFalhaNaSegundaEtapa(18513324, $preparar['criar_falha']());
        $objRN->method('reverterProcedimentoPeticionamentoControlado')->willReturn($preparar['processo_excluido']);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->gerarProcedimento([]));

        // Assert
        self::assertSame($resultadoEsperado['mensagens'], self::listarValidacoes($objValidacao));
    }

    /** @return iterable<string, array{preparar: array{criar_falha: Closure(): Throwable, processo_excluido: bool}, resultadoEsperado: array{mensagens: list<string>}}> */
    public static function falhasDesfeitas(): iterable
    {
        $fnCriarFalhaTecnica = static fn(): Throwable => new InfraException('Atributo [IdDocumento] não recebeu valor.');
        yield 'falha técnica com o processo excluído' => [
            'preparar' => ['criar_falha' => $fnCriarFalhaTecnica, 'processo_excluido' => true],
            'resultadoEsperado' => ['mensagens' => [self::MSG_NAO_CONCLUIDO]],
        ];
        yield 'falha técnica sem processo para excluir' => [
            'preparar' => ['criar_falha' => $fnCriarFalhaTecnica, 'processo_excluido' => false],
            'resultadoEsperado' => ['mensagens' => [self::MSG_NAO_CONCLUIDO]],
        ];
        yield 'validação da etapa' => [
            'preparar' => [
                'criar_falha' => static function (): Throwable {
                    $objValidacao = new InfraException();
                    $objValidacao->adicionarValidacao('Informe o tipo de documento.');
                    return $objValidacao;
                },
                'processo_excluido' => true,
            ],
            'resultadoEsperado' => ['mensagens' => ['Informe o tipo de documento.']],
        ];
        yield 'recusa XSS do core' => [
            'preparar' => ['criar_falha' => static fn(): Throwable => new InfraException(SeiINT::$MSG_ERRO_XSS . ' (documento 123).'), 'processo_excluido' => true],
            'resultadoEsperado' => ['mensagens' => ['O documento possui conteúdo não permitido por restrição de segurança. Revise o conteúdo e tente novamente.']],
        ];
    }

    /**
     * RT-PET-019: com o desfazimento recusado, a mensagem pede o contato com a gestão do SEI e informa o processo, e a
     * exceção original fica anexada para o log.
     *
     * @param array{processo: int} $preparar
     * @param array{mensagens: list<string>} $resultadoEsperado
     */
    #[DataProvider('falhasAoDesfazer')]
    public function testFalhaAoDesfazerPedeContatoComONumeroDoProcesso(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objRN = $this->montarRNComFalhaNaSegundaEtapa($preparar['processo']);
        $objRN->method('reverterProcedimentoPeticionamentoControlado')->willThrowException(new InfraException('Falha ao desfazer.'));

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->gerarProcedimento([]));

        // Assert
        self::assertSame($resultadoEsperado['mensagens'], self::listarValidacoes($objValidacao));
        self::assertNotNull($objValidacao->getObjException());
    }

    /** @return iterable<string, array{preparar: array{processo: int}, resultadoEsperado: array{mensagens: list<string>}}> */
    public static function falhasAoDesfazer(): iterable
    {
        yield 'núcleo recusa o desfazimento' => [
            'preparar' => ['processo' => 18513324],
            'resultadoEsperado' => ['mensagens' => [self::MSG_NAO_DESFEITO]],
        ];
    }

    /**
     * RT-PET-019: a falha técnica na etapa 1 também diz que nenhum processo foi criado; sem nada gravado, não há
     * desfazimento nem aviso ao administrador do SEI.
     *
     * @param array{falha: string} $preparar
     * @param array{mensagens: list<string>, rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('falhasNaPrimeiraEtapa')]
    public function testFalhaNaPrimeiraEtapaDizQueNenhumProcessoFoiCriado(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->desligarFeeds();
        $objRN = $this->getMockBuilder(MdPetProcessoRN::class)->onlyMethods(['gerarProcedimentoInternoControlado'])->getMock();
        $objRN->method('gerarProcedimentoInternoControlado')->willThrowException(new InfraException($preparar['falha']));

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->gerarProcedimento([]));

        // Assert
        self::assertSame($resultadoEsperado['mensagens'], self::listarValidacoes($objValidacao));
        self::assertSame($resultadoEsperado['rastro'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{falha: string}, resultadoEsperado: array{mensagens: list<string>, rastro: list<string>}}> */
    public static function falhasNaPrimeiraEtapa(): iterable
    {
        yield 'falha técnica' => [
            'preparar' => ['falha' => 'Falha ao gerar o processo.'],
            'resultadoEsperado' => [
                'mensagens' => [self::MSG_NAO_CONCLUIDO],
                'rastro' => [
                    'Peticionamento de Processo Novo, etapa 1 de 3 (abertura do processo): iniciada.',
                    'Peticionamento de Processo Novo, etapa 1 de 3 (abertura do processo): falhou, e o banco desfez tudo o que ela tinha gravado. Motivo informado ao usuário: ' . self::MSG_NAO_CONCLUIDO . ' Local técnico: InfraException em <local>.',
                ],
            ],
        ];
    }

    #[DataProvider('textosDaPeticaoAceitos')]
    public function testConferenciaAceitaTextoDaPeticaoQueOFiltroNaoAcusa(string $strNivel, array $arrParametros): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $this->responderFormularioComCampoDeTexto();

        (new MdPetProcessoRN())->validarXssPeticionamento($arrParametros, $this->strDiretorio);

        // Chegar aqui sem exceção é o resultado esperado
        $this->addToAssertionCount(1);
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function textosDaPeticaoAceitos(): iterable
    {
        yield 'especificação com & e sinais de comparação no nível A' => ['A', ['txtEspecificacaoDocPrincipal' => 'A & B Ltda, 5 < 6 e 7 > 3']];
        yield 'nome e complemento com termo da lista no nível A' => ['A', ['hdnDocEssencial' => self::montarTabela('Registro document.cookie.pdf', 'Registro: innerHTML')]];
        yield 'campo do formulário com texto comum no nível B' => ['B', ['docPrincipalConteudoHTML' => ['txtAtributo' . self::ID_ATRIBUTO => 'A & B Ltda']]];
        yield 'tag script na especificação no nível N' => ['N', ['txtEspecificacaoDocPrincipal' => '<script>alert(1)</script>']];
    }

    #[DataProvider('camposFormularioAcusados')]
    public function testValidarCamposFormularioRecusaCampoAcusado(string $strNivel, string $strValor): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $this->responderFormularioComCampoDeTexto();

        $e = self::capturarInfraException(fn() => (new MdPetProcessoRN())->validarCamposFormulario(['txtAtributo' . self::ID_ATRIBUTO => $strValor]));

        self::assertSame([self::PREFIXO_CAMPO . '"' . self::ROTULO_ATRIBUTO . '"' . self::SUFIXO_CAMPO], self::listarValidacoes($e));
    }

    /** @return iterable<string, array{string, string}> */
    public static function camposFormularioAcusados(): iterable
    {
        yield 'tag script no nível A' => ['A', '<script>alert(1)</script>'];
        yield 'termo da lista básica no nível B' => ['B', 'Registro: document.cookie'];
    }

    #[DataProvider('camposFormularioAceitos')]
    public function testValidarCamposFormularioAceitaCampoQueOFiltroNaoAcusa(string $strNivel, string $strValor): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $this->responderFormularioComCampoDeTexto();

        (new MdPetProcessoRN())->validarCamposFormulario(['txtAtributo' . self::ID_ATRIBUTO => $strValor]);

        // Chegar aqui sem exceção é o resultado esperado
        $this->addToAssertionCount(1);
    }

    /** @return iterable<string, array{string, string}> */
    public static function camposFormularioAceitos(): iterable
    {
        yield 'texto com & e sinais de comparação no nível A' => ['A', 'A & B Ltda, 5 < 6 e 7 > 3'];
        yield 'termo da lista básica no nível A' => ['A', 'Registro: document.cookie'];
        yield 'tag script no nível N' => ['N', '<script>alert(1)</script>'];
    }

    /**
     * Tipo de formulário com um único campo, de texto simples e opcional. As consultas de atributo do core são
     * respondidas pelo trecho do filtro: sem campo de opções ou sinalizador, o campo pelo id e os rótulos pelo tipo.
     */
    private function responderFormularioComCampoDeTexto(): void
    {
        $arrCampo = ['idatributo' => self::ID_ATRIBUTO, 'nome' => 'observacao', 'rotulo' => self::ROTULO_ATRIBUTO, 'sinobrigatorio' => 'N', 'statipo' => AtributoRN::$TA_TEXTO_SIMPLES, 'tamanho' => 250, 'ordem' => 1];
        $this->objBanco->responder('/ FROM atributo .*sta_tipo IN/s', []);
        $this->objBanco->responder('/ FROM atributo .*id_atributo\s*=/s', [$arrCampo]);
        $this->objBanco->responder('/ FROM atributo /', [$arrCampo]);
    }

    /**
     * Grade de arquivos do Processo Novo com um arquivo, como a tela monta: nome na coluna 0, arquivo temporário na 8
     * e complemento na 10, separados pelo separador de colunas do infraTabelaDinamica.
     */
    private static function montarTabela(string $strNome, string $strComplemento): string
    {
        return implode("\xB1", [$strNome, '03/11/2026 10:00:00', '1 Kb', '', '', '', '', '', 'tmp-arquivo', '', $strComplemento]);
    }
    /**
     * RT-PET-023: o arquivo acima do limite do SEI é recusado antes de abrir o processo, sem comando de gravação no banco
     * (ADR-PET-010).
     *
     * @param array<string, string> $arrParametros
     * @param list<string> $arrMensagens
     */
    #[DataProvider('peticoesComArquivoAcimaDoLimiteDoSei')]
    public function testConferenciaRecusaArquivoAcimaDoLimiteDoSeiSemGravar(array $arrParametros, array $arrMensagens): void
    {
        // Arrange
        file_put_contents($this->strDiretorio . '/tmp-arquivo', str_repeat('0', 1572864));
        $this->objBanco->responderAntes('/FROM\s+infra_parametro\b/', [['valor' => '200']]);
        $this->objBanco->responder('/FROM\s+arquivo_extensao\b/', [['tamanhomaximo' => 1]]);

        // Act
        $objValidacao = self::capturarInfraException(fn() => (new MdPetProcessoRN())->validarXssPeticionamento($arrParametros, $this->strDiretorio));

        // Assert
        self::assertSame($arrMensagens, self::listarValidacoes($objValidacao));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{array<string, string>, list<string>}> */
    public static function peticoesComArquivoAcimaDoLimiteDoSei(): iterable
    {
        yield 'documento essencial acima do limite do PDF' => [
            ['hdnDocEssencial' => self::montarTabela('Contrato.pdf', 'Contrato social')],
            ['O arquivo "Contrato.pdf" tem 1,50 MB. O tamanho máximo permitido para arquivos PDF é 1 MB.'],
        ];
    }

    /**
     * RF-PET-037: no tipo de processo em que o usuário externo indica os interessados, a lista vazia é recusada na
     * etapa 1 com a mesma mensagem da tela, antes de consultar os interessados e de abrir o processo. A lista
     * preenchida segue para a consulta de cada interessado, e o tipo que usa o próprio usuário externo como
     * interessado não depende da lista.
     *
     * @param array{indicacao_de_interessado: string, parametros: array<string, string>} $preparar
     * @param array{validacoes: list<string>, contatos_consultados: list<string>} $resultadoEsperado
     */
    #[DataProvider('listasDeInteressados')]
    public function testAberturaDoProcessoExigeInteressadoQuandoOTipoPedeIndicacao(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->programarAberturaDoProcesso($preparar['indicacao_de_interessado']);
        $objTipo = new MdPetTipoProcessoDTO();
        $objTipo->setNumIdTipoProcessoPeticionamento(10);
        $objTipo->setNumIdSerie(110);
        $objTipo->setStrSinDocGerado('N');
        $objTipo->setStrSinDocFormulario('N');
        $preparar['parametros'][MdPetDocPrincipalINT::PARAMETRO] = MdPetDocPrincipalINT::iniciar($objTipo);

        // Act
        $objFalha = self::capturarInfraException(fn() => (new MdPetProcessoRN())->gerarProcedimentoInterno($preparar['parametros']));

        // Assert
        self::assertSame($resultadoEsperado['validacoes'], self::listarValidacoes($objFalha));
        self::assertSame($resultadoEsperado['contatos_consultados'], $this->listarContatosConsultados());
    }

    /** @return iterable<string, array{preparar: array{indicacao_de_interessado: string, parametros: array<string, string>}, resultadoEsperado: array{validacoes: list<string>, contatos_consultados: list<string>}}> */
    public static function listasDeInteressados(): iterable
    {
        $arrRecusa = ['Informe o(s) Interessado(s).'];
        yield 'lista vazia no tipo com indicação de interessado' => [
            'preparar' => ['indicacao_de_interessado' => 'N', 'parametros' => ['id_tipo_procedimento' => '10', 'hdnListaInteressados' => '']],
            'resultadoEsperado' => ['validacoes' => $arrRecusa, 'contatos_consultados' => ['900']],
        ];
        yield 'lista ausente no tipo com indicação de interessado' => [
            'preparar' => ['indicacao_de_interessado' => 'N', 'parametros' => ['id_tipo_procedimento' => '10']],
            'resultadoEsperado' => ['validacoes' => $arrRecusa, 'contatos_consultados' => ['900']],
        ];
        yield 'lista só com espaços no tipo com indicação de interessado' => [
            'preparar' => ['indicacao_de_interessado' => 'N', 'parametros' => ['id_tipo_procedimento' => '10', 'hdnListaInteressados' => '  ']],
            'resultadoEsperado' => ['validacoes' => $arrRecusa, 'contatos_consultados' => ['900']],
        ];
        yield 'um interessado indicado' => [
            'preparar' => ['indicacao_de_interessado' => 'N', 'parametros' => ['id_tipo_procedimento' => '10', 'hdnListaInteressados' => '7']],
            'resultadoEsperado' => ['validacoes' => [], 'contatos_consultados' => ['900', '7']],
        ];
        yield 'vários interessados indicados' => [
            'preparar' => ['indicacao_de_interessado' => 'N', 'parametros' => ['id_tipo_procedimento' => '10', 'hdnListaInteressados' => '7,8']],
            'resultadoEsperado' => ['validacoes' => [], 'contatos_consultados' => ['900', '7', '8']],
        ];
        yield 'tipo com o próprio usuário externo como interessado e sem lista' => [
            'preparar' => ['indicacao_de_interessado' => 'S', 'parametros' => ['id_tipo_procedimento' => '10', 'hdnListaInteressados' => '']],
            'resultadoEsperado' => ['validacoes' => [], 'contatos_consultados' => ['900', '900']],
        ];
    }

    #[DataProvider('origensInvalidasDoDocumentoPrincipal')]
    public function testRecusaDocumentoPrincipalDeOutraTentativaAntesDeAbrirProcesso(string $strOrigem): void
    {
        $this->programarAberturaDoProcesso('S', 'S');
        $objTipo = new MdPetTipoProcessoDTO();
        $objTipo->setNumIdTipoProcessoPeticionamento(10);
        $objTipo->setNumIdSerie($strOrigem === 'serie' ? 111 : 110);
        $objTipo->setStrSinDocGerado('S');
        $objTipo->setStrSinDocFormulario('N');
        $strTentativa = MdPetDocPrincipalINT::iniciar($objTipo);
        MdPetDocPrincipalINT::salvar($strTentativa, '<p>Texto salvo</p>');
        if ($strOrigem === 'tentativa') {
            MdPetDocPrincipalINT::iniciar($objTipo);
        }
        $arrParametros = [
            'id_tipo_procedimento' => '10',
            MdPetDocPrincipalINT::PARAMETRO => $strTentativa,
            'docPrincipalConteudoHTML' => $strOrigem === 'conteudo' ? '<p>Outro texto</p>' : '<p>Texto salvo</p>',
        ];

        $objFalha = self::capturarInfraException(fn() => (new MdPetProcessoRN())->gerarProcedimentoInterno($arrParametros));

        self::assertSame([MdPetDocPrincipalINT::MSG_TENTATIVA_INVALIDA], self::listarValidacoes($objFalha));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    public static function origensInvalidasDoDocumentoPrincipal(): iterable
    {
        yield 'tentativa substituida' => ['tentativa'];
        yield 'serie diferente' => ['serie'];
        yield 'conteudo diferente' => ['conteudo'];
    }

    /**
     * Banco da etapa 1 do Processo Novo: usuário externo 500 com o contato 900, tipo de processo 10 com uma unidade e
     * a indicação de interessado informada. A sessão dos testes não simula o login do usuário externo, então a etapa
     * termina com falha logo depois de consultar os interessados, sem chegar à abertura do processo.
     */
    private function programarAberturaDoProcesso(string $strIndicacaoDeInteressado, string $strDocGerado = 'N'): void
    {
        $this->objSessaoExterna->setAtributo('ID_USUARIO_EXTERNO', 500);
        $this->objBanco->responder('/ FROM usuario /', [['idusuario' => 500, 'idcontato' => 900, 'nomecontato' => 'Usuário Externo']]);
        $this->objBanco->responder('/ FROM contato /', [['idcontato' => 900, 'sigla' => 'externo', 'nome' => 'Usuário Externo']]);
        $this->objBanco->responder('/ FROM md_pet_tipo_processo /', [['idtipoprocessopeticionamento' => 10, 'nomeprocesso' => 'Tipo de teste', 'idserie' => 110, 'sindocgerado' => $strDocGerado, 'sindocformulario' => 'N', 'siniipropriousuarioexterno' => $strIndicacaoDeInteressado, 'idprocedimento' => 20]]);
        $this->objBanco->responder('/ FROM md_pet_rel_tp_processo_unid /', [['idunidade' => 110000001]]);
        $this->objBanco->responder('/ FROM unidade /', [['idunidade' => 110000001]]);
    }

    /**
     * Id de cada contato consultado pela tabela contato, na ordem: o do usuário externo e depois o de cada interessado.
     *
     * @return list<string>
     */
    private function listarContatosConsultados(): array
    {
        $arrIds = [];
        foreach ($this->objBanco->arrConsultas as $arrConsulta) {
            if (!preg_match('/ FROM contato /', $arrConsulta['sql'])) {
                continue;
            }
            $arrIds[] = (string) $arrConsulta['bind'][0][1];
        }
        return $arrIds;
    }

}
