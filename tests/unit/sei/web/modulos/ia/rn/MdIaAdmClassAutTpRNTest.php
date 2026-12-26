<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O modulo IA nao esta na ConfiguracaoSEI.php dos testes; carrega as classes dele sob demanda.
spl_autoload_register(static function (string $strClasse): void {
    foreach (['dto', 'rn', 'bd', 'int'] as $strPasta) {
        $strArquivo = '/opt/sei/web/modulos/ia/' . $strPasta . '/' . $strClasse . '.php';
        if (is_file($strArquivo)) {
            require_once $strArquivo;
            return;
        }
    }
});

/**
 * Listagem da configuracao "tipo de processo x meta ODS" exige o recurso de leitura das metas ODS.
 * O banco e a sessao sao test doubles.
 */
#[CoversClass(MdIaAdmClassAutTpRN::class)]
final class MdIaAdmClassAutTpRNTest extends BaseTest
{
    #[DataProvider('permissoesDeLeitura')]
    public function testListarExigeRecursoDeLeituraDasMetasOds(array $arrRecursosNegados, ?int $numQuantidadeEsperada): void
    {
        foreach ($arrRecursosNegados as $strRecurso) {
            $this->objSessao->negarPermissao($strRecurso);
        }
        $this->objBanco->responder('/FROM md_ia_adm_class_aut_tp\b/', [['idmdiaadmmetaods' => 1, 'idtipoprocedimento' => 100]]);
        $objMdIaAdmClassAutTpDTO = new MdIaAdmClassAutTpDTO();
        $objMdIaAdmClassAutTpDTO->retNumIdMdIaAdmMetaOds();
        $objMdIaAdmClassAutTpDTO->retNumIdTipoProcedimento();

        try {
            $varResultado = count((new MdIaAdmClassAutTpRN())->listar($objMdIaAdmClassAutTpDTO));
        } catch (InfraException $e) {
            $varResultado = null;
        }

        self::assertSame($numQuantidadeEsperada, $varResultado);
        self::assertContains('md_ia_adm_meta_ods_listar', $this->objSessao->arrRecursosValidados);
    }

    /** @return iterable<string, array{list<string>, ?int}> */
    public static function permissoesDeLeitura(): iterable
    {
        yield 'usuario com leitura das metas ODS' => [[], 1];
        yield 'usuario sem leitura das metas ODS' => [['md_ia_adm_meta_ods_listar'], null];
    }
}
