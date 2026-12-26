<?php

/**
 * Test double do LogSEI: guarda as linhas do rastro do Peticionamento e o log da integração do Litigioso com o SIGEC
 * (RT-LIT-001), sem passar pelo banco. Assim as transações e os
 * comandos do BancoSEIFake ficam só com o que o código testado fez. As demais linhas seguem o caminho real do log.
 */
class LogSEIFake extends LogSEI
{
    /** @var list<array{tipo: string, texto: string}> */
    public array $arrRastro = [];

    private ?Throwable $objFalha = null;

    /**
     * Faz toda gravação seguinte do rastro lançar a exceção informada.
     *
     * @param Throwable $objFalha
     * @return void
     */
    public function falharCom(Throwable $objFalha): void
    {
        $this->objFalha = $objFalha;
    }

    /**
     * @param string $strTexto
     * @param string $strStaTipo
     * @return mixed
     */
    public function gravar(string $strTexto, string $strStaTipo = 'E'): mixed
    {
        if (strpos($strTexto, '[pet=') !== 0 && preg_match('/^INTEGRA\S+ COM O SISTEMA DE ARRECADA/', $strTexto) !== 1) {
            return $this->__call('gravar', [$strTexto, $strStaTipo]);
        }

        if ($this->objFalha !== null) {
            throw $this->objFalha;
        }

        $this->arrRastro[] = ['tipo' => $strStaTipo, 'texto' => $strTexto];

        return null;
    }
}
