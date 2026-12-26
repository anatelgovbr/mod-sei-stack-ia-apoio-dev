<?php

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Chamadas ao Centraliza Módulos da Anatel com verificação TLS ligada (relatório AWS M3).
 * As chamadas usam cURL direto e não rodam nos testes unitários; o teste lê as opções no código-fonte.
 */
#[CoversNothing]
final class MdIaAgendamentoAutomaticoRNTest extends BaseTest
{
    private const ARQUIVO = '/opt/sei/web/modulos/ia/rn/MdIaAgendamentoAutomaticoRN.php';

    #[DataProvider('opcoesTls')]
    public function testChamadasAoCentralizaVerificamCertificado(string $strOpcao, string $strValorEsperado, int $numChamadas): void
    {
        $arrValores = self::listarValoresDaOpcao(self::ARQUIVO, $strOpcao);

        self::assertSame(array_fill(0, $numChamadas, $strValorEsperado), $arrValores);
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function opcoesTls(): iterable
    {
        yield 'certificado do servidor' => ['CURLOPT_SSL_VERIFYPEER', 'true', 3];
        yield 'nome do servidor no certificado' => ['CURLOPT_SSL_VERIFYHOST', '2', 3];
    }

    /**
     * Valor atribuído à opção do cURL em cada ocorrência, em arrays (=>) ou em curl_setopt (,).
     *
     * @return list<string>
     */
    private static function listarValoresDaOpcao(string $strArquivo, string $strOpcao): array
    {
        $arrTokens = array_values(array_filter(
            PhpToken::tokenize((string)file_get_contents($strArquivo)),
            fn(PhpToken $objToken): bool => !$objToken->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])
        ));

        $arrValores = [];
        foreach ($arrTokens as $i => $objToken) {
            if ($objToken->text === $strOpcao && isset($arrTokens[$i + 2]) && in_array($arrTokens[$i + 1]->text, ['=>', ','], true)) {
                $arrValores[] = strtolower($arrTokens[$i + 2]->text);
            }
        }
        return $arrValores;
    }
}
