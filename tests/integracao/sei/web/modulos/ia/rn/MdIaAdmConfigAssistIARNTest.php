<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/IntegracaoIaHelper.php';

/**
 * Sinalizador Buscar na Web da configuração do Assistente com banco real (relatório 12/09, IA-003): só S ou N chega à
 * tabela; outro valor é recusado e o valor gravado continua o mesmo.
 */
#[CoversClass(MdIaAdmConfigAssistIARN::class)]
final class MdIaAdmConfigAssistIARNTest extends TestCase
{
    use IntegracaoIaHelper;

    private ?string $strValorOriginal = null;

    private int $numIdConfiguracao = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->simularUsuarioInterno();
        $arrConfiguracao = $this->linhas('select id_md_ia_adm_conf_assist_ia as id, sin_buscar_web as v from md_ia_adm_config_assist_ia')[0];
        $this->numIdConfiguracao = (int) $arrConfiguracao['id'];
        $this->strValorOriginal = $arrConfiguracao['v'];
        $this->executar("update md_ia_adm_config_assist_ia set sin_buscar_web='N' where id_md_ia_adm_conf_assist_ia=" . $this->numIdConfiguracao);
    }

    protected function tearDown(): void
    {
        $strValor = $this->strValorOriginal === null ? 'null' : "'" . $this->strValorOriginal . "'";
        $this->executar('update md_ia_adm_config_assist_ia set sin_buscar_web=' . $strValor . ' where id_md_ia_adm_conf_assist_ia=' . $this->numIdConfiguracao);
        parent::tearDown();
    }

    #[DataProvider('valoresDeBuscarNaWeb')]
    public function testAlterarSoGravaBuscarNaWebComSOuN(string $strValor, string $strGravadoEsperado, bool $bolRecusaEsperada): void
    {
        // Arrange
        $objMdIaAdmConfigAssistIADTO = new MdIaAdmConfigAssistIADTO();
        $objMdIaAdmConfigAssistIADTO->setNumIdMdIaAdmConfigAssistIA($this->numIdConfiguracao);
        $objMdIaAdmConfigAssistIADTO->setStrSinBuscarWeb($strValor);

        // Act
        $strErro = $this->capturarErro(fn() => (new MdIaAdmConfigAssistIARN())->alterar($objMdIaAdmConfigAssistIADTO));

        // Assert
        self::assertSame($bolRecusaEsperada, str_contains($strErro, 'Buscar na Web não informado.'), $strErro);
        self::assertSame($strGravadoEsperado, $this->linhas('select sin_buscar_web as v from md_ia_adm_config_assist_ia where id_md_ia_adm_conf_assist_ia=' . $this->numIdConfiguracao)[0]['v']);
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function valoresDeBuscarNaWeb(): iterable
    {
        yield 'sim' => ['S', 'S', false];
        yield 'outro texto' => ['X', 'N', true];
        yield 'minúscula' => ['s', 'N', true];
    }
}
