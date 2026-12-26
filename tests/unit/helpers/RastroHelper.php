<?php

/**
 * Helpers do rastro do Peticionamento: lê as linhas que o código gravou no LogSEIFake.
 *
 * Usa a propriedade $objLog, que a BaseTest preenche antes de cada teste.
 */
trait RastroHelper
{
    /**
     * Programa os parâmetros de e-mail do SEI. Sem eles, o aviso de rollback fica no rastro como não enviado.
     *
     * @return void
     */
    protected function responderParametrosDeEmail(): void
    {
        $this->objBanco->responder('/FROM\s+infra_parametro\b/', [['valor' => 'sei@orgao.gov.br']], ['SEI_EMAIL_SISTEMA']);
        $this->objBanco->responder('/FROM\s+infra_parametro\b/', [['valor' => 'sei@orgao.gov.br']], ['SEI_EMAIL_ADMINISTRADOR']);
    }

    /**
     * Linhas do rastro, na ordem, sem o que muda a cada execução: o UUID, a hora e a linha do arquivo.
     *
     * @return list<string>
     */
    protected function listarRastro(): array
    {
        return array_map(
            static fn(array $arrLinha): string => (string) preg_replace(
                ['/^\[pet=[0-9a-f-]+\] /', '/\b\d{2}:\d{2}:\d{2}\b/', '/ em [\w.]+:\d+(\.?)$/'],
                ['', 'HH:MM:SS', ' em <local>$1'],
                $arrLinha['texto']
            ),
            $this->objLog->arrRastro
        );
    }
}
