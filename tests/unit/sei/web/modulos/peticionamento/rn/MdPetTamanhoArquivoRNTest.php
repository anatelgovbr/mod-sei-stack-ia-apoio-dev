<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once '/opt/sei/web/modulos/peticionamento/rn/MdPetTamanhoArquivoRN.php';

/**
 * ADR-PET-010 e RT-PET-022: limite de tamanho do SEI aplicado pelo módulo antes de o anexo entrar no processo, com a regra
 * de AnexoRN::validarNumTamanhoRN0867. O banco é test double: o parâmetro SEI_TAM_MB_DOC_EXTERNO e o limite da extensão vêm
 * das respostas programadas. A sessão dos testes não tem usuário, então a consulta prova que não passa pela permissão.
 */
#[CoversClass(MdPetTamanhoArquivoRN::class)]
final class MdPetTamanhoArquivoRNTest extends BaseTest
{
    private const MB = 1048576;
    private const LIMITE_PDF = ' O tamanho máximo permitido para arquivos PDF é 1 MB.';

    #[DataProvider('limitesDeQuantidade')]
    public function testValidaQuantidadeDeAnexosExternos(?string $strValor, int $numAnexos, ?string $strRecusa, bool $bolAviso): void
    {
        $objInfraParametro = $this->createStub(InfraParametro::class);
        $objInfraParametro->method('getValor')->willReturnMap([
            ['MODULO_PETICIONAMENTO_QTD_LIMITE_ANEXOS_PET_EXTERNO', false, null, $strValor],
        ]);

        $arrValidacoes = [];
        try {
            MdPetTamanhoArquivoRN::validarQuantidadeAnexosExternos($numAnexos, $objInfraParametro, $this->objLog);
        } catch (InfraException $objInfraException) {
            $arrValidacoes = self::listarValidacoes($objInfraException);
        }

        self::assertSame($strRecusa === null ? [] : [$strRecusa], $arrValidacoes);
        $arrLogs = array_filter(
            $this->objBanco->arrComandos,
            fn(array $arrComando): bool => str_starts_with(trim($arrComando['sql']), 'INSERT INTO infra_log ')
        );
        self::assertCount($bolAviso ? 1 : 0, $arrLogs);
    }

    /** @return iterable<string, array{?string, int, ?string, bool}> */
    public static function limitesDeQuantidade(): iterable
    {
        $strRecusa = 'Este peticionamento permite no máximo %d arquivo(s). Remova arquivos da lista para continuar.';

        yield 'parâmetro ausente' => [null, 4, null, false];
        yield 'parâmetro vazio' => ['', 4, null, false];
        yield 'valor textual' => ['letra', 4, null, true];
        yield 'valor fracionário' => ['3.0', 4, null, true];
        yield 'valor em notação científica' => ['3e0', 4, null, true];
        yield 'valor negativo' => ['-3', 4, null, true];
        yield 'valor fora da faixa de inteiro' => [PHP_INT_MAX . '0', 4, null, true];
        yield 'valor máximo representável' => [(string) PHP_INT_MAX, 4, null, false];
        yield 'valor inicial' => ['100', 101, sprintf($strRecusa, 100), false];
        yield 'abaixo do limite' => ['3', 2, null, false];
        yield 'exatamente no limite' => ['3', 3, null, false];
        yield 'acima do limite' => ['3', 4, sprintf($strRecusa, 3), false];
        yield 'valor com zero à esquerda' => ['03', 4, sprintf($strRecusa, 3), false];
        yield 'zero sem arquivo' => ['0', 0, null, false];
        yield 'zero com arquivo' => ['0', 1, sprintf($strRecusa, 0), false];
    }

    /**
     * @param array{limite_geral: string, limite_extensao: int|null, arquivos: list<array{nome: string, tamanho: int}>} $preparar
     * @param array{recusas: list<string>} $resultadoEsperado
     */
    #[DataProvider('arquivos')]
    public function testListarRecusasPorTamanhoAplicaOLimiteDoSei(array $preparar, array $resultadoEsperado): void
    {
        // Arrange
        $this->objBanco->responder('/FROM\s+infra_parametro\b/', [['valor' => $preparar['limite_geral']]]);
        $this->objBanco->responder('/FROM\s+arquivo_extensao\b/', $preparar['limite_extensao'] === null ? [] : [['tamanhomaximo' => $preparar['limite_extensao']]]);

        // Act
        $arrRecusas = (new MdPetTamanhoArquivoRN())->conferirTamanho($preparar['arquivos']);

        // Assert
        self::assertSame($resultadoEsperado['recusas'], $arrRecusas);
    }

    /** @return iterable<string, array{preparar: array{limite_geral: string, limite_extensao: int|null, arquivos: list<array{nome: string, tamanho: int}>}, resultadoEsperado: array{recusas: list<string>}}> */
    public static function arquivos(): iterable
    {
        yield 'PDF acima do limite da extensão' => [
            'preparar' => ['limite_geral' => '200', 'limite_extensao' => 1, 'arquivos' => [['nome' => 'contrato.pdf', 'tamanho' => (int) (1.5 * self::MB)]]],
            'resultadoEsperado' => ['recusas' => ['O arquivo "contrato.pdf" tem 1,50 MB.' . self::LIMITE_PDF]],
        ];
        yield 'PDF um byte acima do limite da extensão aparece arredondado para cima' => [
            'preparar' => ['limite_geral' => '200', 'limite_extensao' => 1, 'arquivos' => [['nome' => 'contrato.pdf', 'tamanho' => self::MB + 1]]],
            'resultadoEsperado' => ['recusas' => ['O arquivo "contrato.pdf" tem 1,01 MB.' . self::LIMITE_PDF]],
        ];
        yield 'PDF exatamente no limite da extensão' => [
            'preparar' => ['limite_geral' => '200', 'limite_extensao' => 1, 'arquivos' => [['nome' => 'contrato.pdf', 'tamanho' => self::MB]]],
            'resultadoEsperado' => ['recusas' => []],
        ];
        yield 'extensão sem limite próprio acima do limite geral' => [
            'preparar' => ['limite_geral' => '2', 'limite_extensao' => null, 'arquivos' => [['nome' => 'planilha.ods', 'tamanho' => 3 * self::MB]]],
            'resultadoEsperado' => ['recusas' => ['O arquivo "planilha.ods" tem 3,00 MB. O tamanho máximo geral permitido para documentos externos é 2 MB.']],
        ];
        yield 'extensão sem limite próprio dentro do limite geral' => [
            'preparar' => ['limite_geral' => '2', 'limite_extensao' => null, 'arquivos' => [['nome' => 'planilha.ods', 'tamanho' => 2 * self::MB]]],
            'resultadoEsperado' => ['recusas' => []],
        ];
        yield 'limite da extensão acima do limite geral, uma recusa só' => [
            'preparar' => ['limite_geral' => '10', 'limite_extensao' => 20, 'arquivos' => [['nome' => 'a.pdf', 'tamanho' => 10], ['nome' => 'b.pdf', 'tamanho' => 10]]],
            'resultadoEsperado' => ['recusas' => ['Limite de tamanho 20Mb configurado para a extensão PDF é maior que o limite geral de 10Mb.']],
        ];
        yield 'nome sem extensão fica para o upload do SEI' => [
            'preparar' => ['limite_geral' => '1', 'limite_extensao' => null, 'arquivos' => [['nome' => 'contrato', 'tamanho' => 5 * self::MB]]],
            'resultadoEsperado' => ['recusas' => []],
        ];
        yield 'extensão em maiúsculas e com espaço' => [
            'preparar' => ['limite_geral' => '200', 'limite_extensao' => 1, 'arquivos' => [['nome' => 'Contrato.P DF', 'tamanho' => 2 * self::MB]]],
            'resultadoEsperado' => ['recusas' => ['O arquivo "Contrato.P DF" tem 2,00 MB.' . self::LIMITE_PDF]],
        ];
        yield 'nome com marcação, &, # e quebra de linha' => [
            'preparar' => ['limite_geral' => '200', 'limite_extensao' => 1, 'arquivos' => [['nome' => "<b>a&b</b>#1\n.pdf", 'tamanho' => 2 * self::MB]]],
            'resultadoEsperado' => ['recusas' => ['O arquivo "bab/b1 .pdf" tem 2,00 MB.' . self::LIMITE_PDF]],
        ];
        yield 'nome longo cortado em 100 caracteres' => [
            'preparar' => ['limite_geral' => '200', 'limite_extensao' => 1, 'arquivos' => [['nome' => str_repeat('a', 120) . '.pdf', 'tamanho' => 2 * self::MB]]],
            'resultadoEsperado' => ['recusas' => ['O arquivo "' . str_repeat('a', 100) . '..." tem 2,00 MB.' . self::LIMITE_PDF]],
        ];
        yield 'nome com os marcadores da mensagem fica como o usuário escreveu' => [
            'preparar' => ['limite_geral' => '200', 'limite_extensao' => 1, 'arquivos' => [['nome' => '{tamanho}{nome}.pdf', 'tamanho' => 2 * self::MB]]],
            'resultadoEsperado' => ['recusas' => ['O arquivo "{tamanho}{nome}.pdf" tem 2,00 MB.' . self::LIMITE_PDF]],
        ];
        yield 'arquivo vazio recusado com o nome' => [
            'preparar' => ['limite_geral' => '200', 'limite_extensao' => null, 'arquivos' => [['nome' => 'site compra drone.txt', 'tamanho' => 0]]],
            'resultadoEsperado' => ['recusas' => ['O arquivo "site compra drone.txt" está vazio. Escolha um arquivo com conteúdo.']],
        ];
        yield 'arquivo vazio sem extensão também recusado' => [
            'preparar' => ['limite_geral' => '200', 'limite_extensao' => null, 'arquivos' => [['nome' => 'contrato', 'tamanho' => 0]]],
            'resultadoEsperado' => ['recusas' => ['O arquivo "contrato" está vazio. Escolha um arquivo com conteúdo.']],
        ];
        yield 'arquivo vazio com marcação, &, # e quebra de linha no nome' => [
            'preparar' => ['limite_geral' => '200', 'limite_extensao' => null, 'arquivos' => [['nome' => "<img src=x onerror=alert(1)>&#1\n.txt", 'tamanho' => 0]]],
            'resultadoEsperado' => ['recusas' => ['O arquivo "img src=x onerror=alert(1)1 .txt" está vazio. Escolha um arquivo com conteúdo.']],
        ];
        yield 'arquivo vazio com o marcador da mensagem no nome' => [
            'preparar' => ['limite_geral' => '200', 'limite_extensao' => null, 'arquivos' => [['nome' => '{nome}.txt', 'tamanho' => 0]]],
            'resultadoEsperado' => ['recusas' => ['O arquivo "{nome}.txt" está vazio. Escolha um arquivo com conteúdo.']],
        ];
        yield 'arquivo de um byte aceito' => [
            'preparar' => ['limite_geral' => '200', 'limite_extensao' => null, 'arquivos' => [['nome' => 'nota.txt', 'tamanho' => 1]]],
            'resultadoEsperado' => ['recusas' => []],
        ];
        yield 'dois arquivos, só o grande recusado' => [
            'preparar' => ['limite_geral' => '200', 'limite_extensao' => 1, 'arquivos' => [['nome' => 'pequeno.pdf', 'tamanho' => self::MB / 2], ['nome' => 'grande.pdf', 'tamanho' => 3 * self::MB]]],
            'resultadoEsperado' => ['recusas' => ['O arquivo "grande.pdf" tem 3,00 MB.' . self::LIMITE_PDF]],
        ];
    }
}
