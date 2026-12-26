<?php

/**
 * Apoio dos testes de integração do SEI IA: banco real do SEI do e2e e sessão simulada do usuário de teste.
 *
 * A sessão simulada não carrega as permissões do SIP (InfraSessao::verificarPermissao libera tudo), mas grava a
 * auditoria pela regra replicada em infra_regra_auditoria_recurso. A recusa por permissão fica nos testes unitários.
 */
trait IntegracaoIaHelper
{
    protected const USUARIO = 100000001;
    protected const UNIDADE = 110000001;
    protected const OUTRA_UNIDADE = 110000002;

    protected function garantirConexao(): void
    {
        if (BancoSEI::getInstance()->getIdConexao() === null) {
            BancoSEI::getInstance()->abrirConexao();
        }
    }

    /** @return list<array<string, mixed>> */
    protected function linhas(string $strSql): array
    {
        $this->garantirConexao();
        return BancoSEI::getInstance()->consultarSql($strSql);
    }

    protected function executar(string $strSql): void
    {
        $this->garantirConexao();
        BancoSEI::getInstance()->executarSql($strSql);
    }

    protected function simularUsuarioInterno(int $numIdUnidade = self::UNIDADE): void
    {
        SessaoSEI::getInstance(false)->simularLogin(null, null, self::USUARIO, $numIdUnidade);
        $this->garantirConexao();
    }

    protected function contarAuditoria(): int
    {
        return (int) $this->linhas('select count(*) as n from infra_auditoria')[0]['n'];
    }

    /** Executa a ação e devolve a mensagem da exceção com as validações, ou texto vazio quando não há erro. */
    protected function capturarErro(callable $fnAcao): string
    {
        try {
            $fnAcao();
        } catch (Throwable $e) {
            $this->garantirConexao();
            return InfraException::inspecionar($e);
        }
        $this->garantirConexao();
        return '';
    }
}
