<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O modulo nao esta na ConfiguracaoSEI dos testes: o diretorio entra no autoload da InfraPHP so aqui.
infraAdicionarPath('/opt/sei/web/modulos/relacionamento-institucional');

/**
 * Selecao automatica da Situacao na resposta de merito (md_ri_ctrl_dem_situacao.sin_resposta_automatica).
 *
 * So vale para Situacao ativa que conclui o fluxo e para uma Situacao por Tipo de Controle de Demanda.
 * Situacao que deixa de concluir o fluxo ou que e desativada perde a marcacao.
 * O banco e a sessao sao test doubles: o teste programa as consultas e confere as validacoes e os comandos gravados.
 */
#[CoversClass(MdRiCtrlDemSituacaoRN::class)]
final class MdRiCtrlDemSituacaoRNTest extends BaseTest
{
    /**
     * @param array{acao: string, conclui_fluxo: string, marcada: list<array<string, mixed>>, ativo: string} $preparar
     * @param list<string> $arrMensagensEsperadas
     */
    #[DataProvider('marcacoesRecusadas')]
    public function testSalvarRecusaSelecaoAutomaticaInvalida(array $preparar, array $arrMensagensEsperadas): void
    {
        // Arrange
        $this->objBanco->responder('/COUNT.* FROM md_ri_ctrl_dem_situacao\b/', [['total' => 0]]);
        $this->objBanco->responder('/FROM md_ri_ctrl_dem_situacao\b.*WHERE.*\bsin_resposta_automatica\b/s', $preparar['marcada']);
        $this->objBanco->responder('/FROM md_ri_ctrl_dem_situacao\b/', [['sinativo' => $preparar['ativo']]]);
        $objDTO = self::criarSituacao($preparar['acao'] === 'alterar' ? 7 : null, $preparar['conclui_fluxo'], 'S');

        // Act
        $objExcecao = self::capturarInfraException(static fn() => $preparar['acao'] === 'alterar'
            ? MdRiCtrlDemSituacaoRN::getInstance()->alterar($objDTO)
            : MdRiCtrlDemSituacaoRN::getInstance()->cadastrar($objDTO));

        // Assert
        self::assertSame($arrMensagensEsperadas, self::listarValidacoes($objExcecao));
        self::assertSame([], $this->objBanco->arrComandos);
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: list<string>}> */
    public static function marcacoesRecusadas(): iterable
    {
        $arrBase = ['acao' => 'cadastrar', 'conclui_fluxo' => 'S', 'marcada' => [], 'ativo' => 'S'];

        yield 'situacao que nao conclui o fluxo' => [
            ['conclui_fluxo' => 'N'] + $arrBase,
            ['Somente situação que conclui o fluxo pode ser selecionada automaticamente na resposta de mérito'],
        ];
        yield 'outra situacao do mesmo tipo ja marcada' => [
            ['marcada' => [['nome' => 'Concluída']]] + $arrBase,
            ['A situação "Concluída" já está selecionada automaticamente na resposta de mérito deste Tipo de Controle de Demanda'],
        ];
        yield 'situacao desativada na alteracao' => [
            ['acao' => 'alterar', 'ativo' => 'N'] + $arrBase,
            ['Situação desativada não pode ser selecionada automaticamente na resposta de mérito'],
        ];
    }

    /**
     * @param array{acao: string, conclui_fluxo: string, automatica: string} $preparar
     */
    #[DataProvider('marcacoesGravadas')]
    public function testSalvarGravaASelecaoAutomatica(array $preparar, string $strValorEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/COUNT.* FROM md_ri_ctrl_dem_situacao\b/', [['total' => 0]]);
        $this->objBanco->responder('/FROM md_ri_ctrl_dem_situacao\b.*WHERE.*\bsin_resposta_automatica\b/s', []);
        $this->objBanco->responder('/FROM md_ri_ctrl_dem_situacao\b/', [['sinativo' => 'S']]);
        $objDTO = self::criarSituacao($preparar['acao'] === 'cadastrar' ? null : 7, $preparar['conclui_fluxo'], $preparar['automatica']);

        // Act
        match ($preparar['acao']) {
            'cadastrar' => MdRiCtrlDemSituacaoRN::getInstance()->cadastrar($objDTO),
            'alterar' => MdRiCtrlDemSituacaoRN::getInstance()->alterar($objDTO),
            'desativar' => MdRiCtrlDemSituacaoRN::getInstance()->desativar([self::criarSituacaoDaLista(7)]),
        };

        // Assert
        self::assertSame($strValorEsperado, self::lerPrimeiroValorGravado($this->objBanco->arrComandos, 'sin_resposta_automatica'));
    }

    /** @return iterable<string, array{0: array<string, string>, 1: string}> */
    public static function marcacoesGravadas(): iterable
    {
        yield 'cadastro de situacao que conclui o fluxo marcada' => [['acao' => 'cadastrar', 'conclui_fluxo' => 'S', 'automatica' => 'S'], 'S'];
        yield 'alteracao que tira o conclui fluxo desmarca' => [['acao' => 'alterar', 'conclui_fluxo' => 'N', 'automatica' => 'S'], 'N'];
        yield 'desativacao desmarca' => [['acao' => 'desativar', 'conclui_fluxo' => 'S', 'automatica' => 'S'], 'N'];
    }

    private static function criarSituacao(?int $numIdSituacao, string $strConcluiFluxo, string $strAutomatica): MdRiCtrlDemSituacaoDTO
    {
        $objDTO = new MdRiCtrlDemSituacaoDTO();
        if ($numIdSituacao !== null) {
            $objDTO->setNumIdMdRiCtrlDemSituacao($numIdSituacao);
        }
        $objDTO->setNumIdTipoControleDemanda(3);
        $objDTO->setStrNome('Concluída na resposta');
        $objDTO->setStrDescricao(null);
        $objDTO->setStrSinConcluiFluxo($strConcluiFluxo);
        $objDTO->setStrSinRespostaAutomatica($strAutomatica);
        return $objDTO;
    }

    /** Situacao selecionada na lista, como a pagina monta para desativar. */
    private static function criarSituacaoDaLista(int $numIdSituacao): MdRiCtrlDemSituacaoDTO
    {
        $objDTO = new MdRiCtrlDemSituacaoDTO();
        $objDTO->retTodos();
        $objDTO->setNumIdMdRiCtrlDemSituacao($numIdSituacao);
        return $objDTO;
    }

    /**
     * Valor ligado a coluna no primeiro INSERT ou UPDATE de md_ri_ctrl_dem_situacao que grava essa coluna.
     *
     * @param list<array{sql: string, bind: mixed}> $arrComandos
     */
    private static function lerPrimeiroValorGravado(array $arrComandos, string $strColuna): ?string
    {
        foreach ($arrComandos as $arrComando) {
            $arrLido = self::lerComando($arrComando);
            if ($arrLido['tabela'] !== 'md_ri_ctrl_dem_situacao') {
                continue;
            }
            foreach ($arrLido['colunas'] as $strColunaGravada => $strValor) {
                $arrNome = explode('.', $strColunaGravada);
                if (end($arrNome) === $strColuna) {
                    return $strValor;
                }
            }
        }
        return null;
    }
}
