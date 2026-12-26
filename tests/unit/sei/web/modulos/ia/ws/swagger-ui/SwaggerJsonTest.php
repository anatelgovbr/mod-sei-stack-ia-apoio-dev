<?php

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Documentação Swagger do web service do SEI IA: nenhuma chave de acesso pode vir preenchida como valor padrão
 * (Parecer BBSIA A3). O arquivo é publicado junto com o módulo.
 */
#[CoversNothing]
final class SwaggerJsonTest extends BaseTest
{
    private const ARQUIVO = '/opt/sei/web/modulos/ia/ws/swagger-ui/swagger.json.php';

    #[DataProvider('parametrosDeCredencial')]
    public function testParametroDeCredencialNaoTemValorPadrao(string $strParametro): void
    {
        $arrDocumento = json_decode(self::lerEspecificacao(), true, 512, JSON_THROW_ON_ERROR);

        $arrParametros = self::listarParametros($arrDocumento, $strParametro);

        self::assertNotEmpty($arrParametros);
        self::assertSame(0, count(array_filter($arrParametros, fn(array $arrParametro): bool => isset($arrParametro['schema']['default']))));
    }

    /** @return iterable<string, array{string}> */
    public static function parametrosDeCredencial(): iterable
    {
        yield 'chave do servico' => ['IdentificacaoServico'];
    }

    #[DataProvider('cabecalhosRetirados')]
    public function testChaveDeAcessoEstaDocumentadaNoAuthorizationBearer(string $strCabecalhoRetirado): void
    {
        $arrDocumento = json_decode(self::lerEspecificacao(), true, 512, JSON_THROW_ON_ERROR);

        $arrRetirados = self::listarParametros($arrDocumento, $strCabecalhoRetirado);

        self::assertSame([], $arrRetirados);
        self::assertSame('http', $arrDocumento['components']['securitySchemes']['chaveDeAcesso']['type'] ?? null);
        self::assertSame('bearer', $arrDocumento['components']['securitySchemes']['chaveDeAcesso']['scheme'] ?? null);
        self::assertSame([['chaveDeAcesso' => []]], $arrDocumento['security'] ?? null);
    }

    /** @return iterable<string, array{string}> */
    public static function cabecalhosRetirados(): iterable
    {
        yield 'cabecalho X-Identificacao-Servico da ADR-IA-001' => ['X-Identificacao-Servico'];
    }

    #[DataProvider('formatosDeChave')]
    public function testArquivoNaoContemChaveDeAcesso(string $strPadraoChave): void
    {
        $strConteudo = self::lerEspecificacao();

        $numOcorrencias = preg_match_all($strPadraoChave, $strConteudo);

        self::assertSame(0, $numOcorrencias);
    }

    /** @return iterable<string, array{string}> */
    public static function formatosDeChave(): iterable
    {
        yield 'IdentificacaoServico de 72 caracteres' => ['/\b[0-9a-z]{72}\b/'];
    }

    private static function lerEspecificacao(): string
    {
        return mb_convert_encoding(require self::ARQUIVO, 'UTF-8', 'ISO-8859-1');
    }

    /**
     * @param array<string, mixed> $arrDocumento
     * @return list<array<string, mixed>>
     */
    private static function listarParametros(array $arrDocumento, string $strNome): array
    {
        $arrEncontrados = [];
        foreach ($arrDocumento['paths'] ?? [] as $arrOperacoes) {
            foreach ($arrOperacoes as $arrOperacao) {
                foreach ($arrOperacao['parameters'] ?? [] as $arrParametro) {
                    if (($arrParametro['name'] ?? null) === $strNome) {
                        $arrEncontrados[] = $arrParametro;
                    }
                }
            }
        }
        return $arrEncontrados;
    }
}
