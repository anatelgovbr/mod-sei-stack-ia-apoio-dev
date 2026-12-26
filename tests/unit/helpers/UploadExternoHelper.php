<?php

/**
 * Helper do upload do Peticionamento Externo: marca o arquivo temporário como enviado pela sessão externa do teste, como
 * faz PeticionamentoIntegracao::processarUploadExterno (RT-PET-042). A remoção e a conclusão só aceitam arquivo marcado.
 */
trait UploadExternoHelper
{
    /**
     * @param string ...$arrNomes nomes dos arquivos na área temporária
     * @return void
     */
    protected static function registrarUploadExterno(string ...$arrNomes): void
    {
        $objSessaoExterna = SessaoSEIExterna::getInstance();
        $arrArquivos = $objSessaoExterna->isSetAtributo(PeticionamentoIntegracao::ATRIBUTO_ARQUIVOS_UPLOAD_EXTERNO)
            ? $objSessaoExterna->getAtributo(PeticionamentoIntegracao::ATRIBUTO_ARQUIVOS_UPLOAD_EXTERNO)
            : [];

        foreach ($arrNomes as $strNome) {
            $arrArquivos[$strNome] = 'S';
        }

        $objSessaoExterna->setAtributo(PeticionamentoIntegracao::ATRIBUTO_ARQUIVOS_UPLOAD_EXTERNO, $arrArquivos);
    }
}
