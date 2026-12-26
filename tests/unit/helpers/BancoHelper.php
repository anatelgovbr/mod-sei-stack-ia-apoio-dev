<?php

/**
 * Helpers de banco: lê o SQL que o código enviou ao BancoSEIFake.
 *
 * Usa a propriedade $objBanco, que a BaseTest preenche antes de cada teste.
 *
 * @phpstan-import-type RegistroSql from BancoSEIFake
 */
trait BancoHelper
{
    /**
     * SQL dos comandos de escrita que o código enviou ao banco, na ordem.
     *
     * @return list<string>
     */
    protected function listarComandos(): array
    {
        return array_column($this->objBanco->arrComandos, 'sql');
    }

    /**
     * SQL das consultas que o código enviou ao banco, na ordem.
     *
     * @return list<string>
     */
    protected function listarConsultas(): array
    {
        return array_column($this->objBanco->arrConsultas, 'sql');
    }

    /**
     * Valores ligados ao comando ou à consulta, sem o tipo de cada um.
     *
     * @param RegistroSql $arrRegistro
     * @return list<mixed>
     */
    protected static function listarValoresLigados(array $arrRegistro): array
    {
        return array_column((array) $arrRegistro['bind'], 1);
    }

    /**
     * Lê um INSERT, UPDATE ou DELETE de uma tabela, montado pelo InfraBD com parâmetros ligados.
     * Devolve a tabela, as colunas gravadas e as colunas do filtro, cada coluna com o valor ligado.
     *
     * @param RegistroSql $arrRegistro
     * @return array{tabela: string, colunas: array<string, mixed>, filtro: array<string, mixed>}
     */
    protected static function lerComando(array $arrRegistro): array
    {
        $strSql = trim($arrRegistro['sql']);
        $arrValores = self::listarValoresLigados($arrRegistro);

        if (preg_match('/^INSERT INTO (\S+) \(([^)]*)\) VALUES \(([?,]*)\)$/', $strSql, $arrPartes)) {
            return ['tabela' => $arrPartes[1], 'colunas' => array_combine(explode(',', $arrPartes[2]), $arrValores), 'filtro' => []];
        }

        if (preg_match('/^UPDATE (\S+) SET (.+?)\s+WHERE (.+)$/', $strSql, $arrPartes)) {
            $arrColunas = [];
            foreach (explode(',', $arrPartes[2]) as $strAtribuicao) {
                $arrColunas[explode('=', $strAtribuicao)[0]] = array_shift($arrValores);
            }
            return ['tabela' => $arrPartes[1], 'colunas' => $arrColunas, 'filtro' => self::lerFiltro($arrPartes[3], $arrValores)];
        }

        if (preg_match('/^DELETE FROM (\S+)\s+WHERE (.+)$/', $strSql, $arrPartes)) {
            return ['tabela' => $arrPartes[1], 'colunas' => [], 'filtro' => self::lerFiltro($arrPartes[2], $arrValores)];
        }

        self::fail('Comando não reconhecido: ' . $strSql);
    }

    /**
     * Apelidos de tabela citados nas colunas do SELECT, em ordem alfabética e sem repetição.
     *
     * @param string $strSql
     * @return list<string>
     */
    protected static function listarApelidosNoSelect(string $strSql): array
    {
        $strColunas = substr($strSql, 0, stripos($strSql, ' FROM '));
        preg_match_all('/\b([a-z_][a-z0-9_]*)\.[a-z_]/', $strColunas, $arrOcorrencias);

        return self::ordenarSemRepeticao($arrOcorrencias[1]);
    }

    /**
     * Apelidos das tabelas ligadas no FROM, em ordem alfabética e sem repetição. Tabela sem apelido entra pelo nome.
     *
     * @param string $strSql
     * @return list<string>
     */
    protected static function listarApelidosNoFrom(string $strSql): array
    {
        $strFrom = preg_replace('/ WHERE .*$/s', '', substr($strSql, stripos($strSql, ' FROM ')));
        preg_match_all('/(?:FROM|JOIN|\()\s*([a-z_][a-z0-9_]*)(?:\s+(?!(?:ON|INNER|LEFT|RIGHT)\b)([a-z_][a-z0-9_]*))?/', $strFrom, $arrOcorrencias, PREG_SET_ORDER);

        return self::ordenarSemRepeticao(array_map(fn(array $arrOcorrencia): string => $arrOcorrencia[2] ?? $arrOcorrencia[1], $arrOcorrencias));
    }

    /**
     * @param list<string> $arrApelidos
     * @return list<string>
     */
    private static function ordenarSemRepeticao(array $arrApelidos): array
    {
        $arrApelidos = array_values(array_unique($arrApelidos));
        sort($arrApelidos);

        return $arrApelidos;
    }

    /**
     * @param string $strWhere condições "tabela.coluna=?" ligadas por AND
     * @param list<mixed> $arrValores
     * @return array<string, mixed>
     */
    private static function lerFiltro(string $strWhere, array $arrValores): array
    {
        $arrFiltro = [];
        foreach (preg_split('/\s+AND\s+/i', trim($strWhere)) ?: [] as $strCondicao) {
            $arrNome = explode('.', explode('=', $strCondicao)[0]);
            $arrFiltro[end($arrNome)] = array_shift($arrValores);
        }
        return $arrFiltro;
    }

    /**
     * Linha de resultado com todas as colunas que o InfraBD lê para o DTO com retTodos(true): nulas, menos as informadas.
     * As chaves seguem os apelidos do InfraBD::gerarAlias: o nome do atributo em minúsculas, cortado em 27
     * caracteres mais um contador quando passa de 30.
     *
     * @param class-string<InfraDTO> $strClasseDTO
     * @param array<string, mixed> $arrValores valor por nome do atributo, como 'IdMdLitIntegracao'
     * @return array<string, mixed>
     */
    protected static function montarLinha(string $strClasseDTO, array $arrValores): array
    {
        $objDTO = new $strClasseDTO();
        $objDTO->retTodos(true);
        $arrAtributos = $objDTO->getArrAtributos();
        $arrDesconhecidos = array_diff_key($arrValores, $arrAtributos);
        if ($arrDesconhecidos !== []) {
            self::fail('Atributo inexistente em ' . $strClasseDTO . ': ' . implode(', ', array_keys($arrDesconhecidos)));
        }

        $arrLinha = [];
        $numContador = 1;
        foreach (array_keys($arrAtributos) as $strNome) {
            $strApelido = strtolower($strNome);
            if (strlen($strApelido) > 30) {
                $strApelido = substr($strApelido, 0, 27) . str_pad((string) $numContador++, 3, '0', STR_PAD_LEFT);
            }
            $arrLinha[$strApelido] = $arrValores[$strNome] ?? null;
        }
        return $arrLinha;
    }
}
