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
 * Acesso a processo e documento sigiloso pelo Assistente IA: a pesquisa de protocolo do SEI confere a
 * credencial do usuário na unidade (TAP_AUTORIZADO). O banco e a sessão são test doubles.
 */
#[CoversClass(MdIaRecursoRN::class)]
final class MdIaRecursoRNTest extends BaseTest
{
    private const ID_PROCESSO = 20;
    private const ID_DOCUMENTO = 10;
    private const ID_UNIDADE = 110000001;

    private mixed $varModulosAnterior;

    protected function setUp(): void
    {
        parent::setUp();
        // O bootstrap carrega o SEI.php dentro de uma função do PHPUnit, e o $SEI_MODULOS não fica global.
        $this->varModulosAnterior = $GLOBALS['SEI_MODULOS'] ?? null;
        $GLOBALS['SEI_MODULOS'] = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['SEI_MODULOS'] = $this->varModulosAnterior;
        parent::tearDown();
    }

    #[DataProvider('credenciaisProcesso')]
    public function testPossuiAcessoProcessoConfereCredencialDoUsuarioNoSigiloso(array $arrLinhasProtocolo, array $arrLinhasAcesso, bool $bolEsperado): void
    {
        $this->programarBanco($arrLinhasProtocolo, $arrLinhasAcesso);

        $bolAcesso = MdIaRecursoRN::possuiAcessoProcesso(self::ID_PROCESSO);

        self::assertSame($bolEsperado, $bolAcesso);
    }

    /** @return iterable<string, array{list<array<string, mixed>>, list<array<string, mixed>>, bool}> */
    public static function credenciaisProcesso(): iterable
    {
        yield 'processo sigiloso com credencial do usuario' => [[self::linhaProcessoSigiloso()], [self::linhaCredencial()], true];
        yield 'processo sigiloso sem credencial do usuario' => [[self::linhaProcessoSigiloso()], [], false];
        yield 'processo inexistente' => [[], [], false];
    }

    #[DataProvider('credenciaisDocumento')]
    public function testVerificarSelecaoDocumentoAlvoConfereCredencialNoDocumentoSigiloso(array $arrLinhasAcesso, bool $bolEsperado): void
    {
        $this->programarBanco([self::linhaDocumentoSigiloso()], $arrLinhasAcesso);
        $objDocumentoDTO = new DocumentoDTO();
        $objDocumentoDTO->setDblIdDocumento(self::ID_DOCUMENTO);
        $objDocumentoDTO->setStrStaEstadoProtocolo(ProtocoloRN::$TE_NORMAL);
        $objDocumentoDTO->setNumIdUnidadeGeradoraProtocolo(self::ID_UNIDADE);
        $objDocumentoDTO->setStrSinPublicado('N');
        $objDocumentoDTO->setStrSinAssinado('N');

        $bolSelecionavel = MdIaRecursoRN::verificarSelecaoDocumentoAlvo($objDocumentoDTO);

        self::assertSame($bolEsperado, $bolSelecionavel);
    }

    /** @return iterable<string, array{list<array<string, mixed>>, bool}> */
    public static function credenciaisDocumento(): iterable
    {
        yield 'documento sigiloso da unidade com credencial do usuario no processo' => [[self::linhaCredencial()], true];
        yield 'documento sigiloso da unidade sem credencial do usuario no processo' => [[], false];
    }

    #[DataProvider('permissoesDoUsuario')]
    public function testRetornarUrlApiExigeSoAConsultaDaUrlDaIntegracao(array $arrRecursosNegados, ?string $strUrlEsperada): void
    {
        foreach ($arrRecursosNegados as $strRecurso) {
            $this->objSessao->negarPermissao($strRecurso);
        }
        $this->objBanco->responder('/FROM md_ia_adm_integracao\b/', [['operacaowsdl' => 'https://servidor-ia.exemplo']]);
        $this->objBanco->responder('/FROM md_ia_adm_url_integracao\b/', [['url' => '/recomendacao']]);

        try {
            $varResultado = (new MdIaRecursoRN())->retornarUrlApi()['urlBase'];
        } catch (InfraException $e) {
            $varResultado = null;
        }

        self::assertSame($strUrlEsperada, $varResultado);
        self::assertContains('md_ia_adm_integracao_url_consultar', $this->objSessao->arrRecursosValidados);
        self::assertNotContains('md_ia_adm_integracao_consultar', $this->objSessao->arrRecursosValidados);
    }

    /** @return iterable<string, array{list<string>, ?string}> */
    public static function permissoesDoUsuario(): iterable
    {
        yield 'usuario basico sem consulta da integracao' => [['md_ia_adm_integracao_consultar'], 'https://servidor-ia.exemplo'];
        yield 'administrador' => [[], 'https://servidor-ia.exemplo'];
        yield 'usuario sem a consulta da url do servidor de IA' => [['md_ia_adm_integracao_url_consultar'], null];
    }

    /**
     * @param list<array<string, mixed>> $arrLinhasProtocolo
     * @param list<array<string, mixed>> $arrLinhasAcesso
     */
    private function programarBanco(array $arrLinhasProtocolo, array $arrLinhasAcesso): void
    {
        $this->objBanco->responder('/FROM infra_parametro\b/', [
            ['nome' => 'SEI_HABILITAR_MOVER_DOCUMENTO', 'valor' => '0'],
            ['nome' => 'ID_SERIE_OUVIDORIA', 'valor' => '0'],
        ]);
        $this->objBanco->responder('/FROM acesso\b/', $arrLinhasAcesso);
        $this->objBanco->responder('/FROM protocolo\b/', $arrLinhasProtocolo);
    }

    /** @return array<string, mixed> */
    private static function linhaCredencial(): array
    {
        return ['idprotocolo' => self::ID_PROCESSO, 'statipo' => AcessoRN::$TA_CREDENCIAL_PROCESSO];
    }

    /** @return array<string, mixed> */
    private static function linhaProcessoSigiloso(): array
    {
        return self::linhaProtocolo(self::ID_PROCESSO, ProtocoloRN::$TP_PROCEDIMENTO, null);
    }

    /** @return array<string, mixed> */
    private static function linhaDocumentoSigiloso(): array
    {
        return self::linhaProtocolo(self::ID_DOCUMENTO, ProtocoloRN::$TP_DOCUMENTO_GERADO, self::ID_PROCESSO);
    }

    /** @return array<string, mixed> */
    private static function linhaProtocolo(int $numIdProtocolo, string $strStaProtocolo, ?int $numIdProcesso): array
    {
        return [
            'idprotocolo' => $numIdProtocolo,
            'idprotocolofederacao' => null,
            'protocoloformatado' => '00000.000001/2026-00',
            'idusuariogerador' => 100000001,
            'idorgaounidadegeradora' => 0,
            'idunidadegeradora' => self::ID_UNIDADE,
            'siglaunidadegeradora' => 'TESTE',
            'descricaounidadegeradora' => 'Unidade de teste',
            'siglausuariogerador' => 'teste',
            'nomeusuariogerador' => 'Teste',
            'geracao' => '2026-11-11',
            'staprotocolo' => $strStaProtocolo,
            'staestado' => ProtocoloRN::$TE_NORMAL,
            'descricao' => null,
            'stanivelacessoglobal' => ProtocoloRN::$NA_SIGILOSO,
            'stanivelacessolocal' => ProtocoloRN::$NA_SIGILOSO,
            'idhipoteselegal' => null,
            'stagrausigilo' => null,
            'sineliminado' => 'N',
            'idtipoprocedimentoprocedimento' => 1,
            'nometipoprocedimentoprocedimento' => 'Tipo de teste',
            'iddocumentoedocdocumento' => null,
            'stadocumentodocumento' => 'I',
            'idseriedocumento' => 1,
            'idtipoformulariodocumento' => null,
            'nomeseriedocumento' => 'Despacho',
            'numerodocumento' => null,
            'idprocedimentodocumentoprocedimento' => $numIdProcesso,
            'idtipoprocedimentodocumento' => 1,
            'nometipoprocedimentodocumento' => 'Tipo de teste',
            'protocoloformatadoprocedimentodocumento' => '00000.000001/2026-00',
            'idtipoconferenciadocumento' => null,
            'sinarquivamentodocumento' => 'N',
            'idprocedimentodocumento' => $numIdProcesso,
            'nomearvoredocumento' => null,
            'sinbloqueadodocumento' => 'N',
        ];
    }
}
