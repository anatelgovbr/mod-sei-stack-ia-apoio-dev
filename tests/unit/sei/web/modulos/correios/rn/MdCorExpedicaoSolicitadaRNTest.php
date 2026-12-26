<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/correios/dto/MdCorExpedicaoSolicitadaDTO.php';
require_once '/opt/sei/web/modulos/correios/bd/MdCorExpedicaoSolicitadaBD.php';
require_once '/opt/sei/web/modulos/correios/rn/MdCorExpedicaoSolicitadaRN.php';

/**
 * Solicitação de expedição com AR pendente que impede concluir ou bloquear o processo: só conta a
 * solicitação feita pela unidade atual. O banco e a sessão são test doubles.
 */
#[CoversClass(MdCorExpedicaoSolicitadaRN::class)]
final class MdCorExpedicaoSolicitadaRNTest extends BaseTest
{
    #[DataProvider('unidadesDaSessao')]
    public function testValidarAguardandoRetornoArConsultaSoAUnidadeAtual(int $numIdUnidade): void
    {
        self::definirEstatico(SessaoSEI::class, 'instance', new SessaoSEIFake(100000001, $numIdUnidade));
        $objProcedimentoAPI = new ProcedimentoAPI();
        $objProcedimentoAPI->setIdProcedimento(5);

        (new MdCorExpedicaoSolicitadaRN())->validarExistenciaObjetoAguardandoRetornoAR([$objProcedimentoAPI]);

        $arrConsulta = $this->objBanco->arrConsultas[0];
        self::assertMatchesRegularExpression('/md_cor_expedicao_solicitad\.id_unidade\s*=\s*\?/', $arrConsulta['sql']);
        self::assertContainsEquals($numIdUnidade, self::listarValoresLigados($arrConsulta));
    }

    /** @return iterable<string, array{int}> */
    public static function unidadesDaSessao(): iterable
    {
        yield 'unidade solicitante' => [110000001];
        yield 'outra unidade' => [110000099];
    }
}
