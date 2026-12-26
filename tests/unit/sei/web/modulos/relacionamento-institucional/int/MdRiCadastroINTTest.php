<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O modulo nao esta na ConfiguracaoSEI dos testes: o diretorio entra no autoload da InfraPHP so aqui.
infraAdicionarPath('/opt/sei/web/modulos/relacionamento-institucional');

/**
 * Combo de Cidade na insercao de Localidade do Cadastro (MdRiCadastroINT::listarCidadesPorUf).
 *
 * A capital vem primeiro e as demais cidades seguem em ordem alfabetica, como no CidadeINT do core.
 */
#[CoversClass(MdRiCadastroINT::class)]
final class MdRiCadastroINTTest extends BaseTest
{
    #[DataProvider('ufsValidas')]
    public function testListarCidadesPorUfOrdenaCapitalPrimeiroDepoisNome(int $numIdUf, string $strOrdenacaoEsperada): void
    {
        // Arrange
        $this->objBanco->responder('/FROM cidade\b/', [['idcidade' => 5300108, 'nome' => 'Brasilia']]);

        // Act
        MdRiCadastroINT::listarCidadesPorUf($numIdUf);

        // Assert
        self::assertCount(1, $this->objBanco->arrConsultas);
        self::assertSame($strOrdenacaoEsperada, self::lerOrdenacao($this->objBanco->arrConsultas[0]['sql']));
    }

    /** @return iterable<string, array{0: int, 1: string}> */
    public static function ufsValidas(): iterable
    {
        yield 'uf informada' => [27, 'cidade.sin_capital DESC, cidade.nome ASC'];
    }

    #[DataProvider('ufsRecusadas')]
    public function testListarCidadesPorUfSemUfValidaNaoConsultaOBanco(int $numIdUf): void
    {
        // Arrange
        $this->objBanco->responder('/FROM cidade\b/', [['idcidade' => 5300108, 'nome' => 'Brasilia']]);

        // Act
        $arrResultado = MdRiCadastroINT::listarCidadesPorUf($numIdUf);

        // Assert
        self::assertSame([], $arrResultado);
        self::assertSame([], $this->objBanco->arrConsultas);
    }

    /** @return iterable<string, array{0: int}> */
    public static function ufsRecusadas(): iterable
    {
        yield 'uf zero' => [0];
        yield 'uf negativa' => [-1];
    }

    /**
     * Filtro de Tipo de Contato da selecao de Entidade sem Grupo de Parametrizacao (MdRiCadastroINT::montarSelectTipoContato):
     * as opcoes sao os tipos de contato do Tipo de Controle de Demandas da tela.
     *
     * @param array{id_tipo: int, linhas: list<array<string, mixed>>} $preparar
     * @param array{opcoes: array<string, string>, consultas: int} $resultadoEsperado
     */
    #[DataProvider('tiposDeContatoDoSelect')]
    public function testMontarSelectTipoContatoListaOsTiposDoTipoDeControle(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_rel_tp_ctrl_dmd_cont\b/', $preparar['linhas']);

        // Act
        $strHtml = MdRiCadastroINT::montarSelectTipoContato('null', '', null, $preparar['id_tipo']);

        // Assert
        preg_match_all('/<option[^>]*value="([^"]*)"[^>]*>([^<]*)<\/option>/', $strHtml, $arrOpcoes);
        self::assertSame($resultadoEsperado['opcoes'], array_combine($arrOpcoes[1], $arrOpcoes[2]));
        self::assertCount($resultadoEsperado['consultas'], $this->objBanco->arrConsultas);
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>}> */
    public static function tiposDeContatoDoSelect(): iterable
    {
        yield 'tipo com dois tipos de contato' => [
            ['id_tipo' => 5, 'linhas' => [['idtipocontato' => 3, 'nomecontato' => 'Orgao Publico'], ['idtipocontato' => 7, 'nomecontato' => 'Parlamentar']]],
            ['opcoes' => ['null' => '', '3' => 'Orgao Publico', '7' => 'Parlamentar'], 'consultas' => 1],
        ];
        yield 'tipo sem tipo de contato' => [
            ['id_tipo' => 5, 'linhas' => []],
            ['opcoes' => ['null' => ''], 'consultas' => 1],
        ];
        yield 'sem Tipo de Controle na tela nao consulta o banco' => [
            ['id_tipo' => 0, 'linhas' => [['idtipocontato' => 3, 'nomecontato' => 'Orgao Publico']]],
            ['opcoes' => ['null' => ''], 'consultas' => 0],
        ];
    }

    /**
     * Validacao dos Demandantes antes de salvar o Cadastro (AJAX md_ri_validar_dados_demandante): a mensagem traz o
     * nome do Tipo de Contato e vai escapada no XML.
     */
    #[DataProvider('tiposContatoDemandante')]
    public function testRetornaXmlValidarDemandantesEscapaAMensagem(int $numIdTipoContato, string $strNomeTipoContato, string $strXmlEsperado): void
    {
        // Arrange
        $this->objSessao->setAtributo('md_ri_ctx_id_gp_param', 4);
        $this->objBanco->responder('/FROM md_ri_gp_param_regra\b/', [['idmdrigrupoparamregra' => 7, 'nomecamposei' => MdRiGrupoParamRegraDTO::CAMPO_TIPO_CONT_DEMANDANTE, 'sinexibir' => 'S']]);
        $this->objBanco->responder('/FROM md_ri_gp_param_regra_validacao\b/', [['idmdrigrupoparamregra' => 7, 'codigovalidacao' => MdRiGrupoParamRegraDTO::VALIDACAO_DEMANDANTE_CARGO]]);
        $this->objBanco->responder('/FROM md_ri_rel_gp_regra_tp_cont\b/', [['idmdrigrupoparamregra' => 7, 'idtipocontato' => 3]]);
        $this->objBanco->responder('/FROM contato\b/', [['idcontato' => 10, 'idtipocontato' => $numIdTipoContato, 'nometipocontato' => $strNomeTipoContato, 'stanatureza' => 'J', 'idcontatoassociado' => 10, 'sinenderecoassociado' => 'N']]);

        // Act
        $strXml = MdRiCadastroINT::retornaXmlValidarDemandantes([10]);

        // Assert
        self::assertSame($strXmlEsperado, $strXml);
    }

    /** @return iterable<string, array{0: int, 1: string, 2: string}> */
    public static function tiposContatoDemandante(): iterable
    {
        yield 'tipo de contato permitido' => [3, 'Pessoa Jurídica', '<Dados></Dados>'];
        yield 'tipo de contato nao permitido com caracteres especiais no nome' => [
            9,
            'Órgão <Público> & "Cia"',
            '<Dados><Mensagem>O Tipo de Contato do Demandante (Órgão &lt;Público&gt; &amp; &quot;Cia&quot;) não é permitido para este Tipo de Controle de Demanda.</Mensagem></Dados>',
        ];
    }

    /**
     * O AJAX recebe os ids do grid de Demandantes pelo POST: so ids inteiros positivos e sem repeticao chegam a
     * consulta dos contatos, e cada Demandante com pendencia vira um bloco da mensagem, separado por linha em branco.
     *
     * @param list<mixed> $arrIdContatoPost
     * @param array{ids_consultados: list<list<string>>, xml: string} $resultadoEsperado
     */
    #[DataProvider('idsContatoDoPost')]
    public function testRetornaXmlValidarDemandantesConfereSoOsIdsValidosDoGrid(array $arrIdContatoPost, array $resultadoEsperado): void
    {
        // Arrange
        $this->objSessao->setAtributo('md_ri_ctx_id_gp_param', 4);
        $this->objBanco->responder('/FROM md_ri_gp_param_regra\b/', [['idmdrigrupoparamregra' => 7, 'nomecamposei' => MdRiGrupoParamRegraDTO::CAMPO_TIPO_CONT_DEMANDANTE, 'sinexibir' => 'S']]);
        $this->objBanco->responder('/FROM md_ri_gp_param_regra_validacao\b/', [['idmdrigrupoparamregra' => 7, 'codigovalidacao' => MdRiGrupoParamRegraDTO::VALIDACAO_DEMANDANTE_CARGO]]);
        $this->objBanco->responder('/FROM md_ri_rel_gp_regra_tp_cont\b/', [['idmdrigrupoparamregra' => 7, 'idtipocontato' => 3]]);
        $this->objBanco->responder('/FROM contato\b/', [
            ['idcontato' => 10, 'nome' => 'Ana', 'idtipocontato' => 9, 'nometipocontato' => 'Cidadao', 'stanatureza' => 'J', 'idcontatoassociado' => 10, 'sinenderecoassociado' => 'N'],
            ['idcontato' => 11, 'nome' => 'Bruno', 'idtipocontato' => 8, 'nometipocontato' => 'Orgao', 'stanatureza' => 'J', 'idcontatoassociado' => 11, 'sinenderecoassociado' => 'N'],
        ]);

        // Act
        $strXml = MdRiCadastroINT::retornaXmlValidarDemandantes($arrIdContatoPost);

        // Assert
        $arrConsultasContato = array_filter($this->objBanco->arrConsultas, static fn(array $c) => (bool)preg_match('/FROM contato\b/', $c['sql']));
        self::assertSame($resultadoEsperado['ids_consultados'], array_values(array_map(static fn(array $c) => array_values(array_filter(self::listarValoresLigados($c), 'ctype_digit')), $arrConsultasContato)));
        self::assertSame($resultadoEsperado['xml'], $strXml);
    }

    /** @return iterable<string, array{0: list<mixed>, 1: array{ids_consultados: list<list<string>>, xml: string}}> */
    public static function idsContatoDoPost(): iterable
    {
        $strTipoNaoPermitido = 'O Tipo de Contato do Demandante (%s) não é permitido para este Tipo de Controle de Demanda.';

        yield 'ids em texto, repetidos e invalidos' => [
            ['10', 'abc', 10, '0', -3, ['11'], '11'],
            [
                'ids_consultados' => [['10', '11']],
                'xml' => '<Dados><Mensagem>' . sprintf($strTipoNaoPermitido, 'Cidadao') . "\n\n" . sprintf($strTipoNaoPermitido, 'Orgao') . '</Mensagem></Dados>',
            ],
        ];
        yield 'nenhum id valido' => [
            ['0', 'abc', null],
            ['ids_consultados' => [], 'xml' => '<Dados></Dados>'],
        ];
    }

    /**
     * O AJAX de recarga do grid de Demandante recebe os ids do grid de documentos pelo POST: so ids inteiros positivos
     * e sem repeticao chegam a consulta dos documentos, e o XML traz um Demandante por contato, sem repetir.
     *
     * @param list<mixed> $arrIdDocumentoPost
     * @param array{ids_consultados: list<list<string>>, ids_contato: list<string>} $resultadoEsperado
     */
    #[DataProvider('idsDocumentoDoPost')]
    public function testGerarXmlDadosDemandanteUneOsDemandantesDosDocumentosValidosDoGrid(array $arrIdDocumentoPost, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM documento\b/', [['iddocumento' => 100, 'staprotocoloprotocolo' => 'R'], ['iddocumento' => 200, 'staprotocoloprotocolo' => 'R']]);
        $this->objBanco->responder('/FROM participante\b/', [
            ['idprotocolo' => 100, 'staparticipacao' => 'R', 'idcontato' => 10],
            ['idprotocolo' => 200, 'staparticipacao' => 'R', 'idcontato' => 10],
            ['idprotocolo' => 200, 'staparticipacao' => 'R', 'idcontato' => 11],
        ]);
        $this->objBanco->responder('/FROM contato\b/', [
            ['idcontato' => 10, 'nome' => 'Ana', 'idtipocontato' => 3, 'nometipocontato' => 'Orgao', 'idcontatoassociado' => 10, 'sinenderecoassociado' => 'N'],
            ['idcontato' => 11, 'nome' => 'Bruno', 'idtipocontato' => 3, 'nometipocontato' => 'Orgao', 'idcontatoassociado' => 11, 'sinenderecoassociado' => 'N'],
        ]);

        // Act
        $strXml = MdRiCadastroINT::gerarXmlDadosDemandante($arrIdDocumentoPost);

        // Assert
        $arrConsultasDocumento = array_filter($this->objBanco->arrConsultas, static fn(array $c) => (bool)preg_match('/FROM documento\b/', $c['sql']));
        self::assertSame($resultadoEsperado['ids_consultados'], array_values(array_map(static fn(array $c) => array_values(array_filter(array_map('strval', self::listarValoresLigados($c)), 'ctype_digit')), $arrConsultasDocumento)));
        preg_match_all('/<IdContato>(\d+)<\/IdContato>/', $strXml, $arrIdContato);
        self::assertSame($resultadoEsperado['ids_contato'], $arrIdContato[1]);
    }

    /** @return iterable<string, array{0: list<mixed>, 1: array{ids_consultados: list<list<string>>, ids_contato: list<string>}}> */
    public static function idsDocumentoDoPost(): iterable
    {
        yield 'dois documentos com remetente repetido, ids em texto, repetidos e invalidos' => [
            ['100', 'abc', 100, '0', -3, ['200'], '200'],
            ['ids_consultados' => [['100', '200']], 'ids_contato' => ['10', '11']],
        ];
        yield 'nenhum id valido' => [
            ['0', 'abc', null],
            ['ids_consultados' => [], 'ids_contato' => []],
        ];
    }
    /**
     * Demandante de Tipo de Contato nao permitido gera a Mensagem do XML sem tirar os demais Demandantes.
     *
     * @param array{ids_contato: list<string>, com_mensagem: bool} $resultadoEsperado
     */
    #[DataProvider('demandantesComTipoNaoPermitido')]
    public function testGerarXmlDadosDemandanteMantemOsPermitidosComAMensagem(int $numIdTipoContatoBruno, array $resultadoEsperado): void
    {
        // Arrange
        $this->objSessao->setAtributo('md_ri_ctx_id_gp_param', 4);
        $this->objBanco->responder('/FROM documento\b/', [['iddocumento' => 100, 'staprotocoloprotocolo' => 'R'], ['iddocumento' => 200, 'staprotocoloprotocolo' => 'R']]);
        $this->objBanco->responder('/FROM participante\b/', [
            ['idprotocolo' => 100, 'staparticipacao' => 'R', 'idcontato' => 10],
            ['idprotocolo' => 200, 'staparticipacao' => 'R', 'idcontato' => 11],
        ]);
        $this->objBanco->responder('/FROM md_ri_gp_param_regra\b/', [['idmdrigrupoparamregra' => 7, 'nomecamposei' => MdRiGrupoParamRegraDTO::CAMPO_TIPO_CONT_DEMANDANTE, 'sinexibir' => 'S']]);
        $this->objBanco->responder('/FROM md_ri_rel_gp_regra_tp_cont\b/', [['idmdrigrupoparamregra' => 7, 'idtipocontato' => 3]]);
        $this->objBanco->responder('/FROM contato\b/', [
            ['idcontato' => 10, 'nome' => 'Ana', 'idtipocontato' => 3, 'nometipocontato' => 'Orgao', 'idcontatoassociado' => 10, 'sinenderecoassociado' => 'N'],
            ['idcontato' => 11, 'nome' => 'Bruno', 'idtipocontato' => $numIdTipoContatoBruno, 'nometipocontato' => 'Cidadao', 'idcontatoassociado' => 11, 'sinenderecoassociado' => 'N'],
        ]);

        // Act
        $strXml = MdRiCadastroINT::gerarXmlDadosDemandante([100, 200]);

        // Assert
        preg_match_all('/<IdContato>(\d+)<\/IdContato>/', $strXml, $arrIdContato);
        self::assertSame($resultadoEsperado, ['ids_contato' => $arrIdContato[1], 'com_mensagem' => str_contains($strXml, '<Mensagem>')]);
    }

    /** @return iterable<string, array{0: int, 1: array{ids_contato: list<string>, com_mensagem: bool}}> */
    public static function demandantesComTipoNaoPermitido(): iterable
    {
        yield 'um demandante nao permitido' => [9, ['ids_contato' => ['10'], 'com_mensagem' => true]];
        yield 'todos permitidos' => [3, ['ids_contato' => ['10', '11'], 'com_mensagem' => false]];
    }

    private static function lerOrdenacao(string $strSql): string
    {
        $numPosicao = stripos($strSql, 'ORDER BY');
        self::assertNotFalse($numPosicao, 'Consulta sem ORDER BY: ' . $strSql);
        return trim(preg_replace('/\s+/', ' ', substr($strSql, $numPosicao + strlen('ORDER BY'))));
    }
}
