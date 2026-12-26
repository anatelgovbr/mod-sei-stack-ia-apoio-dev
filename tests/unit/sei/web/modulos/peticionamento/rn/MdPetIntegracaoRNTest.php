<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

require_once '/opt/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegracaoRN.php';

/**
 * Caracterização da consulta SOAP à Receita Federal nos três pontos de MdPetIntegracaoRN, escrita antes da refatoração da
 * ADR-PET-011 e mantida sem alteração depois dela: endereço e versão do cliente, operação e parâmetros enviados e leitura
 * da resposta. Os cadastros de integração são os de HM, igual ao do banco local, e de DS, em 17/11/2026, na ordem da chave
 * primária. O tratamento dos erros do PHP é o do SEI.php, que ignora a chave de array inexistente lida pela saída mapeada
 * sem Campo de Destino.
 *
 * O código cria o cliente com new MdPetSoapClienteRN; o fake de mesmo nome entra no lugar do real em processo separado.
 * O banco e as sessões são test doubles.
 */
#[CoversClass(MdPetIntegracaoRN::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MdPetIntegracaoRNTest extends BaseTest
{
    use ServidorLocalHelper;

    private const WSDL = 'https://webservicesintranetds.anatel.gov.br/receita/AcessoDadosService?wsdl';
    private const OPERACAO_SEM_CACHE = 'obterPessoaJuridicaIgnoraCacheAntigo';
    private const ID_USUARIO_EXTERNO = 100000777;
    private const CNPJ = '11222333000181';
    private const CPF_RESPONSAVEL = '52998224725';
    private const CPF_OUTRO = '11144477735';
    private const SIGLA_USUARIO_SISTEMA = 'USUARIO_PETICIONAMENTO';

    private const XML_CNPJ_SUSPENSO = "<dados-pj><success>false</success>\n<msg>O cadastro do CNPJ indicado está suspenso na Receita Federal. Dessa forma, não pode ser efetivada a vinculação do Responsável Legal à Pessoa Jurídica.</msg>\n</dados-pj>";
    private const XML_OUTRO_RESPONSAVEL = "<dados-pj><success>false</success>\n<msg>Em consulta à base da Receita Federal do Brasil (RFB), verificou-se que o seu CPF não consta como Responsável Legal pelo CNPJ nº 11.222.333/0001-81, o que impede a presente vinculação.\n \nResponsável Legal não se confunde com o conceito de sócio, havendo apenas um CPF na RFB como Responsável Legal pelo CNPJ.\n \nEntre em contato com a RFB para verificar eventuais pendências.</msg>\n</dados-pj>";
    private const XML_FALHA_SERVICO = "<dados-pj><success>false</success>\n<msg>Erro na consulta: E01 - CPF do usuario nao informado</msg></dados-pj>";
    /** O CNPJ vai para o nome fantasia e o complemento vazio deixa a vírgula no fim do logradouro, como hoje na tela. */
    private const XML_DADOS_PJ = '<dados-pj><slTipoInteressado>0</slTipoInteressado><txtNomeFantasia>11222333000181</txtNomeFantasia><txtRazaoSocial>EMPRESA FICTICIA DE TESTE LTDA</txtRazaoSocial><txtComplementoEndereco></txtComplementoEndereco><txtNumeroCEP>70040-900</txtNumeroCEP><txtBairro>CENTRO</txtBairro><txtNumeroCpfResponsavel>529.982.247-25</txtNumeroCpfResponsavel><txtNomeResponsavelLegal>RESPONSAVEL FICTICIO</txtNomeResponsavelLegal><slUf>53</slUf><selCidade>5300108</selCidade><nomeCidade>Brasilia</nomeCidade><txtLogradouro>DAS FLORES, 100, </txtLogradouro></dados-pj>';

    /** Saída mapeada da funcionalidade CNPJ, igual no banco local e em DS, na ordem da chave primária. */
    private const SAIDA_CNPJ = [
        ['P', 'cnpjEmpresa', 'pessoaJuridica - cnpj'],
        ['P', 'cpfPessoa', null],
        ['P', 'razaoSocial', 'pessoaJuridica - nomeEmpresarial'],
        ['P', 'codSituacaoCadastral', 'pessoaJuridica - situacaoCadastral - codigo'],
        ['P', 'descSituacaoCadastral', 'pessoaJuridica - situacaoCadastral - valor'],
        ['P', 'dtUltAltSituacaoCadastral', 'pessoaJuridica - situacaoCadastral - dataAlteracao'],
        ['P', 'tpLogradouro', null],
        ['P', 'logradouro', 'pessoaJuridica - endereco - logradouro'],
        ['P', 'numero', 'pessoaJuridica - endereco - numero'],
        ['P', 'complemento', null],
        ['P', 'cep', 'pessoaJuridica - endereco - cep'],
        ['P', 'bairro', 'pessoaJuridica - endereco - bairro'],
        ['P', 'codIbgeMunicipio', 'pessoaJuridica - endereco - codigoMunicipio'],
        ['P', 'cpfRespLegal', 'pessoaJuridica - responsavel - cpf'],
        ['P', 'nomeRespLegal', 'pessoaJuridica - responsavel - nome'],
    ];

    /** Entrada mapeada da funcionalidade CNPJ em HM e no banco local (integração 7). */
    private const ENTRADA_CNPJ_LOCAL = [
        ['E', 'cnpjEmpresa', 'cnpj', null],
        ['E', 'cpfPessoa', 'cpfUsuario', null],
        ['E', 'cpfUsuario', 'cpfUsuario', null],
        ['E', 'identificacaoOrigem', 'origem', null],
        ['E', 'mesesExpiraCache', 'PrazoExpiracao', '60'],
    ];

    /** Entrada mapeada da funcionalidade CNPJ em DS (integração 14), sem a linha cpfUsuario. */
    private const ENTRADA_CNPJ_DS = [
        ['E', 'cnpjEmpresa', 'cnpj', null],
        ['E', 'cpfPessoa', null, null],
        ['E', 'identificacaoOrigem', 'origem', null],
        ['E', 'mesesExpiraCache', 'PrazoExpiracao', '2'],
    ];

    /** Saída mapeada da funcionalidade CPF, igual no banco local e em DS, na ordem da chave primária. */
    private const SAIDA_CPF = [
        ['P', 'cnpjEmpresa', null],
        ['P', 'cpfPessoa', null],
        ['P', 'razaoSocial', null],
        ['P', 'codSituacaoCadastral', 'pessoaFisica - situacaoCadastral - codigo'],
        ['P', 'descSituacaoCadastral', 'pessoaFisica - situacaoCadastral - valor'],
        ['P', 'dtUltAltSituacaoCadastral', null],
        ['P', 'tpLogradouro', null],
        ['P', 'logradouro', null],
        ['P', 'numero', null],
        ['P', 'complemento', null],
        ['P', 'cep', null],
        ['P', 'bairro', null],
        ['P', 'codIbgeMunicipio', null],
        ['P', 'cpfRespLegal', null],
        ['P', 'nomeRespLegal', null],
    ];

    /** Entrada mapeada da funcionalidade CPF em HM e no banco local (integração 3). */
    private const ENTRADA_CPF_LOCAL = [
        ['E', 'cnpjEmpresa', null, null],
        ['E', 'cpfPessoa', 'cpf', null],
        ['E', 'cpfUsuario', 'cpfUsuario', null],
        ['E', 'identificacaoOrigem', 'origem', null],
        ['E', 'mesesExpiraCache', 'PrazoExpiracao', '3'],
    ];

    /** Entrada mapeada da funcionalidade CPF em DS (integração 6), sem a linha cpfUsuario. */
    private const ENTRADA_CPF_DS = [
        ['E', 'cnpjEmpresa', null, null],
        ['E', 'cpfPessoa', 'cpf', null],
        ['E', 'identificacaoOrigem', 'origem', null],
        ['E', 'mesesExpiraCache', 'PrazoExpiracao', '3'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        infraAdicionarPath('/opt/sei/web/modulos/peticionamento');
        require_once dirname(__DIR__, 5) . '/fakes/MdPetSoapClienteRNFake.php';
        MdPetSoapClienteRN::$arrClientes = [];
        MdPetSoapClienteRN::$arrOperacoes = [];
        MdPetSoapClienteRN::$arrResposta = [];

        // A atualização do contato simula o login do usuário do Peticionamento, que lê unidade e usuário reais
        $this->objSessao = new class extends SessaoSEIFake {
            public function simularLogin($strUsuario = null, $strSiglaUnidade = null, $numIdUsuario = null, $numIdUnidade = null)
            {
            }
        };
        self::definirEstatico(SessaoSEI::class, 'instance', $this->objSessao);

        $objSessaoExterna = $this->createStub(SessaoSEIExterna::class);
        $objSessaoExterna->method('getNumIdUsuarioExterno')->willReturn(self::ID_USUARIO_EXTERNO);
        self::definirEstatico(SessaoSEIExterna::class, 'instance', $objSessaoExterna);

        // A conferência do vínculo existente configura o captcha, que lê o grupo de configuração que os testes não têm
        self::definirEstatico(CaptchaSEI::class, 'instance', $this->createStub(CaptchaSEI::class));
    }

    protected function tearDown(): void
    {
        $this->pararServidores();
        self::definirEstatico(CaptchaSEI::class, 'instance', null);
        self::definirEstatico(SessaoSEIExterna::class, 'instance', null);
        parent::tearDown();
    }

    /**
     * Vinculação de Responsável Legal no acesso externo: o CNPJ, o CPF do usuário logado, a origem e o cache vão ao
     * serviço conforme o mapeamento de entrada, e o XML da tela sai da resposta pelo mapeamento de saída.
     *
     * @param array{entrada: list<array{string, string, string|null, string|null}>, cpfUsuario: string, codigosSuspensao: string, resposta: array<string, mixed>} $preparar
     * @param array{parametros: array<string, mixed>, xml: string} $resultadoEsperado
     */
    #[DataProvider('consultasDoAcessoExterno')]
    public function testConsultaDoAcessoExternoEnviaOMapeamentoELeAResposta(array $preparar, array $resultadoEsperado): void
    {
        $this->responderIntegracao(7, 'obterPessoaJuridica', $preparar['codigosSuspensao'], $preparar['entrada'], self::SAIDA_CNPJ);
        $this->responderUsuarioECidade($preparar['cpfUsuario']);
        MdPetSoapClienteRN::$arrResposta = $preparar['resposta'];

        $strXml = (new MdPetIntegracaoRN())->consultarReceitaWsResponsavelLegal(['txtNumeroCnpj' => '11.222.333/0001-81']);

        self::assertSame([['endereco' => self::WSDL, 'opcoes' => ['soap_version' => '1,2']]], MdPetSoapClienteRN::$arrClientes);
        self::assertSame([['operacao' => 'obterPessoaJuridica', 'parametros' => ['obterPessoaJuridica' => $resultadoEsperado['parametros']]]], MdPetSoapClienteRN::$arrOperacoes);
        self::assertSame($resultadoEsperado['xml'], $strXml);
    }

    public static function consultasDoAcessoExterno(): iterable
    {
        $arrParametrosLocal = ['cnpj' => self::CNPJ, 'cpfUsuario' => self::CPF_RESPONSAVEL, 'origem' => self::SIGLA_USUARIO_SISTEMA, 'mesesExpiraCache' => 60];
        $arrParametrosDs = ['cnpj' => self::CNPJ, 'origem' => self::SIGLA_USUARIO_SISTEMA, 'mesesExpiraCache' => 2];

        yield 'cadastro de HM, responsável é o usuário' => [
            'preparar' => ['entrada' => self::ENTRADA_CNPJ_LOCAL, 'cpfUsuario' => self::CPF_RESPONSAVEL, 'codigosSuspensao' => '01,03,04,08', 'resposta' => self::respostaPessoaJuridica('02')],
            'resultadoEsperado' => ['parametros' => $arrParametrosLocal, 'xml' => self::XML_DADOS_PJ],
        ];
        yield 'cadastro de DS, responsável é o usuário' => [
            'preparar' => ['entrada' => self::ENTRADA_CNPJ_DS, 'cpfUsuario' => self::CPF_RESPONSAVEL, 'codigosSuspensao' => '01,03,04,08', 'resposta' => self::respostaPessoaJuridica('02')],
            'resultadoEsperado' => ['parametros' => $arrParametrosDs, 'xml' => self::XML_DADOS_PJ],
        ];
        yield 'CNPJ suspenso' => [
            'preparar' => ['entrada' => self::ENTRADA_CNPJ_LOCAL, 'cpfUsuario' => self::CPF_RESPONSAVEL, 'codigosSuspensao' => '01,03,04,08', 'resposta' => self::respostaPessoaJuridica('03')],
            'resultadoEsperado' => ['parametros' => $arrParametrosLocal, 'xml' => self::XML_CNPJ_SUSPENSO],
        ];
        yield 'responsável é outra pessoa' => [
            'preparar' => ['entrada' => self::ENTRADA_CNPJ_LOCAL, 'cpfUsuario' => self::CPF_OUTRO, 'codigosSuspensao' => '01,03,04,08', 'resposta' => self::respostaPessoaJuridica('02')],
            'resultadoEsperado' => ['parametros' => ['cnpj' => self::CNPJ, 'cpfUsuario' => self::CPF_OUTRO, 'origem' => self::SIGLA_USUARIO_SISTEMA, 'mesesExpiraCache' => 60], 'xml' => self::XML_OUTRO_RESPONSAVEL],
        ];
        yield 'falha do serviço' => [
            'preparar' => ['entrada' => self::ENTRADA_CNPJ_LOCAL, 'cpfUsuario' => self::CPF_RESPONSAVEL, 'codigosSuspensao' => '01,03,04,08', 'resposta' => ['faultcode ' => 'env:Server', 'faultstring ' => 'E01 - CPF do usuario nao informado']],
            'resultadoEsperado' => ['parametros' => $arrParametrosLocal, 'xml' => self::XML_FALHA_SERVICO],
        ];
    }

    /**
     * Com a resposta da Receita, o contato da pessoa jurídica já vinculada é atualizado com os dados lidos pelo
     * mapeamento de saída, sem os espaços de preenchimento das pontas que o SOAP mantém. A observação leva a data e a
     * hora da consulta e fica fora da comparação.
     *
     * @param array{resposta: array<string, mixed>} $preparar
     * @param array{tabela: string, colunas: array<string, mixed>, filtro: array<string, mixed>} $resultadoEsperado
     */
    #[DataProvider('contatosVinculados')]
    public function testConsultaDoAcessoExternoAtualizaOContatoVinculado(array $preparar, array $resultadoEsperado): void
    {
        $this->responderIntegracao(7, 'obterPessoaJuridica', '01,03,04,08', self::ENTRADA_CNPJ_LOCAL, self::SAIDA_CNPJ);
        $this->responderUsuarioECidade(self::CPF_RESPONSAVEL);
        $this->objBanco->responder('/^SELECT (?!COUNT).* FROM contato /s', [['idcontato' => 300000001]]);
        $this->objBanco->responder('/^SELECT (?!COUNT).* FROM md_pet_vinculo /s', [['idcontato' => 300000001, 'idmdpetvinculo' => 900000001]]);
        MdPetSoapClienteRN::$arrResposta = $preparar['resposta'];

        (new MdPetIntegracaoRN())->consultarReceitaWsResponsavelLegal(['txtNumeroCnpj' => '11.222.333/0001-81']);

        $arrComando = self::lerComando($this->objBanco->arrComandos[0]);
        unset($arrComando['colunas']['observacao']);
        self::assertSame($resultadoEsperado, $arrComando);
    }

    public static function contatosVinculados(): iterable
    {
        yield 'pessoa jurídica ativa com espaços de preenchimento' => [
            'preparar' => ['resposta' => self::respostaPessoaJuridica('02')],
            'resultadoEsperado' => [
                'tabela' => 'contato',
                'colunas' => [
                    'nome' => 'EMPRESA FICTICIA DE TESTE LTDA',
                    'endereco' => 'DAS FLORES, 100',
                    'bairro' => 'CENTRO',
                    'cep' => '70040-900',
                    'complemento' => null,
                    'id_cidade' => '5300108',
                    'id_uf' => '53',
                    'id_pais' => '76',
                ],
                'filtro' => ['id_contato' => '300000001'],
            ],
        ];
    }

    /**
     * Agendamento da suspensão automática por CNPJ: os parâmetros vão ao serviço conforme o mapeamento de entrada, com o
     * CPF de exemplo do módulo quando não há usuário externo logado. A resposta sem a pessoa jurídica lança exceção.
     *
     * @param array{entrada: list<array{string, string, string|null, string|null}>, resposta: array<string, mixed>} $preparar
     * @param array{parametros: array<string, mixed>, mensagem: string} $resultadoEsperado
     */
    #[DataProvider('consultasDoAgendamentoCnpj')]
    public function testConsultaDoAgendamentoCnpjEnviaOMapeamento(array $preparar, array $resultadoEsperado): void
    {
        self::definirEstatico(SessaoSEIExterna::class, 'instance', $this->createStub(SessaoSEIExterna::class));
        $this->responderIntegracao(7, 'obterPessoaJuridica', '01,03,04,08', $preparar['entrada'], self::SAIDA_CNPJ);
        $this->responderUsuarioECidade(self::CPF_RESPONSAVEL);
        MdPetSoapClienteRN::$arrResposta = $preparar['resposta'];

        $objExcecao = self::capturarInfraException(static fn() => (new MdPetIntegracaoRN())->consultarCNPJReceitaWsResponsavelLegal('11.222.333/0001-81'));

        self::assertSame([['endereco' => self::WSDL, 'opcoes' => ['soap_version' => '1,2']]], MdPetSoapClienteRN::$arrClientes);
        self::assertSame([['operacao' => 'obterPessoaJuridica', 'parametros' => ['obterPessoaJuridica' => $resultadoEsperado['parametros']]]], MdPetSoapClienteRN::$arrOperacoes);
        self::assertSame($resultadoEsperado['mensagem'], $objExcecao->getPrevious()->getMessage());
    }

    public static function consultasDoAgendamentoCnpj(): iterable
    {
        yield 'SOAP com cpfUsuario mapeado e cpfPessoa sem campo' => [
            'preparar' => ['entrada' => [
                ['E', 'cnpjEmpresa', 'cnpj', null],
                ['E', 'cpfPessoa', null, null],
                ['E', 'cpfUsuario', 'cpfUsuario', null],
                ['E', 'identificacaoOrigem', 'origem', null],
                ['E', 'mesesExpiraCache', 'PrazoExpiracao', '60'],
            ], 'resposta' => []],
            'resultadoEsperado' => ['parametros' => [
                'cnpj' => self::CNPJ,
                'cpfUsuario' => (new ReflectionClass(MdPetIntegracaoRN::class))->getConstant('CPF_SOLICITANTE_SEM_USUARIO_EXTERNO'),
                'origem' => self::SIGLA_USUARIO_SISTEMA,
                'mesesExpiraCache' => 60,
            ], 'mensagem' => 'A Receita Federal não retornou os dados da empresa.'],
        ];
        yield 'cadastro de HM, sem resposta' => [
            'preparar' => ['entrada' => self::ENTRADA_CNPJ_LOCAL, 'resposta' => []],
            'resultadoEsperado' => ['parametros' => ['cnpj' => self::CNPJ, 'cpfUsuario' => '45921393053', 'origem' => self::SIGLA_USUARIO_SISTEMA, 'mesesExpiraCache' => 60], 'mensagem' => 'A Receita Federal não retornou os dados da empresa.'],
        ];
        yield 'cadastro de DS, falha do serviço' => [
            'preparar' => ['entrada' => self::ENTRADA_CNPJ_DS, 'resposta' => ['faultcode ' => 'env:Server', 'faultstring ' => 'E01 - CPF do usuario nao informado']],
            'resultadoEsperado' => ['parametros' => ['cnpj' => self::CNPJ, 'origem' => self::SIGLA_USUARIO_SISTEMA, 'mesesExpiraCache' => 2, 'cpfUsuario' => (new ReflectionClass(MdPetIntegracaoRN::class))->getConstant('CPF_SOLICITANTE_SEM_USUARIO_EXTERNO')], 'mensagem' => 'A Receita Federal não retornou os dados da empresa.'],
        ];
    }

    /**
     * Agendamento da suspensão automática por CNPJ: a consulta devolve o código da situação cadastral e o CPF do
     * responsável legal lidos pelo mapeamento de saída, sem tocar no array da resposta, para o agendamento decidir a
     * suspensão por situação e por responsável divergente.
     *
     * @param array{resposta: array<string, mixed>} $preparar
     * @param array{codigo: string, cpf: string|null} $resultadoEsperado
     */
    #[DataProvider('respostasDoAgendamentoCnpj')]
    public function testConsultaDoAgendamentoCnpjDevolveASituacaoEOResponsavelPeloMapeamento(array $preparar, array $resultadoEsperado): void
    {
        self::definirEstatico(SessaoSEIExterna::class, 'instance', $this->createStub(SessaoSEIExterna::class));
        $this->responderIntegracao(7, 'obterPessoaJuridica', '01,03,04,08', self::ENTRADA_CNPJ_LOCAL, self::SAIDA_CNPJ);
        $this->responderUsuarioECidade(self::CPF_RESPONSAVEL);
        MdPetSoapClienteRN::$arrResposta = $preparar['resposta'];

        $arrRetorno = (new MdPetIntegracaoRN())->consultarCNPJReceitaWsResponsavelLegal('11.222.333/0001-81');

        self::assertSame($resultadoEsperado, ['codigo' => $arrRetorno['CodigoSituacaoCadastral'], 'cpf' => $arrRetorno['CpfResponsavelLegal']]);
    }

    public static function respostasDoAgendamentoCnpj(): iterable
    {
        yield 'CNPJ suspenso' => [
            'preparar' => ['resposta' => self::respostaPessoaJuridica('03')],
            'resultadoEsperado' => ['codigo' => '03', 'cpf' => self::CPF_RESPONSAVEL],
        ];
        yield 'CNPJ ativo com razão social com &' => [
            'preparar' => ['resposta' => array_replace_recursive(self::respostaPessoaJuridica('02'), ['PessoaJuridica' => ['nomeEmpresarial' => 'A & B LTDA']])],
            'resultadoEsperado' => ['codigo' => '02', 'cpf' => self::CPF_RESPONSAVEL],
        ];
        yield 'CNPJ sem responsável na resposta' => [
            'preparar' => ['resposta' => array_replace(self::respostaPessoaJuridica('02'), ['PessoaJuridica' => array_diff_key(self::respostaPessoaJuridica('02')['PessoaJuridica'], ['responsavel' => true])])],
            'resultadoEsperado' => ['codigo' => '02', 'cpf' => null],
        ];
    }

    /**
     * Com a integração de CNPJ do tipo REST, a consulta do agendamento lê a situação cadastral e o CPF do responsável pelo
     * caminho mapeado, sem o nível raiz da resposta SOAP, e não cria cliente SOAP.
     *
     * @param array{cnpj: string} $preparar
     * @param array{codigo: string, cpf: string|null, clientesSoap: list<mixed>} $resultadoEsperado
     */
    #[DataProvider('consultasRestDoAgendamentoCnpj')]
    public function testConsultaDoAgendamentoCnpjComIntegracaoRestLeOMapeamento(array $preparar, array $resultadoEsperado): void
    {
        self::definirEstatico(SessaoSEIExterna::class, 'instance', $this->createStub(SessaoSEIExterna::class));
        $this->responderIntegracaoRestCnpj($this->subirServidorPhp(__DIR__ . '/fixtures/servico-rest-simulado.php'));
        $this->responderUsuarioECidade(self::CPF_RESPONSAVEL);

        $arrRetorno = (new MdPetIntegracaoRN())->consultarCNPJReceitaWsResponsavelLegal($preparar['cnpj']);

        self::assertSame($resultadoEsperado, ['codigo' => $arrRetorno['CodigoSituacaoCadastral'], 'cpf' => $arrRetorno['CpfResponsavelLegal'], 'clientesSoap' => MdPetSoapClienteRN::$arrClientes]);
    }

    public static function consultasRestDoAgendamentoCnpj(): iterable
    {
        yield 'CNPJ suspenso' => [['cnpj' => '11.222.333/0001-81'], ['codigo' => '03', 'cpf' => self::CPF_RESPONSAVEL, 'clientesSoap' => []]];
        yield 'CNPJ ativo' => [['cnpj' => '04.252.011/0001-10'], ['codigo' => '02', 'cpf' => self::CPF_RESPONSAVEL, 'clientesSoap' => []]];
    }

    /** RF-PET-055 e RT-PET-038: o acesso externo usa a configuracao REST de CNPJ. */
    #[DataProvider('consultasRestDaVinculacao')]
    public function testVinculacaoConsultaRestComOsCamposMapeados(array $preparar, array $resultadoEsperado): void
    {
        $this->responderIntegracaoRestCnpjComContrato($this->subirServidorPhp(__DIR__ . '/fixtures/servico-rest-simulado.php'), $preparar['caminho'], $preparar['entrada'], $preparar['token']);
        $this->responderUsuarioECidade($preparar['cpf']);

        $strXml = (new MdPetIntegracaoRN())->consultarReceitaWsResponsavelLegal(['txtNumeroCnpj' => $preparar['cnpj']]);

        self::assertStringContainsString($resultadoEsperado['xml'], $strXml);
        self::assertSame([], MdPetSoapClienteRN::$arrClientes);
    }

    public static function consultasRestDaVinculacao(): iterable
    {
        $arrPadrao = [
            ['E', 'cnpjEmpresa', 'cnpj', null, 'B'],
            ['E', 'cpfUsuario', 'cpfUsuario', null, 'B'],
            ['E', 'identificacaoOrigem', 'origem', null, 'B'],
        ];
        $arrAlternativo = [
            ['E', 'cnpjEmpresa', 'documento', null, 'Q'],
            ['E', 'cpfUsuario', 'requerente', null, 'B'],
            ['E', 'identificacaoOrigem', 'X-Origem', null, 'H'],
        ];
        yield 'POST com CPF, origem e token' => [
            ['caminho' => '/receita/validar-cnpj', 'entrada' => $arrPadrao, 'token' => true, 'cpf' => self::CPF_RESPONSAVEL, 'cnpj' => '04.252.011/0001-10'],
            ['xml' => '<txtNomeResponsavelLegal>RESPONSAVEL FICTICIO ' . self::CPF_RESPONSAVEL . '</txtNomeResponsavelLegal>'],
        ];
        yield 'campos e locais com nomes diferentes' => [
            ['caminho' => '/receita/validar-cnpj-alternativo', 'entrada' => $arrAlternativo, 'token' => true, 'cpf' => self::CPF_RESPONSAVEL, 'cnpj' => '04.252.011/0001-10'],
            ['xml' => '<txtNomeResponsavelLegal>RESPONSAVEL FICTICIO ' . self::CPF_RESPONSAVEL . '</txtNomeResponsavelLegal>'],
        ];
        yield 'sem opcionais e sem autenticacao quando o servico permite' => [
            ['caminho' => '/receita/validar-cnpj-sem-opcionais', 'entrada' => [$arrPadrao[0]], 'token' => false, 'cpf' => self::CPF_RESPONSAVEL, 'cnpj' => '04.252.011/0001-10'],
            ['xml' => '<txtRazaoSocial>EMPRESA FICTICIA DE TESTE LTDA</txtRazaoSocial>'],
        ];
        yield 'CNPJ suspenso' => [
            ['caminho' => '/receita/validar-cnpj', 'entrada' => $arrPadrao, 'token' => true, 'cpf' => self::CPF_RESPONSAVEL, 'cnpj' => '11.222.333/0001-81'],
            ['xml' => 'suspenso na Receita Federal'],
        ];
        yield 'responsavel divergente' => [
            ['caminho' => '/receita/validar-cnpj', 'entrada' => $arrPadrao, 'token' => true, 'cpf' => self::CPF_OUTRO, 'cnpj' => '04.252.011/0001-10'],
            ['xml' => '<msg>Em consulta '],
        ];
        yield 'servico exige token ausente' => [
            ['caminho' => '/receita/validar-cnpj', 'entrada' => $arrPadrao, 'token' => false, 'cpf' => self::CPF_RESPONSAVEL, 'cnpj' => '04.252.011/0001-10'],
            ['xml' => 'HTTP 400'],
        ];
        yield 'servico indisponivel' => [
            ['caminho' => '/http-500', 'entrada' => $arrPadrao, 'token' => true, 'cpf' => self::CPF_RESPONSAVEL, 'cnpj' => '04.252.011/0001-10'],
            ['xml' => 'HTTP 500'],
        ];
        yield 'resposta JSON invalida' => [
            ['caminho' => '/json-invalido', 'entrada' => $arrPadrao, 'token' => true, 'cpf' => self::CPF_RESPONSAVEL, 'cnpj' => '04.252.011/0001-10'],
            ['xml' => 'JSON'],
        ];
    }

    /** RF-PET-050: a consulta do agendamento envia os campos REST e le o retorno mapeado. */
    #[DataProvider('consultasRestDoAgendamentoComContrato')]
    public function testAgendamentoConsultaRestComOsCamposMapeados(array $preparar, array $resultadoEsperado): void
    {
        self::definirEstatico(SessaoSEIExterna::class, 'instance', $this->createStub(SessaoSEIExterna::class));
        $this->responderIntegracaoRestCnpjComContrato($this->subirServidorPhp(__DIR__ . '/fixtures/servico-rest-simulado.php'), $preparar['caminho'], $preparar['entrada'], $preparar['token']);
        $this->responderUsuarioECidade(self::CPF_RESPONSAVEL);

        $arrRetorno = (new MdPetIntegracaoRN())->consultarCNPJReceitaWsResponsavelLegal($preparar['cnpj']);

        $strCpfRecebido = $arrRetorno['RetornoConsultaReceitaWS']['requisicao']['cpf'];
        unset($arrRetorno['RetornoConsultaReceitaWS']['requisicao']['cpf']);
        $strCpfEsperado = $preparar['enviaCpf'] ? (new ReflectionClass(MdPetIntegracaoRN::class))->getConstant('CPF_SOLICITANTE_SEM_USUARIO_EXTERNO') : '';
        self::assertTrue(hash_equals($strCpfEsperado, $strCpfRecebido), 'CPF solicitante do agendamento difere do valor existente na RN.');
        self::assertSame($resultadoEsperado, [
            'codigo' => $arrRetorno['CodigoSituacaoCadastral'],
            'cpfResponsavel' => $arrRetorno['CpfResponsavelLegal'],
            'requisicao' => $arrRetorno['RetornoConsultaReceitaWS']['requisicao'],
            'clientesSoap' => MdPetSoapClienteRN::$arrClientes,
        ]);
    }

    public static function consultasRestDoAgendamentoComContrato(): iterable
    {
        $arrPadrao = [
            ['E', 'cnpjEmpresa', 'cnpj', null, 'B'],
            ['E', 'cpfUsuario', 'cpfUsuario', null, 'B'],
            ['E', 'identificacaoOrigem', 'origem', null, 'B'],
        ];
        $arrAlternativo = [
            ['E', 'cnpjEmpresa', 'documento', null, 'Q'],
            ['E', 'cpfUsuario', 'requerente', null, 'B'],
            ['E', 'identificacaoOrigem', 'X-Origem', null, 'H'],
        ];
        yield 'CPF solicitante e origem no corpo, CNPJ ativo' => [
            ['caminho' => '/receita/validar-cnpj', 'entrada' => $arrPadrao, 'token' => true, 'enviaCpf' => true, 'cnpj' => '04.252.011/0001-10'],
            ['codigo' => '02', 'cpfResponsavel' => self::CPF_RESPONSAVEL, 'requisicao' => ['cnpj' => '04252011000110', 'origem' => self::SIGLA_USUARIO_SISTEMA], 'clientesSoap' => []],
        ];
        yield 'campos e locais alternativos, CNPJ suspenso' => [
            ['caminho' => '/receita/validar-cnpj-alternativo', 'entrada' => $arrAlternativo, 'token' => true, 'enviaCpf' => true, 'cnpj' => '11.222.333/0001-81'],
            ['codigo' => '03', 'cpfResponsavel' => self::CPF_RESPONSAVEL, 'requisicao' => ['cnpj' => self::CNPJ, 'origem' => self::SIGLA_USUARIO_SISTEMA], 'clientesSoap' => []],
        ];
    }

    /** RT-PET-038: o CPF fixo e enviado mesmo sem as entradas de CPF mapeadas. */
    #[DataProvider('consultasRestSemCpfMapeado')]
    public function testAgendamentoRestEnviaCpfFixoSemMapeamento(array $preparar): void
    {
        if (empty($preparar['usuarioExterno'])) {
            self::definirEstatico(SessaoSEIExterna::class, 'instance', $this->createStub(SessaoSEIExterna::class));
        }
        $this->responderIntegracaoRestCnpjComContrato($this->subirServidorPhp(__DIR__ . '/fixtures/servico-rest-simulado.php'), '/consulta-sem-cpf-mapeado', $preparar['entrada'], false, $preparar['metodo']);
        $this->responderUsuarioECidade(self::CPF_RESPONSAVEL);
        $objRN = $this->montarIntegracao();

        $arrRetorno = $objRN->consultarCNPJReceitaWsResponsavelLegal(self::CNPJ);

        $arrRequisicao = $arrRetorno['RetornoConsultaReceitaWS'];
        $strCpfEsperado = (new ReflectionClass(MdPetIntegracaoRN::class))->getConstant('CPF_SOLICITANTE_SEM_USUARIO_EXTERNO');
        self::assertTrue(hash_equals($strCpfEsperado, $arrRequisicao[$preparar['local']]['cpfUsuario'] ?? ''), 'CPF fixo nao foi enviado no local esperado.');
        self::assertArrayNotHasKey('cpfUsuario', $arrRequisicao[$preparar['outroLocal']] ?? []);
    }

    public static function consultasRestSemCpfMapeado(): iterable
    {
        yield 'POST envia no corpo' => [['metodo' => 'POST', 'local' => 'corpo', 'outroLocal' => 'query', 'entrada' => [['E', 'cnpjEmpresa', 'cnpj', null, 'B']]]];
        yield 'PUT envia no corpo' => [['metodo' => 'PUT', 'local' => 'corpo', 'outroLocal' => 'query', 'entrada' => [['E', 'cnpjEmpresa', 'cnpj', null, 'B']]]];
        yield 'PATCH envia no corpo' => [['metodo' => 'PATCH', 'local' => 'corpo', 'outroLocal' => 'query', 'entrada' => [['E', 'cnpjEmpresa', 'cnpj', null, 'B']]]];
        yield 'POST usa CPF fixo mesmo com usuario externo' => [['metodo' => 'POST', 'local' => 'corpo', 'outroLocal' => 'query', 'entrada' => [['E', 'cnpjEmpresa', 'cnpj', null, 'B']], 'usuarioExterno' => true]];
        yield 'GET envia na query com campos de CPF vazios' => [['metodo' => 'GET', 'local' => 'query', 'outroLocal' => 'corpo', 'entrada' => [['E', 'cnpjEmpresa', 'cnpj', null, 'Q'], ['E', 'cpfPessoa', null, null, null], ['E', 'cpfUsuario', null, null, null]]]];
    }

    /** O SOAP preserva os parametros legados mesmo quando os nomes de campo diferem. */
    #[DataProvider('consultasSoapComCamposAlternativos')]
    public function testConsultasSoapPreservamParametrosLegados(array $preparar, array $resultadoEsperado): void
    {
        if ($preparar['agendamento']) {
            self::definirEstatico(SessaoSEIExterna::class, 'instance', $this->createStub(SessaoSEIExterna::class));
        }
        $arrEntrada = [
            ['E', 'cnpjEmpresa', 'numeroEmpresa', null],
            ['E', 'cpfUsuario', 'usuarioSolicitante', null],
            ['E', 'identificacaoOrigem', 'origemCliente', null],
        ];
        $this->responderIntegracao(7, 'obterPessoaJuridica', '01,03,04,08', $arrEntrada, self::SAIDA_CNPJ);
        $this->responderUsuarioECidade(self::CPF_RESPONSAVEL);
        MdPetSoapClienteRN::$arrResposta = self::respostaPessoaJuridica('02');
        $objRN = new MdPetIntegracaoRN();
        $fnConsultar = $preparar['agendamento']
            ? static fn() => $objRN->consultarCNPJReceitaWsResponsavelLegal(self::CNPJ)
            : static fn() => $objRN->consultarReceitaWsResponsavelLegal(['txtNumeroCnpj' => self::CNPJ]);

        $fnConsultar();

        $arrParametros = MdPetSoapClienteRN::$arrOperacoes[0]['parametros']['obterPessoaJuridica'];
        self::assertSame(array_keys($resultadoEsperado), array_keys($arrParametros));
        self::assertSame($resultadoEsperado['cnpj'], $arrParametros['cnpj']);
    }

    public static function consultasSoapComCamposAlternativos(): iterable
    {
        yield 'vinculacao do responsavel' => [['agendamento' => false], ['cnpj' => self::CNPJ]];
        yield 'agendamento sem usuario externo' => [['agendamento' => true], ['cnpj' => self::CNPJ]];
    }

    /** A consulta verdadeira alimenta a decisao do agendamento; apenas a suspensao e substituida. */
    #[DataProvider('consultasAteDecisaoDoAgendamento')]
    public function testConsultaDaReceitaChegaADecisaoDoAgendamento(array $preparar, array $resultadoEsperado): void
    {
        self::definirEstatico(SessaoSEIExterna::class, 'instance', $this->createStub(SessaoSEIExterna::class));
        $this->responderUsuarioECidade(self::CPF_RESPONSAVEL);
        $this->objBanco->responderAntes('/FROM\s+md_pet_vinculo_represent\b/', $preparar['vinculos']);
        $this->objBanco->responder('/FROM\s+md_pet_vinculo\b/', [['idmdpetvinculo' => 7]]);
        if ($preparar['soap']) {
            $this->responderIntegracao(7, 'obterPessoaJuridica', '01,03,04,08', self::ENTRADA_CNPJ_LOCAL, self::SAIDA_CNPJ);
            MdPetSoapClienteRN::$arrResposta = self::respostaPessoaJuridica('03');
        } else {
            $arrEntrada = [
                ['E', 'cnpjEmpresa', 'documento', null, 'Q'],
                ['E', 'cpfUsuario', 'requerente', null, 'B'],
                ['E', 'identificacaoOrigem', 'X-Origem', null, 'H'],
            ];
            $this->responderIntegracaoRestCnpjComContrato($this->subirServidorPhp(__DIR__ . '/fixtures/servico-rest-simulado.php'), '/receita/validar-cnpj-alternativo', $arrEntrada, $preparar['token']);
        }
        $arrSuspensoes = [];
        $objRN = $this->getMockBuilder(MdPetAgendamentoAutomaticoRN::class)->onlyMethods(['suspenderVinculosItem'])->getMock();
        $objRN->method('suspenderVinculosItem')->willReturnCallback(static function (array $arrItem, array $arrVinculos, string $strSituacao) use (&$arrSuspensoes): array {
            $arrSuspensoes[] = array_map('intval', InfraArray::converterArrInfraDTO($arrVinculos, 'IdMdPetVinculoRepresent'));
            $arrItem['situacao'] = $strSituacao;
            return $arrItem;
        });

        $arrResultado = (new ReflectionMethod(MdPetAgendamentoAutomaticoRN::class, 'consultarAtualizarVinculoPJ'))->invoke($objRN, [$preparar['cnpj']]);

        self::assertSame($resultadoEsperado, [
            'situacao' => $arrResultado[0]['situacao'], 'tentativas' => $arrResultado[0]['tentativas'],
            'procuracoesMantidas' => $arrResultado[0]['procuracoesMantidas'], 'suspensoes' => $arrSuspensoes,
        ]);
    }

    public static function consultasAteDecisaoDoAgendamento(): iterable
    {
        $arrVinculos = [
            ['idmdpetvinculorepresent' => 10, 'idmdpetvinculo' => 7, 'tiporepresentante' => 'L', 'cpfprocurador' => self::CPF_RESPONSAVEL],
            ['idmdpetvinculorepresent' => 11, 'idmdpetvinculo' => 7, 'tiporepresentante' => 'S', 'cpfprocurador' => self::CPF_OUTRO],
        ];
        yield 'SOAP suspende os vinculos por situacao cadastral' => [
            ['soap' => true, 'token' => false, 'cnpj' => self::CNPJ, 'vinculos' => $arrVinculos],
            ['situacao' => 'suspenso', 'tentativas' => 1, 'procuracoesMantidas' => 0, 'suspensoes' => [[10, 11]]],
        ];
        yield 'REST suspende os vinculos por situacao cadastral' => [
            ['soap' => false, 'token' => true, 'cnpj' => self::CNPJ, 'vinculos' => $arrVinculos],
            ['situacao' => 'suspenso', 'tentativas' => 1, 'procuracoesMantidas' => 0, 'suspensoes' => [[10, 11]]],
        ];
        $arrDivergentes = $arrVinculos;
        $arrDivergentes[0]['cpfprocurador'] = self::CPF_OUTRO;
        yield 'REST suspende apenas responsavel divergente' => [
            ['soap' => false, 'token' => true, 'cnpj' => '04252011000110', 'vinculos' => $arrDivergentes],
            ['situacao' => 'resp_diver_susp', 'tentativas' => 1, 'procuracoesMantidas' => 1, 'suspensoes' => [[10]]],
        ];
        yield 'REST ativo com responsavel igual nao suspende' => [
            ['soap' => false, 'token' => true, 'cnpj' => '04252011000110', 'vinculos' => $arrVinculos],
            ['situacao' => 'regular', 'tentativas' => 1, 'procuracoesMantidas' => 0, 'suspensoes' => []],
        ];
        yield 'REST sem autorizacao tenta novamente e nao suspende' => [
            ['soap' => false, 'token' => false, 'cnpj' => self::CNPJ, 'vinculos' => $arrVinculos],
            ['situacao' => 'erro_ws', 'tentativas' => 2, 'procuracoesMantidas' => 0, 'suspensoes' => []],
        ];
    }

    /** @param list<array{string, string, string|null, string|null, string|null}> $arrEntrada */
    private function responderIntegracaoRestCnpjComContrato(string $strEndereco, string $strCaminho, array $arrEntrada, bool $bolToken, string $strMetodo = 'POST'): void
    {
        $this->objBanco->responder('/ FROM md_pet_adm_integracao /', [[
            'idmdpetintegracao' => 7, 'tpclientews' => 'R', 'enderecowsdl' => null,
            'operacaowsdl' => $strMetodo . ' ' . $strCaminho, 'nuversao' => null, 'codreceitasuspauto' => '01,03,04,08',
            'enderecoexecucao' => $strEndereco, 'metodohttp' => $strMetodo, 'caminhooperacao' => $strCaminho,
        ]]);
        $fnLinha = static fn(array $arrParametro): array => [
            'tpparametro' => $arrParametro[0], 'nome' => $arrParametro[1], 'nomecampo' => $arrParametro[2],
            'valorpadrao' => $arrParametro[3] ?? null, 'stalocalparametro' => $arrParametro[4] ?? null,
        ];
        $arrSaida = array_map(static fn(array $arrLinha): array => [$arrLinha[0], $arrLinha[1], $arrLinha[2] === null ? null : substr($arrLinha[2], strlen('pessoaJuridica - '))], self::SAIDA_CNPJ);
        $arrLinhas = array_map($fnLinha, array_merge($arrEntrada, $arrSaida));
        if ($bolToken) {
            $arrLinhas[] = ['tpparametro' => 'H', 'nome' => 'Authorization', 'valorpadrao' => MdPetIntegracaoINT::ofuscarDadoRestrito('Bearer token-ficticio'), 'sindadoconfidencial' => 'S'];
        }
        $this->objBanco->responder('/ FROM md_pet_adm_integ_param .*tp_parametro=/s', array_map($fnLinha, $arrSaida));
        $this->objBanco->responder('/ FROM md_pet_adm_integ_param /', $arrLinhas);
    }

    private function responderIntegracaoAtiva(): void
    {
        $this->objBanco->responder('/FROM\s+md_pet_adm_integracao\b/', [[
            'idmdpetintegracao' => 1,
            'enderecowsdl' => self::WSDL,
            'operacaowsdl' => self::OPERACAO_SEM_CACHE,
            'nuversao' => 1.1,
            'codreceitasuspauto' => '01,03,04,08',
        ]]);
        $this->objBanco->responder('/FROM\s+md_pet_adm_integ_param\b/', [
            ['tpparametro' => 'E', 'nome' => 'cpfPessoa', 'nomecampo' => 'cpfUsuario', 'valorpadrao' => null],
            ['tpparametro' => 'E', 'nome' => 'mesesExpiraCache', 'nomecampo' => 'PrazoExpiracao', 'valorpadrao' => '0'],
            ['tpparametro' => 'P', 'nome' => 'razaoSocial', 'nomecampo' => 'pessoaJuridica - nomeEmpresarial', 'valorpadrao' => null],
        ]);
    }

    /**
     * RN com a atualização do contato substituída.
     *
     * @return MdPetIntegracaoRN&\PHPUnit\Framework\MockObject\MockObject
     */
    private function montarIntegracao(): MdPetIntegracaoRN
    {
        return $this->getMockBuilder(MdPetIntegracaoRN::class)->onlyMethods(['atualizaContatoCNPJMedianteConsultaReceitaWSConectado'])->getMock();
    }

    /**
     * O retorno do WS chega ao agendamento como veio, com os níveis e o "&" da razão social, e o CNPJ vai ao WS sem
     * formatação e sem perder as letras. Sem usuário externo, o solicitante é o CPF fixo do agendamento.
     *
     * @param array{cnpj: string, retorno: array<string, mixed>} $preparar
     * @param array{parametros: array<string, mixed>, resultado: array<string, mixed>} $resultadoEsperado
     */
    #[DataProvider('consultas')]
    public function testConsultaDevolveORetornoDoWsSemAlterarOsDados(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        self::definirEstatico(SessaoSEIExterna::class, 'instance', $this->createStub(SessaoSEIExterna::class));
        $this->responderIntegracaoAtiva();
        MdPetSoapClienteRN::$arrResposta = $preparar['retorno'];
        $objRN = $this->montarIntegracao();
        $objRN->expects($this->once())->method('atualizaContatoCNPJMedianteConsultaReceitaWSConectado')
            ->with($preparar['retorno'], ['razaoSocial' => 'pessoaJuridica - nomeEmpresarial']);

        // Act
        $arrResultado = $objRN->consultarCNPJReceitaWsResponsavelLegal($preparar['cnpj']);

        // Assert
        self::assertSame([['operacao' => self::OPERACAO_SEM_CACHE, 'parametros' => [self::OPERACAO_SEM_CACHE => $resultadoEsperado['parametros']]]], MdPetSoapClienteRN::$arrOperacoes);
        self::assertSame($resultadoEsperado['resultado'], $arrResultado);
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function consultas(): iterable
    {
        $arrRetorno = ['PessoaJuridica' => [
            'cnpj' => '11222333000181',
            'nomeEmpresarial' => 'SILVA & SOUZA LTDA',
            'situacaoCadastral' => ['codigo' => '08', 'valor' => 'BAIXADA'],
            'endereco' => ['logradouro' => 'RUA A & B', 'numero' => '10'],
            'responsavel' => ['cpf' => '52998224725'],
        ]];
        $arrResultado = [
            'IntegracaoCodigosParaSuspensao' => ['01', '03', '04', '08'],
            'RetornoConsultaReceitaWS' => $arrRetorno,
            'CodigoSituacaoCadastral' => null,
            'DescricaoSituacaoCadastral' => null,
            'CpfResponsavelLegal' => null,
        ];

        yield 'razão social com & e dados em níveis chegam intactos' => [
            'preparar' => ['cnpj' => '11.222.333/0001-81', 'retorno' => $arrRetorno],
            'resultadoEsperado' => [
                'parametros' => ['cnpj' => '11222333000181', 'cpfUsuario' => '45921393053', 'mesesExpiraCache' => 0],
                'resultado' => $arrResultado,
            ],
        ];
        yield 'CNPJ alfanumérico vai ao WS com as letras' => [
            'preparar' => ['cnpj' => '12.abc.345/01de-35', 'retorno' => $arrRetorno],
            'resultadoEsperado' => [
                'parametros' => ['cnpj' => '12ABC34501DE35', 'cpfUsuario' => '45921393053', 'mesesExpiraCache' => 0],
                'resultado' => $arrResultado,
            ],
        ];
    }

    /**
     * O agendamento distingue falha da integração, falta de dados da Receita e falha ao atualizar o contato.
     *
     * @param array{integracao: list<array<string, mixed>>, retorno: array<string, mixed>, falhaContato?: string} $preparar
     * @param array{mensagem: string, fase: string} $resultadoEsperado
     */
    #[DataProvider('falhas')]
    public function testFalhasDistinguemIntegracaoReceitaEAtualizacaoDoContato(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        self::definirEstatico(SessaoSEIExterna::class, 'instance', $this->createStub(SessaoSEIExterna::class));
        $this->objBanco->responder('/FROM\s+md_pet_adm_integracao\b/', $preparar['integracao']);
        $this->objBanco->responder('/FROM\s+md_pet_adm_integ_param\b/', [['tpparametro' => 'P', 'nome' => 'razaoSocial', 'nomecampo' => 'pessoaJuridica - nomeEmpresarial', 'valorpadrao' => null]]);
        MdPetSoapClienteRN::$arrResposta = $preparar['retorno'];
        $objRN = $this->montarIntegracao();
        $objRN->expects($this->exactly(isset($preparar['falhaContato']) ? 1 : 0))
            ->method('atualizaContatoCNPJMedianteConsultaReceitaWSConectado')
            ->willThrowException(new RuntimeException($preparar['falhaContato'] ?? 'Atualização inesperada'));

        // Act
        $objExcecao = self::capturarInfraException(static fn() => $objRN->consultarCNPJReceitaWsResponsavelLegal('11222333000181'));

        // Assert
        $objCausa = $objExcecao->getPrevious();
        self::assertSame($resultadoEsperado['mensagem'], $objCausa->getMessage());
        self::assertSame($resultadoEsperado['fase'], $objCausa->strFase ?? 'integracao');
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function falhas(): iterable
    {
        $arrIntegracao = [['idmdpetintegracao' => 1, 'enderecowsdl' => self::WSDL, 'operacaowsdl' => self::OPERACAO_SEM_CACHE, 'nuversao' => 1.1, 'codreceitasuspauto' => '08']];

        yield 'falha do WS' => [
            'preparar' => ['integracao' => $arrIntegracao, 'retorno' => ['faultcode ' => 'env:Server', 'faultstring ' => "Pessoa de Teste, CPF 111.444.777-35, pessoa@example.test\n" . str_repeat('X', 400)]],
            'resultadoEsperado' => ['mensagem' => 'A Receita Federal não retornou os dados da empresa.', 'fase' => 'receita'],
        ];
        yield 'operação inexistente no WSDL' => [
            'preparar' => ['integracao' => $arrIntegracao, 'retorno' => ['suc' => false, 'msg' => 'Não existe ou não foi encontrado a operação: ' . self::OPERACAO_SEM_CACHE . '.']],
            'resultadoEsperado' => ['mensagem' => 'A operação configurada não foi encontrada no WSDL.', 'fase' => 'integracao'],
        ];
        yield 'integração inativa' => [
            'preparar' => ['integracao' => [], 'retorno' => []],
            'resultadoEsperado' => ['mensagem' => 'A integração de consulta de CNPJ na Receita Federal não está ativa.', 'fase' => 'integracao'],
        ];
        yield 'a Receita respondeu, mas a atualização do contato falhou' => [
            'preparar' => ['integracao' => $arrIntegracao, 'retorno' => ['PessoaJuridica' => []], 'falhaContato' => 'Falha ao alterar o contato'],
            'resultadoEsperado' => ['mensagem' => 'Falha ao atualizar o contato da pessoa jurídica.', 'fase' => 'contato'],
        ];
    }

    /**
     * Agendamento da suspensão automática por CPF: os parâmetros vão ao serviço conforme o mapeamento de entrada, com o
     * próprio CPF consultado como CPF do usuário quando não há usuário externo logado, e o código da situação cadastral
     * decide a suspensão.
     *
     * @param array{entrada: list<array{string, string, string|null, string|null}>, resposta: array<string, mixed>} $preparar
     * @param array{parametros: array<string, mixed>, suspender: bool, codigo: string, descricao: ?string} $resultadoEsperado
     */
    #[DataProvider('consultasDoAgendamentoCpf')]
    public function testConsultaDoAgendamentoCpfEnviaOMapeamentoELeASituacao(array $preparar, array $resultadoEsperado): void
    {
        self::definirEstatico(SessaoSEIExterna::class, 'instance', $this->createStub(SessaoSEIExterna::class));
        $this->responderIntegracao(3, 'obterPessoaFisica', '1,2,3,4,5,8,9', $preparar['entrada'], self::SAIDA_CPF);
        $this->responderUsuarioECidade(self::CPF_RESPONSAVEL);
        MdPetSoapClienteRN::$arrResposta = $preparar['resposta'];

        $arrConsulta = (new MdPetIntegracaoRN())->consultarCPFReceitaWsResponsavelLegal('529.982.247-25');

        self::assertSame([['endereco' => self::WSDL, 'opcoes' => ['soap_version' => '1,2']]], MdPetSoapClienteRN::$arrClientes);
        self::assertSame([['operacao' => 'obterPessoaFisica', 'parametros' => ['obterPessoaFisica' => $resultadoEsperado['parametros']]]], MdPetSoapClienteRN::$arrOperacoes);
        self::assertSame($resultadoEsperado['suspender'], $arrConsulta['suspender']);
        self::assertSame($resultadoEsperado['codigo'], $arrConsulta['CodigoSituacaoCadastral']);
        self::assertSame($resultadoEsperado['descricao'], $arrConsulta['DescricaoSituacaoCadastral'] ?? null);
    }

    public static function consultasDoAgendamentoCpf(): iterable
    {
        $arrParametrosLocal = ['cpf' => self::CPF_RESPONSAVEL, 'cpfUsuario' => self::CPF_RESPONSAVEL, 'origem' => self::SIGLA_USUARIO_SISTEMA, 'mesesExpiraCache' => 3];
        $arrParametrosDs = ['cpf' => self::CPF_RESPONSAVEL, 'origem' => self::SIGLA_USUARIO_SISTEMA, 'mesesExpiraCache' => 3];

        yield 'cadastro de HM, CPF suspenso' => [
            'preparar' => ['entrada' => self::ENTRADA_CPF_LOCAL, 'resposta' => self::respostaPessoaFisica(2, 'Inativa')],
            'resultadoEsperado' => ['parametros' => $arrParametrosLocal, 'suspender' => true, 'codigo' => '2', 'descricao' => 'Inativa'],
        ];
        yield 'cadastro de DS, CPF suspenso mesmo sem descrição' => [
            'preparar' => ['entrada' => self::ENTRADA_CPF_DS, 'resposta' => self::respostaPessoaFisica(3, null)],
            'resultadoEsperado' => ['parametros' => $arrParametrosDs, 'suspender' => true, 'codigo' => '3', 'descricao' => null],
        ];
        yield 'CPF regular' => [
            'preparar' => ['entrada' => self::ENTRADA_CPF_LOCAL, 'resposta' => self::respostaPessoaFisica(0)],
            'resultadoEsperado' => ['parametros' => $arrParametrosLocal, 'suspender' => false, 'codigo' => '0', 'descricao' => 'Regular'],
        ];
    }

    #[DataProvider('respostasCpfInvalidas')]
    public function testConsultaDoAgendamentoCpfNaoConfundeFalhaComSituacaoRegular(array $arrResposta): void
    {
        self::definirEstatico(SessaoSEIExterna::class, 'instance', $this->createStub(SessaoSEIExterna::class));
        $this->responderIntegracao(3, 'obterPessoaFisica', '1,2,3,4,5,8,9', self::ENTRADA_CPF_LOCAL, self::SAIDA_CPF);
        $this->responderUsuarioECidade(self::CPF_RESPONSAVEL);
        MdPetSoapClienteRN::$arrResposta = $arrResposta;
        $this->expectException(InfraException::class);
        $this->expectExceptionMessage('A Receita Federal não retornou uma situação cadastral válida para o CPF.');

        (new MdPetIntegracaoRN())->consultarCPFReceitaWsResponsavelLegal(self::CPF_RESPONSAVEL);
    }

    public static function respostasCpfInvalidas(): iterable
    {
        yield 'falha do serviço' => [['faultcode ' => 'env:Server', 'faultstring ' => 'Serviço indisponível']];
        yield 'situação ausente' => [['PessoaFisica' => ['situacaoCadastral' => ['valor' => 'Regular']]]];
        yield 'código booleano' => [['PessoaFisica' => ['situacaoCadastral' => ['codigo' => true]]]];
    }

    /**
     * Resposta do SOAP para pessoa jurídica, já convertida em array, com os espaços de preenchimento que o serviço mantém.
     *
     * @return array<string, mixed>
     */
    private static function respostaPessoaJuridica(string $strCodigoSituacao): array
    {
        return ['PessoaJuridica' => [
            'cnpj' => self::CNPJ,
            'matriz' => true,
            'nomeEmpresarial' => 'EMPRESA FICTICIA DE TESTE LTDA    ',
            'situacaoCadastral' => ['codigo' => $strCodigoSituacao, 'valor' => 'Ativa', 'dataAlteracao' => '2005-11-03T00:00:00-02:00'],
            'endereco' => [
                'tipoLogradouro' => 'RUA', 'logradouro' => 'DAS FLORES    ', 'numero' => '100', 'complemento' => 'SALA 1',
                'cep' => '70040900', 'bairro' => 'CENTRO    ', 'codigoMunicipio' => 5300108, 'nomeMunicipio' => 'BRASILIA', 'uf' => 'DF',
            ],
            'responsavel' => ['cpf' => self::CPF_RESPONSAVEL, 'nome' => 'RESPONSAVEL FICTICIO    '],
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    private static function respostaPessoaFisica(int $numCodigoSituacao, ?string $strDescricao = 'Regular'): array
    {
        return ['PessoaFisica' => [
            'cpf' => self::CPF_RESPONSAVEL,
            'nome' => 'PESSOA FICTICIA    ',
            'situacaoCadastral' => ['codigo' => $numCodigoSituacao, 'valor' => $strDescricao],
        ]];
    }

    /**
     * Com a integração de CPF do tipo REST (ADR-PET-011), a consulta do agendamento chama o serviço pelo contrato, sem
     * criar cliente SOAP: os parâmetros vão na query do serviço simulado, e a situação cadastral é lida pelo caminho
     * mapeado, sem o nível raiz da resposta SOAP.
     *
     * @param array{cpf: string} $preparar
     * @param array{suspender: bool} $resultadoEsperado
     */
    #[DataProvider('consultasRestDoAgendamentoCpf')]
    public function testConsultaDoAgendamentoCpfComIntegracaoRestUsaOContrato(array $preparar, array $resultadoEsperado): void
    {
        self::definirEstatico(SessaoSEIExterna::class, 'instance', $this->createStub(SessaoSEIExterna::class));
        $this->responderIntegracaoRest($this->subirServidorPhp(__DIR__ . '/fixtures/servico-rest-simulado.php'));
        $this->responderUsuarioECidade(self::CPF_RESPONSAVEL);

        $arrConsulta = (new MdPetIntegracaoRN())->consultarCPFReceitaWsResponsavelLegal($preparar['cpf']);

        self::assertSame($resultadoEsperado['suspender'], $arrConsulta['suspender']);
        self::assertSame('Suspensa', $arrConsulta['DescricaoSituacaoCadastral'] ?? null);
        self::assertSame([], MdPetSoapClienteRN::$arrClientes);
    }

    public static function consultasRestDoAgendamentoCpf(): iterable
    {
        yield 'CPF suspenso' => [['cpf' => '529.982.247-25'], ['suspender' => true]];
        yield 'CPF regular' => [['cpf' => '111.444.777-35'], ['suspender' => false]];
    }

    /**
     * Gravação do mapeamento (ADR-PET-011): no REST, o local de cada dado de entrada vindo da descoberta e os headers
     * fixos preparados, com tipo "H"; no SOAP, as linhas seguem sem local e sem header.
     *
     * @param array{tipo: string, post: array<string, mixed>, headers: list<array{nome: string, valor: string, restrito: string}>} $preparar
     * @param array{linhas: list<array{string, string, string|null, string|null, string|null}>} $resultadoEsperado nome, tipo, campo, local e valor
     */
    #[DataProvider('mapeamentosGravados')]
    public function testCadastrarParametrosGravaOLocalEOsHeadersDoRest(array $preparar, array $resultadoEsperado): void
    {
        $_POST = $preparar['post'];
        $objIntegracao = self::integracaoCadastrada($preparar['tipo']);
        $objIntegracao->setArrHeaders($preparar['headers']);

        (new MdPetIntegracaoRN())->cadastrarParametros($objIntegracao);

        self::assertSame($resultadoEsperado['linhas'], $this->listarParametrosGravados());
    }

    public static function mapeamentosGravados(): iterable
    {
        $arrSaida = self::saidaObrigatoriaCnpj();
        $arrHeaders = [['nome' => 'Accept-Language', 'valor' => 'pt-BR', 'restrito' => 'N'], ['nome' => 'X-Origem', 'valor' => 'SEI', 'restrito' => 'N']];

        yield 'REST com local e header fixo' => [
            ['tipo' => 'R', 'post' => self::postMapeamento(['cnpjEmpresa' => 'cnpj', 'identificacaoOrigem' => 'origem'], ['cnpjEmpresa' => 'Q', 'identificacaoOrigem' => 'X'], $arrSaida), 'headers' => $arrHeaders],
            ['linhas' => array_merge(
                [['cnpjEmpresa', 'E', 'cnpj', 'Q', null], ['identificacaoOrigem', 'E', 'origem', null, null], ['mesesExpiraCache', 'E', 'PrazoExpiracao', null, null]],
                self::linhasSaida($arrSaida),
                [['Accept-Language', 'H', null, null, 'pt-BR'], ['X-Origem', 'H', null, null, 'SEI']]
            )],
        ];
        yield 'SOAP sem local nem header' => [
            ['tipo' => 'S', 'post' => self::postMapeamento(['cnpjEmpresa' => 'cnpj'], ['cnpjEmpresa' => 'Q'], $arrSaida), 'headers' => $arrHeaders],
            ['linhas' => array_merge([['cnpjEmpresa', 'E', 'cnpj', null, null], ['mesesExpiraCache', 'E', 'PrazoExpiracao', null, null]], self::linhasSaida($arrSaida))],
        ];
        yield 'SOAP ignora a linha Authorization da tela' => [
            ['tipo' => 'S', 'post' => self::postMapeamento(['cnpjEmpresa' => 'cnpj', 'authorization' => 'token'], [], $arrSaida), 'headers' => []],
            ['linhas' => array_merge([['cnpjEmpresa', 'E', 'cnpj', null, null], ['mesesExpiraCache', 'E', 'PrazoExpiracao', null, null]], self::linhasSaida($arrSaida))],
        ];
        yield 'REST sem token preparado ignora a linha Authorization da tela' => [
            ['tipo' => 'R', 'post' => self::postMapeamento(['cnpjEmpresa' => 'cnpj', 'authorization' => 'token'], ['cnpjEmpresa' => 'Q', 'authorization' => 'B'], $arrSaida), 'headers' => []],
            ['linhas' => array_merge([['cnpjEmpresa', 'E', 'cnpj', 'Q', null], ['mesesExpiraCache', 'E', 'PrazoExpiracao', null, null]], self::linhasSaida($arrSaida))],
        ];
    }

    /**
     * @param array{post: array<string, mixed>} $preparar
     * @param array{validacoes: list<string>} $resultadoEsperado
     */
    #[DataProvider('mapeamentosRecusados')]
    public function testCadastrarParametrosRestRecusaObrigatorioAusente(array $preparar, array $resultadoEsperado): void
    {
        $_POST = $preparar['post'];

        $objExcecao = self::capturarInfraException(fn() => (new MdPetIntegracaoRN())->cadastrarParametros(self::integracaoCadastrada('R')));

        self::assertSame(['validacoes' => $resultadoEsperado['validacoes'], 'comandos' => []], ['validacoes' => self::listarValidacoes($objExcecao), 'comandos' => $this->listarComandos()]);
    }

    public static function mapeamentosRecusados(): iterable
    {
        yield 'obrigatórios sem mapeamento' => [
            ['post' => self::postMapeamento([], [], ['razaoSocial' => ''] + self::saidaObrigatoriaCnpj())],
            ['validacoes' => ['Indique o dado de entrada no webservice para CNPJ da Pessoa Jurídica.', 'Indique o dado de saída do webservice para Razão Social.']],
        ];
    }

    /**
     * Headers da grade da tela recusados antes da gravação da integração (ADR-PET-012): header de credencial sem Dado
     * Restrito, atributo fora do formato, máscara sem valor gravado e método por header sem nenhum Dado Restrito.
     *
     * @param array{linhas: list<list<string>>, metodo: string} $preparar
     * @param array{validacoes: list<string>} $resultadoEsperado
     */
    #[DataProvider('headersRecusados')]
    public function testCadastrarCompletoRecusaHeaderInvalido(array $preparar, array $resultadoEsperado): void
    {
        $_POST = self::postMapeamento(['cnpjEmpresa' => 'cnpj'], [], self::saidaObrigatoriaCnpj());
        $objIntegracao = self::integracaoRestCompleta(null, $preparar['metodo'], $preparar['linhas']);

        $objExcecao = self::capturarInfraException(fn() => (new MdPetIntegracaoRN())->cadastrarCompleto($objIntegracao));

        self::assertSame(['validacoes' => $resultadoEsperado['validacoes'], 'comandos' => []], ['validacoes' => self::listarValidacoes($objExcecao), 'comandos' => $this->listarComandos()]);
    }

    public static function headersRecusados(): iterable
    {
        yield 'header de credencial sem Dado Restrito' => [
            ['linhas' => [['novo_1', 'Authorization', 'Bearer abc', 'Não', 'Bearer abc']], 'metodo' => 'N'],
            ['validacoes' => ['O header Authorization leva credencial e só é aceito marcado como Dado Restrito.']],
        ];
        yield 'header com atributo fora do formato' => [
            ['linhas' => [['novo_1', 'X-Origem', 'SEI', 'Não', 'SEI'], ['novo_2', 'sem dois-pontos', 'x', 'Não', 'x']], 'metodo' => 'N'],
            ['validacoes' => ['Header fixo inválido: sem dois-pontos. O Atributo aceita até 30 letras, números e hífens.']],
        ];
        yield 'máscara sem valor gravado' => [
            ['linhas' => [['novo_1', 'Authorization', '*****', 'Sim', '*****']], 'metodo' => 'N'],
            ['validacoes' => ['Informe o Conteúdo do header Authorization, com até 100 caracteres.']],
        ];
        yield 'método por header sem Dado Restrito' => [
            ['linhas' => [['novo_1', 'X-Origem', 'SEI', 'Não', 'SEI']], 'metodo' => 'H'],
            ['validacoes' => ['O Método de Autenticação Header Authentication by Token exige ao menos um header marcado como Dado Restrito.']],
        ];
    }

    /**
     * Header restrito do REST (ADR-PET-012): gravado com a ofuscação do Utilidades e já ofuscado no DTO auditado na
     * gravação da integração, que não leva as linhas da tela; o header sem restrição segue em texto.
     *
     * @param array{linhas: list<list<string>>} $preparar
     * @param array{headers: list<array{string, string|null, string|null}>, tokenNaAuditoria: bool} $resultadoEsperado
     */
    #[DataProvider('headersRestritosGravados')]
    public function testCadastrarCompletoGravaOHeaderRestritoOfuscado(array $preparar, array $resultadoEsperado): void
    {
        $_POST = self::postMapeamento(['cnpjEmpresa' => 'cnpj'], [], self::saidaObrigatoriaCnpj());
        $objIntegracao = self::integracaoRestCompleta(null, 'H', $preparar['linhas']);

        (new MdPetIntegracaoRN())->cadastrarCompleto($objIntegracao);

        self::assertSame($resultadoEsperado, [
            'headers' => $this->listarHeadersGravados(),
            'tokenNaAuditoria' => str_contains(print_r(array_column($this->objSessao->arrAuditorias, 'parametro'), true), 'Bearer abc123'),
        ]);
    }

    public static function headersRestritosGravados(): iterable
    {
        yield 'dado restrito novo e header sem restrição' => [
            ['linhas' => [['novo_1', 'Authorization', '*****', 'Sim', 'Bearer abc123'], ['novo_2', 'X-Origem', 'SEI', 'Não', 'SEI']]],
            ['headers' => [['Authorization', 'PT1nUWxGbWNsSkhJaEoyWXhJek0=', 'S'], ['X-Origem', 'SEI', 'N']], 'tokenNaAuditoria' => false],
        ];
    }

    /**
     * Na alteração, o valor do header restrito é lido antes de os parâmetros serem excluídos e regravados, e a máscara
     * enviada pela tela o mantém (ADR-PET-012).
     *
     * @param array{gravados: list<array<string, mixed>>} $preparar
     * @param array{headers: list<array{string, string|null, string|null}>} $resultadoEsperado
     */
    #[DataProvider('alteracoesComHeaderRestrito')]
    public function testAlterarCompletoMantemOHeaderRestritoGravado(array $preparar, array $resultadoEsperado): void
    {
        $_POST = self::postMapeamento(['cnpjEmpresa' => 'cnpj'], [], self::saidaObrigatoriaCnpj());
        $this->objBanco->responder('/ FROM md_pet_adm_integ_param .*sin_dado_confidencial/s', $preparar['gravados']);
        $objIntegracao = self::integracaoRestCompleta(7, 'H', [['31', 'Authorization', '*****', 'Sim', '*****']]);

        (new MdPetIntegracaoRN())->alterarCompleto($objIntegracao);

        self::assertSame($resultadoEsperado['headers'], $this->listarHeadersGravados());
    }

    public static function alteracoesComHeaderRestrito(): iterable
    {
        yield 'máscara com o valor gravado' => [
            ['gravados' => [['idmdpetintegparametro' => 31, 'valorpadrao' => 'VALOR_GRAVADO']]],
            ['headers' => [['Authorization', 'VALOR_GRAVADO', 'S']]],
        ];
    }

    /**
     * Token do Body Authentication by Token (ADR-PET-013): gravado numa linha de entrada, ofuscado, marcado como dado
     * restrito e no corpo, sem o conteúdo digitado na auditoria; nos outros métodos, nenhuma linha de token é gravada.
     *
     * @param array{metodo: string, linhas: list<list<string>>, campo: string, token: string} $preparar
     * @param array{tokens: list<array{string|null, string|null, string|null, string|null}>, tokenNaAuditoria: bool} $resultadoEsperado
     */
    #[DataProvider('tokensDoCorpoGravados')]
    public function testCadastrarCompletoGravaOTokenDoCorpoOfuscado(array $preparar, array $resultadoEsperado): void
    {
        $_POST = self::postMapeamento(['cnpjEmpresa' => 'cnpj', 'authorization' => $preparar['campo']], [], self::saidaObrigatoriaCnpj());
        $objIntegracao = self::integracaoComToken(null, $preparar['metodo'], $preparar['linhas'], 'POST', $preparar['campo'], $preparar['token']);

        (new MdPetIntegracaoRN())->cadastrarCompleto($objIntegracao);

        self::assertSame($resultadoEsperado, [
            'tokens' => $this->listarTokensGravados(),
            'tokenNaAuditoria' => str_contains(print_r(array_column($this->objSessao->arrAuditorias, 'parametro'), true), 'segredo-de-teste'),
        ]);
    }

    public static function tokensDoCorpoGravados(): iterable
    {
        yield 'token novo no corpo' => [
            ['metodo' => 'B', 'linhas' => [], 'campo' => 'token', 'token' => ' segredo-de-teste '],
            ['tokens' => [['token', 'B', 'PT13Y2xkbWNsUjJidFFXWnRRWFp6Ulha', 'S']], 'tokenNaAuditoria' => false],
        ];
        yield 'método por header não grava token' => [
            ['metodo' => 'H', 'linhas' => [['novo_1', 'Authorization', '*****', 'Sim', 'Bearer abc123']], 'campo' => 'token', 'token' => 'segredo-de-teste'],
            ['tokens' => [], 'tokenNaAuditoria' => false],
        ];
        yield 'sem autenticação não grava token' => [
            ['metodo' => 'N', 'linhas' => [], 'campo' => 'token', 'token' => 'segredo-de-teste'],
            ['tokens' => [], 'tokenNaAuditoria' => false],
        ];
    }

    /**
     * @param array{http: string, campo: string, token: string} $preparar
     * @param array{validacoes: list<string>} $resultadoEsperado
     */
    #[DataProvider('tokensDoCorpoRecusados')]
    public function testCadastrarCompletoRecusaTokenDoCorpoInvalido(array $preparar, array $resultadoEsperado): void
    {
        $_POST = self::postMapeamento(['cnpjEmpresa' => 'cnpj', 'authorization' => $preparar['campo']], [], self::saidaObrigatoriaCnpj());
        $objIntegracao = self::integracaoComToken(null, 'B', [], $preparar['http'], $preparar['campo'], $preparar['token']);

        $objExcecao = self::capturarInfraException(fn() => (new MdPetIntegracaoRN())->cadastrarCompleto($objIntegracao));

        self::assertSame(['validacoes' => $resultadoEsperado['validacoes'], 'comandos' => []], ['validacoes' => self::listarValidacoes($objExcecao), 'comandos' => $this->listarComandos()]);
    }

    public static function tokensDoCorpoRecusados(): iterable
    {
        yield 'operação GET, sem corpo' => [
            ['http' => 'GET', 'campo' => 'token', 'token' => 'segredo-de-teste'],
            ['validacoes' => ['O Método de Autenticação Body Authentication by Token exige operação que envia corpo, como POST.']],
        ];
        yield 'sem o campo do serviço' => [
            ['http' => 'POST', 'campo' => '', 'token' => 'segredo-de-teste'],
            ['validacoes' => ['Indique o dado de entrada no webservice para Authorization.']],
        ];
        yield 'sem o conteúdo' => [
            ['http' => 'POST', 'campo' => 'token', 'token' => '  '],
            ['validacoes' => ['Informe o conteúdo do Authorization, com até 100 caracteres.']],
        ];
        yield 'máscara sem valor gravado' => [
            ['http' => 'POST', 'campo' => 'token', 'token' => '*****'],
            ['validacoes' => ['Informe o conteúdo do Authorization, com até 100 caracteres.']],
        ];
        yield 'conteúdo com mais de 100 caracteres' => [
            ['http' => 'POST', 'campo' => 'token', 'token' => str_repeat('a', 101)],
            ['validacoes' => ['Informe o conteúdo do Authorization, com até 100 caracteres.']],
        ];
    }

    /**
     * Na alteração, o token gravado é lido antes de os parâmetros serem excluídos e regravados; a máscara o mantém, e um
     * conteúdo novo o substitui (ADR-PET-013).
     *
     * @param array{token: string} $preparar
     * @param array{tokens: list<array{string|null, string|null, string|null, string|null}>} $resultadoEsperado
     */
    #[DataProvider('alteracoesComToken')]
    public function testAlterarCompletoMantemOTokenGravado(array $preparar, array $resultadoEsperado): void
    {
        $_POST = self::postMapeamento(['cnpjEmpresa' => 'cnpj', 'authorization' => 'token'], [], self::saidaObrigatoriaCnpj());
        $this->objBanco->responder('/ FROM md_pet_adm_integ_param .*nome.*sin_dado_confidencial/s', [['valorpadrao' => 'TOKEN_GRAVADO']]);
        $objIntegracao = self::integracaoComToken(7, 'B', [], 'POST', 'token', $preparar['token']);

        (new MdPetIntegracaoRN())->alterarCompleto($objIntegracao);

        self::assertSame($resultadoEsperado['tokens'], $this->listarTokensGravados());
    }

    public static function alteracoesComToken(): iterable
    {
        yield 'máscara com o valor gravado' => [
            ['token' => '*****'],
            ['tokens' => [['token', 'B', 'TOKEN_GRAVADO', 'S']]],
        ];
        yield 'conteúdo novo no lugar do gravado' => [
            ['token' => 'segredo-de-teste'],
            ['tokens' => [['token', 'B', 'PT13Y2xkbWNsUjJidFFXWnRRWFp6Ulha', 'S']]],
        ];
    }

    /**
     * Endereços da integração por tipo: no REST, o documento OpenAPI, o endereço de execução e a operação; no SOAP, o
     * endereço do WSDL, como antes do Tipo de Integração.
     *
     * @param array{tipo: string, openapi: string|null, execucao: string|null, wsdl: string|null} $preparar
     * @param array{validacoes: list<string>} $resultadoEsperado
     */
    #[DataProvider('enderecosRecusados')]
    public function testCadastrarValidaOsEnderecosPeloTipo(array $preparar, array $resultadoEsperado): void
    {
        $objIntegracao = self::integracaoCadastrada($preparar['tipo']);
        $objIntegracao->setNumIdMdPetIntegracao(null);
        $objIntegracao->setStrNome('Consulta de CNPJ');
        $objIntegracao->setStrStaUtilizarWs('S');
        $objIntegracao->setStrOperacaoWsdl('GET /obterPessoaJuridica');
        $objIntegracao->setStrSinCache('N');
        $objIntegracao->setStrSinAtivo('S');
        $objIntegracao->setStrEnderecoOpenapi($preparar['openapi']);
        $objIntegracao->setStrEnderecoExecucao($preparar['execucao']);
        $objIntegracao->setStrEnderecoWsdl($preparar['wsdl']);

        $objExcecao = self::capturarInfraException(fn() => (new MdPetIntegracaoRN())->cadastrar($objIntegracao));

        self::assertSame($resultadoEsperado['validacoes'], self::listarValidacoes($objExcecao));
    }

    public static function enderecosRecusados(): iterable
    {
        yield 'REST sem endereço de execução' => [
            ['tipo' => 'R', 'openapi' => 'https://apps.exemplo.gov.br/Consulta_API/swagger.json', 'execucao' => null, 'wsdl' => null],
            ['validacoes' => ['Endereço de Execução não informado.']],
        ];
        yield 'REST com endereço que não é HTTP' => [
            ['tipo' => 'R', 'openapi' => 'ftp://apps.exemplo.gov.br/swagger.json', 'execucao' => 'https://apps.exemplo.gov.br/Consulta_API', 'wsdl' => null],
            ['validacoes' => ['Endereço do Documento OpenAPI não é um endereço HTTP ou HTTPS válido.']],
        ];
        yield 'SOAP sem WSDL' => [
            ['tipo' => 'S', 'openapi' => null, 'execucao' => null, 'wsdl' => null],
            ['validacoes' => ['Endereço do Webservice não informado.']],
        ];
    }

    /**
     * Integração REST de CNPJ completa, como a tela entrega para o cadastro ou a alteração, com as linhas da grade de
     * headers: id, atributo, conteúdo exibido, dado restrito e conteúdo enviado.
     *
     * @param list<list<string>> $arrLinhasHeaders
     */
    private static function integracaoRestCompleta(?int $numIdIntegracao, string $strMetodoAutenticacao, array $arrLinhasHeaders): MdPetIntegracaoDTO
    {
        $objIntegracao = self::integracaoCadastrada('R');
        $objIntegracao->setNumIdMdPetIntegracao($numIdIntegracao);
        $objIntegracao->setStrNome('Consulta de CNPJ');
        $objIntegracao->setStrStaUtilizarWs('S');
        $objIntegracao->setStrEnderecoOpenapi('https://apps.exemplo.gov.br/Consulta_API/swagger.json');
        $objIntegracao->setStrEnderecoExecucao('https://apps.exemplo.gov.br/Consulta_API');
        $objIntegracao->setStrEnderecoWsdl(null);
        $objIntegracao->setStrOperacaoWsdl('GET /obterPessoaJuridica');
        $objIntegracao->setStrSinCache('N');
        $objIntegracao->setStrSinAtivo('S');
        $objIntegracao->setStrStaMetodoAutenticacao($strMetodoAutenticacao);
        $objIntegracao->setArrLinhasHeaders($arrLinhasHeaders);

        return $objIntegracao;
    }

    /**
     * Integração REST completa com o token do corpo como a tela entrega: método HTTP da operação, campo e conteúdo.
     *
     * @param list<list<string>> $arrLinhasHeaders
     */
    private static function integracaoComToken(?int $numIdIntegracao, string $strMetodoAutenticacao, array $arrLinhasHeaders, string $strMetodoHttp, string $strCampo, string $strToken): MdPetIntegracaoDTO
    {
        $objIntegracao = self::integracaoRestCompleta($numIdIntegracao, $strMetodoAutenticacao, $arrLinhasHeaders);
        $objIntegracao->setStrMetodoHttp($strMetodoHttp);
        $objIntegracao->setStrOperacaoWsdl($strMetodoHttp . ' /obterPessoaJuridica');
        $objIntegracao->setStrCampoTokenAutenticacao($strCampo);
        $objIntegracao->setStrTokenAutenticacao($strToken);

        return $objIntegracao;
    }

    /**
     * Integração já cadastrada de CNPJ, como a tela entrega para a gravação do mapeamento.
     */
    private static function integracaoCadastrada(string $strTipo): MdPetIntegracaoDTO
    {
        $objIntegracao = new MdPetIntegracaoDTO();
        $objIntegracao->setNumIdMdPetIntegracao(7);
        $objIntegracao->setNumIdMdPetIntegFuncionalid(MdPetIntegFuncionalidRN::$ID_FUNCIONALIDADE_CNPJ_RECEITA_FEDERAL);
        $objIntegracao->setStrTpClienteWs($strTipo);
        $objIntegracao->setStrMetodoHttp($strTipo === 'R' ? 'GET' : null);
        $objIntegracao->setStrCaminhoOperacao($strTipo === 'R' ? '/obterPessoaJuridica' : null);

        return $objIntegracao;
    }

    /**
     * @param array<string, string> $arrEntrada
     * @param array<string, string> $arrLocais
     * @param array<string, string> $arrSaida
     * @return array<string, mixed>
     */
    private static function postMapeamento(array $arrEntrada, array $arrLocais, array $arrSaida): array
    {
        return [
            'nomeFuncionalDadosEntrada' => $arrEntrada,
            'localDadosEntrada' => $arrLocais,
            'nomeFuncionalDadosSaida' => $arrSaida,
            'txtPrazo' => '',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function saidaObrigatoriaCnpj(): array
    {
        return [
            'cnpjEmpresa' => 'cnpj', 'razaoSocial' => 'nomeEmpresarial', 'codSituacaoCadastral' => 'situacaoCadastral - codigo',
            'descSituacaoCadastral' => 'situacaoCadastral - valor', 'logradouro' => 'endereco - logradouro', 'cep' => 'endereco - cep',
            'bairro' => 'endereco - bairro', 'codIbgeMunicipio' => 'endereco - codigoMunicipio', 'cpfRespLegal' => 'responsavel - cpf',
            'nomeRespLegal' => 'responsavel - nome',
        ];
    }

    /**
     * @param array<string, string> $arrSaida
     * @return list<array{string, string, string, null, null}>
     */
    private static function linhasSaida(array $arrSaida): array
    {
        return array_map(static fn(string $strNome, string $strCampo): array => [$strNome, 'P', $strCampo, null, null], array_keys($arrSaida), $arrSaida);
    }

    /**
     * Linhas gravadas em md_pet_adm_integ_param, com nome, tipo, campo, local e valor padrão, na ordem de gravação.
     *
     * @return list<array{string, string, string|null, string|null, string|null}>
     */
    private function listarParametrosGravados(): array
    {
        $arrLinhas = [];
        foreach ($this->objBanco->arrComandos as $arrComando) {
            $arrInsert = self::lerComando($arrComando);
            if ($arrInsert['tabela'] === 'md_pet_adm_integ_param') {
                $arrColunas = $arrInsert['colunas'];
                $arrLinhas[] = [$arrColunas['nome'], $arrColunas['tp_parametro'], $arrColunas['nome_campo'] ?? null, $arrColunas['sta_local_parametro'] ?? null, $arrColunas['valor_padrao'] ?? null];
            }
        }

        return $arrLinhas;
    }

    /**
     * Linhas de token do corpo gravadas em md_pet_adm_integ_param, com campo, local, valor padrão e dado restrito.
     *
     * @return list<array{string|null, string|null, string|null, string|null}>
     */
    private function listarTokensGravados(): array
    {
        $arrLinhas = [];
        foreach ($this->objBanco->arrComandos as $arrComando) {
            $arrInsert = self::lerComando($arrComando);
            if ($arrInsert['tabela'] === 'md_pet_adm_integ_param' && ($arrInsert['colunas']['nome'] ?? null) === 'authorization') {
                $arrColunas = $arrInsert['colunas'];
                $arrLinhas[] = [$arrColunas['nome_campo'] ?? null, $arrColunas['sta_local_parametro'] ?? null, $arrColunas['valor_padrao'] ?? null, $arrColunas['sin_dado_confidencial'] ?? null];
            }
        }

        return $arrLinhas;
    }

    /**
     * Headers gravados em md_pet_adm_integ_param, com nome, valor padrão e dado restrito, na ordem de gravação.
     *
     * @return list<array{string, string|null, string|null}>
     */
    private function listarHeadersGravados(): array
    {
        $arrLinhas = [];
        foreach ($this->objBanco->arrComandos as $arrComando) {
            $arrInsert = self::lerComando($arrComando);
            if ($arrInsert['tabela'] === 'md_pet_adm_integ_param' && ($arrInsert['colunas']['tp_parametro'] ?? null) === 'H') {
                $arrLinhas[] = [$arrInsert['colunas']['nome'], $arrInsert['colunas']['valor_padrao'] ?? null, $arrInsert['colunas']['sin_dado_confidencial'] ?? null];
            }
        }

        return $arrLinhas;
    }

    /**
     * Integração de CPF do tipo REST, com os parâmetros de entrada na query e a situação cadastral mapeada sem o nível raiz.
     */
    private function responderIntegracaoRest(string $strEnderecoExecucao): void
    {
        $this->objBanco->responder('/ FROM md_pet_adm_integracao /', [[
            'idmdpetintegracao' => 3,
            'tpclientews' => 'R',
            'enderecowsdl' => null,
            'operacaowsdl' => 'GET /obterPessoaFisica',
            'nuversao' => null,
            'codreceitasuspauto' => '1,2,3,4,5,8,9',
            'enderecoexecucao' => $strEnderecoExecucao,
            'metodohttp' => 'GET',
            'caminhooperacao' => '/obterPessoaFisica',
        ]]);
        $fnLinha = fn(array $arrParametro): array => [
            'tpparametro' => $arrParametro[0], 'nome' => $arrParametro[1], 'nomecampo' => $arrParametro[2], 'valorpadrao' => $arrParametro[3], 'stalocalparametro' => $arrParametro[4],
        ];
        $this->objBanco->responder('/ FROM md_pet_adm_integ_param /', array_map($fnLinha, [
            ['E', 'cpfPessoa', 'cpf', null, 'Q'],
            ['E', 'cpfUsuario', 'cpfUsuario', null, 'Q'],
            ['E', 'identificacaoOrigem', 'origem', null, 'Q'],
            ['E', 'mesesExpiraCache', 'mesesExpiraCache', '3', 'Q'],
            ['P', 'codSituacaoCadastral', 'situacaoCadastral - codigo', null, null],
            ['P', 'descSituacaoCadastral', 'situacaoCadastral - valor', null, null],
        ]));
    }

    /**
     * Integração de CNPJ do tipo REST, com o corpo JSON no corpo do POST e a saída mapeada sem o nível raiz.
     */
    private function responderIntegracaoRestCnpj(string $strEnderecoExecucao): void
    {
        $this->objBanco->responder('/ FROM md_pet_adm_integracao /', [[
            'idmdpetintegracao' => 7,
            'tpclientews' => 'R',
            'enderecowsdl' => null,
            'operacaowsdl' => 'POST /receita/obterpessoajuridica',
            'nuversao' => null,
            'codreceitasuspauto' => '01,03,04,08',
            'enderecoexecucao' => $strEnderecoExecucao,
            'metodohttp' => 'POST',
            'caminhooperacao' => '/receita/obterpessoajuridica',
        ]]);
        $fnLinha = fn(array $arrParametro): array => [
            'tpparametro' => $arrParametro[0], 'nome' => $arrParametro[1], 'nomecampo' => $arrParametro[2], 'valorpadrao' => $arrParametro[3] ?? null, 'stalocalparametro' => $arrParametro[4] ?? null,
        ];
        $arrSaida = array_map(fn(array $arrLinha): array => [$arrLinha[0], $arrLinha[1], $arrLinha[2] === null ? null : substr($arrLinha[2], strlen('pessoaJuridica - '))], self::SAIDA_CNPJ);
        $this->objBanco->responder('/ FROM md_pet_adm_integ_param .*tp_parametro=/s', array_map($fnLinha, $arrSaida));
        $this->objBanco->responder('/ FROM md_pet_adm_integ_param /', array_map($fnLinha, array_merge([
            ['E', 'cnpjEmpresa', 'cnpj', null, 'B'],
            ['E', 'cpfPessoa', 'cpfUsuario', null, 'B'],
            ['E', 'identificacaoOrigem', 'origem', null, 'B'],
        ], $arrSaida)));
    }

    /**
     * Cadastro ativo da integração e mapeamento dela. A consulta com o filtro do tipo de parâmetro recebe só a saída.
     *
     * @param list<array{string, string, string|null, string|null}> $arrEntrada
     * @param list<array{string, string, string|null}> $arrSaida
     */
    private function responderIntegracao(int $numIdIntegracao, string $strOperacao, string $strCodigosSuspensao, array $arrEntrada, array $arrSaida): void
    {
        $this->objBanco->responder('/ FROM md_pet_adm_integracao /', [[
            'idmdpetintegracao' => $numIdIntegracao,
            'enderecowsdl' => self::WSDL,
            'operacaowsdl' => $strOperacao,
            'nuversao' => '1.2',
            'codreceitasuspauto' => $strCodigosSuspensao,
        ]]);
        $fnLinha = fn(array $arrParametro): array => [
            'tpparametro' => $arrParametro[0], 'nome' => $arrParametro[1], 'nomecampo' => $arrParametro[2], 'valorpadrao' => $arrParametro[3] ?? null,
        ];
        $this->objBanco->responder('/ FROM md_pet_adm_integ_param .*tp_parametro=/s', array_map($fnLinha, $arrSaida));
        $this->objBanco->responder('/ FROM md_pet_adm_integ_param /', array_map($fnLinha, array_merge($arrEntrada, $arrSaida)));
    }

    /**
     * Usuário externo logado, usuário de sistema do Peticionamento e cidade do código IBGE da resposta.
     */
    private function responderUsuarioECidade(string $strCpfUsuario): void
    {
        $this->objBanco->responder('/ FROM infra_parametro /', [['valor' => '100000999']]);
        $this->objBanco->responder('/ FROM usuario /', [[
            'idusuario' => self::ID_USUARIO_EXTERNO, 'cpfcontato' => $strCpfUsuario, 'idcontato' => 200000777, 'sigla' => self::SIGLA_USUARIO_SISTEMA,
        ]]);
        $this->objBanco->responder('/ FROM cidade /', [['idcidade' => 5300108, 'nome' => 'Brasilia', 'iduf' => 53, 'siglauf' => 'DF', 'idpais' => 76]]);
    }
}
