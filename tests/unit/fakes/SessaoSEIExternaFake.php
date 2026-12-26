<?php

/**
 * Test double da SessaoSEIExterna para testes unitсrios.
 *
 * Nуo lъ a sessуo PHP nem valida o login. Os atributos ficam em $_SESSION, como na sessуo real, e o BaseTest limpa
 * $_SESSION depois de cada teste.
 */
class SessaoSEIExternaFake extends SessaoSEIExterna
{
    /** Nуo chama o construtor da SessaoSEIExterna, que lъ a configuraчуo SessaoSEI, ausente nos testes. */
    public function __construct()
    {
    }

    public function getStrSiglaOrgaoSistema()
    {
        return 'ABC';
    }

    public function getStrSiglaSistema()
    {
        return 'SEI';
    }
}
