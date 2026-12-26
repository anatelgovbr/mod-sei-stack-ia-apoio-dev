<?php

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Consulta de cada DTO do Peticionamento com todos os atributos, inclusive os de outras tabelas (retTodos(true)).
 * Cada tabela citada no SELECT precisa estar ligada no FROM; senão, o banco recusa a consulta com "Unknown column",
 * como no Processo Novo com o NomeFormulario do MdPetTipoProcessoDTO. O SQL é montado pelo InfraBD sem executar.
 * Entra todo DTO da pasta dto que tem a BD de mesmo nome na pasta bd, e todos têm de passar: não há caso recusado.
 */
final class ConsultaDtoTest extends BaseTest
{
    private const DIR_MODULO = '/opt/sei/web/modulos/peticionamento';

    /**
     * @param array{dto: string, bd: string} $preparar
     * @param array{apelidos_fora_do_from: list<string>} $resultadoEsperado
     */
    #[DataProvider('dtosComBd')]
    public function testConsultaComTodosOsAtributosSoCitaTabelasLigadasNoFrom(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        require_once self::DIR_MODULO . '/dto/' . $preparar['dto'] . '.php';
        require_once self::DIR_MODULO . '/bd/' . $preparar['bd'] . '.php';
        $strClasseDto = $preparar['dto'];
        $strClasseBd = $preparar['bd'];
        $objDTO = new $strClasseDto();
        $objDTO->retTodos(true);

        // Act
        $strSql = (new $strClasseBd($this->objBanco))->listar($objDTO, true);

        // Assert
        self::assertSame($resultadoEsperado['apelidos_fora_do_from'], array_values(array_diff(self::listarApelidosNoSelect($strSql), self::listarApelidosNoFrom($strSql))));
    }

    /**
     * DTOs da pasta dto que têm a BD de mesmo nome na pasta bd.
     *
     * @return iterable<string, array{preparar: array{dto: string, bd: string}, resultadoEsperado: array{apelidos_fora_do_from: list<string>}}>
     */
    public static function dtosComBd(): iterable
    {
        foreach (glob(self::DIR_MODULO . '/dto/*DTO.php') ?: [] as $strArquivoDto) {
            $strDto = basename($strArquivoDto, '.php');
            $strBd = substr($strDto, 0, -3) . 'BD';
            if (!file_exists(self::DIR_MODULO . '/bd/' . $strBd . '.php')) {
                continue;
            }
            yield $strDto => ['preparar' => ['dto' => $strDto, 'bd' => $strBd], 'resultadoEsperado' => ['apelidos_fora_do_from' => []]];
        }
    }
}
