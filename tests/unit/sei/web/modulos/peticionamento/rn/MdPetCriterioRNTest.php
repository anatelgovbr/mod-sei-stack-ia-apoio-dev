<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetCriterioDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetCriterioBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetCriterioRN.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetParametroRN.php';

/**
 * Critérios para Intercorrente: troca do critério padrão em uma só transação e recusa do tipo de processo que já tem
 * critério. O banco e a sessão são test doubles, e o teste confere as recusas, os comandos e as transações.
 */
#[CoversClass(MdPetCriterioRN::class)]
final class MdPetCriterioRNTest extends BaseTest
{
    private const CONSULTA_CRITERIO_PADRAO = '/FROM\s+md_pet_criterio\s+WHERE\s+md_pet_criterio\.sin_criterio_padrao/';
    private const CONSULTA_CRITERIO_DO_TIPO = '/FROM\s+md_pet_criterio\s+WHERE\s+md_pet_criterio\.id_tipo_procedimento/';
    private const CONSULTA_OUTRO_CRITERIO_DO_TIPO = '/FROM\s+md_pet_criterio\s+WHERE\s+md_pet_criterio\.id_tipo_procedimento.*id_md_pet_criterio\s*<>/s';
    private const TIPO_COM_CRITERIO = 'Tipo de Processo já possui Critério Intercorrente associado.';
    private const TIPO_SEM_ASSUNTO = 'Por favor informe um tipo de processo que na parametrização do SEI tenha indicação de pelo menos uma sugestão de assunto.';

    /**
     * RF-PET-030.
     *
     * @param array<string, mixed> $preparar
     * @param array{erro: string|null, validacoes: list<string>, comandos: list<string>, transacoes: list<string>} $resultadoEsperado
     */
    #[DataProvider('trocasDoCriterioPadrao')]
    public function testCadastrarPadraoTrocaOCriterioEmUmaSoTransacao(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->programarBanco($preparar);
        $this->programarPermissaoNegada($preparar['permissao_negada']);
        $objMdPetCriterioDTO = self::montarCriterio(null);

        // Act
        $arrRecusa = self::executarCapturandoRecusa(fn() => (new MdPetCriterioRN())->cadastrarPadrao($objMdPetCriterioDTO));

        // Assert
        self::assertSame($resultadoEsperado['erro'], $arrRecusa['erro']);
        self::assertSame($resultadoEsperado['validacoes'], $arrRecusa['validacoes']);
        self::assertSame($resultadoEsperado['comandos'], $this->resumirComandos());
        self::assertSame($resultadoEsperado['transacoes'], $this->objBanco->arrTransacoes);
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function trocasDoCriterioPadrao(): iterable
    {
        yield 'sem critério padrão atual grava o novo' => [
            'preparar' => [
                'criterio_padrao_atual' => [],
                'criterio_do_tipo' => [],
                'assuntos_do_tipo' => [['idassunto' => 1]],
                'permissao_negada' => null,
            ],
            'resultadoEsperado' => [
                'erro' => null,
                'validacoes' => [],
                'comandos' => ['INSERT md_pet_criterio sin_criterio_padrao=S'],
                'transacoes' => ['abrir', 'confirmar'],
            ],
        ];
        yield 'com critério padrão atual troca pelo novo' => [
            'preparar' => [
                'criterio_padrao_atual' => [['idcriteriointercorrentepeticionamento' => 1, 'sincriteriopadrao' => 'S']],
                'criterio_do_tipo' => [],
                'assuntos_do_tipo' => [['idassunto' => 1]],
                'permissao_negada' => null,
            ],
            'resultadoEsperado' => [
                'erro' => null,
                'validacoes' => [],
                'comandos' => ['DELETE md_pet_criterio', 'INSERT md_pet_criterio sin_criterio_padrao=S'],
                'transacoes' => ['abrir', 'confirmar'],
            ],
        ];
        yield 'novo critério recusado desfaz a exclusão do atual' => [
            'preparar' => [
                'criterio_padrao_atual' => [['idcriteriointercorrentepeticionamento' => 1, 'sincriteriopadrao' => 'S']],
                'criterio_do_tipo' => [],
                'assuntos_do_tipo' => [],
                'permissao_negada' => null,
            ],
            'resultadoEsperado' => [
                'erro' => null,
                'validacoes' => [self::TIPO_SEM_ASSUNTO],
                'comandos' => ['DELETE md_pet_criterio'],
                'transacoes' => ['abrir', 'cancelar'],
            ],
        ];
        yield 'permissão negada não exclui o critério atual' => [
            'preparar' => [
                'criterio_padrao_atual' => [['idcriteriointercorrentepeticionamento' => 1, 'sincriteriopadrao' => 'S']],
                'criterio_do_tipo' => [],
                'assuntos_do_tipo' => [['idassunto' => 1]],
                'permissao_negada' => 'md_pet_intercorrente_criterio_cadastrar',
            ],
            'resultadoEsperado' => [
                'erro' => 'Acesso negado a este recurso (md_pet_intercorrente_criterio_cadastrar)',
                'validacoes' => [],
                'comandos' => [],
                'transacoes' => ['abrir', 'cancelar'],
            ],
        ];
    }

    /**
     * RF-PET-029.
     *
     * @param array<string, mixed> $preparar
     * @param array{validacoes: list<string>, comandos: list<string>} $resultadoEsperado
     */
    #[DataProvider('cadastrosDeCriterio')]
    public function testCadastrarGravaCriterioProprioSoNoTipoSemCriterio(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->programarBanco($preparar);
        $objMdPetCriterioDTO = self::montarCriterio($preparar['id_criterio']);

        // Act
        $arrRecusa = self::executarCapturandoRecusa(fn() => (new MdPetCriterioRN())->cadastrar($objMdPetCriterioDTO));

        // Assert
        self::assertSame($resultadoEsperado['validacoes'], $arrRecusa['validacoes']);
        self::assertSame($resultadoEsperado['comandos'], $this->resumirComandos());
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function cadastrosDeCriterio(): iterable
    {
        yield 'tipo sem critério grava critério próprio' => [
            'preparar' => [
                'id_criterio' => '',
                'criterio_padrao_atual' => [],
                'criterio_do_tipo' => [],
                'assuntos_do_tipo' => [['idassunto' => 1]],
            ],
            'resultadoEsperado' => [
                'validacoes' => [],
                'comandos' => ['INSERT md_pet_criterio sin_criterio_padrao=N'],
            ],
        ];
        yield 'tipo com critério é recusado sem gravar' => [
            'preparar' => [
                'id_criterio' => '',
                'criterio_padrao_atual' => [],
                'criterio_do_tipo' => [['idcriteriointercorrentepeticionamento' => 7, 'sincriteriopadrao' => 'N']],
                'assuntos_do_tipo' => [['idassunto' => 1]],
            ],
            'resultadoEsperado' => [
                'validacoes' => [self::TIPO_COM_CRITERIO],
                'comandos' => [],
            ],
        ];
        yield 'tipo sem sugestão de assunto é recusado sem gravar' => [
            'preparar' => [
                'id_criterio' => '',
                'criterio_padrao_atual' => [],
                'criterio_do_tipo' => [],
                'assuntos_do_tipo' => [],
            ],
            'resultadoEsperado' => [
                'validacoes' => [self::TIPO_SEM_ASSUNTO],
                'comandos' => [],
            ],
        ];
    }

    /**
     * RF-PET-029.
     *
     * @param array<string, mixed> $preparar
     * @param array{validacoes: list<string>, comandos: list<string>, transacoes: list<string>} $resultadoEsperado
     */
    #[DataProvider('alteracoesDeCriterio')]
    public function testAlterarRecusaTipoQueJaTemOutroCriterio(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->programarBanco($preparar);
        $this->objBanco->responder(self::CONSULTA_OUTRO_CRITERIO_DO_TIPO, $preparar['outro_criterio_do_tipo']);
        $objMdPetCriterioDTO = self::montarCriterio(5);
        $objMdPetCriterioDTO->setStrSinCriterioPadrao('N');

        // Act
        $arrRecusa = self::executarCapturandoRecusa(fn() => (new MdPetCriterioRN())->alterar($objMdPetCriterioDTO));

        // Assert
        self::assertSame($resultadoEsperado['validacoes'], $arrRecusa['validacoes']);
        self::assertSame($resultadoEsperado['comandos'], $this->resumirComandos());
        self::assertSame($resultadoEsperado['transacoes'], $this->objBanco->arrTransacoes);
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function alteracoesDeCriterio(): iterable
    {
        yield 'nenhum outro critério tem o tipo' => [
            'preparar' => [
                'criterio_padrao_atual' => [],
                'criterio_do_tipo' => [],
                'outro_criterio_do_tipo' => [],
                'assuntos_do_tipo' => [['idassunto' => 1]],
            ],
            'resultadoEsperado' => [
                'validacoes' => [],
                'comandos' => ['UPDATE md_pet_criterio sin_criterio_padrao=N'],
                'transacoes' => ['abrir', 'confirmar'],
            ],
        ];
        yield 'outro critério tem o tipo' => [
            'preparar' => [
                'criterio_padrao_atual' => [],
                'criterio_do_tipo' => [],
                'outro_criterio_do_tipo' => [['idcriteriointercorrentepeticionamento' => 7, 'sincriteriopadrao' => 'N']],
                'assuntos_do_tipo' => [['idassunto' => 1]],
            ],
            'resultadoEsperado' => [
                'validacoes' => [self::TIPO_COM_CRITERIO],
                'comandos' => [],
                'transacoes' => ['abrir', 'cancelar'],
            ],
        ];
    }

    /**
     * A auditoria grava o DTO no momento da validação, então o registro só mostra se o critério é o padrão quando o
     * valor já está no DTO nesse momento.
     *
     * @param array<string, mixed> $preparar
     * @param array{auditorias: list<array{string, string}>} $resultadoEsperado
     */
    #[DataProvider('auditoriasDoCadastro')]
    public function testCadastroAuditaSeOCriterioEPadrao(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->programarBanco($preparar);
        $objMdPetCriterioDTO = self::montarCriterio(null);

        // Act
        (new MdPetCriterioRN())->{$preparar['operacao']}($objMdPetCriterioDTO);

        // Assert
        self::assertSame($resultadoEsperado['auditorias'], $this->resumirAuditoriasDeCadastro());
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function auditoriasDoCadastro(): iterable
    {
        yield 'critério padrão' => [
            'preparar' => [
                'operacao' => 'cadastrarPadrao',
                'criterio_padrao_atual' => [],
                'criterio_do_tipo' => [],
                'assuntos_do_tipo' => [['idassunto' => 1]],
            ],
            'resultadoEsperado' => ['auditorias' => [['MdPetCriterioRN::cadastrarPadraoControlado', 'S']]],
        ];
        yield 'critério próprio' => [
            'preparar' => [
                'operacao' => 'cadastrar',
                'criterio_padrao_atual' => [],
                'criterio_do_tipo' => [],
                'assuntos_do_tipo' => [['idassunto' => 1]],
            ],
            'resultadoEsperado' => ['auditorias' => [['MdPetCriterioRN::cadastrarControlado', 'N']]],
        ];
    }

    /**
     * A InfraException troca a própria mensagem pela da InfraException que recebe, então o texto de cada operação só
     * aparece quando a causa é outra exceção. Por isso a falha vem da sessão, dentro do try da operação. Em listar e
     * contar, a única causa possível é o erro do banco, que a InfraBD já entrega como InfraException.
     *
     * @param array{operacao: string, recebe_lista: bool} $preparar
     * @param array{erro: string} $resultadoEsperado
     */
    #[DataProvider('falhasDentroDaOperacao')]
    public function testFalhaDentroDaOperacaoInformaOQueNaoFoiFeito(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objSessaoQueFalha = $this->createStub(SessaoSEIFake::class);
        $objSessaoQueFalha->method('validarAuditarPermissao')->willThrowException(new Exception('Falha na sessão'));
        self::definirEstatico(SessaoSEI::class, 'instance', $objSessaoQueFalha);
        $objMdPetCriterioDTO = self::montarCriterio(5);
        $varParametro = $preparar['recebe_lista'] ? [$objMdPetCriterioDTO] : $objMdPetCriterioDTO;

        // Act
        $arrRecusa = self::executarCapturandoRecusa(fn() => (new MdPetCriterioRN())->{$preparar['operacao']}($varParametro));

        // Assert
        self::assertSame($resultadoEsperado['erro'], $arrRecusa['erro']);
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, string>}> */
    public static function falhasDentroDaOperacao(): iterable
    {
        yield 'consultar' => [
            'preparar' => ['operacao' => 'consultar', 'recebe_lista' => false],
            'resultadoEsperado' => ['erro' => 'Erro ao consultar o critério para Intercorrente'],
        ];
        yield 'cadastrar' => [
            'preparar' => ['operacao' => 'cadastrar', 'recebe_lista' => false],
            'resultadoEsperado' => ['erro' => 'Erro ao cadastrar o critério para Intercorrente'],
        ];
        yield 'cadastrar o critério padrão' => [
            'preparar' => ['operacao' => 'cadastrarPadrao', 'recebe_lista' => false],
            'resultadoEsperado' => ['erro' => 'Erro ao cadastrar o critério padrão para Intercorrente'],
        ];
        yield 'alterar' => [
            'preparar' => ['operacao' => 'alterar', 'recebe_lista' => false],
            'resultadoEsperado' => ['erro' => 'Erro ao alterar o critério para Intercorrente'],
        ];
        yield 'desativar' => [
            'preparar' => ['operacao' => 'desativar', 'recebe_lista' => true],
            'resultadoEsperado' => ['erro' => 'Erro ao desativar o critério para Intercorrente'],
        ];
        yield 'reativar' => [
            'preparar' => ['operacao' => 'reativar', 'recebe_lista' => true],
            'resultadoEsperado' => ['erro' => 'Erro ao reativar o critério para Intercorrente'],
        ];
        yield 'excluir' => [
            'preparar' => ['operacao' => 'excluir', 'recebe_lista' => true],
            'resultadoEsperado' => ['erro' => 'Erro ao excluir o critério para Intercorrente'],
        ];
    }

    /**
     * Respostas do banco para o caso. A consulta do outro critério do tipo tem regra própria no teste de alteração.
     *
     * @param array<string, mixed> $preparar
     * @return void
     */
    private function programarBanco(array $preparar): void
    {
        $this->objBanco->responder('/FROM\s+infra_parametro\b/', [['nome' => 'SEI_HABILITAR_HIPOTESE_LEGAL', 'valor' => '0']]);
        $this->objBanco->responder('/FROM\s+rel_tipo_procedimento_assunto\b/', $preparar['assuntos_do_tipo']);
        $this->objBanco->responder(self::CONSULTA_CRITERIO_PADRAO, $preparar['criterio_padrao_atual']);

        if (!isset($preparar['outro_criterio_do_tipo'])) {
            $this->objBanco->responder(self::CONSULTA_CRITERIO_DO_TIPO, $preparar['criterio_do_tipo']);
        }
    }

    /**
     * Nega o recurso na sessão, quando o caso informa um.
     *
     * @param string|null $strRecurso
     * @return void
     */
    private function programarPermissaoNegada(?string $strRecurso): void
    {
        if ($strRecurso === null) {
            return;
        }

        $this->objSessao->negarPermissao($strRecurso);
    }

    /**
     * Critério do tipo de processo 10, como as telas da administração montam.
     *
     * @param int|string|null $idCriterio
     * @return MdPetCriterioDTO
     */
    private static function montarCriterio($idCriterio): MdPetCriterioDTO
    {
        $objMdPetCriterioDTO = new MdPetCriterioDTO();
        $objMdPetCriterioDTO->setNumIdCriterioIntercorrentePeticionamento($idCriterio);
        $objMdPetCriterioDTO->setNumIdTipoProcedimento(10);
        $objMdPetCriterioDTO->setStrStaNivelAcesso('1');
        $objMdPetCriterioDTO->setStrStaTipoNivelAcesso(null);
        $objMdPetCriterioDTO->setNumIdHipoteseLegal(null);
        $objMdPetCriterioDTO->setStrSinIntercorrenteSigiloso('S');
        $objMdPetCriterioDTO->setStrSinAtivo('S');

        return $objMdPetCriterioDTO;
    }

    /**
     * Executa a operação e devolve a recusa: mensagem do erro e validações, que ficam vazias quando nada é recusado.
     *
     * @param callable $fnOperacao
     * @return array{erro: string|null, validacoes: list<string>}
     */
    private static function executarCapturandoRecusa(callable $fnOperacao): array
    {
        try {
            $fnOperacao();
            return ['erro' => null, 'validacoes' => []];
        } catch (InfraException $objInfraExceptionRecusada) {
            return ['erro' => $objInfraExceptionRecusada->getStrDescricao(), 'validacoes' => self::listarValidacoes($objInfraExceptionRecusada)];
        }
    }

    /**
     * Operação e valor de sin_criterio_padrao de cada auditoria do recurso de cadastro.
     *
     * @return list<array{string, string}>
     */
    private function resumirAuditoriasDeCadastro(): array
    {
        $arrAuditorias = array_filter($this->objSessao->arrAuditorias, static fn(array $arrAuditoria): bool => $arrAuditoria['recurso'] === 'md_pet_intercorrente_criterio_cadastrar');

        return array_values(array_map(static fn(array $arrAuditoria): array => [$arrAuditoria['operacao'], $arrAuditoria['parametro']->getStrSinCriterioPadrao()], $arrAuditorias));
    }

    /**
     * Comandos de gravação na ordem, com a tabela e, quando há, o valor gravado em sin_criterio_padrao.
     *
     * @return list<string>
     */
    private function resumirComandos(): array
    {
        return array_map(static function (array $arrRegistro): string {
            $arrComando = self::lerComando($arrRegistro);
            $strResumo = strtok(trim($arrRegistro['sql']), ' ') . ' ' . $arrComando['tabela'];

            if (!isset($arrComando['colunas']['sin_criterio_padrao'])) {
                return $strResumo;
            }

            return $strResumo . ' sin_criterio_padrao=' . $arrComando['colunas']['sin_criterio_padrao'];
        }, $this->objBanco->arrComandos);
    }
}
