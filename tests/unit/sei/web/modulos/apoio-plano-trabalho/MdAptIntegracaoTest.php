<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Integração do módulo APT com o SEI (MdAptIntegracao): identificação, controladores e evento de
 * geração de documento. O banco e a sessão são test doubles.
 */
#[CoversClass(MdAptIntegracao::class)]
final class MdAptIntegracaoTest extends BaseTest
{
    private const ACAO_SALVAR = 'md_apt_etapa_pl_doc_modelo_salvar';
    private const PROTOCOLO_MODELO = '53500.000010/2026-01';

    protected function setUp(): void
    {
        parent::setUp();
        self::definirEstatico(MdAptIntegracao::class, 'arrShutdownAgendado', []);
    }

    protected function tearDown(): void
    {
        self::definirEstatico(MdAptIntegracao::class, 'arrShutdownAgendado', []);
        parent::tearDown();
    }

    // Identificação do módulo

    /** O SEI recusa módulo sem nome, versão ou instituição. */
    public function testIdentificaOModulo(): void
    {
        $objIntegracao = new MdAptIntegracao();

        self::assertNotSame('', trim($objIntegracao->getNome()));
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $objIntegracao->getVersao());
    }

    /** README do módulo: getVersao() acompanha a versão que os scripts de release do SEI e do SIP instalam. */
    #[DataProvider('scriptsDeRelease')]
    public function testVersaoIgualADoScriptDeRelease(string $strScript): void
    {
        $strConteudo = (string) file_get_contents($strScript);

        self::assertSame(1, preg_match('/\$versaoAtualDesteModulo = \'([^\']+)\'/', $strConteudo, $arrVersao));
        self::assertSame($arrVersao[1] ?? null, (new MdAptIntegracao())->getVersao());
    }

    /** @return iterable<string, array{string}> */
    public static function scriptsDeRelease(): iterable
    {
        yield 'SEI' => ['/opt/sei/scripts/sei_atualizar_versao_modulo_apt.php'];
        yield 'SIP' => ['/opt/sip/scripts/sip_atualizar_versao_modulo_apt.php'];
    }

    public function testControladoresIgnoramAcaoDeOutroModulo(): void
    {
        $objIntegracao = new MdAptIntegracao();

        self::assertFalse($objIntegracao->processarControlador('procedimento_trabalhar'));
        self::assertNull($objIntegracao->processarControladorAjax('protocolo_pesquisar'));
    }

    // Gravação da associação por AJAX

    #[DataProvider('acoesQueNaoGravam')]
    public function testSalvarRecusaAcaoQueNaoECadastroNemAlteracao(string $strAcao): void
    {
        $_POST = ['acao' => $strAcao, 'id_item_etapa' => '7', 'protocolo_formatado' => self::PROTOCOLO_MODELO];

        $e = self::capturarInfraException(fn() => (new MdAptIntegracao())->processarControladorAjax(self::ACAO_SALVAR));

        self::assertSame('Ação não reconhecida.', $e->getMessage());
        self::assertSame([], $this->objSessao->arrRecursosValidados);
        self::assertSame([], $this->listarConsultas());
    }

    /** @return iterable<string, array{string}> */
    public static function acoesQueNaoGravam(): iterable
    {
        yield 'excluir' => ['md_apt_etapa_pl_doc_modelo_excluir'];
        yield 'listar' => ['md_apt_etapa_pl_doc_modelo_listar'];
        yield 'acao de outro modulo' => ['procedimento_trabalhar'];
        yield 'sem acao' => [''];
    }

    /** RN-APT-003. */
    #[DataProvider('acoesQueGravam')]
    public function testSalvarExigePermissaoDaAcao(string $strAcao): void
    {
        $this->objSessao->negarPermissao($strAcao);
        $_POST = ['acao' => $strAcao, 'id_item_etapa' => '7', 'protocolo_formatado' => self::PROTOCOLO_MODELO];

        $e = self::capturarInfraException(fn() => (new MdAptIntegracao())->processarControladorAjax(self::ACAO_SALVAR));

        self::assertSame('Acesso negado a este recurso (' . $strAcao . ')', $e->getMessage());
        self::assertSame([], $this->listarConsultas());
    }

    /** @return iterable<string, array{string}> */
    public static function acoesQueGravam(): iterable
    {
        yield 'cadastrar' => ['md_apt_etapa_pl_doc_modelo_cadastrar'];
        yield 'alterar' => ['md_apt_etapa_pl_doc_modelo_alterar'];
    }

    /** O link de retorno só volta para a listagem do módulo, mesmo com parâmetro codificado. */
    #[DataProvider('acoesDeRetornoRecusadas')]
    public function testSalvarRecusaAcaoDeRetornoForaDaListagem(string $strAcaoRetorno): void
    {
        $_POST = [
            'acao' => 'md_apt_etapa_pl_doc_modelo_cadastrar',
            'acao_retorno' => $strAcaoRetorno,
            'id_item_etapa' => '7',
            'protocolo_formatado' => self::PROTOCOLO_MODELO,
        ];

        $e = self::capturarInfraException(fn() => (new MdAptIntegracao())->processarControladorAjax(self::ACAO_SALVAR));

        self::assertSame('Ação de retorno não reconhecida.', $e->getMessage());
        self::assertSame([], $this->listarConsultas());
    }

    /** @return iterable<string, array{string}> */
    public static function acoesDeRetornoRecusadas(): iterable
    {
        yield 'outra tela' => ['procedimento_trabalhar'];
        yield 'listagem com parametro a mais' => ['md_apt_etapa_pl_doc_modelo_listar%26infra_hash%3Dx'];
    }

    #[DataProvider('itensInvalidos')]
    public function testSalvarRecusaItemDeEtapaInvalido(string $strIdItemEtapa): void
    {
        $_POST = ['acao' => 'md_apt_etapa_pl_doc_modelo_cadastrar', 'id_item_etapa' => $strIdItemEtapa, 'protocolo_formatado' => self::PROTOCOLO_MODELO];

        $e = self::capturarInfraException(fn() => (new MdAptIntegracao())->processarControladorAjax(self::ACAO_SALVAR));

        self::assertSame('Item de etapa não informado.', $e->getMessage());
        self::assertSame([], $this->listarConsultas());
    }

    /** @return iterable<string, array{string}> */
    public static function itensInvalidos(): iterable
    {
        yield 'vazio' => [''];
        yield 'zero' => ['0'];
        yield 'negativo' => ['-3'];
        yield 'texto' => ['abc'];
    }

    /** RF-APT-008: o protocolo chega codificado pelo encodeURIComponent do JavaScript. */
    public function testSalvarRecusaProtocoloSoComEspacosCodificados(): void
    {
        $_POST = ['acao' => 'md_apt_etapa_pl_doc_modelo_cadastrar', 'id_item_etapa' => '7', 'protocolo_formatado' => '%20%20'];

        $e = self::capturarInfraException(fn() => (new MdAptIntegracao())->processarControladorAjax(self::ACAO_SALVAR));

        self::assertSame(['Protocolo do documento modelo não informado.'], self::listarValidacoes($e));
        self::assertSame([], $this->listarConsultas());
    }

    /** RF-APT-009.C2: protocolo decodificado e procurado pela consulta de documentos do SEI. */
    public function testSalvarRecusaProtocoloQueOSEINaoEncontraSemGravar(): void
    {
        $_POST = ['acao' => 'md_apt_etapa_pl_doc_modelo_cadastrar', 'id_item_etapa' => '7', 'protocolo_formatado' => '53500.999999%2F2026-99'];

        $e = self::capturarInfraException(fn() => (new MdAptIntegracao())->processarControladorAjax(self::ACAO_SALVAR));

        self::assertSame(['Documento 53500.999999/2026-99 não encontrado.'], self::listarValidacoes($e));
        self::assertSame([], $this->listarComandos());
    }

    // Evento de geração de documento

    /** RF-APT-012.C4 e serviço web, que não informa o plano de trabalho (limite conhecido da spec técnica). */
    #[DataProvider('documentosForaDoEscopo')]
    public function testGerarDocumentoIgnoraDocumentoForaDoEscopo(?int $numIdPlanoTrabalho, ?int $numIdItemEtapa, string $strSubTipo): void
    {
        $objDocumentoAPI = $this->criarDocumentoGerado($numIdPlanoTrabalho, $numIdItemEtapa, $strSubTipo);

        (new MdAptIntegracao())->gerarDocumento($objDocumentoAPI);
        self::assertSame([], $this->listarConsultas());
        self::assertSame([], $this->lerAgendamentos());
    }

    /** @return iterable<string, array{int|null, int|null, string}> */
    public static function documentosForaDoEscopo(): iterable
    {
        yield 'sem plano de trabalho' => [null, 7, 'I'];
        yield 'sem item de etapa' => [3, null, 'I'];
        yield 'documento externo' => [3, 7, 'X'];
        yield 'formulario gerado' => [3, 7, 'F'];
        yield 'formulario automatico' => [3, 7, 'A'];
        yield 'editor edoc' => [3, 7, 'E'];
    }

    /** RF-APT-012.C3 e RF-APT-018. */
    public function testGerarDocumentoDeItemSemAssociacaoNaoAgendaASubstituicao(): void
    {
        $this->negarPermissoesDoModulo();

        (new MdAptIntegracao())->gerarDocumento($this->criarDocumentoGerado(3, 7, 'I'));

        self::assertCount(1, $this->objBanco->arrConsultas);
        self::assertEquals([7], self::listarValoresLigados($this->objBanco->arrConsultas[0]));
        self::assertSame([], $this->lerAgendamentos());
        self::assertSame([], $this->objSessao->arrRecursosValidados);
    }

    /**
     * RF-APT-017 e RT-APT-002: o modelo é revalidado para a unidade de quem gera o documento. Se o
     * SEI não o encontra para essa unidade, a geração segue sem o modelo e sem erro.
     */
    public function testGerarDocumentoComModeloQueAUnidadeNaoAcessaNaoAgendaASubstituicao(): void
    {
        $this->responderAssociacaoDoItem();

        (new MdAptIntegracao())->gerarDocumento($this->criarDocumentoGerado(3, 7, 'I'));

        self::assertMatchesRegularExpression('/ FROM documento /', implode("\n", $this->listarConsultas()));
        self::assertContains(self::PROTOCOLO_MODELO, self::listarValoresLigados($this->objBanco->arrConsultas[1]));
        self::assertSame([], $this->lerAgendamentos());
        self::assertSame([], $this->listarComandosForaDoLog());
    }

    /** RT-APT-005. */
    public function testGerarDocumentoRepetidoNaMesmaRequisicaoNaoRefazAConsulta(): void
    {
        self::definirEstatico(MdAptIntegracao::class, 'arrShutdownAgendado', ['1000_7' => true]);

        (new MdAptIntegracao())->gerarDocumento($this->criarDocumentoGerado(3, 7, 'I'));

        self::assertSame([], $this->listarConsultas());
    }

    /** RT-APT-002. */
    public function testGerarDocumentoNaoInterrompeAGeracaoQuandoOBancoFalha(): void
    {
        $this->objBanco->falharCom(new InfraException('Falha simulada no banco.'));

        (new MdAptIntegracao())->gerarDocumento($this->criarDocumentoGerado(3, 7, 'I'));

        self::assertSame([], $this->lerAgendamentos());
    }

    /** RT-APT-003. */
    public function testGerarDocumentoRegistraNoLogQueOModeloNaoFoiAplicado(): void
    {
        $this->responderAssociacaoDoItem();

        (new MdAptIntegracao())->gerarDocumento($this->criarDocumentoGerado(3, 7, 'I'));

        self::assertContains('seq_infra_log', $this->objBanco->arrSequencias);
        self::assertMatchesRegularExpression('/^INSERT INTO infra_log /m', implode("\n", $this->listarComandos()));
    }

    // Rotina de encerramento que copia o modelo

    /** RT-APT-002: o modelo excluído depois do agendamento não gera erro nem altera o documento. */
    public function testEncerramentoComModeloInexistenteNaoAlteraODocumento(): void
    {
        MdAptIntegracao::substituirConteudoAoEncerrar(1000, 900, 7);

        self::assertNotSame([], $this->listarConsultas());
        self::assertDoesNotMatchRegularExpression('/ FROM secao_documento /', implode("\n", $this->listarConsultas()));
        self::assertSame([], $this->listarComandosForaDoLog());
    }

    /** RT-APT-002. */
    public function testEncerramentoNaoPropagaErroDoBanco(): void
    {
        $this->objBanco->falharCom(new InfraException('Falha simulada no banco.'));

        MdAptIntegracao::substituirConteudoAoEncerrar(1000, 900, 7);

        self::assertSame([], $this->listarComandosForaDoLog());
    }

    /** RT-APT-003. */
    public function testEncerramentoRegistraNoLogQueOModeloNaoFoiEncontrado(): void
    {
        MdAptIntegracao::substituirConteudoAoEncerrar(1000, 900, 7);

        self::assertContains('seq_infra_log', $this->objBanco->arrSequencias);
        self::assertMatchesRegularExpression('/^INSERT INTO infra_log /m', implode("\n", $this->listarComandos()));
    }

    // Auxiliares

    private function criarDocumentoGerado(?int $numIdPlanoTrabalho, ?int $numIdItemEtapa, string $strSubTipo): DocumentoAPI
    {
        $objDocumentoAPI = new DocumentoAPI();
        $objDocumentoAPI->setIdDocumento(1000);
        $objDocumentoAPI->setIdPlanoTrabalho($numIdPlanoTrabalho);
        $objDocumentoAPI->setIdItemEtapa($numIdItemEtapa);
        $objDocumentoAPI->setSubTipo($strSubTipo);
        return $objDocumentoAPI;
    }

    private function responderAssociacaoDoItem(): void
    {
        $this->objBanco->responder('/ FROM md_apt_etapa_pl_doc_modelo /', [
            ['idmdaptetapapldocmodelo' => 5, 'iddocumento' => 900, 'protocoloformatado' => self::PROTOCOLO_MODELO],
        ]);
    }

    private function negarPermissoesDoModulo(): void
    {
        foreach (['listar', 'cadastrar', 'alterar', 'excluir'] as $strOperacao) {
            $this->objSessao->negarPermissao('md_apt_etapa_pl_doc_modelo_' . $strOperacao);
        }
    }

    /**
     * Comandos de escrita, menos a gravação no log do SEI (RT-APT-003).
     *
     * @return list<string>
     */
    private function listarComandosForaDoLog(): array
    {
        return array_values(array_filter($this->listarComandos(), fn(string $strSql) => !str_starts_with($strSql, 'INSERT INTO infra_log ')));
    }

    /** @return array<string, bool> */
    private function lerAgendamentos(): array
    {
        return self::lerEstatico(MdAptIntegracao::class, 'arrShutdownAgendado');
    }
}
