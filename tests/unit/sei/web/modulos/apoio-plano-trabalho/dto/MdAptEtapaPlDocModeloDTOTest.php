<?php

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Mapeamento da tabela do módulo APT. Requisito: RT-APT-007 (nomes instalados da tabela e da coluna).
 * O SQL é montado pelo InfraBD sem executar, com o segundo parâmetro de consultar/listar.
 */
#[CoversClass(MdAptEtapaPlDocModeloDTO::class)]
#[CoversClass(MdAptEtapaPlDocModeloBD::class)]
final class MdAptEtapaPlDocModeloDTOTest extends BaseTest
{
    public function testMapeiaATabelaEASequenciaInstaladas(): void
    {
        $objDTO = new MdAptEtapaPlDocModeloDTO();

        self::assertSame('md_apt_etapa_pl_doc_modelo', $objDTO->getStrNomeTabela());
        self::assertSame('seq_md_apt_etapa_pl_doc_modelo', $objDTO->getStrNomeSequenciaNativa());
    }

    public function testMapeiaAsColunasDaTabelaDoModulo(): void
    {
        $objDTO = new MdAptEtapaPlDocModeloDTO();
        $objDTO->retTodos();
        $arrAtributos = $objDTO->getArrAtributos();

        $arrColunasProprias = [];
        foreach ($arrAtributos as $strNome => $arrAtributo) {
            if ($arrAtributo[InfraDTO::$POS_ATRIBUTO_TAB_ORIGEM] !== null) {
                continue;
            }
            $arrColunasProprias[$strNome] = $arrAtributo[InfraDTO::$POS_ATRIBUTO_PREFIXO] . ' ' . $arrAtributo[InfraDTO::$POS_ATRIBUTO_CAMPO_SQL];
        }
        ksort($arrColunasProprias);

        self::assertSame([
            'IdDocumento' => 'Dbl id_documento',
            'IdItemEtapa' => 'Num id_item_etapa',
            'IdMdAptEtapaPlDocModelo' => 'Num id_md_apt_etapa_pl_doc_modelo',
        ], $arrColunasProprias);
    }

    public function testChavePrimariaUsaSequenciaNativa(): void
    {
        $objDTO = new MdAptEtapaPlDocModeloDTO();
        $objDTO->montarChaves();

        self::assertSame(['IdMdAptEtapaPlDocModelo' => InfraDTO::$TIPO_PK_NATIVA], $objDTO->getArrPK());
    }

    public function testConsultaPorItemLeOProtocoloDoDocumentoModelo(): void
    {
        $objDTO = new MdAptEtapaPlDocModeloDTO();
        $objDTO->setNumIdItemEtapa(7);
        $objDTO->retNumIdMdAptEtapaPlDocModelo();
        $objDTO->retDblIdDocumento();
        $objDTO->retStrProtocoloFormatado();

        $strSql = (new MdAptEtapaPlDocModeloBD($this->objBanco))->consultar($objDTO, true);

        self::assertStringContainsString('prot.protocolo_formatado AS protocoloformatado', $strSql);
        self::assertMatchesRegularExpression('/JOIN protocolo prot\s+ON md_apt_etapa_pl_doc_modelo\.id_documento=prot\.id_protocolo/', $strSql);
        self::assertStringEndsWith('WHERE md_apt_etapa_pl_doc_modelo.id_item_etapa=7;', $strSql);
    }

    public function testConsultaDoNomeDoItemLigaItemEtapaEPlanoDeTrabalho(): void
    {
        $objDTO = new MdAptEtapaPlDocModeloDTO();
        $objDTO->retStrNomeItemEtapa();
        $objDTO->retStrNomeEtapaTrabalho();
        $objDTO->retStrNomePlanoTrabalho();

        $strSql = (new MdAptEtapaPlDocModeloBD($this->objBanco))->listar($objDTO, true);

        self::assertStringContainsString('ON md_apt_etapa_pl_doc_modelo.id_item_etapa=item_etapa.id_item_etapa', $strSql);
        self::assertStringContainsString('ON item_etapa.id_etapa_trabalho=etapa_trabalho.id_etapa_trabalho', $strSql);
        self::assertStringContainsString('ON etapa_trabalho.id_plano_trabalho=plano_trabalho.id_plano_trabalho', $strSql);
    }
}
