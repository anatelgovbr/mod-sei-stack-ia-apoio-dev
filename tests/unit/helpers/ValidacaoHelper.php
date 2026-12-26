<?php

/**
 * Helpers de InfraException: captura a exceção lançada e lista as mensagens de validação.
 */
trait ValidacaoHelper
{
    /**
     * Executa a função e devolve a InfraException lançada. Falha o teste se nada for lançado.
     *
     * @param callable $funcao
     * @return InfraException
     */
    protected static function capturarInfraException(callable $funcao): InfraException
    {
        try {
            $funcao();
        } catch (InfraException $e) {
            return $e;
        }
        self::fail('Era esperada uma InfraException.');
    }

    /**
     * Mensagens de validação da exceção, na ordem.
     *
     * @param InfraException $e
     * @return list<string>
     */
    protected static function listarValidacoes(InfraException $e): array
    {
        $arrMensagens = [];
        foreach ((array) $e->getArrObjInfraValidacao() as $objInfraValidacaoDTO) {
            $arrMensagens[] = $objInfraValidacaoDTO->getStrDescricao();
        }
        return $arrMensagens;
    }
}
