<?php
/**
 * @table Restaurantes participantes do programa de alimentacao institucional
 * @column id_md_exe_restaurante Identificador do restaurante
 * @column nome Nome do estabelecimento
 * @column endereco Endereco de atendimento
 * @column sin_ativo S=Ativo, N=Inativo
 */
class MdExemploRestauranteDTO extends InfraDTO {

    public function getStrNomeTabela() {
        return "md_exe_restaurante";
    }

    public function montar() {

        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, "IdRestaurante", "id_md_exe_restaurante");
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_STR, "Nome", "nome");
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_STR, "Endereco", "endereco");
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_STR, "SinAtivo", "sin_ativo");

        $this->configurarPK("IdRestaurante", InfraDTO::$TIPO_PK_NATIVA);
        $this->configurarExclusaoLogica("SinAtivo", "N");
    }
}