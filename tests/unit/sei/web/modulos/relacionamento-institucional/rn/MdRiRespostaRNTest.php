<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O modulo nao esta na ConfiguracaoSEI dos testes: o diretorio entra no autoload da InfraPHP so aqui.
infraAdicionarPath('/opt/sei/web/modulos/relacionamento-institucional');

/**
 * Salvar da Demanda regrava as respostas: a resposta que ja existia mantem usuario, unidade e data de insercao.
 */
#[CoversClass(MdRiRespostaRN::class)]
final class MdRiRespostaRNTest extends BaseTest
{
    /**
     * @param array{ctrl: int, doc: int} $arrNova
     * @param list<array{ctrl: int, doc: int, unidade: int, usuario: int, data: string}> $arrExistentes
     * @param array{unidade: int, usuario: int, data: string} $arrEsperado
     */
    #[DataProvider('respostasRegravadas')]
    public function testManterAutoriaExistenteSoCopiaDaRespostaDoMesmoControleEDocumento(array $arrNova, array $arrExistentes, array $arrEsperado): void
    {
        // Arrange
        $objNova = self::criarResposta($arrNova['ctrl'], $arrNova['doc'], 110000856, 100000001, '01/12/2026');
        $arrObjExistente = array_map(fn(array $a) => self::criarResposta($a['ctrl'], $a['doc'], $a['unidade'], $a['usuario'], $a['data']), $arrExistentes);

        // Act
        MdRiRespostaRN::manterAutoriaExistente([$objNova], $arrObjExistente);

        // Assert
        self::assertSame($arrEsperado, [
            'unidade' => $objNova->getNumIdUnidade(),
            'usuario' => $objNova->getNumIdUsuario(),
            'data' => $objNova->getDtaDataInsercao(),
        ]);
    }

    /** @return iterable<string, array{0: array<string, int>, 1: list<array<string, mixed>>, 2: array<string, mixed>}> */
    public static function respostasRegravadas(): iterable
    {
        $arrOriginal = ['ctrl' => 7, 'doc' => 555, 'unidade' => 110000900, 'usuario' => 100000777, 'data' => '11/11/2025'];
        $arrSessao = ['unidade' => 110000856, 'usuario' => 100000001, 'data' => '01/12/2026'];

        yield 'resposta ja gravada mantem a autoria original' => [
            ['ctrl' => 7, 'doc' => 555], [$arrOriginal],
            ['unidade' => 110000900, 'usuario' => 100000777, 'data' => '11/11/2025'],
        ];
        yield 'resposta nova fica com os dados da sessao' => [
            ['ctrl' => 7, 'doc' => 556], [$arrOriginal], $arrSessao,
        ];
        yield 'mesmo documento em outro Controle e resposta nova' => [
            ['ctrl' => 8, 'doc' => 555], [$arrOriginal], $arrSessao,
        ];
        yield 'demanda sem resposta gravada' => [
            ['ctrl' => 7, 'doc' => 555], [], $arrSessao,
        ];
    }

    private static function criarResposta(int $numIdCtrl, int $numIdDocumento, int $numIdUnidade, int $numIdUsuario, string $strData): MdRiRespostaDTO
    {
        $objDTO = new MdRiRespostaDTO();
        $objDTO->setNumIdMdRiCtrlDemanda($numIdCtrl);
        $objDTO->setDblIdDocumento($numIdDocumento);
        $objDTO->setNumIdUnidade($numIdUnidade);
        $objDTO->setNumIdUsuario($numIdUsuario);
        $objDTO->setDtaDataInsercao($strData);
        return $objDTO;
    }
}
