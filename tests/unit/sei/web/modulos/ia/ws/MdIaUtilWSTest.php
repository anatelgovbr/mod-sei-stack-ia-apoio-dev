<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/ia/rn/MdIaClassMetaOdsRN.php';
require_once '/opt/sei/web/modulos/ia/ws/MdIaUtilWS.php';
require_once '/opt/sei/web/modulos/ia/ws/IaWS.php';

/**
 * Autenticação do web service do SEI IA: só o Usuario_IA, com a chave do serviço consultarDocumentoExternoIA,
 * e a operação Consultar Documento cadastrada, sem conferir o endereço de origem, que o SEI 6.0 retirou dos serviços.
 * O banco e a sessão são test doubles.
 */
#[CoversClass(MdIaUtilWS::class)]
final class MdIaUtilWSTest extends BaseTest
{
    private const ID_USUARIO_IA = 60;
    private const ID_SERVICO = 62;
    private const CHAVE = 'a1b2c3d40123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';
    private const CHAVE_ERRADA = 'a1b2c3d4ffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffff';

    /** @var array<string, mixed> */
    private array $arrServidorAnterior;

    protected function setUp(): void
    {
        parent::setUp();
        $this->arrServidorAnterior = $_SERVER;
        $_SERVER['REMOTE_ADDR'] = '10.0.0.5';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->arrServidorAnterior;
        parent::tearDown();
    }

    #[DataProvider('credenciais')]
    public function testVerificarCredencialServicoIAAceitaSomenteUsuarioServicoEOperacaoDoIA(string $strIdUsuarioParametro, bool $bolServicoExiste, string $strChave, bool $bolOperacao, string $strSinServidor, ?string $strServidor, ?int $numCodigoEsperado): void
    {
        $this->programarBanco($strIdUsuarioParametro, $bolServicoExiste, $bolOperacao, $strSinServidor, $strServidor);

        $arrErro = $this->verificar($strChave);

        self::assertSame($numCodigoEsperado, $arrErro === null ? null : $arrErro['codigo']);
    }

    /** @return iterable<string, array{string, bool, string, bool, string, ?string, ?int}> */
    public static function credenciais(): iterable
    {
        yield 'Usuario_IA com a chave do servico' => [(string)self::ID_USUARIO_IA, true, self::CHAVE, true, 'N', null, null];
        yield 'sistema que nao e o Usuario_IA' => ['61', true, self::CHAVE, true, 'N', null, 401];
        yield 'parametro do Usuario_IA ausente' => ['', true, self::CHAVE, true, 'N', null, 401];
        yield 'chave errada' => [(string)self::ID_USUARIO_IA, true, self::CHAVE_ERRADA, true, 'N', null, 401];
        yield 'servico consultarDocumentoExternoIA nao encontrado' => [(string)self::ID_USUARIO_IA, false, self::CHAVE, true, 'N', null, 401];
        yield 'servico sem a operacao Consultar Documento' => [(string)self::ID_USUARIO_IA, true, self::CHAVE, false, 'N', null, 403];
        yield 'opcao Endereco marcada no SEI 5 nao restringe a origem' => [(string)self::ID_USUARIO_IA, true, self::CHAVE, true, 'S', '10.9.9.9', null];
    }

    #[DataProvider('servicoDoIA')]
    public function testVerificarCredencialServicoIAConsultaSomenteOServicoDoIA(string $strIdentificacao): void
    {
        $this->programarBanco((string)self::ID_USUARIO_IA, true, true, 'N', null);

        $this->verificar(self::CHAVE);

        $arrValoresServico = [];
        foreach ($this->objBanco->arrConsultas as $arrConsulta) {
            if (preg_match('/FROM servico\b/', $arrConsulta['sql'])) {
                $arrValoresServico = array_merge($arrValoresServico, self::listarValoresLigados($arrConsulta));
            }
        }
        self::assertContains($strIdentificacao, $arrValoresServico);
    }

    /** @return iterable<string, array{string}> */
    public static function servicoDoIA(): iterable
    {
        yield 'servico criado pelo instalador' => ['consultarDocumentoExternoIA'];
    }

    /**
     * @return array{mensagem: string, codigo: int}|null
     */
    private function verificar(string $strChave): ?array
    {
        return (new ReflectionMethod(IaWS::class, 'verificarCredencialServicoIA'))->invoke(new IaWS(), 'Usuario_IA', $strChave);
    }

    private function programarBanco(string $strIdUsuarioParametro, bool $bolServicoExiste, bool $bolOperacao, string $strSinServidor, ?string $strServidor): void
    {
        $this->objBanco->responder('/FROM infra_parametro\b/', $strIdUsuarioParametro === '' ? [] : [
            ['nome' => MdIaClassMetaOdsRN::$MODULO_IA_ID_USUARIO_SISTEMA, 'valor' => $strIdUsuarioParametro],
        ]);
        $this->objBanco->responder('/FROM usuario\b/', [['idusuario' => self::ID_USUARIO_IA]]);
        $this->objBanco->responder('/FROM operacao_servico\b/', $bolOperacao ? [['idservico' => self::ID_SERVICO]] : []);
        $this->objBanco->responder('/FROM servico\b/', !$bolServicoExiste ? [] : [[
            'idservico' => self::ID_SERVICO,
            'identificacao' => 'consultarDocumentoExternoIA',
            'siglausuario' => 'Usuario_IA',
            'idusuario' => self::ID_USUARIO_IA,
            'servidor' => $strServidor,
            'sinlinkexterno' => 'N',
            'idcontatousuario' => 1,
            'chaveacesso' => (new InfraBcrypt(4))->hash(md5(substr(self::CHAVE, 8))),
            'sinservidor' => $strSinServidor,
            'sinchaveacesso' => 'S',
        ]]);
    }

    /**
     * @param array<string, string> $arrServidor
     * @param array<string, string> $arrParametros
     */
    #[DataProvider('origensDaChave')]
    public function testChaveDeAcessoVemDoAuthorizationBearerEDaUrlSoNaTransicao(array $arrServidor, array $arrParametros, ?string $strEsperada): void
    {
        // Arrange
        unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION'], $_SERVER['HTTP_X_IDENTIFICACAO_SERVICO']);
        $_SERVER = array_merge($_SERVER, $arrServidor);
        $objLer = new ReflectionMethod(MdIaUtilWS::class, 'lerIdentificacaoServico');

        // Act
        $strChave = $objLer->invoke(new IaWS(), $arrParametros);

        // Assert
        self::assertSame($strEsperada, $strChave);
    }

    /** @return iterable<string, array{array<string, string>, array<string, string>, ?string}> */
    public static function origensDaChave(): iterable
    {
        yield 'chave só no Authorization Bearer' => [['HTTP_AUTHORIZATION' => 'Bearer ' . self::CHAVE], [], self::CHAVE];
        yield 'esquema bearer em minúsculas' => [['HTTP_AUTHORIZATION' => 'bearer ' . self::CHAVE], [], self::CHAVE];
        yield 'Authorization repassado pelo Apache como REDIRECT_HTTP_AUTHORIZATION' => [['REDIRECT_HTTP_AUTHORIZATION' => 'Bearer ' . self::CHAVE], [], self::CHAVE];
        yield 'chave só na URL, durante a transição' => [[], ['IdentificacaoServico' => self::CHAVE], self::CHAVE];
        yield 'Authorization prevalece sobre a URL' => [['HTTP_AUTHORIZATION' => 'Bearer ' . self::CHAVE], ['IdentificacaoServico' => self::CHAVE_ERRADA], self::CHAVE];
        yield 'Bearer inválido não recorre à URL' => [['HTTP_AUTHORIZATION' => 'Bearer invalida'], ['IdentificacaoServico' => self::CHAVE], 'invalida'];
        yield 'Authorization vazio vale como ausente' => [['HTTP_AUTHORIZATION' => ''], ['IdentificacaoServico' => self::CHAVE], self::CHAVE];
        yield 'outro esquema não é aceito' => [['HTTP_AUTHORIZATION' => 'Basic ' . self::CHAVE], [], null];
        yield 'cabeçalho X-Identificacao-Servico não é aceito' => [['HTTP_X_IDENTIFICACAO_SERVICO' => self::CHAVE], [], null];
        yield 'sem chave' => [[], [], null];
    }
}
