<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/dto/MdPetTipoProcessoDTO.php';
require_once '/opt/sei/web/modulos/peticionamento/bd/MdPetTipoProcessoBD.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetTipoProcessoRN.php';

/**
 * Consulta do tipo para peticionamento. O Peticionamento de Processo Novo e as notificações por e-mail
 * consultam o tipo com retTodos(true), que traz também os atributos de outras tabelas. Cada tabela citada
 * no SELECT precisa estar ligada no FROM; senão, o banco recusa a consulta com "Unknown column".
 * O banco e a sessão são test doubles, e o teste confere o SQL que a consulta manda ao banco.
 */
#[CoversClass(MdPetTipoProcessoRN::class)]
#[CoversClass(MdPetTipoProcessoDTO::class)]
final class MdPetTipoProcessoRNTest extends BaseTest
{
    /**
     * @param array{com_atributos_relacionados: bool, id_tipo_processo_peticionamento: int, erro_do_banco: string|null} $preparar
     * @param array{erro: string|null, apelidos_no_select: list<string>, apelidos_no_from: list<string>} $resultadoEsperado
     */
    #[DataProvider('consultas')]
    public function testConsultarCitaNoSelectSoTabelasLigadasNoFrom(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->programarErroDoBanco($preparar['erro_do_banco']);
        $objMdPetTipoProcessoDTO = new MdPetTipoProcessoDTO();
        $objMdPetTipoProcessoDTO->retTodos($preparar['com_atributos_relacionados']);
        $objMdPetTipoProcessoDTO->setNumIdTipoProcessoPeticionamento($preparar['id_tipo_processo_peticionamento']);

        // Act
        $strErro = self::consultarCapturandoErro($objMdPetTipoProcessoDTO);

        // Assert
        $strSql = $this->listarConsultas()[0];
        self::assertSame($resultadoEsperado['erro'], $strErro);
        self::assertSame($resultadoEsperado['apelidos_no_select'], self::listarApelidosNoSelect($strSql));
        self::assertSame($resultadoEsperado['apelidos_no_from'], self::listarApelidosNoFrom($strSql));
    }

    /** @return iterable<string, array{preparar: array<string, mixed>, resultadoEsperado: array<string, mixed>}> */
    public static function consultas(): iterable
    {
        yield 'todos os atributos, como no Processo Novo e nas notificacoes' => [
            'preparar' => [
                'com_atributos_relacionados' => true,
                'id_tipo_processo_peticionamento' => 49,
                'erro_do_banco' => null,
            ],
            'resultadoEsperado' => [
                'erro' => null,
                'apelidos_no_select' => ['hl', 'md', 'md_pet_tipo_processo', 'o', 's', 'tipo', 'u'],
                'apelidos_no_from' => ['hl', 'md', 'md_pet_tipo_processo', 'o', 's', 'tipo', 'u'],
            ],
        ];
        yield 'so os atributos da propria tabela' => [
            'preparar' => [
                'com_atributos_relacionados' => false,
                'id_tipo_processo_peticionamento' => 49,
                'erro_do_banco' => null,
            ],
            'resultadoEsperado' => [
                'erro' => null,
                'apelidos_no_select' => ['md_pet_tipo_processo'],
                'apelidos_no_from' => ['md_pet_tipo_processo'],
            ],
        ];
        yield 'banco recusa a consulta' => [
            'preparar' => [
                'com_atributos_relacionados' => true,
                'id_tipo_processo_peticionamento' => 49,
                'erro_do_banco' => "Unknown column 'f.nome' in 'field list'",
            ],
            'resultadoEsperado' => [
                'erro' => "Unknown column 'f.nome' in 'field list'",
                'apelidos_no_select' => ['hl', 'md', 'md_pet_tipo_processo', 'o', 's', 'tipo', 'u'],
                'apelidos_no_from' => ['hl', 'md', 'md_pet_tipo_processo', 'o', 's', 'tipo', 'u'],
            ],
        ];
    }

    /**
     * Faz o banco lançar a exceção na consulta, quando o caso informa o erro.
     *
     * @param string|null $strErroDoBanco
     * @return void
     */
    private function programarErroDoBanco(?string $strErroDoBanco): void
    {
        if ($strErroDoBanco === null) {
            return;
        }

        $this->objBanco->falharCom(new Exception($strErroDoBanco));
    }

    /**
     * Consulta o tipo e devolve a mensagem do erro original do banco, que a InfraException lançada guarda,
     * ou null quando a consulta passa.
     *
     * @param MdPetTipoProcessoDTO $objMdPetTipoProcessoDTO
     * @return string|null
     */
    private static function consultarCapturandoErro(MdPetTipoProcessoDTO $objMdPetTipoProcessoDTO): ?string
    {
        try {
            (new MdPetTipoProcessoRN())->consultar($objMdPetTipoProcessoDTO);
            return null;
        } catch (InfraException $objInfraExceptionConsultaRecusada) {
            return $objInfraExceptionConsultaRecusada->getObjException()->getMessage();
        }
    }
}
