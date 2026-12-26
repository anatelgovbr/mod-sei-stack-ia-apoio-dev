<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;

require_once '/opt/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetVinculoUsuExtRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetTamanhoArquivoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetReciboDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetReciboBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetReciboRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetRelReciboDocumentoAnexoDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetRelReciboDocumentoAnexoBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetRelReciboDocumentoAnexoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetVincDocumentoDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetVincDocumentoBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetVincDocumentoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetVincRepresentantRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetVinculoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetRegrasGeraisRN.php';
require_once '/opt/sei/web/modulos/peticionamento/int/MdPetExcecaoINT.php';
require_once '/opt/sei/web/modulos/peticionamento/int/MdPetRastreioINT.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetAvisoRollbackRN.php';

/**
 * Conferência XSS dos arquivos da Vinculação de Responsável Legal antes da primeira etapa (ADR-PET-002), a partir da
 * tabela de documentos do formulário, e falhas nas etapas da Vinculação e da Alteração de Responsável Legal: e-mail
 * fora do desfazimento, ordem e transação única do desfazimento, mensagem ao usuário e log. As etapas são simuladas; o banco e a sessão são test doubles; o
 * nível XSS é o padrão A.
 */
#[CoversClass(MdPetVinculoUsuExtRN::class)]
final class MdPetVinculoUsuExtRNTest extends BaseTest
{
    use UploadExternoHelper;

    private const HTML_COMUM = '<!DOCTYPE html><html><head><title>Teste</title></head><body><p>Contrato social.</p></body></html>';
    private const HTML_COM_FORM = '<!DOCTYPE html><html><head><title>Teste</title></head><body><form><p>Trecho</p></form></body></html>';
    private const ETAPAS_VINCULACAO = [
        'publico' => 'gerarProcedimentoVinculo',
        'preparar' => 'prepararGeracaoProcedimentoVinculoControlado',
        'incluir' => 'incluirDocumentosGeracaoProcedimentoVinculoControlado',
        'finalizar' => 'finalizarGeracaoProcedimentoVinculoControlado',
    ];
    private const ETAPAS_ALTERACAO = [
        'publico' => 'gerarProcedimentoVinculoAlteracaoResponsavelLegal',
        'preparar' => 'prepararGeracaoProcedimentoAlteracaoResponsavelLegalControlado',
        'incluir' => 'incluirDocumentosGeracaoProcedimentoAlteracaoResponsavelLegalControlado',
        'finalizar' => 'finalizarGeracaoProcedimentoAlteracaoResponsavelLegalControlado',
    ];

    private const MSG_VINCULACAO_NAO_CONCLUIDA = 'Não foi possível concluir a Vinculação de Responsável Legal, e nenhum processo foi criado. Tente novamente. Se o erro continuar, entre em contato com a gestão do SEI deste órgão.';
    private const MSG_ALTERACAO_NAO_CONCLUIDA = 'Não foi possível concluir a alteração do Responsável Legal, e nada foi alterado. Tente novamente. Se o erro continuar, entre em contato com a gestão do SEI deste órgão.';
    private const MSG_VINCULACAO_NAO_DESFEITA = 'Não foi possível concluir a Vinculação de Responsável Legal. Não tente novamente. Entre em contato com a gestão do SEI deste órgão e informe o processo 53500.000001/2026-01.';
    private const MSG_ALTERACAO_NAO_DESFEITA = 'Não foi possível concluir a alteração do Responsável Legal. Não tente novamente. Entre em contato com a gestão do SEI deste órgão e informe o processo 53500.000001/2026-01.';

    private string $strDiretorio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->responderParametrosDeEmail();
        // O construtor da PaginaSEI exige configuração de sessão que os testes não têm; a tabela dinâmica só lê a string
        self::definirEstatico(PaginaSEI::class, 'instance', (new ReflectionClass(PaginaSEI::class))->newInstanceWithoutConstructor());
        // O construtor do FeedSEIProtocolos lê o grupo Solr, que a configuração dos testes não tem; sem feed, nada é indexado
        $objFeeds = (new ReflectionClass(FeedSEIProtocolos::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(FeedSEIProtocolos::class, 'arrObjInfraIFeed'))->setValue($objFeeds, []);
        self::definirEstatico(FeedSEIProtocolos::class, 'instance', $objFeeds);
        $this->strDiretorio = sys_get_temp_dir() . '/md-pet-vinc-xss-' . getmypid();
        if (!is_dir($this->strDiretorio)) {
            mkdir($this->strDiretorio);
        }
    }

    protected function tearDown(): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', null);
        $_POST = [];
        self::definirEstatico(PaginaSEIExterna::class, 'instance', null);
        self::definirEstatico(PaginaSEI::class, 'instance', null);
        self::definirEstatico(FeedSEIProtocolos::class, 'instance', null);
        foreach (glob($this->strDiretorio . '/*') ?: [] as $strArquivo) {
            unlink($strArquivo);
        }
        rmdir($this->strDiretorio);
        parent::tearDown();
    }

    /**
     * @param list<array{string, string, string}> $arrLinhas [nome temporário, nome exibido, conteúdo]
     * @param list<string> $arrMensagens
     */
    #[DataProvider('complementosVinculoAcusados')]
    public function testVinculoRecusaComplementoAntesDoConteudo(string $strNivel, string $strComplemento): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $arrColunas = array_fill(0, 14, '');
        $arrColunas[2] = $strComplemento;
        $arrColunas[7] = 'tmp-ato';
        $arrColunas[9] = 'ato.html';
        file_put_contents($this->strDiretorio . '/tmp-ato', self::HTML_COM_FORM);
        $arrDados = ['hdnTbDocumento' => implode(chr(0xB1), $arrColunas)];

        $e = self::capturarInfraException(fn() => (new MdPetVinculoUsuExtRN())->validarXssDocumentosVinculo($arrDados, $this->strDiretorio));

        self::assertSame(['A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Complemento do Tipo de Documento. Revise o que está inserindo e tente novamente.'], self::listarValidacoes($e));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    public static function complementosVinculoAcusados(): iterable
    {
        yield 'termo bloqueado no nível B' => ['B', 'texto com setRequestHeader problema'];
        yield 'script bloqueado no nível A' => ['A', '<script>alert(1)</script>'];
    }

    #[DataProvider('dadosPessoaJuridicaAcusados')]
    public function testDadosPessoaJuridicaRecusadosAntesDeConsultarOuGravar(string $strNivel, string $strValor): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        self::definirEstatico(PaginaSEIExterna::class, 'instance', (new ReflectionClass(PaginaSEIExterna::class))->newInstanceWithoutConstructor());
        $arrDados = ['hdnInformacaoPj' => implode(chr(0xB1), ['texto sem problema', $strValor, '123']), 'txtNumeroCnpj' => '12345678000190'];
        $_POST = $arrDados;

        $e = self::capturarInfraException(fn() => (new MdPetVinculoUsuExtRN())->salvarDadosContatoCnpj($arrDados));

        self::assertSame(['A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança. Revise o que está inserindo e tente novamente.'], self::listarValidacoes($e));
        self::assertSame([], $this->objBanco->arrConsultas);
        self::assertSame([], $this->objBanco->arrComandos);
    }

    public static function dadosPessoaJuridicaAcusados(): iterable
    {
        yield 'termo bloqueado no nível B' => ['B', 'texto com setRequestHeader problema'];
        yield 'script bloqueado no nível A' => ['A', '<script>alert(1)</script>'];
    }

    #[DataProvider('dadosPessoaJuridicaAceitos')]
    public function testDadosPessoaJuridicaPermitidosSeguemParaConsulta(string $strNivel, string $strValor): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        self::definirEstatico(PaginaSEIExterna::class, 'instance', (new ReflectionClass(PaginaSEIExterna::class))->newInstanceWithoutConstructor());
        $objFalha = new InfraException('Falha simulada de consulta.');
        $this->objBanco->falharCom($objFalha);
        $arrDados = ['hdnInformacaoPj' => implode(chr(0xB1), ['texto sem problema', $strValor, '123']), 'txtNumeroCnpj' => '12345678000190'];
        $_POST = $arrDados;

        $e = self::capturarInfraException(fn() => (new MdPetVinculoUsuExtRN())->salvarDadosContatoCnpj($arrDados));

        self::assertSame([], self::listarValidacoes($e));
        self::assertStringContainsString($objFalha->getMessage(), $e->__toString());
        self::assertSame([], $this->objBanco->arrComandos);
    }

    public static function dadosPessoaJuridicaAceitos(): iterable
    {
        yield 'texto comum no nível B' => ['B', 'texto sem problema'];
        yield 'termo permitido no nível N' => ['N', 'texto com setRequestHeader problema'];
    }

    #[DataProvider('complementosVinculoAcusados')]
    public function testContatoNaoGravaAntesDeValidarComplementoDoDocumento(string $strNivel, string $strComplemento): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        self::definirEstatico(PaginaSEIExterna::class, 'instance', (new ReflectionClass(PaginaSEIExterna::class))->newInstanceWithoutConstructor());
        $arrColunas = array_fill(0, 14, '');
        $arrColunas[2] = $strComplemento;
        $arrColunas[7] = 'tmp-ainda-inexistente';
        $arrColunas[9] = 'arquivo.html';
        $arrDados = [
            'hdnInformacaoPj' => implode(chr(0xB1), ['texto sem problema', 'outro texto']),
            'hdnTbDocumento' => implode(chr(0xB1), $arrColunas),
            'txtNumeroCnpj' => '12345678000190',
        ];
        $_POST = $arrDados;

        $e = self::capturarInfraException(fn() => (new MdPetVinculoUsuExtRN())->salvarDadosContatoCnpj($arrDados));

        self::assertSame(['A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Complemento do Tipo de Documento. Revise o que está inserindo e tente novamente.'], self::listarValidacoes($e));
        self::assertSame([], $this->objBanco->arrConsultas);
        self::assertSame([], $this->objBanco->arrComandos);
    }

    #[DataProvider('tabelasRecusadas')]
    public function testConferenciaRecusaArquivoDaTabelaDeDocumentos(array $arrLinhas, array $arrMensagens): void
    {
        $arrDados = ['hdnTbDocumento' => $this->montarTabelaDocumentos($arrLinhas)];

        $e = self::capturarInfraException(fn() => (new MdPetVinculoUsuExtRN())->validarXssDocumentosVinculo($arrDados, $this->strDiretorio));

        self::assertSame($arrMensagens, self::listarValidacoes($e));
    }

    /** @return iterable<string, array{list<array{string, string, string}>, list<string>}> */
    public static function tabelasRecusadas(): iterable
    {
        yield 'ato constitutivo com tag form' => [
            [['tmp-ato', 'Contrato social.html', self::HTML_COM_FORM], ['tmp-rg', 'Documento de identidade.html', self::HTML_COMUM]],
            ["A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no arquivo 'Contrato social.html'. Revise o que está inserindo e tente novamente."],
        ];
    }

    /**
     * RT-PET-026: o arquivo apagado da área temporária antes da conclusão é recusado sem consulta nem gravação no banco.
     *
     * @param array{linhas: list<array{string, string, string}>, arquivo_apagado: string} $preparar
     * @param array{validacoes: list<string>} $resultadoEsperado
     */
    #[DataProvider('tabelasComArquivoApagadoDaAreaTemporaria')]
    public function testConferenciaRecusaArquivoApagadoDaAreaTemporaria(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrDados = ['hdnTbDocumento' => $this->montarTabelaDocumentos($preparar['linhas'])];
        unlink($this->strDiretorio . '/' . $preparar['arquivo_apagado']);

        // Act
        $objValidacao = self::capturarInfraException(fn() => (new MdPetVinculoUsuExtRN())->validarXssDocumentosVinculo($arrDados, $this->strDiretorio));

        // Assert
        self::assertSame($resultadoEsperado['validacoes'], self::listarValidacoes($objValidacao));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{array{linhas: list<array{string, string, string}>, arquivo_apagado: string}, array{validacoes: list<string>}}> */
    public static function tabelasComArquivoApagadoDaAreaTemporaria(): iterable
    {
        yield 'ato constitutivo apagado da área temporária' => [
            ['linhas' => [['tmp-ato', 'Contrato social.pdf', '']], 'arquivo_apagado' => 'tmp-ato'],
            ['validacoes' => ['Entre o carregamento dos arquivos e a conclusão passou-se muito tempo e o arquivo carregado não está mais disponível para concluir o Peticionamento. Feche essa janela e repita o procedimento do início.']],
        ];
    }

    /** @param list<array{string, string, string}> $arrLinhas [nome temporário, nome exibido, conteúdo] */
    #[DataProvider('tabelasAceitas')]
    public function testConferenciaAceitaTabelaSemConteudoAcusado(array $arrLinhas): void
    {
        // Arrange
        $arrDados = ['hdnTbDocumento' => $this->montarTabelaDocumentos($arrLinhas)];
        $this->objBanco->responderAntes('/FROM\s+infra_parametro\b/', [['valor' => '200']]);

        // Act
        (new MdPetVinculoUsuExtRN())->validarXssDocumentosVinculo($arrDados, $this->strDiretorio);

        // Assert: chegar aqui sem exceção é o resultado esperado
        $this->addToAssertionCount(1);
    }

    /** @return iterable<string, array{list<array{string, string, string}>}> */
    public static function tabelasAceitas(): iterable
    {
        yield 'tabela vazia' => [[]];
        yield 'arquivos comuns' => [[['tmp-ato', 'Contrato social.html', self::HTML_COMUM], ['tmp-txt', 'Procuracao.txt', 'Registro: document.cookie']]];
    }

    /**
     * Falha no e-mail depois das três etapas gravadas: a vinculação não é desfeita e o método devolve o recibo. O único
     * comando no banco é o log.
     */
    #[DataProvider('falhasNoEmail')]
    public function testFalhaNoEmailNaoDesfazAVinculacao(string $strErroDoEmail): void
    {
        $objRecibo = self::montarReciboComDocumento();
        $objRN = $this->montarRNComEtapasConcluidas(self::montarDadosCadastro($objRecibo));
        $objRN->method('enviarEmail')->willThrowException(new InfraException($strErroDoEmail));

        $objRetorno = $objRN->gerarProcedimentoVinculo([]);

        self::assertSame($objRecibo, $objRetorno);
        self::assertSame(['infra_log'], $this->listarTabelasDosComandos());
    }

    /** Falha no e-mail vai para o log como informação, com o número do processo e o erro do envio. */
    #[DataProvider('falhasNoEmail')]
    public function testFalhaNoEmailVaiParaOLogComONumeroDoProcesso(string $strErroDoEmail): void
    {
        $objRN = $this->montarRNComEtapasConcluidas(self::montarDadosCadastro(self::montarReciboComDocumento()));
        $objRN->method('enviarEmail')->willThrowException(new InfraException($strErroDoEmail));

        $objRN->gerarProcedimentoVinculo([]);

        $arrLog = $this->lerComandos()[0]['colunas'];
        self::assertSame('I', $arrLog['sta_tipo']);
        self::assertStringStartsWith('Falha no envio de e-mail da vinculação do processo 18513324.', $arrLog['texto_log']);
        self::assertStringContainsString($strErroDoEmail, $arrLog['texto_log']);
    }

    /** Falha no e-mail depois das etapas da Alteração: nada é desfeito e o método devolve o recibo. */
    #[DataProvider('falhasNoEmail')]
    public function testFalhaNoEmailNaoDesfazAAlteracao(string $strErroDoEmail): void
    {
        $objRecibo = self::montarReciboComDocumento();
        $objRN = $this->montarRNComEtapasConcluidas(self::montarDadosCadastro($objRecibo), self::ETAPAS_ALTERACAO);
        $objRN->method('enviarEmail')->willThrowException(new InfraException($strErroDoEmail));

        $objRetorno = $objRN->{self::ETAPAS_ALTERACAO['publico']}([]);

        self::assertSame($objRecibo, $objRetorno);
        self::assertSame(['infra_log'], $this->listarTabelasDosComandos());
    }

    /** @return iterable<string, array{string}> */
    public static function falhasNoEmail(): iterable
    {
        yield 'coluna inexistente na consulta do tipo de processo' => ["Unknown column 'f.nome' in 'field list'"];
    }

    /**
     * Falha na inclusão dos documentos, com o recibo da primeira etapa ainda sem documento: o desfazimento exclui o
     * recibo e devolve o erro da etapa, em vez de parar ao ler o documento que o recibo não tem.
     *
     * @param array<string, string> $arrEtapas
     */
    #[DataProvider('fluxosEmEtapas')]
    public function testFalhaNaInclusaoDosDocumentosExcluiOReciboSemDocumento(array $arrEtapas): void
    {
        $arrDadosCadastro = self::montarDadosCadastro(self::montarReciboDaPrimeiraEtapa());
        $objRN = $this->montarRNComEtapasSimuladas($arrEtapas);
        $objRN->method($arrEtapas['preparar'])->willReturn($arrDadosCadastro);
        $objRN->method($arrEtapas['incluir'])->willThrowException(new InfraException('Falha na etapa.'));

        $e = self::capturarInfraException(fn() => $objRN->{$arrEtapas['publico']}([]));

        self::assertSame('Falha na etapa.', $e->getObjException()->getMessage());
        self::assertSame([['tabela' => 'md_pet_rel_recibo_protoc', 'colunas' => [], 'filtro' => ['id_md_pet_rel_recibo_protoc' => '822865']]], $this->lerComandos());
    }

    /**
     * Falha na última etapa, com o documento do recibo já gerado: o recibo sai antes do documento, porque
     * md_pet_rel_recibo_protoc.id_documento referencia o documento do recibo.
     *
     * @param array<string, string> $arrEtapas
     */
    #[DataProvider('fluxosEmEtapas')]
    public function testFalhaNaUltimaEtapaExcluiOReciboAntesDoDocumento(array $arrEtapas): void
    {
        $objRN = $this->montarRNComFalhaNaUltimaEtapa($arrEtapas);

        self::capturarInfraException(fn() => $objRN->{$arrEtapas['publico']}([]));

        self::assertSame(['md_pet_rel_recibo_protoc', 'documento'], array_slice($this->listarTabelasDosComandos(), 0, 2));
    }

    /**
     * Falha no desfazimento vai para o log como erro, com o número do processo, para a correção manual que a
     * ADR-PET-002 prevê.
     *
     * @param array<string, string> $arrEtapas
     */
    #[DataProvider('fluxosEmEtapasComLog')]
    public function testFalhaAoDesfazerVaiParaOLogComONumeroDoProcesso(array $arrEtapas, string $strInicioDoLog): void
    {
        $objRN = $this->montarRNComFalhaNaUltimaEtapa($arrEtapas);

        self::capturarInfraException(fn() => $objRN->{$arrEtapas['publico']}([]));

        $arrComandos = $this->lerComandos();
        $arrLog = end($arrComandos);
        self::assertSame('infra_log', $arrLog['tabela']);
        self::assertSame('E', $arrLog['colunas']['sta_tipo']);
        self::assertStringStartsWith($strInicioDoLog, $arrLog['colunas']['texto_log']);
        self::assertStringContainsString('Rastreio: pet=' . MdPetRastreioINT::obterUuid(), $arrLog['colunas']['texto_log']);
    }

    /**
     * RT-PET-018: a falha pode cancelar a etapa 2 depois de o recibo apontar para o documento dela. O documento não existe
     * mais, e o desfazimento segue até o fim em vez de quebrar ao tentar excluí-lo.
     *
     * @param array<string, string> $arrEtapas
     */
    #[DataProvider('documentosCanceladosPelaEtapa')]
    public function testDocumentoCanceladoPelaEtapaNaoImpedeODesfazimento(array $arrEtapas, string $strMensagem, string $strPassoDoRollback): void
    {
        // Arrange
        $objRN = $this->montarRNComEtapasSimuladas($arrEtapas);
        $objRN->method($arrEtapas['preparar'])->willReturn(self::montarDadosCadastro(self::montarReciboComDocumento()));
        $objRN->method($arrEtapas['incluir'])->willThrowException(new InfraException('Falha na etapa.'));

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objRN->{$arrEtapas['publico']}([]));

        // Assert
        self::assertSame([$strMensagem], self::listarValidacoes($objValidacao));
        self::assertContains($strPassoDoRollback, $this->listarRastro());
    }

    /** @return iterable<string, array{array<string, string>, string, string}> */
    public static function documentosCanceladosPelaEtapa(): iterable
    {
        $strPasso = ', rollback passo 2: documento 18513330 já tinha sido cancelado pelo banco junto com a etapa que falhou.';

        yield 'vinculação de responsável legal' => [self::ETAPAS_VINCULACAO, self::MSG_VINCULACAO_NAO_CONCLUIDA, 'Vinculação de Responsável Legal' . $strPasso];
        yield 'alteração de responsável legal' => [self::ETAPAS_ALTERACAO, self::MSG_ALTERACAO_NAO_CONCLUIDA, 'Alteração de Responsável Legal' . $strPasso];
    }

    /**
     * RT-PET-020: a conclusão sem falha registra o início e o fim de cada etapa.
     *
     * @param array{etapas: array<string, string>} $preparar
     * @param array{rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('rastrosDaConclusao')]
    public function testConclusaoRegistraOInicioEOFimDeCadaEtapa(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objRN = $this->montarRNComEtapasConcluidas(self::montarDadosCadastro(self::montarReciboComDocumento()), $preparar['etapas']);

        // Act
        $objRN->{$preparar['etapas']['publico']}([]);

        // Assert
        self::assertSame($resultadoEsperado['rastro'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{etapas: array<string, string>}, resultadoEsperado: array{rastro: list<string>}}> */
    public static function rastrosDaConclusao(): iterable
    {
        yield 'vinculação de responsável legal' => [
            'preparar' => ['etapas' => self::ETAPAS_VINCULACAO],
            'resultadoEsperado' => ['rastro' => [
                'Vinculação de Responsável Legal, etapa 1 de 3 (abertura do processo e gravação do vínculo, do responsável legal e do recibo): iniciada.',
                'Vinculação de Responsável Legal, etapa 1 de 3 (abertura do processo e gravação do vínculo, do responsável legal e do recibo): concluída. Criado o processo 18513324.',
                'Vinculação de Responsável Legal, etapa 2 de 3 (formulário, atos constitutivos, procurações, assinatura e recibo): iniciada no processo 18513324.',
                'Vinculação de Responsável Legal, etapa 2 de 3 (formulário, atos constitutivos, procurações, assinatura e recibo): concluída no processo 18513324.',
                'Vinculação de Responsável Legal, etapa 3 de 3 (andamento, acesso externo e envio à unidade): iniciada no processo 18513324.',
                'Vinculação de Responsável Legal, etapa 3 de 3 (andamento, acesso externo e envio à unidade): concluída no processo 18513324.',
            ]],
        ];
        yield 'alteração de responsável legal' => [
            'preparar' => ['etapas' => self::ETAPAS_ALTERACAO],
            'resultadoEsperado' => ['rastro' => [
                'Alteração de Responsável Legal, etapa 1 de 3 (gravação do recibo e do novo responsável legal): iniciada.',
                'Alteração de Responsável Legal, etapa 1 de 3 (gravação do recibo e do novo responsável legal): concluída no processo 18513324.',
                'Alteração de Responsável Legal, etapa 2 de 3 (formulário, atos constitutivos, assinatura e recibo): iniciada no processo 18513324.',
                'Alteração de Responsável Legal, etapa 2 de 3 (formulário, atos constitutivos, assinatura e recibo): concluída no processo 18513324.',
                'Alteração de Responsável Legal, etapa 3 de 3 (procuradores, andamento, acesso externo e envio à unidade): iniciada no processo 18513324.',
                'Alteração de Responsável Legal, etapa 3 de 3 (procuradores, andamento, acesso externo e envio à unidade): concluída no processo 18513324.',
            ]],
        ];
    }

    /**
     * RT-PET-020: a falha na primeira etapa registra o erro, sem desfazimento, porque o banco já cancelou tudo.
     *
     * @param array{etapas: array<string, string>} $preparar
     * @param array{rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('rastrosDaPrimeiraEtapa')]
    public function testFalhaNaPrimeiraEtapaRegistraOErroSemDesfazimento(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objRN = $this->montarRNComEtapasSimuladas($preparar['etapas']);
        $objRN->method($preparar['etapas']['preparar'])->willThrowException(new InfraException('Falha na etapa.'));

        // Act
        self::capturarInfraException(fn() => $objRN->{$preparar['etapas']['publico']}([]));

        // Assert
        self::assertSame($resultadoEsperado['rastro'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{etapas: array<string, string>}, resultadoEsperado: array{rastro: list<string>}}> */
    public static function rastrosDaPrimeiraEtapa(): iterable
    {
        yield 'vinculação de responsável legal' => [
            'preparar' => ['etapas' => self::ETAPAS_VINCULACAO],
            'resultadoEsperado' => ['rastro' => [
                'Vinculação de Responsável Legal, etapa 1 de 3 (abertura do processo e gravação do vínculo, do responsável legal e do recibo): iniciada.',
                'Vinculação de Responsável Legal, etapa 1 de 3 (abertura do processo e gravação do vínculo, do responsável legal e do recibo): falhou, e o banco desfez tudo o que ela tinha gravado. Motivo informado ao usuário: ' . self::MSG_VINCULACAO_NAO_CONCLUIDA . ' Local técnico: InfraException em <local>.',
            ]],
        ];
        yield 'alteração de responsável legal' => [
            'preparar' => ['etapas' => self::ETAPAS_ALTERACAO],
            'resultadoEsperado' => ['rastro' => [
                'Alteração de Responsável Legal, etapa 1 de 3 (gravação do recibo e do novo responsável legal): iniciada.',
                'Alteração de Responsável Legal, etapa 1 de 3 (gravação do recibo e do novo responsável legal): falhou, e o banco desfez tudo o que ela tinha gravado. Motivo informado ao usuário: ' . self::MSG_ALTERACAO_NAO_CONCLUIDA . ' Local técnico: InfraException em <local>.',
            ]],
        ];
    }

    /**
     * RT-PET-020 e RT-PET-021: a falha na etapa registra onde parou, cada passo do desfazimento até o fim e o aviso ao
     * administrador do SEI.
     *
     * @param array{etapas: array<string, string>} $preparar
     * @param array{rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('rastrosDoDesfazimento')]
    public function testFalhaNaEtapaRegistraOsPassosDoDesfazimento(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objRN = $this->montarRNComEtapasSimuladas($preparar['etapas']);
        $objRN->method($preparar['etapas']['preparar'])->willReturn(self::montarDadosCadastro(self::montarReciboDaPrimeiraEtapa()));
        $objRN->method($preparar['etapas']['incluir'])->willThrowException(new InfraException('Falha na etapa.'));

        // Act
        self::capturarInfraException(fn() => $objRN->{$preparar['etapas']['publico']}([]));

        // Assert
        self::assertSame($resultadoEsperado['rastro'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{etapas: array<string, string>}, resultadoEsperado: array{rastro: list<string>}}> */
    public static function rastrosDoDesfazimento(): iterable
    {
        yield 'vinculação de responsável legal' => [
            'preparar' => ['etapas' => self::ETAPAS_VINCULACAO],
            'resultadoEsperado' => ['rastro' => [
                'Vinculação de Responsável Legal, etapa 1 de 3 (abertura do processo e gravação do vínculo, do responsável legal e do recibo): iniciada.',
                'Vinculação de Responsável Legal, etapa 1 de 3 (abertura do processo e gravação do vínculo, do responsável legal e do recibo): concluída. Criado o processo 18513324.',
                'Vinculação de Responsável Legal, etapa 2 de 3 (formulário, atos constitutivos, procurações, assinatura e recibo): iniciada no processo 18513324.',
                'Vinculação de Responsável Legal: a etapa em andamento falhou no processo 18513324. Motivo informado ao usuário: ' . self::MSG_VINCULACAO_NAO_CONCLUIDA . ' Local técnico: InfraException em <local>.',
                'Vinculação de Responsável Legal: rollback iniciado para apagar o que as etapas gravaram no processo 18513324.',
                'Vinculação de Responsável Legal, rollback passo 1: recibo 822865 excluído.',
                'Vinculação de Responsável Legal: rollback concluído com sucesso. O processo 18513324 e tudo o que a tentativa gravou foram apagados.',
                'Aviso enviado por e-mail ao administrador do SEI: rollback acionado.',
            ]],
        ];
        yield 'alteração de responsável legal' => [
            'preparar' => ['etapas' => self::ETAPAS_ALTERACAO],
            'resultadoEsperado' => ['rastro' => [
                'Alteração de Responsável Legal, etapa 1 de 3 (gravação do recibo e do novo responsável legal): iniciada.',
                'Alteração de Responsável Legal, etapa 1 de 3 (gravação do recibo e do novo responsável legal): concluída no processo 18513324.',
                'Alteração de Responsável Legal, etapa 2 de 3 (formulário, atos constitutivos, assinatura e recibo): iniciada no processo 18513324.',
                'Alteração de Responsável Legal: a etapa em andamento falhou no processo 18513324. Motivo informado ao usuário: ' . self::MSG_ALTERACAO_NAO_CONCLUIDA . ' Local técnico: InfraException em <local>.',
                'Alteração de Responsável Legal: rollback iniciado para apagar o que as etapas gravaram no processo 18513324.',
                'Alteração de Responsável Legal, rollback passo 1: recibo 822865 excluído.',
                'Alteração de Responsável Legal: rollback concluído com sucesso. Tudo o que a tentativa gravou no processo 18513324 foi apagado.',
                'Aviso enviado por e-mail ao administrador do SEI: rollback acionado.',
            ]],
        ];
    }

    /**
     * RT-PET-020 e RT-PET-021: a falha no desfazimento grava de novo os passos que a transação cancelou, para o rastro
     * mostrar até onde o desfazimento chegou, e avisa o administrador do SEI.
     *
     * @param array{etapas: array<string, string>} $preparar
     * @param array{passo_cancelado: string, falha_do_desfazimento: string, ultimo_passo: string} $resultadoEsperado
     */
    #[DataProvider('rastrosDaFalhaAoDesfazer')]
    public function testFalhaAoDesfazerRegravaOsPassosCancelados(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objRN = $this->montarRNComFalhaNaUltimaEtapa($preparar['etapas']);

        // Act
        self::capturarInfraException(fn() => $objRN->{$preparar['etapas']['publico']}([]));

        // Assert
        $arrRastro = $this->listarRastro();
        self::assertContains($resultadoEsperado['passo_cancelado'], $arrRastro);
        self::assertContains($resultadoEsperado['falha_do_desfazimento'], $arrRastro);
        self::assertSame($resultadoEsperado['ultimo_passo'], end($arrRastro));
    }

    /** @return iterable<string, array{preparar: array{etapas: array<string, string>}, resultadoEsperado: array{passo_cancelado: string, falha_do_desfazimento: string, ultimo_passo: string}}> */
    public static function rastrosDaFalhaAoDesfazer(): iterable
    {
        yield 'vinculação de responsável legal' => [
            'preparar' => ['etapas' => self::ETAPAS_VINCULACAO],
            'resultadoEsperado' => [
                'passo_cancelado' => 'Passo das HH:MM:SS cancelado pelo banco junto com a transação que falhou: Vinculação de Responsável Legal, rollback passo 1: recibo 822865 excluído.',
                'falha_do_desfazimento' => 'Vinculação de Responsável Legal: o rollback falhou no processo 53500.000001/2026-01 (id 18513324), e o banco manteve tudo como estava antes dele. O processo precisa de correção manual. Local técnico: InfraException em <local>.',
                'ultimo_passo' => 'Aviso enviado por e-mail ao administrador do SEI: rollback falhou.',
            ],
        ];
        yield 'alteração de responsável legal' => [
            'preparar' => ['etapas' => self::ETAPAS_ALTERACAO],
            'resultadoEsperado' => [
                'passo_cancelado' => 'Passo das HH:MM:SS cancelado pelo banco junto com a transação que falhou: Alteração de Responsável Legal, rollback passo 1: recibo 822865 excluído.',
                'falha_do_desfazimento' => 'Alteração de Responsável Legal: o rollback falhou no processo 53500.000001/2026-01 (id 18513324), e o banco manteve tudo como estava antes dele. O processo precisa de correção manual. Local técnico: InfraException em <local>.',
                'ultimo_passo' => 'Aviso enviado por e-mail ao administrador do SEI: rollback falhou.',
            ],
        ];
    }

    /**
     * RT-PET-018: desfazimento que chega ao fim grava tudo em uma só transação, aqui a exclusão do anexo e a do recibo.
     *
     * @param array<string, string> $arrEtapas
     */
    #[DataProvider('fluxosEmEtapas')]
    public function testDesfazimentoCompletoConfirmaUmaSoTransacao(array $arrEtapas): void
    {
        $arrDadosCadastro = self::montarDadosCadastro(self::montarReciboDaPrimeiraEtapa());
        $objRN = $this->montarRNComEtapasSimuladas($arrEtapas);
        $objRN->method($arrEtapas['preparar'])->willReturn($arrDadosCadastro);
        $objRN->method($arrEtapas['incluir'])->willThrowException(new InfraException('Falha na etapa.'));
        $this->objBanco->responder('/ FROM md_pet_rel_recibo_docanexo/', [['idrecibodocumentoanexopeticionamento' => 40, 'iddocumento' => null]]);

        self::capturarInfraException(fn() => $objRN->{$arrEtapas['publico']}([]));

        self::assertSame(['abrir', 'confirmar', 'abrir', 'cancelar', 'abrir', 'confirmar'], $this->objBanco->arrTransacoes);
    }

    /**
     * RT-PET-018: a falha no meio do desfazimento cancela a transação inteira. O recibo e as ligações que já tinham saído
     * voltam, e o processo não fica pela metade. O último par é o registro no log.
     *
     * @param array<string, string> $arrEtapas
     */
    #[DataProvider('fluxosEmEtapas')]
    public function testFalhaAoDesfazerCancelaTudoEmUmaSoTransacao(array $arrEtapas): void
    {
        $objRN = $this->montarRNComFalhaNaUltimaEtapa($arrEtapas);

        self::capturarInfraException(fn() => $objRN->{$arrEtapas['publico']}([]));

        self::assertSame(['abrir', 'confirmar', 'abrir', 'confirmar', 'abrir', 'cancelar', 'abrir', 'cancelar', 'abrir', 'confirmar'], $this->objBanco->arrTransacoes);
    }

    /**
     * RT-PET-019: falha técnica na inclusão dos documentos, com o desfazimento até o fim, chega ao usuário como validação
     * que diz que nada foi gravado, com o erro da etapa anexado para o log.
     *
     * @param array<string, string> $arrEtapas
     */
    #[DataProvider('mensagensDaFalhaDesfeita')]
    public function testFalhaTecnicaNaInclusaoDizQueNadaFoiGravado(array $arrEtapas, string $strMensagem): void
    {
        $objRN = $this->montarRNComEtapasSimuladas($arrEtapas);
        $objRN->method($arrEtapas['preparar'])->willReturn(self::montarDadosCadastro(self::montarReciboDaPrimeiraEtapa()));
        $objRN->method($arrEtapas['incluir'])->willThrowException(new InfraException('Falha na etapa.'));

        $objValidacao = self::capturarInfraException(fn() => $objRN->{$arrEtapas['publico']}([]));

        self::assertSame([$strMensagem], self::listarValidacoes($objValidacao));
        self::assertSame('Falha na etapa.', $objValidacao->getObjException()->getMessage());
    }

    /**
     * RT-PET-019: falha técnica na primeira etapa, em que o banco já cancelou tudo, recebe a mesma mensagem, sem nenhum
     * comando de desfazimento.
     *
     * @param array<string, string> $arrEtapas
     */
    #[DataProvider('mensagensDaFalhaDesfeita')]
    public function testFalhaTecnicaNaPrimeiraEtapaDizQueNadaFoiGravado(array $arrEtapas, string $strMensagem): void
    {
        $objRN = $this->montarRNComEtapasSimuladas($arrEtapas);
        $objRN->method($arrEtapas['preparar'])->willThrowException(new InfraException('Falha na etapa.'));

        $objValidacao = self::capturarInfraException(fn() => $objRN->{$arrEtapas['publico']}([]));

        self::assertSame([$strMensagem], self::listarValidacoes($objValidacao));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function mensagensDaFalhaDesfeita(): iterable
    {
        yield 'vinculação de responsável legal' => [self::ETAPAS_VINCULACAO, self::MSG_VINCULACAO_NAO_CONCLUIDA];
        yield 'alteração de responsável legal' => [self::ETAPAS_ALTERACAO, self::MSG_ALTERACAO_NAO_CONCLUIDA];
    }

    /**
     * RT-PET-019: validação e recusa XSS da etapa continuam com a mensagem própria, que diz o que corrigir.
     *
     * @param array<string, string> $arrEtapas
     * @param Closure(): InfraException $fnCriarFalha
     * @param list<string> $arrMensagens
     */
    #[DataProvider('falhasComMensagemPropria')]
    public function testFalhaComMensagemPropriaChegaSemMudanca(array $arrEtapas, Closure $fnCriarFalha, array $arrMensagens): void
    {
        $objRN = $this->montarRNComEtapasSimuladas($arrEtapas);
        $objRN->method($arrEtapas['preparar'])->willReturn(self::montarDadosCadastro(self::montarReciboDaPrimeiraEtapa()));
        $objRN->method($arrEtapas['incluir'])->willThrowException($fnCriarFalha());

        $objValidacao = self::capturarInfraException(fn() => $objRN->{$arrEtapas['publico']}([]));

        self::assertSame($arrMensagens, self::listarValidacoes($objValidacao));
    }

    /** @return iterable<string, array{array<string, string>, Closure(): InfraException, list<string>}> */
    public static function falhasComMensagemPropria(): iterable
    {
        $fnCriarValidacao = static function (): InfraException {
            $objValidacao = new InfraException();
            $objValidacao->adicionarValidacao('Informe o tipo de documento.');

            return $objValidacao;
        };
        $fnCriarRecusaXss = static fn() => new InfraException(SeiINT::$MSG_ERRO_XSS . ' (documento 123).');
        $arrMensagemValidacao = ['Informe o tipo de documento.'];
        $arrMensagemXss = ['O documento possui conteúdo não permitido por restrição de segurança. Revise o conteúdo e tente novamente.'];

        yield 'validação na vinculação' => [self::ETAPAS_VINCULACAO, $fnCriarValidacao, $arrMensagemValidacao];
        yield 'validação na alteração' => [self::ETAPAS_ALTERACAO, $fnCriarValidacao, $arrMensagemValidacao];
        yield 'recusa XSS na vinculação' => [self::ETAPAS_VINCULACAO, $fnCriarRecusaXss, $arrMensagemXss];
        yield 'recusa XSS na alteração' => [self::ETAPAS_ALTERACAO, $fnCriarRecusaXss, $arrMensagemXss];
    }

    /**
     * RT-PET-019: com o desfazimento recusado, a mensagem não manda tentar de novo, porque o processo continua gravado, e
     * informa o número dele. O erro do desfazimento fica anexado para o log.
     *
     * @param array<string, string> $arrEtapas
     */
    #[DataProvider('mensagensDaFalhaNaoDesfeita')]
    public function testFalhaAoDesfazerPedeContatoComONumeroDoProcesso(array $arrEtapas, string $strMensagem): void
    {
        $objRN = $this->montarRNComFalhaNaUltimaEtapa($arrEtapas);

        $objValidacao = self::capturarInfraException(fn() => $objRN->{$arrEtapas['publico']}([]));

        self::assertSame([$strMensagem], self::listarValidacoes($objValidacao));
        self::assertNotNull($objValidacao->getObjException());
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function mensagensDaFalhaNaoDesfeita(): iterable
    {
        yield 'vinculação de responsável legal' => [self::ETAPAS_VINCULACAO, self::MSG_VINCULACAO_NAO_DESFEITA];
        yield 'alteração de responsável legal' => [self::ETAPAS_ALTERACAO, self::MSG_ALTERACAO_NAO_DESFEITA];
    }

    /**
     * Andamento, acesso externo e remessa da Alteração rodam na transação da terceira etapa, como na Vinculação: a falha
     * ali cancela a etapa inteira antes do desfazimento.
     */
    #[DataProvider('falhasNoFimDaAlteracao')]
    public function testFalhaNoFimDaAlteracaoCancelaATerceiraEtapa(string $strErroDoAndamento): void
    {
        $objUnidadeDTO = new UnidadeDTO();
        $objUnidadeDTO->setNumIdUnidade(110000001);
        $arrDadosCadastro = ['dados' => [], 'objUnidadeDTO' => $objUnidadeDTO, 'objProcedimentoDTO' => null, 'idProcedimento' => 18513324, 'idVinculo' => 7, 'reciboDTOBasico' => null, 'isAlteradoRespLegal' => false];
        $objRN = $this->getMockBuilder(MdPetVinculoUsuExtRN::class)
            ->onlyMethods([self::ETAPAS_ALTERACAO['preparar'], self::ETAPAS_ALTERACAO['incluir'], 'gerarAndamentoVinculoConectado'])
            ->getMock();
        $objRN->method(self::ETAPAS_ALTERACAO['preparar'])->willReturn($arrDadosCadastro);
        $objRN->method(self::ETAPAS_ALTERACAO['incluir'])->willReturn($arrDadosCadastro);
        $objRN->method('gerarAndamentoVinculoConectado')->willThrowException(new InfraException($strErroDoAndamento));

        self::capturarInfraException(fn() => $objRN->{self::ETAPAS_ALTERACAO['publico']}([]));

        self::assertSame(['abrir', 'confirmar', 'abrir', 'confirmar', 'abrir', 'cancelar', 'abrir', 'confirmar'], $this->objBanco->arrTransacoes);
    }

    /** @return iterable<string, array{string}> */
    public static function falhasNoFimDaAlteracao(): iterable
    {
        yield 'falha ao lançar o andamento' => ['Falha no andamento.'];
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function fluxosEmEtapas(): iterable
    {
        yield 'vinculação de responsável legal' => [self::ETAPAS_VINCULACAO];
        yield 'alteração de responsável legal' => [self::ETAPAS_ALTERACAO];
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function fluxosEmEtapasComLog(): iterable
    {
        yield 'vinculação de responsável legal' => [self::ETAPAS_VINCULACAO, 'Falha ao reverter a vinculação do processo 18513324.'];
        yield 'alteração de responsável legal' => [self::ETAPAS_ALTERACAO, 'Falha ao reverter a alteração do responsável legal do processo 18513324.'];
    }

    /**
     * RN com as três etapas simuladas e o envio de e-mail substituível; o restante do código é o real.
     *
     * @param array<string, string> $arrEtapas
     */
    private function montarRNComEtapasSimuladas(array $arrEtapas): MdPetVinculoUsuExtRN&MockObject
    {
        return $this->getMockBuilder(MdPetVinculoUsuExtRN::class)
            ->onlyMethods([$arrEtapas['preparar'], $arrEtapas['incluir'], $arrEtapas['finalizar'], 'enviarEmail'])
            ->getMock();
    }

    /**
     * @param array<string, mixed> $arrDadosCadastro
     * @param array<string, string> $arrEtapas
     */
    private function montarRNComEtapasConcluidas(array $arrDadosCadastro, array $arrEtapas = self::ETAPAS_VINCULACAO): MdPetVinculoUsuExtRN&MockObject
    {
        $objRN = $this->montarRNComEtapasSimuladas($arrEtapas);
        $objRN->method($arrEtapas['preparar'])->willReturn($arrDadosCadastro);
        $objRN->method($arrEtapas['incluir'])->willReturn($arrDadosCadastro);
        $objRN->method($arrEtapas['finalizar'])->willReturn($arrDadosCadastro);
        return $objRN;
    }

    /**
     * Etapas 1 e 2 concluídas, com o documento do recibo gerado, e falha na etapa 3. Só a consulta simples do módulo
     * acha o documento; a do núcleo, com junções, fica sem resposta e a exclusão do documento falha.
     *
     * @param array<string, string> $arrEtapas
     */
    private function montarRNComFalhaNaUltimaEtapa(array $arrEtapas): MdPetVinculoUsuExtRN&MockObject
    {
        $objProcedimentoDTO = new ProcedimentoDTO();
        $objProcedimentoDTO->setStrProtocoloProcedimentoFormatado('53500.000001/2026-01');
        $arrDadosCadastro = ['objProcedimentoDTO' => $objProcedimentoDTO] + self::montarDadosCadastro(self::montarReciboComDocumento());
        $objRN = $this->montarRNComEtapasSimuladas($arrEtapas);
        $objRN->method($arrEtapas['preparar'])->willReturn($arrDadosCadastro);
        $objRN->method($arrEtapas['incluir'])->willReturn($arrDadosCadastro);
        $objRN->method($arrEtapas['finalizar'])->willThrowException(new InfraException('Falha na etapa.'));
        $this->objBanco->responder('/ FROM documento WHERE /', [['iddocumento' => 18513330, 'stadocumento' => 'A', 'sinbloqueado' => 'S']]);
        return $objRN;
    }

    /** Recibo como a primeira etapa grava: com identificador e ainda sem documento. */
    private static function montarReciboDaPrimeiraEtapa(): MdPetReciboDTO
    {
        $objRecibo = new MdPetReciboDTO();
        $objRecibo->setNumIdReciboPeticionamento(822865);
        return $objRecibo;
    }

    private static function montarReciboComDocumento(): MdPetReciboDTO
    {
        $objRecibo = self::montarReciboDaPrimeiraEtapa();
        $objRecibo->setDblIdDocumento(18513330);
        return $objRecibo;
    }

    /** @return array<string, mixed> */
    private static function montarDadosCadastro(MdPetReciboDTO $objRecibo): array
    {
        return ['dados' => ['hdnIdContatoNovo' => ''], 'idProcedimento' => 18513324, 'acessoExterno' => true, 'objUnidadeDTO' => null, 'objProcedimentoDTO' => null, 'reciboDTOBasico' => $objRecibo];
    }

    /** @return list<array{tabela: string, colunas: array<string, mixed>, filtro: array<string, mixed>}> */
    private function lerComandos(): array
    {
        return array_map(fn(array $arrComando): array => self::lerComando($arrComando), $this->objBanco->arrComandos);
    }

    /** @return list<string> */
    private function listarTabelasDosComandos(): array
    {
        return array_column($this->lerComandos(), 'tabela');
    }

    /**
     * Grava os arquivos e monta a tabela hdnTbDocumento como a tela envia: nome temporário na coluna 7 e nome exibido
     * na coluna 9, linhas separadas por ¥ e colunas por ±.
     *
     * @param list<array{string, string, string}> $arrLinhas
     */
    private function montarTabelaDocumentos(array $arrLinhas): string
    {
        $arrTabela = [];
        foreach ($arrLinhas as [$strNomeTemporario, $strNome, $strConteudo]) {
            file_put_contents($this->strDiretorio . '/' . $strNomeTemporario, $strConteudo);
            self::registrarUploadExterno($strNomeTemporario);
            $arrColunas = array_fill(0, 14, '');
            $arrColunas[7] = $strNomeTemporario;
            $arrColunas[9] = $strNome;
            $arrTabela[] = implode(chr(0xB1), $arrColunas);
        }
        return implode(chr(0xA5), $arrTabela);
    }
    /**
     * RT-PET-023: o arquivo acima do limite do SEI é recusado antes da primeira etapa, sem comando de gravação no banco
     * (ADR-PET-010).
     *
     * @param list<mixed> $arrDocumentos
     * @param list<string> $arrMensagens
     */
    #[DataProvider('arquivosAcimaDoLimiteDoSei')]
    public function testConferenciaRecusaArquivoAcimaDoLimiteDoSeiSemGravar(array $arrDocumentos, array $arrMensagens): void
    {
        // Arrange
        $arrDados = ['hdnTbDocumento' => $this->montarTabelaDocumentos($arrDocumentos)];
        $this->objBanco->responderAntes('/FROM\s+infra_parametro\b/', [['valor' => '200']]);
        $this->objBanco->responder('/FROM\s+arquivo_extensao\b/', [['tamanhomaximo' => 1]]);

        // Act
        $objValidacao = self::capturarInfraException(fn() => (new MdPetVinculoUsuExtRN())->validarXssDocumentosVinculo($arrDados, $this->strDiretorio));

        // Assert
        self::assertSame($arrMensagens, self::listarValidacoes($objValidacao));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{list<array{string, string, string}>, list<string>}> */
    public static function arquivosAcimaDoLimiteDoSei(): iterable
    {
        yield 'ato constitutivo acima do limite do PDF' => [
            [['tmp-ato', 'Contrato social.pdf', str_repeat('0', 1572864)]],
            ['O arquivo "Contrato social.pdf" tem 1,50 MB. O tamanho máximo permitido para arquivos PDF é 1 MB.'],
        ];
    }

}
