<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo não está na ConfiguracaoSEI dos testes: o diretório entra no autoload da InfraPHP só aqui.
infraAdicionarPath('/opt/sei/web/modulos/pesquisa');

require_once '/opt/sei/web/modulos/pesquisa/PesquisaIntegracao.php';
require_once '/opt/sei/web/modulos/pesquisa/dto/MdPesqParametroPesquisaDTO.php';
require_once '/opt/sei/web/modulos/pesquisa/bd/MdPesqParametroPesquisaBD.php';
require_once '/opt/sei/web/modulos/pesquisa/rn/MdPesqParametroPesquisaRN.php';

/**
 * Herança de sigilo na Pesquisa Pública: o processo anexado só fica restrito quando o próprio processo principal
 * é restrito (nível local), e não quando o principal apenas contém documento restrito (nível global).
 * O banco e a sessão são test doubles.
 */
#[CoversClass(PesquisaIntegracao::class)]
final class PesquisaIntegracaoTest extends BaseTest
{
    private const PRINCIPAL_PUBLICO_COM_DOCUMENTO_RESTRITO = ['stanivelacessolocal' => '0', 'stanivelacessoglobal' => '1'];
    private const PRINCIPAL_RESTRITO = ['stanivelacessolocal' => '1', 'stanivelacessoglobal' => '1'];
    private const CONTEUDO = '<p>conteudo</p>';
    private const PRINCIPAL_PUBLICO = ['stanivelacessolocal' => '0', 'stanivelacessoglobal' => '0'];

    protected function tearDown(): void
    {
        self::definirEstatico(ConfiguracaoSEI::class, 'instance', null);
        parent::tearDown();
    }

    /**
     * @param list<array<string, mixed>> $arrAnexadores
     * @param list<array<string, mixed>> $arrPrincipal
     */
    #[DataProvider('anexacoes')]
    public function testAnexadoSoHerdaRestricaoDoNivelLocalDoPrincipal(array $arrAnexadores, array $arrPrincipal, bool $bolEsperado): void
    {
        $this->objBanco->responder('/ FROM rel_protocolo_protocolo\b/', $arrAnexadores);
        $this->objBanco->responder('/ FROM protocolo\b/', $arrPrincipal);

        $bolRestrito = PesquisaIntegracao::isAnexadoAProcessoRestrito(20);

        self::assertSame($bolEsperado, $bolRestrito);
    }

    /** @return iterable<string, array{list<array<string, mixed>>, list<array<string, mixed>>, bool}> */
    public static function anexacoes(): iterable
    {
        $arrAnexador = [['idprotocolo1' => 10]];

        yield 'principal público com documento restrito' => [$arrAnexador, [self::PRINCIPAL_PUBLICO_COM_DOCUMENTO_RESTRITO], false];
        yield 'principal restrito' => [$arrAnexador, [self::PRINCIPAL_RESTRITO], true];
        yield 'principal público sem documento restrito' => [$arrAnexador, [self::PRINCIPAL_PUBLICO], false];
        yield 'processo não anexado' => [[], [], false];
    }

    /**
     * @param list<array<string, mixed>> $arrAnexadores
     * @param list<array<string, mixed>> $arrPrincipal
     * @param array<int, string>|null $arrEsperado
     */
    #[DataProvider('acessosAoDocumentoDoAnexado')]
    public function testAcessoAoDocumentoPublicoDoAnexadoSoHerdaRestricaoDoNivelLocalDoPrincipal(array $arrAnexadores, array $arrPrincipal, ?array $arrEsperado): void
    {
        self::ativarModuloPesquisa();
        $this->objBanco->responder('/ FROM infra_parametro\b/', [['valor' => '4.3.0']]);
        $this->objBanco->responder('/ FROM rel_protocolo_protocolo\b/', $arrAnexadores);
        $this->objBanco->responder('/^SELECT protocolo\.sta_nivel_acesso_\w+ AS \w+ FROM protocolo WHERE/', $arrPrincipal);
        $this->objBanco->responder('/ FROM documento\b/', [['iddocumento' => 30, 'idprocedimento' => 20, 'stadocumento' => 'X']]);
        $this->objBanco->responder('/ FROM protocolo\b/', [['idprotocolo' => 30, 'stanivelacessolocal' => '0', 'stanivelacessoglobal' => '1', 'staprotocolo' => 'R', 'inclusao' => '01/01/2026']]);
        $objDocumentoAPI = new DocumentoAPI();
        $objDocumentoAPI->setIdDocumento(30);
        $objDocumentoAPI->setNivelAcesso(ProtocoloRN::$NA_PUBLICO);

        $arrAcesso = (new PesquisaIntegracao())->verificarAcessoProtocolo([], [$objDocumentoAPI]);

        self::assertSame($arrEsperado, $arrAcesso);
    }

    /** @return iterable<string, array{list<array<string, mixed>>, list<array<string, mixed>>, array<int, string>|null}> */
    public static function acessosAoDocumentoDoAnexado(): iterable
    {
        $arrAnexador = [['idprotocolo1' => 10]];
        $arrPermitido = [30 => SeiIntegracao::$TAM_PERMITIDO];

        yield 'principal público com documento restrito' => [$arrAnexador, [self::PRINCIPAL_PUBLICO_COM_DOCUMENTO_RESTRITO], $arrPermitido];
        yield 'principal restrito' => [$arrAnexador, [self::PRINCIPAL_RESTRITO], null];
        yield 'processo não anexado' => [[], [], $arrPermitido];
    }

    /**
     * RF-PESQ-053: a mudança de nível de acesso, do documento ou do processo, não mexe na detecção concluída.
     */
    #[DataProvider('niveisDeAcessoComDeteccaoConcluida')]
    public function testMudarNivelDeAcessoNaoAlteraADeteccaoConcluida(string $strNivelDocumento, string $strNivelProcesso): void
    {
        $this->prepararDeteccao($strNivelDocumento, $strNivelProcesso, 'C', md5(self::CONTEUDO), false);

        (new PesquisaIntegracao())->alterarDocumento(self::montarDocumentoAPI($strNivelDocumento));

        self::assertSame([], $this->objBanco->arrComandos);
        self::assertContains('md_pesq_ctrl_dado_pess', $this->listarTabelas($this->objBanco->arrConsultas));
    }

    /** @return iterable<string, array{string, string}> */
    public static function niveisDeAcessoComDeteccaoConcluida(): iterable
    {
        yield 'documento passou a restrito' => ['1', '0'];
        yield 'documento passou a sigiloso' => ['2', '0'];
        yield 'processo passou a restrito' => ['0', '1'];
        yield 'documento voltou a público' => ['0', '0'];
    }

    /** @param list<string> $arrEsperado */
    #[DataProvider('deteccoesQueDeixaramDeValer')]
    public function testDeteccaoQueDeixouDeValerESolicitadaDeNovoSemPerderAsJustificativas(string $strNivelDocumento, string $strStatus, string $strHash, bool $bolNaFila, array $arrEsperado): void
    {
        $this->prepararDeteccao($strNivelDocumento, '0', $strStatus, $strHash, $bolNaFila);

        (new PesquisaIntegracao())->alterarDocumento(self::montarDocumentoAPI($strNivelDocumento));

        self::assertSame($arrEsperado, array_values(array_unique($this->listarTabelas($this->objBanco->arrComandos))));
    }

    /** @return iterable<string, array{string, string, string, bool, list<string>}> */
    public static function deteccoesQueDeixaramDeValer(): iterable
    {
        $strHashAtual = md5(self::CONTEUDO);
        $arrDescarte = ['md_pesq_ctrl_dado_pess'];

        yield 'restrito com conteúdo alterado' => ['1', 'C', 'hash-anterior', false, $arrDescarte];
        yield 'restrito com erro na detecção' => ['1', 'E', $strHashAtual, false, $arrDescarte];
        yield 'restrito ainda na fila' => ['1', 'C', $strHashAtual, true, ['md_pesq_fila_dado_pess', 'md_pesq_ctrl_dado_pess']];
        yield 'público com conteúdo alterado volta para a fila' => ['0', 'C', 'hash-anterior', false, ['md_pesq_fila_dado_pess']];
    }

    /**
     * RF-PESQ-054: o salvamento no editor só pede nova detecção.
     *
     * @param list<string> $arrEsperado
     */
    #[DataProvider('salvamentosNoEditor')]
    public function testSalvarNoEditorNaoExcluiAsJustificativas(string $strNivelDocumento, array $arrEsperado): void
    {
        $this->prepararDeteccao($strNivelDocumento, '0', 'C', md5(self::CONTEUDO), false);

        (new PesquisaIntegracao())->confirmarAtualizacaoConteudoDocumento(self::montarDocumentoAPI($strNivelDocumento));

        self::assertSame($arrEsperado, $this->listarTabelas($this->objBanco->arrComandos));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function salvamentosNoEditor(): iterable
    {
        yield 'público entra na fila' => ['0', ['md_pesq_fila_dado_pess']];
        yield 'restrito não entra na fila' => ['1', []];
    }

    /**
     * RF-PESQ-054: nos testes não há Serviço de Anonimização, então a detecção que chega a chamá-lo termina com erro.
     *
     * @param list<array<string, mixed>> $arrOcorrencias
     */
    #[DataProvider('processamentosDaFila')]
    public function testProcessarSoChamaOServicoQuandoPrecisaENuncaPerdeAsJustificativas(string $strHash, array $arrOcorrencias, string $strStatusEsperado): void
    {
        $this->prepararDeteccao('0', '0', 'P', $strHash, false);
        $this->objBanco->responder('/ FROM md_pesq_ocorr_dado_pess\b/', $arrOcorrencias);

        (new PesquisaIntegracao())->processarDeteccaoDadosPessoais(30);

        // O erro do serviço também vai para o log do SEI (infra_log), que não interessa aqui.
        $arrComandos = array_values(array_filter(array_map(self::lerComando(...), $this->objBanco->arrComandos), static fn(array $arrComando): bool => $arrComando['tabela'] !== 'infra_log'));
        self::assertSame(['md_pesq_ctrl_dado_pess'], array_column($arrComandos, 'tabela'));
        self::assertSame($strStatusEsperado, $arrComandos[0]['colunas']['sta_status']);
    }

    /** @return iterable<string, array{string, list<array<string, mixed>>, string}> */
    public static function processamentosDaFila(): iterable
    {
        $arrOcorrencias = [['idmdpesqocorrdadopess' => 7]];

        yield 'conteúdo igual ao da última detecção' => [md5(self::CONTEUDO), $arrOcorrencias, 'C'];
        yield 'conteúdo alterado e serviço com falha' => ['hash-anterior', $arrOcorrencias, 'E'];
        yield 'conteúdo igual, mas sem ocorrência gravada' => [md5(self::CONTEUDO), [], 'E'];
    }

    #[DataProvider('niveisSemIcone')]
    public function testAbrirAArvoreNaoExcluiADeteccaoDoDocumentoNaoPublico(string $strNivelDocumento): void
    {
        $this->prepararDeteccao($strNivelDocumento, '0', 'C', md5(self::CONTEUDO), false);
        $this->objBanco->responderAntes('/ FROM md_pesq_parametro\b/', [['valor' => 'S']]);
        $objProcedimentoAPI = new ProcedimentoAPI();
        $objProcedimentoAPI->setIdProcedimento(20);

        (new PesquisaIntegracao())->montarIconeDocumento($objProcedimentoAPI, [self::montarDocumentoAPI($strNivelDocumento)]);

        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{string}> */
    public static function niveisSemIcone(): iterable
    {
        yield 'restrito' => ['1'];
        yield 'sigiloso' => ['2'];
    }

    /**
     * RF-PESQ-027: o cancelamento guarda os falsos positivos e retira o documento do alerta; a exclusão apaga tudo.
     *
     * @param callable(PesquisaIntegracao, DocumentoAPI): void $fnEvento
     */
    #[DataProvider('eventosDeRetirada')]
    public function testSoOCancelamentoGuardaOsFalsosPositivos(callable $fnEvento, bool $bolGuarda): void
    {
        $this->prepararDeteccao('0', '0', 'C', md5(self::CONTEUDO), true);

        $fnEvento(new PesquisaIntegracao(), self::montarDocumentoAPI('0'));

        $arrTabelas = $this->listarTabelas($this->objBanco->arrComandos);
        $arrSqlOcorrencia = array_values(array_filter(array_column($this->objBanco->arrComandos, 'sql'), static fn(string $strSql): bool => str_starts_with($strSql, 'DELETE FROM md_pesq_ocorr_dado_pess ')));
        self::assertSame(!$bolGuarda, in_array('md_pesq_just_falso_pos', $arrTabelas));
        self::assertCount(1, $arrSqlOcorrencia);
        self::assertStringContainsString('id_protocolo = 30', $arrSqlOcorrencia[0]);
        self::assertSame($bolGuarda, str_contains($arrSqlOcorrencia[0], 'NOT EXISTS (SELECT 1 FROM md_pesq_just_falso_pos'));
        self::assertContains('md_pesq_ctrl_dado_pess', $arrTabelas);
        self::assertContains('md_pesq_fila_dado_pess', $arrTabelas);
    }

    /** @return iterable<string, array{callable(PesquisaIntegracao, DocumentoAPI): void, bool}> */
    public static function eventosDeRetirada(): iterable
    {
        yield 'documento cancelado' => [static fn(PesquisaIntegracao $objModulo, DocumentoAPI $objDocumentoAPI) => $objModulo->cancelarDocumento($objDocumentoAPI), true];
        yield 'documento excluído' => [static fn(PesquisaIntegracao $objModulo, DocumentoAPI $objDocumentoAPI) => $objModulo->excluirDocumento($objDocumentoAPI), false];
    }

    private function prepararDeteccao(string $strNivelDocumento, string $strNivelProcesso, string $strStatus, string $strHash, bool $bolNaFila): void
    {
        $this->objBanco->responder('/ FROM md_pesq_parametro\b/', [['valor' => MdPesqParametroPesquisaRN::$FILA_CONCLUIDA]]);
        $this->objBanco->responder('/ FROM md_pesq_ctrl_dado_pess\b/', [self::montarLinha(MdPesqCtrlDadoPessDTO::class, ['IdMdPesqCtrlDadoPess' => 5, 'IdProtocolo' => 30, 'StaStatus' => $strStatus, 'HashConteudo' => $strHash])]);
        $this->objBanco->responder('/ FROM md_pesq_fila_dado_pess\b/', $bolNaFila ? [['idmdpesqfiladadopess' => 6, 'idprotocolo' => 30]] : []);
        $this->objBanco->responder('/ FROM documento_conteudo\b/', [['conteudo' => self::CONTEUDO]]);
        $this->objBanco->responder('/ FROM documento\b/', [self::montarLinha(DocumentoDTO::class, ['IdDocumento' => 30, 'IdProcedimento' => 20, 'StaDocumento' => 'I', 'StaProtocoloProtocolo' => 'G', 'StaNivelAcessoLocalProtocolo' => $strNivelDocumento, 'StaEstadoProtocolo' => '0'])]);
        $this->objBanco->responder('/ FROM protocolo\b/', [['stanivelacessolocal' => $strNivelProcesso]]);
    }

    private static function montarDocumentoAPI(string $strNivelDocumento): DocumentoAPI
    {
        $objDocumentoAPI = new DocumentoAPI();
        $objDocumentoAPI->setIdDocumento(30);
        $objDocumentoAPI->setNivelAcesso($strNivelDocumento);

        return $objDocumentoAPI;
    }

    /**
     * @param list<array{sql: string, bind: list<array{0: string, 1: mixed}>|null}> $arrRegistros
     * @return list<string> tabela de cada consulta ou comando, na ordem
     */
    private function listarTabelas(array $arrRegistros): array
    {
        return array_map(static function (array $arrRegistro): string {
            preg_match('/(?:FROM|INTO|UPDATE)\s+(\w+)/i', $arrRegistro['sql'], $arrTabela);

            return $arrTabela[1] ?? $arrRegistro['sql'];
        }, $arrRegistros);
    }

    /** Liga o módulo na ConfiguracaoSEI, condição da verificação de versão mínima do hook. */
    private static function ativarModuloPesquisa(): void
    {
        self::definirEstatico(ConfiguracaoSEI::class, 'instance', new class extends ConfiguracaoSEI {
            public function __construct()
            {
            }

            public function getArrConfiguracoes(): array
            {
                $arrConfiguracoes = parent::getArrConfiguracoes();
                $arrConfiguracoes['SEI']['Modulos']['PesquisaIntegracao'] = 'pesquisa';
                return $arrConfiguracoes;
            }
        });
    }
}
