<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/ia/rn/MdIaRecursoRN.php';
require_once '/opt/sei/web/modulos/ia/rn/MdIaConfigAssistenteRN.php';
require_once '/opt/sei/web/modulos/ia/int/MdIaRecursoINT.php';
require_once '/opt/sei/web/modulos/ia/int/MdIaConfigAssistenteINT.php';

/**
 * Citação de processo sigiloso no Assistente IA, com dupla verificação: o usuário está dentro do processo,
 * comprovado pelo endereço assinado (infra_hash) da página do chat, e tem credencial de acesso no SEI.
 * O banco e a sessão são test doubles.
 */
#[CoversClass(MdIaConfigAssistenteINT::class)]
final class MdIaConfigAssistenteINTTest extends BaseTest
{
    private const ID_PROCESSO = 20;
    private const PROTOCOLO_PROCESSO = '00000.000001/2026-00';

    private mixed $varModulosAnterior;

    protected function setUp(): void
    {
        parent::setUp();
        // O bootstrap carrega o SEI.php dentro de uma função do PHPUnit, e o $SEI_MODULOS não fica global.
        $this->varModulosAnterior = $GLOBALS['SEI_MODULOS'] ?? null;
        $GLOBALS['SEI_MODULOS'] = [];
        $this->objSessao->setStrHashInterno('segredo-da-sessao-de-teste');
    }

    protected function tearDown(): void
    {
        $GLOBALS['SEI_MODULOS'] = $this->varModulosAnterior;
        parent::tearDown();
    }

    /**
     * @param array<string, string> $arrGet
     * @param array<string, string> $arrPost
     */
    #[DataProvider('acoesDoEditor')]
    public function testMontarCssChatIncluiBootstrap5SomenteNoEditorIndicadoNaUrl(array $arrGet, array $arrPost, bool $bolBootstrap5Esperado): void
    {
        $arrGetAnterior = $_GET;
        $_GET = $arrGet;
        $_POST = $arrPost;

        $strCss = MdIaConfigAssistenteINT::montarCssChat();

        $_GET = $arrGetAnterior;
        self::assertSame($bolBootstrap5Esperado, str_contains($strCss, 'bootstrap-5.3.1.min.css'));
    }

    /** @return iterable<string, array{array<string, string>, array<string, string>, bool}> */
    public static function acoesDoEditor(): iterable
    {
        yield 'editor indicado na URL' => [['acao' => 'editor_montar'], [], true];
        yield 'editor indicado so no POST' => [[], ['acao' => 'editor_montar'], false];
        yield 'outra tela na URL' => [['acao' => 'procedimento_trabalhar'], [], false];
        yield 'acao ausente' => [[], [], false];
    }

    #[DataProvider('identificadoresDeInteracao')]
    public function testConsultarMensagemRecusaIdentificadorDeInteracaoQueNaoEInteiroPositivo(string $strIdInteracao, bool $bolRecusaEsperada): void
    {
        // Arrange
        $strRecusa = mb_convert_encoding('Interação não informada.', 'UTF-8', 'ISO-8859-1');

        // Act
        $arrRetorno = MdIaConfigAssistenteINT::consultarMensagem(['IdMdIaInteracaoChat' => $strIdInteracao]);

        // Assert
        self::assertSame($bolRecusaEsperada, $arrRetorno['mensagem'] === $strRecusa);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function identificadoresDeInteracao(): iterable
    {
        yield 'inteiro positivo' => ['7', false];
        yield 'decimal' => ['1.5', true];
        yield 'notação científica' => ['1e3', true];
        yield 'texto' => ['abc', true];
        yield 'zero' => ['0', true];
    }

    #[DataProvider('paginasECredenciais')]
    public function testPodeCitarProcessoSigilosoExigePaginaAssinadaDoProcessoECredencial(string $strModoLink, string $strAcaoOrigem, int $numIdProcedimentoLink, bool $bolCredencial, bool $bolEsperado): void
    {
        $this->programarBanco($bolCredencial);
        $strLinkPagina = $this->montarLinkPagina($strModoLink, $strAcaoOrigem, $numIdProcedimentoLink);

        $bolPode = MdIaConfigAssistenteINT::podeCitarProcessoSigiloso($strLinkPagina, self::ID_PROCESSO);

        self::assertSame($bolEsperado, $bolPode);
    }

    /** @return iterable<string, array{string, string, int, bool, bool}> */
    public static function paginasECredenciais(): iterable
    {
        yield 'dentro do processo pela arvore, com credencial' => ['assinado', 'arvore_visualizar', self::ID_PROCESSO, true, true];
        yield 'dentro do processo apos validar acesso, com credencial' => ['assinado', 'usuario_validar_acesso', self::ID_PROCESSO, true, true];
        yield 'dentro do processo, sem credencial' => ['assinado', 'arvore_visualizar', self::ID_PROCESSO, false, false];
        yield 'dentro de outro processo, com credencial' => ['assinado', 'arvore_visualizar', 99, true, false];
        yield 'acao_origem fora da lista, com credencial' => ['assinado', 'procedimento_controlar', self::ID_PROCESSO, true, false];
        yield 'id_procedimento trocado depois da assinatura' => ['adulterado', 'arvore_visualizar', self::ID_PROCESSO, true, false];
        yield 'endereco sem assinatura' => ['sem_assinatura', 'arvore_visualizar', self::ID_PROCESSO, true, false];
        yield 'endereco vazio' => ['vazio', '', 0, true, false];
    }

    #[DataProvider('contextosRecusados')]
    public function testConsultaProtocoloRecusaProcessoSigilosoForaDaDuplaVerificacao(string $strModoLink, bool $bolCredencial, array $arrContextoExtra): void
    {
        $this->programarBanco($bolCredencial);
        $arrProtocolo = [
            'documento' => ['#' . self::PROTOCOLO_PROCESSO],
            'linkPagina' => $this->montarLinkPagina($strModoLink, 'arvore_visualizar', self::ID_PROCESSO),
        ] + $arrContextoExtra;

        $arrRetorno = MdIaConfigAssistenteINT::consultaProtocolo($arrProtocolo);

        self::assertSame([
            'result' => 'false',
            'mensagem' => mb_convert_encoding('Para interagir com o Assistente IA em documentos de Processos com o nível de acesso Sigiloso é necessário que você tenha o acesso e esteja dentro do processo desejado.', 'UTF-8', 'ISO-8859-1'),
        ], $arrRetorno);
    }

    /** @return iterable<string, array{string, bool, array<string, mixed>}> */
    public static function contextosRecusados(): iterable
    {
        yield 'dentro do processo, sem credencial' => ['assinado', false, []];
        yield 'acao_origem e id_procedimento soltos, sem assinatura' => ['vazio', true, ['acao_origem' => 'arvore_visualizar', 'id_procedimento' => self::ID_PROCESSO]];
        yield 'consultaTopico ligado pelo navegador' => ['vazio', true, ['consultaTopico' => true]];
        yield 'endereco adulterado' => ['adulterado', true, []];
    }

    #[DataProvider('opcoesDaMensagem')]
    public function testMontarOpcoesMensagemSoBuscaNaWebQuandoAdministracaoHabilitou(array $arrMensagem, ?string $strSinBuscarWeb, ?string $strSinGerarArquivos, array $arrEsperado): void
    {
        $objMetodo = new ReflectionMethod(MdIaConfigAssistenteINT::class, 'montarOpcoesMensagem');

        $arrOpcoes = $objMetodo->invoke(null, $arrMensagem, $strSinBuscarWeb, $strSinGerarArquivos);

        self::assertSame($arrEsperado, $arrOpcoes);
    }

    /** @return iterable<string, array{array<string, mixed>, ?string, ?string, array<string, mixed>}> */
    public static function opcoesDaMensagem(): iterable
    {
        $base = ['modelo' => 'gpt-6.1-sol', 'esforco' => 'low'];
        yield 'busca habilitada e pedida' => [$base + ['buscarWeb' => true, 'skipMemory' => false], 'S', 'N', $base + ['use_websearch' => true, 'use_file_generation' => false, 'skip_memory' => false]];
        yield 'busca desabilitada na administracao' => [$base + ['buscarWeb' => true], 'N', 'N', $base + ['use_websearch' => false, 'use_file_generation' => false, 'skip_memory' => false]];
        yield 'gerar arquivos habilitado na administracao' => [$base, 'N', 'S', $base + ['use_websearch' => false, 'use_file_generation' => true, 'skip_memory' => false]];
        yield 'gerar arquivos ausente na administracao' => [$base, 'N', null, $base + ['use_websearch' => false, 'use_file_generation' => false, 'skip_memory' => false]];
        yield 'sem memoria e esforco alto' => [['modelo' => 'claude-opus-5-5', 'esforco' => 'xhigh', 'skipMemory' => true], 'S', 'S', ['modelo' => 'claude-opus-5-5', 'esforco' => 'xhigh', 'use_websearch' => false, 'use_file_generation' => true, 'skip_memory' => true]];
        yield 'opcoes booleanas invalidas' => [$base + ['buscarWeb' => 1, 'skipMemory' => ['x']], 'S', 'N', $base + ['use_websearch' => false, 'use_file_generation' => false, 'skip_memory' => false]];
    }

    #[DataProvider('selecoesModelo')]
    public function testValidaSelecaoDeModeloEEsforco(array $mensagem, bool $esperado): void
    {
        $metodo = new ReflectionMethod(MdIaConfigAssistenteINT::class, 'selecaoModeloValida');

        $valida = $metodo->invoke(null, $mensagem);

        self::assertSame($esperado, $valida);
    }

    /** @return iterable<string, array{array<string, mixed>, bool}> */
    public static function selecoesModelo(): iterable
    {
        foreach (['gpt-6.1-sol', 'gpt-6.1-terra', 'claude-opus-5-5', 'claude-sonnet-5-5'] as $modelo) {
            foreach (['low', 'medium', 'high', 'xhigh', 'max'] as $esforco) {
                yield $modelo . ' ' . $esforco => [['modelo' => $modelo, 'esforco' => $esforco], true];
            }
        }
        foreach (['gemini-4-argon', 'gemini-4-carbon', 'gemini-4-neon'] as $modelo) {
            foreach (['low', 'medium', 'high'] as $esforco) {
                yield $modelo . ' ' . $esforco => [['modelo' => $modelo, 'esforco' => $esforco], true];
            }
        }
        yield 'neon aceita xhigh' => [['modelo' => 'gemini-4-neon', 'esforco' => 'xhigh'], true];
        yield 'argon nao aceita xhigh' => [['modelo' => 'gemini-4-argon', 'esforco' => 'xhigh'], false];
        yield 'carbon nao aceita xhigh' => [['modelo' => 'gemini-4-carbon', 'esforco' => 'xhigh'], false];
        yield 'neon nao aceita max' => [['modelo' => 'gemini-4-neon', 'esforco' => 'max'], false];
        yield 'modelo de imagem' => [['modelo' => 'gpt-image-2.5-flare', 'esforco' => 'low'], false];
        yield 'outro modelo de imagem' => [['modelo' => 'gemini-nano-banana-2.1', 'esforco' => 'low'], false];
        yield 'modelo desconhecido' => [['modelo' => 'outro', 'esforco' => 'low'], false];
        yield 'esforco ausente' => [['modelo' => 'gpt-6.1-sol'], false];
        yield 'modelo de tipo invalido' => [['modelo' => [], 'esforco' => 'low'], false];
    }

    #[DataProvider('selecoesInvalidasNaMensagem')]
    public function testEnviarMensagemRecusaSelecaoInvalida(array $selecao): void
    {
        $_POST['mensagemUsuario'] = json_encode(['text' => 'teste'] + $selecao);

        $retorno = json_decode(MdIaConfigAssistenteINT::enviarMensagemAssistenteIa(), true);

        self::assertTrue($retorno['error']);
        self::assertTrue($retorno['erroSelecaoModelo']);
        self::assertNotEmpty($retorno['mensagem']);
        self::assertSame([], $this->listarComandos());
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function selecoesInvalidasNaMensagem(): iterable
    {
        yield 'modelo desconhecido' => [['modelo' => 'outro', 'esforco' => 'low']];
        yield 'esforco ausente' => [['modelo' => 'gpt-6.1-sol']];
        yield 'esforco nao oferecido' => [['modelo' => 'gemini-4-carbon', 'esforco' => 'max']];
        yield 'esforco indisponivel no modelo' => [['modelo' => 'gemini-4-argon', 'esforco' => 'xhigh']];
        yield 'modelo de imagem' => [['modelo' => 'gpt-image-2.5-flare', 'esforco' => 'low']];
        yield 'outro modelo de imagem' => [['modelo' => 'gemini-nano-banana-2.1', 'esforco' => 'low']];
    }

    #[DataProvider('feedbacksSemInteracaoDoUsuario')]
    public function testEnviarFeedbackRespostaNaoEnviaNemGravaQuandoInteracaoNaoEDoUsuario(array $arrFeedback): void
    {
        $this->objBanco->responder('/FROM md_ia_interacao_chat\b/', []);

        $varRetorno = MdIaConfigAssistenteINT::enviarFeedbackResposta($arrFeedback);

        self::assertFalse($varRetorno);
        self::assertSame([], array_values(array_filter($this->listarConsultas(), fn(string $strSql): bool => (bool)preg_match('/FROM md_ia_adm_(integracao|url_integracao)\b/', $strSql))));
        self::assertSame([], $this->listarComandos());
        $arrValoresConsulta = array_map('strval', self::listarValoresLigados($this->objBanco->arrConsultas[0]));
        self::assertContains('100000001', $arrValoresConsulta);
        self::assertContains('110000001', $arrValoresConsulta);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function feedbacksSemInteracaoDoUsuario(): iterable
    {
        yield 'mensagem de outro usuario ou de outra unidade' => [['id_mensagem' => '9001', 'stars' => '5']];
    }

    #[DataProvider('pontuacoesDeFeedback')]
    public function testEnviarFeedbackRespostaSoConsultaAInteracaoComPontuacaoDeUmACinco(mixed $varEstrelas, bool $bolConsultaEsperada): void
    {
        $this->objBanco->responder('/FROM md_ia_interacao_chat\b/', []);

        MdIaConfigAssistenteINT::enviarFeedbackResposta(['id_mensagem' => '9001', 'stars' => $varEstrelas]);

        $arrConsultasInteracao = array_filter($this->listarConsultas(), fn(string $strSql): bool => (bool)preg_match('/FROM md_ia_interacao_chat\b/', $strSql));
        self::assertSame($bolConsultaEsperada, count($arrConsultasInteracao) > 0);
    }

    /** @return iterable<string, array{mixed, bool}> */
    public static function pontuacoesDeFeedback(): iterable
    {
        yield 'uma estrela' => ['1', true];
        yield 'cinco estrelas' => ['5', true];
        yield 'zero' => ['0', false];
        yield 'seis' => ['6', false];
        yield 'texto' => ['abc', false];
        yield 'ausente' => [null, false];
        yield 'array' => [['5'], false];
    }

    #[DataProvider('protocolosDoLogDeJanelaDeContexto')]
    public function testGeraLogExcedeuJanelaContextoGravaOProtocoloIndicadoEmUmaLinhaSo(mixed $varProtocolo, string $strLinhaEsperada): void
    {
        $this->objBanco->responder('/FROM md_ia_adm_integracao\b/', [['operacaowsdl' => 'https://servidor-ia.exemplo']]);
        $this->objBanco->responder('/FROM md_ia_adm_url_integracao\b/', [['url' => '/chat']]);
        $arrDados = ['protocolo' => $varProtocolo, 'tokensEnviados' => '130000', 'janelaContexto' => '128000'];

        MdIaConfigAssistenteINT::geraLogExcedeuJanelaContexto($arrDados);

        $arrInsercoesLog = array_values(array_filter($this->objBanco->arrComandos, fn(array $arrComando): bool => str_starts_with($arrComando['sql'], 'INSERT INTO infra_log')));
        $strLog = implode("\n", array_map('strval', array_merge([], ...array_map(fn(array $arrComando): array => self::listarValoresLigados($arrComando), $arrInsercoesLog))));
        self::assertStringContainsString($strLinhaEsperada, $strLog);
        self::assertSame(1, preg_match_all('/^00007 - FIM/m', $strLog));
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function protocolosDoLogDeJanelaDeContexto(): iterable
    {
        yield 'protocolo formatado' => [self::PROTOCOLO_PROCESSO, "00006 - Protocolo Indicado: " . self::PROTOCOLO_PROCESSO . " \n"];
        yield 'sem protocolo' => ['false', "00006 - Protocolo Indicado:  \n"];
        yield 'protocolo com quebra de linha' => ["1\n00007 - FIM", "00006 - Protocolo Indicado: 1 00007 - FIM \n"];
        yield 'protocolo em array' => [['1'], "00006 - Protocolo Indicado:  \n"];
    }

    #[DataProvider('argumentosESaidasDetectorOCR')]
    public function testExecutarDetectorOCRPreservaArgumentosESaida(string $strArquivo, bool $bolPrecisaOcr, string $strStderr): void
    {
        $strScript = tempnam(sys_get_temp_dir(), 'detector-ocr-');
        $arrResultado = ['precisa_ocr' => $bolPrecisaOcr, 'arquivo' => $strArquivo, 'flags' => ['--ocr']];
        $strPrograma = '<?php fwrite(STDOUT, json_encode(["precisa_ocr" => ' . var_export($bolPrecisaOcr, true) . ', "arquivo" => $argv[1], "flags" => array_slice($argv, 2)])); fwrite(STDERR, ' . var_export($strStderr, true) . ');';
        file_put_contents($strScript, $strPrograma);
        $objMetodo = new ReflectionMethod(MdIaConfigAssistenteINT::class, 'executarDetectorOCR');

        try {
            $strSaida = $objMetodo->invoke(null, PHP_BINARY, $strScript, $strArquivo);

            self::assertSame(json_encode($arrResultado) . $strStderr, $strSaida);
        } finally {
            unlink($strScript);
        }
    }

    /** @return iterable<string, array{string, bool, string}> */
    public static function argumentosESaidasDetectorOCR(): iterable
    {
        yield 'PDF textual com espacos no caminho' => ['/tmp/arquivo com espacos.pdf', false, ''];
        yield 'PDF digitalizado com metacaracteres literais' => ['/tmp/arquivo \' " ; $HOME $(printf teste).pdf', true, ''];
        yield 'PDF com stderr preservado' => ['/tmp/arquivo.pdf', false, "\naviso do detector"];
    }

    #[DataProvider('codigosDeFalhaDetectorOCR')]
    public function testExecutarDetectorOCRRecusaSaidaDeProcessoComFalha(int $numCodigoSaida): void
    {
        $strScript = tempnam(sys_get_temp_dir(), 'detector-ocr-');
        file_put_contents($strScript, '<?php echo \'{"precisa_ocr":false}\'; exit(' . $numCodigoSaida . ');');
        $objMetodo = new ReflectionMethod(MdIaConfigAssistenteINT::class, 'executarDetectorOCR');
        $this->expectException(InfraException::class);
        $this->expectExceptionMessage('Detector OCR terminou com codigo de saida ' . $numCodigoSaida . '.');

        try {
            $objMetodo->invoke(null, PHP_BINARY, $strScript, '/tmp/arquivo.pdf');
        } finally {
            unlink($strScript);
        }
    }

    /** @return iterable<string, array{int}> */
    public static function codigosDeFalhaDetectorOCR(): iterable
    {
        yield 'processo falha apesar do JSON valido' => [1];
        yield 'runtime encerra com erro' => [2];
    }

    private function programarBanco(bool $bolCredencial): void
    {
        $this->objBanco->responder('/FROM infra_parametro\b/', [
            ['nome' => 'SEI_HABILITAR_MOVER_DOCUMENTO', 'valor' => '0'],
            ['nome' => 'ID_SERIE_OUVIDORIA', 'valor' => '0'],
        ]);
        $this->objBanco->responder('/FROM acesso\b/', $bolCredencial ? [['idprotocolo' => self::ID_PROCESSO, 'statipo' => AcessoRN::$TA_CREDENCIAL_PROCESSO]] : []);
        $this->objBanco->responder('/FROM protocolo\b/', [self::linhaProcessoSigiloso()]);
    }

    /**
     * Monta o window.location.search da página do processo, assinado como o SEI assina os links da sessão.
     */
    private function montarLinkPagina(string $strModo, string $strAcaoOrigem, int $numIdProcedimento): string
    {
        if ($strModo === 'vazio') {
            return '';
        }

        $strParametros = 'acao=procedimento_trabalhar&acao_origem=' . $strAcaoOrigem . '&id_procedimento=' . $numIdProcedimento . '&infra_sistema=100000100&infra_unidade_atual=110000001';
        if ($strModo === 'sem_assinatura') {
            return '?' . $strParametros;
        }

        if ($strModo === 'adulterado') {
            $strAssinados = str_replace('id_procedimento=' . $numIdProcedimento, 'id_procedimento=99', $strParametros);
            return '?' . $strParametros . '&infra_hash=' . $this->objSessao->gerarHashExterno($strAssinados);
        }

        return '?' . $strParametros . '&infra_hash=' . $this->objSessao->gerarHashExterno($strParametros);
    }

    /** @return array<string, mixed> */
    private static function linhaProcessoSigiloso(): array
    {
        return [
            'idprotocolo' => self::ID_PROCESSO,
            'idprotocolofederacao' => null,
            'protocoloformatado' => self::PROTOCOLO_PROCESSO,
            'idusuariogerador' => 100000001,
            'idorgaounidadegeradora' => 0,
            'idunidadegeradora' => 110000001,
            'siglaunidadegeradora' => 'TESTE',
            'descricaounidadegeradora' => 'Unidade de teste',
            'siglausuariogerador' => 'teste',
            'nomeusuariogerador' => 'Teste',
            'geracao' => '2026-11-11',
            'staprotocolo' => ProtocoloRN::$TP_PROCEDIMENTO,
            'staestado' => ProtocoloRN::$TE_NORMAL,
            'descricao' => null,
            'stanivelacessoglobal' => ProtocoloRN::$NA_SIGILOSO,
            'stanivelacessolocal' => ProtocoloRN::$NA_SIGILOSO,
            'idhipoteselegal' => null,
            'stagrausigilo' => null,
            'sineliminado' => 'N',
            'idtipoprocedimentoprocedimento' => 1,
            'nometipoprocedimentoprocedimento' => 'Tipo de teste',
            'idprocedimentodocumento' => null,
        ];
    }

    #[DataProvider('modelosPersistidosNoBanco')]
    public function testObterModelosAssistenteLeConfiguracaoDoBancoComFallback(?string $strJsonBanco, string $strModeloEsperado, string $strNomeEsforcoEsperado): void
    {
        // Arrange
        MdIaConfigAssistenteINT::limparCacheModelosAssistente();
        $arrLinhas = $strJsonBanco === null ? [] : [['modelosassistente' => $strJsonBanco]];
        $this->objBanco->responder('/FROM md_ia_adm_config_assist_ia\b/', $arrLinhas);

        // Act
        $arrModelos = MdIaConfigAssistenteINT::obterModelosAssistente();
        MdIaConfigAssistenteINT::limparCacheModelosAssistente();

        // Assert
        self::assertSame($strModeloEsperado, $arrModelos[0]['modelo']);
        self::assertSame($strNomeEsforcoEsperado, $arrModelos[0]['esforcos'][0]['nome']);
    }

    /** @return iterable<string, array{?string, string, string}> */
    public static function modelosPersistidosNoBanco(): iterable
    {
        yield 'configuracao customizada no banco com esforco renomeado' => [
            '{"modelos":[{"modelo":"modelo-custom","padrao":true,"esforcos":[{"id":"low","nome":"Rápido"}]}]}',
            'modelo-custom',
            mb_convert_encoding('Rápido', 'UTF-8', 'ISO-8859-1'),
        ];
        yield 'coluna vazia usa fallback padrao' => [
            '',
            'gpt-6.1-sol',
            'Baixo',
        ];
        yield 'sem registro no banco usa fallback padrao' => [
            null,
            'gpt-6.1-sol',
            'Baixo',
        ];
    }
}
