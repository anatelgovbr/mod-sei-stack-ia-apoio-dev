<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo IA não está na ConfiguracaoSEI.php dos testes; carrega as classes dele sob demanda.
spl_autoload_register(static function (string $strClasse): void {
    foreach (['', 'dto/', 'rn/', 'bd/', 'int/'] as $strPasta) {
        $strArquivo = '/opt/sei/web/modulos/ia/' . $strPasta . $strClasse . '.php';
        if (is_file($strArquivo)) {
            require_once $strArquivo;
            return;
        }
    }
});

/**
 * Teste de conexão da Integração (md_ia_integracao_busca_operacao_ajax). O link assinado só é gerado nas páginas
 * de administração, que validam a própria permissão; a URL do Servidor de IA é lida pela MdIaAdmIntegracaoRN, que
 * valida md_ia_adm_integracao_url_consultar. O banco e a sessão são test doubles.
 */
#[CoversClass(IaIntegracao::class)]
final class IaIntegracaoTest extends BaseTest
{
    protected function tearDown(): void
    {
        unset($_GET['acao_ajax']);
        parent::tearDown();
    }

    /**
     * @param array<string, string> $arrGet
     * @param array<string, string> $arrPost
     */
    #[DataProvider('telasDoChat')]
    public function testMontarBotaoChatIAExibeOChatSomenteNasTelasIndicadasNaUrl(array $arrGet, array $arrPost, bool $bolChatEsperado): void
    {
        $this->objBanco->responder('/FROM md_ia_adm_config_assist_ia\b/', [['sinexibirfuncionalidade' => 'S']]);
        // O chat lê limites de tamanho na infra_parametro; qualquer número positivo basta para montá-lo.
        $this->objBanco->responder('/FROM infra_parametro\b/', [['valor' => '10']]);
        $arrGetAnterior = $_GET;
        $_GET = $arrGet;
        $_POST = $arrPost;
        // O hook inclui o JavaScript do chat por caminho relativo à pasta web do SEI, como na requisição real.
        $strPastaAnterior = getcwd();
        chdir('/opt/sei/web');
        $numNivelBuffer = ob_get_level();
        ob_start();

        try {
            $strChat = (new IaIntegracao())->montarBotaoChatIA();
        } finally {
            while (ob_get_level() > $numNivelBuffer) {
                ob_end_clean();
            }
            chdir($strPastaAnterior);
            $_GET = $arrGetAnterior;
        }
        self::assertSame($bolChatEsperado, $strChat !== null);
    }

    /** @return iterable<string, array{array<string, string>, array<string, string>, bool}> */
    public static function telasDoChat(): iterable
    {
        yield 'controle de processos na URL' => [['acao' => 'procedimento_controlar'], [], true];
        yield 'controle de processos so no POST' => [[], ['acao' => 'procedimento_controlar'], false];
        yield 'tela fora da lista do chat' => [['acao' => 'usuario_listar'], [], false];
        yield 'acao ausente' => [[], [], false];
    }

    #[DataProvider('perfis')]
    public function testBuscaOperacaoAjaxValidaAPermissaoDeConsultaDaUrlDaIntegracao(bool $bolPermitido, string $strMensagemEsperada): void
    {
        if (!$bolPermitido) {
            $this->objSessao->negarPermissao('md_ia_adm_integracao_url_consultar');
        }
        $this->objBanco->responder('/FROM md_ia_adm_integracao\b/', [['operacaowsdl' => 'https://servidor-ia.exemplo']]);
        $this->objBanco->responder('/FROM md_ia_adm_url_integracao\b/', [['url' => '/openapi.json']]);
        $_GET['acao_ajax'] = 'md_ia_integracao_busca_operacao_ajax';
        $_POST = ['funcionalidade' => MdIaAdmIntegFuncionRN::$ID_FUNCIONALIDADE_INTERFACE_LLM, 'urlServico' => 'endereco-invalido', 'tipoWs' => 'REST', 'tipoRequisicao' => 'GET'];

        $objExcecao = self::capturarInfraException(fn() => (new IaIntegracao())->processarControladorAjax('md_ia_integracao_busca_operacao_ajax'));

        self::assertStringContainsString($strMensagemEsperada, InfraException::inspecionar($objExcecao));
    }

    /** @return iterable<string, array{bool, string}> */
    public static function perfis(): iterable
    {
        yield 'sem permissao de consultar a url' => [false, 'Acesso negado a este recurso (md_ia_adm_integracao_url_consultar)'];
        yield 'com permissao de consultar a url' => [true, 'do WebService inv'];
    }

    #[DataProvider('logsDoAssistente')]
    public function testAjaxDeLogDoAssistenteExigePermissaoDoChat(string $strAcaoAjax, bool $bolPermitido, string $strMensagemEsperada): void
    {
        if (!$bolPermitido) {
            $this->objSessao->negarPermissao('md_ia_adm_config_assist_ia_consultar');
        }
        // A URL do Servidor de IA negada interrompe a funcao antes do exit do AJAX.
        $this->objSessao->negarPermissao('md_ia_adm_integracao_url_consultar');
        $_GET['acao_ajax'] = $strAcaoAjax;
        $_POST = ['protocolo' => 'false', 'tokensEnviados' => '1', 'janelaContexto' => '1', 'quantidadeArquivos' => '1'];

        $objExcecao = self::capturarInfraException(fn() => (new IaIntegracao())->processarControladorAjax($strAcaoAjax));

        self::assertStringContainsString($strMensagemEsperada, InfraException::inspecionar($objExcecao));
    }

    /** @return iterable<string, array{string, bool, string}> */
    public static function logsDoAssistente(): iterable
    {
        foreach (['md_ia_gera_log_excedeu_limite_janela_contexto_ajax', 'md_ia_gera_log_arquivo_prejudicial_ajax'] as $strAcaoAjax) {
            yield $strAcaoAjax . ' sem permissao do chat' => [$strAcaoAjax, false, 'Acesso negado a este recurso (md_ia_adm_config_assist_ia_consultar)'];
            yield $strAcaoAjax . ' com permissao do chat' => [$strAcaoAjax, true, 'Acesso negado a este recurso (md_ia_adm_integracao_url_consultar)'];
        }
    }

    #[DataProvider('valoresDoParametroDoSwagger')]
    public function testDocumentacaoDaApiSoEPublicadaComParametroDeAutorizacaoIgualAUm(?string $strValor, bool $bolPublicadaEsperada): void
    {
        // Arrange
        if ($strValor !== null) {
            $this->objBanco->responder('/FROM infra_parametro\b/', [['valor' => $strValor]], ['MODULO_IA_AUTORIZAR_SWAGGER']);
        }
        $objVerificar = new ReflectionMethod(IaIntegracao::class, 'verificarPermitirSwagger');

        // Act
        $bolPublicada = $objVerificar->invoke(new IaIntegracao());

        // Assert
        self::assertSame($bolPublicadaEsperada, $bolPublicada);
    }

    /** @return iterable<string, array{?string, bool}> */
    public static function valoresDoParametroDoSwagger(): iterable
    {
        yield 'parâmetro igual a 1' => ['1', true];
        yield 'parâmetro ausente' => [null, false];
        yield 'parâmetro vazio' => ['', false];
        yield 'parâmetro igual a 0' => ['0', false];
        yield 'espaço antes do 1' => [' 1', false];
        yield 'zero à esquerda' => ['01', false];
        yield 'decimal' => ['1.0', false];
        yield 'texto S' => ['S', false];
    }

    #[DataProvider('trechosDaEspecificacao')]
    public function testEspecificacaoDaApiEEntregueEmUtf8ComOsEndpointsDoWebService(string $strTrecho): void
    {
        // Arrange
        $objMontar = new ReflectionMethod(IaIntegracao::class, 'montarEspecificacaoSwagger');

        // Act
        $strEspecificacao = $objMontar->invoke(null);

        // Assert
        self::assertTrue(mb_check_encoding($strEspecificacao, 'UTF-8'));
        self::assertStringContainsString($strTrecho, $strEspecificacao);
    }

    /** @return iterable<string, array{string}> */
    public static function trechosDaEspecificacao(): iterable
    {
        yield 'versão do OpenAPI' => ['"openapi": "3.0.0"'];
        yield 'endpoint de consulta de documento' => ['/md_ia_consulta_documento'];
        yield 'texto acentuado convertido para UTF-8' => [mb_convert_encoding('não', 'UTF-8', 'ISO-8859-1')];
    }
}
