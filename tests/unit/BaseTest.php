<?php

use PHPUnit\Framework\TestCase;

/**
 * Base dos testes unitários do SEI.
 *
 * Antes de cada teste, troca as instâncias únicas do BancoSEI, da SessaoSEI, da SessaoSEIExterna e do LogSEI pelos test doubles, sem
 * alterar o código testado. Depois de cada teste, devolve as instâncias únicas ao estado inicial.
 * Os helpers vêm dos traits de helpers/.
 */
abstract class BaseTest extends TestCase
{
    use PropriedadeEstaticaHelper;
    use ValidacaoHelper;
    use BancoHelper;
    use RastroHelper;
    use FalhaHelper;

    protected BancoSEIFake $objBanco;
    protected SessaoSEIFake $objSessao;
    protected SessaoSEIExternaFake $objSessaoExterna;
    protected LogSEIFake $objLog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->limparInstanciasUnicas();
        $this->objBanco = new BancoSEIFake();
        $this->objSessao = new SessaoSEIFake();
        self::definirEstatico(BancoSEI::class, 'instance', $this->objBanco);
        self::definirEstatico(SessaoSEI::class, 'instance', $this->objSessao);
        $this->objSessaoExterna = new SessaoSEIExternaFake();
        self::definirEstatico(SessaoSEIExterna::class, 'instance', $this->objSessaoExterna);
        $this->objLog = new LogSEIFake($this->objBanco);
        self::definirEstatico(LogSEI::class, 'instance', $this->objLog);
    }

    protected function tearDown(): void
    {
        $this->limparInstanciasUnicas();
        parent::tearDown();
    }

    private function limparInstanciasUnicas(): void
    {
        self::definirEstatico(BancoSEI::class, 'instance', null);
        self::definirEstatico(SessaoSEI::class, 'instance', null);
        self::definirEstatico(SessaoSEIExterna::class, 'instance', null);
        self::definirEstatico(LogSEI::class, 'instance', null);
        self::definirEstatico(InfraRN::class, 'objInfraIBanco', null);
        $_POST = [];
        $_SESSION = [];

        if (class_exists(MdPetRastreioINT::class, false)) {
            self::definirEstatico(MdPetRastreioINT::class, 'strUuid', null);
            self::definirEstatico(MdPetRastreioINT::class, 'arrPassosDaTransacao', []);
            self::definirEstatico(MdPetRastreioINT::class, 'numPassoDoRollback', 0);
        }

        if (class_exists(MdLitSoapClienteRN::class, false)) {
            self::definirEstatico(MdLitSoapClienteRN::class, 'arrLogPendente', []);
            self::definirEstatico(MdLitSoapClienteRN::class, 'bolGravacaoAgendada', false);
            self::definirEstatico(MdLitSoapClienteRN::class, 'strAgendamento', null);
        }
    }
}
