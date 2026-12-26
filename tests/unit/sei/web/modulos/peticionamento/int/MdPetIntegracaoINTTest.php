<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetSoapClienteRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegClienteRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegDescobertaRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegSoapRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegRestRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegOpenApiRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegFabricaRN.php';
require_once '/opt/sei/web/modulos/peticionamento/int/MdPetIntegracaoINT.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetIntegracaoDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetIntegParametroDTO.php';

/**
 * Caracterização da descoberta SOAP do Mapeamento das Integrações e da leitura da resposta pelo caminho mapeado, escrita
 * antes da refatoração da ADR-PET-011 e mantida sem alteração depois dela. A descoberta usa o MdPetSoapClienteRN real
 * com um WSDL sintético no formato do serviço interno de consulta à Receita.
 */
#[CoversClass(MdPetIntegracaoINT::class)]
final class MdPetIntegracaoINTTest extends BaseTest
{
    use ServidorLocalHelper;

    private const DIR_FIXTURES = __DIR__ . '/fixtures';
    private const SERVICO_REST = __DIR__ . '/../rn/fixtures/servico-rest-simulado.php';
    private const WSDL = self::DIR_FIXTURES . '/consulta-cadastral.wsdl';

    /** @var resource|null servidor PHP embutido que publica o WSDL para a validação do endereço */
    private $objServidor = null;

    protected function tearDown(): void
    {
        $this->pararServidores();
        self::definirEstatico(PaginaSEI::class, 'instance', null);
        if ($this->objServidor !== null) {
            proc_terminate($this->objServidor);
            proc_close($this->objServidor);
            $this->objServidor = null;
        }
        parent::tearDown();
    }

    /**
     * Operações do WSDL listadas na tela, depois da validação do endereço. O cliente é criado com o endereço que veio no
     * POST da tela.
     *
     * @param array{endereco: string} $preparar
     * @param array{xml: string} $resultadoEsperado
     */
    #[DataProvider('enderecosDeWsdl')]
    public function testBuscarOperacoesListaAsOperacoesDoWsdl(array $preparar, array $resultadoEsperado): void
    {
        $strEndereco = str_replace('{servidor}', $this->publicarFixtures(), $preparar['endereco']);
        $_POST['endereco_wsdl'] = $strEndereco;

        $strXml = MdPetIntegracaoINT::montarXMLBuscarOperacaoWSDL($strEndereco, '1.2');

        self::assertSame($resultadoEsperado['xml'], $strXml);
    }

    public static function enderecosDeWsdl(): iterable
    {
        yield 'WSDL publicado' => [
            'preparar' => ['endereco' => 'http://{servidor}/consulta-cadastral.wsdl'],
            'resultadoEsperado' => ['xml' => "<operacoes>\n<success>true</success>\n<operacao key='1'>obterPessoaFisica</operacao>\n<operacao key='0'>obterPessoaJuridica</operacao>\n</operacoes>"],
        ];
        yield 'WSDL que o servidor não tem' => [
            'preparar' => ['endereco' => 'http://{servidor}/inexistente.wsdl'],
            'resultadoEsperado' => ['xml' => "<operacoes>\n<success>false</success>\n<msg>O endereço WSDL não é uma URL válida.</msg>\n</operacoes>\n"],
        ];
        yield 'endereço que não é URL' => [
            'preparar' => ['endereco' => 'consulta-cadastral.wsdl'],
            'resultadoEsperado' => ['xml' => "<operacoes>\n<success>false</success>\n<msg>O endereço WSDL não é uma URL válida.</msg>\n</operacoes>\n"],
        ];
    }

    /**
     * Campos de entrada e de saída da operação, no formato de caminho com " - " que o mapeamento grava. A saída começa
     * pelo nome do tipo da resposta, em minúscula, e campo de tipo simples fora da lista do cliente sai com o nome do tipo.
     *
     * @param array{operacao: string, tipo: string} $preparar
     * @param array{parametros: list<string>} $resultadoEsperado
     */
    #[DataProvider('camposDasOperacoes')]
    public function testBuscarParametrosListaOsCamposDaOperacao(array $preparar, array $resultadoEsperado): void
    {
        $strXml = MdPetIntegracaoINT::montarXMLBuscarOperacaoWSDLParametro(self::WSDL, $preparar['operacao'], $preparar['tipo'], '1.2');

        self::assertSame(self::montarXmlParametros($resultadoEsperado['parametros']), $strXml);
    }

    public static function camposDasOperacoes(): iterable
    {
        yield 'entrada da pessoa jurídica' => [
            'preparar' => ['operacao' => 'obterPessoaJuridica', 'tipo' => 'e'],
            'resultadoEsperado' => ['parametros' => ['cnpj', 'cpfUsuario', 'mesesExpiraCache', 'origem']],
        ];
        yield 'entrada da pessoa física' => [
            'preparar' => ['operacao' => 'obterPessoaFisica', 'tipo' => 'e'],
            'resultadoEsperado' => ['parametros' => ['cpf', 'cpfUsuario', 'mesesExpiraCache', 'origem']],
        ];
        yield 'saída da pessoa jurídica' => [
            'preparar' => ['operacao' => 'obterPessoaJuridica', 'tipo' => 's'],
            'resultadoEsperado' => ['parametros' => [
                'pessoaJuridica - cnaeSecundario',
                'pessoaJuridica - cnpj',
                'pessoaJuridica - date',
                'pessoaJuridica - endereco - logradouro',
                'pessoaJuridica - endereco - numero',
                'pessoaJuridica - endereco - cep',
                'pessoaJuridica - endereco - codigoMunicipio',
                'pessoaJuridica - endereco - uf',
                'pessoaJuridica - erro',
                'pessoaJuridica - nomeEmpresarial',
                'pessoaJuridica - responsavel - cpf',
                'pessoaJuridica - responsavel - nome',
                'pessoaJuridica - resultado',
                'pessoaJuridica - situacaoCadastral - codigo',
                'pessoaJuridica - situacaoCadastral - valor',
                'pessoaJuridica - situacaoCadastral - dataAlteracao',
            ]],
        ];
        yield 'saída da pessoa física' => [
            'preparar' => ['operacao' => 'obterPessoaFisica', 'tipo' => 's'],
            'resultadoEsperado' => ['parametros' => [
                'pessoaFisica - cpf',
                'pessoaFisica - date',
                'pessoaFisica - erro',
                'pessoaFisica - nome',
                'pessoaFisica - resultado',
                'pessoaFisica - situacaoCadastral - codigo',
                'pessoaFisica - situacaoCadastral - valor',
            ]],
        ];
    }

    /**
     * Leitura da resposta pelo caminho mapeado: a primeira chave ganha a inicial maiúscula do SOAP e caminho que não
     * existe na resposta devolve null.
     *
     * @param array{resposta: array<string, mixed>, caminho: string} $preparar
     * @param array{valor: mixed} $resultadoEsperado
     */
    #[DataProvider('caminhosNaResposta')]
    public function testAcessarDadoPorChaveLeOCaminhoMapeado(array $preparar, array $resultadoEsperado): void
    {
        $varValor = MdPetIntegracaoINT::acessarDadoPorChave($preparar['resposta'], $preparar['caminho']);

        self::assertSame($resultadoEsperado['valor'], $varValor);
    }

    public static function caminhosNaResposta(): iterable
    {
        $arrRespostaSoap = ['PessoaJuridica' => ['cnpj' => '11222333000181', 'responsavel' => ['cpf' => '52998224725'], 'cnaeSecundario' => ['4751201', '6201501']]];

        yield 'três níveis' => [
            'preparar' => ['resposta' => $arrRespostaSoap, 'caminho' => 'pessoaJuridica - responsavel - cpf'],
            'resultadoEsperado' => ['valor' => '52998224725'],
        ];
        yield 'dois níveis' => [
            'preparar' => ['resposta' => $arrRespostaSoap, 'caminho' => 'pessoaJuridica - cnpj'],
            'resultadoEsperado' => ['valor' => '11222333000181'],
        ];
        yield 'lista devolvida inteira' => [
            'preparar' => ['resposta' => $arrRespostaSoap, 'caminho' => 'pessoaJuridica - cnaeSecundario'],
            'resultadoEsperado' => ['valor' => ['4751201', '6201501']],
        ];
        yield 'campo ausente' => [
            'preparar' => ['resposta' => $arrRespostaSoap, 'caminho' => 'pessoaJuridica - responsavel - nome'],
            'resultadoEsperado' => ['valor' => null],
        ];
        yield 'raiz em minúscula na resposta' => [
            'preparar' => ['resposta' => ['pessoaJuridica' => ['cnpj' => '11222333000181']], 'caminho' => 'pessoaJuridica - cnpj'],
            'resultadoEsperado' => ['valor' => null],
        ];
    }

    /**
     * @param list<string> $arrParametros
     */
    /**
     * Descoberta REST na tela (ADR-PET-011): as operações do documento OpenAPI publicado, com o endereço de execução
     * sugerido, e os campos de entrada com o local de cada um na chamada.
     *
     * @param array{caminho: string} $preparar
     * @param array{xml: string} $resultadoEsperado com {servidor} no lugar de host e porta
     */
    #[DataProvider('documentosRest')]
    public function testBuscarOperacoesRestListaAsOperacoesComASugestaoDeExecucao(array $preparar, array $resultadoEsperado): void
    {
        $strBase = $this->subirServidorPhp(self::SERVICO_REST);
        $_POST['endereco_wsdl'] = $strBase . $preparar['caminho'];

        $strXml = MdPetIntegracaoINT::montarXMLBuscarOperacaoWSDL($_POST['endereco_wsdl'], null, 'R');

        self::assertSame(str_replace('{servidor}', substr($strBase, strlen('http://')), $resultadoEsperado['xml']), $strXml);
    }

    public static function documentosRest(): iterable
    {
        yield 'documento publicado' => [
            ['caminho' => '/swagger.json'],
            ['xml' => "<operacoes>\n<success>true</success>\n<operacao key='0'>GET /obterPessoaFisica</operacao>\n<operacao key='1'>GET /obterPessoaJuridica</operacao>\n"
                . "<sugestao>https://{servidor}/Consulta_API/rest/consulta</sugestao>\n</operacoes>"],
        ];
        yield 'servidor que recusa HEAD' => [
            ['caminho' => '/swagger-sem-head.json'],
            ['xml' => "<operacoes>\n<success>true</success>\n<operacao key='0'>GET /obterPessoaFisica</operacao>\n<operacao key='1'>GET /obterPessoaJuridica</operacao>\n"
                . "<sugestao>https://{servidor}/Consulta_API/rest/consulta</sugestao>\n</operacoes>"],
        ];
        yield 'documento indisponível' => [
            ['caminho' => '/http-500'],
            ['xml' => "<operacoes>\n<success>false</success>\n<msg>Erro na leitura do documento OpenAPI: O serviço REST respondeu com o código HTTP 500.</msg>\n</operacoes>"],
        ];
    }

    /**
     * Endereço do documento OpenAPI fora do formato de URL, recusado antes da descoberta.
     *
     * @param array{endereco: string} $preparar
     * @param array{xml: string} $resultadoEsperado
     */
    #[DataProvider('enderecosRestInvalidos')]
    public function testBuscarOperacoesRestRecusaEnderecoQueNaoEUrl(array $preparar, array $resultadoEsperado): void
    {
        $_POST['endereco_wsdl'] = $preparar['endereco'];

        $strXml = MdPetIntegracaoINT::montarXMLBuscarOperacaoWSDL($preparar['endereco'], null, 'R');

        self::assertSame($resultadoEsperado['xml'], $strXml);
    }

    public static function enderecosRestInvalidos(): iterable
    {
        yield 'endereço sem esquema' => [
            ['endereco' => 'swagger.json'],
            ['xml' => "<operacoes>\n<success>false</success>\n<msg>O endereço do documento OpenAPI não é uma URL válida.</msg>\n</operacoes>\n"],
        ];
    }

    /**
     * @param array{operacao: string} $preparar
     * @param array{xml: string} $resultadoEsperado
     */
    #[DataProvider('operacoesRest')]
    public function testBuscarParametrosRestLevaOLocalDeCadaCampoDeEntrada(array $preparar, array $resultadoEsperado): void
    {
        $strEndereco = $this->subirServidorPhp(self::SERVICO_REST) . '/swagger.json';

        $strXml = MdPetIntegracaoINT::montarXMLBuscarOperacaoWSDLParametro($strEndereco, $preparar['operacao'], 'e', null, 'R');

        self::assertSame($resultadoEsperado['xml'], $strXml);
    }

    public static function operacoesRest(): iterable
    {
        yield 'parâmetros na query' => [
            ['operacao' => 'GET /obterPessoaJuridica'],
            ['xml' => "<parametros>\n<success>true</success>\n<parametro key='cnpj' local='Q'>cnpj</parametro>\n<parametro key='cpfUsuario' local='Q'>cpfUsuario</parametro>\n"
                . "<parametro key='mesesExpiraCache' local='Q'>mesesExpiraCache</parametro>\n<parametro key='origem' local='Q'>origem</parametro>\n</parametros>"],
        ];
    }

    /**
     * Dados do REST enviados pela tela: o endereço do documento OpenAPI vai para a coluna própria, e o método e o caminho
     * saem da operação escolhida. No SOAP, a integração fica como a tela montou.
     *
     * @param array{post: array<string, string>} $preparar
     * @param array{tipo: string|null, wsdl: string|null, openapi: string|null, execucao: string|null, metodo: string|null, caminho: string|null} $resultadoEsperado
     */
    #[DataProvider('postsDaTela')]
    public function testPreencherTipoIntegracaoLevaOsDadosDoRestParaAsColunasProprias(array $preparar, array $resultadoEsperado): void
    {
        self::definirEstatico(PaginaSEI::class, 'instance', (new ReflectionClass(PaginaSEI::class))->newInstanceWithoutConstructor());
        $objIntegracao = new MdPetIntegracaoDTO();
        $objIntegracao->setStrTpClienteWs($preparar['post']['rdStaTpClienteWs']);
        $objIntegracao->setStrEnderecoWsdl($preparar['post']['txtEnderecoWsdl']);

        MdPetIntegracaoINT::preencherTipoIntegracao($objIntegracao, $preparar['post']);

        self::assertSame($resultadoEsperado, [
            'tipo' => $objIntegracao->getStrTpClienteWs(),
            'wsdl' => $objIntegracao->getStrEnderecoWsdl(),
            'openapi' => $objIntegracao->isSetStrEnderecoOpenapi() ? $objIntegracao->getStrEnderecoOpenapi() : 'não preenchido',
            'execucao' => $objIntegracao->isSetStrEnderecoExecucao() ? $objIntegracao->getStrEnderecoExecucao() : 'não preenchido',
            'metodo' => $objIntegracao->isSetStrMetodoHttp() ? $objIntegracao->getStrMetodoHttp() : 'não preenchido',
            'caminho' => $objIntegracao->isSetStrCaminhoOperacao() ? $objIntegracao->getStrCaminhoOperacao() : 'não preenchido',
            'autenticacao' => $objIntegracao->isSetStrStaMetodoAutenticacao() ? $objIntegracao->getStrStaMetodoAutenticacao() : 'não preenchido',
            'headers' => $objIntegracao->isSetArrLinhasHeaders() ? $objIntegracao->getArrLinhasHeaders() : 'não preenchido',
        ]);
    }

    public static function postsDaTela(): iterable
    {
        yield 'REST' => [
            ['post' => ['rdStaTpClienteWs' => 'R', 'txtEnderecoWsdl' => ' https://apps.exemplo.gov.br/Consulta_API/swagger.json ', 'txtEnderecoExecucao' => 'https://apps.exemplo.gov.br/Consulta_API', 'selOperacaoWsdl' => 'GET /obterPessoaJuridica', 'selMetodoAutenticacao' => 'H',
                'hdnTbHeaders' => '41±X-Origem±SEI±Não±SEI¥novo_1±Authorization±*****±Sim±Bearer a&amp;b']],
            ['tipo' => 'R', 'wsdl' => null, 'openapi' => 'https://apps.exemplo.gov.br/Consulta_API/swagger.json', 'execucao' => 'https://apps.exemplo.gov.br/Consulta_API', 'metodo' => 'GET', 'caminho' => '/obterPessoaJuridica', 'autenticacao' => 'H',
                'headers' => [['41', 'X-Origem', 'SEI', 'Não', 'SEI'], ['novo_1', 'Authorization', '*****', 'Sim', 'Bearer a&b']]],
        ];
        yield 'REST sem operação escolhida e método desconhecido' => [
            ['post' => ['rdStaTpClienteWs' => 'R', 'txtEnderecoWsdl' => 'https://apps.exemplo.gov.br/swagger.json', 'txtEnderecoExecucao' => '', 'selOperacaoWsdl' => '', 'selMetodoAutenticacao' => 'X']],
            ['tipo' => 'R', 'wsdl' => null, 'openapi' => 'https://apps.exemplo.gov.br/swagger.json', 'execucao' => '', 'metodo' => null, 'caminho' => null, 'autenticacao' => null, 'headers' => []],
        ];
        yield 'SOAP' => [
            ['post' => ['rdStaTpClienteWs' => 'S', 'txtEnderecoWsdl' => 'https://webservices.exemplo.gov.br/consulta?wsdl', 'selOperacaoWsdl' => 'obterPessoaJuridica', 'selMetodoAutenticacao' => 'H']],
            ['tipo' => 'S', 'wsdl' => 'https://webservices.exemplo.gov.br/consulta?wsdl', 'openapi' => 'não preenchido', 'execucao' => 'não preenchido', 'metodo' => 'não preenchido', 'caminho' => 'não preenchido', 'autenticacao' => 'não preenchido', 'headers' => 'não preenchido'],
        ];
    }

    /**
     * Token do Body Authentication by Token enviado pela tela (ADR-PET-013): no REST, o método, o campo escolhido na
     * linha Authorization e o conteúdo vão para a RN pelo DTO; no SOAP, nada é preenchido.
     *
     * @param array{post: array<string, mixed>} $preparar
     * @param array{autenticacao: string|null, campo: string|null, token: string|null} $resultadoEsperado
     */
    #[DataProvider('tokensDaTela')]
    public function testPreencherTipoIntegracaoLevaOTokenDoCorpoParaARN(array $preparar, array $resultadoEsperado): void
    {
        self::definirEstatico(PaginaSEI::class, 'instance', (new ReflectionClass(PaginaSEI::class))->newInstanceWithoutConstructor());
        $objIntegracao = new MdPetIntegracaoDTO();
        $objIntegracao->setStrTpClienteWs($preparar['post']['rdStaTpClienteWs']);

        MdPetIntegracaoINT::preencherTipoIntegracao($objIntegracao, $preparar['post']);

        self::assertSame($resultadoEsperado, [
            'autenticacao' => $objIntegracao->isSetStrStaMetodoAutenticacao() ? $objIntegracao->getStrStaMetodoAutenticacao() : 'não preenchido',
            'campo' => $objIntegracao->isSetStrCampoTokenAutenticacao() ? $objIntegracao->getStrCampoTokenAutenticacao() : 'não preenchido',
            'token' => $objIntegracao->isSetStrTokenAutenticacao() ? $objIntegracao->getStrTokenAutenticacao() : 'não preenchido',
        ]);
    }

    public static function tokensDaTela(): iterable
    {
        yield 'REST com token no corpo' => [
            ['post' => ['rdStaTpClienteWs' => 'R', 'txtEnderecoWsdl' => 'https://apps.exemplo.gov.br/swagger.json', 'selOperacaoWsdl' => 'POST /receita/obterpessoajuridica', 'selMetodoAutenticacao' => 'B',
                'nomeFuncionalDadosEntrada' => ['cnpjEmpresa' => 'cnpj', 'authorization' => ' token '], 'txtTokenAutenticacao' => ' segredo-de-teste ']],
            ['autenticacao' => 'B', 'campo' => 'token', 'token' => 'segredo-de-teste'],
        ];
        yield 'REST sem a linha Authorization' => [
            ['post' => ['rdStaTpClienteWs' => 'R', 'txtEnderecoWsdl' => 'https://apps.exemplo.gov.br/swagger.json', 'selOperacaoWsdl' => 'GET /obterPessoaJuridica', 'selMetodoAutenticacao' => 'N']],
            ['autenticacao' => 'N', 'campo' => '', 'token' => ''],
        ];
        yield 'SOAP' => [
            ['post' => ['rdStaTpClienteWs' => 'S', 'txtEnderecoWsdl' => 'https://webservices.exemplo.gov.br/consulta?wsdl', 'selMetodoAutenticacao' => 'B',
                'nomeFuncionalDadosEntrada' => ['authorization' => 'token'], 'txtTokenAutenticacao' => 'segredo-de-teste']],
            ['autenticacao' => 'não preenchido', 'campo' => 'não preenchido', 'token' => 'não preenchido'],
        ];
    }

    /**
     * Opções do Método de Autenticação do REST, no padrão do Utilidades (ADR-PET-013), com o método gravado selecionado.
     *
     * @param array{gravado: string|null} $preparar
     * @param array{opcoes: string} $resultadoEsperado
     */
    #[DataProvider('metodosGravados')]
    public function testMontarSelectMetodoAutenticacaoListaOsTresMetodos(array $preparar, array $resultadoEsperado): void
    {
        $strOpcoes = MdPetIntegracaoINT::montarSelectMetodoAutenticacao($preparar['gravado']);

        self::assertSame($resultadoEsperado['opcoes'], preg_replace('/\s+/', ' ', trim($strOpcoes)));
    }

    public static function metodosGravados(): iterable
    {
        yield 'Body Authentication by Token gravado' => [
            ['gravado' => 'B'],
            ['opcoes' => '<option value="N" >Sem Autenticação</option> <option value="H" >Header Authentication by Token</option> <option value="B" selected="selected" >Body Authentication by Token</option>'],
        ];
        yield 'sem método gravado' => [
            ['gravado' => null],
            ['opcoes' => '<option value="N" selected="selected" >Sem Autenticação</option> <option value="H" >Header Authentication by Token</option> <option value="B" >Body Authentication by Token</option>'],
        ];
    }

    /**
     * Grade de headers da tela: só os headers gravados, e o dado restrito vai como máscara, sem o valor gravado
     * (ADR-PET-012).
     *
     * @param array{parametros: list<array{int, string, string, string|null, string|null}>} $preparar id, tipo, nome, valor padrão e dado restrito
     * @param array{itens: string} $resultadoEsperado
     */
    #[DataProvider('headersGravados')]
    public function testMontarItensHeadersListaOsHeadersSemOValorRestrito(array $preparar, array $resultadoEsperado): void
    {
        self::definirEstatico(PaginaSEI::class, 'instance', (new ReflectionClass(PaginaSEI::class))->newInstanceWithoutConstructor());
        $arrObjParametros = array_map(static function (array $arrParametro): MdPetIntegParametroDTO {
            $objParametro = new MdPetIntegParametroDTO();
            $objParametro->setNumIdMdPetIntegParametro($arrParametro[0]);
            $objParametro->setStrTpParametro($arrParametro[1]);
            $objParametro->setStrNome($arrParametro[2]);
            $objParametro->setStrValorPadrao($arrParametro[3]);
            $objParametro->setStrSinDadoConfidencial($arrParametro[4]);
            return $objParametro;
        }, $preparar['parametros']);

        $strItens = MdPetIntegracaoINT::montarItensHeaders($arrObjParametros);

        self::assertSame($resultadoEsperado['itens'], $strItens);
    }

    public static function headersGravados(): iterable
    {
        yield 'headers entre entrada e saída, com um restrito' => [
            ['parametros' => [[40, 'E', 'cnpjEmpresa', null, null], [41, 'H', 'Accept-Language', 'pt-BR', 'N'], [42, 'P', 'razaoSocial', null, null], [43, 'H', 'Authorization', 'PT1nUWxGbWNsSkhJaEoyWXhJek0=', 'S']]],
            ['itens' => '41±Accept-Language±pt-BR±Não±pt-BR¥43±Authorization±*****±Sim±*****'],
        ];
        yield 'integração SOAP' => [
            ['parametros' => [[40, 'E', 'cnpjEmpresa', null, null], [44, 'E', 'mesesExpiraCache', '60', null]]],
            ['itens' => ''],
        ];
    }

    /**
     * Ofuscação do dado restrito com o mesmo resultado da função do Utilidades (ADR-PET-012).
     *
     * @param array{acao: string, valor: string} $preparar
     * @param array{valor: string} $resultadoEsperado
     */
    #[DataProvider('dadosRestritos')]
    public function testOfuscacaoDoDadoRestritoIgualAoUtilidades(array $preparar, array $resultadoEsperado): void
    {
        $strMetodo = $preparar['acao'] === 'ofuscar' ? 'ofuscarDadoRestrito' : 'desfazerOfuscacao';

        $strValor = MdPetIntegracaoINT::$strMetodo($preparar['valor']);

        self::assertSame($resultadoEsperado['valor'], $strValor);
    }

    public static function dadosRestritos(): iterable
    {
        yield 'ofuscar o token' => [['acao' => 'ofuscar', 'valor' => 'Bearer abc123'], ['valor' => 'PT1nUWxGbWNsSkhJaEoyWXhJek0=']];
        yield 'desfazer a ofuscação' => [['acao' => 'desfazer', 'valor' => 'PT1nUWxGbWNsSkhJaEoyWXhJek0='], ['valor' => 'Bearer abc123']];
    }

    private static function montarXmlParametros(array $arrParametros): string
    {
        $strXml = "<parametros>\n<success>true</success>\n";
        foreach ($arrParametros as $strParametro) {
            $strXml .= "<parametro key='{$strParametro}'>{$strParametro}</parametro>\n";
        }
        return $strXml . '</parametros>';
    }

    /**
     * Sobe o servidor PHP embutido na pasta das fixtures, em uma porta livre de 127.0.0.1, e devolve host e porta.
     */
    private function publicarFixtures(): string
    {
        $objSocket = stream_socket_server('tcp://127.0.0.1:0');
        $strServidor = stream_socket_get_name($objSocket, false);
        fclose($objSocket);

        $this->objServidor = proc_open(['php', '-S', $strServidor, '-t', self::DIR_FIXTURES], [1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']], $arrPipes);
        // O servidor escreve no stderr a linha de início quando já aceita conexões
        fgets($arrPipes[2]);

        return $strServidor;
    }
}
