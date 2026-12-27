<?php

try {
    SessaoSEI::getInstance()->validarLink();
    SessaoSEI::getInstance()->validarPermissao('md_rt_exemplo_listar');
    $numId = (int) PaginaSEI::GET('id');
} catch (Exception $objErro) {
    PaginaSEI::getInstance()->processarExcecao($objErro);
}
