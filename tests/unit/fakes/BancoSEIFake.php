<?php

/**
 * Test double do BancoSEI para testes unitários.
 *
 * Nunca abre conexão. Registra cada consulta, comando e transação e devolve as linhas que o teste
 * programou com responder(). Consulta sem resposta programada devolve nenhuma linha, e contagem
 * devolve zero.
 *
 * @phpstan-type RegistroSql array{sql: string, bind: list<array{0: string, 1: mixed}>|null}
 */
class BancoSEIFake extends BancoSEI
{
    private ?string $strIdConexao = null;
    private bool $bolTransacao = false;
    private int $numSequencia = 0;
    private ?Throwable $objFalha = null;

    /** @var list<array{0: string, 1: list<array<string, mixed>>, 2: list<mixed>|null}> */
    private array $arrRespostas = [];

    /** @var list<int> */
    private array $arrLinhasAfetadas = [];

    /** @var list<RegistroSql> */
    public array $arrConsultas = [];

    /** @var list<RegistroSql> */
    public array $arrComandos = [];

    /** @var list<string> */
    public array $arrSequencias = [];

    /** @var list<string> abrir, confirmar ou cancelar, na ordem em que aconteceram */
    public array $arrTransacoes = [];

    /**
     * Programa as linhas devolvidas para a consulta cujo SQL casa com a expressão regular.
     * Vale a primeira regra que casa. As chaves de cada linha são os nomes dos atributos do DTO
     * em minúsculas, como o InfraBD monta os apelidos das colunas.
     *
     * @param string $strPadraoSql
     * @param list<array<string, mixed>> $arrLinhas
     * @param list<mixed>|null $arrValoresBind valores dos parâmetros SQL, quando a resposta depende deles
     * @return void
     */
    public function responder(string $strPadraoSql, array $arrLinhas, ?array $arrValoresBind = null): void
    {
        $this->arrRespostas[] = [$strPadraoSql, $arrLinhas, $arrValoresBind];
    }

    /**
     * Como responder, mas antes das respostas já registradas, para trocar a resposta que o setUp registrou.
     *
     * @param string $strPadraoSql expressão regular aplicada ao SQL
     * @param list<array<string, mixed>> $arrLinhas linhas devolvidas
     */
    public function responderAntes(string $strPadraoSql, array $arrLinhas): void
    {
        array_unshift($this->arrRespostas, [$strPadraoSql, $arrLinhas, null]);
    }

    /**
     * Define quantas linhas cada comando seguinte afeta, na ordem. Sem definição, cada comando afeta uma linha.
     *
     * @param int ...$arrNumLinhas
     * @return void
     */
    public function afetarLinhas(int ...$arrNumLinhas): void
    {
        $this->arrLinhasAfetadas = array_values($arrNumLinhas);
    }

    /**
     * Faz toda consulta e todo comando seguinte lançar a exceção informada.
     *
     * @param Throwable $objFalha
     * @return void
     */
    public function falharCom(Throwable $objFalha): void
    {
        $this->objFalha = $objFalha;
    }

    public function abrirConexao(): void
    {
        $this->strIdConexao = $this->getIdBanco();
    }

    public function fecharConexao(): void
    {
        $this->strIdConexao = null;
    }

    public function getIdConexao(): ?string
    {
        return $this->strIdConexao;
    }

    public function isBolProcessandoTransacao(): bool
    {
        return $this->bolTransacao;
    }

    public function abrirTransacao(): void
    {
        $this->bolTransacao = true;
        $this->arrTransacoes[] = 'abrir';
    }

    public function confirmarTransacao(): void
    {
        $this->bolTransacao = false;
        $this->arrTransacoes[] = 'confirmar';
    }

    public function cancelarTransacao(): void
    {
        $this->bolTransacao = false;
        $this->arrTransacoes[] = 'cancelar';
    }

    /**
     * @param string $sql
     * @param list<array{0: string, 1: mixed}>|null $arrCamposBind
     * @return list<array<string, mixed>>
     */
    public function consultarSql($sql, $arrCamposBind = null): array
    {
        $this->arrConsultas[] = ['sql' => $sql, 'bind' => $arrCamposBind];

        if ($this->objFalha !== null) {
            throw $this->objFalha;
        }

        foreach ($this->arrRespostas as [$strPadraoSql, $arrLinhas, $arrValoresBind]) {
            if (preg_match($strPadraoSql, $sql) &&
                ($arrValoresBind === null || $arrValoresBind === array_column($arrCamposBind ?? [], 1))) {
                return $arrLinhas;
            }
        }

        if (stripos($sql, 'SELECT COUNT(*) AS total') === 0) {
            return [['total' => 0]];
        }

        return [];
    }

    /**
     * @param string $sql
     * @param int $qtd
     * @param list<array{0: string, 1: mixed}>|null $arrCamposBind
     * @return list<array<string, mixed>>
     */
    public function limitarSql($sql, $qtd, $arrCamposBind = null): array
    {
        return $this->consultarSql($sql, $arrCamposBind);
    }

    /**
     * @param string $sql
     * @param int $ini
     * @param int $qtd
     * @param list<array{0: string, 1: mixed}>|null $arrCamposBind
     * @return array{totalRegistros: int, registrosPagina: list<array<string, mixed>>}
     */
    public function paginarSql($sql, $ini, $qtd, $arrCamposBind = null): array
    {
        $arrLinhas = $this->consultarSql($sql, $arrCamposBind);
        return ['totalRegistros' => count($arrLinhas), 'registrosPagina' => $arrLinhas];
    }

    /**
     * @param string $sql
     * @param list<array{0: string, 1: mixed}>|null $arrCamposBind
     * @return int linhas afetadas
     */
    public function executarSql($sql, $arrCamposBind = null): int
    {
        $this->arrComandos[] = ['sql' => $sql, 'bind' => $arrCamposBind];

        if ($this->objFalha !== null) {
            throw $this->objFalha;
        }

        return array_shift($this->arrLinhasAfetadas) ?? 1;
    }

    /**
     * @param string $sequencia
     * @return int
     */
    public function getValorSequencia($sequencia): int
    {
        $this->arrSequencias[] = $sequencia;
        return ++$this->numSequencia;
    }
}
