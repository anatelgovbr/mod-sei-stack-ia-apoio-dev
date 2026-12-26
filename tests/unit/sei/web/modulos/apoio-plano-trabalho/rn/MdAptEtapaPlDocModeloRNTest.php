<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Regras da associação entre item de etapa e documento modelo (MdAptEtapaPlDocModeloRN).
 *
 * O banco e a sessão são test doubles. Nos testes de cadastro e de alteração com protocolo válido, a
 * validação do protocolo é substituída por um mock, porque o caminho de documento encontrado
 * depende do núcleo do SEI (acesso da unidade, sigilo e cancelamento).
 */
#[CoversClass(MdAptEtapaPlDocModeloRN::class)]
final class MdAptEtapaPlDocModeloRNTest extends BaseTest
{
    private const PROTOCOLO_MODELO = '53500.000010/2026-01';

    // Validação do protocolo do documento modelo

    /** RF-APT-008. */
    #[DataProvider('protocolosVazios')]
    public function testRecusaProtocoloVazioSemProcurarODocumento(string $strProtocolo): void
    {
        $e = self::capturarInfraException(fn() => (new MdAptEtapaPlDocModeloRN())->validarProtocoloModelo($strProtocolo));

        self::assertSame(['Protocolo do documento modelo não informado.'], self::listarValidacoes($e));
        self::assertSame([], $this->listarConsultas());
    }

    /** @return iterable<string, array{string}> */
    public static function protocolosVazios(): iterable
    {
        yield 'vazio' => [''];
        yield 'espacos' => ['   '];
        yield 'tabulacao e quebra de linha' => ["\t\r\n"];
    }

    /** RF-APT-021. */
    public function testRecusaProtocoloComMaisDe50CaracteresSemProcurarODocumento(): void
    {
        $e = self::capturarInfraException(fn() => (new MdAptEtapaPlDocModeloRN())->validarProtocoloModelo(str_repeat('1', 51)));

        self::assertSame(['Protocolo do documento modelo possui tamanho superior a 50 caracteres.'], self::listarValidacoes($e));
        self::assertSame([], $this->listarConsultas());
    }

    /** RF-APT-021: o limite vale para o protocolo sem os espaços das pontas. */
    #[DataProvider('protocolosNoLimite')]
    public function testAceitaProtocoloDe50CaracteresEProcuraODocumento(string $strProtocolo): void
    {
        $e = self::capturarInfraException(fn() => (new MdAptEtapaPlDocModeloRN())->validarProtocoloModelo($strProtocolo));

        self::assertSame(['Documento ' . str_repeat('1', 50) . ' não encontrado.'], self::listarValidacoes($e));
        self::assertMatchesRegularExpression('/ FROM documento /', implode("\n", $this->listarConsultas()));
    }

    /** @return iterable<string, array{string}> */
    public static function protocolosNoLimite(): iterable
    {
        yield '50 caracteres' => [str_repeat('1', 50)];
        yield '50 caracteres entre espacos' => ['  ' . str_repeat('1', 50) . '  '];
    }

    /**
     * RF-APT-009.C2 e RN-APT-002: o documento é procurado pela consulta de documentos do SEI, que
     * não encontra protocolo inexistente nem documento sigiloso (RF-APT-009.C3).
     */
    public function testRecusaProtocoloQueOSEINaoEncontraParaAUnidade(): void
    {
        $e = self::capturarInfraException(fn() => (new MdAptEtapaPlDocModeloRN())->validarProtocoloModelo(' 53500.999999/2026-99 '));

        self::assertSame(['Documento 53500.999999/2026-99 não encontrado.'], self::listarValidacoes($e));

        $arrConsulta = $this->objBanco->arrConsultas[0];
        self::assertStringContainsString('d.sta_nivel_acesso_global<>?', $arrConsulta['sql']);
        self::assertContains(ProtocoloRN::$NA_SIGILOSO, self::listarValoresLigados($arrConsulta));
        self::assertContains('53500.999999/2026-99', self::listarValoresLigados($arrConsulta));
        self::assertSame([], $this->listarComandos());
    }

    // Cadastrar

    /** RN-APT-003. */
    public function testCadastrarExigePermissaoDeCadastrar(): void
    {
        $this->objSessao->negarPermissao('md_apt_etapa_pl_doc_modelo_cadastrar');
        $objRN = $this->criarRNComValidacaoNuncaChamada();

        $e = self::capturarInfraException(fn() => $objRN->cadastrar($this->criarAssociacao(7, self::PROTOCOLO_MODELO)));

        self::assertSame('Acesso negado a este recurso (md_apt_etapa_pl_doc_modelo_cadastrar)', $e->getStrDescricao());
        self::assertSame([], $this->listarConsultas());
        self::assertSame([], $this->listarComandos());
        self::assertSame(['abrir', 'cancelar'], $this->objBanco->arrTransacoes);
    }

    public function testCadastrarSemItemESemProtocoloInformaOsDoisCampos(): void
    {
        $objRN = $this->criarRNComValidacaoNuncaChamada();

        $e = self::capturarInfraException(fn() => $objRN->cadastrar(new MdAptEtapaPlDocModeloDTO()));

        self::assertSame(['Item de etapa não informado.', 'Protocolo do documento modelo não informado.'], self::listarValidacoes($e));
        self::assertSame([], $this->listarConsultas());
    }

    /** RN-APT-001 e RF-APT-005. */
    public function testCadastrarRecusaSegundaAssociacaoParaOMesmoItem(): void
    {
        $this->objBanco->responder('/ FROM md_apt_etapa_pl_doc_modelo /', [['idmdaptetapapldocmodelo' => 5]]);
        $objRN = $this->criarRNComValidacaoNuncaChamada();

        $e = self::capturarInfraException(fn() => $objRN->cadastrar($this->criarAssociacao(7, self::PROTOCOLO_MODELO)));

        self::assertSame(['Já existe uma associação de protocolo modelo para este item de etapa.'], self::listarValidacoes($e));
        self::assertEquals([7], self::listarValoresLigados($this->objBanco->arrConsultas[0]));
        self::assertSame([], $this->listarComandos());
        self::assertSame(['abrir', 'cancelar'], $this->objBanco->arrTransacoes);
    }

    /** RF-APT-003: grava o documento que a validação encontrou, com o identificador da sequência nativa. */
    public function testCadastrarGravaODocumentoValidado(): void
    {
        $objRN = $this->criarRNComModeloValido(' ' . self::PROTOCOLO_MODELO . ' ', 123456);

        $objRetorno = $objRN->cadastrar($this->criarAssociacao(7, ' ' . self::PROTOCOLO_MODELO . ' '));

        self::assertSame(['seq_md_apt_etapa_pl_doc_modelo'], $this->objBanco->arrSequencias);
        self::assertCount(1, $this->objBanco->arrComandos);
        $arrComando = self::lerComando($this->objBanco->arrComandos[0]);
        self::assertSame('md_apt_etapa_pl_doc_modelo', $arrComando['tabela']);
        self::assertEquals(['id_documento' => 123456, 'id_item_etapa' => 7, 'id_md_apt_etapa_pl_doc_modelo' => 1], $arrComando['colunas']);
        self::assertEquals(1, $objRetorno->getNumIdMdAptEtapaPlDocModelo());
        self::assertEquals(123456, $objRetorno->getDblIdDocumento());
        self::assertSame(['abrir', 'confirmar'], $this->objBanco->arrTransacoes);
    }

    /** RN-APT-002 e RF-APT-009: protocolo recusado pela validação não grava nada. */
    public function testCadastrarComModeloInvalidoNaoGrava(): void
    {
        $objRN = $this->criarRNComModeloInvalido('O protocolo "' . self::PROTOCOLO_MODELO . '" não pode ser usado como modelo (somente documentos do editor interno são aceitos).');

        $e = self::capturarInfraException(fn() => $objRN->cadastrar($this->criarAssociacao(7, self::PROTOCOLO_MODELO)));

        self::assertSame(['O protocolo "' . self::PROTOCOLO_MODELO . '" não pode ser usado como modelo (somente documentos do editor interno são aceitos).'], self::listarValidacoes($e));
        self::assertSame([], $this->objBanco->arrSequencias);
        self::assertSame([], $this->listarComandos());
        self::assertSame(['abrir', 'cancelar'], $this->objBanco->arrTransacoes);
    }

    // Alterar

    /** RN-APT-003. */
    public function testAlterarExigePermissaoDeAlterar(): void
    {
        $this->objSessao->negarPermissao('md_apt_etapa_pl_doc_modelo_alterar');
        $objRN = $this->criarRNComValidacaoNuncaChamada();

        $e = self::capturarInfraException(fn() => $objRN->alterar($this->criarAssociacao(7, self::PROTOCOLO_MODELO, 5)));

        self::assertSame('Acesso negado a este recurso (md_apt_etapa_pl_doc_modelo_alterar)', $e->getStrDescricao());
        self::assertSame([], $this->listarComandos());
    }

    /** RF-APT-008. */
    public function testAlterarSemProtocoloInformaOCampo(): void
    {
        $objRN = $this->criarRNComValidacaoNuncaChamada();

        $e = self::capturarInfraException(fn() => $objRN->alterar($this->criarAssociacao(7, '', 5)));

        self::assertSame(['Protocolo do documento modelo não informado.'], self::listarValidacoes($e));
        self::assertSame([], $this->listarComandos());
    }

    /** RF-APT-006.C1. */
    public function testAlterarTrocaODocumentoModeloDaAssociacao(): void
    {
        $objRN = $this->criarRNComModeloValido(self::PROTOCOLO_MODELO, 777);

        $objRN->alterar($this->criarAssociacao(7, self::PROTOCOLO_MODELO, 5));

        self::assertCount(1, $this->objBanco->arrComandos);
        $arrComando = self::lerComando($this->objBanco->arrComandos[0]);
        self::assertSame('md_apt_etapa_pl_doc_modelo', $arrComando['tabela']);
        self::assertEquals(777, $arrComando['colunas']['id_documento']);
        self::assertEquals(['id_md_apt_etapa_pl_doc_modelo' => 5], $arrComando['filtro']);
        self::assertSame(['abrir', 'confirmar'], $this->objBanco->arrTransacoes);
    }

    /** RF-APT-006.C2. */
    public function testAlterarComModeloInvalidoMantemOModeloAnterior(): void
    {
        $objRN = $this->criarRNComModeloInvalido('Documento ' . self::PROTOCOLO_MODELO . ' não encontrado.');

        $e = self::capturarInfraException(fn() => $objRN->alterar($this->criarAssociacao(7, self::PROTOCOLO_MODELO, 5)));

        self::assertSame(['Documento ' . self::PROTOCOLO_MODELO . ' não encontrado.'], self::listarValidacoes($e));
        self::assertSame([], $this->listarComandos());
    }

    // Excluir

    /** RN-APT-003. */
    public function testExcluirExigePermissaoDeExcluir(): void
    {
        $this->objSessao->negarPermissao('md_apt_etapa_pl_doc_modelo_excluir');

        $e = self::capturarInfraException(fn() => (new MdAptEtapaPlDocModeloRN())->excluir([$this->criarChave(5)]));

        self::assertSame('Acesso negado a este recurso (md_apt_etapa_pl_doc_modelo_excluir)', $e->getStrDescricao());
        self::assertSame([], $this->listarComandos());
    }

    /** RF-APT-007.C2. */
    public function testExcluirRemoveCadaAssociacaoSelecionadaNaMesmaTransacao(): void
    {
        (new MdAptEtapaPlDocModeloRN())->excluir([$this->criarChave(5), $this->criarChave(9)]);

        self::assertCount(2, $this->objBanco->arrComandos);
        $arrPrimeiro = self::lerComando($this->objBanco->arrComandos[0]);
        $arrSegundo = self::lerComando($this->objBanco->arrComandos[1]);
        self::assertSame('md_apt_etapa_pl_doc_modelo', $arrPrimeiro['tabela']);
        self::assertEquals(['id_md_apt_etapa_pl_doc_modelo' => 5], $arrPrimeiro['filtro']);
        self::assertEquals(['id_md_apt_etapa_pl_doc_modelo' => 9], $arrSegundo['filtro']);
        self::assertSame(['abrir', 'confirmar'], $this->objBanco->arrTransacoes);
    }

    /** RF-APT-007: a exclusão de várias associações é tudo ou nada. */
    public function testExcluirDesfazTudoQuandoUmaAssociacaoNaoExisteMais(): void
    {
        $this->objBanco->afetarLinhas(1, 0);

        self::capturarInfraException(fn() => (new MdAptEtapaPlDocModeloRN())->excluir([$this->criarChave(5), $this->criarChave(9)]));

        self::assertCount(2, $this->objBanco->arrComandos);
        self::assertSame(['abrir', 'cancelar'], $this->objBanco->arrTransacoes);
    }

    // Consultar, listar e contar

    /** RN-APT-003: as leituras da administração usam a permissão de listar. */
    #[DataProvider('operacoesDeLeitura')]
    public function testLeituraExigePermissaoDeListar(string $strOperacao): void
    {
        $this->objSessao->negarPermissao('md_apt_etapa_pl_doc_modelo_listar');
        $objDTO = new MdAptEtapaPlDocModeloDTO();
        $objDTO->retNumIdMdAptEtapaPlDocModelo();

        $e = self::capturarInfraException(fn() => (new MdAptEtapaPlDocModeloRN())->$strOperacao($objDTO));

        self::assertSame('Acesso negado a este recurso (md_apt_etapa_pl_doc_modelo_listar)', $e->getStrDescricao());
        self::assertSame([], $this->listarConsultas());
    }

    /** @return iterable<string, array{string}> */
    public static function operacoesDeLeitura(): iterable
    {
        yield 'consultar' => ['consultar'];
        yield 'listar' => ['listar'];
        yield 'contar' => ['contar'];
    }

    /** RF-APT-002: a listagem recebe o item e o protocolo do documento modelo de cada associação. */
    public function testListarDevolveItemEProtocoloDeCadaAssociacao(): void
    {
        $this->objBanco->responder('/ FROM md_apt_etapa_pl_doc_modelo /', [
            ['idmdaptetapapldocmodelo' => 5, 'iditemetapa' => 7, 'protocoloformatado' => self::PROTOCOLO_MODELO],
            ['idmdaptetapapldocmodelo' => 9, 'iditemetapa' => 8, 'protocoloformatado' => '53500.000011/2026-02'],
        ]);
        $objDTO = new MdAptEtapaPlDocModeloDTO();
        $objDTO->retNumIdMdAptEtapaPlDocModelo();
        $objDTO->retNumIdItemEtapa();
        $objDTO->retStrProtocoloFormatado();

        $arrResultado = (new MdAptEtapaPlDocModeloRN())->listar($objDTO);

        self::assertCount(2, $arrResultado);
        self::assertEquals(7, $arrResultado[0]->getNumIdItemEtapa());
        self::assertSame(self::PROTOCOLO_MODELO, $arrResultado[0]->getStrProtocoloFormatado());
        self::assertEquals(9, $arrResultado[1]->getNumIdMdAptEtapaPlDocModelo());
        self::assertSame('53500.000011/2026-02', $arrResultado[1]->getStrProtocoloFormatado());
    }

    // Consulta do evento de geração de documento

    /** RF-APT-018: o evento consulta a associação sem exigir as permissões do módulo. */
    public function testConsultaDoEventoNaoExigePermissaoDoModulo(): void
    {
        foreach (['listar', 'cadastrar', 'alterar', 'excluir'] as $strOperacao) {
            $this->objSessao->negarPermissao('md_apt_etapa_pl_doc_modelo_' . $strOperacao);
        }
        $this->objBanco->responder('/ FROM md_apt_etapa_pl_doc_modelo /', [
            ['idmdaptetapapldocmodelo' => 5, 'iddocumento' => 900, 'protocoloformatado' => self::PROTOCOLO_MODELO],
        ]);

        $objAssociacao = (new MdAptEtapaPlDocModeloRN())->consultarPorItemEtapaRuntime(7);

        self::assertEquals(900, $objAssociacao->getDblIdDocumento());
        self::assertSame(self::PROTOCOLO_MODELO, $objAssociacao->getStrProtocoloFormatado());
        self::assertEquals([7], self::listarValoresLigados($this->objBanco->arrConsultas[0]));
        self::assertSame([], $this->objSessao->arrRecursosValidados);
    }

    /** RF-APT-012.C3. */
    public function testConsultaDoEventoSemAssociacaoDevolveNulo(): void
    {
        self::assertNull((new MdAptEtapaPlDocModeloRN())->consultarPorItemEtapaRuntime(7));
    }

    // Substituição do conteúdo do documento gerado

    public function testSubstituicaoSemSecaoPrincipalNoModeloNaoGrava(): void
    {
        $e = self::capturarInfraException(fn() => (new MdAptEtapaPlDocModeloRN())->substituirConteudoDocumento(['idDocumentoGerado' => 10, 'idDocumentoModelo' => 20]));

        self::assertSame('Seção principal do documento modelo 20 não encontrada.', $e->getStrDescricao());
        self::assertSame([], $this->listarComandos());
        self::assertSame(['abrir', 'cancelar'], $this->objBanco->arrTransacoes);
    }

    public function testSubstituicaoSemVersaoVigenteNoModeloNaoGrava(): void
    {
        $this->objBanco->responder('/ FROM secao_documento /', [['idsecaodocumento' => 31]]);

        $e = self::capturarInfraException(fn() => (new MdAptEtapaPlDocModeloRN())->substituirConteudoDocumento(['idDocumentoGerado' => 10, 'idDocumentoModelo' => 20]));

        self::assertSame('Versão principal do documento modelo 20 não encontrada.', $e->getStrDescricao());
        self::assertSame([], $this->listarComandos());
        self::assertSame(['abrir', 'cancelar'], $this->objBanco->arrTransacoes);
    }

    // Auxiliares

    private function criarAssociacao(int $numIdItemEtapa, string $strProtocolo, ?int $numIdAssociacao = null): MdAptEtapaPlDocModeloDTO
    {
        $objDTO = new MdAptEtapaPlDocModeloDTO();
        $objDTO->setNumIdItemEtapa($numIdItemEtapa);
        $objDTO->setStrProtocoloFormatado($strProtocolo);
        if ($numIdAssociacao === null) {
            return $objDTO;
        }
        $objDTO->setNumIdMdAptEtapaPlDocModelo($numIdAssociacao);
        return $objDTO;
    }

    private function criarChave(int $numIdAssociacao): MdAptEtapaPlDocModeloDTO
    {
        $objDTO = new MdAptEtapaPlDocModeloDTO();
        $objDTO->setNumIdMdAptEtapaPlDocModelo($numIdAssociacao);
        return $objDTO;
    }

    /**
     * RN real com validarProtocoloModelo trocado por um mock que exige o protocolo informado e
     * devolve o documento como modelo válido.
     */
    private function criarRNComModeloValido(string $strProtocoloEsperado, int $numIdDocumento): MdAptEtapaPlDocModeloRN
    {
        $objDocumentoDTO = new DocumentoDTO();
        $objDocumentoDTO->setDblIdDocumento($numIdDocumento);
        $objDocumentoDTO->setStrProtocoloDocumentoFormatado(trim($strProtocoloEsperado));
        $objDocumentoDTO->setStrStaDocumento(DocumentoRN::$TD_EDITOR_INTERNO);

        $objRN = $this->getMockBuilder(MdAptEtapaPlDocModeloRN::class)->onlyMethods(['validarProtocoloModelo'])->getMock();
        $objRN->expects(self::once())->method('validarProtocoloModelo')->with($strProtocoloEsperado)->willReturn($objDocumentoDTO);
        return $objRN;
    }

    private function criarRNComModeloInvalido(string $strMotivo): MdAptEtapaPlDocModeloRN
    {
        $objInfraException = new InfraException();
        $objInfraException->adicionarValidacao($strMotivo);

        $objRN = $this->getMockBuilder(MdAptEtapaPlDocModeloRN::class)->onlyMethods(['validarProtocoloModelo'])->getMock();
        $objRN->expects(self::once())->method('validarProtocoloModelo')->willThrowException($objInfraException);
        return $objRN;
    }

    private function criarRNComValidacaoNuncaChamada(): MdAptEtapaPlDocModeloRN
    {
        $objRN = $this->getMockBuilder(MdAptEtapaPlDocModeloRN::class)->onlyMethods(['validarProtocoloModelo'])->getMock();
        $objRN->expects(self::never())->method('validarProtocoloModelo');
        return $objRN;
    }
}
