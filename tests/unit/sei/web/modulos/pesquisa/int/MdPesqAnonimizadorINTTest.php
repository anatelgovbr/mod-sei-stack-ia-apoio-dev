<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

// O módulo não está na ConfiguracaoSEI dos testes: o diretório entra no autoload da InfraPHP só aqui.
infraAdicionarPath('/opt/sei/web/modulos/pesquisa');

/** RT-PESQ-002: texto enviado ao serviço de anonimização. RF-PESQ-024: mensagem de erro exibida ao usuário. */
#[CoversClass(MdPesqAnonimizadorINT::class)]
final class MdPesqAnonimizadorINTTest extends BaseTest
{
    #[DataProvider('textos')]
    public function testTextoVaiAoServicoEmLinhaUnica(string $strTexto, string $strEsperado): void
    {
        $strEnviado = MdPesqAnonimizadorINT::juntarLinhas($strTexto);

        self::assertSame($strEsperado, $strEnviado);
    }

    /** @return iterable<string, array{string, string}> */
    public static function textos(): iterable
    {
        yield 'telefone no fim da linha' => ["Telefone: (61) \n90000-0000 CPF", 'Telefone: (61) 90000-0000 CPF'];
        yield 'quebra do Windows' => ["Telefone: (61)\r\n90000-0000", 'Telefone: (61) 90000-0000'];
        yield 'linha em branco no meio' => ["(61) \n \n90000-0000", '(61) 90000-0000'];
        yield 'tabulação e espaço sem quebra' => ["CEP\t\u{00A0}00000-000", 'CEP 00000-000'];
        yield 'letra com byte A0 em UTF-8' => ["\u{00E0} vista", "\u{00E0} vista"];
        yield 'texto com UTF-8 inválido não se perde' => ["Telefone\xFF (61)", "Telefone\xFF (61)"];
    }

    #[DataProvider('erros')]
    public function testErroChegaATelaSemDetalheTecnico(Throwable $objErro, string $strEsperada): void
    {
        $strMensagem = MdPesqAnonimizadorINT::mensagemParaUsuario($objErro);

        self::assertSame($strEsperada, $strMensagem);
    }

    /** @return iterable<string, array{Throwable, string}> */
    public static function erros(): iterable
    {
        $strIndisponivel = 'O Serviço de Anonimização está indisponível. Tente novamente em instantes.';
        $strFalha = 'Falha ao processar o documento. Se o erro persistir, procure o suporte.';
        $strOcupado = 'O Serviço de Anonimização está ocupado com outro processamento. Tente novamente em instantes.';
        $strExcede = 'O arquivo excede o tamanho máximo aceito pelo Serviço de Anonimização.';

        yield 'conexão recusada com servidor e porta' => [new InfraException('Falha de comunicacao com o Anonimizador (Failed to connect to servidor port 8443). request_id=a1'), $strIndisponivel];
        yield 'erro interno do serviço' => [new InfraException('Anonimizador retornou status HTTP 500. request_id=a1'), $strIndisponivel];
        yield 'arquivo recusado pelo serviço' => [new InfraException('Anonimizador retornou status HTTP 422. request_id=a1'), $strFalha];
        yield 'aviso do PHP com caminho de arquivo' => [new Exception("'Warning: /opt/sei/web/x.php linha:7. file_get_contents(/var/sei/arquivos/1)'"), $strFalha];
        yield 'serviço ocupado' => [new InfraException($strOcupado . ' request_id=a1'), $strOcupado];
        yield 'arquivo acima do limite' => [new InfraException($strExcede . ' request_id=a1'), $strExcede];
    }
}
