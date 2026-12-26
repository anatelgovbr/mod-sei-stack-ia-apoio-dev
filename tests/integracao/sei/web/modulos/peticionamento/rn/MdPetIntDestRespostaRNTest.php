<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Resposta a Intimação com banco real (ADR-PET-010): a conferência antes de gravar recusa o arquivo acima do limite de
 * tamanho do SEI, lido da tabela de extensões e do parâmetro SEI_TAM_MB_DOC_EXTERNO, sem gravar nada. A pasta temporária
 * do serviço de integração aceita escrita, o que o teste unitário não tem.
 */
#[CoversClass(MdPetIntDestRespostaRN::class)]
final class MdPetIntDestRespostaRNTest extends BaseIntegracaoTest
{
    private const MB = 1048576;

    /** @var array<string, string|null> limite original de cada extensão trocada pelo teste */
    private array $arrLimitesOriginais = [];

    protected function tearDown(): void
    {
        foreach ($this->arrLimitesOriginais as $strExtensao => $strLimite) {
            $this->executar("update arquivo_extensao set tamanho_maximo=" . ($strLimite === null ? 'null' : (int) $strLimite) . " where extensao='" . $strExtensao . "'");
        }
        parent::tearDown();
    }

    /**
     * RT-PET-023: o arquivo acima do limite é recusado com a mensagem da RT-PET-022, e nada é gravado.
     *
     * @param array{limite_extensao: int|null, limite_geral: string|null, nome: string, tamanho: int} $preparar
     * @param array{mensagem: string} $resultadoEsperado
     */
    #[DataProvider('arquivosAcimaDoLimite')]
    public function testSalvarRespostaRecusaArquivoAcimaDoLimiteSemGravar(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->trocarLimiteDaExtensao('pdf', $preparar['limite_extensao']);
        if ($preparar['limite_geral'] !== null) {
            $this->trocarParametro('SEI_TAM_MB_DOC_EXTERNO', $preparar['limite_geral']);
        }
        $arrParametros = ['tbDocumentos' => $this->montarTabela($preparar['nome'], $preparar['tamanho'])];
        $this->fotografar();

        // Act
        $objValidacao = self::capturarInfraException(fn() => (new MdPetIntDestRespostaRN())->salvarResposta($arrParametros));

        // Assert
        self::assertSame([$resultadoEsperado['mensagem']], self::listarValidacoes($objValidacao));
        self::assertSame('NADA', $this->listarSobras());
        self::assertSame([], $this->listarEmailsNovos());
    }

    /** @return iterable<string, array{preparar: array{limite_extensao: int|null, limite_geral: string|null, nome: string, tamanho: int}, resultadoEsperado: array{mensagem: string}}> */
    public static function arquivosAcimaDoLimite(): iterable
    {
        yield 'PDF acima do limite da extensão' => [
            'preparar' => ['limite_extensao' => 1, 'limite_geral' => null, 'nome' => 'resposta.pdf', 'tamanho' => (int) (1.5 * self::MB)],
            'resultadoEsperado' => ['mensagem' => 'O arquivo "resposta.pdf" tem 1,50 MB. O tamanho máximo permitido para arquivos PDF é 1 MB.'],
        ];
        yield 'arquivo sem limite da extensão acima do limite geral' => [
            'preparar' => ['limite_extensao' => null, 'limite_geral' => '1', 'nome' => 'resposta.odt', 'tamanho' => 2 * self::MB],
            'resultadoEsperado' => ['mensagem' => 'O arquivo "resposta.odt" tem 2,00 MB. O tamanho máximo geral permitido para documentos externos é 1 MB.'],
        ];
    }

    /**
     * Controle: com o arquivo no limite, a Resposta passa da verificação de tamanho e só para mais adiante, pela falta da
     * intimação, que o teste não monta. Prova que a recusa acima vem do tamanho, e não de outra regra.
     *
     * @param array{nome: string, tamanho: int} $preparar
     */
    #[DataProvider('arquivosNoLimite')]
    public function testSalvarRespostaComArquivoNoLimitePassaDaVerificacaoDeTamanho(array $preparar): void
    {
        // Arrange
        $this->trocarLimiteDaExtensao('pdf', 1);
        $arrParametros = ['tbDocumentos' => $this->montarTabela($preparar['nome'], $preparar['tamanho'])];

        // Act
        $strMensagens = '';
        try {
            (new MdPetIntDestRespostaRN())->salvarResposta($arrParametros);
        } catch (Throwable $objErro) {
            $strMensagens = $objErro instanceof InfraException ? implode(' ', self::listarValidacoes($objErro)) . ' ' . $objErro->getMessage() : $objErro->getMessage();
        }

        // Assert
        self::assertStringNotContainsString('tamanho máximo', $strMensagens);
    }

    /** @return iterable<string, array{preparar: array{nome: string, tamanho: int}}> */
    public static function arquivosNoLimite(): iterable
    {
        yield 'PDF exatamente no limite da extensão' => ['preparar' => ['nome' => 'resposta.pdf', 'tamanho' => self::MB]];
    }

    private function trocarLimiteDaExtensao(string $strExtensao, ?int $numLimiteMb): void
    {
        if (!array_key_exists($strExtensao, $this->arrLimitesOriginais)) {
            $arrLinhas = $this->linhas("select tamanho_maximo as t from arquivo_extensao where extensao='" . $strExtensao . "'");
            $this->arrLimitesOriginais[$strExtensao] = $arrLinhas[0]['t'] ?? null;
        }
        $this->executar("update arquivo_extensao set tamanho_maximo=" . ($numLimiteMb === null ? 'null' : $numLimiteMb) . " where extensao='" . $strExtensao . "'");
    }

    /** Grade de documentos com um documento, como a tela monta: complemento na coluna 2, temporário na 7 e nome na 9. */
    private function montarTabela(string $strNome, int $numTamanho): string
    {
        $strTemporario = $this->gravarArquivoTemporario(str_repeat('0', $numTamanho));

        return implode(chr(0xB1), ['', $this->obterIdTipoDeDocumentoExterno(), 'Complemento', '0', '', 'Nato-digital', '', $strTemporario, '1 Kb', $strNome]);
    }
}
