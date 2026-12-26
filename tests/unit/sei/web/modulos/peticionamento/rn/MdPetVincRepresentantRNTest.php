<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php';
require_once '/opt/sei/web/modulos/peticionamento/int/MdPetExcecaoINT.php';
require_once '/opt/sei/web/modulos/peticionamento/int/MdPetRastreioINT.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetVinculoDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetVinculoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetVinculoBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetVinculoUsuExtRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetVincRepresentantDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetVincRepresentantBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetVincRepresentantRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetVincTpProcessoDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetVincTpProcessoBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetVincTpProcessoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetVincDocumentoDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetVincDocumentoBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetVincDocumentoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetAvisoRollbackRN.php';

/**
 * Alteração de Responsável Legal: quando a alteração falha, o encerramento do responsável legal anterior é desfeito em
 * uma só transação, e o usuário recebe mensagem sem detalhes técnicos. O banco e a sessão são test doubles.
 */
#[CoversClass(MdPetVincRepresentantRN::class)]
final class MdPetVincRepresentantRNTest extends BaseTest
{
    private const MSG_ALTERACAO_NAO_CONCLUIDA = 'Não foi possível concluir a alteração do Responsável Legal, e nada foi alterado. Tente novamente. Se o erro continuar, entre em contato com a gestão do SEI deste órgão.';
    private const MSG_ALTERACAO_NAO_DESFEITA = 'Não foi possível concluir a alteração do Responsável Legal. Não tente novamente. Entre em contato com a gestão do SEI deste órgão e informe o processo 53500.000001/2026-01.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->responderParametrosDeEmail();
        // O construtor da PaginaSEI exige configuração de sessão que os testes não têm; a tabela dinâmica só lê a string
        self::definirEstatico(PaginaSEI::class, 'instance', (new ReflectionClass(PaginaSEI::class))->newInstanceWithoutConstructor());
        // O construtor do FeedSEIProtocolos lê o grupo Solr, que a configuração dos testes não tem; sem feed, nada é indexado
        $objFeeds = (new ReflectionClass(FeedSEIProtocolos::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(FeedSEIProtocolos::class, 'arrObjInfraIFeed'))->setValue($objFeeds, []);
        self::definirEstatico(FeedSEIProtocolos::class, 'instance', $objFeeds);
    }

    protected function tearDown(): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', null);
        self::definirEstatico(PaginaSEI::class, 'instance', null);
        self::definirEstatico(FeedSEIProtocolos::class, 'instance', null);
        parent::tearDown();
    }

    /**
     * RT-PET-018: a alteração falha por falta de configuração da vinculação, depois de encerrar o responsável legal
     * anterior. O desfazimento confirma uma vez, com o representante e a justificativa juntos, ou cancela os dois. Com o
     * novo responsável legal ainda ativo, porque o desfazimento da alteração falhou, o anterior não volta.
     *
     * @param array{recurso_negado: string, responsavel_ativo: list<array<string, int>>} $preparar
     * @param array{transacoes: list<string>, tabelas_gravadas: list<string>, mensagens: list<string>, rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('desfazimentosDaAlteracao')]
    public function testDesfazimentoDaAlteracaoRodaEmUmaSoTransacao(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objSessao->negarPermissao($preparar['recurso_negado']);
        $this->objBanco->responder('/ FROM md_pet_vinculo_documento /', [['idmdpetvincdocumento' => 5]]);
        $this->objBanco->responder('/ FROM md_pet_vinculo_represent /', $preparar['responsavel_ativo']);
        $this->objBanco->responder('/ FROM md_pet_vinculo /', [['idprotocolo' => 18513324]]);
        $this->objBanco->responder('/ FROM procedimento /', [['idprocedimento' => 18513324, 'protocoloprocedimentoformatado' => '53500.000001/2026-01']]);
        $objMdPetVincRepresentantRN = $this->getMockBuilder(MdPetVincRepresentantRN::class)
            ->onlyMethods(['prepararProcessosAlteracaoResponsavelLegalControlado'])
            ->getMock();
        $objMdPetVincRepresentantRN->method('prepararProcessosAlteracaoResponsavelLegalControlado')->willReturn([
            'rollbackAlteracaoRespLegal' => ['idVinculo' => 3, 'idRepresentante' => 7, 'estadoAnterior' => 'A', 'motivoAnterior' => null, 'dataEncerramentoAnterior' => null, 'idDocumentoJustificativa' => 18513330],
        ]);

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objMdPetVincRepresentantRN->realizarProcessosAlteracaoResponsavelLegal([]));

        // Assert
        self::assertSame($resultadoEsperado['transacoes'], $this->objBanco->arrTransacoes);
        self::assertSame($resultadoEsperado['tabelas_gravadas'], array_column(array_map(self::lerComando(...), $this->objBanco->arrComandos), 'tabela'));
        self::assertSame($resultadoEsperado['mensagens'], self::listarValidacoes($objValidacao));
        self::assertSame($resultadoEsperado['rastro'], array_slice($this->listarRastro(), 4));
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, list<string>>}> */
    public static function desfazimentosDaAlteracao(): iterable
    {
        yield 'desfazimento até o fim' => [
            'preparar' => ['recurso_negado' => 'recurso_fora_do_desfazimento', 'responsavel_ativo' => []],
            'resultadoEsperado' => [
                'transacoes' => ['abrir', 'confirmar', 'abrir', 'cancelar', 'abrir', 'confirmar'],
                'tabelas_gravadas' => ['md_pet_vinculo_represent', 'md_pet_vinculo_documento'],
                'mensagens' => [self::MSG_ALTERACAO_NAO_CONCLUIDA],
                'rastro' => [
                    'Encerramento do Responsável Legal anterior: rollback iniciado para devolver o responsável legal anterior como estava.',
                    'Encerramento do Responsável Legal anterior, rollback passo 1: responsável legal anterior 7 restaurado.',
                    'Encerramento do Responsável Legal anterior, rollback passo 2: ligação do documento 18513330 com o responsável legal anterior removida.',
                    'Encerramento do Responsável Legal anterior: rollback concluído com sucesso.',
                    'Aviso enviado por e-mail ao administrador do SEI: rollback acionado.',
                ],
            ],
        ];
        yield 'falha ao excluir a ligação da justificativa' => [
            'preparar' => ['recurso_negado' => 'md_pet_vinc_documento_excluir', 'responsavel_ativo' => []],
            'resultadoEsperado' => [
                'transacoes' => ['abrir', 'confirmar', 'abrir', 'cancelar', 'abrir', 'cancelar', 'abrir', 'confirmar'],
                'tabelas_gravadas' => ['md_pet_vinculo_represent', 'infra_log'],
                'mensagens' => [self::MSG_ALTERACAO_NAO_DESFEITA],
                'rastro' => [
                    'Encerramento do Responsável Legal anterior: rollback iniciado para devolver o responsável legal anterior como estava.',
                    'Encerramento do Responsável Legal anterior, rollback passo 1: responsável legal anterior 7 restaurado.',
                    'Passo das HH:MM:SS cancelado pelo banco junto com a transação que falhou: Encerramento do Responsável Legal anterior, rollback passo 1: responsável legal anterior 7 restaurado.',
                    'Encerramento do Responsável Legal anterior: o rollback falhou no vínculo 3, e o banco manteve tudo como estava antes dele. O vínculo precisa de correção manual. Local técnico: InfraException em <local>.',
                    'Aviso enviado por e-mail ao administrador do SEI: rollback falhou.',
                ],
            ],
        ];
        yield 'novo responsável legal ainda ativo' => [
            'preparar' => ['recurso_negado' => 'recurso_fora_do_desfazimento', 'responsavel_ativo' => [['idmdpetvinculorepresent' => 8]]],
            'resultadoEsperado' => [
                'transacoes' => ['abrir', 'confirmar', 'abrir', 'cancelar', 'abrir', 'confirmar'],
                'tabelas_gravadas' => [],
                'mensagens' => [self::MSG_ALTERACAO_NAO_CONCLUIDA],
                'rastro' => [
                    'Encerramento do Responsável Legal anterior: rollback iniciado para devolver o responsável legal anterior como estava.',
                    'Encerramento do Responsável Legal anterior: rollback dispensado, porque o vínculo 3 já tem responsável legal ativo ou suspenso.',
                    'Encerramento do Responsável Legal anterior: rollback concluído com sucesso.',
                    'Aviso enviado por e-mail ao administrador do SEI: rollback acionado.',
                ],
            ],
        ];
    }

    /**
     * RT-PET-019: falha técnica ao encerrar o responsável legal anterior, em que o banco já cancelou tudo, recebe a mesma
     * mensagem, sem nenhum comando de desfazimento.
     */
    #[DataProvider('falhasNoEncerramento')]
    public function testFalhaAoEncerrarOResponsavelAnteriorDizQueNadaFoiAlterado(string $strErro): void
    {
        // Arrange
        $objMdPetVincRepresentantRN = $this->getMockBuilder(MdPetVincRepresentantRN::class)
            ->onlyMethods(['prepararProcessosAlteracaoResponsavelLegalControlado'])
            ->getMock();
        $objMdPetVincRepresentantRN->method('prepararProcessosAlteracaoResponsavelLegalControlado')->willThrowException(new InfraException($strErro));

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objMdPetVincRepresentantRN->realizarProcessosAlteracaoResponsavelLegal([]));

        // Assert
        self::assertSame([self::MSG_ALTERACAO_NAO_CONCLUIDA], self::listarValidacoes($objValidacao));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{string}> */
    public static function falhasNoEncerramento(): iterable
    {
        yield 'falha ao gravar o encerramento' => ['Falha no encerramento.'];
    }

    /**
     * RT-PET-024 e RT-PET-026: a alteração recusa o Complemento com caractere que o SEI não aceita e o arquivo que não está
     * mais na área temporária antes de encerrar o responsável legal anterior, sem gravar nada.
     *
     * @param array{complemento: string, arquivo_temporario: string} $preparar
     * @param array{mensagens: list<string>} $resultadoEsperado
     */
    #[DataProvider('documentosRecusadosAntesDeGravar')]
    public function testAlteracaoRecusaDocumentoAntesDeEncerrarOResponsavelAnterior(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', 'B');
        $objMdPetVincRepresentantRN = $this->getMockBuilder(MdPetVincRepresentantRN::class)
            ->onlyMethods(['prepararProcessosAlteracaoResponsavelLegalControlado'])
            ->getMock();
        $objMdPetVincRepresentantRN->expects($this->never())->method('prepararProcessosAlteracaoResponsavelLegalControlado');
        $arrColunas = array_fill(0, 14, '');
        $arrColunas[2] = $preparar['complemento'];
        $arrColunas[7] = $preparar['arquivo_temporario'];
        $arrColunas[9] = 'Contrato social.pdf';

        // Act
        $objValidacao = self::capturarInfraException(fn() => $objMdPetVincRepresentantRN->realizarProcessosAlteracaoResponsavelLegal(['hdnTbDocumento' => implode(chr(0xB1), $arrColunas)]));

        // Assert
        self::assertSame($resultadoEsperado['mensagens'], self::listarValidacoes($objValidacao));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{preparar: array{complemento: string, arquivo_temporario: string}, resultadoEsperado: array{mensagens: list<string>}}> */
    public static function documentosRecusadosAntesDeGravar(): iterable
    {
        yield 'complemento_com_caractere_nao_aceito' => [
            'preparar' => ['complemento' => 'Procurac&#807;a&#771;o e alterac&#807;a&#771;o contratual 26', 'arquivo_temporario' => 'md-pet-alteracao-tmp'],
            'resultadoEsperado' => ['mensagens' => ['O campo "Complemento do Tipo de Documento" contém caracteres que o SEI não aceita. Tente digitar em vez de copiar e colar.']],
        ];
        yield 'arquivo_que_sumiu_da_area_temporaria' => [
            'preparar' => ['complemento' => 'Contrato social', 'arquivo_temporario' => 'md-pet-arquivo-apagado-pela-limpeza'],
            'resultadoEsperado' => ['mensagens' => ['Entre o carregamento dos arquivos e a conclusão passou-se muito tempo e o arquivo carregado não está mais disponível para concluir o Peticionamento. Feche essa janela e repita o procedimento do início.']],
        ];
    }

    /**
     * RF-PET-052: o documento de suspensão do responsável legal, de uma procuração e de várias procurações traz a
     * justificativa do fluxo. Nos documentos de procuração do agendamento de CPF, só a descrição da situação fica em negrito.
     *
     * @param array{montador: string, parametros: array<string, mixed>} $preparar
     * @param array{trecho: string} $resultadoEsperado
     */
    #[DataProvider('justificativasDosDocumentos')]
    public function testDocumentoDeSuspensaoTrazAJustificativaDoFluxo(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $arrParametros = $this->montarParametrosDoDocumento($preparar['parametros']);

        // Act
        $strHtml = (new ReflectionMethod(MdPetVincRepresentantRN::class, $preparar['montador']))->invoke(new MdPetVincRepresentantRN(), $arrParametros);

        // Assert
        self::assertStringContainsString($resultadoEsperado['trecho'], $strHtml);
    }

    /**
     * @param array<string, mixed> $arrCaso
     * @param list<string> $arrParagrafosEsperados
     */
    #[DataProvider('paragrafosFinaisDosDocumentosDeProcuracao')]
    public function testDocumentoDeProcuracaoTerminaComOsParagrafosDoFluxo(string $strMontador, array $arrCaso, array $arrParagrafosEsperados): void
    {
        $arrParametros = $this->montarParametrosDoDocumento($arrCaso);
        $arrParametros['objusuario']->setStrSiglaOrgao('ABC');
        $arrParametros['objusuario']->setStrDescricaoOrgao('Órgão de teste');

        $strHtml = (new ReflectionMethod(MdPetVincRepresentantRN::class, $strMontador))->invoke(new MdPetVincRepresentantRN(), $arrParametros);

        $objDom = new DOMDocument();
        $objDom->loadHTML('<meta charset="ISO-8859-1">' . $strHtml);
        $arrParagrafos = [];
        foreach ($objDom->getElementsByTagName('p') as $objParagrafo) {
            $arrParagrafos[] = mb_convert_encoding(trim($objParagrafo->textContent), 'ISO-8859-1', 'UTF-8');
        }
        self::assertSame($arrParagrafosEsperados, array_slice($arrParagrafos, -2));
    }

    /** @return iterable<string, array{string, array<string, mixed>, list<string>}> */
    public static function paragrafosFinaisDosDocumentosDeProcuracao(): iterable
    {
        $strPortal = 'A existência deste instrumento de Suspensão de Procuração, do processo e dos documentos acima indicados pode ser conferida no Portal na Internet do(a) Agência Nacional de Telecomunicações.';
        $arrParagrafosPessoaFisica = [
            'Pelo presente instrumento de Suspensão de Procuração Eletrônica, a Administração do SEI-ABC suspendeu as Procurações Eletrônicas concedidas pela Pessoa Física acima indicada como Representado, de acordo com a Justificativa acima.',
            $strPortal,
        ];
        yield 'agendamento individual para pessoa física' => [
            '_montarHtmlSuspensaoProcuracaoDetalhada',
            ['agendamento' => true, 'numeroSei' => '', 'outorganteTipoPessoa' => 'F', 'justificativaAgendamento' => 'Situação cadastral do CPF na Receita Federal: código 3.'],
            $arrParagrafosPessoaFisica,
        ];
        yield 'agendamento coletivo para pessoa física' => [
            '_montarHtmlSuspensaoSimplificado',
            ['agendamento' => true, 'numeroSei' => '', 'outorganteTipoPessoa' => 'F', 'justificativaAgendamento' => 'Situação cadastral do CPF na Receita Federal: código 3.'],
            $arrParagrafosPessoaFisica,
        ];
        yield 'agendamento coletivo para pessoa jurídica' => [
            '_montarHtmlSuspensaoSimplificado',
            ['agendamento' => true, 'numeroSei' => '', 'justificativaAgendamento' => 'Motivo da suspensão de teste'],
            ['Pelo presente instrumento de Suspensão de Procuração Eletrônica, a Administração do SEI-ABC suspendeu as Procurações Eletrônicas concedidas pela Pessoa Jurídica acima indicada como Representado, de acordo com a Justificativa acima.', $strPortal],
        ];
        yield 'suspensão manual coletiva' => [
            '_montarHtmlSuspensaoSimplificado',
            ['agendamento' => false, 'numeroSei' => '0001234'],
            [
                'Pelo presente instrumento de Suspensão de Procuração Eletrônica, a Administração do SEI-ABC suspendeu o cadastro do Usuário Externo acima indicado como Representado e, assim, todas as Procurações Eletrônicas concedidas para representá-lo restam igualmente suspensas até que o seu cadastro seja restabelecido.',
                $strPortal,
            ],
        ];
    }

    /**
     * @param list<string> $arrCamposEsperados
     * @param list<string> $arrTitulosEsperados
     */
    #[DataProvider('formatosDosDocumentosDeProcuracao')]
    public function testDocumentoDeProcuracaoOrganizaOsCamposDaSuspensao(string $strMontador, bool $bolAgendamento, array $arrCamposEsperados, array $arrTitulosEsperados = []): void
    {
        $objRN = $this->createPartialMock(MdPetVincRepresentantRN::class, ['_buscarProcuracaoDocNum']);
        $objRN->method('_buscarProcuracaoDocNum')->willReturnMap([[1, '0001111'], [2, '0002222']]);
        $arrProcuradores = [];
        foreach ([1 => 'PROCURADOR UM', 2 => 'PROCURADOR DOIS'] as $numId => $strNome) {
            $objProcurador = new MdPetVincRepresentantDTO();
            $objProcurador->setNumIdMdPetVinculoRepresent($numId);
            $objProcurador->setStrNomeProcurador($strNome);
            $arrProcuradores[] = $objProcurador;
        }
        $arrParametros = $this->montarParametrosDoDocumento([
            'agendamento' => $bolAgendamento,
            'numeroSei' => $bolAgendamento ? '' : '0001234',
            'justificativaAgendamento' => $bolAgendamento ? 'Motivo da suspensão de teste' : null,
            'arrObjMdPetVincRepresentant' => $arrProcuradores,
            'tipoProcuracao' => MdPetVincRepresentantRN::$PE_PROCURADOR_SIMPLES,
            'tipoVinculo' => MdPetVincRepresentantRN::$PE_PROCURADOR_SIMPLES,
            'abrangencia' => MdPetVincRepresentantRN::$PR_QUALQUER,
            'abrangenciaTipo' => 'Qualquer Processo em Nome do Outorgante',
        ]);

        $strHtml = (new ReflectionMethod(MdPetVincRepresentantRN::class, $strMontador))->invoke($objRN, $arrParametros);

        $objDom = new DOMDocument();
        $objDom->loadHTML('<meta charset="ISO-8859-1">' . $strHtml);
        $objXPath = new DOMXPath($objDom);
        $arrCampos = [];
        foreach ($objXPath->query('//table//tr[count(td)=2]/td[1]') as $objRotulo) {
            $arrCampos[] = mb_convert_encoding($objRotulo->textContent, 'ISO-8859-1', 'UTF-8');
            if ($bolAgendamento && $objRotulo->textContent !== 'Justificativa:') {
                self::assertStringContainsString('font: bold ', $objRotulo->getAttribute('style'));
            }
        }
        self::assertSame($arrCamposEsperados, $arrCampos);
        if ($bolAgendamento) {
            $arrTitulos = [];
            foreach ($objXPath->query('//table//tr/td[@colspan="2" and contains(., ":")]') as $objTitulo) {
                $strTitulo = mb_convert_encoding($objTitulo->textContent, 'ISO-8859-1', 'UTF-8');
                self::assertStringContainsString('font: normal ', $objTitulo->getAttribute('style'), $strTitulo);
                $arrTitulos[] = $strTitulo;
            }
            self::assertSame($arrTitulosEsperados, $arrTitulos);
        }
        self::assertStringContainsString('0001111', $strHtml);
        self::assertStringContainsString($strMontador === '_montarHtmlSuspensaoSimplificado' ? 'PROCURADOR DOIS' : 'RESPONSAVEL FICTICIO', $strHtml);
    }

    /** @return iterable<string, array{string, bool, list<string>, 3?: list<string>}> */
    public static function formatosDosDocumentosDeProcuracao(): iterable
    {
        $arrTitulos = ['Dados da Suspensão de Procuração Eletrônica:', 'Representado:', 'Representante:'];
        yield 'agendamento individual' => [
            '_montarHtmlSuspensaoProcuracaoDetalhada', true,
            ['Data e Horário:', 'Número do Processo:', 'Nome:', 'Procuração:', 'Nome:', 'Validade:', 'Abrangência:', 'Justificativa:'],
            [...$arrTitulos, 'Dados da Procuração Eletrônica:'],
        ];
        yield 'agendamento coletivo' => [
            '_montarHtmlSuspensaoSimplificado', true,
            ['Data e Horário:', 'Número do Processo:', 'Nome:', 'Procuração:', 'Nome:', 'Procuração:', 'Nome:', 'Justificativa:'],
            $arrTitulos,
        ];
        yield 'suspensão manual coletiva' => ['_montarHtmlSuspensaoSimplificado', false, ['Nome:', 'Procuração:', 'Nome:', 'Procuração:', 'Nome:', 'Documento de Justificativa:', 'Data:', 'Processo:']];
    }

    /**
     * Parâmetros que os montadores dos documentos de suspensão leem, sem consulta ao banco, com os do caso por cima.
     *
     * @param array<string, mixed> $arrCaso
     * @return array<string, mixed>
     */
    private function montarParametrosDoDocumento(array $arrCaso): array
    {
        $objVinculoRepresent = new MdPetVincRepresentantDTO();
        $objVinculoRepresent->setStrCNPJ('11222333000181');
        $objVinculoRepresent->setStrTpVinc($arrCaso['outorganteTipoPessoa'] ?? 'J');
        $objVinculo = new MdPetVinculoDTO();
        $objVinculo->setDthDataVinculo('03/02/2021 20:11:05');
        $objVinculo->setStrProtocoloFormatado('53500.000001/2026-01');
        $objProcedimento = new ProcedimentoDTO();
        $objProcedimento->setStrProtocoloProcedimentoFormatado('53500.000001/2026-01');
        $objUsuario = new UsuarioDTO();
        $objUsuario->setStrSiglaOrgao('ANATEL');
        $objUsuario->setStrDescricaoOrgao('Agência Nacional de Telecomunicações');

        return array_merge([
            'ortoganteNome' => 'EMPRESA FICTICIA DE TESTE LTDA',
            'ortogadoNome' => 'RESPONSAVEL FICTICIO',
            'vinculoRepresent' => $objVinculoRepresent,
            'objVinculo' => $objVinculo,
            'procedimento' => $objProcedimento,
            'objusuario' => $objUsuario,
            'arrObjMdPetVincRepresentant' => [],
            'tipoProcuracao' => MdPetVincRepresentantRN::$PE_PROCURADOR_ESPECIAL,
            'tipoVinculo' => MdPetVincRepresentantRN::$PE_PROCURADOR_ESPECIAL,
            'outorganteTipoPessoa' => 'J',
            'procuracao_doc_num' => '0001111',
        ], $arrCaso);
    }

    /**
     * RF-PET-052: o documento do responsável legal usa o rótulo de justificativa do fluxo.
     *
     * @param array{agendamento: bool, numeroSei: ?string, justificativaAgendamento?: string} $arrCaso
     */
    #[DataProvider('rotulosDaJustificativaDoResponsavelLegal')]
    public function testDocumentoDoResponsavelLegalUsaORotuloDaJustificativaDoFluxo(array $arrCaso, string $strRotulo): void
    {
        $arrParametros = $this->montarParametrosDoDocumento($arrCaso);

        $strHtml = (new ReflectionMethod(MdPetVincRepresentantRN::class, '_montarHtmlSuspensaoResponsavelLegal'))->invoke(new MdPetVincRepresentantRN(), $arrParametros);

        self::assertStringContainsString('>' . $strRotulo . ':</td>', $strHtml);
    }

    /** @return iterable<string, array{array{agendamento: bool, numeroSei: ?string, justificativaAgendamento?: string}, string}> */
    public static function rotulosDaJustificativaDoResponsavelLegal(): iterable
    {
        yield 'agendamento de CNPJ' => [['agendamento' => true, 'numeroSei' => null, 'justificativaAgendamento' => 'Motivo da suspensão de teste'], 'Justificativa'];
        yield 'agendamento de CPF' => [['agendamento' => true, 'numeroSei' => null], 'Documento de Justificativa'];
        yield 'suspensão manual' => [['agendamento' => false, 'numeroSei' => '0001234'], 'Documento de Justificativa'];
    }

    /** @return iterable<string, array{array{montador: string, parametros: array<string, mixed>}, array{trecho: string}}> */
    public static function justificativasDosDocumentos(): iterable
    {
        $strDivergencia = 'Suspensão ocorrida automaticamente em razão de a consulta à Receita Federal indicar como Responsável Legal da Pessoa Jurídica pessoa diferente do Responsável Legal vinculado.';
        $strSituacao = 'Suspensão ocorrida automaticamente em razão de a consulta à Receita Federal retornar a situação cadastral da Pessoa Jurídica como Baixada (código 08), diferente de "Ativa".';
        $strSituacaoHtml = 'Suspensão ocorrida automaticamente em razão de a consulta à Receita Federal retornar a situação cadastral da Pessoa Jurídica como Baixada (código 08), diferente de &quot;Ativa&quot;.';

        yield 'responsável legal no agendamento de CNPJ, por divergência' => [
            ['montador' => '_montarHtmlSuspensaoResponsavelLegal', 'parametros' => ['agendamento' => true, 'numeroSei' => null, 'justificativaAgendamento' => $strDivergencia]],
            ['trecho' => $strDivergencia],
        ];
        yield 'responsável legal no agendamento de CNPJ, por situação cadastral' => [
            ['montador' => '_montarHtmlSuspensaoResponsavelLegal', 'parametros' => ['agendamento' => true, 'numeroSei' => null, 'justificativaAgendamento' => $strSituacao]],
            ['trecho' => $strSituacaoHtml],
        ];
        yield 'responsável legal com situação da Receita com caractere especial' => [
            ['montador' => '_montarHtmlSuspensaoResponsavelLegal', 'parametros' => ['agendamento' => true, 'numeroSei' => null, 'justificativaAgendamento' => 'Situação <b>A & B</b>']],
            ['trecho' => 'Situação &lt;b&gt;A &amp; B&lt;/b&gt;'],
        ];
        yield 'responsável legal no agendamento de CPF' => [
            ['montador' => '_montarHtmlSuspensaoResponsavelLegal', 'parametros' => ['agendamento' => true, 'numeroSei' => null]],
            ['trecho' => 'Suspensão ocorrida automaticamente em razão da consulta à Receita Federal retornar situação cadastral da entidade como não "Ativa".'],
        ];
        yield 'responsável legal na suspensão manual' => [
            ['montador' => '_montarHtmlSuspensaoResponsavelLegal', 'parametros' => ['agendamento' => false, 'numeroSei' => '0001234']],
            ['trecho' => 'Suspensão ocorrida conforme formalizado no documento SEI nº 0001234'],
        ];
        yield 'uma procuração no agendamento de CNPJ' => [
            ['montador' => '_montarHtmlSuspensaoProcuracaoDetalhada', 'parametros' => ['agendamento' => true, 'numeroSei' => null, 'justificativaAgendamento' => $strSituacao]],
            ['trecho' => $strSituacaoHtml],
        ];
        yield 'CPF: uma procuração com descrição em negrito e código fora do negrito' => [
            ['montador' => '_montarHtmlSuspensaoProcuracaoDetalhada', 'parametros' => ['agendamento' => true, 'numeroSei' => null, 'justificativaAgendamento' => ['descricao' => 'Titular Falecido', 'codigo' => '3']]],
            ['trecho' => 'Suspensão ocorrida automaticamente em razão da situação cadastral do CPF na Receita Federal como <strong style="font-weight: bold;">Titular Falecido</strong> (código 03), diferente de &quot;Ativa&quot;.'],
        ];
        yield 'CPF: várias procurações com descrição escapada' => [
            ['montador' => '_montarHtmlSuspensaoSimplificado', 'parametros' => ['agendamento' => true, 'numeroSei' => null, 'justificativaAgendamento' => ['descricao' => 'Situação <b>A & B</b>', 'codigo' => '03']]],
            ['trecho' => '<strong style="font-weight: bold;">Situação &lt;b&gt;A &amp; B&lt;/b&gt;</strong> (código 03), diferente de &quot;Ativa&quot;.'],
        ];
        yield 'CPF: uma procuração sem descrição conserva a justificativa por código' => [
            ['montador' => '_montarHtmlSuspensaoProcuracaoDetalhada', 'parametros' => ['agendamento' => true, 'numeroSei' => null, 'justificativaAgendamento' => ['descricao' => '', 'codigo' => '3']]],
            ['trecho' => 'Suspensão ocorrida automaticamente em razão da situação cadastral do CPF na Receita Federal: código 3.'],
        ];
        yield 'CPF: documento do responsável legal permanece só com o código' => [
            ['montador' => '_montarHtmlSuspensaoResponsavelLegal', 'parametros' => ['agendamento' => true, 'numeroSei' => null, 'justificativaAgendamento' => ['descricao' => 'Titular Falecido', 'codigo' => '3']]],
            ['trecho' => 'Suspensão ocorrida automaticamente em razão da situação cadastral do CPF na Receita Federal: código 3.'],
        ];
        yield 'várias procurações no agendamento de CNPJ' => [
            ['montador' => '_montarHtmlSuspensaoSimplificado', 'parametros' => ['agendamento' => true, 'numeroSei' => null, 'justificativaAgendamento' => $strSituacao]],
            ['trecho' => $strSituacaoHtml],
        ];
        yield 'várias procurações na suspensão manual' => [
            ['montador' => '_montarHtmlSuspensaoSimplificado', 'parametros' => ['agendamento' => false, 'numeroSei' => '0001234']],
            ['trecho' => 'Suspensão corrida conforme formalizado no documento SEI nº 0001234'],
        ];
    }
}
