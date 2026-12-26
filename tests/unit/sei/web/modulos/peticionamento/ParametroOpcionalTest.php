<?php

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Parâmetro com valor padrão seguido de parâmetro obrigatório, que o PHP 8 anuncia com "Deprecated: Optional parameter
 * declared before required parameter" quando compila o arquivo. Com display_errors ligado, o aviso sai antes do XML ou do
 * JSON de uma resposta Ajax e a tela não consegue ler a resposta; foi o caso de
 * MdPetIntRelDestinatarioINT::montarSelectRazaoSocial, que impedia escolher o destinatário da intimação no SEI recém-criado.
 *
 * O teste lê o código com PhpToken, sem carregar as classes, e confere cada arquivo do módulo, sem as pastas vendor e
 * tests. O parâmetro tipado com padrão null fica de fora, porque o PHP o trata como anulável e não avisa.
 */
final class ParametroOpcionalTest extends BaseTest
{
    private const DIR_MODULO = '/opt/sei/web/modulos/peticionamento';

    private const PASTAS_IGNORADAS = ['vendor', 'tests'];

    /**
     * @param array{arquivo: string} $preparar
     * @param array{parametros: list<string>} $resultadoEsperado
     */
    #[DataProvider('arquivosDoModulo')]
    public function testArquivoDoModuloNaoTemParametroObrigatorioDepoisDeOpcional(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $strCodigo = (string) file_get_contents($preparar['arquivo']);

        // Act
        $arrObrigatoriosPosOpcional = self::listarObrigatoriosPosOpcional($strCodigo);

        // Assert
        self::assertSame($resultadoEsperado['parametros'], $arrObrigatoriosPosOpcional);
    }

    /** @return iterable<string, array{preparar: array{arquivo: string}, resultadoEsperado: array{parametros: list<string>}}> */
    public static function arquivosDoModulo(): iterable
    {
        $objFiltroPastas = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator(self::DIR_MODULO, FilesystemIterator::SKIP_DOTS),
            static fn(SplFileInfo $objArquivo): bool => $objArquivo->isDir()
                ? !in_array($objArquivo->getFilename(), self::PASTAS_IGNORADAS, true)
                : $objArquivo->getExtension() === 'php'
        );
        $arrArquivos = [];
        foreach (new RecursiveIteratorIterator($objFiltroPastas) as $objArquivo) {
            $arrArquivos[] = $objArquivo->getPathname();
        }
        sort($arrArquivos);

        foreach ($arrArquivos as $strCaminhoArquivo) {
            yield substr($strCaminhoArquivo, strlen('/opt/')) => [
                'preparar' => ['arquivo' => $strCaminhoArquivo],
                'resultadoEsperado' => ['parametros' => []],
            ];
        }
    }

    /**
     * @param array{codigo: string} $preparar
     * @param array{parametros: list<string>} $resultadoEsperado
     */
    #[DataProvider('trechosDeCodigo')]
    public function testListarObrigatoriosDepoisDeOpcional(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $strCodigo = $preparar['codigo'];

        // Act
        $arrObrigatoriosPosOpcional = self::listarObrigatoriosPosOpcional($strCodigo);

        // Assert
        self::assertSame($resultadoEsperado['parametros'], $arrObrigatoriosPosOpcional);
    }

    /** @return iterable<string, array{preparar: array{codigo: string}, resultadoEsperado: array{parametros: list<string>}}> */
    public static function trechosDeCodigo(): iterable
    {
        yield 'opcional_antes_de_obrigatorio' => [
            'preparar' => ['codigo' => "<?php\nfunction montar(\$strNome, \$strTitulo = '', \$arrItens) {}"],
            'resultadoEsperado' => ['parametros' => ['linha 2: $arrItens obrigatório depois de parâmetro opcional']],
        ];
        yield 'opcional_null_sem_tipo_antes_de_obrigatorio_por_referencia' => [
            'preparar' => ['codigo' => "<?php\nclass Montador {\n    public static function tratar(\$strNome, \$strTitulo = null, &\$arrItens) {}\n}"],
            'resultadoEsperado' => ['parametros' => ['linha 3: $arrItens obrigatório depois de parâmetro opcional']],
        ];
        yield 'padrao_com_virgula_dentro_do_array' => [
            'preparar' => ['codigo' => "<?php\nfunction montar(\$arrItens = [1, 2], \$strNome) {}"],
            'resultadoEsperado' => ['parametros' => ['linha 2: $strNome obrigatório depois de parâmetro opcional']],
        ];
        yield 'funcao_anonima_e_seta' => [
            'preparar' => ['codigo' => "<?php\n\$fnMontar = function (\$numQuantidade = 1, \$strNome) {};\n\$fnTratar = fn(\$numQuantidade = 1, \$strNome) => \$numQuantidade;"],
            'resultadoEsperado' => ['parametros' => ['linha 2: $strNome obrigatório depois de parâmetro opcional', 'linha 3: $strNome obrigatório depois de parâmetro opcional']],
        ];
        yield 'opcionais_no_fim' => [
            'preparar' => ['codigo' => "<?php\nfunction montar(\$strNome, \$strTitulo = '', \$arrItens = [1, 2],) {}"],
            'resultadoEsperado' => ['parametros' => []],
        ];
        yield 'tipado_com_padrao_null_antes_de_obrigatorio' => [
            'preparar' => ['codigo' => "<?php\nfunction montar(InfraException \$objInfraException = null, \$strNome) {}"],
            'resultadoEsperado' => ['parametros' => []],
        ];
        yield 'variadico_depois_de_opcional' => [
            'preparar' => ['codigo' => "<?php\nfunction montar(\$numQuantidade = 1, ...\$arrItens) {}"],
            'resultadoEsperado' => ['parametros' => []],
        ];
        yield 'chamada_de_funcao_nao_e_declaracao' => [
            'preparar' => ['codigo' => "<?php\nmontar(\$numQuantidade = 1, \$strNome);"],
            'resultadoEsperado' => ['parametros' => []],
        ];
    }

    /**
     * @param string $strCodigo código PHP
     * @return list<string> cada parâmetro obrigatório declarado depois de um parâmetro opcional, com a linha
     */
    private static function listarObrigatoriosPosOpcional(string $strCodigo): array
    {
        $arrTokens = array_values(array_filter(PhpToken::tokenize($strCodigo), static fn(PhpToken $objToken): bool => !$objToken->isIgnorable()));
        $arrObrigatoriosPosOpcional = [];

        foreach ($arrTokens as $numPosicaoToken => $objToken) {
            if (!$objToken->is([T_FUNCTION, T_FN])) {
                continue;
            }

            $numPosicaoParentese = $numPosicaoToken + 1;
            while (isset($arrTokens[$numPosicaoParentese]) && $arrTokens[$numPosicaoParentese]->text !== '(') {
                $numPosicaoParentese++;
            }

            $bolHouveOpcionalAntes = false;
            foreach (self::separarParametros($arrTokens, $numPosicaoParentese + 1) as $arrTokensParametro) {
                $arrTextosParametro = array_map(static fn(PhpToken $objTokenParametro): string => $objTokenParametro->text, $arrTokensParametro);
                $numPosicaoIgual = array_search('=', $arrTextosParametro, true);
                $numPosicaoVariavel = self::localizarVariavel($arrTokensParametro);
                if ($numPosicaoVariavel === null || in_array('...', $arrTextosParametro, true)) {
                    continue;
                }

                if ($numPosicaoIgual === false) {
                    if ($bolHouveOpcionalAntes) {
                        $arrObrigatoriosPosOpcional[] = 'linha ' . $arrTokensParametro[$numPosicaoVariavel]->line . ': ' . $arrTokensParametro[$numPosicaoVariavel]->text . ' obrigatório depois de parâmetro opcional';
                    }
                    continue;
                }

                $bolTemTipo = array_filter(array_slice($arrTokensParametro, 0, $numPosicaoVariavel), static fn(PhpToken $objTokenParametro): bool => $objTokenParametro->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_ARRAY, T_CALLABLE])) !== [];
                $bolTemPadraoNull = count($arrTokensParametro) === $numPosicaoIgual + 2 && strtolower($arrTextosParametro[$numPosicaoIgual + 1]) === 'null';
                if (!($bolTemTipo && $bolTemPadraoNull)) {
                    $bolHouveOpcionalAntes = true;
                }
            }
        }

        return $arrObrigatoriosPosOpcional;
    }

    /**
     * @param list<PhpToken> $arrTokens
     * @param int $numInicio posição logo depois do parêntese que abre a lista de parâmetros
     * @return list<list<PhpToken>> os tokens de cada parâmetro, separados pela vírgula de fora dos parênteses e colchetes
     */
    private static function separarParametros(array $arrTokens, int $numInicio): array
    {
        $arrTokensParametros = [[]];
        $numNivelAgrupamento = 0;

        for ($numPosicao = $numInicio; isset($arrTokens[$numPosicao]); $numPosicao++) {
            $strTextoToken = $arrTokens[$numPosicao]->text;
            if (in_array($strTextoToken, ['(', '[', '{'], true) || $arrTokens[$numPosicao]->is(T_ATTRIBUTE)) {
                $numNivelAgrupamento++;
            } elseif (in_array($strTextoToken, [')', ']', '}'], true)) {
                if ($numNivelAgrupamento === 0) {
                    break;
                }
                $numNivelAgrupamento--;
            } elseif ($strTextoToken === ',' && $numNivelAgrupamento === 0) {
                $arrTokensParametros[] = [];
                continue;
            }
            $arrTokensParametros[count($arrTokensParametros) - 1][] = $arrTokens[$numPosicao];
        }

        return array_values(array_filter($arrTokensParametros, static fn(array $arrTokensParametro): bool => $arrTokensParametro !== []));
    }

    /** @param list<PhpToken> $arrTokensParametro */
    private static function localizarVariavel(array $arrTokensParametro): ?int
    {
        foreach ($arrTokensParametro as $numPosicao => $objTokenParametro) {
            if ($objTokenParametro->is(T_VARIABLE)) {
                return $numPosicao;
            }
        }

        return null;
    }
}
