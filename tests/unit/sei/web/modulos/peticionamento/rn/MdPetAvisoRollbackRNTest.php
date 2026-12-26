<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/int/MdPetRastreioINT.php';
require_once '/opt/sei/web/modulos/peticionamento/int/MdPetExcecaoINT.php';
require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetAvisoRollbackRN.php';

/**
 * RT-PET-021: aviso ao administrador do SEI quando a conclusão do Peticionamento Externo aciona o rollback físico e quando
 * ele falha (ADR-PET-009). O banco é test double, e o envio é substituído, porque o teste não abre conexão de e-mail.
 */
#[CoversClass(MdPetAvisoRollbackRN::class)]
final class MdPetAvisoRollbackRNTest extends BaseTest
{
    private const UUID = '11111111-2222-4333-8444-555555555555';
    private const MSG_LIMITE_PDF = 'O tamanho máximo permitido para arquivos PDF é 1Mb.';
    private const MSG_GENERICA = 'Não foi possível concluir o Peticionamento Intercorrente, e nenhum documento foi incluído. Tente novamente. Se o erro continuar, entre em contato com a gestão do SEI deste órgão.';

    protected function setUp(): void
    {
        parent::setUp();
        self::definirEstatico(MdPetRastreioINT::class, 'strUuid', self::UUID);
    }

    /**
     * @return MdPetAvisoRollbackRN&\PHPUnit\Framework\MockObject\MockObject
     */
    private function montarRNComEnvioSubstituido(): MdPetAvisoRollbackRN
    {
        return $this->getMockBuilder(MdPetAvisoRollbackRN::class)->onlyMethods(['enviarEmail'])->getMock();
    }

    /**
     * O e-mail traz o motivo que o usuário recebeu. Só a falha técnica, em que o usuário recebe a mensagem genérica, traz
     * também a classe e a mensagem da causa raiz, em uma linha e cortada no tamanho máximo, sem a trilha.
     *
     * @param array{erro: Closure(): Throwable, motivo: string} $preparar
     * @param array{assunto: string, corpo: string, rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('acionamentos')]
    public function testAvisoDeAcionamentoLevaOMotivoEOErroTecnicoSoNaFalhaTecnica(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->responderParametrosDeEmail();
        $objRN = $this->montarRNComEnvioSubstituido();
        $arrEmail = [];
        $objRN->expects($this->once())->method('enviarEmail')->willReturnCallback(static function (string ...$arrCampos) use (&$arrEmail): void {
            $arrEmail = $arrCampos;
        });

        // Act
        $objRN->avisarAcionamento('Peticionamento Intercorrente', 'processo 53500.000001/2026-01', $preparar['erro'](), $preparar['motivo']);

        // Assert
        self::assertSame($resultadoEsperado['assunto'], $arrEmail[2]);
        self::assertSame($resultadoEsperado['corpo'], preg_replace('/\.php:\d+/', '.php:<linha>', $arrEmail[3]));
        self::assertSame($resultadoEsperado['rastro'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{erro: Closure(): Throwable, motivo: string}, resultadoEsperado: array{assunto: string, corpo: string, rastro: list<string>}}> */
    public static function acionamentos(): iterable
    {
        $strInicio = "O rollback foi acionado e terminou: a operação foi desfeita.\n\n"
            . "Fluxo: Peticionamento Intercorrente\n"
            . "Referência: processo 53500.000001/2026-01\n";
        $strFim = 'Rastreio: pet=' . self::UUID . "\n\n"
            . 'Os passos da requisição estão no log do SEI. Pesquise por pet=' . self::UUID . '.';
        $arrComum = [
            'assunto' => 'SEI Peticionamento: rollback acionado (Peticionamento Intercorrente)',
            'rastro' => ['Aviso enviado por e-mail ao administrador do SEI: rollback acionado.'],
        ];

        yield 'validação do core: só o motivo' => [
            'preparar' => ['erro' => fn() => self::criarValidacao(self::MSG_LIMITE_PDF), 'motivo' => self::MSG_LIMITE_PDF],
            'resultadoEsperado' => $arrComum + [
                'corpo' => $strInicio
                    . 'Motivo: ' . self::MSG_LIMITE_PDF . "\n"
                    . "Causa: InfraException em MdPetAvisoRollbackRNTest.php:<linha>\n"
                    . $strFim,
            ],
        ];
        yield 'falha técnica: motivo genérico e erro da causa raiz' => [
            'preparar' => [
                'erro' => fn() => new InfraException('Erro incluindo documento.', new RuntimeException('Duplicate entry 5 for key PRIMARY')),
                'motivo' => self::MSG_GENERICA,
            ],
            'resultadoEsperado' => $arrComum + [
                'corpo' => $strInicio
                    . 'Motivo: ' . self::MSG_GENERICA . "\n"
                    . "Erro técnico: RuntimeException: Duplicate entry 5 for key PRIMARY\n"
                    . "Causa: RuntimeException em MdPetAvisoRollbackRNTest.php:<linha>\n"
                    . $strFim,
            ],
        ];
        yield 'falha técnica com quebra de linha e mensagem longa: uma linha cortada' => [
            'preparar' => ['erro' => fn() => new RuntimeException("Falha\n" . str_repeat('x', 600)), 'motivo' => self::MSG_GENERICA],
            'resultadoEsperado' => $arrComum + [
                'corpo' => $strInicio
                    . 'Motivo: ' . self::MSG_GENERICA . "\n"
                    . 'Erro técnico: RuntimeException: ' . substr('Falha ' . str_repeat('x', 600), 0, 500) . " (mensagem cortada)\n"
                    . "Causa: RuntimeException em MdPetAvisoRollbackRNTest.php:<linha>\n"
                    . $strFim,
            ],
        ];
    }

    /**
     * O aviso da falha traz o motivo da etapa e o erro do rollback, que deixa o processo para correção manual.
     *
     * @param array{erro: Closure(): Throwable, motivo: string} $preparar
     * @param array{assunto: string, corpo: string, rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('falhasDoRollback')]
    public function testAvisoDeFalhaLevaOMotivoDaEtapaEOErroDoRollback(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->responderParametrosDeEmail();
        $objRN = $this->montarRNComEnvioSubstituido();
        $arrEmail = [];
        $objRN->expects($this->once())->method('enviarEmail')->willReturnCallback(static function (string ...$arrCampos) use (&$arrEmail): void {
            $arrEmail = $arrCampos;
        });
        $objErroRollback = new RuntimeException('Registro não encontrado em md_pet_rel_recibo_protoc.');

        // Act
        $objRN->avisarFalha('Encerramento do Responsável Legal', 'vínculo 3', $preparar['erro'](), $objErroRollback, $preparar['motivo']);

        // Assert
        self::assertSame($resultadoEsperado['assunto'], $arrEmail[2]);
        self::assertSame($resultadoEsperado['corpo'], preg_replace('/\.php:\d+/', '.php:<linha>', $arrEmail[3]));
        self::assertSame($resultadoEsperado['rastro'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{erro: Closure(): Throwable, motivo: string}, resultadoEsperado: array{assunto: string, corpo: string, rastro: list<string>}}> */
    public static function falhasDoRollback(): iterable
    {
        $strInicio = "O rollback falhou: o que foi gravado continua no banco e precisa de correção manual.\n\n"
            . "Fluxo: Encerramento do Responsável Legal\n"
            . "Referência: vínculo 3\n";
        $strFim = "Erro do rollback: RuntimeException: Registro não encontrado em md_pet_rel_recibo_protoc.\n"
            . "Causa da falha no rollback: RuntimeException em MdPetAvisoRollbackRNTest.php:<linha>\n"
            . 'Rastreio: pet=' . self::UUID . "\n\n"
            . 'Os passos da requisição estão no log do SEI. Pesquise por pet=' . self::UUID . '.';
        $arrComum = [
            'assunto' => 'SEI Peticionamento: rollback falhou (Encerramento do Responsável Legal)',
            'rastro' => ['Aviso enviado por e-mail ao administrador do SEI: rollback falhou.'],
        ];

        yield 'validação na etapa' => [
            'preparar' => ['erro' => fn() => self::criarValidacao(self::MSG_LIMITE_PDF), 'motivo' => self::MSG_LIMITE_PDF],
            'resultadoEsperado' => $arrComum + [
                'corpo' => $strInicio
                    . 'Motivo da falha na etapa: ' . self::MSG_LIMITE_PDF . "\n"
                    . "Causa: InfraException em MdPetAvisoRollbackRNTest.php:<linha>\n"
                    . $strFim,
            ],
        ];
        yield 'falha técnica na etapa' => [
            'preparar' => ['erro' => fn() => new RuntimeException('Lock wait timeout exceeded'), 'motivo' => self::MSG_GENERICA],
            'resultadoEsperado' => $arrComum + [
                'corpo' => $strInicio
                    . 'Motivo da falha na etapa: ' . self::MSG_GENERICA . "\n"
                    . "Erro técnico: RuntimeException: Lock wait timeout exceeded\n"
                    . "Causa: RuntimeException em MdPetAvisoRollbackRNTest.php:<linha>\n"
                    . $strFim,
            ],
        ];
    }

    /**
     * Remetente e destinatário vêm dos parâmetros do SEI.
     *
     * @param array{email: string} $preparar
     * @param array{parametros: list<string>} $resultadoEsperado
     */
    #[DataProvider('parametrosDoEnvio')]
    public function testAvisoUsaOsParametrosDeEmailDoSei(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM\s+infra_parametro\b/', [['valor' => $preparar['email']]]);
        $objRN = $this->montarRNComEnvioSubstituido();
        $objRN->expects($this->once())->method('enviarEmail')->with($preparar['email'], $preparar['email'], self::anything(), self::anything());

        // Act
        $objRN->avisarAcionamento('Peticionamento de Processo Novo', 'processo 53500.000001/2026-01', new InfraException('Falha na etapa.'), self::MSG_GENERICA);

        // Assert
        self::assertSame($resultadoEsperado['parametros'], array_merge(...array_map(self::listarValoresLigados(...), $this->objBanco->arrConsultas)));
    }

    /** @return iterable<string, array{preparar: array{email: string}, resultadoEsperado: array{parametros: list<string>}}> */
    public static function parametrosDoEnvio(): iterable
    {
        yield 'sistema e administrador' => [
            'preparar' => ['email' => 'sei@orgao.gov.br'],
            'resultadoEsperado' => ['parametros' => ['SEI_EMAIL_SISTEMA', 'SEI_EMAIL_ADMINISTRADOR']],
        ];
    }

    /**
     * A falha no envio fica no rastro e não muda o resultado da operação, que já terminou.
     *
     * @param array{falha: string} $preparar
     * @param array{rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('falhasNoEnvio')]
    public function testFalhaNoEnvioFicaNoRastroSemInterromper(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->responderParametrosDeEmail();
        $objRN = $this->montarRNComEnvioSubstituido();
        $objRN->method('enviarEmail')->willThrowException(new InfraException($preparar['falha']));

        // Act
        $objRN->avisarAcionamento('Peticionamento de Processo Novo', 'processo 53500.000001/2026-01', new InfraException('Falha na etapa.'), self::MSG_GENERICA);

        // Assert
        self::assertSame($resultadoEsperado['rastro'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{falha: string}, resultadoEsperado: array{rastro: list<string>}}> */
    public static function falhasNoEnvio(): iterable
    {
        yield 'servidor de e-mail fora do ar' => [
            'preparar' => ['falha' => 'SMTP connect() failed.'],
            'resultadoEsperado' => ['rastro' => ['O aviso por e-mail ao administrador do SEI (rollback acionado) não foi enviado. Local técnico: InfraException em <local>.']],
        ];
    }

    /**
     * Sem o parâmetro cadastrado, o aviso não sai, e o fluxo segue.
     *
     * @param array{fluxo: string} $preparar
     * @param array{rastro: list<string>} $resultadoEsperado
     */
    #[DataProvider('parametrosAusentes')]
    public function testParametroAusenteFicaNoRastroSemInterromper(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $objRN = $this->montarRNComEnvioSubstituido();
        $objRN->expects($this->never())->method('enviarEmail');

        // Act
        $objRN->avisarAcionamento($preparar['fluxo'], 'processo 53500.000001/2026-01', new InfraException('Falha na etapa.'), self::MSG_GENERICA);

        // Assert
        self::assertSame($resultadoEsperado['rastro'], $this->listarRastro());
    }

    /** @return iterable<string, array{preparar: array{fluxo: string}, resultadoEsperado: array{rastro: list<string>}}> */
    public static function parametrosAusentes(): iterable
    {
        yield 'parâmetro não cadastrado' => [
            'preparar' => ['fluxo' => 'Peticionamento de Processo Novo'],
            'resultadoEsperado' => ['rastro' => ['O aviso por e-mail ao administrador do SEI (rollback acionado) não foi enviado. Local técnico: InfraException em <local>.']],
        ];
    }

    private static function criarValidacao(string $strMensagem): InfraException
    {
        $objValidacao = new InfraException();
        $objValidacao->adicionarValidacao($strMensagem);

        return $objValidacao;
    }
}
