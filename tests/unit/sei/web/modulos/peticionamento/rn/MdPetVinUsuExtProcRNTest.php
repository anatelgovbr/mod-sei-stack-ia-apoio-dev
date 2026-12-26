<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/PeticionamentoIntegracao.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetVinUsuExtProcRN.php';

/** RF-PET-031: recusa do motivo antes de consultar, gerar documento ou gravar. */
#[CoversClass(MdPetVinUsuExtProcRN::class)]
final class MdPetVinUsuExtProcRNTest extends BaseTest
{
    private const MSG_RECUSA = "A opera\xE7\xE3o n\xE3o foi realizada por envolver conte\xFAdo n\xE3o permitido por restri\xE7\xE3o de seguran\xE7a. Revise o que est\xE1 inserindo e tente novamente.";

    protected function tearDown(): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', null);
        parent::tearDown();
    }

    #[DataProvider('motivosRecusados')]
    public function testRecusaMotivoAntesDeConsultarOuGravar(string $strOperacao, string $strNivel, string $strMotivo): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $arrDados = ['hdnTpDocumento' => $strOperacao, 'txtJustificativa' => $strMotivo, 'tpVinc' => 'J'];

        $e = self::capturarInfraException(fn() => (new MdPetVinUsuExtProcRN())->gerarProcedimentoVinculoProcuracaoMotivo($arrDados));

        self::assertSame([self::MSG_RECUSA], self::listarValidacoes($e));
        self::assertSame([], $this->objBanco->arrConsultas);
        self::assertSame([], $this->objBanco->arrComandos);
        self::assertSame([], $this->objBanco->arrSequencias);
    }

    public static function motivosRecusados(): iterable
    {
        yield 'revogar com termo bloqueado no nivel B' => ['revogar', 'B', 'Eu n' . "\xE3" . 'o quero mais setRequestHeader na minha vida'];
        yield 'renunciar com termo bloqueado no nivel B' => ['renunciar', 'B', 'Eu n' . "\xE3" . 'o quero mais setRequestHeader na minha vida'];
        yield 'revogar com script no nivel A' => ['revogar', 'A', '<script>alert(1)</script>'];
        yield 'renunciar com evento no nivel A' => ['renunciar', 'A', '<img src=x onerror=alert(1)>'];
    }

    #[DataProvider('motivosAceitos')]
    public function testMotivoAceitoContinuaAOperacaoSemOcultarFalhaDoBanco(string $strOperacao, string $strNivel, string $strMotivo): void
    {
        self::definirEstatico(SeiINT::class, 'NIVEL_VERIFICACAO_ROTINA', $strNivel);
        $objFalha = new InfraException('Falha de banco do teste.');
        $this->objBanco->falharCom($objFalha);
        $arrDados = ['hdnTpDocumento' => $strOperacao, 'txtJustificativa' => $strMotivo, 'tpVinc' => 'J'];

        $e = self::capturarInfraException(fn() => (new MdPetVinUsuExtProcRN())->gerarProcedimentoVinculoProcuracaoMotivo($arrDados));

        self::assertSame([], self::listarValidacoes($e));
        self::assertStringContainsString($objFalha->getMessage(), $e->__toString());
        self::assertCount(1, $this->objBanco->arrConsultas);
        self::assertSame([], $this->objBanco->arrComandos);
    }

    public static function motivosAceitos(): iterable
    {
        yield 'revogar com motivo comum no nivel B' => ['revogar', 'B', 'Nao quero manter a procuracao.'];
        yield 'renunciar com motivo comum no nivel B' => ['renunciar', 'B', 'Nao quero manter a procuracao.'];
        yield 'revogar com comparacoes no nivel A' => ['revogar', 'A', 'A & B, 5 < 6 e 7 > 3'];
        yield 'renunciar com termo basico no nivel A' => ['renunciar', 'A', 'Registro: setRequestHeader'];
        yield 'revogar com script no nivel N' => ['revogar', 'N', '<script>alert(1)</script>'];
        yield 'renunciar com script no nivel N' => ['renunciar', 'N', '<script>alert(1)</script>'];
    }
}
