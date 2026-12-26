<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O modulo nao esta na ConfiguracaoSEI dos testes: o diretorio entra no autoload da InfraPHP so aqui.
infraAdicionarPath('/opt/sei/web/modulos/relacionamento-institucional');

/**
 * A tela de Referencias grava cada Referencia na hora, pelo modal: incluir, alterar e excluir.
 *
 * O banco e a sessao sao test doubles: o teste programa o Cadastro, o Tipo de Controle de Demandas e as Referencias
 * gravadas, e confere os INSERT e DELETE enviados a md_ri_rel_cad_tp_ctrl.
 */
#[CoversClass(MdRiRelCadastroTipoControleRN::class)]
final class MdRiRelCadastroTipoControleRNTest extends BaseTest
{
    private const ID_CADASTRO = 64;

    /**
     * @param array{operacao: string, nova: array{0: int, 1: string}, anterior: array{0: int, 1: string}|null} $entrada
     * @param array{gravadas: list<array{0: int, 1: string}>, anterior_existe: bool, ocultar_referencias: string, cadastro_existe: bool} $preparar
     * @param array{comandos: list<array{0: string, 1: int, 2: string}>, erro: string} $resultadoEsperado
     */
    #[DataProvider('gravacoesDeReferencia')]
    public function testGravacaoDaReferenciaPeloModal(array $entrada, array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->prepararBanco($preparar);

        // Act
        $strErro = $this->gravar($entrada);

        // Assert
        self::assertSame($resultadoEsperado['erro'], $strErro);
        self::assertSame($resultadoEsperado['comandos'], self::listarComandosReferencia($this->objBanco->arrComandos));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>}> */
    public static function gravacoesDeReferencia(): iterable
    {
        $arrPadrao = ['gravadas' => [[5, '9876']], 'anterior_existe' => true, 'ocultar_referencias' => 'N', 'cadastro_existe' => true];

        yield 'inclusao de referencia nova sem espacos nas pontas' => [
            ['operacao' => 'incluir', 'nova' => [2, ' OF-123 '], 'anterior' => null],
            $arrPadrao,
            ['comandos' => [['INSERT', 2, 'OF-123']], 'erro' => ''],
        ];
        yield 'alteracao do numero troca a referencia' => [
            ['operacao' => 'alterar', 'nova' => [2, 'OF-124'], 'anterior' => [2, 'OF-123']],
            ['gravadas' => [[2, 'OF-123']]] + $arrPadrao,
            ['comandos' => [['DELETE', 2, 'OF-123'], ['INSERT', 2, 'OF-124']], 'erro' => ''],
        ];
        yield 'alteracao so de maiusculas nao conta como duplicidade' => [
            ['operacao' => 'alterar', 'nova' => [2, 'OF-123'], 'anterior' => [2, 'of-123']],
            ['gravadas' => [[2, 'of-123']]] + $arrPadrao,
            ['comandos' => [['DELETE', 2, 'of-123'], ['INSERT', 2, 'OF-123']], 'erro' => ''],
        ];
        yield 'alteracao sem mudanca nao grava' => [
            ['operacao' => 'alterar', 'nova' => [2, 'OF-123'], 'anterior' => [2, 'OF-123']],
            ['gravadas' => [[2, 'OF-123']]] + $arrPadrao,
            ['comandos' => [], 'erro' => ''],
        ];
        yield 'exclusao de referencia' => [
            ['operacao' => 'excluir', 'nova' => [5, '9876'], 'anterior' => null],
            $arrPadrao,
            ['comandos' => [['DELETE', 5, '9876']], 'erro' => ''],
        ];
        yield 'inclusao sem numero' => [
            ['operacao' => 'incluir', 'nova' => [2, '   '], 'anterior' => null],
            $arrPadrao,
            ['comandos' => [], 'erro' => 'Numero nao informado.'],
        ];
        yield 'inclusao com numero acima de 50 caracteres' => [
            ['operacao' => 'incluir', 'nova' => [2, str_repeat('9', 51)], 'anterior' => null],
            $arrPadrao,
            ['comandos' => [], 'erro' => 'Numero possui tamanho superior a 50 caracteres.'],
        ];
        yield 'inclusao sem tipo de referencia' => [
            ['operacao' => 'incluir', 'nova' => [0, 'OF-123'], 'anterior' => null],
            $arrPadrao,
            ['comandos' => [], 'erro' => 'Tipo de Referencia nao informado.'],
        ];
        yield 'inclusao duplicada sem diferenciar maiusculas' => [
            ['operacao' => 'incluir', 'nova' => [2, 'OF-123'], 'anterior' => null],
            ['gravadas' => [[2, 'of-123']]] + $arrPadrao,
            ['comandos' => [], 'erro' => 'Ja existe Referencia com o mesmo Numero e Tipo de Referencia.'],
        ];
        yield 'alteracao para numero de outra referencia' => [
            ['operacao' => 'alterar', 'nova' => [2, 'OF-200'], 'anterior' => [2, 'OF-123']],
            ['gravadas' => [[2, 'OF-123'], [2, 'OF-200']]] + $arrPadrao,
            ['comandos' => [], 'erro' => 'Ja existe Referencia com o mesmo Numero e Tipo de Referencia.'],
        ];
        yield 'inclusao com referencias ocultas no tipo de controle' => [
            ['operacao' => 'incluir', 'nova' => [2, 'OF-123'], 'anterior' => null],
            ['ocultar_referencias' => 'S'] + $arrPadrao,
            ['comandos' => [], 'erro' => 'A tela de Referencias esta oculta para o Tipo de Controle de Demandas deste cadastro.'],
        ];
        yield 'inclusao em cadastro inexistente' => [
            ['operacao' => 'incluir', 'nova' => [2, 'OF-123'], 'anterior' => null],
            ['cadastro_existe' => false] + $arrPadrao,
            ['comandos' => [], 'erro' => 'Cadastro do Controle de Demandas nao encontrado.'],
        ];
        yield 'alteracao de referencia ja removida' => [
            ['operacao' => 'alterar', 'nova' => [2, 'OF-124'], 'anterior' => [2, 'OF-123']],
            ['anterior_existe' => false] + $arrPadrao,
            ['comandos' => [], 'erro' => 'Referencia nao encontrada. Atualize a tela e tente novamente.'],
        ];
        yield 'exclusao de referencia ja removida' => [
            ['operacao' => 'excluir', 'nova' => [5, '9876'], 'anterior' => null],
            ['anterior_existe' => false] + $arrPadrao,
            ['comandos' => [], 'erro' => 'Referencia nao encontrada. Atualize a tela e tente novamente.'],
        ];
    }

    /**
     * @param array{operacao: string, nova: array{0: int, 1: string}, anterior: array{0: int, 1: string}|null} $entrada
     */
    #[DataProvider('gravacoesSemPermissao')]
    public function testGravacaoSemPermissaoNaoGravaAReferencia(array $entrada): void
    {
        // Arrange
        $this->prepararBanco(['gravadas' => [], 'anterior_existe' => true, 'ocultar_referencias' => 'N', 'cadastro_existe' => true]);
        $this->objSessao->negarPermissao('md_ri_cadastro_alterar');

        // Act
        $strErro = $this->gravar($entrada);

        // Assert
        self::assertStringContainsString('Acesso negado a este recurso (md_ri_cadastro_alterar)', $strErro);
        self::assertSame([], self::listarComandosReferencia($this->objBanco->arrComandos));
        self::assertSame(['abrir', 'cancelar'], $this->objBanco->arrTransacoes);
    }

    /** @return iterable<string, array{0: array<string, mixed>}> */
    public static function gravacoesSemPermissao(): iterable
    {
        yield 'inclusao' => [['operacao' => 'incluir', 'nova' => [2, 'OF-123'], 'anterior' => null]];
        yield 'alteracao' => [['operacao' => 'alterar', 'nova' => [2, 'OF-124'], 'anterior' => [2, 'OF-123']]];
        yield 'exclusao' => [['operacao' => 'excluir', 'nova' => [2, 'OF-123'], 'anterior' => null]];
    }

    /**
     * @param array{gravadas: list<array{0: int, 1: string}>, anterior_existe: bool, ocultar_referencias: string, cadastro_existe: bool} $preparar
     */
    private function prepararBanco(array $preparar): void
    {
        $this->objBanco->responder('/FROM md_ri_cadastro\b/', $preparar['cadastro_existe'] ? [['idmdricadastro' => self::ID_CADASTRO, 'idtipocontroledemanda' => 3]] : []);
        $this->objBanco->responder('/FROM md_ri_tp_ctrl_demanda\b/', [['ocultarreferencias' => $preparar['ocultar_referencias']]]);
        $this->objBanco->responder('/COUNT.* FROM md_ri_rel_cad_tp_ctrl\b/', [['total' => $preparar['anterior_existe'] ? 1 : 0]]);
        $this->objBanco->responder('/FROM md_ri_rel_cad_tp_ctrl\b/', array_map(static fn(array $arrReferencia) => self::montarLinha(MdRiRelCadastroTipoControleDTO::class, [
            'IdMdRiCadastro' => self::ID_CADASTRO,
            'IdTipoControleRelacionamentoInstitucional' => $arrReferencia[0],
            'Numero' => $arrReferencia[1],
        ]), $preparar['gravadas']));
    }

    /**
     * Chama a operacao do RN e devolve a mensagem de erro, ou texto vazio quando grava.
     *
     * @param array{operacao: string, nova: array{0: int, 1: string}, anterior: array{0: int, 1: string}|null} $entrada
     */
    private function gravar(array $entrada): string
    {
        $objRN = new MdRiRelCadastroTipoControleRN();
        $objNovaDTO = self::criarReferencia($entrada['nova']);

        try {
            match ($entrada['operacao']) {
                'incluir' => $objRN->incluirReferencia($objNovaDTO),
                'alterar' => $objRN->alterarReferencia(['anterior' => self::criarReferencia($entrada['anterior']), 'nova' => $objNovaDTO]),
                'excluir' => $objRN->excluirReferencia($objNovaDTO),
            };
        } catch (InfraException $e) {
            $arrMensagens = array_map(static fn($objValidacao) => $objValidacao->getStrDescricao(), $e->getArrObjInfraValidacao() ?? []);
            return $arrMensagens === [] ? $e->getStrDescricao() : implode("\n", $arrMensagens);
        }

        return '';
    }

    /** @param array{0: int, 1: string} $arrReferencia */
    private static function criarReferencia(array $arrReferencia): MdRiRelCadastroTipoControleDTO
    {
        $objDTO = new MdRiRelCadastroTipoControleDTO();
        $objDTO->setNumIdMdRiCadastro(self::ID_CADASTRO);
        $objDTO->setNumIdTipoControleRelacionamentoInstitucional($arrReferencia[0]);
        $objDTO->setStrNumero($arrReferencia[1]);

        return $objDTO;
    }

    /**
     * INSERT e DELETE de md_ri_rel_cad_tp_ctrl, na ordem: operacao, id do Tipo de Referencia e Numero.
     *
     * @param list<array{sql: string, bind: mixed}> $arrComandos
     * @return list<array{0: string, 1: int, 2: string}>
     */
    private static function listarComandosReferencia(array $arrComandos): array
    {
        $arrLidos = [];
        foreach ($arrComandos as $arrComando) {
            $arrLido = self::lerComando($arrComando);
            if ($arrLido['tabela'] !== 'md_ri_rel_cad_tp_ctrl') {
                continue;
            }
            $bolInsert = stripos(trim($arrComando['sql']), 'INSERT') === 0;
            $arrValores = $bolInsert ? $arrLido['colunas'] : $arrLido['filtro'];
            $arrLidos[] = [$bolInsert ? 'INSERT' : 'DELETE', (int)$arrValores['id_md_ri_tipo_controle'], (string)$arrValores['numero']];
        }

        return $arrLidos;
    }
}
