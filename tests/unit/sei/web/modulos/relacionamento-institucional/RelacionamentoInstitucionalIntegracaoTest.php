<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

// O modulo nao esta na ConfiguracaoSEI dos testes: o diretorio entra no autoload da InfraPHP so aqui.
infraAdicionarPath('/opt/sei/web/modulos/relacionamento-institucional');

/**
 * Desativação e exclusão de unidade no core (eventos desativarUnidade e excluirUnidade).
 *
 * A unidade vinculada a um Tipo de Controle de Demandas (md_ri_rel_tp_ctrl_dmd_unid) não pode ser desativada nem excluída.
 *
 * Ação Ajax interna md_ri_calcular_dias_uteis (RelacionamentoInstitucionalIntegracao::processarControladorAjax). O case foi
 * retirado: instanciava a RN MdRiCalculoDiaUtilRN, removida em 2022, e nenhuma tela usava a ação. Sem o case, o controlador
 * não reconhece a ação e devolve null, sem lançar erro de classe inexistente. O banco e a sessão são test doubles.
 *
 * O integrador roda em processo separado, como no SmokeTest: classe que falta pode encerrar o processo do PHPUnit.
 */
#[CoversClass(RelacionamentoInstitucionalIntegracao::class)]
final class RelacionamentoInstitucionalIntegracaoTest extends BaseTest
{
    /**
     * @param array{metodo: string, linhas: list<array<string, int>>} $preparar
     * @param list<string> $arrMensagensEsperadas
     */
    #[DataProvider('unidadesNoEvento')]
    public function testEventoDeUnidadeRecusaUnidadeVinculadaATipoDeControle(array $preparar, array $arrMensagensEsperadas): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_rel_tp_ctrl_dmd_unid\b/', $preparar['linhas']);
        $objUnidadeAPI = new UnidadeAPI();
        $objUnidadeAPI->setIdUnidade(110000001);
        $objIntegracao = new RelacionamentoInstitucionalIntegracao();

        // Act
        $arrMensagens = [];
        try {
            $objIntegracao->{$preparar['metodo']}([$objUnidadeAPI]);
        } catch (InfraException $e) {
            $arrMensagens = self::listarValidacoes($e);
        }

        // Assert
        self::assertSame($arrMensagensEsperadas, $arrMensagens);
        self::assertMatchesRegularExpression('/FROM md_ri_rel_tp_ctrl_dmd_unid\b/', $this->listarConsultas()[0]);
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: list<string>}> */
    public static function unidadesNoEvento(): iterable
    {
        yield 'desativar unidade vinculada' => [
            ['metodo' => 'desativarUnidade', 'linhas' => [['idunidade' => 110000001]]],
            ['Nao e possivel desativar esta Unidade, pois a mesma esta vinculada a Tipo de Controle de Demandas do Modulo Controle de Demandas.'],
        ];
        yield 'desativar unidade sem vínculo' => [
            ['metodo' => 'desativarUnidade', 'linhas' => []],
            [],
        ];
        yield 'excluir unidade vinculada' => [
            ['metodo' => 'excluirUnidade', 'linhas' => [['idunidade' => 110000001]]],
            ['Nao e possivel excluir esta Unidade, pois a mesma esta vinculada a Tipo de Controle de Demandas do Modulo Controle de Demandas.'],
        ];
        yield 'excluir unidade sem vínculo' => [
            ['metodo' => 'excluirUnidade', 'linhas' => []],
            [],
        ];
    }

    /**
     * A ação retirada não responde: processarControladorAjax devolve null, sem erro de classe inexistente.
     *
     * @param array{sin_dia_util: string, qtde_dia: string} $preparar
     * @param array{erro: string|null} $resultadoEsperado
     */
    #[DataProvider('prazos')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testCalcularDiasUteisRespondeSemErro(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        // O módulo não está na ConfiguracaoSEI dos testes: o diretório entra no autoload da InfraPHP só aqui.
        infraAdicionarPath('/opt/sei/web/modulos/relacionamento-institucional');
        $_POST = ['sinDiaUtil' => $preparar['sin_dia_util'], 'qtdeDia' => $preparar['qtde_dia']];
        $objIntegracao = new RelacionamentoInstitucionalIntegracao();

        // Act
        $arrResultado = self::executarCapturandoErro(fn(): ?string => $objIntegracao->processarControladorAjax('md_ri_calcular_dias_uteis'));

        // Assert
        self::assertSame($resultadoEsperado, $arrResultado);
    }

    /** @return iterable<string, array{preparar: array<string, string>, resultadoEsperado: array<string, string|null>}> */
    public static function prazos(): iterable
    {
        yield 'prazo em dias uteis' => [
            'preparar' => ['sin_dia_util' => 'S', 'qtde_dia' => '5'],
            'resultadoEsperado' => ['erro' => null],
        ];
        yield 'prazo em dias corridos' => [
            'preparar' => ['sin_dia_util' => 'N', 'qtde_dia' => '5'],
            'resultadoEsperado' => ['erro' => null],
        ];
    }

    /**
     * Executa a ação e devolve a mensagem do erro lançado, inclusive erro do PHP, como classe inexistente.
     *
     * @param callable(): ?string $fnAcao
     * @return array{erro: string|null}
     */
    private static function executarCapturandoErro(callable $fnAcao): array
    {
        try {
            $fnAcao();
            return ['erro' => null];
        } catch (Throwable $objThrowableAcao) {
            return ['erro' => $objThrowableAcao->getMessage()];
        }
    }
}
