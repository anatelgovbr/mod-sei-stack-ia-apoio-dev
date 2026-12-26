<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetProcessoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntercorrenteProcessoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetTamanhoArquivoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetCriterioDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetCriterioBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetCriterioRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntercorrenteReaberturaRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetParticipanteRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetAtividadeIntercorrenteDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntercorrenteAndamentoSigilosoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetIntProtocoloDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetIntProtocoloBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntProtocoloRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetIntRelDestinatarioDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetIntRelDestinatarioBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntRelDestinatarioRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetAtividadeRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntimacaoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetReciboDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetReciboBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetReciboRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetRelReciboDocumentoAnexoDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetRelReciboDocumentoAnexoBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetRelReciboDocumentoAnexoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/int/MdPetRastreioINT.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetAvisoRollbackRN.php';
require_once '/opt/sei/web/modulos/peticionamento/int/MdPetExcecaoINT.php';

/**
 * Peticionamento Intercorrente e Resposta a Intimação: conferência XSS dos documentos antes de gravar (ADR-PET-005) e
 * comportamento da primeira etapa do cadastro (prepararCadastroIntercorrente), que decide entre o processo indicado e
 * um processo relacionado novo, reabre o processo ou a unidade quando preciso e define a unidade que recebe os
 * documentos, além do desfazimento em uma só transação quando uma etapa falha. O banco e a sessão são test doubles; o
 * nível XSS é o B.
 */
#[CoversClass(MdPetIntercorrenteProcessoRN::class)]
final class MdPetIntercorrenteProcessoRNTest extends BaseTest
{
    use UploadExternoHelper;

    private const PREFIXO_CAMPO = 'A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo ';
    private const SUFIXO_CAMPO = '. Revise o que está inserindo e tente novamente.';
    private const HTML_COMUM = '<!DOCTYPE html><html><head><title>Teste</title></head><body><p>Contrato social.</p></body></html>';
    private const HTML_ACUSADO = '<!DOCTYPE html><html><head><title>Teste</title></head><body><p>Registro: document.cookie</p></body></html>';
    private const SENHA = 'senha123';
    private const MSG_INTERCORRENTE_NAO_CONCLUIDO = 'Não foi possível concluir o Peticionamento Intercorrente, e nenhum documento foi incluído. Tente novamente. Se o erro continuar, entre em contato com a gestão do SEI deste órgão.';
    private const MSG_INTERCORRENTE_NAO_DESFEITO = 'Não foi possível concluir o Peticionamento Intercorrente. Não tente novamente. Entre em contato com a gestão do SEI deste órgão e informe o processo 53500.000001/2026-01.';
    private const MSG_RESPOSTA_NAO_CONCLUIDA = 'Não foi possível concluir a Resposta a Intimação, e nenhum documento foi incluído. Tente novamente. Se o erro continuar, entre em contato com a gestão do SEI deste órgão.';
    private const MSG_RESPOSTA_NAO_DESFEITA = 'Não foi possível concluir a Resposta a Intimação. Não tente novamente. Entre em contato com a gestão do SEI deste órgão e informe o processo 53500.000001/2026-01.';

    private string $strDiretorio;
    private ?string $strEspecificacaoNovoProcesso = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->responderParametrosDeEmail();
        // A página real lê o grupo SessaoSEI, que a configuração dos testes não tem; a grade só precisa do parser
        self::definirEstatico(PaginaSEIExterna::class, 'instance', (new ReflectionClass(PaginaSEIExterna::class))->newInstanceWithoutConstructor());
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');
        // O construtor do FeedSEIProtocolos lê o grupo Solr, que a configuração dos testes não tem; sem feed, nada é indexado
        $objFeeds = (new ReflectionClass(FeedSEIProtocolos::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(FeedSEIProtocolos::class, 'arrObjInfraIFeed'))->setValue($objFeeds, []);
        self::definirEstatico(FeedSEIProtocolos::class, 'instance', $objFeeds);
        $this->strDiretorio = sys_get_temp_dir() . '/md-pet-ic-xss-' . getmypid();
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
        self::definirEstatico(PaginaSEIExterna::class, 'instance', null);
        self::definirEstatico(SessaoSEIExterna::class, 'instance', null);
        self::definirEstatico(FeedSEIProtocolos::class, 'instance', null);
        parent::tearDown();
    }

    /**
     * @param list<array{string, string, string}> $arrDocumentos
     * @param list<string> $arrMensagens
     */
    #[DataProvider('documentosRecusados')]
    public function testConferenciaRecusaDocumentoAcusadoAntesDeGravar(array $arrDocumentos, array $arrMensagens): void
    {
        $strTbDocumento = $this->montarTabela($arrDocumentos);

        $e = self::capturarInfraException(fn() => (new MdPetIntercorrenteProcessoRN())->validarXssDocumentos($strTbDocumento, $this->strDiretorio));

        self::assertSame($arrMensagens, self::listarValidacoes($e));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{list<array{string, string, string}>, list<string>}> */
    public static function documentosRecusados(): iterable
    {
        yield 'nome do arquivo acusado' => [[['Registro document.cookie.pdf', 'Contrato social', '']], [self::PREFIXO_CAMPO . 'Nome de arquivo enviado' . self::SUFIXO_CAMPO]];
        yield 'complemento do tipo de documento acusado' => [[['Contrato.pdf', 'Registro: innerHTML', '']], ['A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Complemento do Tipo de Documento. Revise o que está inserindo e tente novamente.']];
        yield 'arquivo HTML acusado' => [[['Contrato.html', 'Contrato social', self::HTML_ACUSADO]], ["A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no arquivo 'Contrato.html'. Revise o que está inserindo e tente novamente."]];
        yield 'segundo documento acusado e primeiro limpo' => [[['Contrato.pdf', 'Contrato social', ''], ['Ata.pdf', 'Registro: innerHTML', '']], ['A operação não foi realizada por envolver conteúdo não permitido por restrição de segurança no texto do campo Complemento do Tipo de Documento. Revise o que está inserindo e tente novamente.']];
    }

    /** @param list<array{string, string, string}> $arrDocumentos */
    #[DataProvider('documentosAceitos')]
    public function testConferenciaAceitaDocumentoQueOFiltroNaoAcusa(array $arrDocumentos): void
    {
        // Arrange
        $strTbDocumento = $this->montarTabela($arrDocumentos);
        $this->objBanco->responderAntes('/FROM\s+infra_parametro\b/', [['valor' => '200']]);

        // Act
        (new MdPetIntercorrenteProcessoRN())->validarXssDocumentos($strTbDocumento, $this->strDiretorio);

        // Assert: chegar aqui sem exceção é o resultado esperado
        $this->addToAssertionCount(1);
    }

    /**
     * RT-PET-026: o arquivo apagado da área temporária antes da conclusão é recusado sem comando de gravação no banco.
     *
     * @param array{documentos: list<array{string, string, string}>, arquivo_apagado: string} $preparar
     * @param array{validacoes: list<string>} $resultadoEsperado
     */
    #[DataProvider('documentosApagadosDaAreaTemporaria')]
    public function testConferenciaRecusaArquivoApagadoDaAreaTemporaria(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $strTbDocumento = $this->montarTabela($preparar['documentos']);
        unlink($this->strDiretorio . '/' . $preparar['arquivo_apagado']);

        // Act
        $objValidacao = self::capturarInfraException(fn() => (new MdPetIntercorrenteProcessoRN())->validarXssDocumentos($strTbDocumento, $this->strDiretorio));

        // Assert
        self::assertSame($resultadoEsperado['validacoes'], self::listarValidacoes($objValidacao));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{array{documentos: list<array{string, string, string}>, arquivo_apagado: string}, array{validacoes: list<string>}}> */
    public static function documentosApagadosDaAreaTemporaria(): iterable
    {
        yield 'documento apagado da área temporária' => [
            ['documentos' => [['Contrato.pdf', 'Contrato social', '']], 'arquivo_apagado' => 'tmp-0'],
            ['validacoes' => ['Entre o carregamento dos arquivos e a conclusão passou-se muito tempo e o arquivo carregado não está mais disponível para concluir o Peticionamento. Feche essa janela e repita o procedimento do início.']],
        ];
    }

    /** @return iterable<string, array{list<array{string, string, string}>}> */
    public static function documentosAceitos(): iterable
    {
        yield 'nome e complemento com & e sinais de comparação' => [[['Contrato & Anexo <2026>.txt', 'Ata 5 < 6', '']]];
        yield 'arquivo HTML comum' => [[['Contrato.html', 'Contrato social', self::HTML_COMUM]]];
        yield 'arquivo TXT com termo da lista' => [[['Registro.txt', 'Registro de ocorrência', 'Registro: document.cookie']]];
    }

    /**
     * Caracterização da primeira etapa do cadastro, feita antes da refatoração do método para garantir o mesmo
     * comportamento depois dela: valores devolvidos ou exceção, especificação do processo relacionado gerado, tabelas
     * consultadas na ordem, comandos de gravação e transação. Os ramos que reabrem processo ou unidade pelo core param
     * no primeiro dado que o test double não tem, o que mostra que o fluxo chegou à reabertura.
     *
     * @param array<string, mixed> $arrCenario
     * @param array<string, mixed> $arrEsperado
     */
    #[DataProvider('cenariosDaPreparacao')]
    public function testPrepararCadastroDefineProcessoEUnidadeDoPeticionamento(array $arrCenario, array $arrEsperado): void
    {
        $this->usarUsuarioExterno();
        $this->programarBanco($arrCenario);
        $objMdPetIntercorrenteProcessoRN = $this->criarRNComDublesDaClasse($arrCenario);

        $arrResumo = $this->prepararEResumir($objMdPetIntercorrenteProcessoRN, $arrCenario['parametros']);

        self::assertSame($arrEsperado, $arrResumo);
    }

    /** @return iterable<string, array{array<string, mixed>, array<string, mixed>}> */
    public static function cenariosDaPreparacao(): iterable
    {
        $arrBase = [
            'parametros' => ['isRespostaIntercorrente' => true],
            'estado' => '0', 'global' => '0', 'local' => '0',
            'criterioProprio' => true, 'padraoSigiloso' => 'S',
            'unidadesAbertas' => [110000001],
            'ultimaUnidade' => ['objeto', 110000001, 100000002],
            'unidadesProcessoAberto' => [],
            'interessados' => 0,
            'respostas' => [],
        ];
        $arrIntimacao = ['parametros' => ['isRespostaIntimacao' => true, 'id_intimacao' => 77], 'ultimaUnidade' => ['numerico', 110000005, 100000009]];
        $arrDestinatario = ['/FROM\s+md_pet_int_rel_dest\b/', [['idunidade' => 110000007]]];
        $fnUnidadeIntimacao = fn(string $strAtiva) => ['/FROM\s+unidade\b/', [['idunidade' => 110000007, 'sigla' => 'INTIM', 'sinativo' => $strAtiva, 'sinenvioprocesso' => 'S', 'idorgao' => 0]]];

        yield 'intercorrente no processo indicado aberto' => [$arrBase, ['resultado' => ['id_procedimento' => '1000', 'sta_estado_protocolo' => '0', 'diretoProcessoIndicado' => true, 'pwdsenhaSEI' => '***********', 'arrDadosRecibo' => ['idProcedimento' => '1000'], 'idProcedimentoProcesso' => '1000', 'idUnidadeProcesso' => 110000001, 'idUsuarioAtribuicao' => 100000002, 'idUnidadeRespostaIntimacao' => null, 'gerouNovoProcedimento' => false, 'interessadosDoProcessoPrincipal' => 0, 'arrObjReciboDocPet' => [], 'senhaNoPost' => '***********'], 'especificacaoNovoProcesso' => null, 'consultas' => ['usuario', 'cargo', 'procedimento', 'md_pet_criterio', 'md_pet_criterio', 'md_pet_criterio', 'procedimento', 'atividade', 'procedimento', 'atividade', 'participante', 'participante'], 'comandos' => [], 'transacoes' => ['abrir', 'confirmar']]];
        yield 'intercorrente no processo indicado sem unidade aberta' => [array_merge($arrBase, ['unidadesAbertas' => []]), ['resultado' => ['excecao' => 'Erro processando operação reabrirProcessoApi.', 'causa' => 'Error: Call to a member function getStrSinAtivo() on null', 'validacoes' => []], 'especificacaoNovoProcesso' => null, 'consultas' => ['usuario', 'cargo', 'procedimento', 'md_pet_criterio', 'md_pet_criterio', 'md_pet_criterio', 'procedimento', 'atividade', 'procedimento', 'atividade', 'atividade', 'unidade'], 'comandos' => [], 'transacoes' => ['abrir', 'cancelar']]];
        yield 'intercorrente sem critério próprio gera processo relacionado' => [array_merge($arrBase, ['criterioProprio' => false]), ['resultado' => ['id_procedimento' => 2000, 'sta_estado_protocolo' => '0', 'diretoProcessoIndicado' => false, 'pwdsenhaSEI' => '***********', 'arrDadosRecibo' => ['idProcedimento' => 2000, 'idProcedimentoRel' => '1000'], 'idProcedimentoProcesso' => '1000', 'idUnidadeProcesso' => 110000001, 'idUsuarioAtribuicao' => 100000002, 'idUnidadeRespostaIntimacao' => null, 'gerouNovoProcedimento' => true, 'interessadosDoProcessoPrincipal' => 0, 'arrObjReciboDocPet' => [], 'senhaNoPost' => '***********'], 'especificacaoNovoProcesso' => 'Peticionamento Intercorrente relacionado ao Processo nº 53500.000001/2026-01', 'consultas' => ['usuario', 'cargo', 'procedimento', 'md_pet_criterio', 'md_pet_criterio', 'md_pet_criterio', 'md_pet_criterio', 'procedimento', 'participante', 'participante'], 'comandos' => [], 'transacoes' => ['abrir', 'confirmar']]];
        yield 'intercorrente em processo sobrestado gera processo relacionado' => [array_merge($arrBase, ['estado' => '1']), ['resultado' => ['id_procedimento' => 2000, 'sta_estado_protocolo' => '1', 'diretoProcessoIndicado' => false, 'pwdsenhaSEI' => '***********', 'arrDadosRecibo' => ['idProcedimento' => 2000, 'idProcedimentoRel' => '1000'], 'idProcedimentoProcesso' => '1000', 'idUnidadeProcesso' => 110000001, 'idUsuarioAtribuicao' => 100000002, 'idUnidadeRespostaIntimacao' => null, 'gerouNovoProcedimento' => true, 'interessadosDoProcessoPrincipal' => 0, 'arrObjReciboDocPet' => [], 'senhaNoPost' => '***********'], 'especificacaoNovoProcesso' => 'Peticionamento Intercorrente relacionado ao Processo nº 53500.000001/2026-01', 'consultas' => ['usuario', 'cargo', 'procedimento', 'md_pet_criterio', 'md_pet_criterio', 'md_pet_criterio', 'procedimento', 'participante', 'participante'], 'comandos' => [], 'transacoes' => ['abrir', 'confirmar']]];
        yield 'intercorrente com interessado copia o interessado' => [array_merge($arrBase, ['interessados' => 1]), ['resultado' => ['id_procedimento' => '1000', 'sta_estado_protocolo' => '0', 'diretoProcessoIndicado' => true, 'pwdsenhaSEI' => '***********', 'arrDadosRecibo' => ['idProcedimento' => '1000'], 'idProcedimentoProcesso' => '1000', 'idUnidadeProcesso' => 110000001, 'idUsuarioAtribuicao' => 100000002, 'idUnidadeRespostaIntimacao' => null, 'gerouNovoProcedimento' => false, 'interessadosDoProcessoPrincipal' => 1, 'arrObjReciboDocPet' => [], 'senhaNoPost' => '***********'], 'especificacaoNovoProcesso' => null, 'consultas' => ['usuario', 'cargo', 'procedimento', 'md_pet_criterio', 'md_pet_criterio', 'md_pet_criterio', 'procedimento', 'atividade', 'procedimento', 'atividade', 'participante', 'participante', 'participante'], 'comandos' => ['INSERT INTO participante'], 'transacoes' => ['abrir', 'confirmar']]];
        yield 'intercorrente sem unidade aberta nem unidade ativa de tramitação recusa o peticionamento' => [array_merge($arrBase, ['ultimaUnidade' => []]), ['resultado' => ['excecao' => '', 'causa' => 'InfraException: ', 'validacoes' => ['O processo indicado não aceita peticionamento intercorrente. Utilize o Peticionamento de Processo Novo para protocolizar sua demanda.']], 'especificacaoNovoProcesso' => null, 'consultas' => ['usuario', 'cargo', 'procedimento', 'md_pet_criterio', 'md_pet_criterio', 'md_pet_criterio', 'procedimento', 'atividade', 'procedimento', 'atividade', 'acesso', 'atividade', 'atividade'], 'comandos' => [], 'transacoes' => ['abrir', 'cancelar']]];
        yield 'intercorrente em processo sigiloso sem unidade aberta reabre pela credencial' => [array_merge($arrBase, ['local' => '2', 'respostas' => [
            ['/FROM\s+atividade\s+INNER\s+JOIN\s+unidade\s+u\s+ON\s+atividade\.id_unidade=u\.id_unidade\s+AND\s+u\.sin_ativo/', [['idunidade' => 110000003, 'idusuario' => 100000004, 'conclusao' => '01/10/2026 10:00:00']]],
            ['/FROM\s+acesso\b/', [['idusuario' => 100000004]]],
        ]]), ['resultado' => ['excecao' => 'Usuário [100000004] não encontrado.', 'causa' => 'InfraException: Usuário [100000004] não encontrado.', 'validacoes' => []], 'especificacaoNovoProcesso' => null, 'consultas' => ['usuario', 'cargo', 'procedimento', 'md_pet_criterio', 'md_pet_criterio', 'md_pet_criterio', 'atividade', 'acesso', 'usuario'], 'comandos' => [], 'transacoes' => ['abrir', 'cancelar']]];
        yield 'intercorrente em processo sigiloso sem unidade aberta e sem credencial segue sem reabrir' => [array_merge($arrBase, ['local' => '2']), ['resultado' => ['id_procedimento' => '1000', 'sta_estado_protocolo' => '0', 'diretoProcessoIndicado' => true, 'pwdsenhaSEI' => '***********', 'arrDadosRecibo' => ['idProcedimento' => '1000'], 'idProcedimentoProcesso' => '1000', 'idUnidadeProcesso' => 110000001, 'idUsuarioAtribuicao' => 100000002, 'idUnidadeRespostaIntimacao' => null, 'gerouNovoProcedimento' => false, 'interessadosDoProcessoPrincipal' => 0, 'arrObjReciboDocPet' => [], 'senhaNoPost' => '***********'], 'especificacaoNovoProcesso' => null, 'consultas' => ['usuario', 'cargo', 'procedimento', 'md_pet_criterio', 'md_pet_criterio', 'md_pet_criterio', 'atividade', 'procedimento', 'atividade', 'procedimento', 'atividade', 'participante', 'participante'], 'comandos' => [], 'transacoes' => ['abrir', 'confirmar']]];
        yield 'resposta a intimação em processo sigiloso com critério padrão sem sigiloso gera processo relacionado' => [array_merge($arrBase, ['parametros' => ['isRespostaIntimacao' => true, 'id_intimacao' => 77], 'global' => '2', 'padraoSigiloso' => 'N']), ['resultado' => ['id_procedimento' => 2000, 'sta_estado_protocolo' => '0', 'diretoProcessoIndicado' => false, 'pwdsenhaSEI' => '***********', 'arrDadosRecibo' => ['idProcedimento' => 2000, 'idProcedimentoRel' => '1000'], 'idProcedimentoProcesso' => '1000', 'idUnidadeProcesso' => 110000001, 'idUsuarioAtribuicao' => 100000002, 'idUnidadeRespostaIntimacao' => 110000001, 'gerouNovoProcedimento' => true, 'interessadosDoProcessoPrincipal' => 0, 'arrObjReciboDocPet' => [], 'senhaNoPost' => '***********'], 'especificacaoNovoProcesso' => 'Peticionamento Intercorrente relacionado ao Processo nº 53500.000001/2026-01', 'consultas' => ['usuario', 'cargo', 'procedimento', 'md_pet_criterio', 'procedimento', 'participante', 'participante'], 'comandos' => [], 'transacoes' => ['abrir', 'confirmar']]];
        yield 'resposta a intimação sem unidade da intimação usa a última unidade aberta' => [array_merge($arrBase, $arrIntimacao), ['resultado' => ['id_procedimento' => '1000', 'sta_estado_protocolo' => '0', 'diretoProcessoIndicado' => true, 'pwdsenhaSEI' => '***********', 'arrDadosRecibo' => ['idProcedimento' => '1000'], 'idProcedimentoProcesso' => '1000', 'idUnidadeProcesso' => 110000005, 'idUsuarioAtribuicao' => 100000009, 'idUnidadeRespostaIntimacao' => 110000005, 'gerouNovoProcedimento' => false, 'interessadosDoProcessoPrincipal' => 0, 'arrObjReciboDocPet' => [], 'senhaNoPost' => '***********'], 'especificacaoNovoProcesso' => null, 'consultas' => ['usuario', 'cargo', 'procedimento', 'md_pet_criterio', 'md_pet_int_protocolo', 'md_pet_int_rel_dest', 'procedimento', 'atividade', 'participante', 'participante'], 'comandos' => [], 'transacoes' => ['abrir', 'confirmar']]];
        yield 'resposta a intimação com unidade da intimação ativa e aberta usa essa unidade' => [array_merge($arrBase, $arrIntimacao, ['respostas' => [$arrDestinatario, $fnUnidadeIntimacao('S'),
            ['/FROM\s+atividade\b.*id_unidade=\?.*dth_conclusao\s+IS\s+NULL/s', [['idatividade' => 5, 'idunidade' => 110000007, 'siglaunidade' => 'INTIM', 'descricaounidade' => 'Unidade da intimacao']]],
        ]]), ['resultado' => ['id_procedimento' => '1000', 'sta_estado_protocolo' => '0', 'diretoProcessoIndicado' => true, 'pwdsenhaSEI' => '***********', 'arrDadosRecibo' => ['idProcedimento' => '1000'], 'idProcedimentoProcesso' => '1000', 'idUnidadeProcesso' => 110000007, 'idUsuarioAtribuicao' => null, 'idUnidadeRespostaIntimacao' => 110000007, 'gerouNovoProcedimento' => false, 'interessadosDoProcessoPrincipal' => 0, 'arrObjReciboDocPet' => [], 'senhaNoPost' => '***********'], 'especificacaoNovoProcesso' => null, 'consultas' => ['usuario', 'cargo', 'procedimento', 'md_pet_criterio', 'md_pet_int_protocolo', 'md_pet_int_rel_dest', 'unidade', 'unidade', 'atividade', 'procedimento', 'atividade', 'participante', 'participante'], 'comandos' => [], 'transacoes' => ['abrir', 'confirmar']]];
        yield 'resposta a intimação com unidade da intimação inativa usa a última unidade aberta' => [array_merge($arrBase, $arrIntimacao, ['respostas' => [$arrDestinatario, $fnUnidadeIntimacao('N')]]), ['resultado' => ['id_procedimento' => '1000', 'sta_estado_protocolo' => '0', 'diretoProcessoIndicado' => true, 'pwdsenhaSEI' => '***********', 'arrDadosRecibo' => ['idProcedimento' => '1000'], 'idProcedimentoProcesso' => '1000', 'idUnidadeProcesso' => 110000005, 'idUsuarioAtribuicao' => 100000009, 'idUnidadeRespostaIntimacao' => 110000005, 'gerouNovoProcedimento' => false, 'interessadosDoProcessoPrincipal' => 0, 'arrObjReciboDocPet' => [], 'senhaNoPost' => '***********'], 'especificacaoNovoProcesso' => null, 'consultas' => ['usuario', 'cargo', 'procedimento', 'md_pet_criterio', 'md_pet_int_protocolo', 'md_pet_int_rel_dest', 'unidade', 'unidade', 'procedimento', 'atividade', 'participante', 'participante'], 'comandos' => [], 'transacoes' => ['abrir', 'confirmar']]];
        yield 'resposta a intimação com unidade da intimação fechada tenta reabrir a unidade' => [array_merge($arrBase, $arrIntimacao, ['unidadesAbertas' => [], 'respostas' => [$arrDestinatario, $fnUnidadeIntimacao('S')]]), ['resultado' => ['excecao' => 'Usuário [500] não encontrado.', 'causa' => 'InfraException: Usuário [500] não encontrado.', 'validacoes' => []], 'especificacaoNovoProcesso' => null, 'consultas' => ['usuario', 'cargo', 'procedimento', 'md_pet_criterio', 'md_pet_int_protocolo', 'md_pet_int_rel_dest', 'unidade', 'unidade', 'atividade', 'unidade', 'usuario'], 'comandos' => [], 'transacoes' => ['abrir', 'cancelar']]];
        // O test double devolve o mesmo processo nas duas consultas, então o anexador também está anexado. A contagem do
        // anexador recebe um DTO, e o PHP 8 lança TypeError: comportamento atual, registrado para a refatoração.
        yield 'processo anexado a outro processo anexado' => [array_merge($arrBase, ['estado' => '3', 'respostas' => [
            ['/FROM\s+rel_protocolo_protocolo\b/', [['idprotocolo1' => 3000, 'protocoloformatadoprotocolo1' => '53500.000003/2026-01']]],
        ]]), ['resultado' => ['id_procedimento' => 2000, 'sta_estado_protocolo' => '3', 'diretoProcessoIndicado' => false, 'pwdsenhaSEI' => '***********', 'arrDadosRecibo' => ['idProcedimento' => 2000, 'idProcedimentoRel' => '3000'], 'idProcedimentoProcesso' => '1000', 'idUnidadeProcesso' => 110000001, 'idUsuarioAtribuicao' => 100000002, 'idUnidadeRespostaIntimacao' => null, 'gerouNovoProcedimento' => true, 'interessadosDoProcessoPrincipal' => 0, 'arrObjReciboDocPet' => [], 'senhaNoPost' => '***********'], 'especificacaoNovoProcesso' => 'Peticionamento Intercorrente relacionado ao Processo nº 53500.000001/2026-01', 'consultas' => ['usuario', 'cargo', 'procedimento', 'rel_protocolo_protocolo', 'procedimento', 'md_pet_criterio', 'md_pet_criterio', 'md_pet_criterio', 'procedimento', 'rel_protocolo_protocolo', 'participante', 'participante'], 'comandos' => [], 'transacoes' => ['abrir', 'confirmar']]];
        yield 'senha inválida' => [array_merge($arrBase, ['parametros' => ['isRespostaIntercorrente' => true, 'pwdsenhaSEI' => base64_encode('outra')]]), ['resultado' => ['excecao' => '', 'causa' => 'InfraException: ', 'validacoes' => ['Senha inválida.']], 'especificacaoNovoProcesso' => null, 'consultas' => ['usuario'], 'comandos' => [], 'transacoes' => ['abrir', 'cancelar']]];
    }

    /**
     * Processo anexado a outro processo anexado, que o core não deixa formar e que só existe em dado antigo ou alterado
     * no banco. O banco devolve o mesmo resultado para as duas buscas do anexador, então o teste chama direto o método
     * privado da segunda busca para cobrir o anexador não encontrado.
     *
     * @param array{anexador: list<array<string, mixed>>, unidades_ja_definidas: list<int>} $preparar
     * @param array{unidades: list<int>} $resultadoEsperado
     */
    #[DataProvider('unidadesDoProcessoAnexado')]
    public function testUnidadesDoProcessoAnexadoVemDoAnexador(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM\s+rel_protocolo_protocolo\b/', $preparar['anexador']);
        $objMdPetIntercorrenteProcessoRN = $this->criarRNComDublesDaClasse(['ultimaUnidade' => ['numerico', 110000005, 100000009], 'unidadesProcessoAberto' => []]);
        $objProcedimentoDTO = new ProcedimentoDTO();
        $objProcedimentoDTO->setDblIdProcedimento(1000);
        $objProcedimentoDTO->setStrStaEstadoProtocolo(ProtocoloRN::$TE_PROCEDIMENTO_ANEXADO);
        $objObterUnidades = new ReflectionMethod(MdPetIntercorrenteProcessoRN::class, 'obterUnidadesAbertasDoPeticionamento');

        // Act
        $arrUnidades = $objObterUnidades->invoke($objMdPetIntercorrenteProcessoRN, $objProcedimentoDTO, $preparar['unidades_ja_definidas'], 1, new RelProtocoloProtocoloRN());

        // Assert
        self::assertSame($resultadoEsperado['unidades'], $arrUnidades);
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function unidadesDoProcessoAnexado(): iterable
    {
        yield 'anexador encontrado usa a última unidade aberta dele' => [
            'preparar' => [
                'anexador' => [['idprotocolo1' => 3000, 'protocoloformatadoprotocolo1' => '53500.000003/2026-01']],
                'unidades_ja_definidas' => [110000001],
            ],
            'resultadoEsperado' => ['unidades' => [110000005, 100000009]],
        ];
        yield 'anexador não encontrado mantém as unidades já definidas' => [
            'preparar' => [
                'anexador' => [],
                'unidades_ja_definidas' => [110000001],
            ],
            'resultadoEsperado' => ['unidades' => [110000001]],
        ];
    }

    /**
     * RT-PET-018 e RT-PET-021: quando uma etapa falha, o desfazimento roda em uma só transação. Até o fim, confirma uma
     * vez, com o anexo e o recibo juntos. Com o núcleo recusando excluir o documento, cancela também a exclusão do recibo;
     * o último par é o registro no log. O recibo que voltou com a etapa cancelada não impede o desfazimento. O administrador
     * do SEI recebe o aviso do acionamento ou da falha.
     *
     * @param array{documentos: list<int>, recibosGravados: int} $preparar
     * @param array{transacoes: list<string>, rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('desfazimentosDoCadastro')]
    public function testDesfazimentoDoCadastroRodaEmUmaSoTransacao(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objMdPetIntercorrenteProcessoRN = $this->criarRNComFalhaNaInclusaoDosDocumentos($preparar['documentos']);
        $this->objBanco->responder('/COUNT.* FROM md_pet_rel_recibo_protoc/', [['total' => $preparar['recibosGravados']]]);
        $this->objBanco->responder('/ FROM md_pet_rel_recibo_docanexo/', [['idrecibodocumentoanexopeticionamento' => 40]]);
        $this->objBanco->responder('/ FROM documento WHERE /', [['iddocumento' => 18513330, 'stadocumento' => 'A', 'sinbloqueado' => 'S']]);

        // Act
        self::capturarInfraException(fn() => $objMdPetIntercorrenteProcessoRN->cadastrar([]));

        // Assert
        self::assertSame($resultadoEsperado['transacoes'], $this->objBanco->arrTransacoes);
        self::assertSame($resultadoEsperado['rastro'], array_slice($this->listarRastro(), 3));
    }

    /** @return iterable<string, array{preparar: array{documentos: list<int>, recibosGravados: int}, resultadoEsperado: array{transacoes: list<string>, rastro: list<string>}}> */
    public static function desfazimentosDoCadastro(): iterable
    {
        yield 'desfazimento até o fim' => [
            'preparar' => ['documentos' => [], 'recibosGravados' => 1],
            'resultadoEsperado' => [
                'transacoes' => ['abrir', 'confirmar', 'abrir', 'cancelar', 'abrir', 'confirmar'],
                'rastro' => [
                    'Peticionamento Intercorrente: a etapa em andamento falhou no processo 0. Motivo informado ao usuário: ' . self::MSG_INTERCORRENTE_NAO_CONCLUIDO . ' Local técnico: InfraException em <local>.',
                    'Peticionamento Intercorrente: rollback iniciado para apagar o que as etapas gravaram no processo 0.',
                    'Peticionamento Intercorrente, rollback passo 1: recibo 822865 excluído.',
                    'Peticionamento Intercorrente: rollback concluído com sucesso. Tudo o que a tentativa gravou no processo 0 foi apagado.',
                    'Aviso enviado por e-mail ao administrador do SEI: rollback acionado.',
                ],
            ],
        ];
        yield 'recibo cancelado com a etapa que falhou' => [
            'preparar' => ['documentos' => [], 'recibosGravados' => 0],
            'resultadoEsperado' => [
                'transacoes' => ['abrir', 'confirmar', 'abrir', 'cancelar', 'abrir', 'confirmar'],
                'rastro' => [
                    'Peticionamento Intercorrente: a etapa em andamento falhou no processo 0. Motivo informado ao usuário: ' . self::MSG_INTERCORRENTE_NAO_CONCLUIDO . ' Local técnico: InfraException em <local>.',
                    'Peticionamento Intercorrente: rollback iniciado para apagar o que as etapas gravaram no processo 0.',
                    'Peticionamento Intercorrente, rollback passo 1: recibo 822865 já tinha sido cancelado pelo banco junto com a etapa que falhou.',
                    'Peticionamento Intercorrente: rollback concluído com sucesso. Tudo o que a tentativa gravou no processo 0 foi apagado.',
                    'Aviso enviado por e-mail ao administrador do SEI: rollback acionado.',
                ],
            ],
        ];
        yield 'núcleo recusa excluir o documento' => [
            'preparar' => ['documentos' => [18513330], 'recibosGravados' => 1],
            'resultadoEsperado' => [
                'transacoes' => ['abrir', 'confirmar', 'abrir', 'cancelar', 'abrir', 'cancelar', 'abrir', 'confirmar'],
                'rastro' => [
                    'Peticionamento Intercorrente: a etapa em andamento falhou no processo 0. Motivo informado ao usuário: ' . self::MSG_INTERCORRENTE_NAO_CONCLUIDO . ' Local técnico: InfraException em <local>.',
                    'Peticionamento Intercorrente: rollback iniciado para apagar o que as etapas gravaram no processo 0.',
                    'Peticionamento Intercorrente, rollback passo 1: recibo 822865 excluído.',
                    'Passo das HH:MM:SS cancelado pelo banco junto com a transação que falhou: Peticionamento Intercorrente, rollback passo 1: recibo 822865 excluído.',
                    'Peticionamento Intercorrente: o rollback falhou no processo 0, e o banco manteve tudo como estava antes dele. O processo precisa de correção manual. Local técnico: InfraException em <local>.',
                    'Aviso enviado por e-mail ao administrador do SEI: rollback falhou.',
                ],
            ],
        ];
    }

    /**
     * RT-PET-019: com o desfazimento terminado, a falha técnica diz que nenhum documento foi incluído, com o texto do
     * fluxo, e a validação e a recusa XSS da etapa mantêm a mensagem própria, que diz o que corrigir.
     *
     * @param array{params: array<string, mixed>, criar_falha: Closure(): Throwable} $preparar
     * @param array{mensagens: list<string>} $resultadoEsperado
     */
    #[DataProvider('falhasDesfeitas')]
    public function testFalhaDesfeitaMostraOResultadoAoUsuario(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objMdPetIntercorrenteProcessoRN = $this->criarRNComFalhaNaInclusaoDosDocumentos([], $preparar['params'], $preparar['criar_falha']());
        $this->objBanco->responder('/COUNT.* FROM md_pet_rel_recibo_protoc/', [['total' => 0]]);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objMdPetIntercorrenteProcessoRN->cadastrar([]));

        // Assert
        self::assertSame($resultadoEsperado['mensagens'], self::listarValidacoes($objValidacao));
    }

    /** @return iterable<string, array{preparar: array{params: array<string, mixed>, criar_falha: Closure(): Throwable}, resultadoEsperado: array{mensagens: list<string>}}> */
    public static function falhasDesfeitas(): iterable
    {
        $fnCriarFalhaTecnica = static fn(): Throwable => new InfraException('Registro não encontrado em md_pet_rel_recibo_protoc.');
        yield 'falha técnica no Intercorrente' => [
            'preparar' => ['params' => [], 'criar_falha' => $fnCriarFalhaTecnica],
            'resultadoEsperado' => ['mensagens' => [self::MSG_INTERCORRENTE_NAO_CONCLUIDO]],
        ];
        yield 'falha técnica na Resposta a Intimação' => [
            'preparar' => ['params' => ['isRespostaIntimacao' => true], 'criar_falha' => $fnCriarFalhaTecnica],
            'resultadoEsperado' => ['mensagens' => [self::MSG_RESPOSTA_NAO_CONCLUIDA]],
        ];
        yield 'validação da etapa' => [
            'preparar' => [
                'params' => [],
                'criar_falha' => static function (): Throwable {
                    $objValidacao = new InfraException();
                    $objValidacao->adicionarValidacao('Informe o tipo de documento.');
                    return $objValidacao;
                },
            ],
            'resultadoEsperado' => ['mensagens' => ['Informe o tipo de documento.']],
        ];
        yield 'recusa XSS do core' => [
            'preparar' => ['params' => [], 'criar_falha' => static fn(): Throwable => new InfraException(SeiINT::$MSG_ERRO_XSS . ' (documento 123).')],
            'resultadoEsperado' => ['mensagens' => ['O documento possui conteúdo não permitido por restrição de segurança. Revise o conteúdo e tente novamente.']],
        ];
    }

    /**
     * RT-PET-019: com o desfazimento recusado, a mensagem do fluxo pede o contato com a gestão do SEI e informa o processo,
     * e a exceção original fica anexada para o log.
     *
     * @param array{params: array<string, mixed>} $preparar
     * @param array{mensagens: list<string>} $resultadoEsperado
     */
    #[DataProvider('falhasAoDesfazer')]
    public function testFalhaAoDesfazerPedeContatoComONumeroDoProcesso(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objMdPetIntercorrenteProcessoRN = $this->criarRNComFalhaNaInclusaoDosDocumentos([18513330], $preparar['params']);
        $objProcedimentoDTO = new ProcedimentoDTO();
        $objProcedimentoDTO->setStrProtocoloProcedimentoFormatado('53500.000001/2026-01');
        (new ReflectionProperty(MdPetIntercorrenteProcessoRN::class, 'objProcedimentoDTO'))->setValue($objMdPetIntercorrenteProcessoRN, $objProcedimentoDTO);
        $this->objBanco->responder('/COUNT.* FROM md_pet_rel_recibo_protoc/', [['total' => 1]]);
        $this->objBanco->responder('/ FROM documento WHERE /', [['iddocumento' => 18513330, 'stadocumento' => 'A', 'sinbloqueado' => 'S']]);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objMdPetIntercorrenteProcessoRN->cadastrar([]));

        // Assert
        self::assertSame($resultadoEsperado['mensagens'], self::listarValidacoes($objValidacao));
        self::assertNotNull($objValidacao->getObjException());
    }

    /** @return iterable<string, array{preparar: array{params: array<string, mixed>}, resultadoEsperado: array{mensagens: list<string>}}> */
    public static function falhasAoDesfazer(): iterable
    {
        yield 'Intercorrente' => [
            'preparar' => ['params' => []],
            'resultadoEsperado' => ['mensagens' => [self::MSG_INTERCORRENTE_NAO_DESFEITO]],
        ];
        yield 'Resposta a Intimação' => [
            'preparar' => ['params' => ['isRespostaIntimacao' => true]],
            'resultadoEsperado' => ['mensagens' => [self::MSG_RESPOSTA_NAO_DESFEITA]],
        ];
    }

    /**
     * RT-PET-018: a recusa do core ao concluir de novo o processo reaberto fica no rastro e não muda o resultado, porque o
     * peticionamento já foi desfeito.
     *
     * @param array{unidades_reabertas: list<int>} $preparar
     * @param array{mensagens: list<string>, ultimo_passo: string} $resultadoEsperado
     */
    #[DataProvider('recusasDaConclusao')]
    public function testRecusaDaConclusaoDoProcessoReabertoFicaNoRastro(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objMdPetIntercorrenteProcessoRN = $this->getMockBuilder(MdPetIntercorrenteProcessoRN::class)
            ->onlyMethods(['prepararCadastroIntercorrenteControlado', 'incluirDocumentosCadastroIntercorrenteControlado'])
            ->getMock();
        $objMdPetIntercorrenteProcessoRN->method('prepararCadastroIntercorrenteControlado')->willReturn(['params' => [], 'arrIdUnidadesReabertas' => $preparar['unidades_reabertas']]);
        $objMdPetIntercorrenteProcessoRN->method('incluirDocumentosCadastroIntercorrenteControlado')->willThrowException(new InfraException('Falha na etapa.'));

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objMdPetIntercorrenteProcessoRN->cadastrar([]));

        // Assert
        self::assertSame($resultadoEsperado['mensagens'], self::listarValidacoes($objValidacao));
        self::assertContains($resultadoEsperado['ultimo_passo'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{unidades_reabertas: list<int>}, resultadoEsperado: array{mensagens: list<string>, ultimo_passo: string}}> */
    public static function recusasDaConclusao(): iterable
    {
        yield 'core recusa a conclusão' => [
            'preparar' => ['unidades_reabertas' => [110000001]],
            'resultadoEsperado' => [
                'mensagens' => [self::MSG_INTERCORRENTE_NAO_CONCLUIDO],
                'ultimo_passo' => 'Peticionamento Intercorrente: depois do rollback, o processo não foi concluído de novo na unidade 110000001 e continua aberto nela. Local técnico: InfraException em <local>.',
            ],
        ];
    }

    /**
     * RT-PET-019: a falha técnica na etapa 1 também mostra o texto do fluxo; sem nada gravado, não há desfazimento nem
     * aviso ao administrador do SEI.
     *
     * @param array{params: array<string, mixed>} $preparar
     * @param array{mensagens: list<string>, rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('falhasNaPrimeiraEtapa')]
    public function testFalhaNaPrimeiraEtapaDizQueNadaFoiIncluido(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objMdPetIntercorrenteProcessoRN = $this->getMockBuilder(MdPetIntercorrenteProcessoRN::class)
            ->onlyMethods(['prepararCadastroIntercorrenteControlado'])
            ->getMock();
        $objMdPetIntercorrenteProcessoRN->method('prepararCadastroIntercorrenteControlado')->willThrowException(new InfraException('Falha na preparação.'));

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objMdPetIntercorrenteProcessoRN->cadastrar($preparar['params']));

        // Assert
        self::assertSame($resultadoEsperado['mensagens'], self::listarValidacoes($objValidacao));
        self::assertSame($resultadoEsperado['rastro'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{params: array<string, mixed>}, resultadoEsperado: array{mensagens: list<string>, rastro: list<string>}}> */
    public static function falhasNaPrimeiraEtapa(): iterable
    {
        yield 'Intercorrente' => [
            'preparar' => ['params' => ['id_procedimento' => 18513324]],
            'resultadoEsperado' => [
                'mensagens' => [self::MSG_INTERCORRENTE_NAO_CONCLUIDO],
                'rastro' => [
                    'Peticionamento Intercorrente, etapa 1 de 3 (conferência dos dados, critério e reabertura do processo): iniciada no processo 18513324.',
                    'Peticionamento Intercorrente, etapa 1 de 3 (conferência dos dados, critério e reabertura do processo): falhou no processo 18513324, e o banco desfez tudo o que ela tinha gravado. Motivo informado ao usuário: ' . self::MSG_INTERCORRENTE_NAO_CONCLUIDO . ' Local técnico: InfraException em <local>.',
                ],
            ],
        ];
        yield 'Resposta a Intimação' => [
            'preparar' => ['params' => ['id_procedimento' => 18513324, 'isRespostaIntimacao' => true]],
            'resultadoEsperado' => [
                'mensagens' => [self::MSG_RESPOSTA_NAO_CONCLUIDA],
                'rastro' => [
                    'Resposta a Intimação, etapa 1 de 3 (conferência dos dados, critério e reabertura do processo): iniciada no processo 18513324.',
                    'Resposta a Intimação, etapa 1 de 3 (conferência dos dados, critério e reabertura do processo): falhou no processo 18513324, e o banco desfez tudo o que ela tinha gravado. Motivo informado ao usuário: ' . self::MSG_RESPOSTA_NAO_CONCLUIDA . ' Local técnico: InfraException em <local>.',
                ],
            ],
        ];
    }

    /**
     * RN com falha na inclusão dos documentos, com o recibo e os documentos já gravados no estado que o desfazimento lê.
     *
     * @param list<int> $arrIdDocumentos
     * @param array<string, mixed> $arrParams parâmetros devolvidos pela primeira etapa
     * @param Throwable|null $objFalha falha da inclusão dos documentos
     * @return MdPetIntercorrenteProcessoRN
     */
    private function criarRNComFalhaNaInclusaoDosDocumentos(array $arrIdDocumentos, array $arrParams = [], ?Throwable $objFalha = null): MdPetIntercorrenteProcessoRN
    {
        $objMdPetIntercorrenteProcessoRN = $this->getMockBuilder(MdPetIntercorrenteProcessoRN::class)
            ->onlyMethods(['prepararCadastroIntercorrenteControlado', 'incluirDocumentosCadastroIntercorrenteControlado'])
            ->getMock();
        $objMdPetIntercorrenteProcessoRN->method('prepararCadastroIntercorrenteControlado')->willReturn(['params' => $arrParams]);
        $objMdPetIntercorrenteProcessoRN->method('incluirDocumentosCadastroIntercorrenteControlado')->willThrowException($objFalha ?? new InfraException('Falha na etapa.'));

        $objMdPetReciboDTO = new MdPetReciboDTO();
        $objMdPetReciboDTO->setNumIdReciboPeticionamento(822865);
        (new ReflectionProperty(MdPetIntercorrenteProcessoRN::class, 'reciboDTO'))->setValue($objMdPetIntercorrenteProcessoRN, $objMdPetReciboDTO);

        $arrObjDocumentoDTO = array_map(static function (int $dblIdDocumento): DocumentoDTO {
            $objDocumentoDTO = new DocumentoDTO();
            $objDocumentoDTO->setDblIdDocumento($dblIdDocumento);
            return $objDocumentoDTO;
        }, $arrIdDocumentos);
        (new ReflectionProperty(MdPetIntercorrenteProcessoRN::class, 'arrDocumentos'))->setValue($objMdPetIntercorrenteProcessoRN, $arrObjDocumentoDTO);

        return $objMdPetIntercorrenteProcessoRN;
    }

    /**
     * Grade de documentos como a tela monta: complemento na coluna 2, arquivo temporário na 7 e nome do arquivo na 9.
     * Cada documento ganha o arquivo temporário no diretório do teste, com um texto curto quando o caso não informa conteúdo:
     * o arquivo vazio é recusado antes de gravar (RT-PET-027).
     *
     * @param list<array{string, string, string}> $arrDocumentos nome, complemento e conteúdo do arquivo
     * @return string
     */
    private function montarTabela(array $arrDocumentos): string
    {
        $arrLinhas = [];

        foreach ($arrDocumentos as $numIndice => [$strNome, $strComplemento, $strConteudo]) {
            $strTemporario = 'tmp-' . $numIndice;
            file_put_contents($this->strDiretorio . '/' . $strTemporario, $strConteudo !== '' ? $strConteudo : 'conteudo do teste');
            self::registrarUploadExterno($strTemporario);
            $arrLinhas[] = implode("\xB1", ['', '1', $strComplemento, '0', '', 'Nato-digital', '', $strTemporario, '1 Kb', $strNome]);
        }

        return implode("\xA5", $arrLinhas);
    }

    /**
     * Sessão externa do usuário 500, que assina com a senha SENHA.
     */
    private function usarUsuarioExterno(): void
    {
        $objSessaoExterna = $this->createStub(SessaoSEIExterna::class);
        $objSessaoExterna->method('getNumIdUsuarioExterno')->willReturn(500);
        $objSessaoExterna->method('getStrSiglaUsuarioExterno')->willReturn('externo@teste');
        self::definirEstatico(SessaoSEIExterna::class, 'instance', $objSessaoExterna);
    }

    /**
     * Respostas do banco para o cenário: processo 1000 do tipo 10, critério próprio do tipo e critério padrão,
     * usuário externo, unidades abertas e interessados. As respostas extras do cenário vêm antes e têm prioridade.
     *
     * @param array<string, mixed> $arrCenario
     */
    private function programarBanco(array $arrCenario): void
    {
        foreach ($arrCenario['respostas'] as [$strPadrao, $arrLinhas]) {
            $this->objBanco->responder($strPadrao, $arrLinhas);
        }

        $arrProcedimento = ['idprocedimento' => 1000, 'idtipoprocedimento' => 10, 'protocoloprocedimentoformatado' => '53500.000001/2026-01', 'staestadoprotocolo' => $arrCenario['estado'], 'stanivelacessolocalprotocolo' => $arrCenario['local'], 'stanivelacessoglobalprotocolo' => $arrCenario['global'], 'nometipoprocedimento' => 'Tipo Teste'];
        $arrUnidadesAbertas = array_map(fn($numIdUnidade) => ['idatividade' => 1, 'idunidade' => $numIdUnidade, 'siglaunidade' => 'TESTE', 'descricaounidade' => 'Unidade de Teste'], $arrCenario['unidadesAbertas']);
        $arrInteressados = $arrCenario['interessados'] ? [['idparticipante' => 31, 'idcontato' => 901, 'idunidade' => 110000001, 'staparticipacao' => 'I', 'nomecontato' => 'Interessado', 'sequencia' => 0]] : [];

        $this->objBanco->responder('/FROM\s+usuario\s+WHERE\s+usuario\.sigla=/', [['idusuario' => 500, 'sigla' => 'externo@teste', 'senha' => (new InfraBcrypt())->hash(self::SENHA), 'singovbr' => 'N']]);
        $this->objBanco->responder('/FROM\s+procedimento\s+INNER\s+JOIN/', [$arrProcedimento]);
        $this->objBanco->responder('/FROM\s+procedimento\s+LEFT\s+JOIN\s+tipo_prioridade/', [$arrProcedimento]);
        $this->objBanco->responder('/COUNT\(\*\)\s+AS\s+total\s+FROM\s+md_pet_criterio\s+WHERE\s+md_pet_criterio\.id_tipo_procedimento/', [['total' => $arrCenario['criterioProprio'] ? 1 : 0]]);
        $this->objBanco->responder('/FROM\s+md_pet_criterio\s+WHERE\s+md_pet_criterio\.id_tipo_procedimento/', [['idmdpetcriterio' => 7, 'idtipoprocedimento' => 10, 'sinativo' => 'S', 'sincriteriopadrao' => 'N', 'sinintercorrentesigiloso' => 'S']]);
        $this->objBanco->responder('/COUNT\(\*\)\s+AS\s+total\s+FROM\s+md_pet_criterio\s+WHERE\s+md_pet_criterio\.sin_criterio_padrao/', [['total' => 1]]);
        $this->objBanco->responder('/FROM\s+md_pet_criterio\s+(INNER\s+JOIN.*)?WHERE\s+md_pet_criterio\.sin_criterio_padrao/s', [['idmdpetcriterio' => 1, 'sinativo' => 'S', 'sincriteriopadrao' => 'S', 'sinintercorrentesigiloso' => $arrCenario['padraoSigiloso']]]);
        $this->objBanco->responder('/FROM\s+usuario\s+INNER\s+JOIN\s+contato/', [['idusuario' => 500, 'idcontato' => 900, 'nomecontato' => 'Usuario Externo']]);
        $this->objBanco->responder('/FROM\s+contato\b/', [['idcontato' => 900, 'nome' => 'Usuario Externo']]);
        $this->objBanco->responder('/FROM\s+atividade\s+INNER\s+JOIN\s+unidade\s+u\s+ON.*dth_conclusao\s+IS\s+NULL/s', $arrUnidadesAbertas);
        $this->objBanco->responder('/FROM\s+participante\s+INNER\s+JOIN\s+contato.*sta_participacao/s', $arrInteressados);
    }

    /**
     * RN com test doubles só nos métodos da própria classe que chamam o core por API ou que buscam a unidade aberta:
     * gerar o processo relacionado (devolve o processo 2000 e guarda a especificação) e as duas buscas de unidade.
     *
     * @param array<string, mixed> $arrCenario
     */
    private function criarRNComDublesDaClasse(array $arrCenario): MdPetIntercorrenteProcessoRN
    {
        // A conferência dos documentos tem testes próprios; aqui a preparação é exercitada sem arquivos temporários
        $objMdPetIntercorrenteProcessoRN = $this->getMockBuilder(MdPetIntercorrenteProcessoRN::class)
            ->onlyMethods(['gerarProcedimentoApi', 'retornaUltimaUnidadeProcessoAbertoConectado', 'retornaUnidadesProcessoAbertoConectado', 'validarXssDocumentos'])
            ->getMock();

        $objSaidaGerarProcedimentoAPI = new SaidaGerarProcedimentoAPI();
        $objSaidaGerarProcedimentoAPI->setIdProcedimento(2000);
        $objMdPetIntercorrenteProcessoRN->method('gerarProcedimentoApi')->willReturnCallback(function (array $arrParametros) use ($objSaidaGerarProcedimentoAPI) {
            $this->strEspecificacaoNovoProcesso = $arrParametros[2];
            return $objSaidaGerarProcedimentoAPI;
        });

        $objMdPetIntercorrenteProcessoRN->method('retornaUltimaUnidadeProcessoAbertoConectado')->willReturn(self::montarUltimaUnidade($arrCenario['ultimaUnidade']));
        $objMdPetIntercorrenteProcessoRN->method('retornaUnidadesProcessoAbertoConectado')->willReturn(array_map(fn($numIdUnidade) => self::montarAtividade($numIdUnidade, null), $arrCenario['unidadesProcessoAberto']));

        return $objMdPetIntercorrenteProcessoRN;
    }

    /**
     * Última unidade aberta nos dois formatos que o método aceita: lista de AtividadeDTO ou unidade e usuário numéricos.
     *
     * @param array{0?: string, 1?: int, 2?: int} $arrUltimaUnidade
     * @return list<mixed>
     */
    private static function montarUltimaUnidade(array $arrUltimaUnidade): array
    {
        if ($arrUltimaUnidade === []) {
            return [];
        }

        if ($arrUltimaUnidade[0] === 'numerico') {
            return [$arrUltimaUnidade[1], $arrUltimaUnidade[2]];
        }

        return [self::montarAtividade($arrUltimaUnidade[1], $arrUltimaUnidade[2])];
    }

    private static function montarAtividade(int $numIdUnidade, ?int $numIdUsuarioAtribuicao): AtividadeDTO
    {
        $objAtividadeDTO = new AtividadeDTO();
        $objAtividadeDTO->setNumIdUnidade($numIdUnidade);
        if ($numIdUsuarioAtribuicao !== null) {
            $objAtividadeDTO->setNumIdUsuarioAtribuicao($numIdUsuarioAtribuicao);
        }
        return $objAtividadeDTO;
    }

    /**
     * Executa a primeira etapa do cadastro e resume o efeito: valores devolvidos ou exceção (mensagem, causa original e
     * validações de qualquer ponto da cadeia), especificação do processo relacionado, tabelas consultadas na ordem,
     * comandos de gravação e transação.
     *
     * @param array<string, mixed> $arrParametrosCenario
     * @return array<string, mixed>
     */
    private function prepararEResumir(MdPetIntercorrenteProcessoRN $objMdPetIntercorrenteProcessoRN, array $arrParametrosCenario): array
    {
        $arrParametros = array_merge([
            'pwdsenhaSEI' => base64_encode(self::SENHA),
            'hdnTbDocumento' => implode("\xB1", ['', '1', 'Contrato social', '0', '', 'N', '', 'tmp-inexistente', '1 Kb', 'Contrato.pdf']),
            'id_procedimento' => '1000',
            'id_tipo_procedimento' => '10',
            'selCargo' => '5',
        ], $arrParametrosCenario);

        try {
            $arrRetorno = $objMdPetIntercorrenteProcessoRN->prepararCadastroIntercorrente($arrParametros);
            $arrResultado = [
                'id_procedimento' => $arrRetorno['params']['id_procedimento'],
                'sta_estado_protocolo' => $arrRetorno['params']['sta_estado_protocolo'],
                'diretoProcessoIndicado' => $arrRetorno['params']['diretoProcessoIndicado'],
                'pwdsenhaSEI' => $arrRetorno['params']['pwdsenhaSEI'],
                'arrDadosRecibo' => $arrRetorno['arrDadosRecibo'],
                'idProcedimentoProcesso' => $arrRetorno['idProcedimentoProcesso'],
                'idUnidadeProcesso' => $arrRetorno['idUnidadeProcesso'],
                'idUsuarioAtribuicao' => $arrRetorno['idUsuarioAtribuicao'],
                'idUnidadeRespostaIntimacao' => $arrRetorno['idUnidadeRespostaIntimacao'],
                'gerouNovoProcedimento' => $arrRetorno['gerouNovoProcedimento'],
                'interessadosDoProcessoPrincipal' => count($arrRetorno['arrobjParticipanteProcPrinc']),
                'arrObjReciboDocPet' => $arrRetorno['arrObjReciboDocPet'],
                'senhaNoPost' => $_POST['pwdsenhaSEI'] ?? null,
            ];
        } catch (Throwable $e) {
            $objCausa = $e;
            while ($objCausa->getPrevious() !== null) {
                $objCausa = $objCausa->getPrevious();
            }
            $arrValidacoes = [];
            for ($objElo = $e; $objElo !== null && $arrValidacoes === []; $objElo = $objElo->getPrevious()) {
                $arrValidacoes = $objElo instanceof InfraException ? self::listarValidacoes($objElo) : [];
            }
            $arrResultado = ['excecao' => $e->getMessage(), 'causa' => get_class($objCausa) . ': ' . $objCausa->getMessage(), 'validacoes' => $arrValidacoes];
        }

        return [
            'resultado' => $arrResultado,
            'especificacaoNovoProcesso' => $this->strEspecificacaoNovoProcesso,
            'consultas' => array_map(fn($strSql) => preg_match('/\bFROM\s+(\w+)/', $strSql, $arrTabela) ? $arrTabela[1] : '?', $this->listarConsultas()),
            'comandos' => array_map(fn($strSql) => preg_match('/^\s*(INSERT INTO|UPDATE|DELETE FROM)\s+(\w+)/', $strSql, $arrComando) ? $arrComando[1] . ' ' . $arrComando[2] : $strSql, $this->listarComandos()),
            'transacoes' => $this->objBanco->arrTransacoes,
        ];
    }
    /**
     * RT-PET-023: o arquivo acima do limite do SEI é recusado antes da primeira etapa, sem comando de gravação no banco
     * (ADR-PET-010).
     *
     * @param list<mixed> $arrDocumentos
     * @param list<string> $arrMensagens
     */
    #[DataProvider('documentosAcimaDoLimiteDoSei')]
    public function testConferenciaRecusaArquivoAcimaDoLimiteDoSeiSemGravar(array $arrDocumentos, array $arrMensagens): void
    {
        // Arrange
        $strTbDocumento = $this->montarTabela($arrDocumentos);
        $this->objBanco->responderAntes('/FROM\s+infra_parametro\b/', [['valor' => '200']]);
        $this->objBanco->responder('/FROM\s+arquivo_extensao\b/', [['tamanhomaximo' => 1]]);

        // Act
        $objValidacao = self::capturarInfraException(fn() => (new MdPetIntercorrenteProcessoRN())->validarXssDocumentos($strTbDocumento, $this->strDiretorio));

        // Assert
        self::assertSame($arrMensagens, self::listarValidacoes($objValidacao));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{list<array{string, string, string}>, list<string>}> */
    public static function documentosAcimaDoLimiteDoSei(): iterable
    {
        yield 'documento acima do limite do PDF' => [
            [['Contrato.pdf', 'Contrato social', str_repeat('0', 1572864)]],
            ['O arquivo "Contrato.pdf" tem 1,50 MB. O tamanho máximo permitido para arquivos PDF é 1 MB.'],
        ];
    }

    /**
     * Remoção de arquivo temporário de upload da ação Ajax externa md_pet_usu_ext_remover_upload_arquivo
     * (removerArquivoTemp usa $arquivos_enviado[8] como nome do arquivo). O nome vem do POST do usuário externo e o
     * caminho é montado a partir de DIR_SEI_TEMP, então um nome com ../ não pode apagar arquivo fora da pasta temporária
     * (CWE-22, path traversal). A pasta temporária fica em /opt:ro no container, então não há caso de remoção aceita aqui,
     * que grava na pasta; a sentinela fica em /tmp, fora da pasta temporária, e a remoção não pode alcançá-la.
     *
     * @param array{escapa_da_pasta_temp: bool} $preparar
     * @param array{sentinela_preservada: bool, resposta: string} $resultadoEsperado
     */
    #[DataProvider('nomesDeRemocao')]
    public function testRemoverArquivoTempNaoApagaArquivoForaDaPastaTemp(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $strSentinela = self::criarSentinelaForaDaPastaTemp();
        $arrUpload = [8 => self::montarNome($preparar['escapa_da_pasta_temp'], $strSentinela)]; // indice 8: nomeUpload

        // Act
        $strResposta = MdPetIntercorrenteProcessoRN::removerArquivoTemp($arrUpload);

        // Assert
        self::assertSame(
            $resultadoEsperado,
            ['sentinela_preservada' => is_file($strSentinela), 'resposta' => $strResposta]
        );

        @unlink($strSentinela);
    }

    /** @return iterable<string, array{preparar: array<string, bool>, resultadoEsperado: array<string, mixed>}> */
    public static function nomesDeRemocao(): iterable
    {
        yield 'nome com ../ aponta para fora da pasta temp' => [
            'preparar' => ['escapa_da_pasta_temp' => true],
            'resultadoEsperado' => ['sentinela_preservada' => true, 'resposta' => '<success>false</success>'],
        ];
        yield 'nome simples nao alcanca arquivo fora da pasta temp' => [
            'preparar' => ['escapa_da_pasta_temp' => false],
            'resultadoEsperado' => ['sentinela_preservada' => true, 'resposta' => '<success>false</success>'],
        ];
    }

    /**
     * Cria uma sentinela em /tmp, fora da pasta temporária do SEI, e devolve o caminho absoluto.
     */
    private static function criarSentinelaForaDaPastaTemp(): string
    {
        $strSentinela = sys_get_temp_dir() . '/sentinela-path-traversal-' . uniqid('', true) . '.txt';
        file_put_contents($strSentinela, 'sentinela');

        return $strSentinela;
    }

    /**
     * Monta o nome do arquivo no payload. Com escape, usa ../ suficientes para sair de DIR_SEI_TEMP e alcançar a
     * sentinela; sem escape, usa só o nome da sentinela, que nunca está na pasta temporária.
     */
    private static function montarNome(bool $bolEscapa, string $strSentinela): string
    {
        if (!$bolEscapa) {
            return basename($strSentinela);
        }

        return str_repeat('../', 12) . ltrim($strSentinela, '/');
    }

    /**
     * RT-PET-040: as ações Ajax externas de remoção de upload só apagam o arquivo que a própria sessão externa enviou e
     * tiram o nome da lista da sessão. O arquivo de outra sessão fica na área temporária, e a resposta é a mesma de
     * arquivo inexistente. O valor que o controlador não aceita chega como null.
     *
     * @param array{remocao: string, da_sessao: bool} $preparar
     * @param array{arquivo_preservado: bool, resposta: string, registrado_depois: bool} $resultadoEsperado
     */
    #[DataProvider('remocoesPorSessao')]
    public function testRemocaoApagaSoArquivoEnviadoPelaPropriaSessao(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $strArquivo = $this->strDiretorio . '/tmp-remocao';
        file_put_contents($strArquivo, 'conteudo');
        if ($preparar['da_sessao']) {
            self::registrarUploadExterno('tmp-remocao');
        }
        $arrLinhaProcessoNovo = array_fill(0, 13, '');
        $arrLinhaProcessoNovo[8] = 'tmp-remocao';
        $arrLinhaIntercorrente = array_fill(0, 15, '');
        $arrLinhaIntercorrente[7] = 'tmp-remocao';

        // Act
        $strResposta = match ($preparar['remocao']) {
            'linha do processo novo' => MdPetIntercorrenteProcessoRN::removerArquivoTemp($arrLinhaProcessoNovo, $this->strDiretorio),
            'linha do intercorrente' => MdPetIntercorrenteProcessoRN::removerArquivoIntecorrenteTemp($arrLinhaIntercorrente, $this->strDiretorio),
            'tabela do intercorrente' => MdPetIntercorrenteProcessoRN::removerArquivoIntecorrenteTemp(implode("\xB1", $arrLinhaIntercorrente), $this->strDiretorio),
            'valor recusado no processo novo' => MdPetIntercorrenteProcessoRN::removerArquivoTemp(null, $this->strDiretorio),
            'valor recusado no intercorrente' => MdPetIntercorrenteProcessoRN::removerArquivoIntecorrenteTemp(null, $this->strDiretorio),
        };

        // Assert
        self::assertSame($resultadoEsperado, [
            'arquivo_preservado' => is_file($strArquivo),
            'resposta' => $strResposta,
            'registrado_depois' => PeticionamentoIntegracao::isArquivoUploadExternoRegistrado('tmp-remocao'),
        ]);
    }

    /** @return iterable<string, array{preparar: array{remocao: string, da_sessao: bool}, resultadoEsperado: array<string, mixed>}> */
    public static function remocoesPorSessao(): iterable
    {
        $arrApagado = ['arquivo_preservado' => false, 'resposta' => '<success>true</success>', 'registrado_depois' => false];
        $arrPreservado = ['arquivo_preservado' => true, 'resposta' => '<success>false</success>', 'registrado_depois' => false];

        foreach (['linha do processo novo', 'linha do intercorrente', 'tabela do intercorrente'] as $strRemocao) {
            yield $strRemocao . ' com arquivo da propria sessao' => [
                'preparar' => ['remocao' => $strRemocao, 'da_sessao' => true],
                'resultadoEsperado' => $arrApagado,
            ];
            yield $strRemocao . ' com arquivo de outra sessao' => [
                'preparar' => ['remocao' => $strRemocao, 'da_sessao' => false],
                'resultadoEsperado' => $arrPreservado,
            ];
        }
        yield 'valor recusado no processo novo' => [
            'preparar' => ['remocao' => 'valor recusado no processo novo', 'da_sessao' => true],
            'resultadoEsperado' => ['arquivo_preservado' => true, 'resposta' => '<success>false</success>', 'registrado_depois' => true],
        ];
        yield 'valor recusado no intercorrente' => [
            'preparar' => ['remocao' => 'valor recusado no intercorrente', 'da_sessao' => true],
            'resultadoEsperado' => ['arquivo_preservado' => true, 'resposta' => '<success>false</success>', 'registrado_depois' => true],
        ];
    }

}
