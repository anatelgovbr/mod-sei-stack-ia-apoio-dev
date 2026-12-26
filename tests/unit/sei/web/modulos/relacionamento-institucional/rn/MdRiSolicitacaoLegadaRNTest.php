<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O modulo nao esta na ConfiguracaoSEI dos testes: o diretorio entra no autoload da InfraPHP so aqui.
infraAdicionarPath('/opt/sei/web/modulos/relacionamento-institucional');

/**
 * Limpeza das Solicitacoes antigas antes da exclusao de Demanda e de Controle sobre a Demanda (ADR-RI-005).
 *
 * As tabelas de Solicitacao mantem as FKs ate a 3.2.0: respostas e unidades saem antes da Solicitacao.
 * O banco e um test double: o teste programa as linhas antigas e confere os DELETE enviados ao banco.
 */
#[CoversClass(MdRiSolicitacaoLegadaRN::class)]
final class MdRiSolicitacaoLegadaRNTest extends BaseTest
{
    /**
     * @param array{solicitacoes: list<int>, respostas: list<int>, unidades: list<int>} $preparar
     * @param list<array{tabela: string, filtro: array<string, int>}> $arrComandosEsperados
     */
    #[DataProvider('solicitacoesDoCadastro')]
    public function testExcluirPorCadastroApagaRespostasUnidadesESolicitacoesNessaOrdem(array $preparar, array $arrComandosEsperados): void
    {
        // Arrange
        $this->programarSolicitacoes($preparar);

        // Act
        (new MdRiSolicitacaoLegadaRN())->excluirPorCadastro(63);

        // Assert
        self::assertSame(
            ['filtro_da_busca' => [63], 'comandos' => $arrComandosEsperados],
            ['filtro_da_busca' => array_map('intval', self::listarValoresLigados($this->objBanco->arrConsultas[0])), 'comandos' => self::lerComandosExecutados($this->objBanco->arrComandos)]
        );
    }

    /** @return iterable<string, array{0: array<string, list<int>>, 1: list<array<string, mixed>>}> */
    public static function solicitacoesDoCadastro(): iterable
    {
        yield 'cadastro com duas solicitacoes, uma resposta e duas unidades' => [
            ['solicitacoes' => [41, 42], 'respostas' => [7], 'unidades' => [3, 4]],
            [
                ['tabela' => 'md_ri_resposta_reiteracao', 'filtro' => ['id_md_ri_resposta_reiteracao' => 7]],
                ['tabela' => 'md_ri_rel_reit_unid', 'filtro' => ['id_md_ri_rel_reit_unid' => 3]],
                ['tabela' => 'md_ri_rel_reit_unid', 'filtro' => ['id_md_ri_rel_reit_unid' => 4]],
                ['tabela' => 'md_ri_rel_reit_doc', 'filtro' => ['id_md_ri_rel_reit_doc' => 41]],
                ['tabela' => 'md_ri_rel_reit_doc', 'filtro' => ['id_md_ri_rel_reit_doc' => 42]],
            ],
        ];
        yield 'cadastro sem solicitacao nao apaga nada' => [
            ['solicitacoes' => [], 'respostas' => [7], 'unidades' => [3]],
            [],
        ];
    }

    /**
     * @param list<int> $arrIdControle
     * @param array{consultas: int, valores: list<int>, comandos: list<string>} $resultadoEsperado
     */
    #[DataProvider('controlesExcluidos')]
    public function testExcluirPorControleApagaAsSolicitacoesDosControles(array $arrIdControle, array $resultadoEsperado): void
    {
        // Arrange
        $this->programarSolicitacoes(['solicitacoes' => [41], 'respostas' => [], 'unidades' => []]);

        // Act
        (new MdRiSolicitacaoLegadaRN())->excluirPorControle($arrIdControle);

        // Assert
        self::assertSame($resultadoEsperado, [
            'consultas' => count($this->objBanco->arrConsultas),
            'valores' => array_map('intval', array_merge([], ...array_map([self::class, 'listarValoresLigados'], array_slice($this->objBanco->arrConsultas, 0, 1)))),
            'comandos' => array_column(self::lerComandosExecutados($this->objBanco->arrComandos), 'tabela'),
        ]);
    }

    /** @return iterable<string, array{0: list<int>, 1: array<string, mixed>}> */
    public static function controlesExcluidos(): iterable
    {
        yield 'dois controles buscam as solicitacoes pelos dois' => [
            [5, 6],
            ['consultas' => 3, 'valores' => [5, 6], 'comandos' => ['md_ri_rel_reit_doc']],
        ];
        yield 'nenhum controle nao consulta o banco' => [
            [],
            ['consultas' => 0, 'valores' => [], 'comandos' => []],
        ];
    }

    #[DataProvider('falhasDoBanco')]
    public function testFalhaDoBancoInterrompeALimpezaSemApagarNada(Throwable $objFalha): void
    {
        // Arrange
        $this->objBanco->falharCom($objFalha);

        // Act
        $objErro = null;
        try {
            (new MdRiSolicitacaoLegadaRN())->excluirPorCadastro(63);
        } catch (Throwable $e) {
            $objErro = $e;
        }

        // Assert
        self::assertSame(['erro' => $objFalha, 'comandos' => []], ['erro' => $objErro?->getPrevious(), 'comandos' => $this->listarComandos()]);
    }

    /** @return iterable<string, array{0: Throwable}> */
    public static function falhasDoBanco(): iterable
    {
        yield 'consulta das solicitacoes falha' => [new Exception('conexao perdida')];
    }

    /**
     * @param array{solicitacoes: list<int>, respostas: list<int>, unidades: list<int>} $preparar
     */
    private function programarSolicitacoes(array $preparar): void
    {
        $this->objBanco->responder('/FROM md_ri_rel_reit_doc\b/', array_map(static fn(int $numId) => ['idmdrirelreitdoc' => $numId], $preparar['solicitacoes']));
        $this->objBanco->responder('/FROM md_ri_resposta_reiteracao\b/', array_map(static fn(int $numId) => ['idmdrirespostareiteracao' => $numId], $preparar['respostas']));
        $this->objBanco->responder('/FROM md_ri_rel_reit_unid\b/', array_map(static fn(int $numId) => ['idmdrirelreitunid' => $numId], $preparar['unidades']));
    }

    /**
     * Tabela e filtro de cada DELETE, na ordem.
     *
     * @param list<array{sql: string, bind: mixed}> $arrComandos
     * @return list<array{tabela: string, filtro: array<string, mixed>}>
     */
    private static function lerComandosExecutados(array $arrComandos): array
    {
        $arrResultado = [];
        foreach ($arrComandos as $arrComando) {
            $arrLido = self::lerComando($arrComando);
            $arrResultado[] = ['tabela' => $arrLido['tabela'], 'filtro' => array_map('intval', $arrLido['filtro'])];
        }
        return $arrResultado;
    }
}
