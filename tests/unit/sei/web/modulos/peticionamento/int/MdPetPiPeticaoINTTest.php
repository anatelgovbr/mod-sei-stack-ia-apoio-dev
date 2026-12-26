<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetPiTpProcessoDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetPiRelOrgaoDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetPiRelUnidadeDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetPiDocPrincDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetPiTpProcessoBD.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetPiRelOrgaoBD.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetPiRelUnidadeBD.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetPiDocPrincBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetPiTpProcessoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetPiRelOrgaoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetPiRelUnidadeRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetPiDocPrincRN.php';
require_once '/opt/sei/web/modulos/peticionamento/int/MdPetPiEntradaINT.php';
require_once '/opt/sei/web/modulos/peticionamento/int/MdPetPiPeticaoINT.php';

/**
 * Salvar do editor completo e do formulário do Documento Principal do Peticionamento Interno: cada seção e cada campo
 * passam pelo filtro XSS do core antes de gravar na sessão (ADR-PET-005). O banco e a sessão são test doubles; a sessão
 * guarda os atributos em memória.
 */
#[CoversClass(MdPetPiPeticaoINT::class)]
final class MdPetPiPeticaoINTTest extends BaseTest
{
    private const MSG_EDITOR = 'A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança. Revise o que está inserindo e tente novamente.';
    private const ID_TP_PROCESSO = 1;
    private const ID_SECAO = 7;
    private const NOME_SECAO = 'Corpo do Texto';
    private const ID_TIPO_FORMULARIO = 3;
    private const ID_ATRIBUTO = 11;
    private const ROTULO_ATRIBUTO = 'Observação';

    protected function setUp(): void
    {
        parent::setUp();
        // As siglas vêm do grupo SessaoSEI da configuração, que os testes não têm
        $this->objSessao = new class extends SessaoSEIFake {
            public function getStrSiglaOrgaoSistema()
            {
                return 'ORGAO';
            }

            public function getStrSiglaSistema()
            {
                return 'SEI';
            }
        };
        self::definirEstatico(SessaoSEI::class, 'instance', $this->objSessao);
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', null);
        $_SESSION = [];
        $_POST = [];
        $_FILES = [];
        self::definirEstatico(PaginaSEI::class, 'instance', null);
        parent::tearDown();
    }

    #[DataProvider('uploadsComComplementoAcusado')]
    public function testUploadInternoRecusaComplementoAntesDoArquivo(string $strCampoArquivo, string $strCampoComplemento): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');
        $_POST = [$strCampoComplemento => 'texto com setRequestHeader problema'];
        self::simularUpload($strCampoArquivo);

        $strRetorno = MdPetPiPeticaoINT::processarUploadArquivo($strCampoArquivo, 10, 'anexo', $strCampoComplemento);

        self::assertSame('ERRO#A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Complemento do Tipo de Documento. Revise o que está inserindo e tente novamente.', $strRetorno);
    }

    public static function uploadsComComplementoAcusado(): iterable
    {
        yield 'documento principal' => ['filArquivoDocPrinc', 'txtComplementoDocPrinc'];
        yield 'anexo obrigatório' => ['filArquivoAnexoObrig', 'txtComplementoAnexoObrig'];
        yield 'mais anexos' => ['filArquivoMaisAnexos', 'txtComplementoMaisAnexos'];
    }

    /**
     * RT-PET-024: o complemento colado com caractere que o SEI não aceita, enviado pelo navegador como &#NNN;, é recusado
     * antes do arquivo.
     */
    #[DataProvider('uploadsComComplementoAcusado')]
    public function testUploadInternoRecusaComplementoComCaractereNaoAceitoAntesDoArquivo(string $strCampoArquivo, string $strCampoComplemento): void
    {
        // Arrange
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');
        $_POST = [$strCampoComplemento => 'Procurac&#807;a&#771;o e alterac&#807;a&#771;o contratual 26'];
        self::simularUpload($strCampoArquivo);

        // Act
        $strRetorno = MdPetPiPeticaoINT::processarUploadArquivo($strCampoArquivo, 10, 'anexo', $strCampoComplemento);

        // Assert
        self::assertSame('ERRO#O campo "Complemento do Tipo de Documento" contém caracteres que o SEI não aceita. Tente digitar em vez de copiar e colar.', $strRetorno);
    }

    /** Arquivo de 1 byte e upload simulado que devolve erro: o teste mostra se a recusa veio antes do upload. */
    private static function simularUpload(string $strCampoArquivo): void
    {
        $_FILES = [$strCampoArquivo => ['size' => 1]];
        self::definirEstatico(PaginaSEI::class, 'instance', new class extends PaginaSEI {
            public function __construct() {}
            public function processarUpload($strCampoArquivo, $strDirUpload, $bolArquivoTemporarioIdentificado = true, $bolFileInfo = false)
            {
                echo 'ERRO#upload simulado';
            }
        });
    }

    #[DataProvider('secoesAcusadas')]
    public function testSalvarEditorRecusaSecaoAcusadaSemGravarNaSessao(string $strNivel, string $strHtml): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $this->responderDocPrincipalGerado();

        $e = self::capturarInfraException(fn() => MdPetPiPeticaoINT::salvarEditorCompletoDocPrincipal(self::ID_TP_PROCESSO, self::montarRequisicao($strHtml)));

        self::assertSame([self::MSG_EDITOR], self::listarValidacoes($e));
        self::assertFalse($this->objSessao->isSetAtributo(MdPetPiPeticaoINT::obterAtributoConteudoDocPrincipal(self::ID_TP_PROCESSO)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function secoesAcusadas(): iterable
    {
        yield 'termo da lista básica no nível B' => ['B', '<p>Registro: document.cookie</p>'];
        yield 'tag form no nível A' => ['A', '<form><p>Trecho</p></form>'];
    }

    #[DataProvider('secoesAceitas')]
    public function testSalvarEditorGravaSecaoQueOFiltroNaoAcusa(string $strNivel, string $strHtml): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $this->responderDocPrincipalGerado();

        $arrRetorno = MdPetPiPeticaoINT::salvarEditorCompletoDocPrincipal(self::ID_TP_PROCESSO, self::montarRequisicao($strHtml));

        self::assertSame(['versao' => 1], $arrRetorno);
        self::assertSame(
            ['versao' => 1, 'secoes' => [self::NOME_SECAO => $strHtml]],
            $this->objSessao->getAtributo(MdPetPiPeticaoINT::obterAtributoConteudoDocPrincipal(self::ID_TP_PROCESSO))
        );
    }

    /** @return iterable<string, array{string, string}> */
    public static function secoesAceitas(): iterable
    {
        yield 'texto comum no nível A' => ['A', '<p>Solicito a abertura do processo.</p>'];
        yield 'nível N desliga a verificação' => ['N', '<p>Registro: document.cookie</p>'];
    }

    #[DataProvider('camposFormularioAcusados')]
    public function testSalvarFormularioRecusaCampoAcusadoSemGravarNaSessao(string $strNivel, string $strValor): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $this->responderFormularioComCampoDeTexto();
        $_POST = ['txtAtributo' . self::ID_ATRIBUTO => $strValor];

        $e = self::capturarInfraException(fn() => MdPetPiPeticaoINT::salvarFormularioDocPrincipal(self::ID_TP_PROCESSO, self::ID_TIPO_FORMULARIO));

        self::assertSame(['A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo "' . self::ROTULO_ATRIBUTO . '". Revise o que está inserindo e tente novamente.'], self::listarValidacoes($e));
        self::assertFalse($this->objSessao->isSetAtributo(MdPetPiPeticaoINT::obterAtributoConteudoDocPrincipal(self::ID_TP_PROCESSO)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function camposFormularioAcusados(): iterable
    {
        yield 'tag script no nível A' => ['A', '<script>alert(1)</script>'];
        yield 'termo da lista básica no nível B' => ['B', 'Registro: document.cookie'];
    }

    #[DataProvider('camposFormularioAceitos')]
    public function testSalvarFormularioGravaCampoQueOFiltroNaoAcusa(string $strNivel, string $strValor): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $this->responderFormularioComCampoDeTexto();
        $_POST = ['txtAtributo' . self::ID_ATRIBUTO => $strValor];

        MdPetPiPeticaoINT::salvarFormularioDocPrincipal(self::ID_TP_PROCESSO, self::ID_TIPO_FORMULARIO);

        $arrFormulario = $this->objSessao->getAtributo(MdPetPiPeticaoINT::obterAtributoConteudoDocPrincipal(self::ID_TP_PROCESSO));
        self::assertSame([self::ID_ATRIBUTO => $strValor], $arrFormulario['valores']);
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
        $arrCampo = ['idatributo' => self::ID_ATRIBUTO, 'nome' => 'observacao', 'rotulo' => self::ROTULO_ATRIBUTO, 'sinobrigatorio' => 'N', 'statipo' => AtributoRN::$TA_TEXTO_SIMPLES, 'tamanho' => 250];
        $this->objBanco->responder('/ FROM atributo .*sta_tipo IN/s', []);
        $this->objBanco->responder('/ FROM atributo .*id_atributo\s*=/s', [$arrCampo]);
        $this->objBanco->responder('/ FROM atributo /', [$arrCampo]);
    }

    /**
     * Tipo de Processo disponível na unidade, com Documento Principal Gerado cujo modelo tem uma seção editável.
     */
    private function responderDocPrincipalGerado(): void
    {
        $this->objBanco->responder('/ FROM md_pet_pi_tp_processo /', [['idmdpetpitpprocesso' => self::ID_TP_PROCESSO, 'idtipoprocedimento' => 10]]);
        $this->objBanco->responder('/ FROM tipo_procedimento /', [['idtipoprocedimento' => 10]]);
        $this->objBanco->responder('/ FROM rel_tipo_procedimento_assunto /', [['idtipoprocedimento' => 10]]);
        $this->objBanco->responder('/ FROM md_pet_pi_doc_princ /', [['idmdpetpitpprocesso' => self::ID_TP_PROCESSO, 'idserie' => 20, 'staaplicabilidade' => MdPetPiTpProcessoRN::$DOC_GERADO]]);
        $this->objBanco->responder('/ FROM serie /', [['idmodelo' => 5]]);
        $this->objBanco->responder('/ FROM secao_modelo /', [[
            'idsecaomodelo' => self::ID_SECAO, 'idmodelo' => 5, 'nome' => self::NOME_SECAO, 'sinsomenteleitura' => 'N',
            'sinassinatura' => 'N', 'sincabecalho' => 'N', 'sinrodape' => 'N', 'sinprincipal' => 'S',
        ]]);
    }

    /** Corpo do Salvar do editor completo, como o InfraRest entrega depois de decodificar o JSON */
    private static function montarRequisicao(string $strHtml): object
    {
        return json_decode(json_encode(['secoesConteudo' => [['nome' => EditorCk5RN::PREFIXO_SECAO_CONTEUDO . self::ID_SECAO, 'html' => $strHtml]]]));
    }
}
