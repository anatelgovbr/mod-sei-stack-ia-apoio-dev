<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/ia/int/MdIaParametroINT.php';

/**
 * Conversão dos identificadores recebidos por GET e POST: obrigatório, opcional e lista.
 */
#[CoversClass(MdIaParametroINT::class)]
final class MdIaParametroINTTest extends BaseTest
{
    #[DataProvider('idsObrigatorios')]
    public function testLerIdObrigatorioDevolveInteiroPositivoOuRecusaComAMensagemInformada(mixed $varValor, int|string $varEsperado): void
    {
        try {
            $varResultado = MdIaParametroINT::lerIdObrigatorio($varValor, 'Prompt Favorito não informado.');
        } catch (InfraException $e) {
            $varResultado = $e->getStrDescricao();
        }

        self::assertSame($varEsperado, $varResultado);
    }

    /** @return iterable<string, array{mixed, int|string}> */
    public static function idsObrigatorios(): iterable
    {
        $strErro = 'Prompt Favorito não informado.';
        yield 'texto numerico' => ['15', 15];
        yield 'inteiro' => [15, 15];
        yield 'ausente' => [null, $strErro];
        yield 'vazio' => ['', $strErro];
        yield 'zero' => ['0', $strErro];
        yield 'negativo' => ['-3', $strErro];
        yield 'texto' => ['abc', $strErro];
        yield 'numero seguido de texto' => ['15abc', $strErro];
        yield 'decimal' => ['1.5', $strErro];
        yield 'array' => [['15'], $strErro];
    }

    #[DataProvider('idsOpcionais')]
    public function testLerIdOpcionalDevolveInteiroPositivoOuNuloParaSemFiltro(mixed $varValor, ?int $numEsperado): void
    {
        $numResultado = MdIaParametroINT::lerIdOpcional($varValor);

        self::assertSame($numEsperado, $numResultado);
    }

    /** @return iterable<string, array{mixed, ?int}> */
    public static function idsOpcionais(): iterable
    {
        yield 'texto numerico' => ['7', 7];
        yield 'inteiro' => [7, 7];
        yield 'ausente' => [null, null];
        yield 'opcao sem grupo' => ['-1', null];
        yield 'vazio' => ['', null];
        yield 'espaco' => [' ', null];
        yield 'zero inteiro' => [0, null];
        yield 'texto' => ['null', null];
    }

    #[DataProvider('inteirosOpcionais')]
    public function testLerInteiroOpcionalDevolveInteiroMaiorOuIgualAZeroOuNuloParaValorInvalido(mixed $varValor, ?int $numEsperado): void
    {
        $numResultado = MdIaParametroINT::lerInteiroOpcional($varValor);

        self::assertSame($numEsperado, $numResultado);
    }

    /** @return iterable<string, array{mixed, ?int}> */
    public static function inteirosOpcionais(): iterable
    {
        yield 'texto numerico' => ['50', 50];
        yield 'zero em texto' => ['0', 0];
        yield 'zero inteiro' => [0, 0];
        yield 'inteiro' => [128000, 128000];
        yield 'negativo em texto' => ['-1', null];
        yield 'negativo inteiro' => [-1, null];
        yield 'decimal' => ['1.5', null];
        yield 'texto' => ['abc', null];
        yield 'numero seguido de texto' => ['50abc', null];
        yield 'vazio' => ['', null];
        yield 'ausente' => [null, null];
        yield 'array' => [['50'], null];
    }

    /** @param list<int> $arrEsperado */
    #[DataProvider('listasDeIds')]
    public function testLerListaIdsDevolveSomenteInteirosPositivosSemRepeticao(mixed $varValor, array $arrEsperado): void
    {
        $arrResultado = MdIaParametroINT::lerListaIds($varValor);

        self::assertSame($arrEsperado, $arrResultado);
    }

    /** @return iterable<string, array{mixed, list<int>}> */
    public static function listasDeIds(): iterable
    {
        yield 'texto separado por virgula' => ['3,5, 8', [3, 5, 8]];
        yield 'array' => [['3', 5, '8'], [3, 5, 8]];
        yield 'itens invalidos descartados' => [['3', 'abc', '-1', '0', '', '5'], [3, 5]];
        yield 'repetidos' => ['3,3,5', [3, 5]];
        yield 'ausente' => [null, []];
        yield 'vazio' => ['', []];
        yield 'lista dentro da lista' => [[['3']], []];
    }

    /**
     * @param array<mixed> $arrLinhas
     * @param list<array<mixed>> $arrEsperado
     */
    #[DataProvider('linhasDeTabelaDinamica')]
    public function testLerLinhasComIdMantemSomenteLinhasComIdentificadorValidoNaPrimeiraColuna(array $arrLinhas, array $arrEsperado): void
    {
        $arrResultado = MdIaParametroINT::lerLinhasComId($arrLinhas);

        self::assertSame($arrEsperado, $arrResultado);
    }

    /** @return iterable<string, array{array<mixed>, list<array<mixed>>}> */
    public static function linhasDeTabelaDinamica(): iterable
    {
        yield 'linhas validas com outras colunas' => [[['7', 'S'], ['9', 'N']], [[7, 'S'], [9, 'N']]];
        yield 'identificador invalido descartado' => [[['abc', 'S'], ['-1', 'S'], ['0', 'S'], ['', 'S'], ['8', 'N']], [[8, 'N']]];
        yield 'identificador repetido mantem a primeira linha' => [[['5', '10'], ['5', '90']], [[5, '10']]];
        yield 'linha sem colunas ou que nao e lista' => [[[], 'texto', ['6']], [[6]]];
        yield 'tabela vazia' => [[], []];
    }

    #[DataProvider('valoresDeListaFixa')]
    public function testLerValorPermitidoDevolveOValorSomenteQuandoEstaNaLista(mixed $varValor, ?string $strEsperado): void
    {
        // Arrange
        $arrPermitidos = ['S', 'N'];

        // Act
        $strValor = MdIaParametroINT::lerValorPermitido($varValor, $arrPermitidos);

        // Assert
        self::assertSame($strEsperado, $strValor);
    }

    /** @return iterable<string, array{mixed, ?string}> */
    public static function valoresDeListaFixa(): iterable
    {
        yield 'valor da lista' => ['S', 'S'];
        yield 'outro valor da lista' => ['N', 'N'];
        yield 'minúscula' => ['s', null];
        yield 'com espaço' => ['S ', null];
        yield 'fora da lista' => ['X', null];
        yield 'vazio' => ['', null];
        yield 'ausente' => [null, null];
        yield 'array' => [['S'], null];
        yield 'booleano' => [true, null];
    }
}
