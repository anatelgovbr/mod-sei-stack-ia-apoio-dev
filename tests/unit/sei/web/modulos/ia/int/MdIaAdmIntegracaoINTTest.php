<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo IA não está na ConfiguracaoSEI.php dos testes; carrega as classes dele sob demanda.
spl_autoload_register(static function (string $strClasse): void {
    foreach (['dto', 'rn', 'bd', 'int'] as $strPasta) {
        $strArquivo = '/opt/sei/web/modulos/ia/' . $strPasta . '/' . $strClasse . '.php';
        if (is_file($strArquivo)) {
            require_once $strArquivo;
            return;
        }
    }
});

/**
 * Mapeamento de Integrações sem o tratamento reversível de token (base64 com strrev), que não protegia o
 * valor gravado (relatório AWS B1).
 */
#[CoversClass(MdIaAdmIntegracaoINT::class)]
final class MdIaAdmIntegracaoINTTest extends BaseTest
{
    #[DataProvider('metodosRemovidos')]
    public function testIntegracaoNaoOfereceTratamentoReversivelDeToken(string $strMetodo): void
    {
        $objClasse = new ReflectionClass(MdIaAdmIntegracaoINT::class);

        $bolExiste = $objClasse->hasMethod($strMetodo);

        self::assertFalse($bolExiste);
    }

    /** @return iterable<string, array{string}> */
    public static function metodosRemovidos(): iterable
    {
        yield 'codificacao e decodificacao do token' => ['gerenciaDadosRestritos'];
        yield 'consulta REST com cabecalhos confidenciais' => ['executarConsultaREST'];
    }

    #[DataProvider('arquivosDaIntegracao')]
    public function testArquivosDaIntegracaoNaoGravamTokenReversivel(string $strArquivo): void
    {
        $strConteudo = (string)file_get_contents('/opt/sei/web/modulos/ia/' . $strArquivo);

        $numOcorrencias = preg_match_all('/strrev\s*\(|TokenAut|setStrTokenAutenticacao/', $strConteudo);

        self::assertSame(0, $numOcorrencias);
    }

    /** @return iterable<string, array{string}> */
    public static function arquivosDaIntegracao(): iterable
    {
        yield 'pagina de cadastro' => ['md_ia_adm_integracao_cadastro.php'];
        yield 'javascript do cadastro' => ['md_ia_adm_integracao_cadastro_js.php'];
        yield 'classe INT' => ['int/MdIaAdmIntegracaoINT.php'];
    }

    #[DataProvider('chamadasDeTesteDaIntegracao')]
    public function testValidarIntegracaoSoChamaHttpParaQuemAdministraAIntegracao(array $arrRecursosNegados, string $strUrlServico, string $strEsperado): void
    {
        foreach ($arrRecursosNegados as $strRecurso) {
            $this->objSessao->negarPermissao($strRecurso);
        }
        $this->objBanco->responder('/FROM md_ia_adm_url_integracao\b/', [['url' => '/openapi.json']]);
        $arrPost = [
            'urlServico' => $strUrlServico,
            'tipoWs' => 'REST',
            'tipoRequisicao' => 'GET',
            'funcionalidade' => MdIaAdmIntegFuncionRN::$ID_FUNCIONALIDADE_INTELIGENCIA_ARTIFICIAL,
        ];

        try {
            MdIaAdmIntegracaoINT::getDadosServicoREST($arrPost);
            $strResultado = 'chamada executada';
        } catch (InfraException $e) {
            $strResultado = match (true) {
                str_contains($e->getMessage(), 'Acesso negado') => 'acesso negado',
                str_contains($e->getMessage(), 'WebService inv') => 'endereco recusado',
                default => 'chamada executada',
            };
        }

        self::assertSame($strEsperado, $strResultado);
    }

    /** @return iterable<string, array{list<string>, string, string}> */
    public static function chamadasDeTesteDaIntegracao(): iterable
    {
        $arrSemRecursos = ['md_ia_adm_integracao_cadastrar', 'md_ia_adm_integracao_alterar', 'md_ia_adm_config_assistente_ia'];
        yield 'usuario sem recurso de administrar a integracao' => [$arrSemRecursos, 'http://127.0.0.1:1', 'acesso negado'];
        yield 'administrador da configuracao do assistente' => [['md_ia_adm_integracao_cadastrar', 'md_ia_adm_integracao_alterar'], 'http://127.0.0.1:1', 'chamada executada'];
        yield 'endereco http' => [[], 'http://127.0.0.1:1', 'chamada executada'];
        yield 'endereco https' => [[], 'https://127.0.0.1:1', 'chamada executada'];
        yield 'esquema file' => [[], 'file:///etc', 'endereco recusado'];
        yield 'esquema ftp' => [[], 'ftp://127.0.0.1:1', 'endereco recusado'];
        yield 'esquema gopher' => [[], 'gopher://127.0.0.1:1', 'endereco recusado'];
    }
}
