<?php

/**
 * Test double da SessaoSEI para testes unitários.
 *
 * Simula um usuário logado em uma unidade, com todas as permissões, menos as negadas pelo teste.
 * Registra cada recurso validado, na ordem, e o que a auditoria gravaria em cada validarAuditarPermissao.
 */
class SessaoSEIFake extends SessaoSEI
{
    private ?int $numIdUsuarioFalso;
    private ?int $numIdUnidadeFalsa;

    /** @var list<string> */
    private array $arrRecursosNegados = [];

    /** @var list<string> */
    public array $arrRecursosValidados = [];

    /** @var list<array{recurso: string, operacao: string|null, parametro: mixed}> parâmetro como estava na validação */
    public array $arrAuditorias = [];

    /**
     * Não chama o construtor da SessaoSEI, que lê a sessão PHP e valida o login.
     *
     * @param int|null $numIdUsuario
     * @param int|null $numIdUnidade
     */
    public function __construct(?int $numIdUsuario = 100000001, ?int $numIdUnidade = 110000001)
    {
        $this->numIdUsuarioFalso = $numIdUsuario;
        $this->numIdUnidadeFalsa = $numIdUnidade;
    }

    /**
     * @param string $strNomeRecurso
     * @return void
     */
    public function negarPermissao(string $strNomeRecurso): void
    {
        $this->arrRecursosNegados[] = $strNomeRecurso;
    }

    /**
     * Valida a permissão e guarda o que a auditoria gravaria. A auditoria real grava o parâmetro nesse momento,
     * então o DTO vai copiado: mudança feita depois da validação não aparece aqui nem no registro.
     *
     * @param string $strNomeRecurso
     * @param string|null $strOperacao
     * @param mixed $varParametro
     * @return mixed
     */
    public function validarAuditarPermissao($strNomeRecurso, $strOperacao = null, $varParametro = null): mixed
    {
        $this->validarPermissao($strNomeRecurso);
        $this->arrAuditorias[] = [
            'recurso' => $strNomeRecurso,
            'operacao' => $strOperacao,
            'parametro' => is_object($varParametro) ? clone $varParametro : $varParametro,
        ];
        return null;
    }

    /**
     * @param string $strNomeRecurso
     * @return void
     */
    public function validarPermissao($strNomeRecurso): void
    {
        $this->arrRecursosValidados[] = $strNomeRecurso;

        if (!$this->verificarPermissao($strNomeRecurso)) {
            throw new InfraException('Acesso negado a este recurso (' . $strNomeRecurso . ')');
        }
    }

    /**
     * @param string $strNomeRecurso
     * @return bool
     */
    public function verificarPermissao($strNomeRecurso): bool
    {
        return !in_array($strNomeRecurso, $this->arrRecursosNegados, true);
    }

    /**
     * As siglas vêm do grupo SessaoSEI da configuração, que os testes não têm. Os atributos de sessão ficam em $_SESSION.
     *
     * @return string
     */
    public function getStrSiglaOrgaoSistema()
    {
        return 'ORGAO';
    }

    public function getStrSiglaSistema()
    {
        return 'SEI';
    }
    public function getNumIdUsuario(): ?int
    {
        return $this->numIdUsuarioFalso;
    }

    public function getNumIdUnidadeAtual(): ?int
    {
        return $this->numIdUnidadeFalsa;
    }

    /**
     * @param string $strLink
     * @return string
     */
    public function assinarLink($strLink): string
    {
        return $strLink . '&infra_hash=teste';
    }
}
