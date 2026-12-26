<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo não está na ConfiguracaoSEI dos testes: o diretório entra no autoload da InfraPHP só aqui.
infraAdicionarPath('/opt/sei/web/modulos/pesquisa');

/** RF-PESQ-050: previsão da carga no aviso da primeira ativação do Alerta de Dados Pessoais. */
#[CoversClass(MdPesqFilaDadoPessINT::class)]
final class MdPesqFilaDadoPessINTTest extends BaseTest
{
    #[DataProvider('estimativas')]
    public function testPrevisaoUsaAUnidadeDeTempoAdequada(int $numDocumentos, int $numMinutos, string $strDocumentos, string $strDuracao): void
    {
        $arrPrevisao = MdPesqFilaDadoPessINT::formatarEstimativaCarga(['documentos' => $numDocumentos, 'minutos' => $numMinutos]);

        self::assertSame(['documentos' => $strDocumentos, 'duracao' => $strDuracao], $arrPrevisao);
    }

    /** @return iterable<string, array{int, int, string, string}> */
    public static function estimativas(): iterable
    {
        yield 'base sem documento' => [0, 0, '0', 'cerca de 5 minutos'];
        yield 'até 1 hora em minutos' => [190176, 60, '190.176', 'cerca de 60 minutos'];
        yield 'acima de 1 hora em horas' => [260000, 65, '260.000', 'cerca de 2 horas'];
        yield 'último valor em horas' => [11280000, 2820, '11.280.000', 'cerca de 47 horas'];
        yield 'a partir de 48 horas em dias' => [11300000, 2825, '11.300.000', 'cerca de 2 dias'];
    }
}
