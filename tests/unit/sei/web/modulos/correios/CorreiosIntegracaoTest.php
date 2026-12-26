<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/correios/CorreiosIntegracao.php';
require_once '/opt/sei/web/modulos/correios/dto/MdCorExpedicaoSolicitadaDTO.php';
require_once '/opt/sei/web/modulos/correios/bd/MdCorExpedicaoSolicitadaBD.php';
require_once '/opt/sei/web/modulos/correios/rn/MdCorExpedicaoSolicitadaRN.php';
require_once '/opt/sei/web/modulos/correios/dto/MdCorExpedicaoAndamentoDTO.php';
require_once '/opt/sei/web/modulos/correios/bd/MdCorExpedicaoAndamentoBD.php';
require_once '/opt/sei/web/modulos/correios/rn/MdCorExpedicaoAndamentoRN.php';
require_once '/opt/sei/web/modulos/correios/rn/MdCorListaStatusRN.php';

/**
 * Eventos de conclusão e de bloqueio de processo do módulo Correios: a unidade que tem solicitação
 * de expedição com AR pendente no processo não conclui nem bloqueia. O banco e a sessão são test doubles.
 */
#[CoversClass(CorreiosIntegracao::class)]
final class CorreiosIntegracaoTest extends BaseTest
{
    private const SOLICITACAO_PENDENTE = [
        'idmdcorexpedicaosolicitada' => 1,
        'codigorastreamento' => null,
        'iddocumentoprincipal' => 10,
        'idprocedimento' => 5,
        'protocoloformatado' => '53500.000001/2026-01',
    ];

    #[DataProvider('eventosBarrados')]
    public function testEventoComSolicitacaoPendenteNaUnidadeInformaAUnidade(string $strEvento, string $strMensagem): void
    {
        $this->objBanco->responder('/ FROM md_cor_expedicao_solicitad\b/', [self::SOLICITACAO_PENDENTE]);
        $objProcedimentoAPI = new ProcedimentoAPI();
        $objProcedimentoAPI->setIdProcedimento(5);

        $e = self::capturarInfraException(fn() => (new CorreiosIntegracao())->$strEvento([$objProcedimentoAPI]));

        self::assertSame([$strMensagem], self::listarValidacoes($e));
    }

    /** @return iterable<string, array{string, string}> */
    public static function eventosBarrados(): iterable
    {
        yield 'concluir' => ['concluirProcesso', 'SEI Correios: Não é permitido Concluir o processo 53500.000001/2026-01, pois o mesmo possui Solicitação de Expedição pelos Correios em andamento nesta unidade.'];
        yield 'bloquear' => ['bloquearProcesso', 'SEI Correios: Não é permitido Bloquear o processo 53500.000001/2026-01, pois o mesmo possui Solicitação de Expedição pelos Correios em andamento nesta unidade.'];
    }

    #[DataProvider('eventos')]
    public function testEventoSemSolicitacaoPendenteNaUnidadeSegue(string $strEvento): void
    {
        $objProcedimentoAPI = new ProcedimentoAPI();
        $objProcedimentoAPI->setIdProcedimento(5);

        (new CorreiosIntegracao())->$strEvento([$objProcedimentoAPI]);

        self::assertCount(1, $this->objBanco->arrConsultas);
    }

    /** @return iterable<string, array{string}> */
    public static function eventos(): iterable
    {
        yield 'concluir' => ['concluirProcesso'];
        yield 'bloquear' => ['bloquearProcesso'];
    }
}
