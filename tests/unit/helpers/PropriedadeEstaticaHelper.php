<?php

/**
 * Helpers de propriedade estática: lê e altera uma propriedade estática, mesmo privada, sem mudar a classe.
 */
trait PropriedadeEstaticaHelper
{
    /**
     * Altera uma propriedade estática, mesmo privada, sem mudar a classe.
     *
     * @param class-string $strClasse
     * @param string $strPropriedade
     * @param mixed $valor
     * @return void
     */
    protected static function definirEstatico(string $strClasse, string $strPropriedade, mixed $valor): void
    {
        (new ReflectionProperty($strClasse, $strPropriedade))->setValue(null, $valor);
    }

    /**
     * Lê uma propriedade estática, mesmo privada.
     *
     * @param class-string $strClasse
     * @param string $strPropriedade
     * @return mixed
     */
    protected static function lerEstatico(string $strClasse, string $strPropriedade): mixed
    {
        return (new ReflectionProperty($strClasse, $strPropriedade))->getValue();
    }
}
