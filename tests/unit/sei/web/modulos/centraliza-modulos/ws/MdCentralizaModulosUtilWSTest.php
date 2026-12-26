<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Autenticação dos serviços do Centraliza Módulos por SiglaOrgao e IdentificacaoServico. Como validarPermissao()
 * encerra a requisição com exit, cada cenário roda num processo PHP separado, com o banco e a sessão como test doubles,
 * e o teste lê a resposta impressa e o código de saída.
 */
#[CoversClass(MdCentralizaModulosUtilWS::class)]
final class MdCentralizaModulosUtilWSTest extends BaseTest
{
    private const CHAVE = 'chave-valida-do-orgao';
    private const ID_INSTALACAO = 7;

    /**
     * @param array<string, mixed> $arrGet
     * @param array<string, mixed> $arrEsperado
     */
    #[DataProvider('credenciais')]
    public function testValidarPermissaoAceitaSomenteCredenciaisEmTexto(array $arrGet, array $arrEsperado): void
    {
        $strScript = $this->montarScript($arrGet);

        [$numSaida, $strSaida, $strErro] = self::executarEmProcessoSeparado($strScript);

        self::assertSame(0, $numSaida, $strSaida . "\n" . $strErro);
        $arrResposta = json_decode($strSaida, true);
        self::assertIsArray($arrResposta, $strSaida . "\n" . $strErro);
        self::assertSame($arrEsperado, array_intersect_key($arrResposta, $arrEsperado), $strSaida);
    }

    /** @return iterable<string, array{array<string, mixed>, array<string, mixed>}> */
    public static function credenciais(): iterable
    {
        yield 'credencial valida em texto autentica a instalacao' => [
            ['SiglaOrgao' => 'ORGAO', 'IdentificacaoServico' => self::CHAVE],
            ['idInstal' => self::ID_INSTALACAO],
        ];
        yield 'chave errada em texto continua recusada com 401' => [
            ['SiglaOrgao' => 'ORGAO', 'IdentificacaoServico' => 'chave-errada'],
            ['status' => 'error', 'code' => 401],
        ];
        yield 'IdentificacaoServico como array responde 400 como campo ausente' => [
            ['SiglaOrgao' => 'ORGAO', 'IdentificacaoServico' => [self::CHAVE]],
            ['status' => 'error', 'code' => 400],
        ];
        yield 'SiglaOrgao como array responde 400 como campo ausente' => [
            ['SiglaOrgao' => ['ORGAO'], 'IdentificacaoServico' => self::CHAVE],
            ['status' => 'error', 'code' => 400],
        ];
        yield 'campos ausentes continuam respondendo 400' => [
            [],
            ['status' => 'error', 'code' => 400],
        ];
    }

    /** @param array<string, mixed> $arrGet */
    private function montarScript(array $arrGet): string
    {
        $strBootstrap = var_export(dirname(__DIR__, 5) . '/bootstrap.php', true);
        $strAutoload = var_export(dirname((string) (new ReflectionClass(\PHPUnit\Framework\TestCase::class))->getFileName(), 5) . '/autoload.php', true);
        $strGet = var_export($arrGet, true);
        $strChave = var_export(self::CHAVE, true);
        $numIdInstalacao = self::ID_INSTALACAO;

        return <<<PHP
        <?php
        require_once {$strAutoload};
        require_once {$strBootstrap};
        spl_autoload_register(static function (string \$strClasse): void {
            foreach (['dto', 'rn', 'bd', 'int', 'ws'] as \$strPasta) {
                \$strArquivo = '/opt/sei/web/modulos/centraliza-modulos/' . \$strPasta . '/' . \$strClasse . '.php';
                if (is_file(\$strArquivo)) {
                    require_once \$strArquivo;
                    return;
                }
            }
        });
        \$definir = static function (string \$strClasse, \$valor): void {
            (new ReflectionProperty(\$strClasse, 'instance'))->setValue(null, \$valor);
        };
        \$objBanco = new BancoSEIFake();
        \$definir(BancoSEI::class, \$objBanco);
        \$definir(SessaoSEI::class, new SessaoSEIFake());
        \$definir(LogSEI::class, new LogSEIFake(\$objBanco));
        \$objBanco->responder('/FROM md_central_mds_instal/i', [[
            'idmdcentralmdsinstal' => {$numIdInstalacao},
            'chaveacesso' => (new InfraBcrypt())->hash(md5({$strChave})),
            'cadastro' => date('Y-m-d H:i:s'),
            'sinativo' => 'S',
        ]]);
        \$_GET = {$strGet};
        \$_POST = [];
        \$numIdInstal = (new CentralizaModulosWS())->validarPermissao();
        echo json_encode(['idInstal' => \$numIdInstal]);
        PHP;
    }

    /** @return array{int, string, string} código de saída, saída padrão e saída de erro do processo */
    private static function executarEmProcessoSeparado(string $strScript): array
    {
        $strTemporario = tempnam(sys_get_temp_dir(), 'cm_ws_');
        $strArquivo = $strTemporario . '.php';
        file_put_contents($strArquivo, $strScript);
        try {
            $objProcesso = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', $strArquivo], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $arrPipes);
            $strSaida = (string) stream_get_contents($arrPipes[1]);
            $strErro = (string) stream_get_contents($arrPipes[2]);
            fclose($arrPipes[1]);
            fclose($arrPipes[2]);
            $numSaida = proc_close($objProcesso);
        } finally {
            unlink($strArquivo);
            unlink($strTemporario);
        }

        return [$numSaida, trim($strSaida), $strErro];
    }
}
