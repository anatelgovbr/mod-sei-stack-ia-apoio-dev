<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php';
require_once '/opt/sei/web/modulos/peticionamento/int/MdPetExcecaoINT.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetVincRepresentantDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetVincRepresentantBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetVincRepresentantRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetVinculoDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetVinculoBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetVinculoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetWhitelistDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetWhitelistBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetWhitelistRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetIntegracaoRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetAgendamentoAutomaticoRN.php';

/**
 * RF-PET-048 a RF-PET-053, RN-PET-004, RN-PET-005 e RT-PET-031 a RT-PET-032: agendamento de consulta de CNPJ na Receita
 * Federal. O banco, a sessão e o e-mail são test doubles. A consulta ao WS e a transação da suspensão de cada CNPJ são
 * substituídas no próprio agendamento, porque o teste não chama a Receita nem gera documento.
 */
#[CoversClass(MdPetAgendamentoAutomaticoRN::class)]
final class MdPetAgendamentoAutomaticoRNTest extends BaseTest
{
    private const CNPJ = '11222333000181';
    private const OUTRO_CNPJ = '12345678000195';
    private const CPF_RESPONSAVEL = '52998224725';
    private const DOCUMENTO = '0001234';
    private const FALHA_EMAIL = 'Falha na conexão com o servidor de e-mails.';

    /** @var list<string> o que aconteceu na suspensão e no envio de e-mail, na ordem */
    private array $arrEventos = [];

    /** @var list<list<int>> representantes enviados a cada suspensão */
    private array $arrSuspensoes = [];

    /** @var list<string> justificativa do documento enviada a cada suspensão */
    private array $arrJustificativas = [];

    private int $numConsultasWs = 0;
    /** @var list<array{string, int}> CNPJ consultado e número de datas gravadas até a tentativa */
    private array $arrConsultasPorCnpj = [];

    protected function setUp(): void
    {
        parent::setUp();
        $objFeeds = (new ReflectionClass(FeedSEIProtocolos::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(FeedSEIProtocolos::class, 'arrObjInfraIFeed'))->setValue($objFeeds, []);
        self::definirEstatico(FeedSEIProtocolos::class, 'instance', $objFeeds);
        $this->objBanco->responder('/FROM\s+md_pet_vinculo\b/', [['idmdpetvinculo' => 7]]);
    }

    protected function tearDown(): void
    {
        self::definirEstatico(FeedSEIProtocolos::class, 'instance', null);
        self::definirEstatico(MailSEI::class, 'instance', null);
        parent::tearDown();
    }

    /**
     * Agendamento com a consulta ao WS e a transação da suspensão substituídas. A suspensão devolve, como a real, o
     * responsável legal e as procurações suspensos, o documento e o envio do e-mail.
     *
     * @param list<array<string, mixed>|string|InfraException> $arrRespostasWs uma resposta ou falha por consulta, na ordem
     * @param string|null $strFalhaSuspensao mensagem da falha lançada dentro da transação da suspensão
     * @param string|null $strFalhaEmail mensagem da falha no envio do e-mail
     * @return MdPetAgendamentoAutomaticoRN&\PHPUnit\Framework\MockObject\MockObject
     */
    private function montarAgendamento(array $arrRespostasWs, ?string $strFalhaSuspensao = null, ?string $strFalhaEmail = null): MdPetAgendamentoAutomaticoRN
    {
        $objRN = $this->getMockBuilder(MdPetAgendamentoAutomaticoRN::class)
            ->onlyMethods(['consultarReceitaCnpj', 'suspenderVinculosCnpjControlado'])
            ->getMock();

        $objRN->method('consultarReceitaCnpj')->willReturnCallback(function (MdPetIntegracaoRN $objIntegracao, string $strCnpj) use (&$arrRespostasWs): array {
            $this->numConsultasWs++;
            $this->arrConsultasPorCnpj[] = [$strCnpj, $this->contarAtualizacoesDaDataDeConsulta()];
            $varResposta = array_shift($arrRespostasWs);
            if ($varResposta instanceof InfraException || is_string($varResposta)) {
                throw new InfraException('Erro processando operação consultarCNPJReceitaWsResponsavelLegal.', is_string($varResposta) ? new InfraException($varResposta) : $varResposta);
            }
            return $varResposta;
        });

        $objRN->method('suspenderVinculosCnpjControlado')->willReturnCallback(function (array $arrParametros) use ($strFalhaSuspensao, $strFalhaEmail): array {
            $arrObjDTO = $arrParametros['representantes'];
            $this->arrJustificativas[] = $arrParametros['justificativa'];
            $this->arrSuspensoes[] = array_map('intval', InfraArray::converterArrInfraDTO($arrObjDTO, 'IdMdPetVinculoRepresent'));
            $this->arrEventos[] = 'suspensão ' . $this->descreverTransacao();
            if ($strFalhaSuspensao !== null) {
                throw new InfraException($strFalhaSuspensao);
            }

            $arrResponsaveis = array_values(array_filter($arrObjDTO, static fn(MdPetVincRepresentantDTO $objDTO): bool => $objDTO->getStrTipoRepresentante() === 'L'));
            $arrProcuracoes = array_values(array_filter($arrObjDTO, static fn(MdPetVincRepresentantDTO $objDTO): bool => $objDTO->getStrTipoRepresentante() !== 'L'));
            $arrSuspensao = ['documentoSuspensao' => self::DOCUMENTO, 'procuracoes' => $arrProcuracoes, 'emails' => [function () use ($strFalhaEmail): void {
                $this->arrEventos[] = 'e-mail ' . $this->descreverTransacao();
                if ($strFalhaEmail !== null) {
                    throw new InfraException($strFalhaEmail);
                }
            }]];
            if ($arrResponsaveis !== []) {
                $arrSuspensao['responsavel_legal'] = $arrResponsaveis[0];
            }
            return [$arrSuspensao];
        });

        return $objRN;
    }

    private function descreverTransacao(): string
    {
        return $this->objBanco->isBolProcessandoTransacao() ? 'dentro da transação' : 'depois do commit';
    }

    /**
     * @param list<array<string, mixed>> $arrVinculos representantes ativos do CNPJ
     * @return void
     */
    private function responderVinculosAtivos(array $arrVinculos): void
    {
        $this->objBanco->responderAntes('/FROM\s+md_pet_vinculo_represent\b/', $arrVinculos);
    }

    /**
     * @param list<string> $arrFila
     * @return list<array<string, mixed>>
     */
    private static function processar(MdPetAgendamentoAutomaticoRN $objRN, array $arrFila): array
    {
        return (new ReflectionMethod(MdPetAgendamentoAutomaticoRN::class, 'consultarAtualizarVinculoPJ'))->invoke($objRN, $arrFila);
    }

    private function contarAtualizacoesDaDataDeConsulta(): int
    {
        return count(array_filter($this->listarComandos(), static fn(string $strSql): bool => str_starts_with($strSql, 'UPDATE md_pet_vinculo SET dth_ultima_consulta_rfb=')));
    }

    /**
     * Item do resultado de um CNPJ: os campos informados sobre os valores de um CNPJ válido ainda sem processamento.
     *
     * @param array<string, mixed> $arrCampos
     * @return array<string, mixed>
     */
    private static function item(array $arrCampos): array
    {
        return array_merge([
            'cnpj' => self::CNPJ,
            'situacao' => 'cnpj_invalido',
            'situacaoReceita' => '',
            'suspensaoPretendida' => '',
            'responsaveisSuspensos' => 0,
            'procuracoesSuspensas' => 0,
            'procuracoesMantidas' => 0,
            'documentos' => [],
            'emailsNaoEnviados' => [],
            'erros' => [],
            'tentativas' => 1,
            'faseFalha' => '',
            'emailsNaoTentados' => 0,
        ], $arrCampos);
    }

    /**
     * @param string $strCodigo código da situação cadastral
     * @param string|null $strCpfResponsavel CPF do responsável legal na Receita
     * @param string $strDescricao descrição da situação cadastral
     * @return array<string, mixed>
     */
    private static function retornoDaReceita(string $strCodigo, ?string $strCpfResponsavel, string $strDescricao): array
    {
        return [
            'IntegracaoCodigosParaSuspensao' => ['01', '03', '04', '08'],
            'RetornoConsultaReceitaWS' => ['PessoaJuridica' => [
                'cnpj' => self::CNPJ,
                'nomeEmpresarial' => 'EMPRESA & FILHOS LTDA',
                'situacaoCadastral' => ['codigo' => $strCodigo, 'valor' => $strDescricao],
                'responsavel' => ['cpf' => $strCpfResponsavel],
            ]],
            'CodigoSituacaoCadastral' => $strCodigo,
            'DescricaoSituacaoCadastral' => $strDescricao,
            'CpfResponsavelLegal' => $strCpfResponsavel,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function responsavelEProcuracoes(string $strCpfResponsavel): array
    {
        return [
            ['idmdpetvinculorepresent' => 10, 'idmdpetvinculo' => 7, 'tiporepresentante' => 'L', 'cpfprocurador' => $strCpfResponsavel],
            ['idmdpetvinculorepresent' => 11, 'idmdpetvinculo' => 7, 'tiporepresentante' => 'S', 'cpfprocurador' => '11144477735'],
            ['idmdpetvinculorepresent' => 12, 'idmdpetvinculo' => 7, 'tiporepresentante' => 'E', 'cpfprocurador' => '12345678909'],
        ];
    }

    /**
     * A situação cadastral de suspensão suspende o responsável legal e as procurações; fora dela, só o responsável legal
     * cujo CPF difere do responsável na Receita é suspenso, e as procurações continuam ativas. O resultado traz a situação
     * na Receita e o que foi suspenso, e cada CNPJ vai para o fim da fila.
     *
     * @param array{cnpj: string, retorno: array<string, mixed>, vinculos: list<array<string, mixed>>} $preparar
     * @param array{item: array<string, mixed>, suspensoes: list<list<int>>, consultasWs: int, atualizacoesDaData: int} $resultadoEsperado
     */
    #[DataProvider('retornosDaReceita')]
    public function testSituacaoDoCnpjSegueORetornoDaReceita(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->responderVinculosAtivos($preparar['vinculos']);
        $objRN = $this->montarAgendamento([$preparar['retorno']]);

        // Act
        $arrResultado = self::processar($objRN, [$preparar['cnpj']]);

        // Assert
        self::assertSame([$resultadoEsperado['item']], $arrResultado);
        self::assertSame($resultadoEsperado['suspensoes'], $this->arrSuspensoes);
        self::assertSame($resultadoEsperado['consultasWs'], $this->numConsultasWs);
        self::assertSame($resultadoEsperado['atualizacoesDaData'], $this->contarAtualizacoesDaDataDeConsulta());
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function retornosDaReceita(): iterable
    {
        yield 'situação baixada suspende o responsável legal e as procurações' => [
            'preparar' => ['cnpj' => self::CNPJ, 'retorno' => self::retornoDaReceita('08', self::CPF_RESPONSAVEL, 'BAIXADA'), 'vinculos' => self::responsavelEProcuracoes(self::CPF_RESPONSAVEL)],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'suspenso', 'situacaoReceita' => 'BAIXADA (código 08)', 'suspensaoPretendida' => 'suspenso', 'responsaveisSuspensos' => 1, 'procuracoesSuspensas' => 2, 'documentos' => [self::DOCUMENTO]]),
                'suspensoes' => [[10, 11, 12]], 'consultasWs' => 1, 'atualizacoesDaData' => 1,
            ],
        ];
        yield 'código sem zero à esquerda também suspende' => [
            'preparar' => ['cnpj' => self::CNPJ, 'retorno' => self::retornoDaReceita('8', self::CPF_RESPONSAVEL, 'BAIXADA'), 'vinculos' => self::responsavelEProcuracoes(self::CPF_RESPONSAVEL)],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'suspenso', 'situacaoReceita' => 'BAIXADA (código 8)', 'suspensaoPretendida' => 'suspenso', 'responsaveisSuspensos' => 1, 'procuracoesSuspensas' => 2, 'documentos' => [self::DOCUMENTO]]),
                'suspensoes' => [[10, 11, 12]], 'consultasWs' => 1, 'atualizacoesDaData' => 1,
            ],
        ];
        yield 'situação ativa com o mesmo responsável não suspende' => [
            'preparar' => ['cnpj' => self::CNPJ, 'retorno' => self::retornoDaReceita('02', self::CPF_RESPONSAVEL, 'ATIVA'), 'vinculos' => self::responsavelEProcuracoes(self::CPF_RESPONSAVEL)],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'regular', 'situacaoReceita' => 'ATIVA (código 02)']),
                'suspensoes' => [], 'consultasWs' => 1, 'atualizacoesDaData' => 1,
            ],
        ];
        yield 'CPF gravado sem o zero à esquerda é o mesmo responsável' => [
            'preparar' => ['cnpj' => self::CNPJ, 'retorno' => self::retornoDaReceita('02', '01234567890', 'ATIVA'), 'vinculos' => self::responsavelEProcuracoes('1234567890')],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'regular', 'situacaoReceita' => 'ATIVA (código 02)']),
                'suspensoes' => [], 'consultasWs' => 1, 'atualizacoesDaData' => 1,
            ],
        ];
        yield 'responsável divergente suspende só o responsável legal e mantém as procurações' => [
            'preparar' => ['cnpj' => self::CNPJ, 'retorno' => self::retornoDaReceita('02', '11144477735', 'ATIVA'), 'vinculos' => self::responsavelEProcuracoes(self::CPF_RESPONSAVEL)],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'resp_diver_susp', 'situacaoReceita' => 'ATIVA (código 02)', 'suspensaoPretendida' => 'resp_diver_susp', 'responsaveisSuspensos' => 1, 'procuracoesMantidas' => 2, 'documentos' => [self::DOCUMENTO]]),
                'suspensoes' => [[10]], 'consultasWs' => 1, 'atualizacoesDaData' => 1,
            ],
        ];
        yield 'Receita sem CPF do responsável não suspende' => [
            'preparar' => ['cnpj' => self::CNPJ, 'retorno' => self::retornoDaReceita('02', null, 'ATIVA'), 'vinculos' => self::responsavelEProcuracoes(self::CPF_RESPONSAVEL)],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'regular', 'situacaoReceita' => 'ATIVA (código 02)']),
                'suspensoes' => [], 'consultasWs' => 1, 'atualizacoesDaData' => 1,
            ],
        ];
        yield 'Receita sem a descrição da situação mostra só o código' => [
            'preparar' => ['cnpj' => self::CNPJ, 'retorno' => self::retornoDaReceita('02', self::CPF_RESPONSAVEL, ''), 'vinculos' => self::responsavelEProcuracoes(self::CPF_RESPONSAVEL)],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'regular', 'situacaoReceita' => 'código 02']),
                'suspensoes' => [], 'consultasWs' => 1, 'atualizacoesDaData' => 1,
            ],
        ];
        yield 'situação da Receita com quebra de linha e texto longo fica em uma linha, com tamanho limitado' => [
            'preparar' => ['cnpj' => self::CNPJ, 'retorno' => self::retornoDaReceita("02\r\n" . str_repeat('9', 200), self::CPF_RESPONSAVEL, "ATIVA\r\n\x85" . str_repeat('X', 200)), 'vinculos' => self::responsavelEProcuracoes(self::CPF_RESPONSAVEL)],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'regular', 'situacaoReceita' => 'ATIVA ' . str_repeat('X', 94) . ' (código 02 ' . str_repeat('9', 97) . ')']),
                'suspensoes' => [], 'consultasWs' => 1, 'atualizacoesDaData' => 1,
            ],
        ];
        yield 'situação baixada sem vínculo ativo' => [
            'preparar' => ['cnpj' => self::CNPJ, 'retorno' => self::retornoDaReceita('08', self::CPF_RESPONSAVEL, 'BAIXADA'), 'vinculos' => []],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'no_vinc_ativo', 'situacaoReceita' => 'BAIXADA (código 08)']),
                'suspensoes' => [], 'consultasWs' => 1, 'atualizacoesDaData' => 1,
            ],
        ];
        yield 'CNPJ inválido não consulta a Receita e vai para o fim da fila' => [
            'preparar' => ['cnpj' => '11222333000100', 'retorno' => self::retornoDaReceita('08', self::CPF_RESPONSAVEL, 'BAIXADA'), 'vinculos' => self::responsavelEProcuracoes(self::CPF_RESPONSAVEL)],
            'resultadoEsperado' => [
                'item' => self::item(['cnpj' => '11222333000100', 'tentativas' => 0]),
                'suspensoes' => [], 'consultasWs' => 0, 'atualizacoesDaData' => 1,
            ],
        ];
        $arrRetorno = self::retornoDaReceita('08', self::CPF_RESPONSAVEL, 'BAIXADA');
        $arrRetorno['IntegracaoCodigosParaSuspensao'] = null;
        yield 'falha antes da suspensão não abre transação de suspensão' => [
            'preparar' => ['cnpj' => self::CNPJ, 'retorno' => $arrRetorno, 'vinculos' => self::responsavelEProcuracoes(self::CPF_RESPONSAVEL)],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'erro_suspensao', 'situacaoReceita' => 'BAIXADA (código 08)', 'faseFalha' => 'antes_suspensao', 'erros' => ['Falha ao verificar os vínculos e as condições de suspensão.']]),
                'suspensoes' => [], 'consultasWs' => 1, 'atualizacoesDaData' => 1,
            ],
        ];
    }

    /**
     * RF-PET-052: a suspensão leva ao documento a justificativa do motivo, com a situação cadastral devolvida pela Receita
     * na RN-PET-004 e sem dado do responsável informado pela Receita na RN-PET-005.
     *
     * @param array{retorno: array<string, mixed>} $preparar
     * @param array{justificativas: list<string>} $resultadoEsperado
     */
    #[DataProvider('justificativasDosMotivos')]
    public function testSuspensaoLevaAoDocumentoAJustificativaDoMotivo(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->responderVinculosAtivos(self::responsavelEProcuracoes(self::CPF_RESPONSAVEL));
        $objRN = $this->montarAgendamento([$preparar['retorno']]);

        // Act
        self::processar($objRN, [self::CNPJ]);

        // Assert
        self::assertSame($resultadoEsperado['justificativas'], $this->arrJustificativas);
    }

    /** @return iterable<string, array{array{retorno: array<string, mixed>}, array{justificativas: list<string>}}> */
    public static function justificativasDosMotivos(): iterable
    {
        yield 'situação baixada' => [
            ['retorno' => self::retornoDaReceita('08', self::CPF_RESPONSAVEL, 'Baixada')],
            ['justificativas' => ['Suspensão ocorrida automaticamente em razão de a consulta à Receita Federal retornar a situação cadastral da Pessoa Jurídica como Baixada (código 08), diferente de "Ativa".']],
        ];
        yield 'situação sem descrição na Receita' => [
            ['retorno' => self::retornoDaReceita('08', self::CPF_RESPONSAVEL, '')],
            ['justificativas' => ['Suspensão ocorrida automaticamente em razão de a consulta à Receita Federal retornar a situação cadastral da Pessoa Jurídica como código 08, diferente de "Ativa".']],
        ];
        yield 'responsável legal divergente' => [
            ['retorno' => self::retornoDaReceita('02', '11144477735', 'Ativa')],
            ['justificativas' => ['Suspensão ocorrida automaticamente em razão de a consulta à Receita Federal indicar como Responsável Legal da Pessoa Jurídica pessoa diferente do Responsável Legal vinculado.']],
        ];
    }

    /**
     * A falha do WS é gravada como erro_ws e o CNPJ é consultado mais uma vez no fim do lote. Só depois da última tentativa
     * o CNPJ vai para o fim da fila, e o resultado diz quantas tentativas houve.
     *
     * @param array{respostas: list<array<string, mixed>|string|InfraException>} $preparar
     * @param array{item: array<string, mixed>} $resultadoEsperado
     */
    #[DataProvider('falhasDoWs')]
    public function testFalhaDoWsGravaErroERepeteOCnpjNoFimDoLote(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->responderVinculosAtivos(self::responsavelEProcuracoes(self::CPF_RESPONSAVEL));
        $objRN = $this->montarAgendamento($preparar['respostas']);

        // Act
        $arrResultado = self::processar($objRN, [self::CNPJ, self::OUTRO_CNPJ]);

        // Assert
        self::assertSame([$resultadoEsperado['item'], self::item(['cnpj' => self::OUTRO_CNPJ, 'situacao' => 'regular', 'situacaoReceita' => 'ATIVA (código 02)'])], $arrResultado);
        self::assertSame([[self::CNPJ, 0], [self::OUTRO_CNPJ, 0], [self::CNPJ, 1]], $this->arrConsultasPorCnpj);
        self::assertSame(2, $this->contarAtualizacoesDaDataDeConsulta());
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function falhasDoWs(): iterable
    {
        yield 'falha passageira: a segunda tentativa consulta' => [
            'preparar' => ['respostas' => ['Tempo de espera esgotado', self::retornoDaReceita('02', self::CPF_RESPONSAVEL, 'ATIVA'), self::retornoDaReceita('02', self::CPF_RESPONSAVEL, 'ATIVA')]],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'regular', 'situacaoReceita' => 'ATIVA (código 02)', 'tentativas' => 2]),
            ],
        ];
        $objFalhaContato = new MdPetConsultaCnpjException(
            MdPetConsultaCnpjException::CONTATO,
            'Falha ao atualizar o contato da pessoa jurídica.',
            new InfraException("CPF 11144477735\npessoa@example.test")
        );
        yield 'falha no contato fica como erro_ws sem copiar a causa interna' => [
            'preparar' => ['respostas' => [$objFalhaContato, self::retornoDaReceita('02', self::CPF_RESPONSAVEL, 'ATIVA'), $objFalhaContato]],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'erro_ws', 'faseFalha' => 'contato', 'erros' => ['Falha ao atualizar o contato da pessoa jurídica.'], 'tentativas' => 2]),
            ],
        ];
    }

    /**
     * A suspensão de cada CNPJ roda em uma transação. Os e-mails saem só depois do commit; a falha no envio vira aviso e
     * mantém a suspensão. A falha na suspensão desfaz tudo, sem e-mail, e o resultado diz o que se pretendia suspender.
     *
     * @param array{falhaSuspensao: string|null, falhaEmail: string|null, transacaoAnterior?: bool} $preparar
     * @param array{item: array<string, mixed>, eventos: list<string>, cancelamentos: int} $resultadoEsperado
     */
    #[DataProvider('suspensoes')]
    public function testSuspensaoRodaNaTransacaoDoCnpjEOsEmailsSaemDepoisDoCommit(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->responderVinculosAtivos(self::responsavelEProcuracoes(self::CPF_RESPONSAVEL));
        $objRN = $this->montarAgendamento([self::retornoDaReceita('08', self::CPF_RESPONSAVEL, 'BAIXADA')], $preparar['falhaSuspensao'], $preparar['falhaEmail']);
        if ($preparar['transacaoAnterior'] ?? false) {
            $this->objBanco->abrirConexao();
            $this->objBanco->abrirTransacao();
            $objFeeds = $this->createPartialMock(FeedSEIProtocolos::class, ['indexarFeeds']);
            $objFeeds->method('indexarFeeds')->willReturnCallback(function (): void {
                $this->arrEventos[] = 'indexacao';
            });
            self::definirEstatico(FeedSEIProtocolos::class, 'instance', $objFeeds);
        }

        // Act
        $arrResultado = self::processar($objRN, [self::CNPJ]);

        // Assert
        self::assertSame($resultadoEsperado['eventos'], $this->arrEventos);
        self::assertSame([$resultadoEsperado['item']], $arrResultado);
        if ($preparar['transacaoAnterior'] ?? false) {
            self::assertSame(['abrir'], $this->objBanco->arrTransacoes);
        }
        self::assertSame($resultadoEsperado['cancelamentos'], count(array_keys($this->objBanco->arrTransacoes, 'cancelar', true)));
    }

    /** RT-PET-031: uma falha na indexação não apaga o resultado da suspensão já gravada. */
    #[DataProvider('indexacoesComFalha')]
    public function testFalhaNaIndexacaoMantemSuspensaoEDocumentoSemTentarEnviarEmail(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->responderVinculosAtivos(self::responsavelEProcuracoes(self::CPF_RESPONSAVEL));
        $objRN = $this->montarAgendamento([self::retornoDaReceita('08', self::CPF_RESPONSAVEL, 'BAIXADA')]);
        $objFeeds = $this->createPartialMock(FeedSEIProtocolos::class, ['indexarFeeds']);
        $objFeeds->expects($this->once())->method('indexarFeeds')->willReturnCallback(function () use ($preparar): void {
            $this->arrEventos[] = 'indexação ' . $this->descreverTransacao();
            throw new RuntimeException($preparar['falha']);
        });
        self::definirEstatico(FeedSEIProtocolos::class, 'instance', $objFeeds);

        // Act
        $arrResultado = self::processar($objRN, [self::CNPJ]);

        // Assert
        self::assertSame($resultadoEsperado['situacao'], $arrResultado[0]['situacao']);
        self::assertSame([self::DOCUMENTO], $arrResultado[0]['documentos']);
        self::assertSame(1, $arrResultado[0]['responsaveisSuspensos']);
        self::assertSame(2, $arrResultado[0]['procuracoesSuspensas']);
        self::assertSame(1, $arrResultado[0]['emailsNaoTentados']);
        self::assertSame([], $arrResultado[0]['emailsNaoEnviados']);
        self::assertSame($resultadoEsperado['erros'], $arrResultado[0]['erros']);
        self::assertSame($resultadoEsperado['eventos'], $this->arrEventos);
        self::assertSame(['abrir', 'confirmar'], array_slice($this->objBanco->arrTransacoes, 0, 2));
    }

    public static function indexacoesComFalha(): iterable
    {
        yield 'exceção da indexação com dados que não devem aparecer no resumo' => [
            ['falha' => "Contato Pessoa de Teste, CPF 111.444.777-35, pessoa@example.test\n#0 rastreio"],
            [
                'situacao' => 'suspenso',
                'erros' => ['Falha na indexação dos documentos SEI.'],
                'eventos' => ['suspensão dentro da transação', 'indexação depois do commit'],
            ],
        ];
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function suspensoes(): iterable
    {
        yield 'suspensão confirmada: e-mail depois do commit' => [
            'preparar' => ['falhaSuspensao' => null, 'falhaEmail' => null],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'suspenso', 'situacaoReceita' => 'BAIXADA (código 08)', 'suspensaoPretendida' => 'suspenso', 'responsaveisSuspensos' => 1, 'procuracoesSuspensas' => 2, 'documentos' => [self::DOCUMENTO]]),
                'eventos' => ['suspensão dentro da transação', 'e-mail depois do commit'],
                'cancelamentos' => 0,
            ],
        ];
        yield 'falha no envio do e-mail: suspensão mantida, com aviso' => [
            'preparar' => ['falhaSuspensao' => null, 'falhaEmail' => self::FALHA_EMAIL],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'suspenso', 'situacaoReceita' => 'BAIXADA (código 08)', 'suspensaoPretendida' => 'suspenso', 'responsaveisSuspensos' => 1, 'procuracoesSuspensas' => 2, 'documentos' => [self::DOCUMENTO], 'emailsNaoEnviados' => [self::FALHA_EMAIL]]),
                'eventos' => ['suspensão dentro da transação', 'e-mail depois do commit'],
                'cancelamentos' => 0,
            ],
        ];
        yield 'falha na suspensão: rollback e nenhum e-mail' => [
            'preparar' => ['falhaSuspensao' => 'O documento de suspensão do vínculo 7 não foi gerado.', 'falhaEmail' => null],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'erro_suspensao', 'situacaoReceita' => 'BAIXADA (código 08)', 'suspensaoPretendida' => 'suspenso', 'faseFalha' => 'transacao', 'erros' => ['Falha na geração do documento SEI.']]),
                'eventos' => ['suspensão dentro da transação'],
                'cancelamentos' => 1,
            ],
        ];
        yield 'transação anterior impede suspensão, indexação e e-mail' => [
            'preparar' => ['falhaSuspensao' => null, 'falhaEmail' => null, 'transacaoAnterior' => true],
            'resultadoEsperado' => [
                'item' => self::item(['situacao' => 'erro_suspensao', 'situacaoReceita' => 'BAIXADA (código 08)', 'suspensaoPretendida' => 'suspenso', 'faseFalha' => 'antes_suspensao', 'erros' => ['A suspensão não foi iniciada porque já existe uma transação aberta.']]),
                'eventos' => [],
                'cancelamentos' => 0,
            ],
        ];
    }

    /**
     * A fila pega os vínculos PJ com representante ativo, pela consulta mais antiga, e consulta cada CNPJ uma vez, sem CNPJ
     * vazio.
     *
     * @param array{linhas: list<array<string, mixed>>} $preparar
     * @param array{fila: list<string>, valores: list<mixed>} $resultadoEsperado
     */
    #[DataProvider('filas')]
    public function testFilaPegaVinculosComRepresentanteAtivoPelaConsultaMaisAntiga(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responderAntes('/FROM\s+md_pet_vinculo\b/', $preparar['linhas']);
        $objRN = new MdPetAgendamentoAutomaticoRN();

        // Act
        $arrFila = (new ReflectionMethod(MdPetAgendamentoAutomaticoRN::class, 'recuperarFilaConsultaCnpj'))->invoke($objRN, 1000);

        // Assert
        $arrConsulta = end($this->objBanco->arrConsultas);
        self::assertSame($resultadoEsperado['fila'], $arrFila);
        self::assertStringStartsWith('SELECT DISTINCT ', $arrConsulta['sql']);
        self::assertMatchesRegularExpression('/ORDER BY md_pet_vinculo\.dth_ultima_consulta_rfb ASC$/', $arrConsulta['sql']);
        self::assertSame($resultadoEsperado['valores'], self::listarValoresLigados($arrConsulta));
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function filas(): iterable
    {
        yield 'CNPJ repetido entra uma vez, e CNPJ vazio fica fora' => [
            'preparar' => ['linhas' => [
                ['idmdpetvinculo' => 1, 'cnpj' => '33444555000166'],
                ['idmdpetvinculo' => 2, 'cnpj' => '33444555000166'],
                ['idmdpetvinculo' => 3, 'cnpj' => ''],
                ['idmdpetvinculo' => 4, 'cnpj' => null],
                ['idmdpetvinculo' => 5, 'cnpj' => '00111222000191'],
            ]],
            'resultadoEsperado' => ['fila' => ['33444555000166', '00111222000191'], 'valores' => ['A', 'J']],
        ];
    }

    /**
     * RF-PET-053 e RT-PET-032: o resumo sempre vai ao log e só segue ao administrador se alguma suspensão falhar.
     * Os identificadores de usuários externos ficam só no log.
     *
     * @param array{resultado: list<array<string, mixed>>, tipo?: string, limite?: int, usuarios?: list<array{idusuario: int, cpfcontato: string}>} $preparar
     * @param array{notificarAdministrador: bool, resumo: string, sufixosExclusivosLog?: list<string>} $resultadoEsperado
     */
    #[DataProvider('resumos')]
    public function testResumoVaiAoLogESoNotificaAdministradorSeASuspensaoFalhar(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->responderParametrosDeEmail();
        $this->objBanco->responder('/FROM\s+usuario\b[^;]*\ba\.cpf\s+IN\s*\(/is', $preparar['usuarios'] ?? []);
        $arrEmails = [];
        $objMail = $this->getMockBuilder(MailSEI::class)->disableOriginalConstructor()->onlyMethods(['limpar', 'adicionar', 'enviar'])->getMock();
        $objMail->method('adicionar')->willReturnCallback(static function (EmailDTO $objEmailDTO) use (&$arrEmails): void {
            $arrEmails[] = $objEmailDTO;
        });
        $numEmailsEsperados = $resultadoEsperado['notificarAdministrador'] ? 1 : 0;
        $objMail->expects($this->exactly($numEmailsEsperados))->method('enviar');
        self::definirEstatico(MailSEI::class, 'instance', $objMail);
        $objRN = new MdPetAgendamentoAutomaticoRN();
        $strTipo = $preparar['tipo'] ?? 'CNPJ';
        $strMetodo = $strTipo === 'CPF' ? 'registrarResultadoConsultaCpf' : 'registrarResultadoConsultaCnpj';

        // Act
        (new ReflectionMethod(MdPetAgendamentoAutomaticoRN::class, $strMetodo))->invoke($objRN, $preparar['resultado'], InfraUtil::verificarTempoProcessamento(), $preparar['limite'] ?? 50);

        // Assert
        $arrComando = self::lerComando($this->objBanco->arrComandos[0]);
        self::assertSame('infra_log', $arrComando['tabela']);
        $strLog = $arrComando['colunas']['texto_log'];
        self::assertCount($numEmailsEsperados, $arrEmails);
        if ($resultadoEsperado['notificarAdministrador']) {
            self::assertSame('SEI - Resultado da consulta de ' . $strTipo . ' na Receita Federal', $arrEmails[0]->getStrAssunto());
            self::assertSame('sei@orgao.gov.br', $arrEmails[0]->getStrPara());
            $strResumoEmail = str_replace($resultadoEsperado['sufixosExclusivosLog'] ?? [], '', $strLog);
            self::assertSame("Prezado(a) Administrador(a),\n\n" . $strResumoEmail . "\n\nAtenciosamente,\nSEI - Sistema Eletrônico de Informações", $arrEmails[0]->getStrMensagem());
        }
        self::assertSame($resultadoEsperado['resumo'], self::normalizarTempo($strLog));
    }

    private static function normalizarTempo(string $strResumo): string
    {
        return preg_replace('/TEMPO TOTAL DE EXECUÇÃO: \d+\.\d{3} s/', 'TEMPO TOTAL DE EXECUÇÃO: <tempo> s', $strResumo);
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function resumos(): iterable
    {
        $strSeparador = str_repeat('-', 78);
        yield 'lote misto detalha só suspensões e falhas' => [
            'preparar' => ['resultado' => [
                self::item(['situacao' => 'suspenso', 'situacaoReceita' => 'BAIXADA (código 08)', 'suspensaoPretendida' => 'suspenso', 'responsaveisSuspensos' => 1, 'procuracoesSuspensas' => 2, 'documentos' => [self::DOCUMENTO]]),
                self::item(['cnpj' => '33444555000181', 'situacao' => 'resp_diver_susp', 'situacaoReceita' => 'ATIVA (código 02)', 'suspensaoPretendida' => 'resp_diver_susp', 'responsaveisSuspensos' => 1, 'procuracoesMantidas' => 1, 'documentos' => ['0001235'], 'emailsNaoEnviados' => [self::FALHA_EMAIL]]),
                self::item(['cnpj' => '00111222000181', 'situacao' => 'erro_ws', 'faseFalha' => 'receita', 'erros' => ['A Receita Federal não retornou os dados da empresa.'], 'tentativas' => 2]),
                self::item(['cnpj' => '93379030000131', 'situacao' => 'erro_suspensao', 'situacaoReceita' => 'ATIVA (código 02)', 'suspensaoPretendida' => 'resp_diver_susp', 'faseFalha' => 'transacao', 'erros' => ['Falha na geração do documento SEI.']]),
                self::item(['cnpj' => '12345678000195', 'situacao' => 'regular', 'situacaoReceita' => 'ATIVA (código 02)', 'tentativas' => 2]),
                self::item(['cnpj' => '55666777000181', 'situacao' => 'no_vinc_ativo', 'situacaoReceita' => 'INAPTA (código 04)']),
                self::item(['cnpj' => '44555666000181', 'situacao' => 'regular', 'erros' => ['Falha ao gravar a data da última consulta.']]),
                self::item(['cnpj' => '12ABC34501DE35', 'situacao' => 'suspenso', 'situacaoReceita' => 'BAIXADA (código 08)', 'suspensaoPretendida' => 'suspenso', 'procuracoesSuspensas' => 1, 'documentos' => ['0001236'], 'emailsNaoTentados' => 1, 'erros' => ['Falha na indexação dos documentos SEI.']]),
                self::item(['cnpj' => '66777888000181', 'situacao' => 'erro_ws', 'faseFalha' => 'contato', 'erros' => ['Falha ao atualizar o contato da pessoa jurídica.'], 'tentativas' => 2]),
                self::item(['cnpj' => '11222333000100', 'tentativas' => 0]),
            ]],
            'resultadoEsperado' => [
                'notificarAdministrador' => true,
                'resumo' => "$strSeparador\n"
                    . "00001 - SUSPENSÃO AUTOMÁTICA POR CONSULTA DE CNPJ À RECEITA FEDERAL\n"
                    . "00002 - RESUMO DA EXECUÇÃO\n"
                    . "00003 - CNPJs processados: 9 de 50; sem alteração: 3\n"
                    . "00004 - Suspensos: 2 responsáveis legais e 3 procurações; 1 procuração mantida\n"
                    . "00005 - Documentos SEI gerados: 3; envios de e-mail com falha: 1; envios não tentados: 1\n"
                    . "00006 - Falhas de consulta: 1 sem retorno válido da Receita; 1 na atualização do contato\n"
                    . "00007 - Outras falhas: 1 na suspensão (desfazimento não confirmado); 1 no registro da consulta; 1 CNPJ inválido\n"
                    . "00008 - $strSeparador\n"
                    . "00009 - DETALHAMENTO: SUSPENSÕES E FALHAS\n"
                    . "00010 - CNPJ 11.222.333/0001-81 - Suspensão realizada\n"
                    . "00011 -   RFB 08 (BAIXADA): 1 responsável legal e 2 procurações suspensos; SEI 0001234\n"
                    . "00012 - $strSeparador\n"
                    . "00013 - CNPJ 33.444.555/0001-81 - Suspensão realizada com ressalva\n"
                    . "00014 -   RFB 02 (ATIVA): 1 responsável legal divergente suspenso; 1 procuração mantida\n"
                    . "00015 -   SEI 0001235; e-mail não enviado: Falha na conexão com o servidor de e-mails\n"
                    . "00016 - $strSeparador\n"
                    . "00017 - CNPJ 00.111.222/0001-81 - Consulta pendente\n"
                    . "00018 -   A Receita Federal não retornou os dados da empresa (2 tentativas)\n"
                    . "00019 - $strSeparador\n"
                    . "00020 - CNPJ 93.379.030/0001-31 - Falha na suspensão\n"
                    . "00021 -   RFB 02 (ATIVA): tentativa por divergência do responsável legal\n"
                    . "00022 -   Falha na geração do documento SEI; desfazimento não confirmado\n"
                    . "00023 - $strSeparador\n"
                    . "00024 - CNPJ 44.555.666/0001-81 - Falha no registro da consulta\n"
                    . "00025 -   Falha ao gravar a data da última consulta\n"
                    . "00026 - $strSeparador\n"
                    . "00027 - CNPJ 12.ABC.345/01DE-35 - Suspensão realizada com ressalva\n"
                    . "00028 -   RFB 08 (BAIXADA): 1 procuração suspensa; SEI 0001236\n"
                    . "00029 -   Falha na indexação dos documentos SEI; envio de 1 e-mail não tentado\n"
                    . "00030 - $strSeparador\n"
                    . "00031 - CNPJ 66.777.888/0001-81 - Falha local na consulta\n"
                    . "00032 -   Falha ao atualizar o contato da pessoa jurídica (2 tentativas)\n"
                    . "00033 - $strSeparador\n"
                    . "00034 - CNPJ 11222333000100 - Inválido; consulta não realizada\n"
                    . "00035 - $strSeparador\n"
                    . "00036 - TEMPO TOTAL DE EXECUÇÃO: <tempo> s\n"
                    . "00037 - FIM",
            ],
        ];
        yield 'lote sem suspensão ou falha não lista CNPJs' => [
            'preparar' => ['resultado' => [
                self::item(['situacao' => 'regular']),
                self::item(['cnpj' => '55666777000181', 'situacao' => 'no_vinc_ativo', 'situacaoReceita' => 'INAPTA (código 04)']),
            ]],
            'resultadoEsperado' => [
                'notificarAdministrador' => false,
                'resumo' => "$strSeparador\n"
                    . "00001 - SUSPENSÃO AUTOMÁTICA POR CONSULTA DE CNPJ À RECEITA FEDERAL\n"
                    . "00002 - RESUMO DA EXECUÇÃO\n"
                    . "00003 - CNPJs processados: 2 de 50; sem alteração: 2\n"
                    . "00004 - Suspensos: 0 responsáveis legais e 0 procurações; 0 procurações mantidas\n"
                    . "00005 - Documentos SEI gerados: 0; envios de e-mail com falha: 0\n"
                    . "00006 - $strSeparador\n"
                    . "00007 - DETALHAMENTO: SUSPENSÕES E FALHAS\n"
                    . "00008 - Nenhuma suspensão ou falha.\n"
                    . "00009 - $strSeparador\n"
                    . "00010 - TEMPO TOTAL DE EXECUÇÃO: <tempo> s\n"
                    . "00011 - FIM",
            ],
        ];
        yield 'CNPJ inválido fica no log sem expor o conteúdo malformado' => [
            'preparar' => ['resultado' => [self::item(['cnpj' => "111.444.777-35\nTeste", 'tentativas' => 0])]],
            'resultadoEsperado' => [
                'notificarAdministrador' => false,
                'resumo' => "$strSeparador\n"
                    . "00001 - SUSPENSÃO AUTOMÁTICA POR CONSULTA DE CNPJ À RECEITA FEDERAL\n"
                    . "00002 - RESUMO DA EXECUÇÃO\n"
                    . "00003 - CNPJs processados: 0 de 50; sem alteração: 0\n"
                    . "00004 - Suspensos: 0 responsáveis legais e 0 procurações; 0 procurações mantidas\n"
                    . "00005 - Documentos SEI gerados: 0; envios de e-mail com falha: 0\n"
                    . "00006 - Outras falhas: 1 CNPJ inválido\n"
                    . "00007 - $strSeparador\n"
                    . "00008 - DETALHAMENTO: SUSPENSÕES E FALHAS\n"
                    . "00009 - CNPJ não identificado - Inválido; consulta não realizada\n"
                    . "00010 - $strSeparador\n"
                    . "00011 - TEMPO TOTAL DE EXECUÇÃO: <tempo> s\n"
                    . "00012 - FIM",
            ],
        ];
        $arrCpfRegular = self::item(['cpf' => self::CPF_RESPONSAVEL, 'situacao' => 'regular', 'situacaoReceita' => '00', 'idsUsuariosExternosDesativados' => []]);
        yield 'CPF com 18 processados sem alteração tem o mesmo formato do CNPJ' => [
            'preparar' => ['tipo' => 'CPF', 'limite' => 20, 'resultado' => array_fill(0, 18, $arrCpfRegular)],
            'resultadoEsperado' => [
                'notificarAdministrador' => false,
                'resumo' => <<<LOG
                    $strSeparador
                    00001 - SUSPENSÃO AUTOMÁTICA POR CONSULTA DE CPF À RECEITA FEDERAL
                    00002 - RESUMO DA EXECUÇÃO
                    00003 - CPFs processados: 18 de 20; sem alteração: 18
                    00004 - Suspensos: 0 autorrepresentações, 0 responsáveis legais e 0 procurações; 0 usuários externos desativados
                    00005 - Documentos SEI gerados: 0; envios de e-mail com falha: 0
                    00006 - $strSeparador
                    00007 - DETALHAMENTO: SUSPENSÕES E FALHAS
                    00008 - Nenhuma suspensão ou falha.
                    00009 - $strSeparador
                    00010 - TEMPO TOTAL DE EXECUÇÃO: <tempo> s
                    00011 - FIM
                    LOG,
            ],
        ];
        yield 'CPF com 18 processados e uma suspensão identifica o usuário externo no log' => [
            'preparar' => ['tipo' => 'CPF', 'limite' => 20, 'resultado' => [
                $arrCpfRegular,
                self::item(['situacao' => 'suspenso', 'situacaoReceita' => '02 (Inativa)',
                    'responsaveisSuspensos' => 1, 'idsUsuariosExternosDesativados' => [54321], 'documentos' => [self::DOCUMENTO]]),
                ...array_fill(0, 16, $arrCpfRegular),
            ]],
            'resultadoEsperado' => [
                'notificarAdministrador' => false,
                'resumo' => <<<LOG
                    $strSeparador
                    00001 - SUSPENSÃO AUTOMÁTICA POR CONSULTA DE CPF À RECEITA FEDERAL
                    00002 - RESUMO DA EXECUÇÃO
                    00003 - CPFs processados: 18 de 20; sem alteração: 17
                    00004 - Suspensos: 0 autorrepresentações, 1 responsável legal e 0 procurações; 1 usuário externo desativado
                    00005 - Documentos SEI gerados: 1; envios de e-mail com falha: 0
                    00006 - $strSeparador
                    00007 - DETALHAMENTO: SUSPENSÕES E FALHAS
                    00008 - Item 2 - Suspensão realizada; ID do usuário externo: 54321
                    00009 - RFB 02 (Inativa); Documentos SEI: 0001234
                    00010 - $strSeparador
                    00011 - TEMPO TOTAL DE EXECUÇÃO: <tempo> s
                    00012 - FIM
                    LOG,
            ],
        ];
        yield 'CPF detalha suspensões e falhas sem incluir os IDs dos usuários no e-mail' => [
            'preparar' => ['tipo' => 'CPF', 'limite' => 20, 'usuarios' => [['idusuario' => 67984, 'cpfcontato' => '15350946056']], 'resultado' => [
                $arrCpfRegular,
                self::item(['cpf' => '11144477735', 'situacao' => 'suspenso', 'situacaoReceita' => '02 (Inativa)',
                    'autorrepresentacoesSuspensas' => 1, 'responsaveisSuspensos' => 1, 'procuracoesSuspensas' => 1, 'idsUsuariosExternosDesativados' => [54321, 54322],
                    'documentos' => [self::DOCUMENTO], 'emailsNaoEnviados' => [self::FALHA_EMAIL]]),
                self::item(['cpf' => '71490768076', 'situacao' => 'erro_ws', 'idsUsuariosExternosDesativados' => [], 'tentativas' => 2, 'erros' => ['Falha ao consultar o CPF.']]),
                self::item(['cpf' => '15350946056', 'situacao' => 'erro_suspensao', 'idsUsuariosExternosDesativados' => [], 'situacaoReceita' => '03', 'erros' => ['Falha na geração do documento SEI.']]),
                self::item(['cpf' => "CPF inválido\nTeste", 'situacao' => 'cpf_invalido', 'tentativas' => 0, 'idsUsuariosExternosDesativados' => []]),
            ]],
            'resultadoEsperado' => [
                'notificarAdministrador' => true,
                'sufixosExclusivosLog' => ['; IDs dos usuários externos: 54321, 54322', '; ID do usuário externo: 67984'],
                'resumo' => <<<LOG
                    $strSeparador
                    00001 - SUSPENSÃO AUTOMÁTICA POR CONSULTA DE CPF À RECEITA FEDERAL
                    00002 - RESUMO DA EXECUÇÃO
                    00003 - CPFs processados: 4 de 20; sem alteração: 1
                    00004 - Suspensos: 1 autorrepresentação, 1 responsável legal e 1 procuração; 2 usuários externos desativados
                    00005 - Documentos SEI gerados: 1; envios de e-mail com falha: 1
                    00006 - Falhas de consulta: 1
                    00007 - Outras falhas: 1 na suspensão; 1 CPF inválido
                    00008 - $strSeparador
                    00009 - DETALHAMENTO: SUSPENSÕES E FALHAS
                    00010 - Item 2 - Suspensão realizada com ressalva; IDs dos usuários externos: 54321, 54322
                    00011 - RFB 02 (Inativa); Documentos SEI: 0001234
                    00012 -   E-mail não enviado: Falha na conexão com o servidor de e-mails.
                    00013 - $strSeparador
                    00014 - Item 3 - Falha de consulta
                    00015 -   Tentativas: 2
                    00016 -   Falha ao consultar o CPF.
                    00017 - $strSeparador
                    00018 - Item 4 - Falha na suspensão; ID do usuário externo: 67984
                    00019 -   Tentativas: 1; RFB 03
                    00020 -   Falha na geração do documento SEI.
                    00021 - $strSeparador
                    00022 - Item 5 - CPF inválido; consulta não realizada
                    00023 - $strSeparador
                    00024 - TEMPO TOTAL DE EXECUÇÃO: <tempo> s
                    00025 - FIM
                    LOG,
            ],
        ];
    }

    /**
     * RF-PET-053: sem falha de suspensão, o resumo vai só ao log.
     *
     * @param array{resultado: list<array<string, mixed>>} $preparar
     * @param array{tabelas: list<string>} $resultadoEsperado
     */
    #[DataProvider('execucoesSemFalhaDeSuspensao')]
    public function testExecucaoSemFalhaDeSuspensaoNaoEnviaEmailAoAdministrador(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->responderParametrosDeEmail();
        $objMail = $this->getMockBuilder(MailSEI::class)->disableOriginalConstructor()->onlyMethods(['limpar', 'adicionar', 'enviar'])->getMock();
        $objMail->expects($this->never())->method('adicionar');
        $objMail->expects($this->never())->method('enviar');
        self::definirEstatico(MailSEI::class, 'instance', $objMail);
        $objRN = new MdPetAgendamentoAutomaticoRN();

        // Act
        (new ReflectionMethod(MdPetAgendamentoAutomaticoRN::class, 'registrarResultadoConsultaCnpj'))->invoke($objRN, $preparar['resultado'], InfraUtil::verificarTempoProcessamento(), 1000);

        // Assert
        self::assertSame($resultadoEsperado['tabelas'], $this->listarTabelasEscritas());
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function execucoesSemFalhaDeSuspensao(): iterable
    {
        yield 'fila vazia' => ['preparar' => ['resultado' => []], 'resultadoEsperado' => ['tabelas' => ['infra_log']]];
        yield 'falha apenas na consulta à Receita' => [
            'preparar' => ['resultado' => [self::item(['situacao' => 'erro_ws', 'faseFalha' => 'receita', 'tentativas' => 2])]],
            'resultadoEsperado' => ['tabelas' => ['infra_log']],
        ];
        yield 'suspensões confirmadas, mesmo com ressalvas' => [
            'preparar' => ['resultado' => [
                self::item(['situacao' => 'suspenso', 'suspensaoPretendida' => 'suspenso', 'responsaveisSuspensos' => 1, 'documentos' => [self::DOCUMENTO]]),
                self::item(['cnpj' => self::OUTRO_CNPJ, 'situacao' => 'resp_diver_susp', 'suspensaoPretendida' => 'resp_diver_susp', 'responsaveisSuspensos' => 1, 'documentos' => ['0001235'], 'emailsNaoEnviados' => [self::FALHA_EMAIL]]),
            ]],
            'resultadoEsperado' => ['tabelas' => ['infra_log']],
        ];
    }

    /**
     * Tabelas que receberam escrita, sem repetição, na ordem.
     *
     * @return list<string>
     */
    #[DataProvider('lotesCpf')]
    public function testAgendamentoCpfIsolaFalhasEEnviaResumoSomentePorFalhaDeSuspensao(array $arrRespostas, array $arrEsperado): void
    {
        $this->responderParametrosDeEmail();
        $this->objBanco->responder('/FROM\s+contato\b/', [['idcontato' => 101, 'cpf' => self::CPF_RESPONSAVEL]]);
        $this->objBanco->responderAntes('/FROM\s+md_pet_vinculo\b/', [['idmdpetvinculo' => 7, 'idcontato' => 101, 'idprotocolo' => 12345]]);
        $this->responderVinculosAtivos([
            ['idmdpetvinculorepresent' => 11, 'idmdpetvinculo' => 7, 'tiporepresentante' => 'U'],
            ['idmdpetvinculorepresent' => 12, 'idmdpetvinculo' => 7, 'tiporepresentante' => 'S'],
        ]);
        $objRN = $this->getMockBuilder(MdPetAgendamentoAutomaticoRN::class)
            ->onlyMethods(['consultarReceitaCpf', 'suspenderVinculosCpfControlado', 'listarVinculosOutorgadoPJAtivos'])
            ->getMock();
        $objRN->method('listarVinculosOutorgadoPJAtivos')->willReturn([]);
        $arrConsultas = [];
        $objRN->method('consultarReceitaCpf')->willReturnCallback(function (MdPetIntegracaoRN $objIntegracao, string $cpf) use (&$arrRespostas, &$arrConsultas): array {
            $arrConsultas[] = [$cpf, $this->contarAtualizacoesDaDataDeConsulta()];
            $varRetorno = array_shift($arrRespostas);
            if ($varRetorno === null) {
                throw new InfraException('Falha simulada na consulta');
            }
            return [
                'suspender' => $varRetorno === '3',
                'CodigoSituacaoCadastral' => $varRetorno,
                'DescricaoSituacaoCadastral' => $varRetorno === '3' ? "  Cancelada\r\npor óbito " : null,
            ];
        });
        $objRN->method('suspenderVinculosCpfControlado')->willReturnCallback(function (array $arrParametros) use ($arrEsperado): array {
            $this->arrEventos[] = 'suspensão ' . $this->descreverTransacao();
            if ($arrEsperado['emailAdministrador']) {
                throw new InfraException('Falha ao suspender 52998224725; contato@example.test');
            }
            return [
                ['documentoSuspensao' => self::DOCUMENTO, 'procuracoes' => $arrParametros['representantes'], 'emails' => []],
                ['autorrepresentante' => $arrParametros['autorrepresentantes'][0], 'emails' => [function () use ($arrEsperado): void {
                    $this->arrEventos[] = 'e-mail ' . $this->descreverTransacao();
                    if ($arrEsperado['falhaNotificacao']) {
                        throw new InfraException(self::FALHA_EMAIL);
                    }
                }]],
            ];
        });
        $arrEmails = [];
        $objMail = $this->createMock(MailSEI::class);
        $objMail->method('adicionar')->willReturnCallback(static function (EmailDTO $objEmail) use (&$arrEmails): void {
            $arrEmails[] = $objEmail;
        });
        $objMail->expects($this->exactly((int) $arrEsperado['emailAdministrador']))->method('enviar');
        self::definirEstatico(MailSEI::class, 'instance', $objMail);
        $arrFila = [self::CPF_RESPONSAVEL, '11144477735'];

        $arrResultado = (new ReflectionMethod(MdPetAgendamentoAutomaticoRN::class, 'consultarAtualizarVinculoPF'))->invoke($objRN, $arrFila);
        (new ReflectionMethod(MdPetAgendamentoAutomaticoRN::class, 'registrarResultadoConsultaCpf'))->invoke($objRN, $arrResultado, InfraUtil::verificarTempoProcessamento(), 20);

        self::assertSame($arrEsperado['situacoes'], array_column($arrResultado, 'situacao'));
        self::assertSame([2, 1], array_column($arrResultado, 'tentativas'));
        self::assertSame([[self::CPF_RESPONSAVEL, 0], ['11144477735', 0], [self::CPF_RESPONSAVEL, 1]], $arrConsultas);
        self::assertSame(2, $this->contarAtualizacoesDaDataDeConsulta());
        self::assertSame($arrEsperado['eventos'], $this->arrEventos);
        self::assertSame($arrEsperado['autorrepresentacoes'], $arrResultado[0]['autorrepresentacoesSuspensas']);
        self::assertSame($arrEsperado['falhaNotificacao'] ? [self::FALHA_EMAIL] : [], $arrResultado[0]['emailsNaoEnviados']);
        self::assertSame($arrEsperado['emailAdministrador'], in_array('cancelar', $this->objBanco->arrTransacoes, true));
        $arrLogs = array_values(array_filter(array_map(self::lerComando(...), $this->objBanco->arrComandos), static fn(array $arrComando): bool => $arrComando['tabela'] === 'infra_log'));
        self::assertCount(1, $arrLogs);
        $strLog = $arrLogs[0]['colunas']['texto_log'];
        self::assertStringContainsString('CPFs processados: 2 de 20; sem alteração: 1', $strLog);
        if ($arrEsperado['situacoes'][0] !== 'erro_ws') {
            self::assertStringContainsString('RFB 03 (Cancelada por óbito)', $strLog);
        }
        self::assertStringNotContainsString(self::CPF_RESPONSAVEL, $strLog);
        self::assertStringNotContainsString('contato@example.test', $strLog);
        self::assertCount((int) $arrEsperado['emailAdministrador'], $arrEmails);
        if ($arrEmails !== []) {
            self::assertSame('SEI - Resultado da consulta de CPF na Receita Federal', $arrEmails[0]->getStrAssunto());
            self::assertStringContainsString($strLog, $arrEmails[0]->getStrMensagem());
        }
    }

    public static function lotesCpf(): iterable
    {
        yield 'falha de consulta depois da segunda tentativa não avisa' => [[null, '0', null], [
            'situacoes' => ['erro_ws', 'regular'], 'eventos' => [],
            'emailAdministrador' => false, 'falhaNotificacao' => false, 'autorrepresentacoes' => 0,
        ]];
        yield 'falha ao gravar a suspensão cancela e avisa uma vez' => [[null, '0', '3'], [
            'situacoes' => ['erro_suspensao', 'regular'], 'eventos' => ['suspensão dentro da transação'],
            'emailAdministrador' => true, 'falhaNotificacao' => false, 'autorrepresentacoes' => 0,
        ]];
        yield 'suspensão confirmada e falha no e-mail não avisa o administrador' => [[null, '0', '3'], [
            'situacoes' => ['suspenso', 'regular'], 'eventos' => ['suspensão dentro da transação', 'e-mail depois do commit'],
            'emailAdministrador' => false, 'falhaNotificacao' => true, 'autorrepresentacoes' => 1,
        ]];
    }

    private function listarTabelasEscritas(): array
    {
        return array_values(array_unique(array_map(
            static fn(string $strSql): string => preg_match('/^(?:INSERT INTO|UPDATE|DELETE FROM) (\S+)/', $strSql, $arrPartes) ? $arrPartes[1] : $strSql,
            $this->listarComandos()
        )));
    }
}
