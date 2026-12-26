<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O modulo nao esta na ConfiguracaoSEI dos testes: o diretorio entra no autoload da InfraPHP so aqui.
infraAdicionarPath('/opt/sei/web/modulos/relacionamento-institucional');

/**
 * Tipos de contato da seleção de Entidade sem Grupo de Parametrização (MdRiTipoContatoINT::listarIdsTipoContatoPorTipoControle).
 *
 * Os tipos vêm do Tipo de Controle de Demandas da tela (md_ri_rel_tp_ctrl_dmd_cont), que substituiu os Critérios para Cadastro.
 */
#[CoversClass(MdRiTipoContatoINT::class)]
final class MdRiTipoContatoINTTest extends BaseTest
{
    /**
     * @param array{id_tipo: int, linhas: list<array<string, int>>} $preparar
     * @param array{ids: list<int>, consultas: int} $resultadoEsperado
     */
    #[DataProvider('tiposDeContatoDoTipo')]
    public function testListarIdsTipoContatoPorTipoControleDevolveOsTiposVinculadosAoTipo(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM md_ri_rel_tp_ctrl_dmd_cont\b/', $preparar['linhas']);

        // Act
        $arrIdTipoContato = MdRiTipoContatoINT::listarIdsTipoContatoPorTipoControle($preparar['id_tipo']);

        // Assert
        self::assertEquals($resultadoEsperado['ids'], $arrIdTipoContato);
        self::assertCount($resultadoEsperado['consultas'], $this->listarConsultas());
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>}> */
    public static function tiposDeContatoDoTipo(): iterable
    {
        yield 'tipo com dois tipos de contato' => [
            ['id_tipo' => 5, 'linhas' => [['idtipocontato' => 3], ['idtipocontato' => 7]]],
            ['ids' => [3, 7], 'consultas' => 1],
        ];
        yield 'tipo sem tipo de contato' => [
            ['id_tipo' => 5, 'linhas' => []],
            ['ids' => [], 'consultas' => 1],
        ];
        yield 'sem Tipo de Controle na tela não consulta o banco' => [
            ['id_tipo' => 0, 'linhas' => [['idtipocontato' => 3]]],
            ['ids' => [], 'consultas' => 0],
        ];
    }
}
